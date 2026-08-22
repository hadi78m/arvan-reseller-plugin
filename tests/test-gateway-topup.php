<?php
/**
 * Standalone test suite for the wallet top-up flow (Arvan_Reseller_Gateway).
 *
 * Run:  php arvan-reseller-plugin/tests/test-gateway-topup.php
 * Requirements: PHP 7.4+
 *
 * Regression guard: the "Simulate Payment" submit button used to pass
 *   'name="arp_topup_submit" value="1"'
 * as the $extra parameter of btn_primary(), which is concatenated INSIDE the
 * class attribute. The rendered button therefore had no real name attribute,
 * the form was submitted without arp_topup_submit, handle_topup() bailed out
 * silently, and neither a credit nor a flash message ever appeared.
 *
 * These tests pin the fix: (1) the button must carry a real name attribute,
 * (2) a simulated POST must credit the wallet, and (3) a success flash must
 * be set and rendered.
 */

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../../' );
}
if ( ! defined( 'OBJECT' ) ) {
    define( 'OBJECT', 'OBJECT' );
}

/* ─── WP function stubs ─────────────────────────────────────────────── */
if ( ! function_exists( '__' ) ) { function __( $text, $domain = 'default' ) { return $text; } }
if ( ! function_exists( 'esc_html__' ) ) { function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_html_e' ) ) { function esc_html_e( $text, $domain = 'default' ) { echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_attr__' ) ) { function esc_attr__( $text, $domain = 'default' ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_attr_e' ) ) { function esc_attr_e( $text, $domain = 'default' ) { echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $url ) { return (string) $url; } }
if ( ! function_exists( 'sanitize_text_field' ) ) { function sanitize_text_field( $str ) { return trim( (string) $str ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $str ) { return strip_tags( (string) $str ); } }
if ( ! function_exists( 'wp_unslash' ) ) { function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( $value ); } }
if ( ! function_exists( 'is_user_logged_in' ) ) { function is_user_logged_in() { return true; } }
if ( ! function_exists( 'get_current_user_id' ) ) { function get_current_user_id() { return 1; } }
if ( ! function_exists( 'wp_login_url' ) ) { function wp_login_url( $redirect = '' ) { return '/wp-login.php'; } }
if ( ! function_exists( 'wp_verify_nonce' ) ) { function wp_verify_nonce( $nonce, $action ) { return true; } }
if ( ! function_exists( 'wp_nonce_field' ) ) { function wp_nonce_field( $action, $name ) { echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="1" />'; } }
if ( ! function_exists( 'add_shortcode' ) ) { function add_shortcode( $tag, $callback ) { $GLOBALS['_arp_shortcodes'][ $tag ] = $callback; } }
if ( ! function_exists( 'add_action' ) ) { function add_action( $hook, $callback, $priority = 10, $args = 1 ) {} }
if ( ! function_exists( 'shortcode_atts' ) ) { function shortcode_atts( $defaults, $atts, $shortcode = '' ) { return array_merge( $defaults, $atts ); } }
if ( ! function_exists( 'is_rtl' ) ) { function is_rtl() { return false; } }
if ( ! function_exists( 'get_option' ) ) { function get_option( $option, $default = false ) { return isset( $GLOBALS['_arp_options'][ $option ] ) ? $GLOBALS['_arp_options'][ $option ] : $default; } }
if ( ! function_exists( 'set_transient' ) ) { function set_transient( $name, $value, $expiration = 0 ) { $GLOBALS['_arp_transients'][ $name ] = $value; } }
if ( ! function_exists( 'get_transient' ) ) { function get_transient( $name ) { return isset( $GLOBALS['_arp_transients'][ $name ] ) ? $GLOBALS['_arp_transients'][ $name ] : false; } }
if ( ! function_exists( 'delete_transient' ) ) { function delete_transient( $name ) { unset( $GLOBALS['_arp_transients'][ $name ] ); } }
if ( ! function_exists( 'add_query_arg' ) ) { function add_query_arg( $key, $value, $url = '' ) { $sep = ( false === strpos( $url, '?' ) ) ? '?' : '&'; return $url . $sep . $key . '=' . $value; } }
if ( ! function_exists( 'remove_query_arg' ) ) { function remove_query_arg( $key, $url = '' ) { return $url; } }
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $thing ) { return $thing instanceof WP_Error; } }
if ( ! class_exists( 'WP_Error' ) ) {
    class WP_Error {
        private $code = '';
        private $messages = array();
        public function __construct( $code = '', $message = '' ) {
            $this->code = $code;
            $this->messages[ $code ] = array( $message );
        }
        public function get_error_code() { return $this->code; }
        public function get_error_message() {
            return isset( $this->messages[ $this->code ][0] ) ? $this->messages[ $this->code ][0] : '';
        }
    }
}

/* ─── Minimal $wpdb stub for the wallet tables ─────────────────────── */

class GatewayWpdbStub {
    public $prefix    = 'wp_';
    public $insert_id = 0;
    private $tables   = array();
    private $ai       = array();

    public function get_charset_collate() { return ''; }

    public function prepare( $query, ...$args ) {
        $parts = explode( '%', $query );
        $result = $parts[0];
        $arg_idx = 0;
        for ( $i = 1, $c = count( $parts ); $i < $c; $i++ ) {
            $ch = $parts[ $i ][0] ?? '';
            $rest = substr( $parts[ $i ], 1 );
            $val = $args[ $arg_idx ] ?? '';
            if ( 'd' === $ch ) {
                $result .= (int) $val . $rest;
            } elseif ( 's' === $ch ) {
                $result .= "'" . addslashes( (string) $val ) . "'" . $rest;
            } elseif ( 'f' === $ch ) {
                $result .= (float) $val . $rest;
            } else {
                $result .= '%' . $parts[ $i ];
            }
            if ( in_array( $ch, array( 'd', 's', 'f' ), true ) ) {
                $arg_idx++;
            }
        }
        return $result;
    }

    public function query( $sql ) {
        if ( preg_match( '/^\s*(START TRANSACTION|COMMIT|ROLLBACK)\s*;?\s*$/i', $sql ) ) {
            return true;
        }
        if ( preg_match( '/^UPDATE (\S+)\s+SET balance = balance ([+-]) ([\d.]+)\s+WHERE user_id = (\d+)/is', $sql, $m ) ) {
            $table  = $m[1];
            $op     = $m[2];
            $amount = (float) $m[3];
            $user   = (int) $m[4];
            if ( ! isset( $this->tables[ $table ] ) ) {
                return 0;
            }
            foreach ( $this->tables[ $table ] as $id => $row ) {
                if ( (int) $row['user_id'] !== $user ) {
                    continue;
                }
                $new_balance = '+' === $op
                    ? (float) $row['balance'] + $amount
                    : (float) $row['balance'] - $amount;
                if ( $new_balance < 0 ) {
                    return 0;
                }
                $this->tables[ $table ][ $id ]['balance'] = number_format( $new_balance, 4, '.', '' );
                return 1;
            }
            return 0;
        }
        return 0;
    }

    public function get_row( $sql ) {
        if ( preg_match( '/SELECT (.+) FROM (\S+) WHERE user_id = (\d+)/i', $sql, $m ) ) {
            $table = $m[2];
            $user  = (int) $m[3];
            if ( ! isset( $this->tables[ $table ] ) ) {
                return null;
            }
            foreach ( $this->tables[ $table ] as $row ) {
                if ( (int) $row['user_id'] === $user ) {
                    return (object) $row;
                }
            }
        }
        return null;
    }

    public function get_results( $sql, $output = OBJECT ) {
        if ( preg_match( '/FROM (\S+)\s+WHERE user_id = (\d+)/i', $sql, $m ) ) {
            $table = $m[1];
            $user  = (int) $m[2];
            $rows  = array();
            if ( isset( $this->tables[ $table ] ) ) {
                foreach ( $this->tables[ $table ] as $row ) {
                    if ( (int) $row['user_id'] === $user ) {
                        $rows[] = $row;
                    }
                }
            }
            usort( $rows, function ( $a, $b ) { return $b['id'] - $a['id']; } );
            return array_map( function ( $r ) { return (object) $r; }, $rows );
        }
        return array();
    }

    public function get_var( $sql ) {
        $rows = $this->get_results( $sql );
        return count( $rows );
    }

    public function insert( $table, $data, $format = null ) {
        if ( ! isset( $this->tables[ $table ] ) ) {
            $this->tables[ $table ] = array();
            $this->ai[ $table ] = 0;
        }
        $this->ai[ $table ]++;
        $id = $this->ai[ $table ];
        $data['id'] = $id;
        $data['created_at'] = date( 'Y-m-d H:i:s' );
        $this->tables[ $table ][ $id ] = $data;
        $this->insert_id = $id;
        return true;
    }
}

$GLOBALS['_arp_shortcodes']  = array();
$GLOBALS['_arp_options']     = array();
$GLOBALS['_arp_transients']  = array();
$wpdb = new GatewayWpdbStub();

require_once dirname( __DIR__ ) . '/includes/class-arp-wallet.php';
require_once dirname( __DIR__ ) . '/includes/class-arp-gateway.php';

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

function render_wallet() {
    return call_user_func( $GLOBALS['_arp_shortcodes']['arvan_wallet'] );
}

function flash_message() {
    global $wpdb;
    $flash = get_transient( 'arp_flash_' . get_current_user_id() );
    return is_array( $flash ) ? $flash['message'] : '';
}

function is_wp_error_msg( $v ) {
    return is_a( $v, 'WP_Error' ) ? $v->get_error_message() : '';
}

/* ════════════════════════════════════════════════════════════════════ */
/* TEST 1: Shortcode is registered and renders the top-up form          */
/* ════════════════════════════════════════════════════════════════════ */
echo "\n═══ TEST 1: Top-up form markup ═══\n";

Arvan_Reseller_Gateway::init();
check( 'arvan_wallet shortcode registered', isset( $GLOBALS['_arp_shortcodes']['arvan_wallet'] ) );

$html = render_wallet();
check( 'form renders', false !== strpos( $html, '<form method="post"' ) );
check( 'amount input present', false !== strpos( $html, 'name="arp_topup_amount"' ) );
check( 'nonce field present', false !== strpos( $html, 'name="arp_topup_nonce"' ) );

// Regression: the submit button must carry a REAL name attribute, not a
// fragment buried inside the class attribute.
check(
    'submit button has name="arp_topup_submit" as a real attribute',
    1 === preg_match( '/<button[^>]*name="arp_topup_submit"[^>]*>/', $html )
);
check(
    'button class attribute does NOT contain "name="',
    ! preg_match( '/class="[^"]*name="/', $html )
);
check(
    'submit button also carries value="1"',
    1 === preg_match( '/<button[^>]*name="arp_topup_submit"[^>]*value="1"[^>]*>/', $html )
);

// Balance display starts at zero for a fresh wallet.
check( 'dashboard shows $0.00 balance', false !== strpos( $html, '$0.00' ) );

/* ════════════════════════════════════════════════════════════════════ */
/* TEST 2: Simulated POST credits the wallet and flashes a message      */
/* ════════════════════════════════════════════════════════════════════ */
echo "\n═══ TEST 2: POST top-up flow ═══\n";

$_POST['arp_topup_submit'] = '1';
$_POST['arp_topup_nonce']  = 'test-nonce';
$_POST['arp_topup_amount'] = '50';

$html = render_wallet();

check( 'wallet credited to 50.0000', '50.0000' === Arvan_Reseller_Wallet::get_balance( 1 ), (string) Arvan_Reseller_Wallet::get_balance( 1 ) );
check( 'transaction logged (type topup)', 'topup' === ( Arvan_Reseller_Wallet::get_transactions( 1 )[0]->type ?? '' ) );
check( 'dashboard renders the success toast (flash was set by handle_topup)', false !== strpos( $html, 'Successfully added 50.00 to your wallet.' ), 'toast text missing' );
check( 'flash consumed after render (not sticky)', ! get_transient( 'arp_flash_' . get_current_user_id() ) );
check( 'dashboard re-renders $50.00 balance', false !== strpos( $html, '$50.00' ) );

/* ════════════════════════════════════════════════════════════════════ */
/* TEST 3: Invalid amount stays silent (by design)                      */
/* ════════════════════════════════════════════════════════════════════ */
echo "\n═══ TEST 3: Invalid amount guard ═══\n";

unset( $_POST['arp_topup_submit'], $_POST['arp_topup_nonce'], $_POST['arp_topup_amount'] );
$_POST['arp_topup_submit'] = '1';
$_POST['arp_topup_nonce']  = 'test-nonce';
$_POST['arp_topup_amount'] = '0';

render_wallet();

check( 'amount 0 leaves balance untouched', '50.0000' === Arvan_Reseller_Wallet::get_balance( 1 ), (string) Arvan_Reseller_Wallet::get_balance( 1 ) );
check( 'amount 0 sets no flash message', '' === flash_message(), flash_message() );

/* ════════════════════════════════════════════════════════════════════ */
/* TEST 4: History signs — topup must render positive, debit negative    */
/* ════════════════════════════════════════════════════════════════════ */
echo "\n═══ TEST 4: History view signs ═══\n";

// Wallet currently holds 50.0000 from the TEST 2 top-up. Debit 20 so the
// history holds both a credit-side (topup) and a debit-side (debit) row.
$debit = Arvan_Reseller_Wallet::debit( 1, 20.0, 'Buy service' );
check( 'setup debit succeeds', true === $debit, is_wp_error_msg( $debit ) );

$_GET['arp_mode'] = 'history';
$history = render_wallet();
unset( $_GET['arp_mode'] );

check( 'history view rendered', false !== strpos( $history, 'Transaction History' ) );

// Regression: the 50 top-up must NOT appear as a negative debit.
check( 'topup shown as +$50.00', false !== strpos( $history, '+$50.00' ) );
check( 'topup NOT shown as -$50.00', false === strpos( $history, '-$50.00' ) );
check( 'debit shown as -$20.00', false !== strpos( $history, '-$20.00' ) );
check( 'topup row has Credit badge', preg_match( '/Top-up|Credit/', $history ) === 1 );
check( 'history still shows success colors for credit', false !== strpos( $history, 'text-success-600' ) );
check( 'history shows danger color for debit', false !== strpos( $history, 'text-danger-600' ) );

/* ─── Results ──────────────────────────────────────────────────────── */

echo "\nRESULTS: {$passes} passed, " . count( $failures ) . " failed\n";
if ( $failures ) {
    foreach ( $failures as $f ) {
        echo "  ❌ {$f}\n";
    }
    exit( 1 );
}
echo "✅ All tests passed!\n";
