<?php
/**
 * Plugin Name: Arvan Reseller Plugin
 * Plugin URI:  https://github.com/hadi78m/arvan-reseller-plugin
 * Description: Manage Arvan Cloud reselling: wallets, transactions, services, and usage logs — zero external dependencies.
 * Version:     1.0.0
 * Author:      hadii
 * Author URI:  https://github.com/hadi78m
 * License:     GPL-2.0-or-later
 * Text Domain: arvan-reseller-plugin
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ARP_VERSION', '1.0.0' );
define( 'ARP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ARP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/* ─── Load text domain for i18n ────────────────────────────────── */
/**
 * Loads the plugin translation files as early as possible.
 *
 * Priority 1 guarantees the text domain is available before the other
 * plugins_loaded callbacks (admin menu, shortcodes, cron) run at priority 10,
 * so every __()/_e() call in admin and frontend is translated.
 */
function arp_load_textdomain(): void {
    $domain   = 'arvan-reseller-plugin';
    $rel_path = dirname( plugin_basename( __FILE__ ) ) . '/languages';
    $locale   = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();

    // 1. Standard location: WP_PLUGIN_DIR/arvan-reseller-plugin/languages/
    //    plus the global WP_LANG_DIR/plugins/ language-pack directory.
    load_plugin_textdomain( $domain, false, $rel_path );

    // 2. Fallback: absolute path (handles symlinked / non-standard installs).
    $abs_path = ARP_PLUGIN_DIR . 'languages/' . $domain . '-' . $locale . '.mo';
    if ( file_exists( $abs_path ) ) {
        load_textdomain( $domain, $abs_path );
    }
}
add_action( 'plugins_loaded', 'arp_load_textdomain', 1 );

/* ─── Include files ─────────────────────────────────────────────── */
require_once ARP_PLUGIN_DIR . 'includes/class-arp-activator.php';
require_once ARP_PLUGIN_DIR . 'includes/class-arp-admin.php';
require_once ARP_PLUGIN_DIR . 'includes/class-arp-wallet.php';
require_once ARP_PLUGIN_DIR . 'includes/class-arp-gateway.php';
require_once ARP_PLUGIN_DIR . 'includes/class-arp-arvan-api.php';
require_once ARP_PLUGIN_DIR . 'includes/class-arp-services.php';
require_once ARP_PLUGIN_DIR . 'includes/class-arp-products.php';
require_once ARP_PLUGIN_DIR . 'includes/class-arp-cron.php';
require_once ARP_PLUGIN_DIR . 'includes/class-arp-agent-tools.php';
require_once ARP_PLUGIN_DIR . 'includes/class-arp-agent-runner.php';
require_once ARP_PLUGIN_DIR . 'includes/class-arp-agent-shortcode.php';

/* ─── Activation / Deactivation hooks ───────────────────────────── */
register_activation_hook( __FILE__, array( 'Arvan_Reseller_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Arvan_Reseller_Activator', 'deactivate' ) );

/* ─── Admin menu ────────────────────────────────────────────────── */
add_action( 'plugins_loaded', array( 'Arvan_Reseller_Admin', 'init' ) );

/* ─── Plugin action link: Settings shortcut ────────────────────── */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
    $settings_link = '<a href="' . admin_url( 'admin.php?page=arvan-reseller' ) . '">' . esc_html__( 'Settings', 'arvan-reseller-plugin' ) . '</a>';
    array_unshift( $links, $settings_link );
    return $links;
} );

/* ─── Frontend styles: isolated ARP layout + RTL reset ─────────── */
add_action( 'wp_enqueue_scripts', 'arp_enqueue_frontend_styles' );

function arp_enqueue_frontend_styles(): void {
    wp_enqueue_style(
        'arp-frontend',
        ARP_PLUGIN_URL . 'assets/arp-frontend.css',
        array(),
        ARP_VERSION
    );
}

/* ─── Sorkhab Design System styles: frontend + admin ───────────── */
add_action( 'wp_enqueue_scripts', 'arp_enqueue_sorkhab_styles' );
add_action( 'admin_enqueue_scripts', 'arp_enqueue_sorkhab_styles' );

function arp_enqueue_sorkhab_styles(): void {
    wp_enqueue_style(
        'arp-sorkhab-design',
        ARP_PLUGIN_URL . 'assets/css/sorkhab-design.css',
        array(),
        ARP_VERSION
    );

    /* ── Storefront color theme (2 options: blue / violet) ─────── */
    static $theme_injected = false;
    if ( $theme_injected ) {
        return;
    }
    $theme_injected = true;

    $theme = (string) get_option( 'arp_theme_color', 'blue' );
    $overrides = array(
        'blue'   => '',
        // Override BOTH token systems: the --arp-primary-* palette used by the
        // Tailwind-style utilities in arp-frontend.css (bg/text/border/gradient),
        // and the --sorkhab-* tokens used by sorkhab-design.css components.
        'violet' => '.arp-sorkhab-container,.arp-card-wrap,.arp-wrap,.arp,.arp-chat-wrap{'
            . '--arp-primary-50:#f5f3ff;--arp-primary-100:#ede9fe;--arp-primary-200:#ddd6fe;'
            . '--arp-primary-300:#c4b5fd;--arp-primary-400:#a78bfa;--arp-primary-500:#7c3aed;'
            . '--arp-primary-600:#6d28d9;--arp-primary-700:#5b21b6;--arp-primary-800:#4c1d95;--arp-primary-900:#2e1065;'
            . '--arp-shadow-hover:0 8px 24px rgba(124,58,237,.12);'
            . '--arp-shadow-btn:0 4px 12px rgba(124,58,237,.3);'
            . '--arp-shadow-glow:0 0 0 3px rgba(124,58,237,.15);}'
            . ':root{--sorkhab-primary:#7c3aed;--sorkhab-primary-hover:#6d28d9;--sorkhab-text-muted:#8b7bb8;}',
    );
    $css = isset( $overrides[ $theme ] ) ? $overrides[ $theme ] : '';
    if ( '' !== $css ) {
        wp_add_inline_style( 'arp-sorkhab-design', $css );
    }
}

/* ─── Frontend shortcodes ──────────────────────────────────────── */
add_action( 'plugins_loaded', array( 'Arvan_Reseller_Gateway', 'init' ) );
add_action( 'plugins_loaded', array( 'Arvan_Reseller_Products', 'init' ) );

/* ─── Cron: hourly usage accounting ─────────────────────────────── */
add_action( 'plugins_loaded', array( 'Arvan_Reseller_Cron', 'init' ) );

/* ─── Agent chat shortcode ──────────────────────────────────── */
add_action( 'plugins_loaded', array( 'Arvan_Reseller_Agent_Shortcode', 'init' ) );
