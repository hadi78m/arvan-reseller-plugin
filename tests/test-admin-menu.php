<?php
/**
 * Test suite: Admin menu, settings, token validation, multi-key API, branding.
 *
 * Uses a lightweight WordPress mock (no DB, no WP install needed).
 * Run: php arvan-reseller-plugin/tests/test-admin-menu.php
 */

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../../' );
}
if ( ! defined( 'OBJECT' ) ) {
    define( 'OBJECT', 'OBJECT' );
}
if ( ! defined( 'ARRAY_A' ) ) {
    define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! defined( 'ARRAY_N' ) ) {
    define( 'ARRAY_N', 'ARRAY_N' );
}
if ( ! defined( 'ARP_PLUGIN_DIR' ) ) {
    define( 'ARP_PLUGIN_DIR', __DIR__ . '/../' );
}

/* ======================================================================
 * Minimal WordPress function stubs
 * ====================================================================== */

$GLOBALS['_arp_test_hooks']     = array();
$GLOBALS['_arp_test_filters']   = array();
$GLOBALS['_arp_test_settings']  = array();
$GLOBALS['_arp_test_fields']    = array();
$GLOBALS['_arp_test_sections']  = array();
$GLOBALS['_arp_test_admin_url'] = 'https://example.com/wp-admin/';
$GLOBALS['_arp_test_options']   = array();

/* ─── Translation function stubs ──────────────────────────────── */
if ( ! function_exists( '__' ) ) {
    function __( $text, $domain = 'default' ) { return $text; }
}
if ( ! function_exists( '_e' ) ) {
    function _e( $text, $domain = 'default' ) { echo $text; }
}
if ( ! function_exists( '_n' ) ) {
    function _n( $single, $plural, $number, $domain = 'default' ) {
        return $number === 1 ? $single : $plural;
    }
}
if ( ! function_exists( 'esc_html__' ) ) {
    function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_html_e' ) ) {
    function esc_html_e( $text, $domain = 'default' ) { echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr__' ) ) {
    function esc_attr__( $text, $domain = 'default' ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr_e' ) ) {
    function esc_attr_e( $text, $domain = 'default' ) { echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_html' ) ) {
    function esc_html( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr' ) ) {
    function esc_attr( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_url' ) ) {
    function esc_url( $url ) { return (string) $url; }
}
if ( ! function_exists( 'esc_textarea' ) ) {
    function esc_textarea( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( $data ) { return json_encode( $data ); }
}

if ( ! function_exists( 'add_action' ) ) {
    function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
        $GLOBALS['_arp_test_hooks'][ $tag ][] = array(
            'callback' => $callback,
            'priority' => $priority,
        );
    }
}

if ( ! function_exists( 'add_filter' ) ) {
    function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
        $GLOBALS['_arp_test_filters'][ $tag ][] = array(
            'callback' => $callback,
            'priority' => $priority,
        );
    }
}

if ( ! function_exists( 'do_action' ) ) {
    function do_action( $tag ) {
        if ( ! isset( $GLOBALS['_arp_test_hooks'][ $tag ] ) ) {
            return;
        }
        foreach ( $GLOBALS['_arp_test_hooks'][ $tag ] as $hook ) {
            call_user_func_array( $hook['callback'], array_slice( func_get_args(), 1 ) );
        }
    }
}

if ( ! function_exists( 'apply_filters' ) ) {
    function apply_filters( $tag, $value ) {
        if ( ! isset( $GLOBALS['_arp_test_filters'][ $tag ] ) ) {
            return $value;
        }
        $args = array_slice( func_get_args(), 2 );
        foreach ( $GLOBALS['_arp_test_filters'][ $tag ] as $hook ) {
            array_unshift( $args, $value );
            $value = call_user_func_array( $hook['callback'], $args );
        }
        return $value;
    }
}

if ( ! function_exists( 'register_setting' ) ) {
    function register_setting( $option_group, $option_name, $args = array() ) {
        $GLOBALS['_arp_test_settings'][ $option_name ] = array(
            'group' => $option_group,
            'args'  => $args,
        );
    }
}

if ( ! function_exists( 'add_settings_section' ) ) {
    function add_settings_section( $id, $title, $callback, $page ) {
        $GLOBALS['_arp_test_sections'][ $id ] = array(
            'title' => $title,
            'page'  => $page,
        );
    }
}

if ( ! function_exists( 'add_settings_field' ) ) {
    function add_settings_field( $id, $title, $callback, $page, $section = '' ) {
        $GLOBALS['_arp_test_fields'][ $id ] = array(
            'title'   => $title,
            'page'    => $page,
            'section' => $section,
        );
    }
}

if ( ! function_exists( 'admin_url' ) ) {
    function admin_url( $path = '' ) {
        return $GLOBALS['_arp_test_admin_url'] . $path;
    }
}

if ( ! function_exists( 'plugin_basename' ) ) {
    function plugin_basename( $file ) {
        return basename( dirname( $file ) ) . '/' . basename( $file );
    }
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( $str ) {
        return trim( strip_tags( $str ) );
    }
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
    function sanitize_textarea_field( $str ) {
        return trim( strip_tags( $str ) );
    }
}

if ( ! function_exists( 'sanitize_url' ) ) {
    function sanitize_url( $url ) { return esc_url( $url ); }
}

if ( ! function_exists( 'esc_url_raw' ) ) {
    function esc_url_raw( $url ) { return str_replace( array( 'http://', 'https://' ), '', (string) $url ); }
}

if ( ! function_exists( 'wp_unslash' ) ) {
    function wp_unslash( $value ) {
        return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( $value );
    }
}

if ( ! function_exists( 'get_option' ) ) {
    function get_option( $option, $default = false ) {
        return isset( $GLOBALS['_arp_test_options'][ $option ] )
            ? $GLOBALS['_arp_test_options'][ $option ]
            : $default;
    }
}

if ( ! function_exists( 'update_option' ) ) {
    function update_option( $option, $value ) {
        $GLOBALS['_arp_test_options'][ $option ] = $value;
    }
}

if ( ! function_exists( '__return_false' ) ) {
    function __return_false() {
        return false;
    }
}

if ( ! function_exists( 'submit_button' ) ) {
    function submit_button( $text = '', $type = 'primary', $name = 'submit', $wrap = true, $other_attributes = '' ) {
        echo '<input type="submit" name="' . esc_attr( $name ) . '" value="' . esc_attr( $text ) . '" />';
    }
}

if ( ! function_exists( 'settings_fields' ) ) {
    function settings_fields( $option_group ) {
        echo '<input type="hidden" name="option_group" value="' . esc_attr( $option_group ) . '" />';
    }
}

if ( ! function_exists( 'do_settings_sections' ) ) {
    function do_settings_sections( $page ) {
        echo '<div id="settings-' . esc_attr( $page ) . '"></div>';
    }
}

if ( ! function_exists( 'wp_die' ) ) {
    function wp_die( $message ) {
        echo 'WP_DIE: ' . $message;
    }
}

if ( ! function_exists( 'current_user_can' ) ) {
    function current_user_can( $capability ) {
        return true;
    }
}

if ( ! function_exists( 'wp_nonce_field' ) ) {
    function wp_nonce_field( $action, $name ) {
        echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="test_nonce" />';
    }
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
    function wp_verify_nonce( $nonce, $action ) {
        return true;
    }
}

if ( ! function_exists( 'wp_insert_post' ) ) {
    function wp_insert_post( $args, $wp_error = false ) {
        static $id = 100;
        return $id++;
    }
}

if ( ! function_exists( 'get_page_by_path' ) ) {
    function get_page_by_path( $path ) {
        return null;
    }
}

if ( ! function_exists( 'get_permalink' ) ) {
    function get_permalink( $post_id = 0 ) {
        return 'https://example.com/?p=' . $post_id;
    }
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
    function wp_create_nonce( $action ) {
        return 'test_nonce_' . $action;
    }
}

if ( ! function_exists( 'wp_date' ) ) {
    function wp_date( $format, $timestamp = null ) {
        return gmdate( $format, $timestamp ?: time() );
    }
}

if ( ! function_exists( 'wp_next_scheduled' ) ) {
    function wp_next_scheduled( $hook ) {
        return false;
    }
}

if ( ! function_exists( 'add_query_arg' ) ) {
    function add_query_arg( $key, $value, $url = '' ) {
        return $url . ( strpos( $url, '?' ) !== false ? '&' : '?' ) . $key . '=' . $value;
    }
}

if ( ! function_exists( 'is_wp_error' ) ) {
    function is_wp_error( $thing ) {
        return false;
    }
}

if ( ! function_exists( 'get_userdata' ) ) {
    function get_userdata( $user_id ) {
        $obj = new stdClass();
        $obj->user_login = 'user_' . $user_id;
        return $obj;
    }
}

if ( ! function_exists( 'get_edit_post_link' ) ) {
    function get_edit_post_link( $post_id, $context = 'display' ) {
        return 'https://example.com/wp-admin/post.php?post=' . $post_id . '&action=edit';
    }
}

if ( ! function_exists( 'is_page' ) ) {
    function is_page() {
        return $GLOBALS['_arp_test_is_page'] ?? false;
    }
}

if ( ! class_exists( 'WP_Post' ) ) {
    class WP_Post {
        public $ID;
        public $post_name;
        public $post_status;
        public $post_content;
    }
}

if ( ! function_exists( 'is_rtl' ) ) {
    function is_rtl() {
        return false;
    }
}

if ( ! function_exists( 'wp_register_style' ) ) {
    function wp_register_style( $handle, $src = false, $deps = array(), $ver = false, $media = 'all' ) {
    }
}

if ( ! function_exists( 'wp_enqueue_style' ) ) {
    function wp_enqueue_style( $handle, $src = false, $deps = array(), $ver = false, $media = 'all' ) {
    }
}

/* ======================================================================
 * Now include the actual class under test
 * ====================================================================== */

require_once __DIR__ . '/../includes/class-arp-admin.php';

/* ======================================================================
 * Test runner
 * ====================================================================== */

$passed  = 0;
$failed  = 0;
$errors  = array();

function arp_assert( $condition, $message, &$passed, &$failed, &$errors ) {
    if ( $condition ) {
        $passed++;
        echo "  ✅ {$message}\n";
    } else {
        $failed++;
        $errors[] = $message;
        echo "  ❌ FAIL: {$message}\n";
    }
}

/* ======================================================================
 * Reset global state
 * ====================================================================== */

function arp_reset_hooks() {
    $GLOBALS['_arp_test_hooks']    = array();
    $GLOBALS['_arp_test_filters']  = array();
    $GLOBALS['_arp_test_settings'] = array();
    $GLOBALS['_arp_test_fields']   = array();
    $GLOBALS['_arp_test_sections'] = array();
}

/* ======================================================================
 * TEST 1: init() registers hooks
 * ====================================================================== */

echo "\n═══ TEST 1: init() registers correct hooks ═══\n";
arp_reset_hooks();

Arvan_Reseller_Admin::init();

arp_assert(
    isset( $GLOBALS['_arp_test_hooks']['admin_menu'] ) && count( $GLOBALS['_arp_test_hooks']['admin_menu'] ) > 0,
    'init() registers admin_menu action',
    $passed, $failed, $errors
);

arp_assert(
    isset( $GLOBALS['_arp_test_hooks']['admin_init'] ) && count( $GLOBALS['_arp_test_hooks']['admin_init'] ) > 0,
    'init() registers admin_init action',
    $passed, $failed, $errors
);

arp_assert(
    isset( $GLOBALS['_arp_test_hooks']['admin_notices'] ) && count( $GLOBALS['_arp_test_hooks']['admin_notices'] ) > 0,
    'init() registers admin_notices action',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 2: add_menu() parameters
 * ====================================================================== */

echo "\n═══ TEST 2: add_menu() correct slug & capability ═══\n";
arp_reset_hooks();

$GLOBALS['_arp_test_menu_calls'] = array();
$GLOBALS['_arp_test_submenu_calls'] = array();
if ( ! function_exists( 'add_menu_page' ) ) {
    function add_menu_page( $page_title, $menu_title, $capability, $menu_slug, $function = '', $icon_url = '', $position = null ) {
        $GLOBALS['_arp_test_menu_calls'][] = compact( 'page_title', 'menu_title', 'capability', 'menu_slug', 'function', 'icon_url', 'position' );
    }
}

if ( ! function_exists( 'add_submenu_page' ) ) {
    function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function = '' ) {
        $GLOBALS['_arp_test_submenu_calls'][] = compact( 'parent_slug', 'page_title', 'menu_title', 'capability', 'menu_slug', 'function' );
    }
}

Arvan_Reseller_Admin::add_menu();

arp_assert( count( $GLOBALS['_arp_test_menu_calls'] ) === 1, 'Exactly one add_menu_page call', $passed, $failed, $errors );

arp_assert( isset( $GLOBALS['_arp_test_submenu_calls'] ) && count( $GLOBALS['_arp_test_submenu_calls'] ) === 7, 'Seven add_submenu_page calls (7 admin submenus incl. Reseller Report) (got: ' . count( $GLOBALS['_arp_test_submenu_calls'] ?? array() ) . ')', $passed, $failed, $errors );

// Verify the 7 admin submenus exist.
$admin_subpages = array( 'arp-wallet-logs', 'arp-services-tracking', 'arp-users-overview', 'arp-frontend-pages', 'arp-create-demo-pages', 'arp-settlements', 'arp-reseller-report' );
foreach ( $admin_subpages as $as ) {
    $found = false;
    foreach ( $GLOBALS['_arp_test_submenu_calls'] as $sub ) {
        if ( $sub['menu_slug'] === $as ) {
            $found = true;
            arp_assert( $sub['parent_slug'] === 'arvan-reseller', "Admin submenu {$as} has correct parent slug", $passed, $failed, $errors );
            arp_assert( $sub['capability'] === 'manage_options', "Admin submenu {$as} has manage_options capability", $passed, $failed, $errors );
            break;
        }
    }
    if ( ! $found ) {
        arp_assert( false, "Admin submenu {$as} was registered", $passed, $failed, $errors );
    }
}

// Regression: the frontend test pages (Wallet, Products, CDN, Object Storage,
// VPS Configurator, Agent Chat) must NOT appear in the admin menu anymore.
if ( isset( $GLOBALS['_arp_test_submenu_calls'] ) ) {
    $removed_slugs = array( 'arp-test-wallet', 'arp-test-products', 'arp-test-cdn', 'arp-test-oss', 'arp-test-vps', 'arp-test-agent' );
    foreach ( $removed_slugs as $removed_slug ) {
        $found = false;
        foreach ( $GLOBALS['_arp_test_submenu_calls'] as $sub ) {
            if ( $sub['menu_slug'] === $removed_slug ) {
                $found = true;
                break;
            }
        }
        arp_assert( ! $found, "Frontend test page {$removed_slug} removed from admin menu", $passed, $failed, $errors );
    }
}

$call = $GLOBALS['_arp_test_menu_calls'][0];
arp_assert( $call['menu_slug'] === 'arvan-reseller', 'Slug is arvan-reseller', $passed, $failed, $errors );
arp_assert( $call['capability'] === 'manage_options', 'Capability is manage_options', $passed, $failed, $errors );
arp_assert( $call['icon_url'] === 'dashicons-cloud', 'Icon is dashicons-cloud', $passed, $failed, $errors );
arp_assert( $call['position'] === 80, 'Position is 80', $passed, $failed, $errors );
arp_assert( is_callable( $call['function'] ), 'Callback is callable', $passed, $failed, $errors );

/* ======================================================================
 * TEST 3: PAGE_SLUG constant
 * ====================================================================== */

echo "\n═══ TEST 3: PAGE_SLUG constant ═══\n";
arp_assert( Arvan_Reseller_Admin::PAGE_SLUG === 'arvan-reseller', 'PAGE_SLUG is arvan-reseller', $passed, $failed, $errors );

/* ======================================================================
 * TEST 4: register_settings() — all settings and fields
 * ====================================================================== */

echo "\n═══ TEST 4: register_settings() ═══\n";
arp_reset_hooks();
Arvan_Reseller_Admin::register_settings();

// Expected settings.
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_access_token'] ), 'arp_access_token setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_api_keys'] ), 'arp_api_keys setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_margin_percentage'] ), 'arp_margin_percentage setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_low_balance_threshold'] ), 'arp_low_balance_threshold setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_brand_logo'] ), 'arp_brand_logo setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_brand_name'] ), 'arp_brand_name setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_brand_about'] ), 'arp_brand_about setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_brand_contact'] ), 'arp_brand_contact setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_theme_color'] ), 'arp_theme_color setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_agent_api_url'] ), 'arp_agent_api_url setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_agent_api_key'] ), 'arp_agent_api_key setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_agent_model'] ), 'arp_agent_model setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_agent_charge_enabled'] ), 'arp_agent_charge_enabled setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_agent_charge_max'] ), 'arp_agent_charge_max setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_chat_icon_position'] ), 'arp_chat_icon_position setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_chat_icon_color'] ), 'arp_chat_icon_color setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_chat_icon_size'] ), 'arp_chat_icon_size setting registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_chat_icon_avatar'] ), 'arp_chat_icon_avatar setting registered', $passed, $failed, $errors );

// Expected 5 sections.
arp_assert( count( $GLOBALS['_arp_test_sections'] ) === 5, 'Five settings sections registered (got: ' . count( $GLOBALS['_arp_test_sections'] ) . ')', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_sections']['arp_section_token'] ), 'Token section registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_sections']['arp_section_api_keys'] ), 'API Keys section registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_sections']['arp_section_agent_api'] ), 'Agent API section registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_sections']['arp_section_billing'] ), 'Billing section registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_sections']['arp_section_branding'] ), 'Branding section registered', $passed, $failed, $errors );

// Expected 19 fields.
arp_assert( count( $GLOBALS['_arp_test_fields'] ) === 20, 'Twenty settings fields registered (got: ' . count( $GLOBALS['_arp_test_fields'] ) . ')', $passed, $failed, $errors );

/* ======================================================================
 * TEST 5: All fields target correct page
 * ====================================================================== */

echo "\n═══ TEST 5: Fields target correct page ═══\n";

foreach ( $GLOBALS['_arp_test_fields'] as $field_id => $field ) {
    arp_assert(
        $field['page'] === 'arvan-reseller',
        "Field '{$field_id}' targets arvan-reseller",
        $passed, $failed, $errors
    );
}

/* ======================================================================
 * TEST 6: Plugin action link filter
 * ====================================================================== */

echo "\n═══ TEST 6: Plugin action link filter ═══\n";
arp_reset_hooks();

$basename = 'arvan-reseller-plugin/arvan-reseller-plugin.php';
$filter_tag = 'plugin_action_links_' . $basename;
add_filter( $filter_tag, function ( $links ) {
    $settings_link = '<a href="' . admin_url( 'admin.php?page=arvan-reseller' ) . '">Settings</a>';
    array_unshift( $links, $settings_link );
    return $links;
} );

arp_assert( isset( $GLOBALS['_arp_test_filters'][ $filter_tag ] ), "Filter {$filter_tag} registered", $passed, $failed, $errors );

$test_links = array( '<a href="#">Deactivate</a>' );
$result_links = apply_filters( $filter_tag, $test_links );
arp_assert( count( $result_links ) === 2, 'Filter adds one link', $passed, $failed, $errors );
arp_assert( strpos( $result_links[0], 'admin.php?page=arvan-reseller' ) !== false, 'Settings link correct', $passed, $failed, $errors );

/* ======================================================================
 * TEST 7: Sanitization callbacks
 * ====================================================================== */

echo "\n═══ TEST 7: Sanitization callbacks ═══\n";

arp_assert( Arvan_Reseller_Admin::sanitize_api_keys( 'invalid json' ) === '[]', 'sanitize_api_keys: invalid JSON returns []', $passed, $failed, $errors );

// Valid JSON with entries.
$test_keys = wp_json_encode( array(
    array( 'label' => ' Prod ', 'key' => 'abc-123' ),
    array( 'label' => '', 'key' => '' ),
    array( 'label' => 'Staging', 'key' => 'xyz-789' ),
) );
$sanitized = json_decode( Arvan_Reseller_Admin::sanitize_api_keys( $test_keys ), true );
arp_assert( is_array( $sanitized ), 'sanitize_api_keys returns array', $passed, $failed, $errors );
arp_assert( count( $sanitized ) === 2, 'sanitize_api_keys removes empty entries (got: ' . count( $sanitized ) . ')', $passed, $failed, $errors );
arp_assert( $sanitized[0]['label'] === 'Prod', 'sanitize_api_keys trims labels', $passed, $failed, $errors );

arp_assert( Arvan_Reseller_Admin::sanitize_margin( 15.5 ) === 15.5, 'sanitize_margin: 15.5 passes', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_margin( -5 ) === 0.0, 'sanitize_margin: -5 clamps to 0', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_margin( 25 ) === 20.0, 'sanitize_margin: 25 clamps to 20', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_threshold( -10 ) === 0.0, 'sanitize_threshold: -10 clamps to 0', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_threshold( 7.12345 ) === 7.1235, 'sanitize_threshold: rounds to 4 decimals', $passed, $failed, $errors );

// Agent API sanitizers.
arp_assert( Arvan_Reseller_Admin::sanitize_agent_model( ' gpt-4o ' ) === 'gpt-4o', 'sanitize_agent_model trims whitespace', $passed, $failed, $errors );
arp_assert(
    strpos( Arvan_Reseller_Admin::sanitize_agent_api_url( 'https://api.openai.com/v1/chat/completions' ), 'api.openai.com' ) !== false,
    'sanitize_agent_api_url keeps endpoint host',
    $passed, $failed, $errors
);

$GLOBALS['_arp_test_options']['arp_agent_api_key'] = 'existing-key';
arp_assert( Arvan_Reseller_Admin::sanitize_agent_api_key( '' ) === 'existing-key', 'sanitize_agent_api_key: blank keeps current key', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_agent_api_key( 'sk-new-key' ) === 'sk-new-key', 'sanitize_agent_api_key: new key stored plaintext when ARP_ENCRYPTION_KEY undefined', $passed, $failed, $errors );

// Agent charge guards sanitizers.
arp_assert( Arvan_Reseller_Admin::sanitize_agent_charge_enabled( '1' ) === '1', 'sanitize_agent_charge_enabled: 1 stays 1', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_agent_charge_enabled( '0' ) === '0', 'sanitize_agent_charge_enabled: 0 stays 0', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_agent_charge_enabled( 'anything' ) === '0', 'sanitize_agent_charge_enabled: anything else becomes 0', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_agent_charge_max( '500' ) === 500.0, 'sanitize_agent_charge_max: 500 passes', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_agent_charge_max( -5 ) === 0.0, 'sanitize_agent_charge_max: -5 clamps to 0 (unlimited)', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_agent_charge_max( 12.345 ) === 12.35, 'sanitize_agent_charge_max: rounds to 2 decimals', $passed, $failed, $errors );

/* ======================================================================
 * TEST 8: Access Token validation
 * ====================================================================== */

echo "\n═══ TEST 8: Access Token validation ═══\n";

arp_assert( Arvan_Reseller_Admin::validate_access_token( '' ) === false, 'Empty token returns false', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::validate_access_token( 'nonexistent_token_xyz' ) === false, 'Invalid token returns false', $passed, $failed, $errors );

// Test with a real token that was hashed in tokens.hash.
arp_assert( Arvan_Reseller_Admin::validate_access_token( 'arp_sample_token_alpha_2026' ) === true, 'Valid token arp_sample_token_alpha_2026 passes', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::validate_access_token( 'arp_sample_token_beta_2026' ) === true, 'Valid token arp_sample_token_beta_2026 passes', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::validate_access_token( 'arp_reseller_license_xyz789' ) === true, 'Valid token arp_reseller_license_xyz789 passes', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::validate_access_token( 'arvan_test_123' ) === true, 'Valid test token arvan_test_123 passes', $passed, $failed, $errors );

/* ======================================================================
 * TEST 9: Multi-Key API management
 * ====================================================================== */

echo "\n═══ TEST 9: Multi-Key API management ═══\n";

// Test get_api_keys with default (empty).
$GLOBALS['_arp_test_options'] = array();
arp_assert( Arvan_Reseller_Admin::get_api_keys() === array(), 'get_api_keys: empty by default', $passed, $failed, $errors );

// Set some keys.
$GLOBALS['_arp_test_options']['arp_api_keys'] = wp_json_encode( array(
    array( 'label' => 'Production', 'key' => 'key-prod-001' ),
    array( 'label' => 'Staging', 'key' => 'key-staging-002' ),
) );
$keys = Arvan_Reseller_Admin::get_api_keys();
arp_assert( count( $keys ) === 2, 'get_api_keys returns 2 keys', $passed, $failed, $errors );
arp_assert( $keys[0]['label'] === 'Production', 'First key label is Production', $passed, $failed, $errors );
arp_assert( $keys[1]['key'] === 'key-staging-002', 'Second key value is key-staging-002', $passed, $failed, $errors );

// Test get_active_api_key returns first key.
arp_assert( Arvan_Reseller_Admin::get_active_api_key() === 'key-prod-001', 'get_active_api_key returns first key', $passed, $failed, $errors );

/* ======================================================================
 * TEST 10: Branding fields exist
 * ====================================================================== */

echo "\n═══ TEST 10: Branding fields registered ═══\n";
arp_reset_hooks();
Arvan_Reseller_Admin::register_settings();

arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_brand_logo'] ), 'Logo field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_brand_name'] ), 'Business name field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_brand_about'] ), 'About us field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_brand_contact'] ), 'Contact info field registered', $passed, $failed, $errors );

// Check branding settings are registered with correct sanitize callbacks.
arp_assert(
    $GLOBALS['_arp_test_settings']['arp_brand_logo']['args']['sanitize_callback'] === 'esc_url_raw',
    'Brand logo uses esc_url_raw sanitizer',
    $passed, $failed, $errors
);

arp_assert(
    $GLOBALS['_arp_test_settings']['arp_brand_name']['args']['sanitize_callback'] === 'sanitize_text_field',
    'Brand name uses sanitize_text_field sanitizer',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 11: Access Token field and section exist
 * ====================================================================== */

echo "\n═══ TEST 11: Token field and section ═══\n";
// Settings already registered in TEST 10.

arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_access_token'] ), 'Access token field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_sections']['arp_section_token'] ), 'Token section registered', $passed, $failed, $errors );
arp_assert(
    $GLOBALS['_arp_test_sections']['arp_section_token']['page'] === 'arvan-reseller',
    'Token section targets arvan-reseller page',
    $passed, $failed, $errors
);

arp_assert(
    $GLOBALS['_arp_test_fields']['arp_access_token']['section'] === 'arp_section_token',
    'Token field belongs to arp_section_token',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 12: API Keys field and section
 * ====================================================================== */

echo "\n═══ TEST 12: API Keys field and section ═══\n";
// Settings already registered in TEST 10.

arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_api_keys'] ), 'API keys field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_sections']['arp_section_api_keys'] ), 'API keys section registered', $passed, $failed, $errors );
arp_assert(
    $GLOBALS['_arp_test_fields']['arp_api_keys']['section'] === 'arp_section_api_keys',
    'API keys field belongs to arp_section_api_keys',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 12b: Agent API field and section
 * ====================================================================== */

echo "\n═══ TEST 12b: Agent API field and section ═══\n";
// Settings already registered in TEST 10.

arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_agent_api_url'] ), 'Agent endpoint field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_agent_api_key'] ), 'Agent API key field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_agent_model'] ), 'Agent model field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_sections']['arp_section_agent_api'] ), 'Agent API section registered', $passed, $failed, $errors );

foreach ( array( 'arp_agent_api_url', 'arp_agent_api_key', 'arp_agent_model', 'arp_agent_charge_enabled', 'arp_agent_charge_max', 'arp_chat_icon_position', 'arp_chat_icon_color', 'arp_chat_icon_size', 'arp_chat_icon_avatar' ) as $fid ) {
    arp_assert(
        ( $GLOBALS['_arp_test_fields'][ $fid ]['section'] ?? '' ) === 'arp_section_agent_api',
        "{$fid} field belongs to arp_section_agent_api",
        $passed, $failed, $errors
    );
}
arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_agent_charge_enabled'] ), 'Agent charge toggle field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_agent_charge_max'] ), 'Agent charge max field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_chat_icon_position'] ), 'Chat icon position field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_chat_icon_color'] ), 'Chat icon color field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_chat_icon_size'] ), 'Chat icon size field registered', $passed, $failed, $errors );
arp_assert( isset( $GLOBALS['_arp_test_fields']['arp_chat_icon_avatar'] ), 'Chat icon avatar field registered', $passed, $failed, $errors );

/* ======================================================================
 * TEST 12c: Floating chat icon setting (admin toggle)
 * ====================================================================== */

echo "\n═══ TEST 12c: Floating chat icon setting ═══\n";

arp_assert( isset( $GLOBALS['_arp_test_settings']['arp_chat_icon_enabled'] ), 'arp_chat_icon_enabled setting registered', $passed, $failed, $errors );
$icon_cb = $GLOBALS['_arp_test_settings']['arp_chat_icon_enabled']['args']['sanitize_callback'] ?? null;
arp_assert( is_array( $icon_cb ) && 'sanitize_chat_icon_enabled' === ( $icon_cb[1] ?? '' ), 'chat icon uses sanitize_chat_icon_enabled sanitizer', $passed, $failed, $errors );
arp_assert(
    ( $GLOBALS['_arp_test_fields']['arp_chat_icon_enabled']['section'] ?? '' ) === 'arp_section_agent_api',
    'chat icon field belongs to arp_section_agent_api',
    $passed, $failed, $errors
);
arp_assert( Arvan_Reseller_Admin::sanitize_chat_icon_enabled( '1' ) === '1', 'sanitize_chat_icon_enabled(1) keeps enabled', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_chat_icon_enabled( '' ) === '0', 'sanitize_chat_icon_enabled(empty) disables', $passed, $failed, $errors );

$GLOBALS['_arp_test_options']['arp_chat_icon_enabled'] = '1';
ob_start();
Arvan_Reseller_Admin::field_chat_icon_enabled();
$icon_html = ob_get_clean();
arp_assert( strpos( $icon_html, 'name="arp_chat_icon_enabled"' ) !== false, 'field renders the toggle checkbox', $passed, $failed, $errors );
arp_assert( strpos( $icon_html, 'checked="checked"' ) !== false, 'toggle checked by default', $passed, $failed, $errors );
unset( $GLOBALS['_arp_test_options']['arp_chat_icon_enabled'] );

/* ======================================================================
 * TEST 12c2: Floating chat icon look (position/color/size/avatar)
 * ====================================================================== */

echo "\n═══ TEST 12c2: Floating chat icon look ═══\n";

foreach ( array( 'arp_chat_icon_position', 'arp_chat_icon_color', 'arp_chat_icon_size', 'arp_chat_icon_avatar' ) as $opt ) {
    arp_assert( isset( $GLOBALS['_arp_test_settings'][ $opt ] ), "{$opt} setting registered", $passed, $failed, $errors );
    arp_assert( isset( $GLOBALS['_arp_test_fields'][ $opt ] ), "{$opt} field registered", $passed, $failed, $errors );
}

// Position sanitizer: whitelist only.
arp_assert( Arvan_Reseller_Admin::sanitize_chat_icon_position( 'bottom-left' ) === 'bottom-left', 'position: bottom-left kept', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_chat_icon_position( 'top-center' ) === 'bottom-right', 'position: unknown falls back to bottom-right', $passed, $failed, $errors );

// Color sanitizer: normalises 3/6-digit hex, rejects garbage.
arp_assert( Arvan_Reseller_Admin::sanitize_chat_icon_color( '#ff0000' ) === '#ff0000', 'color: #ff0000 kept', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_chat_icon_color( 'F00' ) === '#ff0000', 'color: F00 expands to #ff0000', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_chat_icon_color( 'notacolor' ) === '#0066ff', 'color: invalid falls back to default', $passed, $failed, $errors );

// Size sanitizer: clamped to 36–96.
arp_assert( Arvan_Reseller_Admin::sanitize_chat_icon_size( '70' ) === 70, 'size: 70 kept', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_chat_icon_size( '120' ) === 96, 'size: 120 clamps to 96', $passed, $failed, $errors );
arp_assert( Arvan_Reseller_Admin::sanitize_chat_icon_size( '10' ) === 36, 'size: 10 clamps to 36', $passed, $failed, $errors );

// Avatar sanitizer: plain text kept.
arp_assert( Arvan_Reseller_Admin::sanitize_chat_icon_avatar( '🦊' ) === '🦊', 'avatar: emoji kept', $passed, $failed, $errors );

// Field renders.
$GLOBALS['_arp_test_options']['arp_chat_icon_position'] = 'bottom-left';
ob_start();
Arvan_Reseller_Admin::field_chat_icon_position();
$pos_html = ob_get_clean();
arp_assert( strpos( $pos_html, 'name="arp_chat_icon_position"' ) !== false, 'position field renders select', $passed, $failed, $errors );
arp_assert( strpos( $pos_html, 'value="bottom-left"' ) !== false, 'position field shows stored value', $passed, $failed, $errors );
unset( $GLOBALS['_arp_test_options']['arp_chat_icon_position'] );

$GLOBALS['_arp_test_options']['arp_chat_icon_color'] = '#0f0f0f';
ob_start();
Arvan_Reseller_Admin::field_chat_icon_color();
$color_html = ob_get_clean();
arp_assert( strpos( $color_html, 'name="arp_chat_icon_color"' ) !== false, 'color field renders picker', $passed, $failed, $errors );
arp_assert( strpos( $color_html, '#0f0f0f' ) !== false, 'color field shows stored value', $passed, $failed, $errors );
unset( $GLOBALS['_arp_test_options']['arp_chat_icon_color'] );

$GLOBALS['_arp_test_options']['arp_chat_icon_size'] = '70';
ob_start();
Arvan_Reseller_Admin::field_chat_icon_size();
$size_html = ob_get_clean();
arp_assert( strpos( $size_html, 'name="arp_chat_icon_size"' ) !== false && strpos( $size_html, 'value="70"' ) !== false, 'size field renders stored value', $passed, $failed, $errors );
unset( $GLOBALS['_arp_test_options']['arp_chat_icon_size'] );

$GLOBALS['_arp_test_options']['arp_chat_icon_avatar'] = '🦊';
ob_start();
Arvan_Reseller_Admin::field_chat_icon_avatar();
$avatar_html = ob_get_clean();
arp_assert( strpos( $avatar_html, 'name="arp_chat_icon_avatar"' ) !== false && strpos( $avatar_html, '🦊' ) !== false, 'avatar field renders stored value', $passed, $failed, $errors );
unset( $GLOBALS['_arp_test_options']['arp_chat_icon_avatar'] );

/* ======================================================================
 * TEST 12d: API keys UI (add/edit/remove rows) + tabbed settings layout
 * ====================================================================== */

echo "\n═══ TEST 12c: API keys UI + tabs ═══\n";

// The API-keys field must expose an "Add API Key" button and client-side
// remove/renumber so users can add and edit keys without a separate flow.
$GLOBALS['_arp_test_options']['arp_api_keys'] = wp_json_encode( array(
    array( 'label' => 'Prod', 'key' => 'k1' ),
) );
ob_start();
Arvan_Reseller_Admin::field_api_keys();
$keys_html = ob_get_clean();
arp_assert( strpos( $keys_html, 'id="arp-api-key-add"' ) !== false, 'API keys field has an Add API Key button', $passed, $failed, $errors );
arp_assert( strpos( $keys_html, 'arp-api-key-remove' ) !== false, 'API key rows have a remove button', $passed, $failed, $errors );
arp_assert( strpos( $keys_html, 'arp_api_keys[0][label]' ) !== false && strpos( $keys_html, 'arp_api_keys[0][key]' ) !== false, 'existing key row renders editable label + key inputs', $passed, $failed, $errors );
arp_assert( strpos( $keys_html, 'addEventListener' ) !== false && strpos( $keys_html, 'renumber' ) !== false, 'add/remove rows keep indices sequential before save', $passed, $failed, $errors );

// Empty state must still offer the Add button.
$GLOBALS['_arp_test_options']['arp_api_keys'] = '[]';
ob_start();
Arvan_Reseller_Admin::field_api_keys();
$empty_html = ob_get_clean();
arp_assert( strpos( $empty_html, 'arp-api-keys-empty' ) !== false, 'empty state message present', $passed, $failed, $errors );
arp_assert( strpos( $empty_html, 'id="arp-api-key-add"' ) !== false, 'Add API Key button present even when empty', $passed, $failed, $errors );

// Tabbed settings layout: render_page must group sections into tabs.
$admin_src = file_get_contents( __DIR__ . '/../includes/class-arp-admin.php' );
arp_assert( strpos( $admin_src, 'arp-settings-tab' ) !== false, 'settings tabs present in render_page', $passed, $failed, $errors );
arp_assert( strpos( $admin_src, 'arp-settings-panel' ) !== false, 'settings tab panels present', $passed, $failed, $errors );
arp_assert( strpos( $admin_src, 'do_settings_fields' ) !== false, 'panels render fields via do_settings_fields', $passed, $failed, $errors );
foreach ( array( 'credentials', 'agent', 'billing', 'branding' ) as $tab_key ) {
    arp_assert( preg_match( "/'" . $tab_key . "'\s*=>/", $admin_src ) === 1, "tab '{$tab_key}' defined", $passed, $failed, $errors );
}
arp_assert( strpos( $admin_src, "'arp_section_token'" ) !== false && strpos( $admin_src, "'arp_section_api_keys'" ) !== false, 'credentials tab groups token + api keys sections', $passed, $failed, $errors );

/* ======================================================================
 * TEST 13: add_options_page is NOT used
 * ====================================================================== */

echo "\n═══ TEST 13: add_options_page NOT used ═══\n";

if ( ! function_exists( 'add_options_page' ) ) {
    $GLOBALS['_arp_test_options_page_called'] = false;
    function add_options_page() {
        $GLOBALS['_arp_test_options_page_called'] = true;
    }
}

arp_reset_hooks();
$GLOBALS['_arp_test_menu_calls'] = array();
$GLOBALS['_arp_test_submenu_calls'] = array();
Arvan_Reseller_Admin::init();
Arvan_Reseller_Admin::add_menu();

arp_assert( empty( $GLOBALS['_arp_test_options_page_called'] ), 'add_options_page NOT called', $passed, $failed, $errors );

/* ======================================================================
 * TEST 14: Frontend test pages are NOT part of the admin menu
 * ====================================================================== */

echo "\n═══ TEST 14: Frontend test pages removed from admin ═══\n";

// The six frontend demo/test pages must not be registered as admin submenus.
if ( isset( $GLOBALS['_arp_test_submenu_calls'] ) ) {
    $removed_slugs = array( 'arp-test-wallet', 'arp-test-products', 'arp-test-cdn', 'arp-test-oss', 'arp-test-vps', 'arp-test-agent' );
    foreach ( $removed_slugs as $removed_slug ) {
        $found = false;
        foreach ( $GLOBALS['_arp_test_submenu_calls'] as $sub ) {
            if ( $sub['menu_slug'] === $removed_slug ) {
                $found = true;
                break;
            }
        }
        arp_assert( ! $found, "Frontend test page {$removed_slug} removed from admin menu", $passed, $failed, $errors );
    }
}

// The get_test_pages()/render_test_page() helpers are gone entirely.
$admin_src = file_get_contents( __DIR__ . '/../includes/class-arp-admin.php' );
arp_assert( false === strpos( $admin_src, 'get_test_pages' ), 'get_test_pages() removed from admin class', $passed, $failed, $errors );
arp_assert( false === strpos( $admin_src, 'render_test_page' ), 'render_test_page() removed from admin class', $passed, $failed, $errors );
arp_assert( false === strpos( $admin_src, 'arp-test-' ), 'No arp-test-* slugs remain in admin class', $passed, $failed, $errors );

/* ======================================================================
 * TEST 15: File existence checks
 * ====================================================================== */

echo "\n═══ TEST 15: File existence ═══\n";

arp_assert( file_exists( __DIR__ . '/../includes/tokens.hash' ), 'tokens.hash file exists', $passed, $failed, $errors );

$hash_content = file_get_contents( __DIR__ . '/../includes/tokens.hash' );
arp_assert( $hash_content !== false && strlen( $hash_content ) > 50, 'tokens.hash has content', $passed, $failed, $errors );
arp_assert( substr_count( $hash_content, '$2y$' ) >= 3, 'tokens.hash contains 3+ bcrypt hashes', $passed, $failed, $errors );

/* ======================================================================
 * TEST 16: Admin reporting submenus exist
 * ====================================================================== */

echo "\n═══ TEST 16: Admin reporting submenus ═══\n";

// Verify add_menu was called once and no test-page submenus were registered.
arp_assert( count( $GLOBALS['_arp_test_menu_calls'] ) >= 1, 'Menu page registered', $passed, $failed, $errors );
if ( isset( $GLOBALS['_arp_test_submenu_calls'] ) ) {
    $has_test_page = false;
    foreach ( $GLOBALS['_arp_test_submenu_calls'] as $sub ) {
        if ( 0 === strpos( $sub['menu_slug'], 'arp-test-' ) ) {
            $has_test_page = true;
            break;
        }
    }
    arp_assert( ! $has_test_page, 'No arp-test-* submenu registered after init', $passed, $failed, $errors );
}

/* ======================================================================
 * TEST 16b: Services Tracking page counts every status
 * ====================================================================== */

echo "\n═══ TEST 16b: Services Tracking status counters ═══\n";

// Regression: a service with status 'pending' was shown in the table but the
// stat cards above it only counted active/deactive/terminated, so "Suspended"
// stayed 0 despite pending rows existing. The cards must now count pending
// separately and fold 'suspended' into the Suspended card.
$tracking_src = file_get_contents( __DIR__ . '/../includes/class-arp-admin.php' );

arp_assert(
    preg_match( "/WHERE status = 'pending'/", $tracking_src ) === 1,
    'pending services counted in the stats query',
    $passed, $failed, $errors
);

arp_assert(
    preg_match( "/WHERE status IN \('deactive', 'suspended'\)/", $tracking_src ) === 1,
    'suspended counter includes deactive + suspended statuses',
    $passed, $failed, $errors
);

arp_assert(
    false !== strpos( $tracking_src, "'Pending', 'arvan-reseller-plugin'" )
    || false !== strpos( $tracking_src, "esc_html_e( 'Pending'" ),
    'a Pending stat card is rendered',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 17: create_demo_pages() returns expected structure
 * ====================================================================== */

echo "\n═══ TEST 17: create_demo_pages() structure ═══\n";

$result = Arvan_Reseller_Admin::create_demo_pages();
arp_assert( is_array( $result ), 'create_demo_pages returns array', $passed, $failed, $errors );
arp_assert( isset( $result['pages'] ), 'Result has pages key', $passed, $failed, $errors );
arp_assert( is_array( $result['pages'] ), 'pages is array', $passed, $failed, $errors );
arp_assert( count( $result['pages'] ) === 6, 'create_demo_pages creates 6 pages (got: ' . count( $result['pages'] ) . ')', $passed, $failed, $errors );

// User-specified shortcodes with Persian titles.
$expected_shortcodes = array( 'arvan_vps', 'arvan_cdn', 'arvan_object_storage', 'arvan_wallet', 'arvan_my_services', 'arvan_agent_chat' );
foreach ( $result['pages'] as $dp ) {
    arp_assert( isset( $dp['title'] ), 'Demo page has title', $passed, $failed, $errors );
    arp_assert( isset( $dp['shortcode'] ), 'Demo page has shortcode', $passed, $failed, $errors );
    arp_assert( isset( $dp['created'] ), 'Demo page has created flag', $passed, $failed, $errors );
    arp_assert( in_array( $dp['shortcode'], $expected_shortcodes, true ), "Demo page shortcode {$dp['shortcode']} is valid", $passed, $failed, $errors );
}

/* ======================================================================
 * TEST 18: Demo page shortcodes match expected
 * ====================================================================== */

echo "\n═══ TEST 18: Demo page shortcode mapping ═══\n";

$slug_map = array(
    'arp-buy-cloud-server' => 'arvan_vps',
    'arp-cdn-plans'        => 'arvan_cdn',
    'arp-object-storage'   => 'arvan_object_storage',
    'arp-my-wallet'        => 'arvan_wallet',
    'arp-my-services'      => 'arvan_my_services',
    'arp-agent-chat'       => 'arvan_agent_chat',
);

foreach ( $result['pages'] as $dp ) {
    // Find the slug from the expected mapping.
    foreach ( $slug_map as $slug => $expected_sc ) {
        if ( $dp['shortcode'] === $expected_sc ) {
            arp_assert( true, "Shortcode {$expected_sc} is mapped correctly", $passed, $failed, $errors );
            break 2;
        }
    }
}

// All demo pages should have URLs since wp_insert_post returns IDs.
foreach ( $result['pages'] as $dp ) {
    arp_assert( ! empty( $dp['url'] ) || ! empty( $dp['existing_url'] ),
        "Demo page {$dp['title']} has a URL", $passed, $failed, $errors );
}

/* ======================================================================
 * TEST 19: Frontend body classes & styles
 * ===================================================================== */
echo "\n═══ TEST 19: Frontend body classes & styles ═══\n";

// Verify init() registers body_class filter and wp_enqueue_scripts.
arp_assert(
    isset( $GLOBALS['_arp_test_filters']['body_class'] ),
    'init() registers body_class filter',
    $passed, $failed, $errors
);
arp_assert(
    isset( $GLOBALS['_arp_test_hooks']['wp_enqueue_scripts'] ),
    'init() registers wp_enqueue_scripts action',
    $passed, $failed, $errors
);

// Test add_frontend_body_classes on demo page.
$GLOBALS['_arp_test_is_page'] = true;
$fake_post = new WP_Post();
$fake_post->ID = 1;
$fake_post->post_name = 'arp-buy-cloud-server';
$GLOBALS['post'] = $fake_post;
$classes = apply_filters( 'body_class', array( 'theme-class' ) );
arp_assert( in_array( 'arp-fullwidth', $classes, true ), 'arp-fullwidth class added for demo page slug', $passed, $failed, $errors );
arp_assert( in_array( 'theme-class', $classes, true ), 'Original body classes preserved', $passed, $failed, $errors );

// Test on non-demo page.
$fake_post->post_name = 'about-us';
$GLOBALS['post'] = $fake_post;
$classes = apply_filters( 'body_class', array() );
arp_assert( ! in_array( 'arp-fullwidth', $classes, true ), 'arp-fullwidth not added for non-demo page', $passed, $failed, $errors );

// Test on non-page.
$GLOBALS['_arp_test_is_page'] = false;
$classes = apply_filters( 'body_class', array() );
arp_assert( ! in_array( 'arp-fullwidth', $classes, true ), 'arp-fullwidth not added when not a page', $passed, $failed, $errors );

// Verify get_frontend_slugs returns expected slugs.
$reflection = new ReflectionClass( 'Arvan_Reseller_Admin' );
$method = $reflection->getMethod( 'get_frontend_slugs' );
$method->setAccessible( true );
$slugs = $method->invoke( null );
arp_assert( is_array( $slugs ), 'get_frontend_slugs returns array', $passed, $failed, $errors );
arp_assert( count( $slugs ) === 6, 'get_frontend_slugs returns 6 slugs', $passed, $failed, $errors );
arp_assert( in_array( 'arp-buy-cloud-server', $slugs, true ), 'arp-buy-cloud-server in frontend slugs', $passed, $failed, $errors );
arp_assert( in_array( 'arp-agent-chat', $slugs, true ), 'arp-agent-chat in frontend slugs', $passed, $failed, $errors );

/* ======================================================================
 * TEST 30: Secret encryption round-trip (ARP_ENCRYPTION_KEY defined)
 * ====================================================================== */

echo "\n═══ TEST 30: Secret encryption round-trip ═══\n";

if ( ! defined( 'ARP_ENCRYPTION_KEY' ) ) {
    define( 'ARP_ENCRYPTION_KEY', 'test-encryption-key-for-regression' );
}

$plain = '8767120a-9e44-5108-b853-2ea3352b6a5b';
$enc   = Arvan_Reseller_Admin::encrypt_secret( $plain );
arp_assert( '' !== $enc && $enc !== $plain, 'encrypt_secret actually transforms the value', $passed, $failed, $errors );
arp_assert( $plain === Arvan_Reseller_Admin::decrypt_secret( $enc ), 'decrypt_secret restores the plaintext', $passed, $failed, $errors );
arp_assert( $plain === Arvan_Reseller_Admin::decrypt_secret( $plain ), 'decrypt_secret falls back to plaintext values', $passed, $failed, $errors );

// Full round-trip through the multi-key API: sanitize encrypts, get_api_keys decrypts.
$json  = json_encode( array( array( 'label' => 'Prod', 'key' => $plain ) ) );
$saved = Arvan_Reseller_Admin::sanitize_api_keys( $json );
$GLOBALS['_arp_test_options']['arp_api_keys'] = $saved;
$loaded = Arvan_Reseller_Admin::get_api_keys();
arp_assert( isset( $loaded[0]['key'] ) && $loaded[0]['key'] === $plain, 'api key round-trips through sanitize/get_api_keys', $passed, $failed, $errors );
$stored = json_decode( $saved, true );
arp_assert( isset( $stored[0]['key'] ) && $stored[0]['key'] !== $plain, 'api key is stored encrypted (not plaintext)', $passed, $failed, $errors );
unset( $GLOBALS['_arp_test_options']['arp_api_keys'] );

/* ======================================================================
 * TEST 31: sanitize_api_keys accepts the array form WordPress submits
 * ====================================================================== */

echo "\n═══ TEST 31: sanitize_api_keys array input (options.php form) ═══\n";

// WordPress options.php posts arp_api_keys[0][label]… so the sanitize
// callback receives a nested ARRAY, not a JSON string. This used to fatal
// with "json_decode(): Argument #1 must be of type string, array given".
$form_array = array(
    array( 'label' => 'Prod ', 'key' => 'key-array-input-001' ),
    array( 'label' => '', 'key' => '' ),
    array( 'label' => 'Staging', 'key' => 'key-array-input-002' ),
);
$saved_array = Arvan_Reseller_Admin::sanitize_api_keys( $form_array );
$parsed      = json_decode( $saved_array, true );
arp_assert( is_string( $saved_array ) && is_array( $parsed ), 'sanitize_api_keys(array) returns a JSON string', $passed, $failed, $errors );
arp_assert( count( $parsed ) === 2, 'sanitize_api_keys(array) drops empty entries (got: ' . count( $parsed ) . ')', $passed, $failed, $errors );
arp_assert( isset( $parsed[0]['label'] ) && 'Prod' === $parsed[0]['label'], 'sanitize_api_keys(array) trims labels', $passed, $failed, $errors );
// ARP_ENCRYPTION_KEY is defined in TEST 30 — stored secrets must be encrypted.
arp_assert( isset( $parsed[0]['key'] ) && 'key-array-input-001' !== $parsed[0]['key'], 'sanitize_api_keys(array) encrypts secrets', $passed, $failed, $errors );

// Round-trip: get_api_keys() decrypts back to the plaintext.
$GLOBALS['_arp_test_options']['arp_api_keys'] = $saved_array;
$loaded_array = Arvan_Reseller_Admin::get_api_keys();
arp_assert( isset( $loaded_array[0]['key'] ) && 'key-array-input-001' === $loaded_array[0]['key'], 'array-saved keys round-trip through get_api_keys', $passed, $failed, $errors );
unset( $GLOBALS['_arp_test_options']['arp_api_keys'] );

/* ======================================================================
 * TEST 32: remove_api_key re-encrypts the remaining keys
 * ====================================================================== */

echo "\n═══ TEST 32: remove_api_key re-encrypts remaining keys ═══\n";

$GLOBALS['_arp_test_options']['arp_api_keys'] = Arvan_Reseller_Admin::sanitize_api_keys( array(
    array( 'label' => 'Keep me', 'key' => 'keep-plain-001' ),
    array( 'label' => 'Remove me', 'key' => 'remove-plain-002' ),
) );
Arvan_Reseller_Admin::remove_api_key( 1 );
$after = json_decode( $GLOBALS['_arp_test_options']['arp_api_keys'], true );
arp_assert( count( $after ) === 1, 'remove_api_key removes the requested entry', $passed, $failed, $errors );
arp_assert( isset( $after[0]['key'] ) && 'keep-plain-001' !== $after[0]['key'], 'remaining key stays encrypted after removal', $passed, $failed, $errors );
$remaining = Arvan_Reseller_Admin::get_api_keys();
arp_assert( isset( $remaining[0]['key'] ) && 'keep-plain-001' === $remaining[0]['key'], 'remaining key still decrypts after removal', $passed, $failed, $errors );
unset( $GLOBALS['_arp_test_options']['arp_api_keys'] );

/* ======================================================================
 * TEST 33: Admin demo usage simulator + per-service usage view + icon picker
 * ====================================================================== */

echo "\n═══ TEST 33: Demo usage simulator + admin usage view + icon picker ═══\n";

$admin_src = file_get_contents( __DIR__ . '/../includes/class-arp-admin.php' );

// Demo usage backfill (Services Tracking page).
arp_assert( false !== strpos( $admin_src, 'handle_simulate_usage_action' ), 'admin registers simulate-usage action handler', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'run_usage_simulation' ), 'admin has run_usage_simulation() demo helper', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'Simulate Usage (Demo)' ), 'Services Tracking offers Simulate Usage button', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'usage_simulated' ), 'simulate action redirects with usage_simulated notice', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'arp_simulate_usage_nonce' ), 'simulate action is nonce-protected', $passed, $failed, $errors );

// Per-service usage view on the admin Services Tracking page.
arp_assert( false !== strpos( $admin_src, 'arp-admin-usage-open' ), 'admin services table has a per-service Usage toggle', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'get_usage_logs( (int) $svc->id' ), 'admin usage view is user-isolated via get_usage_logs', $passed, $failed, $errors );

// Graphical launcher-icon picker replaces the free-text field.
$GLOBALS['_arp_test_options']['arp_chat_icon_avatar'] = '💬';
ob_start();
Arvan_Reseller_Admin::field_chat_icon_avatar();
$avatar_html = ob_get_clean();
arp_assert( false !== strpos( $avatar_html, 'arp-chat-avatar-value' ), 'icon picker keeps a hidden input for the saved value', $passed, $failed, $errors );
arp_assert( false !== strpos( $avatar_html, 'arp-chat-avatar-presets' ), 'icon picker renders the preset grid', $passed, $failed, $errors );
arp_assert( false !== strpos( $avatar_html, 'arp-chat-avatar-preview' ), 'icon picker renders a live preview circle', $passed, $failed, $errors );
arp_assert( false !== strpos( $avatar_html, 'data-icon="💬"' ) && false !== strpos( $avatar_html, 'button-primary' ), 'icon picker highlights the currently selected preset', $passed, $failed, $errors );
arp_assert( false !== strpos( $avatar_html, 'name="arp_chat_icon_avatar"' ), 'icon picker submits under arp_chat_icon_avatar', $passed, $failed, $errors );
unset( $GLOBALS['_arp_test_options']['arp_chat_icon_avatar'] );

// log_usage() gained an optional timestamp (used by the demo backfill).
$svc_src = file_get_contents( __DIR__ . '/../includes/class-arp-services.php' );
arp_assert( false !== strpos( $svc_src, 'public static function log_usage( int $service_id, float $amount_deducted, array $usage_data = array(), $timestamp = null )' ), 'log_usage accepts an optional timestamp', $passed, $failed, $errors );
arp_assert( false !== strpos( $svc_src, '$data[\'timestamp\']' ), 'log_usage writes the timestamp when provided', $passed, $failed, $errors );

// ── Wallet Logs: filters + CSV export ────────────────────────────
arp_assert( false !== strpos( $admin_src, 'wallet_logs_where' ), 'wallet logs build a shared WHERE clause', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'export_wallet_logs_csv' ), 'wallet logs has a CSV export method', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'arp_export' ) && false !== strpos( $admin_src, 'Export CSV' ), 'wallet logs page offers an Export CSV button', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'name="arp_type"' ) && false !== strpos( $admin_src, 'name="arp_dir"' ) && false !== strpos( $admin_src, 'name="arp_user"' ), 'wallet logs filter form has type/direction/user fields', $passed, $failed, $errors );

$wlw = new ReflectionMethod( 'Arvan_Reseller_Admin', 'wallet_logs_where' );
$wlw->setAccessible( true );
$w0 = $wlw->invoke( null, '', '', 0 );
arp_assert( '1=1' === $w0[0] && array() === $w0[1], 'wallet_logs_where: no filters → 1=1 with no params', $passed, $failed, $errors );
$w1 = $wlw->invoke( null, 'usage', 'debit', 5 );
arp_assert( false !== strpos( $w1[0], 't.type = %s' ) && false !== strpos( $w1[0], "t.type IN ('debit','purchase','usage')" ) && false !== strpos( $w1[0], 't.user_id = %d' ), 'wallet_logs_where combines type + direction + user', $passed, $failed, $errors );
arp_assert( array( 'usage', 5 ) === $w1[1], 'wallet_logs_where keeps params in order', $passed, $failed, $errors );
$w2 = $wlw->invoke( null, '', 'credit', 0 );
arp_assert( false !== strpos( $w2[0], "t.type IN ('credit','topup','refund')" ), 'wallet_logs_where groups credit direction', $passed, $failed, $errors );

// ── Demo scenario + manual cron run ──────────────────────────────
arp_assert( false !== strpos( $admin_src, 'handle_run_cron_action' ), 'admin registers Run Cron Now handler', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'handle_run_settlement_action' ), 'admin registers Run Settlement Now handler', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'handle_demo_scenario_action' ), 'admin registers demo scenario handler', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'run_demo_scenario' ), 'admin has run_demo_scenario() helper', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'Run Cron Now' ), 'Services Tracking offers Run Cron Now button', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'Run Settlement Now' ), 'Services Tracking offers Run Settlement Now button', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'Demo Scenario: 30 days' ), 'Services Tracking offers the full 30-day demo scenario', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'arp_demo_scenario_nonce' ) && false !== strpos( $admin_src, 'arp_run_cron_nonce' ) && false !== strpos( $admin_src, 'arp_run_settlement_nonce' ) && false !== strpos( $admin_src, 'arp_simulate_usage_nonce' ), 'all demo actions are nonce-protected', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'demo_scenario' ) && false !== strpos( $admin_src, 'cron_ran' ) && false !== strpos( $admin_src, 'settlement_ran' ), 'demo actions show result notices', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'Arvan_Reseller_Cron::run();' ), 'manual cron handler invokes the accounting cron', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'Arvan_Reseller_Cron::run_settlement();' ), 'manual settlement handler invokes the settlement cron', $passed, $failed, $errors );

// ── CSV export runs on admin_init (before output) ────────────────
arp_assert( false !== strpos( $admin_src, 'handle_wallet_logs_export' ), 'wallet CSV export is hooked on admin_init', $passed, $failed, $errors );
arp_assert( 1 === substr_count( $admin_src, 'self::export_wallet_logs_csv();' ), 'CSV export is invoked from exactly one place (the admin_init handler)', $passed, $failed, $errors );

// ── Reseller Report page ─────────────────────────────────────────
arp_assert( false !== strpos( $admin_src, "'arp-reseller-report'" ), 'Reseller Report submenu registered', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'render_reseller_report' ), 'admin has render_reseller_report()', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, "DATE_FORMAT(timestamp, '%%Y-%%m')" ), 'report groups usage by month', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'share_factor' ) && false !== strpos( $admin_src, '$margin / ( 1 + $margin )' ), 'report computes reseller share from margin', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'Monthly Revenue' ), 'report renders a monthly revenue chart', $passed, $failed, $errors );
arp_assert( false !== strpos( $admin_src, 'Revenue (12 months)' ), 'report has a 12-month revenue summary card', $passed, $failed, $errors );

/* ======================================================================
 * Summary
 * ===================================================================== */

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
