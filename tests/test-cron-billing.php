<?php
/**
 * Standalone test suite for Arvan_Reseller_Cron billing helpers.
 *
 * Run:  php arvan-reseller-plugin/tests/test-cron-billing.php
 * Requirements: PHP 7.4+
 *
 * Regression guard: the VPS product_type regex in estimate_base_price()
 * previously had unescaped slashes, making preg_match() always fail and
 * VPS services fall back to the $10 default price. These tests pin the
 * correct CPU/RAM/Disk parsing.
 */

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../../' );
}
if ( ! function_exists( '__' ) ) {
    function __( $s, $d = null ) { return $s; }
}
if ( ! function_exists( 'get_option' ) ) {
    function get_option( $option, $default = false ) { return $default; }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( $data ) { return json_encode( $data ); }
}
if ( ! function_exists( 'is_wp_error' ) ) {
    function is_wp_error( $v ) { return $v instanceof WP_Error; }
}
if ( ! class_exists( 'WP_Error' ) ) {
    class WP_Error {
        private $code;
        private $message;
        public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; }
        public function get_error_message() { return $this->message; }
    }
}

require_once __DIR__ . '/../includes/class-arp-services.php';
require_once __DIR__ . '/../includes/class-arp-cron.php';

/* ─── Test harness ─────────────────────────────────────────────────── */

$passes = 0;
$failures = array();

function check( $label, $cond ) {
    global $passes, $failures;
    if ( $cond ) {
        $passes++;
        echo "  PASS: {$label}\n";
    } else {
        $failures[] = $label;
        echo "  FAIL: {$label}\n";
    }
}

/* estimate_base_price() is private static — invoke via reflection. */
$method = new ReflectionMethod( 'Arvan_Reseller_Cron', 'estimate_base_price' );
$method->setAccessible( true );
$price = function ( string $type ) use ( $method ): float {
    return (float) $method->invoke( null, $type );
};

echo "== Arvan_Reseller_Cron::estimate_base_price ==\n";

/* ── 1. VPS configuration parsing (regex regression) ───────────── */

// 2 CPU ($6) + 2 GB RAM ($4) + 40 GB disk ($2) = $12
check( 'VPS 2/2/40  → 12',     12.0 === $price( 'VPS 2/2/40' ) );
// 4 CPU ($12) + 4 GB RAM ($8) + 80 GB disk ($4) = $24
check( 'VPS 4/4/80  → 24',     24.0 === $price( 'VPS 4/4/80' ) );
// 8 CPU ($24) + 8 GB RAM ($16) + 160 GB disk ($8) = $48
check( 'VPS 8/8/160 → 48',     48.0 === $price( 'VPS 8/8/160' ) );
// 1 CPU ($3) + 1 GB RAM ($2) + 20 GB disk ($1) = $6
check( 'VPS 1/1/20  → 6',      6.0 === $price( 'VPS 1/1/20' ) );
// 16 CPU ($48) + 32 GB RAM ($64) + 320 GB disk ($16) = $128 (max spec)
check( 'VPS 16/32/320 → 128',  128.0 === $price( 'VPS 16/32/320' ) );

// Non-tabulated values fall back to per-axis defaults (6 + 4 + 2 = 12)
check( 'VPS 3/3/60 (fallback per-axis) = 12', 12.0 === $price( 'VPS 3/3/60' ) );

// Malformed strings must NOT match the VPS branch (fall to $10 default).
check( 'VPS 2-2-40 (dashes) → 10 default', 10.0 === $price( 'VPS 2-2-40' ) );
check( 'VPS 2/2/40/99 (extra segment) → 10 default', 10.0 === $price( 'VPS 2/2/40/99' ) );

/* ── 2. CDN plan parsing ───────────────────────────────────────── */

check( 'CDN Basic      → 5',  5.0  === $price( 'CDN Basic' ) );
check( 'CDN Pro        → 20', 20.0 === $price( 'CDN Pro' ) );
check( 'CDN Enterprise → 60', 60.0 === $price( 'CDN Enterprise' ) );
check( 'CDN Unknown    → 10 (fallback)', 10.0 === $price( 'CDN Unknown' ) );

/* ── 3. Object Storage plan parsing ────────────────────────────── */

check( 'Object Storage S  → 3',   3.0   === $price( 'Object Storage S' ) );
check( 'Object Storage M  → 10',  10.0  === $price( 'Object Storage M' ) );
check( 'Object Storage L  → 40',  40.0  === $price( 'Object Storage L' ) );
check( 'Object Storage XL → 150', 150.0 === $price( 'Object Storage XL' ) );

/* ── 4. Default fallback ───────────────────────────────────────── */

check( 'Unknown type → 10 default', 10.0 === $price( 'Mystery Product' ) );

/* ── 5. Regex sanity: pattern compiles and captures ────────────── */

$ok = preg_match( '/^VPS (\d+)\/(\d+)\/(\d+)$/', 'VPS 4/4/80', $m );
check( 'Regex compiles and matches VPS 4/4/80', 1 === $ok );
check( 'Regex captures cpu=4, ram=4, disk=80', isset( $m[1], $m[2], $m[3] ) && '4' === $m[1] && '4' === $m[2] && '80' === $m[3] );
check( 'Regex rejects trailing garbage', 0 === (int) preg_match( '/^VPS (\d+)\/(\d+)\/(\d+)$/', 'VPS 4/4/80 extra' ) );

/* ── 6. Suspend/Terminate per-product API dispatch ─────────────── */

$kind_method = new ReflectionMethod( 'Arvan_Reseller_Cron', 'service_kind' );
$kind_method->setAccessible( true );
$kind = function ( string $type ) use ( $kind_method ): string {
    return (string) $kind_method->invoke( null, $type );
};

check( 'service_kind: vServer S → vps', 'vps' === $kind( 'vServer S' ) );
check( 'service_kind: VPS 2/2/40 → vps', 'vps' === $kind( 'VPS 2/2/40' ) );
check( 'service_kind: CDN Pro → cdn', 'cdn' === $kind( 'CDN Pro' ) );
check( 'service_kind: Object Storage M → oss', 'oss' === $kind( 'Object Storage M' ) );
check( 'service_kind: bucket label → oss', 'oss' === $kind( 'my-bucket' ) );

// The termination branch must call the product-specific delete endpoint,
// not always delete_server (regression: CDN/OSS resources were being sent
// to the vserver delete endpoint when their balance ran out).
$cron_src = file_get_contents( __DIR__ . '/../includes/class-arp-cron.php' );
check( 'cron termination dispatches delete_domain', false !== strpos( $cron_src, 'Arvan_Reseller_Arvan_Api::delete_domain' ) );
check( 'cron termination dispatches delete_bucket', false !== strpos( $cron_src, 'Arvan_Reseller_Arvan_Api::delete_bucket' ) );
check( 'cron suspend handles CDN via deactivate_domain', false !== strpos( $cron_src, 'Arvan_Reseller_Arvan_Api::deactivate_domain' ) );

/* ── 7. log_usage() optional timestamp (demo backfill) ────────── */

echo "== Arvan_Reseller_Services::log_usage timestamp ==\n";

class Arp_Test_Wpdb_Usage {
    public $prefix = 'wp_';
    public $insert_id = 1;
    public $last_data = array();
    public $last_format = array();
    public function insert( $table, $data, $format = array() ) {
        $this->last_data = $data;
        $this->last_format = $format;
        $this->insert_id = 1;
        return true;
    }
    public function get_var( $q ) { return null; }
    public function get_row( $q, $o = null ) { return null; }
    public function get_results( $q ) { return array(); }
    public function prepare( $q ) { return $q; }
}

$GLOBALS['wpdb'] = new Arp_Test_Wpdb_Usage();

$res = Arvan_Reseller_Services::log_usage( 7, 0.025, array( 'hourly_rate' => 0.025 ), '2026-08-21 08:00:00' );
check( 'log_usage(timestamp) returns the new row id', is_array( $res ) && 1 === (int) $res['id'] );
check( 'log_usage(timestamp) stores the given timestamp', isset( $GLOBALS['wpdb']->last_data['timestamp'] ) && '2026-08-21 08:00:00' === $GLOBALS['wpdb']->last_data['timestamp'] );
check( 'log_usage(timestamp) appends the %s format', 4 === count( $GLOBALS['wpdb']->last_format ) && '%s' === end( $GLOBALS['wpdb']->last_format ) );

Arvan_Reseller_Services::log_usage( 7, 0.025, array( 'hourly_rate' => 0.025 ) );
check( 'log_usage() without timestamp omits the column', ! isset( $GLOBALS['wpdb']->last_data['timestamp'] ) );

/* ─── Results ─────────────────────────────────────────────────────── */

echo "\nRESULTS: {$passes} passed, " . count( $failures ) . " failed\n";
if ( $failures ) {
    foreach ( $failures as $f ) {
        echo "  ❌ {$f}\n";
    }
    exit( 1 );
}
echo "✅ All tests passed!\n";
