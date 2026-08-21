<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Manages wp_arvan_services — the link between a WordPress user and an
 * Arvancloud resource.
 *
 * Lifecycle
 * ─────────
 * 1. User places an order (via Arvan_Reseller_Products shortcode).
 * 2. Arvan_Reseller_Products calls Arvan_Reseller_Services::provision().
 * 3. provision() calls Arvan_Reseller_Wallet::debit(), then
 *    Arvan_Reseller_Arvan_Api::create_server(), then inserts the row.
 * 4. On success the resource_id from Arvancloud is stored and the service
 *    is marked "active".  On failure the wallet is credited back.
 */
final class Arvan_Reseller_Services {

    /* =================================================================
     * Table helpers
     * ================================================================*/

    private static function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'arvan_services';
    }

    private static function usage_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'arvan_usage_logs';
    }

    private static function meta_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'arvan_service_meta';
    }

    /* =================================================================
     * Provision a new service (order + API call + DB insert)
     * ================================================================*/

    /**
     * Complete provisioning flow for a user order (VPS/Cloud Server).
     *
     * @see provision_resource()
     */
    public static function provision( int $user_id, string $product_type, array $api_args, float $cost ) {
        return self::provision_resource( $user_id, $product_type, 'vps', $api_args, $cost );
    }

    /**
     * Complete provisioning flow for any product kind.
     *
     * 1. Debit wallet.
     * 2. Call the Arvancloud API for the product kind (vps/cdn/oss).
     * 3. Insert service row on success with the REAL resource ID from Arvancloud.
     * 4. Credit wallet back on API failure.
     *
     * @param int    $user_id      WordPress user ID.
     * @param string $product_type Human label, e.g. "vServer S".
     * @param string $kind         Product kind: 'vps', 'cdn' or 'oss'.
     * @param array  $api_args     Arguments forwarded to the matching Arvan_Reseller_Arvan_Api method.
     * @param float  $cost         Amount to debit from wallet.
     * @return array|WP_Error      On success, the inserted service row as an associative
     *                             array with keys {id, resource_id, product_type, status}.
     *                             On failure, a WP_Error.
     */
    public static function provision_resource( int $user_id, string $product_type, string $kind, array $api_args, float $cost ) {
        global $wpdb;

        /* ── 1. Debit wallet ────────────────────────────────────── */
        $debit = Arvan_Reseller_Wallet::debit(
            $user_id,
            $cost,
            sprintf( 'Purchase: %s', $product_type ),
            'purchase'
        );

        if ( is_wp_error( $debit ) ) {
            return $debit;
        }

        /* ── 2. Call the Arvancloud API for the product kind ────── */
        switch ( $kind ) {
            case 'cdn':
                $api_result = Arvan_Reseller_Arvan_Api::create_cdn_domain( $api_args );
                break;
            case 'oss':
                $api_result = Arvan_Reseller_Arvan_Api::create_bucket( $api_args );
                break;
            case 'vps':
            default:
                $api_result = Arvan_Reseller_Arvan_Api::create_server( $api_args );
                break;
        }

        if ( is_wp_error( $api_result ) ) {
            // Refund wallet on API failure.
            Arvan_Reseller_Wallet::credit(
                $user_id,
                $cost,
                sprintf( __( 'Refund: %s (API failure)', 'arvan-reseller-plugin' ), $product_type ),
                'refund'
            );
            return $api_result;
        }

        /* ── 3. Extract resource ID from API response ───────────── */
        $resource_id = self::extract_resource_id( $api_result );

        if ( '' === $resource_id ) {
            Arvan_Reseller_Wallet::credit( $user_id, $cost, sprintf( __( 'Refund: %s (no resource_id)', 'arvan-reseller-plugin' ), $product_type ), 'refund' );
            return new WP_Error( 'arp_no_resource_id', __( 'Arvancloud did not return a resource ID.', 'arvan-reseller-plugin' ) );
        }

        /* ── 4. Insert service row ──────────────────────────────── */
        $table = self::table();

        $wpdb->insert( $table, array(
            'user_id'      => $user_id,
            'resource_id'  => sanitize_text_field( $resource_id ),
            'product_type' => sanitize_text_field( $product_type ),
            'status'       => 'active',
        ), array( '%d', '%s', '%s', '%s' ) );

        if ( ! $wpdb->insert_id ) {
            Arvan_Reseller_Wallet::credit( $user_id, $cost, sprintf( __( 'Refund: %s (DB error)', 'arvan-reseller-plugin' ), $product_type ), 'refund' );
            return new WP_Error( 'arp_service_insert_failed', __( 'Failed to save service record.', 'arvan-reseller-plugin' ) );
        }

        $service_id = (int) $wpdb->insert_id;

        // Remember the exact monthly price the user paid (used by the hourly
        // billing cron and by the pro-rata refund when the service is cancelled).
        self::store_meta( $service_id, 'monthly_price', number_format( $cost, 4, '.', '' ) );

        return array(
            'id'           => $service_id,
            'resource_id'  => sanitize_text_field( $resource_id ),
            'product_type' => sanitize_text_field( $product_type ),
            'status'       => 'active',
        );
    }

    /* =================================================================
     * Service metadata
     * ================================================================*/

    /**
     * Store (or update) a metadata value for a service.
     *
     * @param int    $service_id Row ID in wp_arvan_services.
     * @param string $key        Meta key (e.g. 'monthly_price').
     * @param mixed  $value      Value to store.
     */
    public static function store_meta( int $service_id, string $key, $value ): void {
        global $wpdb;

        $table = self::meta_table();
        $value = is_scalar( $value ) ? (string) $value : wp_json_encode( $value );

        $existing = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE service_id = %d AND meta_key = %s",
                $service_id,
                $key
            )
        );

        if ( $existing ) {
            $wpdb->update(
                $table,
                array( 'meta_value' => $value ),
                array( 'id' => $existing ),
                array( '%s' ),
                array( '%d' )
            );
        } else {
            $wpdb->insert(
                $table,
                array(
                    'service_id' => $service_id,
                    'meta_key'   => $key,
                    'meta_value' => $value,
                ),
                array( '%d', '%s', '%s' )
            );
        }
    }

    /**
     * Read a metadata value for a service, enforcing user ownership.
     *
     * @param int    $service_id Row ID in wp_arvan_services.
     * @param int    $user_id    Owning user (for isolation).
     * @param string $key        Meta key to read.
     * @return string|null       Meta value, or null when missing / not owned.
     */
    public static function get_meta( int $service_id, int $user_id, string $key ): ?string {
        if ( null === self::get_service( $service_id, $user_id ) ) {
            return null;
        }

        global $wpdb;

        $table = self::meta_table();
        $value = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT meta_value FROM {$table} WHERE service_id = %d AND meta_key = %s",
                $service_id,
                $key
            )
        );

        return null !== $value ? (string) $value : null;
    }

    /* =================================================================
     * Price estimation (shared with the billing cron)
     * ================================================================*/

    /**
     * Estimate the monthly base price of a service from its product label.
     *
     * Used as a fallback when no monthly_price meta is stored (services
     * provisioned before the meta column existed). The billing cron applies
     * the reseller margin on top of this base price.
     *
     * @param string $product_type e.g. "VPS 2/2/40", "CDN Pro", "Object Storage M".
     * @return float Monthly base price in system units.
     */
    public static function estimate_monthly_price( string $product_type ): float {
        // Parse VPS configuration.
        if ( preg_match( '/^VPS (\d+)\/(\d+)\/(\d+)$/', $product_type, $m ) ) {
            $configs = array(
                'cpu'  => array( 1 => 3, 2 => 6, 4 => 12, 8 => 24, 16 => 48 ),
                'ram'  => array( 1 => 2, 2 => 4, 4 => 8, 8 => 16, 16 => 32, 32 => 64 ),
                'disk' => array( 20 => 1, 40 => 2, 80 => 4, 160 => 8, 320 => 16 ),
            );

            return ( $configs['cpu'][ (int) $m[1] ] ?? 6 )
                + ( $configs['ram'][ (int) $m[2] ] ?? 4 )
                + ( $configs['disk'][ (int) $m[3] ] ?? 2 );
        }

        // CDN plans.
        if ( false !== strpos( $product_type, 'CDN' ) ) {
            $prices = array(
                'CDN Basic'      => 5,
                'CDN Pro'        => 20,
                'CDN Enterprise' => 60,
            );
            return $prices[ $product_type ] ?? 10;
        }

        // Object Storage plans.
        if ( false !== strpos( $product_type, 'Object Storage' ) ) {
            $prices = array(
                'Object Storage S'  => 3,
                'Object Storage M'  => 10,
                'Object Storage L'  => 40,
                'Object Storage XL' => 150,
            );
            return $prices[ $product_type ] ?? 10;
        }

        return 10.00;
    }

    /**
     * Pull a resource identifier out of an Arvancloud API response.
     *
     * Different products return different shapes (data.id, data.domain,
     * data.bucket, …), so probe the common candidates.
     *
     * @param array $api_result Decoded JSON response from the API.
     * @return string
     */
    private static function extract_resource_id( array $api_result ): string {
        $data = isset( $api_result['data'] ) && is_array( $api_result['data'] )
            ? $api_result['data']
            : $api_result;

        foreach ( array( 'id', 'resource_id', 'domain', 'bucket', 'name', 'uuid' ) as $key ) {
            if ( isset( $data[ $key ] ) && '' !== $data[ $key ] ) {
                return (string) $data[ $key ];
            }
        }

        return '';
    }

    /* =================================================================
     * Read
     * ================================================================*/

    /**
     * Return ALL billable services across every user (for cron processing).
     * Includes both 'active' and 'deactive' (still exists, just suspended billing).
     * @return array<int, object>
     */
    public static function get_all_active_services(): array {
        global $wpdb;

        $table = self::table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results(
            "SELECT id, user_id, resource_id, product_type, status
             FROM {$table}
             WHERE status IN ('active', 'deactive')"
        );
    }

    /**
     * Count a user's services (for pagination).
     * @param int $user_id
     * @return int
     */
    public static function count_user_services( int $user_id ): int {
        global $wpdb;

        $table = self::table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id )
        );
    }

    /**
     * Return a user's services, newest first. Pass $page > 0 for pagination.
     *
     * @param int $user_id
     * @param int $page     Page number (1-based); 0 = no pagination (all rows).
     * @param int $per_page Rows per page when $page > 0.
     * @return array<int, object>
     */
    public static function get_user_services( int $user_id, int $page = 0, int $per_page = 20 ): array {
        global $wpdb;

        $table = self::table();
        $sql   = "SELECT id, resource_id, product_type, status, created_at
                  FROM {$table}
                  WHERE user_id = %d
                  ORDER BY created_at DESC";
        $args  = array( $user_id );

        if ( $page > 0 ) {
            $offset = max( 0, ( $page - 1 ) * $per_page );
            $sql   .= ' LIMIT %d OFFSET %d';
            $args[] = $per_page;
            $args[] = $offset;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results( $wpdb->prepare( $sql, $args ) );
    }

    /**
     * Return a single service row, or null.
     * @param int $service_id  Row ID in wp_arvan_services.
     * @param int $user_id     Owning user (for isolation).
     * @return object|null
     */
    public static function get_service( int $service_id, int $user_id ): ?object {
        global $wpdb;

        $table   = self::table();
        $service = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, resource_id, product_type, status, created_at
                 FROM {$table}
                 WHERE id = %d AND user_id = %d",
                $service_id,
                $user_id
            )
        );

        return $service;
    }

    /**
     * Update the status column of a service.
     * @param int    $service_id
     * @param int    $user_id    For isolation.
     * @param string $status     New status value.
     * @return bool
     */
    public static function update_status( int $service_id, int $user_id, string $status ): bool {
        global $wpdb;

        $table  = self::table();
        $status = sanitize_text_field( $status );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (bool) $wpdb->update(
            $table,
            array( 'status' => $status ),
            array( 'id' => $service_id, 'user_id' => $user_id ),
            array( '%s' ),
            array( '%d', '%d' )
        );
    }

    /* =================================================================
     * Usage logging
     * ================================================================*/

    /**
     * Record a usage log entry for a service and return its row data.
     *
     * @param int         $service_id      Row ID in wp_arvan_services.
     * @param float       $amount_deducted Amount charged.
     * @param array       $usage_data      Arbitrary usage metadata (stored as JSON).
     * @param string|null $timestamp       Optional 'Y-m-d H:i:s' timestamp (used by the
     *                                     admin demo simulator to backfill history).
     * @return array|WP_Error
     */
    public static function log_usage( int $service_id, float $amount_deducted, array $usage_data = array(), $timestamp = null ) {
        global $wpdb;

        $table = self::usage_table();

        $data = array(
            'service_id'      => $service_id,
            'amount_deducted' => number_format( $amount_deducted, 4, '.', '' ),
            'usage_data'      => wp_json_encode( $usage_data ),
        );
        $format = array( '%d', '%s', '%s' );

        if ( is_string( $timestamp ) && '' !== $timestamp ) {
            $data['timestamp']   = $timestamp;
            $format[] = '%s';
        }

        $wpdb->insert( $table, $data, $format );

        if ( ! $wpdb->insert_id ) {
            return new WP_Error( 'arp_usage_log_failed', __( 'Failed to insert usage log.', 'arvan-reseller-plugin' ) );
        }

        return array(
            'id'              => (int) $wpdb->insert_id,
            'service_id'      => $service_id,
            'amount_deducted' => number_format( $amount_deducted, 4, '.', '' ),
        );
    }

    /**
     * Fetch usage logs for a specific service (user-isolated).
     * @param int $service_id
     * @param int $user_id     For isolation.
     * @param int $page
     * @param int $per_page
     * @return array<int, object>
     */
    public static function get_usage_logs( int $service_id, int $user_id, int $page = 1, int $per_page = 20 ): array {
        global $wpdb;

        $svc_table = self::table();
        $log_table = self::usage_table();
        $offset    = max( 0, ( $page - 1 ) * $per_page );

        // Join to enforce user ownership.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT l.id, l.amount_deducted, l.usage_data, l.timestamp
                 FROM {$log_table} l
                 INNER JOIN {$svc_table} s ON s.id = l.service_id AND s.user_id = %d
                 WHERE l.service_id = %d
                 ORDER BY l.timestamp DESC
                 LIMIT %d OFFSET %d",
                $user_id,
                $service_id,
                $per_page,
                $offset
            )
        );
    }
}
