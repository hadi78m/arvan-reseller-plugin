<?php
/**
 * Standalone test suite for Arvan_Reseller_Arvan_Api::user_error_message().
 *
 * Run:  php arvan-reseller-plugin/tests/test-api-errors.php
 * Requirements: PHP 7.4+
 *
 * Regression guard: the "Arvancloud API key is not configured. Please set it
 * under Settings > Arvan Reseller." hint leaked to end users through order /
 * top-up / cancel / agent flows. Configuring the API key is an admin task, so
 * regular users must only ever see a generic "temporarily unavailable"
 * notice, while administrators also get the underlying reason.
 */

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../../' );
}
if ( ! function_exists( '__' ) ) {
    function __( $text, $domain = 'default' ) { return $text; }
}
if ( ! function_exists( 'is_wp_error' ) ) {
    function is_wp_error( $v ) { return $v instanceof WP_Error; }
}
if ( ! class_exists( 'WP_Error' ) ) {
    class WP_Error {
        private $code = '';
        private $message = '';
        public function __construct( $code = '', $message = '' ) {
            $this->code    = $code;
            $this->message = $message;
        }
        public function get_error_code() { return $this->code; }
        public function get_error_message() { return $this->message; }
    }
}
if ( ! function_exists( 'current_user_can' ) ) {
    function current_user_can( $capability ) {
        return $GLOBALS['__test_is_admin'] ?? false;
    }
}

require_once __DIR__ . '/../includes/class-arp-arvan-api.php';

/* ─── Test harness ─────────────────────────────────────────────────── */

$passes = 0;
$failures = array();

function check( $label, $cond, $msg = '' ) {
    global $passes, $failures;
    if ( $cond ) {
        $passes++;
        echo "  PASS: {$label}\n";
    } else {
        $failures[] = $label . ( '' !== $msg ? " — {$msg}" : '' );
        echo "  FAIL: {$label}\n";
    }
}

$missing_key = new WP_Error(
    'arp_missing_api_key',
    'Arvancloud API key is not configured. Please set it under Settings > Arvan Reseller.'
);

/* ── 1. Regular users: generic message only ────────────────────────── */

$GLOBALS['__test_is_admin'] = false;
$msg = Arvan_Reseller_Arvan_Api::user_error_message( $missing_key );

check( 'user gets a message', '' !== $msg, $msg );
check( 'user message is generic', false === strpos( $msg, 'API key is not configured' ), $msg );
check( 'user message is generic', false === strpos( $msg, 'Settings > Arvan Reseller' ), $msg );
check( 'user message mentions unavailability', false !== strpos( $msg, 'temporarily unavailable' ), $msg );

/* ── 2. Admins: generic + technical detail ─────────────────────────── */

$GLOBALS['__test_is_admin'] = true;
$admin_msg = Arvan_Reseller_Arvan_Api::user_error_message( $missing_key );

check( 'admin sees the technical reason', false !== strpos( $admin_msg, 'API key is not configured' ), $admin_msg );

/* ── 3. Non-error input → generic message ──────────────────────────── */

$GLOBALS['__test_is_admin'] = false;
$plain = Arvan_Reseller_Arvan_Api::user_error_message( 'not an error object' );
check( 'non-error input still yields a safe message', false !== strpos( $plain, 'temporarily unavailable' ), $plain );

unset( $GLOBALS['__test_is_admin'] );

/* ─── Results ──────────────────────────────────────────────────────── */

echo "\nRESULTS: {$passes} passed, " . count( $failures ) . " failed\n";
if ( $failures ) {
    foreach ( $failures as $f ) {
        echo "  ❌ {$f}\n";
    }
    exit( 1 );
}
echo "✅ All tests passed!\n";
