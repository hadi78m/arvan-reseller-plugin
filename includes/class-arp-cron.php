<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Automated accounting and service enforcement via WP Cron.
 *
 * Registers an hourly event that:
 * 1. Calculates hourly cost based on fixed rate (base price + margin) determined at order time.
 * 2. Deducts from the user's wallet and logs the transaction.
 * 3. If the wallet balance hits zero or drops below the threshold:
 *    a. Sends an email notification to the user.
 *    b. Suspends the service via API (Suspend/Disable).
 * 4. If the balance has been zero for too long, terminates the resource via API (Terminate/Delete).
 */
final class Arvan_Reseller_Cron {

    private const HOOK       = 'arp_hourly_accounting';
    private const SETTLE_HOOK = 'arp_daily_settlement';
    private const TERMINATE_AFTER_HOURS = 72; // Grace period before termination.

    /**
     * Hourly rate calculation: monthly price / 720 hours (30 days).
     * This is determined at order time and stored in service metadata.
     */

    /* =================================================================
     * Registration / De-registration
     * ================================================================*/

    /**
     * Schedule the hourly event. Called on plugin activation.
     */
    public static function schedule(): void {
        if ( ! wp_next_scheduled( self::HOOK ) ) {
            wp_schedule_event( time(), 'hourly', self::HOOK );
        }
    }

    /**
     * Remove the event on plugin deactivation.
     */
    public static function unschedule(): void {
        wp_clear_scheduled_hook( self::HOOK );
        wp_clear_scheduled_hook( self::SETTLE_HOOK );
    }

    /**
     * Schedule the daily settlement event. Called on plugin activation.
     */
    public static function schedule_settlement(): void {
        if ( ! wp_next_scheduled( self::SETTLE_HOOK ) ) {
            wp_schedule_event( time(), 'daily', self::SETTLE_HOOK );
        }
    }

    /**
     * Remove the settlement event on plugin deactivation.
     */
    public static function unschedule_settlement(): void {
        wp_clear_scheduled_hook( self::SETTLE_HOOK );
    }

    /**
     * Bind the hook so WP Cron can fire it.
     */
    public static function init(): void {
        add_action( self::HOOK, array( __CLASS__, 'run' ) );
        add_action( self::SETTLE_HOOK, array( __CLASS__, 'run_settlement' ) );
    }

    /* =================================================================
     * Settlement — periodic aggregation of usage and (simulated)
     * transfer of the reseller's share to the master Arvan account.
     * ================================================================*/

    /**
     * Aggregate usage since the last settlement and record a settlement row.
     *
     * The real transfer happens on the reseller's Arvan account; here we
     * record the aggregated total (simulation of the settlement process)
     * so the reseller can review what was settled each period.
     */
    public static function run_settlement(): void {
        global $wpdb;

        self::ensure_settlements_table();

        $table = $wpdb->prefix . 'arvan_settlements';
        $logs  = $wpdb->prefix . 'arvan_usage_logs';

        $last_at      = (string) get_option( 'arp_last_settlement_at', '' );
        $period_start = $last_at ? strtotime( $last_at ) : ( time() - 86400 ); // 24h back on first run.
        $period_end   = time();

        $start_sql = gmdate( 'Y-m-d H:i:s', $period_start );
        $end_sql   = gmdate( 'Y-m-d H:i:s', $period_end );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $total = (float) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COALESCE(SUM(amount_deducted), 0) FROM {$logs} WHERE timestamp > %s AND timestamp <= %s",
                $start_sql,
                $end_sql
            )
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $services = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT service_id) FROM {$logs} WHERE timestamp > %s AND timestamp <= %s",
                $start_sql,
                $end_sql
            )
        );

        $wpdb->insert( $table, array(
            'period_start'   => $start_sql,
            'period_end'     => $end_sql,
            'total_amount'   => number_format( $total, 4, '.', '' ),
            'services_count' => $services,
            'status'         => 'settled',
        ), array( '%s', '%s', '%s', '%d', '%s' ) );

        update_option( 'arp_last_settlement_at', $end_sql );

        // Notify the reseller (site admin email) about the settlement.
        $admin_email = get_option( 'admin_email' );
        if ( $admin_email && $total > 0 ) {
            $subject = sprintf(
                /* translators: %s: settled amount */
                __( '[Arvan Reseller] Daily settlement — %s', 'arvan-reseller-plugin' ),
                number_format( $total, 2 )
            );
            $message = sprintf(
                /* translators: 1: amount, 2: services count, 3: start, 4: end */
                __( 'Settled %1$s for %2$d service(s) between %3$s and %4$s.', 'arvan-reseller-plugin' ),
                number_format( $total, 2 ),
                $services,
                $start_sql,
                $end_sql
            );
            wp_mail( $admin_email, $subject, $message );
        }
    }

    /**
     * Create the settlements table if it does not exist yet (e.g. when the
     * plugin was activated before this table was introduced).
     */
    private static function ensure_settlements_table(): void {
        global $wpdb;

        $table = $wpdb->prefix . 'arvan_settlements';
        $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

        if ( $table !== $found ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';

            $charset = $wpdb->get_charset_collate();
            dbDelta(
                "CREATE TABLE {$table} (
                    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    period_start   DATETIME        NOT NULL,
                    period_end     DATETIME        NOT NULL,
                    total_amount   DECIMAL(16,4)   NOT NULL DEFAULT 0.0000,
                    services_count INT             NOT NULL DEFAULT 0,
                    status         VARCHAR(20)     NOT NULL DEFAULT 'settled',
                    created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    KEY idx_period_end (period_end)
                ) {$charset};"
            );
        }
    }

    /* =================================================================
     * Main accounting loop
     * ================================================================*/

    public static function run(): void {
        global $wpdb;

        $services = Arvan_Reseller_Services::get_all_active_services();

        if ( empty( $services ) ) {
            return;
        }

        $margin = (float) get_option( 'arp_margin_percentage', 0 );
        $threshold = (float) get_option( 'arp_low_balance_threshold', 0 );

        foreach ( $services as $svc ) {
            self::process_service( $svc, $margin, $threshold );
        }
    }

    /* =================================================================
     * Per-service processing
     * ================================================================*/

    /**
     * Calculate hourly cost based on fixed rate and deduct from wallet.
     */
    private static function process_service( object $svc, float $margin, float $threshold ): void {
        /* ── 1. Calculate hourly cost from monthly price ──────── */
        // Get the monthly price from service metadata or calculate from base
        $monthly_price = self::get_service_monthly_price( $svc );
        
        if ( $monthly_price <= 0 ) {
            return; // No billable service.
        }

        // Hourly rate = monthly price / 720 (30 days × 24 hours)
        $hourly_rate = round( $monthly_price / 720, 6 );

        /* ── 2. Deduct from wallet ────────────────────────────── */
        $debit = Arvan_Reseller_Wallet::debit(
            $svc->user_id,
            $hourly_rate,
            sprintf(
                /* translators: 1: product type, 2: resource ID */
                __( 'Usage: %1$s (%2$s)', 'arvan-reseller-plugin' ),
                $svc->product_type,
                $svc->resource_id
            ),
            'usage'
        );

        if ( is_wp_error( $debit ) ) {
            // Insufficient funds — enforce suspension.
            self::enforce_insufficient_funds( $svc, $threshold );
            return;
        }

        /* ── 3. Log the usage ─────────────────────────────────── */
        Arvan_Reseller_Services::log_usage( $svc->id, $hourly_rate, array(
            'hourly_rate' => $hourly_rate,
            'monthly_price' => $monthly_price,
        ) );

        /* ── 4. Check threshold warning ───────────────────────── */
        $balance = (float) ( Arvan_Reseller_Wallet::get_balance( $svc->user_id ) ?? 0 );

        if ( $threshold > 0 && $balance < $threshold ) {
            self::send_threshold_email( $svc->user_id, $balance, $threshold );
        }
    }

    /**
     * Get the monthly price for a service.
     * First checks if stored in service metadata, otherwise calculates from product type.
     */
    private static function get_service_monthly_price( object $svc ): float {
        global $wpdb;

        // Try to get from service metadata (if stored)
        $meta_table = $wpdb->prefix . 'arvan_service_meta';
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $meta_table ) );
        
        if ( $exists ) {
            $monthly = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT meta_value FROM {$meta_table} WHERE service_id = %d AND meta_key = 'monthly_price'",
                    $svc->id
                )
            );
            if ( $monthly && is_numeric( $monthly ) ) {
                return (float) $monthly;
            }
        }

        // Fallback: calculate from product type and margin
        $margin = (float) get_option( 'arp_margin_percentage', 0 );
        $base_price = self::estimate_base_price( $svc->product_type );
        
        return round( $base_price * ( 1 + $margin / 100 ), 2 );
    }

    /**
     * Estimate base price from product type string.
     */
    private static function estimate_base_price( string $product_type ): float {
        // Shared estimator lives in Arvan_Reseller_Services so the cancel
        // refund flow (class-arp-products.php) uses the exact same numbers.
        return Arvan_Reseller_Services::estimate_monthly_price( $product_type );
    }

    /* =================================================================
     * Insufficient funds enforcement (Arvan Service Termination Rules)
     * ================================================================*/

    /**
     * Suspend or terminate the resource based on Arvancloud rules.
     * 
     * Arvancloud Service Termination Rules:
     * 1. When wallet balance reaches zero: Suspend/Disable the service
     * 2. After grace period (72 hours): Terminate/Delete the service
     * 
     * @param object $svc      Service object with id, user_id, resource_id, product_type, status
     * @param float  $threshold Low balance threshold for warnings
     */
    /**
     * Map a product label to its resource kind so the right Arvancloud API
     * endpoint is used for suspend/terminate. Mirrors the cancel flow in
     * class-arp-products.php.
     *
     * @param string $product_type e.g. "vServer S", "CDN Pro", "Object Storage M".
     * @return string 'vps' | 'cdn' | 'oss'
     */
    private static function service_kind( string $product_type ): string {
        $label = strtolower( (string) $product_type );
        if ( false !== strpos( $label, 'vps' ) || false !== strpos( $label, 'server' ) ) {
            return 'vps';
        }
        if ( false !== strpos( $label, 'cdn' ) ) {
            return 'cdn';
        }
        return 'oss';
    }

    private static function enforce_insufficient_funds( object $svc, float $threshold ): void {
        global $wpdb;

        $table = $wpdb->prefix . 'arvan_services';
        $kind  = self::service_kind( (string) $svc->product_type );

        /* ── Check how long the balance has been zero ──────────── */
        $last_usage = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT MAX(timestamp) FROM {$wpdb->prefix}arvan_usage_logs WHERE service_id = %d",
                $svc->id
            )
        );

        // No usage log yet — fall back to the service creation time so the
        // 72-hour grace period still counts and stale services terminate.
        $grace_reference = $last_usage ?: ( $svc->created_at ?? '' );

        $grace_expired = false;
        if ( $grace_reference ) {
            $elapsed_hours = ( time() - strtotime( $grace_reference ) ) / 3600;
            $grace_expired = $elapsed_hours >= self::TERMINATE_AFTER_HOURS;
        }

        if ( $grace_expired && 'deactive' === $svc->status ) {
            /* ── TERMINATE (grace period expired) ─────────────── */
            // Call the Arvancloud API endpoint matching the product kind.
            if ( 'cdn' === $kind ) {
                Arvan_Reseller_Arvan_Api::delete_domain( $svc->resource_id );
            } elseif ( 'oss' === $kind ) {
                Arvan_Reseller_Arvan_Api::delete_bucket( $svc->resource_id );
            } else {
                Arvan_Reseller_Arvan_Api::delete_server( $svc->resource_id );
            }

            // Update status to terminated
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->update( $table, array( 'status' => 'terminated' ), array( 'id' => $svc->id ), array( '%s' ), array( '%d' ) );

            self::send_termination_email( $svc->user_id, $svc->resource_id, $svc->product_type );

        } elseif ( 'active' === $svc->status ) {
            /* ── SUSPEND (first offense) ──────────────────────── */
            // Call the matching suspend/disable API for the product kind.
            if ( 'cdn' === $kind ) {
                // CDN resources are domains: PUT domains/{domain}/status
                Arvan_Reseller_Arvan_Api::deactivate_domain( $svc->resource_id );
            } elseif ( 'vps' === $kind ) {
                // VPS/Cloud Server: POST /vservers/{id}/suspend
                Arvan_Reseller_Arvan_Api::suspend_server( $svc->resource_id );
            }
            // Object Storage buckets have no suspend endpoint — billing stops
            // locally (status → deactive) and deletion happens after grace.

            // Update status to deactive (suspended)
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->update( $table, array( 'status' => 'deactive' ), array( 'id' => $svc->id ), array( '%s' ), array( '%d' ) );

            self::send_deactivation_email( $svc->user_id, $svc->resource_id, $svc->product_type );
        }
    }

    /* =================================================================
     * Email notifications
     * ================================================================*/

    /**
     * Low-balance threshold warning.
     */
    private static function send_threshold_email( int $user_id, float $balance, float $threshold ): void {
        $user = get_userdata( $user_id );
        if ( ! $user ) {
            return;
        }

        $subject = sprintf(
            /* translators: %s: remaining balance */
            __( '[Arvan Reseller] Low balance warning — %.2f remaining', 'arvan-reseller-plugin' ),
            $balance
        );

        $message  = sprintf(
            /* translators: %s: user display name */
            __( "Hi %s,\n\n", 'arvan-reseller-plugin' ),
            $user->display_name
        );
        $message .= sprintf(
            /* translators: 1: current balance, 2: threshold */
            __( 'Your wallet balance has dropped to %1$s, which is below your alert threshold of %2$s.', 'arvan-reseller-plugin' ),
            number_format( $balance, 2 ),
            number_format( $threshold, 2 )
        );
        $message .= "\n\n";
        $message .= __( 'Please top up your wallet to avoid service suspension.', 'arvan-reseller-plugin' );
        $message .= "\n\n";
        $message .= __( "Thank you,\nArvan Reseller", 'arvan-reseller-plugin' );

        wp_mail( $user->user_email, $subject, $message );
    }

    /**
     * Service deactivated due to zero balance.
     */
    private static function send_deactivation_email( int $user_id, string $resource_id, string $product_type ): void {
        $user = get_userdata( $user_id );
        if ( ! $user ) {
            return;
        }

        $subject = sprintf(
            /* translators: %s: product type */
            __( '[Arvan Reseller] Service deactivated — %s', 'arvan-reseller-plugin' ),
            $product_type
        );

        $message  = sprintf(
            /* translators: %s: user display name */
            __( "Hi %s,\n\n", 'arvan-reseller-plugin' ),
            $user->display_name
        );
        $message .= sprintf(
            /* translators: 1: product type, 2: resource ID */
            __( 'Your %1$s (Resource: %2$s) has been automatically deactivated because your wallet balance is insufficient.', 'arvan-reseller-plugin' ),
            $product_type,
            $resource_id
        );
        $message .= "\n\n";
        $message .= sprintf(
            /* translators: %d: grace period hours */
            __( 'To resume service, please top up your wallet. The service will be permanently terminated after %d hours if not reactivated.', 'arvan-reseller-plugin' ),
            self::TERMINATE_AFTER_HOURS
        );
        $message .= "\n\n";
        $message .= __( "Thank you,\nArvan Reseller", 'arvan-reseller-plugin' );

        wp_mail( $user->user_email, $subject, $message );
    }

    /**
     * Service terminated after grace period.
     */
    private static function send_termination_email( int $user_id, string $resource_id, string $product_type ): void {
        $user = get_userdata( $user_id );
        if ( ! $user ) {
            return;
        }

        $subject = sprintf(
            /* translators: %s: product type */
            __( '[Arvan Reseller] Service terminated — %s', 'arvan-reseller-plugin' ),
            $product_type
        );

        $message  = sprintf(
            /* translators: %s: user display name */
            __( "Hi %s,\n\n", 'arvan-reseller-plugin' ),
            $user->display_name
        );
        $message .= sprintf(
            /* translators: 1: product type, 2: resource ID */
            __( 'Your %1$s (Resource: %2$s) has been permanently terminated due to prolonged insufficient balance.', 'arvan-reseller-plugin' ),
            $product_type,
            $resource_id
        );
        $message .= "\n\n";
        $message .= __( 'All data on this resource has been lost. If you wish to use the service again, please place a new order.', 'arvan-reseller-plugin' );
        $message .= "\n\n";
        $message .= __( "Thank you,\nArvan Reseller", 'arvan-reseller-plugin' );

        wp_mail( $user->user_email, $subject, $message );
    }
}
