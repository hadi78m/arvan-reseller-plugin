<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Creates every custom table on plugin activation.
 */
final class Arvan_Reseller_Activator {

    /**
     * Master activation entry-point.
     */
    public static function activate(): void {
        self::create_tables();
        Arvan_Reseller_Cron::schedule();
        Arvan_Reseller_Cron::schedule_settlement();
        self::create_demo_pages();
        flush_rewrite_rules();
    }

    /* ------------------------------------------------------------------
     * Table DDL
     * ----------------------------------------------------------------*/

    private static function create_tables(): void {
        global $wpdb;

        $charset = $wpdb->get_charset_collate();

        // ------------------------------------------------------------------
        // wp_arvan_wallets
        // ------------------------------------------------------------------
        $sql_wallets = "CREATE TABLE {$wpdb->prefix}arvan_wallets (
            id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id    BIGINT UNSIGNED NOT NULL,
            balance    DECIMAL(16,4)   NOT NULL DEFAULT 0.0000,
            created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_user_id (user_id)
        ) {$charset};";

        // ------------------------------------------------------------------
        // wp_arvan_transactions
        // ------------------------------------------------------------------
        $sql_transactions = "CREATE TABLE {$wpdb->prefix}arvan_transactions (
            id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id     BIGINT UNSIGNED NOT NULL,
            amount      DECIMAL(16,4)   NOT NULL DEFAULT 0.0000,
            type        VARCHAR(32)     NOT NULL DEFAULT 'credit',
            description TEXT,
            created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_user_id (user_id),
            KEY idx_type    (type)
        ) {$charset};";

        // ------------------------------------------------------------------
        // wp_arvan_services
        // ------------------------------------------------------------------
        $sql_services = "CREATE TABLE {$wpdb->prefix}arvan_services (
            id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id     BIGINT UNSIGNED NOT NULL,
            resource_id VARCHAR(128)    NOT NULL,
            product_type VARCHAR(64)   NOT NULL,
            status      VARCHAR(32)    NOT NULL DEFAULT 'active',
            created_at  DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_user_id     (user_id),
            KEY idx_resource_id (resource_id)
        ) {$charset};";

        // ------------------------------------------------------------------
        // ------------------------------------------------------------------
        // wp_arvan_service_meta  (per-service metadata, e.g. monthly_price)
        // ------------------------------------------------------------------
        $sql_service_meta = "CREATE TABLE {$wpdb->prefix}arvan_service_meta (
            id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_id BIGINT UNSIGNED NOT NULL,
            meta_key   VARCHAR(64)     NOT NULL,
            meta_value LONGTEXT,
            PRIMARY KEY (id),
            KEY idx_service_key (service_id, meta_key)
        ) {$charset};";

        // wp_arvan_usage_logs
        // ------------------------------------------------------------------
        $sql_usage = "CREATE TABLE {$wpdb->prefix}arvan_usage_logs (
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_id      BIGINT UNSIGNED NOT NULL,
            amount_deducted DECIMAL(16,4)   NOT NULL DEFAULT 0.0000,
            usage_data      LONGTEXT,
            timestamp       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_service_id (service_id)
        ) {$charset};";

        // ------------------------------------------------------------------
        // wp_arvan_settlements  (Settlement cron history)
        // ------------------------------------------------------------------
        $sql_settlements = "CREATE TABLE {$wpdb->prefix}arvan_settlements (
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            period_start   DATETIME        NOT NULL,
            period_end     DATETIME        NOT NULL,
            total_amount   DECIMAL(16,4)   NOT NULL DEFAULT 0.0000,
            services_count INT             NOT NULL DEFAULT 0,
            status         VARCHAR(20)     NOT NULL DEFAULT 'settled',
            created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_period_end (period_end)
        ) {$charset};";

        // ------------------------------------------------------------------
        // wp_arvan_agent_sessions  (Agent memory / conversation history)
        // ------------------------------------------------------------------
        $sql_sessions = "CREATE TABLE {$wpdb->prefix}arvan_agent_sessions (
            id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id     BIGINT UNSIGNED NOT NULL,
            session_id  VARCHAR(64)     NOT NULL,
            role        VARCHAR(16)     NOT NULL DEFAULT 'user',
            content     LONGTEXT        NOT NULL,
            tool_calls  LONGTEXT,
            created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_user_session (user_id, session_id),
            KEY idx_created_at   (created_at)
        ) {$charset};";

        /* -- run all DDL through dbDelta so WP can track versions ---- */
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta( $sql_wallets );
        dbDelta( $sql_transactions );
        dbDelta( $sql_services );
        dbDelta( $sql_usage );
        dbDelta( $sql_service_meta );
        dbDelta( $sql_settlements );
        dbDelta( $sql_sessions );

        update_option( 'arp_db_version', ARP_VERSION );
    }

    /**
     * Deactivation hook — clear scheduled cron events.
     */
    public static function deactivate(): void {
        Arvan_Reseller_Cron::unschedule();
        Arvan_Reseller_Cron::unschedule_settlement();
        flush_rewrite_rules();
    }

    /**
     * Create demo frontend pages with shortcodes on activation.
     * Uses Arvan_Reseller_Admin::create_demo_pages() if available.
     */
    private static function create_demo_pages(): void {
        if ( class_exists( 'Arvan_Reseller_Admin' ) && method_exists( 'Arvan_Reseller_Admin', 'create_demo_pages' ) ) {
            Arvan_Reseller_Admin::create_demo_pages();
        }
    }
}
