<?php
/**
 * Test suite: Shortcodes — CDN, Object Storage, VPS configurator.
 *
 * Tests render output, RTL support, plan data, price calculation, and provisioning flow.
 * Updated for Tailwind CSS + Sorkhab Design System.
 * Run: php arvan-reseller-plugin/tests/test-shortcodes.php
 */

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../../' );
}
if ( ! defined( 'OBJECT' ) ) { define( 'OBJECT', 'OBJECT' ); }
if ( ! defined( 'ARRAY_A' ) ) { define( 'ARRAY_A', 'ARRAY_A' ); }
if ( ! defined( 'ARRAY_N' ) ) { define( 'ARRAY_N', 'ARRAY_N' ); }
if ( ! defined( 'ARP_PLUGIN_DIR' ) ) { define( 'ARP_PLUGIN_DIR', __DIR__ . '/../' ); }

/* ─── Translation stubs ─────────────────────────────────────── */
if ( ! function_exists( '__' ) ) { function __( $t, $d = 'default' ) { return $t; } }
if ( ! function_exists( '_e' ) ) { function _e( $t, $d = 'default' ) { echo $t; } }
if ( ! function_exists( '_n' ) ) { function _n( $s, $p, $n, $d = 'default' ) { return $n === 1 ? $s : $p; } }
if ( ! function_exists( 'esc_html__' ) ) { function esc_html__( $t, $d = 'default' ) { return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_html_e' ) ) { function esc_html_e( $t, $d = 'default' ) { echo htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_attr__' ) ) { function esc_attr__( $t, $d = 'default' ) { return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_attr_e' ) ) { function esc_attr_e( $t, $d = 'default' ) { echo htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $u ) { return (string) $u; } }
if ( ! function_exists( 'esc_js' ) ) { function esc_js( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'wp_json_encode' ) ) { function wp_json_encode( $d ) { return json_encode( $d ); } }

/* ─── WP stubs ─────────────────────────────────────────────── */
$GLOBALS['_arp_test_options'] = array();

if ( ! function_exists( 'get_option' ) ) { function get_option( $o, $d = false ) { return isset( $GLOBALS['_arp_test_options'][ $o ] ) ? $GLOBALS['_arp_test_options'][ $o ] : $d; } }
if ( ! function_exists( 'update_option' ) ) { function update_option( $o, $v ) { $GLOBALS['_arp_test_options'][ $o ] = $v; } }
if ( ! function_exists( 'is_user_logged_in' ) ) { function is_user_logged_in() { return true; } }
if ( ! function_exists( 'get_current_user_id' ) ) { function get_current_user_id() { return 1; } }
if ( ! function_exists( 'wp_login_url' ) ) { function wp_login_url( $r = '' ) { return '/wp-login.php'; } }
if ( ! function_exists( 'wp_verify_nonce' ) ) { function wp_verify_nonce( $n, $a ) { return true; } }
if ( ! function_exists( 'wp_nonce_field' ) ) { function wp_nonce_field( $a, $n ) { echo '<input type="hidden" name="' . esc_attr( $n ) . '" value="1" />'; } }
if ( ! function_exists( 'add_shortcode' ) ) { function add_shortcode( $tag, $cb ) { $GLOBALS['_arp_shortcodes'][ $tag ] = $cb; } }
if ( ! function_exists( 'add_action' ) ) { function add_action( $t, $cb, $p = 10, $a = 1 ) {} }
if ( ! function_exists( 'shortcode_atts' ) ) { function shortcode_atts( $d, $a, $s = '' ) { return array_merge( $d, $a ); } }
if ( ! function_exists( 'sanitize_text_field' ) ) { function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); } }
if ( ! function_exists( 'wp_unslash' ) ) { function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( $v ); } }
if ( ! function_exists( 'add_query_arg' ) ) { function add_query_arg( $k, $v, $url = '' ) { return $url . '?' . $k . '=' . $v; } }
if ( ! function_exists( 'remove_query_arg' ) ) { function remove_query_arg( $k, $url = '' ) { return $url; } }
if ( ! function_exists( 'is_rtl' ) ) { function is_rtl() { return false; } }
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $v ) { return $v instanceof WP_Error; } }
if ( ! class_exists( 'WP_Error' ) ) { class WP_Error { private $code, $message; public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; } public function get_error_message() { return $this->message; } } }
if ( ! function_exists( 'checked' ) ) { function checked( $a, $b, $echo = true ) { $r = ( $a == $b ) ? ' checked="checked"' : ''; if ( $echo ) echo $r; return $r; } }
if ( ! function_exists( 'selected' ) ) { function selected( $a, $b, $echo = true ) { $r = ( $a == $b ) ? ' selected="selected"' : ''; if ( $echo ) echo $r; return $r; } }
if ( ! function_exists( 'set_transient' ) ) { function set_transient( $n, $v, $e = 0 ) {} }

/* ─── API class stub ──────────────────────────────────────── */
if ( ! class_exists( 'Arvan_Reseller_Arvan_Api', false ) ) {
    class Arvan_Reseller_Arvan_Api {
        public static function list_cloud_server_plans() {
            return array( 'data' => array(
                array( 'id' => 'vs-s', 'name' => 'vServer S', 'vcpus' => 2, 'ram' => 2, 'disk' => 40, 'price' => 9.00, 'region' => 'ir-thr', 'description' => '2 vCPU, 2 GB RAM, 40 GB SSD' ),
                array( 'id' => 'vs-m', 'name' => 'vServer M', 'vcpus' => 4, 'ram' => 4, 'disk' => 80, 'price' => 18.00, 'region' => 'ir-thr', 'description' => '4 vCPU, 4 GB RAM, 80 GB SSD' ),
                array( 'id' => 'vs-l', 'name' => 'vServer L', 'vcpus' => 8, 'ram' => 8, 'disk' => 160, 'price' => 36.00, 'region' => 'ir-thr', 'description' => '8 vCPU, 8 GB RAM, 160 GB SSD' ),
            ) );
        }
        public static function list_cdn_plans() {
            return array( 'data' => array(
                array( 'id' => 'cdn-basic', 'name' => 'CDN Basic', 'bandwidth' => 100, 'price' => 5.00, 'description' => '100 GB bandwidth' ),
                array( 'id' => 'cdn-pro', 'name' => 'CDN Pro', 'bandwidth' => 500, 'price' => 20.00, 'description' => '500 GB bandwidth' ),
                array( 'id' => 'cdn-enterprise', 'name' => 'CDN Enterprise', 'bandwidth' => 2000, 'price' => 60.00, 'description' => '2 TB bandwidth' ),
            ) );
        }
        public static function list_object_storage_plans() {
            return array( 'data' => array(
                array( 'id' => 'oss-s', 'name' => 'Object Storage S', 'storage' => 50, 'price' => 3.00, 'description' => '50 GB storage' ),
                array( 'id' => 'oss-m', 'name' => 'Object Storage M', 'storage' => 200, 'price' => 10.00, 'description' => '200 GB storage' ),
                array( 'id' => 'oss-l', 'name' => 'Object Storage L', 'storage' => 1000, 'price' => 40.00, 'description' => '1 TB storage' ),
                array( 'id' => 'oss-xl', 'name' => 'Object Storage XL', 'storage' => 5000, 'price' => 150.00, 'description' => '5 TB storage' ),
            ) );
        }
    }
}

/* ─── Mock $wpdb ──────────────────────────────────────────── */
class Mock_wpdb {
    public $prefix = 'wp_';
    public function get_row( $q, $o = null ) { return null; }
    public function get_var( $q ) { return null; }
    public function get_results( $q ) { return array(); }
    public function prepare( $q ) { return $q; }
    public function insert( $t, $d, $f = array() ) { $this->insert_id = 1; return true; }
    public function update( $t, $d, $w, $f = array(), $fw = array() ) { return 1; }
    public function query( $q ) { return 1; }
    public function show_tables( $pattern ) { return array(); }
}
global $wpdb;
$wpdb = new Mock_wpdb();

/* ─── Load classes ──────────────────────────────────────────── */
require_once __DIR__ . '/../includes/class-arp-wallet.php';
require_once __DIR__ . '/../includes/class-arp-services.php';
require_once __DIR__ . '/../includes/class-arp-products.php';

/* ─── Test runner ───────────────────────────────────────────── */
$passed = 0;
$failed = 0;
$errors = array();

function ts_assert( $cond, $msg, &$p, &$f, &$e ) {
    if ( $cond ) { $p++; echo "  ✅ {$msg}\n"; }
    else { $f++; $e[] = $msg; echo "  ❌ FAIL: {$msg}\n"; }
}

/* ====================================================================== */
/* TEST 1: Shortcodes registered                                          */
/* ====================================================================== */
echo "\n═══ TEST 1: Shortcodes registered ═══\n";
$GLOBALS['_arp_shortcodes'] = array();
Arvan_Reseller_Products::init();

ts_assert( isset( $GLOBALS['_arp_shortcodes']['arvan_products'] ), 'arvan_products registered', $passed, $failed, $errors );
ts_assert( isset( $GLOBALS['_arp_shortcodes']['arvan_order'] ), 'arvan_order registered', $passed, $failed, $errors );
ts_assert( isset( $GLOBALS['_arp_shortcodes']['arvan_my_services'] ), 'arvan_my_services registered', $passed, $failed, $errors );
ts_assert( isset( $GLOBALS['_arp_shortcodes']['arvan_cdn'] ), 'arvan_cdn registered', $passed, $failed, $errors );
ts_assert( isset( $GLOBALS['_arp_shortcodes']['arvan_object_storage'] ), 'arvan_object_storage registered', $passed, $failed, $errors );
ts_assert( isset( $GLOBALS['_arp_shortcodes']['arvan_vps'] ), 'arvan_vps registered', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 2: CDN pricing renders                                            */
/* ====================================================================== */
echo "\n═══ TEST 2: CDN pricing renders ═══\n";
$GLOBALS['_arp_test_options']['arp_margin_percentage'] = 10;
$html = call_user_func( $GLOBALS['_arp_shortcodes']['arvan_cdn'] );

ts_assert( strpos( $html, 'grid grid-cols' ) !== false, 'CDN grid container present', $passed, $failed, $errors );
ts_assert( strpos( $html, 'CDN Basic' ) !== false, 'CDN Basic plan listed', $passed, $failed, $errors );
ts_assert( strpos( $html, 'CDN Pro' ) !== false, 'CDN Pro plan listed', $passed, $failed, $errors );
ts_assert( strpos( $html, 'CDN Enterprise' ) !== false, 'CDN Enterprise plan listed', $passed, $failed, $errors );
ts_assert( strpos( $html, '100 GB' ) !== false, 'Basic bandwidth 100 GB shown', $passed, $failed, $errors );
ts_assert( strpos( $html, 'rounded-card' ) !== false, 'CDN card has rounded-card class', $passed, $failed, $errors );
ts_assert( strpos( $html, 'id="arp-cdn-configurator"' ) !== false, 'CDN live configurator present', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 3: CDN price with margin                                          */
/* ====================================================================== */
echo "\n═══ TEST 3: CDN price with margin ═══\n";
ts_assert( strpos( $html, '5.50' ) !== false, 'CDN Basic price with 10% margin (5.50)', $passed, $failed, $errors );
ts_assert( strpos( $html, '22.00' ) !== false, 'CDN Pro price with 10% margin (22.00)', $passed, $failed, $errors );
ts_assert( strpos( $html, '66.00' ) !== false, 'CDN Enterprise price with 10% margin (66.00)', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 4: Object Storage pricing renders                                 */
/* ====================================================================== */
echo "\n═══ TEST 4: Object Storage pricing renders ═══\n";
$html = call_user_func( $GLOBALS['_arp_shortcodes']['arvan_object_storage'] );

ts_assert( strpos( $html, 'grid grid-cols' ) !== false, 'OSS grid container present', $passed, $failed, $errors );
ts_assert( strpos( $html, 'Object Storage S' ) !== false, 'OSS-S plan listed', $passed, $failed, $errors );
ts_assert( strpos( $html, 'Object Storage M' ) !== false, 'OSS-M plan listed', $passed, $failed, $errors );
ts_assert( strpos( $html, 'Object Storage L' ) !== false, 'OSS-L plan listed', $passed, $failed, $errors );
ts_assert( strpos( $html, 'Object Storage XL' ) !== false, 'OSS-XL plan listed', $passed, $failed, $errors );
ts_assert( strpos( $html, 'rounded-card' ) !== false, 'OSS card has rounded-card class', $passed, $failed, $errors );
ts_assert( strpos( $html, 'id="arp-oss-configurator"' ) !== false, 'OSS live configurator present', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 5: Object Storage price with margin                               */
/* ====================================================================== */
echo "\n═══ TEST 5: Object Storage price with margin ═══\n";
ts_assert( strpos( $html, '3.30' ) !== false, 'OSS-S price with 10% margin (3.30)', $passed, $failed, $errors );
ts_assert( strpos( $html, '11.00' ) !== false, 'OSS-M price with 10% margin (11.00)', $passed, $failed, $errors );
ts_assert( strpos( $html, '44.00' ) !== false, 'OSS-L price with 10% margin (44.00)', $passed, $failed, $errors );
ts_assert( strpos( $html, '165.00' ) !== false, 'OSS-XL price with 10% margin (165.00)', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 6: VPS configurator renders                                       */
/* ====================================================================== */
echo "\n═══ TEST 6: VPS configurator renders ═══\n";
$html = call_user_func( $GLOBALS['_arp_shortcodes']['arvan_vps'] );

ts_assert( strpos( $html, 'arp-wrap' ) !== false, 'VPS wrap present', $passed, $failed, $errors );
ts_assert( strpos( $html, 'space-y-5' ) !== false, 'VPS configurator form present', $passed, $failed, $errors );
ts_assert( strpos( $html, 'VPS Configurator' ) !== false || strpos( $html, 'CPU' ) !== false, 'VPS Configurator heading', $passed, $failed, $errors );
ts_assert( strpos( $html, 'Order Summary' ) !== false, 'VPS summary section present', $passed, $failed, $errors );
ts_assert( strpos( $html, 'arp_vps_cpu' ) !== false, 'CPU radio buttons present', $passed, $failed, $errors );
ts_assert( strpos( $html, 'arp_vps_ram' ) !== false, 'RAM radio buttons present', $passed, $failed, $errors );
ts_assert( strpos( $html, 'arp_vps_disk' ) !== false, 'Disk radio buttons present', $passed, $failed, $errors );

// Regression: live selection — options carry data attrs, summary/total/order
// fields have IDs the JS updates, and the order form always renders.
ts_assert( strpos( $html, 'id="arp-vps-configurator"' ) !== false, 'VPS configurator root has id', $passed, $failed, $errors );
ts_assert( strpos( $html, 'data-label=' ) !== false, 'VPS options carry data-label', $passed, $failed, $errors );
ts_assert( strpos( $html, 'data-price=' ) !== false, 'VPS options carry data-price', $passed, $failed, $errors );
ts_assert( strpos( $html, 'id="arp-vps-sum-cpu"' ) !== false && strpos( $html, 'id="arp-vps-sum-ram"' ) !== false && strpos( $html, 'id="arp-vps-sum-disk"' ) !== false, 'VPS summary rows have ids', $passed, $failed, $errors );
ts_assert( strpos( $html, 'id="arp-vps-total"' ) !== false, 'VPS total has id', $passed, $failed, $errors );
ts_assert( strpos( $html, 'id="arp-vps-h-cpu"' ) !== false && strpos( $html, 'id="arp-vps-h-ram"' ) !== false && strpos( $html, 'id="arp-vps-h-disk"' ) !== false, 'VPS order hidden inputs have ids', $passed, $failed, $errors );
ts_assert( strpos( $html, 'arp-vps-configurator' ) !== false && strpos( $html, 'addEventListener' ) !== false, 'VPS live-update script present', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 7: VPS default configuration                                      */
/* ====================================================================== */
echo "\n═══ TEST 7: VPS default config ═══\n";
ts_assert( strpos( $html, '13.20' ) !== false, 'VPS default total with margin (13.20)', $passed, $failed, $errors );
ts_assert( strpos( $html, '2 vCPU' ) !== false, 'Default CPU is 2 vCPU', $passed, $failed, $errors );
ts_assert( strpos( $html, '2 GB' ) !== false, 'Default RAM is 2 GB', $passed, $failed, $errors );
ts_assert( strpos( $html, '40 GB SSD' ) !== false, 'Default Disk is 40 GB SSD', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 8: VPS radio button options exist                                 */
/* ====================================================================== */
echo "\n═══ TEST 8: VPS radio options ═══\n";
ts_assert( strpos( $html, 'value="1"' ) !== false, '1 vCPU option exists', $passed, $failed, $errors );
ts_assert( strpos( $html, 'value="4"' ) !== false, '4 vCPU option exists', $passed, $failed, $errors );
ts_assert( strpos( $html, 'value="8"' ) !== false, '8 vCPU option exists', $passed, $failed, $errors );
ts_assert( strpos( $html, 'value="16"' ) !== false, '16 vCPU option exists', $passed, $failed, $errors );
ts_assert( strpos( $html, '32 GB' ) !== false, '32 GB RAM option exists', $passed, $failed, $errors );
ts_assert( strpos( $html, '320 GB SSD' ) !== false, '320 GB SSD option exists', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 9: RTL direction attribute                                        */
/* ====================================================================== */
echo "\n═══ TEST 9: RTL direction ═══\n";
$cdn_html = call_user_func( $GLOBALS['_arp_shortcodes']['arvan_cdn'] );
ts_assert( strpos( $cdn_html, 'dir="' ) !== false, 'CDN has dir attribute', $passed, $failed, $errors );

$oss_html = call_user_func( $GLOBALS['_arp_shortcodes']['arvan_object_storage'] );
ts_assert( strpos( $oss_html, 'dir="' ) !== false, 'OSS has dir attribute', $passed, $failed, $errors );

ts_assert( strpos( $html, 'dir="' ) !== false, 'VPS has dir attribute', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 10: Tailwind + Sorkhab design classes present                     */
/* ====================================================================== */
echo "\n═══ TEST 10: Tailwind + Sorkhab design classes ═══\n";
ts_assert( strpos( $cdn_html, 'bg-gradient-to-l' ) !== false, 'CDN uses gradient header', $passed, $failed, $errors );
ts_assert( strpos( $cdn_html, 'shadow-card' ) !== false, 'CDN uses shadow-card', $passed, $failed, $errors );
ts_assert( strpos( $oss_html, 'bg-gradient-to-l' ) !== false, 'OSS uses gradient header', $passed, $failed, $errors );
ts_assert( strpos( $html, 'bg-sorkhab-500' ) !== false, 'VPS uses sorkhab-500 color', $passed, $failed, $errors );
ts_assert( strpos( $html, 'border-sorkhab-500' ) !== false, 'VPS uses sorkhab border', $passed, $failed, $errors );
ts_assert( strpos( $html, 'shadow-glow' ) !== false, 'VPS uses shadow-glow', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 10b: VPS price breakdown + success message                        */
/* ====================================================================== */
echo "\n═══ TEST 10b: VPS price breakdown + success message ═══\n";
ts_assert( strpos( $html, 'Base Price' ) !== false, 'VPS summary shows Base Price row', $passed, $failed, $errors );
ts_assert( strpos( $html, 'Reseller Margin' ) !== false, 'VPS summary shows Reseller Margin row', $passed, $failed, $errors );
ts_assert( strpos( $html, 'id="arp-vps-sum-base"' ) !== false, 'VPS base price row has id', $passed, $failed, $errors );
ts_assert( strpos( $html, 'id="arp-vps-sum-margin"' ) !== false, 'VPS margin row has id', $passed, $failed, $errors );

$src = file_get_contents( __DIR__ . '/../includes/class-arp-products.php' );
ts_assert( strpos( $src, 'Your VPS has been ordered successfully!' ) !== false, 'VPS success flash block exists', $passed, $failed, $errors );
ts_assert( strpos( $src, 'View My Services' ) !== false, 'VPS success block links to My Services', $passed, $failed, $errors );
ts_assert( strpos( $src, 'my_services_url' ) !== false, 'VPS success block resolves My Services URL', $passed, $failed, $errors );
ts_assert( strpos( $src, "'config'" ) !== false && strpos( $src, "'amount'" ) !== false && strpos( $src, "'balance'" ) !== false, 'handle_vps_order returns config/amount/balance', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 10c: CDN + OSS live plan selection                                */
/* ====================================================================== */
echo "\n═══ TEST 10c: CDN + OSS live plan selection ═══\n";
ts_assert( strpos( $cdn_html, 'id="arp-cdn-configurator"' ) !== false, 'CDN live configurator present', $passed, $failed, $errors );
ts_assert( strpos( $cdn_html, 'data-slug=' ) !== false && strpos( $cdn_html, 'data-price=' ) !== false, 'CDN plan cards carry data-slug/data-price', $passed, $failed, $errors );
ts_assert( strpos( $cdn_html, 'id="arp-cdn-sum-name"' ) !== false && strpos( $cdn_html, 'id="arp-cdn-sum-bandwidth"' ) !== false && strpos( $cdn_html, 'id="arp-cdn-sum-price"' ) !== false, 'CDN summary rows have ids', $passed, $failed, $errors );
ts_assert( strpos( $cdn_html, 'id="arp-cdn-h-plan"' ) !== false, 'CDN order hidden plan input synced by JS', $passed, $failed, $errors );
ts_assert( strpos( $cdn_html, 'arp_cdn_select' ) !== false, 'CDN plan radio selector present', $passed, $failed, $errors );
ts_assert( strpos( $cdn_html, 'arp-cdn-configurator' ) !== false && strpos( $cdn_html, 'addEventListener' ) !== false, 'CDN live-update script present', $passed, $failed, $errors );

ts_assert( strpos( $oss_html, 'id="arp-oss-configurator"' ) !== false, 'OSS live configurator present', $passed, $failed, $errors );
ts_assert( strpos( $oss_html, 'data-slug=' ) !== false && strpos( $oss_html, 'data-price=' ) !== false, 'OSS plan cards carry data-slug/data-price', $passed, $failed, $errors );
ts_assert( strpos( $oss_html, 'id="arp-oss-sum-name"' ) !== false && strpos( $oss_html, 'id="arp-oss-sum-storage"' ) !== false && strpos( $oss_html, 'id="arp-oss-sum-price"' ) !== false, 'OSS summary rows have ids', $passed, $failed, $errors );
ts_assert( strpos( $oss_html, 'id="arp-oss-h-plan"' ) !== false, 'OSS order hidden plan input synced by JS', $passed, $failed, $errors );
ts_assert( strpos( $oss_html, 'arp_oss_select' ) !== false, 'OSS plan radio selector present', $passed, $failed, $errors );
ts_assert( strpos( $oss_html, 'arp-oss-configurator' ) !== false && strpos( $oss_html, 'addEventListener' ) !== false, 'OSS live-update script present', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 10d: Live form validation (domain + bucket)                       */
/* ====================================================================== */
echo "\n═══ TEST 10d: Live form validation ═══\n";
ts_assert( strpos( $cdn_html, 'id="arp-cdn-domain-error"' ) !== false, 'CDN domain error element present', $passed, $failed, $errors );
ts_assert( strpos( $cdn_html, 'id="arp-cdn-submit"' ) !== false, 'CDN submit button has id for JS', $passed, $failed, $errors );
ts_assert( strpos( $cdn_html, 'validateDomain' ) !== false && strpos( $cdn_html, 'cleanHost' ) !== false, 'CDN domain validation JS present', $passed, $failed, $errors );
ts_assert( strpos( $cdn_html, 'submitBtn.disabled' ) !== false, 'CDN submit disabled while domain invalid', $passed, $failed, $errors );

ts_assert( strpos( $oss_html, 'id="arp-oss-name-error"' ) !== false, 'OSS bucket error element present', $passed, $failed, $errors );
ts_assert( strpos( $oss_html, 'id="arp-oss-submit"' ) !== false, 'OSS submit button has id for JS', $passed, $failed, $errors );
ts_assert( strpos( $oss_html, 'validateBucket' ) !== false && strpos( $oss_html, '/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/' ) !== false, 'OSS bucket validation JS present (S3 rule)', $passed, $failed, $errors );
ts_assert( strpos( $oss_html, 'submitBtn.disabled' ) !== false, 'OSS submit disabled while bucket invalid', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 10e: Plan selection persisted in the URL (pushState + preselect)  */
/* ====================================================================== */
echo "\n═══ TEST 10e: Plan selection in URL ═══\n";
ts_assert( strpos( $cdn_html, 'history.pushState' ) !== false && strpos( $cdn_html, "searchParams.set('arp_cdn'" ) !== false, 'CDN writes ?arp_cdn= to URL on plan click', $passed, $failed, $errors );
ts_assert( strpos( $oss_html, 'history.pushState' ) !== false && strpos( $oss_html, "searchParams.set('arp_oss'" ) !== false, 'OSS writes ?arp_oss= to URL on plan click', $passed, $failed, $errors );

// A refresh with ?arp_cdn=cdn-pro must preselect CDN Pro on the live panel.
$_GET['arp_cdn'] = 'cdn-pro';
$cdn_presel = call_user_func( $GLOBALS['_arp_shortcodes']['arvan_cdn'] );
ts_assert( preg_match( '/value="cdn-pro"\s+checked=/', $cdn_presel ) === 1, 'CDN Pro preselected from ?arp_cdn=cdn-pro', $passed, $failed, $errors );
ts_assert( strpos( $cdn_presel, 'id="arp-cdn-sum-name">CDN Pro</span>' ) !== false, 'CDN summary reflects preselected plan', $passed, $failed, $errors );
ts_assert( strpos( $cdn_presel, 'Order Summary' ) !== false, 'Preselection still renders the live panel', $passed, $failed, $errors );
unset( $_GET['arp_cdn'] );

$_GET['arp_oss'] = 'oss-m';
$oss_presel = call_user_func( $GLOBALS['_arp_shortcodes']['arvan_object_storage'] );
ts_assert( preg_match( '/value="oss-m"\s+checked=/', $oss_presel ) === 1, 'OSS-M preselected from ?arp_oss=oss-m', $passed, $failed, $errors );
ts_assert( strpos( $oss_presel, 'id="arp-oss-sum-name">Object Storage M</span>' ) !== false, 'OSS summary reflects preselected plan', $passed, $failed, $errors );
unset( $_GET['arp_oss'] );

/* ====================================================================== */
/* TEST 10f: My Services — cancel/delete with server-side validation      */
/* ====================================================================== */
echo "\n═══ TEST 10f: My Services cancel ═══\n";
$src = file_get_contents( __DIR__ . '/../includes/class-arp-products.php' );
ts_assert( strpos( $src, 'cancel_service' ) !== false, 'cancel_service method exists', $passed, $failed, $errors );
ts_assert( strpos( $src, "'arp_cancel_" ) !== false, 'cancel uses per-user nonce action', $passed, $failed, $errors );
ts_assert( strpos( $src, 'get_service' ) !== false && strpos( $src, 'update_status' ) !== false, 'cancel validates ownership (isolated get_service) + updates status', $passed, $failed, $errors );
ts_assert( strpos( $src, "'terminated'" ) !== false, 'cancelled services marked terminated', $passed, $failed, $errors );
ts_assert( strpos( $src, 'delete_server' ) !== false && strpos( $src, 'delete_domain' ) !== false && strpos( $src, 'delete_bucket' ) !== false, 'cancel deletes the real resource (VPS/CDN/OSS)', $passed, $failed, $errors );
ts_assert( strpos( $src, 'Actions' ) !== false && strpos( $src, 'arp-cancel-modal' ) !== false, 'cancel modal present', $passed, $failed, $errors );
ts_assert( strpos( $src, 'arp-cancel-open' ) !== false && strpos( $src, 'data-type' ) !== false && strpos( $src, 'data-resource' ) !== false && strpos( $src, 'data-created' ) !== false, 'cancel button carries service details for the modal', $passed, $failed, $errors );
ts_assert( strpos( $src, 'arp_service_nonce' ) !== false && strpos( $src, 'arp_cancel_service' ) !== false, 'cancel form fields present', $passed, $failed, $errors );

// Pro-rata refund for the unused portion of the billing period.
ts_assert( strpos( $src, 'refund_remaining_period' ) !== false, 'refund_remaining_period helper exists', $passed, $failed, $errors );
ts_assert( strpos( $src, 'get_meta' ) !== false && strpos( $src, 'estimate_monthly_price' ) !== false, 'refund reads stored monthly price with estimator fallback', $passed, $failed, $errors );
ts_assert( strpos( $src, "'Refund: %s (service cancelled)'" ) !== false && strpos( $src, "'refund'" ) !== false, 'refund credited to wallet as refund type and reported', $passed, $failed, $errors );
ts_assert( strpos( $src, 'refunded for unused time' ) !== false, 'success flash mentions the refunded amount', $passed, $failed, $errors );

$svc_src = file_get_contents( __DIR__ . '/../includes/class-arp-services.php' );
ts_assert( strpos( $svc_src, 'store_meta' ) !== false && strpos( $svc_src, 'monthly_price' ) !== false, 'provision stores monthly_price in service meta', $passed, $failed, $errors );
ts_assert( strpos( $svc_src, 'get_meta' ) !== false, 'Services::get_meta enforces ownership', $passed, $failed, $errors );
ts_assert( strpos( $svc_src, 'estimate_monthly_price' ) !== false, 'Services::estimate_monthly_price shared estimator exists', $passed, $failed, $errors );

$api_src = file_get_contents( __DIR__ . '/../includes/class-arp-arvan-api.php' );
ts_assert( strpos( $api_src, 'delete_domain' ) !== false && strpos( $api_src, "'/cdn/v2/domains/'" ) !== false, 'API: DELETE /cdn/v2/domains/{domain}', $passed, $failed, $errors );
ts_assert( strpos( $api_src, 'delete_bucket' ) !== false && strpos( $api_src, "'/oss/v1/buckets/'" ) !== false, 'API: DELETE /oss/v1/buckets/{name}', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 11: Login required                                                */
/* ====================================================================== */
echo "\n═══ TEST 11: Login required ═══\n";
$src = file_get_contents( __DIR__ . '/../includes/class-arp-products.php' );
ts_assert( strpos( $src, "require_login(" ) !== false, 'Shortcodes use require_login() guard', $passed, $failed, $errors );
ts_assert( substr_count( $src, 'require_login(' ) >= 6, 'require_login() called 6+ times (one per shortcode)', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 12: Provisioning flow                                             */
/* ====================================================================== */
echo "\n═══ TEST 12: CDN order processing ═══\n";
$src = file_get_contents( __DIR__ . '/../includes/class-arp-products.php' );
ts_assert( strpos( $src, 'handle_cdn_order' ) !== false, 'handle_cdn_order method exists', $passed, $failed, $errors );
ts_assert( strpos( $src, 'handle_oss_order' ) !== false, 'handle_oss_order method exists', $passed, $failed, $errors );
ts_assert( strpos( $src, 'handle_vps_order' ) !== false, 'handle_vps_order method exists', $passed, $failed, $errors );
ts_assert( strpos( $src, 'Arvan_Reseller_Services::provision_resource' ) !== false, 'Order flow provisions via Services (debit + API + resource ID)', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 13: All shortcodes produce non-empty output                       */
/* ====================================================================== */
echo "\n═══ TEST 13: Non-empty output ═══\n";
foreach ( $GLOBALS['_arp_shortcodes'] as $tag => $cb ) {
    $out = call_user_func( $cb );
    ts_assert( strlen( $out ) > 50, "{$tag} produces output (len: " . strlen( $out ) . ")", $passed, $failed, $errors );
}

/* ====================================================================== */
/* TEST 14: Responsive grid classes (Tailwind)                            */
/* ====================================================================== */
echo "\n═══ TEST 14: Responsive grid classes (Tailwind) ═══\n";
ts_assert( strpos( $cdn_html, 'grid grid-cols' ) !== false, 'CDN has Tailwind grid', $passed, $failed, $errors );
ts_assert( strpos( $oss_html, 'grid grid-cols' ) !== false, 'OSS has Tailwind grid', $passed, $failed, $errors );
ts_assert( strpos( $html, 'flex flex-wrap' ) !== false, 'VPS has flex-wrap options', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 15: CSS architecture — arp-frontend.css serves all styles        */
/* ====================================================================== */
echo "\n═══ TEST 15: CSS Architecture ═══\n";
$css_src = file_get_contents( __DIR__ . '/../assets/arp-frontend.css' );
ts_assert( strpos( $css_src, '--arp-primary-500' ) !== false, 'arp-frontend.css has Sorkhab design tokens', $passed, $failed, $errors );

// Regression (violet theme): primary colors must be driven by the --arp-primary-*
// palette so the admin color-theme override actually changes the storefront.
ts_assert( strpos( $css_src, 'background: var(--arp-primary-500)' ) !== false, 'arp-frontend.css primary buttons use CSS variable', $passed, $failed, $errors );
ts_assert( strpos( $css_src, 'color: var(--arp-primary-500)' ) !== false, 'arp-frontend.css primary text uses CSS variable', $passed, $failed, $errors );
ts_assert( false === strpos( $css_src, 'background: #0066ff' ), 'arp-frontend.css has no hardcoded primary background', $passed, $failed, $errors );
ts_assert( strpos( $css_src, 'arp-sorkhab-container' ) !== false, 'arp-frontend.css has .arp-sorkhab-container', $passed, $failed, $errors );
ts_assert( strpos( $css_src, 'sorkhab-card-header' ) !== false, 'arp-frontend.css has .sorkhab-card-header', $passed, $failed, $errors );
$gw_src = file_get_contents( __DIR__ . '/../includes/class-arp-gateway.php' );
ts_assert( strpos( $gw_src, 'arp-sorkhab-extra' ) !== false, 'Gateway injects Sorkhab extra styles ID', $passed, $failed, $errors );

/* ====================================================================== */
/* TEST 16: My Services — per-service usage log (ریزمصرف)                */
/* ====================================================================== */
echo "\n═══ TEST 16: My Services usage log ═══\n";

// Stub $wpdb that returns one service row + two usage-log rows so the
// usage view renders real data (services query has no usage_logs table).
global $wpdb;
$wpdb = new class {
    public $prefix = 'wp_';
    public $insert_id = 1;
    public function get_row( $q, $o = null ) { return null; }
    public function get_var( $q ) { return null; }
    public function prepare( $q ) { return $q; }
    public function insert( $t, $d, $f = array() ) { $this->insert_id = 1; return true; }
    public function update( $t, $d, $w, $f = array(), $fw = array() ) { return 1; }
    public function query( $q ) { return 1; }
    public function get_results( $q ) {
        if ( false !== strpos( (string) $q, 'arvan_usage_logs' ) ) {
            return array(
                (object) array( 'id' => 101, 'amount_deducted' => '0.0250', 'usage_data' => '{"hourly_rate":0.025,"monthly_price":18}', 'timestamp' => '2026-08-21 10:00:00' ),
                (object) array( 'id' => 102, 'amount_deducted' => '0.0250', 'usage_data' => '{"hourly_rate":0.025,"monthly_price":18}', 'timestamp' => '2026-08-21 11:00:00' ),
            );
        }
        return array(
            (object) array( 'id' => 7, 'resource_id' => 'vs-abc-123', 'product_type' => 'vServer S', 'status' => 'active', 'created_at' => '2026-08-21 09:00:00' ),
        );
    }
};

$services_html = call_user_func( $GLOBALS['_arp_shortcodes']['arvan_my_services'] );
ts_assert( strpos( $services_html, 'arp-usage-open' ) !== false, 'My Services renders a Usage toggle button per service', $passed, $failed, $errors );
ts_assert( strpos( $services_html, 'arp-usage-7' ) !== false, 'Usage row id bound to service id', $passed, $failed, $errors );
ts_assert( strpos( $services_html, 'Usage log' ) !== false, 'Usage log panel title rendered', $passed, $failed, $errors );
ts_assert( strpos( $services_html, '2026-08-21 10:00:00' ) !== false, 'Usage log shows entry timestamp', $passed, $failed, $errors );
ts_assert( strpos( $services_html, 'Total: $0.0500' ) !== false, 'Usage log sums deducted amounts (total)', $passed, $failed, $errors );
ts_assert( strpos( $services_html, '2 record(s)' ) !== false, 'Usage log shows record count', $passed, $failed, $errors );
ts_assert( strpos( $services_html, 'Hourly rate' ) !== false && strpos( $services_html, 'Monthly price' ) !== false, 'Usage log columns include hourly rate + monthly price', $passed, $failed, $errors );
ts_assert( strpos( $services_html, 'arp-usage-chart' ) !== false, 'Usage panel renders a daily consumption chart', $passed, $failed, $errors );
ts_assert( strpos( $services_html, 'Daily consumption' ) !== false, 'Usage chart is labelled as daily consumption', $passed, $failed, $errors );
ts_assert( strpos( $services_html, '08-21' ) !== false, 'Usage chart shows the day labels (MM-DD)', $passed, $failed, $errors );

// No usage records → friendly empty state instead of a broken table.
$wpdb = new class {
    public $prefix = 'wp_';
    public function get_var( $q ) { return 1; }
    public function get_results( $q ) {
        if ( false !== strpos( (string) $q, 'arvan_usage_logs' ) ) {
            return array();
        }
        return array(
            (object) array( 'id' => 8, 'resource_id' => 'cdn-x', 'product_type' => 'CDN Basic', 'status' => 'active', 'created_at' => '2026-08-21 09:00:00' ),
        );
    }
    public function prepare( $q ) { return $q; }
};
$empty_html = call_user_func( $GLOBALS['_arp_shortcodes']['arvan_my_services'] );
ts_assert( strpos( $empty_html, 'No usage records yet' ) !== false, 'My Services shows empty state when no usage logged', $passed, $failed, $errors );

// Pagination: 25 services → 3 pages (10 per page) with numbered links.
$wpdb = new class {
    public $prefix = 'wp_';
    public function get_var( $q ) { return 25; }
    public function get_results( $q ) {
        if ( false !== strpos( (string) $q, 'arvan_usage_logs' ) ) {
            return array();
        }
        $rows = array();
        for ( $i = 1; $i <= 10; $i++ ) {
            $rows[] = (object) array( 'id' => $i, 'resource_id' => 'vs-' . $i, 'product_type' => 'vServer S', 'status' => 'active', 'created_at' => '2026-08-21 09:00:00' );
        }
        return $rows;
    }
    public function prepare( $q ) { return $q; }
};
$paginated_html = call_user_func( $GLOBALS['_arp_shortcodes']['arvan_my_services'] );
ts_assert( strpos( $paginated_html, 'arp-pagination' ) !== false, 'My Services renders pagination when many services exist', $passed, $failed, $errors );
ts_assert( strpos( $paginated_html, 'arp_page=2' ) !== false && strpos( $paginated_html, 'arp_page=3' ) !== false, 'My Services pagination links cover all pages', $passed, $failed, $errors );
ts_assert( strpos( $paginated_html, 'Next' ) !== false, 'My Services pagination has a Next link', $passed, $failed, $errors );

ts_assert( false !== strpos( file_get_contents( __DIR__ . '/../includes/class-arp-services.php' ), 'count_user_services' ), 'Services model has count_user_services()', $passed, $failed, $errors );

$wpdb = new Mock_wpdb();

/* ====================================================================== */
/* Summary                                                                */
/* ====================================================================== */
echo "\n═══════════════════════════════════════════════════════\n";
echo "  Total: " . ( $passed + $failed ) . "  |  ✅ Passed: {$passed}  |  ❌ Failed: {$failed}\n";
echo "═══════════════════════════════════════════════════════\n";

if ( $failed > 0 ) {
    echo "\n  Failed tests:\n";
    foreach ( $errors as $e ) {
        echo "    → {$e}\n";
    }
    echo "\n";
    exit( 1 );
}

echo "\n  All tests passed!\n\n";
exit( 0 );
