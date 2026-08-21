<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registers the admin settings page under Arvan Reseller.
 *
 * Sections
 * ────────
 * 1. Access Token  — validates a token against includes/tokens.hash
 * 2. API Keys      — multi-key management (add/remove labelled keys)
 * 3. Billing       — margin % + low-balance threshold
 * 4. Branding      — logo, business name, about us, contact info
 */
final class Arvan_Reseller_Admin {

    private const OPTION_GROUP  = 'arp_settings';
    public const PAGE_SLUG      = 'arvan-reseller';

    /** True once the store header has been printed via wp_body_open. */
    private static $store_header_printed = false;

    /* =================================================================
     * Bootstrap
     * ================================================================*/
    public static function init(): void {
        add_action( 'admin_menu',            array( __CLASS__, 'add_menu' ) );
        add_action( 'admin_init',            array( __CLASS__, 'register_settings' ) );
        add_action( 'admin_notices',         array( __CLASS__, 'low_balance_notice' ) );
        add_action( 'admin_init',            array( __CLASS__, 'handle_api_keys_action' ) );
        add_action( 'admin_init',            array( __CLASS__, 'handle_demo_pages_action' ) );
        add_action( 'admin_init',            array( __CLASS__, 'handle_simulate_usage_action' ) );
        add_action( 'admin_init',            array( __CLASS__, 'handle_run_cron_action' ) );
        add_action( 'admin_init',            array( __CLASS__, 'handle_run_settlement_action' ) );
        add_action( 'admin_init',            array( __CLASS__, 'handle_demo_scenario_action' ) );
        add_action( 'admin_init',            array( __CLASS__, 'handle_wallet_logs_export' ) );

        /* ── Frontend: full-width layout for demo pages ────── */
        add_filter( 'body_class',            array( __CLASS__, 'add_frontend_body_classes' ) );
        add_action( 'wp_enqueue_scripts',    array( __CLASS__, 'enqueue_frontend_styles' ) );
        add_filter( 'the_content',           array( __CLASS__, 'storefront_brand_wrap' ) );

        /* Store header is rendered at the very top of the page
         * (wp_body_open), so it replaces the theme's own header bar. */
        add_action( 'wp_body_open',          array( __CLASS__, 'storefront_top_header' ), 1 );

        /* Force Persian titles on the storefront pages at render time,
         * even if the stored post_title is still the original English. */
        add_filter( 'the_title',             array( __CLASS__, 'storefront_page_title' ), 10, 2 );
        add_filter( 'document_title_parts',  array( __CLASS__, 'storefront_document_title' ) );
    }

    /* =================================================================
     * Storefront branding — render the reseller's logo, business name
     * and contact info above/below every demo page (from the Branding
     * settings section).
     * ================================================================*/
    /**
     * Whether the current request is one of the plugin's storefront pages.
     */
    private static function is_storefront_page(): bool {
        if ( is_admin() || ! is_singular() ) {
            return false;
        }
        $post = get_post();
        if ( ! $post ) {
            return false;
        }
        return in_array( $post->post_name, self::get_frontend_slugs(), true );
    }

    /**
     * Print the store header at the very top of the page (right after
     * <body>), replacing the theme's own header on storefront pages.
     */
    public static function storefront_top_header(): void {
        if ( ! self::is_storefront_page() ) {
            return;
        }
        self::$store_header_printed = true;
        echo self::storefront_header_html(); // phpcs:ignore WordPress.Security.EscapeOutput
    }

    public static function storefront_brand_wrap( $content ) {
        if ( ! self::is_storefront_page() ) {
            return $content;
        }

        // If the theme never fires wp_body_open, fall back to rendering the
        // header at the top of the content so it never disappears.
        $header = self::$store_header_printed ? '' : self::storefront_header_html();
        return $header . $content . self::storefront_footer_html();
    }

    /**
     * Translated title for a storefront page slug (empty when unknown).
     */
    private static function get_store_title( string $slug ): string {
        $titles = array(
            'arp-buy-cloud-server' => __( 'Buy Cloud Server', 'arvan-reseller-plugin' ),
            'arp-cdn-plans'        => __( 'Order CDN', 'arvan-reseller-plugin' ),
            'arp-object-storage'   => __( 'Object Storage', 'arvan-reseller-plugin' ),
            'arp-my-wallet'        => __( 'My Wallet', 'arvan-reseller-plugin' ),
            'arp-my-services'      => __( 'My Services', 'arvan-reseller-plugin' ),
            'arp-agent-chat'       => __( 'Smart Support', 'arvan-reseller-plugin' ),
        );
        return $titles[ $slug ] ?? '';
    }

    /**
     * the_title filter — show the Persian title on storefront pages.
     */
    public static function storefront_page_title( $title, $id = null ) {
        if ( is_admin() ) {
            return $title;
        }
        $post = $id ? get_post( $id ) : get_post();
        if ( ! $post ) {
            return $title;
        }
        $t = self::get_store_title( (string) $post->post_name );
        return '' !== $t ? $t : $title;
    }

    /**
     * document_title_parts filter — Persian browser-tab title.
     */
    public static function storefront_document_title( $parts ) {
        if ( is_admin() || ! is_singular() ) {
            return $parts;
        }
        $post = get_post();
        if ( ! $post ) {
            return $parts;
        }
        $t = self::get_store_title( (string) $post->post_name );
        if ( '' !== $t ) {
            $parts['title'] = $t;
        }
        return $parts;
    }

    /**
     * Build the list of storefront pages (slug + translated title + permalink).
     * Used by the store header navigation and the footer quick-links.
     *
     * @return array<int, array{slug: string, title: string, icon: string, url: string}>
     */
    private static function get_store_pages(): array {
        $defs = array(
            array( 'slug' => 'arp-buy-cloud-server', 'title' => __( 'Buy Cloud Server', 'arvan-reseller-plugin' ), 'icon' => '🖥️' ),
            array( 'slug' => 'arp-cdn-plans',        'title' => __( 'Order CDN', 'arvan-reseller-plugin' ),        'icon' => '🌐' ),
            array( 'slug' => 'arp-object-storage',   'title' => __( 'Object Storage', 'arvan-reseller-plugin' ),   'icon' => '☁️' ),
            array( 'slug' => 'arp-my-wallet',        'title' => __( 'My Wallet', 'arvan-reseller-plugin' ),        'icon' => '💰' ),
            array( 'slug' => 'arp-my-services',      'title' => __( 'My Services', 'arvan-reseller-plugin' ),      'icon' => '📦' ),
            array( 'slug' => 'arp-agent-chat',       'title' => __( 'Smart Support', 'arvan-reseller-plugin' ),    'icon' => '🤖' ),
        );

        $pages = array();
        foreach ( $defs as $def ) {
            $page = get_page_by_path( $def['slug'] );
            $pages[] = array(
                'slug'  => $def['slug'],
                'title' => $def['title'],
                'icon'  => $def['icon'],
                'url'   => ( $page && 'publish' === $page->post_status ) ? get_permalink( $page->ID ) : '',
            );
        }
        return $pages;
    }

    /**
     * Store header: business logo + name (NO contact numbers here — those
     * belong in the footer) plus a storefront navigation bar linking to the
     * demo pages, so the frontend reads like a professional online store.
     */
    public static function storefront_header_html(): string {
        $logo = esc_url( (string) get_option( 'arp_brand_logo', '' ) );
        $name = (string) get_option( 'arp_brand_name', '' );
        if ( '' === $name ) {
            $name = get_bloginfo( 'name' );
        }

        $html  = '<header class="arp-store-header arp-sorkhab-container">';
        $html .= '<div class="arp-store-bar">';
        $html .= '<div class="arp-store-brand">';
        // Logo first, then the store name — always side by side.
        if ( '' !== $logo ) {
            $html .= '<img class="arp-store-logo" src="' . $logo . '" alt="' . esc_attr( $name ) . '" />';
        }
        $html .= '<span class="arp-store-name">' . esc_html( $name ) . '</span>';
        $html .= '</div>';

        // Storefront navigation — links to the demo pages.
        $nav = '';
        foreach ( self::get_store_pages() as $item ) {
            if ( '' === $item['url'] ) {
                continue;
            }
            $nav .= '<a class="arp-store-nav-link" href="' . esc_url( $item['url'] ) . '">'
                  . esc_html( $item['icon'] ) . ' ' . esc_html( $item['title'] ) . '</a>';
        }
        if ( '' !== $nav ) {
            $html .= '<nav class="arp-store-nav" aria-label="' . esc_attr__( 'Store Navigation', 'arvan-reseller-plugin' ) . '">' . $nav . '</nav>';
        }
        $html .= '</div>';
        $html .= '</header>';

        return $html;
    }

    /**
     * Store footer: about us + contact info + quick links.
     */
    public static function storefront_footer_html(): string {
        $about   = (string) get_option( 'arp_brand_about', '' );
        $contact = (string) get_option( 'arp_brand_contact', '' );

        $html = '<footer class="arp-store-footer arp-sorkhab-container">';

        // Column 1: About us.
        $html .= '<div class="arp-store-footer-col">';
        if ( '' !== $about ) {
            $html .= '<span class="arp-store-footer-title">' . esc_html__( 'About us', 'arvan-reseller-plugin' ) . '</span>';
            $html .= '<p>' . esc_html( $about ) . '</p>';
        }
        $html .= '</div>';

        // Column 2: Contact info.
        $html .= '<div class="arp-store-footer-col">';
        if ( '' !== $contact ) {
            $html .= '<span class="arp-store-footer-title">' . esc_html__( 'Contact', 'arvan-reseller-plugin' ) . '</span>';
            $html .= '<p class="arp-store-contact">' . nl2br( esc_html( $contact ) ) . '</p>';
        }
        $html .= '</div>';

        // Column 3: Quick links.
        $links = '';
        foreach ( self::get_store_pages() as $item ) {
            if ( '' === $item['url'] ) {
                continue;
            }
            $links .= '<a class="arp-store-footer-link" href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['title'] ) . '</a>';
        }
        if ( '' !== $links ) {
            $html .= '<div class="arp-store-footer-col">';
            $html .= '<span class="arp-store-footer-title">' . esc_html__( 'Quick Links', 'arvan-reseller-plugin' ) . '</span>';
            $html .= $links;
            $html .= '</div>';
        }

        $html .= '</footer>';

        return $html;
    }

    /* =================================================================
     * Menu entry
     * ================================================================*/
    public static function add_menu(): void {
        add_menu_page(
            __( 'Arvan Reseller', 'arvan-reseller-plugin' ),
            __( 'Arvan Reseller', 'arvan-reseller-plugin' ),
            'manage_options',
            self::PAGE_SLUG,
            array( __CLASS__, 'render_page' ),
            'dashicons-cloud',
            80
        );

        /* ── Reporting submenus ─────────────────────────────── */
        add_submenu_page(
            self::PAGE_SLUG,
            __( 'Users Overview', 'arvan-reseller-plugin' ),
            __( 'Users Overview', 'arvan-reseller-plugin' ),
            'manage_options',
            'arp-users-overview',
            array( __CLASS__, 'render_users_overview' )
        );

        add_submenu_page(
            self::PAGE_SLUG,
            __( 'Wallet Logs', 'arvan-reseller-plugin' ),
            __( 'Wallet Logs', 'arvan-reseller-plugin' ),
            'manage_options',
            'arp-wallet-logs',
            array( __CLASS__, 'render_wallet_logs' )
        );

        add_submenu_page(
            self::PAGE_SLUG,
            __( 'Services Tracking', 'arvan-reseller-plugin' ),
            __( 'Services Tracking', 'arvan-reseller-plugin' ),
            'manage_options',
            'arp-services-tracking',
            array( __CLASS__, 'render_services_tracking' )
        );

        add_submenu_page(
            self::PAGE_SLUG,
            __( 'Frontend Pages', 'arvan-reseller-plugin' ),
            __( 'Frontend Pages', 'arvan-reseller-plugin' ),
            'manage_options',
            'arp-frontend-pages',
            array( __CLASS__, 'render_frontend_pages' )
        );

        add_submenu_page(
            self::PAGE_SLUG,
            __( 'Settlements', 'arvan-reseller-plugin' ),
            __( 'Settlements', 'arvan-reseller-plugin' ),
            'manage_options',
            'arp-settlements',
            array( __CLASS__, 'render_settlements' )
        );

        add_submenu_page(
            self::PAGE_SLUG,
            __( 'Reseller Report', 'arvan-reseller-plugin' ),
            __( 'Reseller Report', 'arvan-reseller-plugin' ),
            'manage_options',
            'arp-reseller-report',
            array( __CLASS__, 'render_reseller_report' )
        );

        /* ── Demo Pages Creator submenu ─────────────────────── */
        add_submenu_page(
            self::PAGE_SLUG,
            __( 'Create Demo Pages', 'arvan-reseller-plugin' ),
            __( 'Create Demo Pages', 'arvan-reseller-plugin' ),
            'manage_options',
            'arp-create-demo-pages',
            array( __CLASS__, 'render_create_demo_pages' )
        );
    }

    /* =================================================================
     * Settings registration (Settings API)
     * ================================================================*/
    public static function register_settings(): void {

        /* ── Section 1: Access Token ────────────────────────────── */
        register_setting( self::OPTION_GROUP, 'arp_access_token', array(
            'type'              => 'string',
            'sanitize_callback' => array( __CLASS__, 'sanitize_access_token' ),
            'default'           => '',
        ) );

        add_settings_section(
            'arp_section_token',
            __( 'Access Token Validation', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'section_token_desc' ),
            self::PAGE_SLUG
        );

        add_settings_field(
            'arp_access_token',
            __( 'Access Token', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_access_token' ),
            self::PAGE_SLUG,
            'arp_section_token'
        );

        /* ── Section 2: Multi-Key API Management ────────────────── */
        register_setting( self::OPTION_GROUP, 'arp_api_keys', array(
            'type'              => 'string',
            'sanitize_callback' => array( __CLASS__, 'sanitize_api_keys' ),
            'default'           => '[]',
        ) );

        add_settings_section(
            'arp_section_api_keys',
            __( 'Arvancloud API Keys', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'section_api_keys_desc' ),
            self::PAGE_SLUG
        );

        add_settings_field(
            'arp_api_keys',
            __( 'API Keys', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_api_keys' ),
            self::PAGE_SLUG,
            'arp_section_api_keys'
        );

        /* ── Section 3: Agent API (Smart Support) ───────────────── */
        register_setting( self::OPTION_GROUP, 'arp_agent_api_url', array(
            'type'              => 'string',
            'sanitize_callback' => array( __CLASS__, 'sanitize_agent_api_url' ),
            'default'           => 'https://api.openai.com/v1/chat/completions',
        ) );

        register_setting( self::OPTION_GROUP, 'arp_agent_api_key', array(
            'type'              => 'string',
            'sanitize_callback' => array( __CLASS__, 'sanitize_agent_api_key' ),
            'default'           => '',
        ) );

        register_setting( self::OPTION_GROUP, 'arp_agent_model', array(
            'type'              => 'string',
            'sanitize_callback' => array( __CLASS__, 'sanitize_agent_model' ),
            'default'           => 'gpt-4o',
        ) );

        add_settings_section(
            'arp_section_agent_api',
            __( 'Agent API (Smart Support)', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'section_agent_api_desc' ),
            self::PAGE_SLUG
        );

        add_settings_field(
            'arp_agent_api_url',
            __( 'Agent Endpoint URL', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_agent_api_url' ),
            self::PAGE_SLUG,
            'arp_section_agent_api'
        );

        add_settings_field(
            'arp_agent_api_key',
            __( 'Agent API Key', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_agent_api_key' ),
            self::PAGE_SLUG,
            'arp_section_agent_api'
        );

        add_settings_field(
            'arp_agent_model',
            __( 'Agent Model', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_agent_model' ),
            self::PAGE_SLUG,
            'arp_section_agent_api'
        );

        register_setting( self::OPTION_GROUP, 'arp_agent_charge_enabled', array(
            'type'              => 'boolean',
            'sanitize_callback' => array( __CLASS__, 'sanitize_agent_charge_enabled' ),
            'default'           => '1',
        ) );

        register_setting( self::OPTION_GROUP, 'arp_agent_charge_max', array(
            'type'              => 'number',
            'sanitize_callback' => array( __CLASS__, 'sanitize_agent_charge_max' ),
            'default'           => 100,
        ) );

        register_setting( self::OPTION_GROUP, 'arp_chat_icon_enabled', array(
            'type'              => 'boolean',
            'sanitize_callback' => array( __CLASS__, 'sanitize_chat_icon_enabled' ),
            'default'           => '1',
        ) );

        add_settings_field(
            'arp_agent_charge_enabled',
            __( 'Allow Agent Wallet Top-up', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_agent_charge_enabled' ),
            self::PAGE_SLUG,
            'arp_section_agent_api'
        );

        add_settings_field(
            'arp_agent_charge_max',
            __( 'Max Top-up Amount per Request', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_agent_charge_max' ),
            self::PAGE_SLUG,
            'arp_section_agent_api'
        );

        add_settings_field(
            'arp_chat_icon_enabled',
            __( 'Floating Chat Icon', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_chat_icon_enabled' ),
            self::PAGE_SLUG,
            'arp_section_agent_api'
        );

        register_setting( self::OPTION_GROUP, 'arp_chat_icon_position', array(
            'type'              => 'string',
            'sanitize_callback' => array( __CLASS__, 'sanitize_chat_icon_position' ),
            'default'           => 'bottom-right',
        ) );

        register_setting( self::OPTION_GROUP, 'arp_chat_icon_color', array(
            'type'              => 'string',
            'sanitize_callback' => array( __CLASS__, 'sanitize_chat_icon_color' ),
            'default'           => '#0066ff',
        ) );

        register_setting( self::OPTION_GROUP, 'arp_chat_icon_size', array(
            'type'              => 'number',
            'sanitize_callback' => array( __CLASS__, 'sanitize_chat_icon_size' ),
            'default'           => 58,
        ) );

        register_setting( self::OPTION_GROUP, 'arp_chat_icon_avatar', array(
            'type'              => 'string',
            'sanitize_callback' => array( __CLASS__, 'sanitize_chat_icon_avatar' ),
            'default'           => '💬',
        ) );

        add_settings_field(
            'arp_chat_icon_position',
            __( 'Floating Chat Icon Position', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_chat_icon_position' ),
            self::PAGE_SLUG,
            'arp_section_agent_api'
        );

        add_settings_field(
            'arp_chat_icon_color',
            __( 'Floating Chat Icon Color', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_chat_icon_color' ),
            self::PAGE_SLUG,
            'arp_section_agent_api'
        );

        add_settings_field(
            'arp_chat_icon_size',
            __( 'Floating Chat Icon Size', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_chat_icon_size' ),
            self::PAGE_SLUG,
            'arp_section_agent_api'
        );

        add_settings_field(
            'arp_chat_icon_avatar',
            __( 'Floating Chat Icon Avatar', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_chat_icon_avatar' ),
            self::PAGE_SLUG,
            'arp_section_agent_api'
        );

        /* ── Section 4: Billing ─────────────────────────────────── */
        register_setting( self::OPTION_GROUP, 'arp_margin_percentage', array(
            'type'              => 'number',
            'sanitize_callback' => array( __CLASS__, 'sanitize_margin' ),
            'default'           => 0,
        ) );

        register_setting( self::OPTION_GROUP, 'arp_low_balance_threshold', array(
            'type'              => 'number',
            'sanitize_callback' => array( __CLASS__, 'sanitize_threshold' ),
            'default'           => 0,
        ) );

        add_settings_section(
            'arp_section_billing',
            __( 'Billing Settings', 'arvan-reseller-plugin' ),
            '__return_false',
            self::PAGE_SLUG
        );

        add_settings_field(
            'arp_margin_percentage',
            __( 'Reseller Margin (%)', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_margin' ),
            self::PAGE_SLUG,
            'arp_section_billing'
        );

        add_settings_field(
            'arp_low_balance_threshold',
            __( 'Low Balance Alert Threshold', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_threshold' ),
            self::PAGE_SLUG,
            'arp_section_billing'
        );

        register_setting( self::OPTION_GROUP, 'arp_mock_mode', array(
            'type'              => 'boolean',
            'sanitize_callback' => array( __CLASS__, 'sanitize_mock_mode' ),
            'default'           => false,
        ) );

        add_settings_field(
            'arp_mock_mode',
            __( 'Local Mock Mode', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_mock_mode' ),
            self::PAGE_SLUG,
            'arp_section_billing'
        );

        /* ── Section 5: Branding ────────────────────────────────── */
        register_setting( self::OPTION_GROUP, 'arp_brand_logo', array(
            'type'              => 'string',
            'sanitize_callback' => 'esc_url_raw',
            'default'           => '',
        ) );

        register_setting( self::OPTION_GROUP, 'arp_brand_name', array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '',
        ) );

        register_setting( self::OPTION_GROUP, 'arp_brand_about', array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_textarea_field',
            'default'           => '',
        ) );

        register_setting( self::OPTION_GROUP, 'arp_brand_contact', array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_textarea_field',
            'default'           => '',
        ) );

        register_setting( self::OPTION_GROUP, 'arp_theme_color', array(
            'type'              => 'string',
            'sanitize_callback' => array( __CLASS__, 'sanitize_theme_color' ),
            'default'           => 'blue',
        ) );

        add_settings_section(
            'arp_section_branding',
            __( 'Branding & Business Info', 'arvan-reseller-plugin' ),
            '__return_false',
            self::PAGE_SLUG
        );

        add_settings_field(
            'arp_brand_logo',
            __( 'Reseller Logo URL', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_brand_logo' ),
            self::PAGE_SLUG,
            'arp_section_branding'
        );

        add_settings_field(
            'arp_brand_name',
            __( 'Business Name', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_brand_name' ),
            self::PAGE_SLUG,
            'arp_section_branding'
        );

        add_settings_field(
            'arp_brand_about',
            __( 'About Us', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_brand_about' ),
            self::PAGE_SLUG,
            'arp_section_branding'
        );

        add_settings_field(
            'arp_brand_contact',
            __( 'Contact Information', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_brand_contact' ),
            self::PAGE_SLUG,
            'arp_section_branding'
        );

        add_settings_field(
            'arp_theme_color',
            __( 'Store Color Theme', 'arvan-reseller-plugin' ),
            array( __CLASS__, 'field_theme_color' ),
            self::PAGE_SLUG,
            'arp_section_branding'
        );
    }

    /* =================================================================
     * Section Descriptions
     * ================================================================*/

    public static function section_token_desc(): void {
        echo '<p>' . esc_html__( 'Enter your authorized access token to activate reseller features. The token is verified against a secure hash file.', 'arvan-reseller-plugin' ) . '</p>';
    }

    public static function section_api_keys_desc(): void {
        echo '<p>' . esc_html__( 'Manage multiple Arvancloud API keys. Assign a label to each key for easy identification. The first active key is used for API calls.', 'arvan-reseller-plugin' ) . '</p>';
    }

    public static function section_agent_api_desc(): void {
        echo '<p>' . esc_html__( 'Configure the LLM endpoint used by the Arvan Smart Assistant (agent chat).', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* =================================================================
     * Sanitization callbacks
     * ================================================================*/

    public static function sanitize_access_token( $raw ): string {
        return sanitize_text_field( wp_unslash( $raw ) );
    }

    /* =================================================================
     * Secret encryption helpers (AES-256-CBC when ARP_ENCRYPTION_KEY is
     * defined; otherwise values are stored as-is for backward compatibility).
     * ================================================================*/

    /**
     * Encrypt a secret (API key / agent key) for storage in the database.
     *
     * The stored value is base64(openssl_encrypt(...)) — the same format the
     * Agent Runner's decrypt logic expects. Without ARP_ENCRYPTION_KEY the
     * value is returned unchanged so existing installs keep working.
     */
    public static function encrypt_secret( string $value ): string {
        if ( function_exists( 'openssl_encrypt' ) && defined( 'ARP_ENCRYPTION_KEY' ) && '' !== ARP_ENCRYPTION_KEY ) {
            $encrypted = openssl_encrypt(
                $value,
                'AES-256-CBC',
                ARP_ENCRYPTION_KEY,
                0,
                substr( hash( 'sha256', ARP_ENCRYPTION_KEY ), 0, 16 )
            );
            if ( false !== $encrypted ) {
                return base64_encode( $encrypted );
            }
        }
        return $value;
    }

    /**
     * Decrypt a stored secret. Falls back to the raw value when it was stored
     * in plaintext (install before encryption was introduced).
     */
    public static function decrypt_secret( string $value ): string {
        if ( '' === $value ) {
            return '';
        }
        if ( function_exists( 'openssl_decrypt' ) && defined( 'ARP_ENCRYPTION_KEY' ) && '' !== ARP_ENCRYPTION_KEY ) {
            $decrypted = openssl_decrypt(
                base64_decode( $value, true ),
                'AES-256-CBC',
                ARP_ENCRYPTION_KEY,
                0,
                substr( hash( 'sha256', ARP_ENCRYPTION_KEY ), 0, 16 )
            );
            if ( false !== $decrypted ) {
                return $decrypted;
            }
        }
        return $value;
    }

    public static function sanitize_api_keys( $raw ): string {
        // The settings form submits the multi-row key list as a nested array
        // (arp_api_keys[0][label]…), so WordPress passes an array here — NOT
        // a JSON string. Programmatic saves/tests pass a JSON string. Accept
        // both, otherwise json_decode() fatals on the array input.
        if ( is_array( $raw ) ) {
            $keys = $raw;
        } elseif ( is_string( $raw ) ) {
            $keys = json_decode( wp_unslash( $raw ), true );
        } else {
            $keys = null;
        }
        if ( ! is_array( $keys ) ) {
            return '[]';
        }

        return wp_json_encode( self::sanitize_api_key_entries( $keys ) );
    }

    /**
     * Normalize + encrypt a list of API-key entries (label + key pairs).
     * Empty keys are dropped.
     *
     * @param array $keys  Raw entries as submitted by the form or a JSON decode.
     * @return array<int, array{label: string, key: string}>
     */
    private static function sanitize_api_key_entries( array $keys ): array {
        $clean = array();
        foreach ( $keys as $entry ) {
            if ( ! is_array( $entry ) ) {
                continue;
            }
            $label = isset( $entry['label'] ) ? sanitize_text_field( $entry['label'] ) : '';
            $key   = isset( $entry['key'] ) ? sanitize_text_field( $entry['key'] ) : '';
            if ( '' !== $key ) {
                $clean[] = array(
                    'label' => $label,
                    'key'   => self::encrypt_secret( $key ),
                );
            }
        }
        return $clean;
    }

    public static function sanitize_margin( $raw ): float {
        $val = (float) $raw;
        if ( $val < 0 ) {
            $val = 0;
        }
        if ( $val > 20 ) {
            $val = 20;
        }
        return round( $val, 2 );
    }

    public static function sanitize_threshold( $raw ): float {
        $val = (float) $raw;
        return $val < 0 ? 0 : round( $val, 4 );
    }

    public static function sanitize_agent_api_url( $raw ): string {
        return esc_url_raw( trim( (string) wp_unslash( $raw ) ), array( 'http', 'https' ) );
    }

    public static function sanitize_agent_api_key( $raw ): string {
        $key = sanitize_text_field( wp_unslash( $raw ) );

        // Blank field → keep the currently stored key untouched.
        if ( '' === $key ) {
            return (string) get_option( 'arp_agent_api_key', '' );
        }

        return self::encrypt_secret( $key );
    }

    public static function sanitize_agent_model( $raw ): string {
        return sanitize_text_field( wp_unslash( $raw ) );
    }

    public static function sanitize_agent_charge_enabled( $raw ): string {
        return '1' === sanitize_text_field( wp_unslash( $raw ) ) ? '1' : '0';
    }

    public static function sanitize_agent_charge_max( $raw ): float {
        $val = (float) $raw;
        return $val < 0 ? 0 : round( $val, 2 );
    }

    public static function sanitize_chat_icon_enabled( $raw ): string {
        return '1' === sanitize_text_field( wp_unslash( $raw ) ) ? '1' : '0';
    }

    /**
     * Floating icon corner: only 'bottom-right' or 'bottom-left' is accepted.
     */
    public static function sanitize_chat_icon_position( $raw ): string {
        $val = sanitize_text_field( wp_unslash( $raw ) );
        return in_array( $val, array( 'bottom-right', 'bottom-left' ), true ) ? $val : 'bottom-right';
    }

    /**
     * Floating icon color: accept #rgb / #rrggbb / rrggbb, normalise to #rrggbb.
     */
    public static function sanitize_chat_icon_color( $raw ): string {
        $val = trim( (string) wp_unslash( $raw ) );
        $val = ltrim( $val, '#' );
        if ( 3 === strlen( $val ) && ctype_xdigit( $val ) ) {
            $val = $val[0] . $val[0] . $val[1] . $val[1] . $val[2] . $val[2];
        }
        if ( 6 !== strlen( $val ) || ! ctype_xdigit( $val ) ) {
            return '#0066ff';
        }
        return '#' . strtolower( $val );
    }

    /**
     * Floating icon diameter: clamp to the 36–96 px range.
     */
    public static function sanitize_chat_icon_size( $raw ): int {
        $size = (int) sanitize_text_field( wp_unslash( $raw ) );
        return max( 36, min( 96, $size ) );
    }

    /**
     * Floating icon avatar: plain text (emoji or an image URL).
     */
    public static function sanitize_chat_icon_avatar( $raw ): string {
        return sanitize_text_field( wp_unslash( $raw ) );
    }

    public static function sanitize_theme_color( $raw ): string {
        $val = sanitize_text_field( wp_unslash( $raw ) );
        return in_array( $val, array( 'blue', 'violet' ), true ) ? $val : 'blue';
    }

    /* =================================================================
     * Access Token Validation
     * ================================================================*/

    /**
     * Validate a plain-text token against the hashed tokens file.
     *
     * @param string $token  Plain-text access token.
     * @return bool  True if the token matches any hash in tokens.hash.
     */
    public static function validate_access_token( string $token ): bool {
        if ( '' === $token ) {
            return false;
        }

        $hash_file = ARP_PLUGIN_DIR . 'includes/tokens.hash';
        if ( ! file_exists( $hash_file ) ) {
            return false;
        }

        $hashes = file( $hash_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
        if ( ! is_array( $hashes ) || empty( $hashes ) ) {
            return false;
        }

        foreach ( $hashes as $hash ) {
            if ( password_verify( $token, trim( $hash ) ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if the currently saved token is valid.
     *
     * @return bool
     */
    public static function is_token_valid(): bool {
        $saved = get_option( 'arp_access_token', '' );
        return self::validate_access_token( $saved );
    }

    /* =================================================================
     * Multi-Key API Helpers
     * ================================================================*/

    /**
     * Get the stored API keys as an array.
     *
     * @return array<int, array{label: string, key: string}>
     */
    public static function get_api_keys(): array {
        $raw  = get_option( 'arp_api_keys', '[]' );
        $keys = json_decode( $raw, true );
        if ( ! is_array( $keys ) ) {
            return array();
        }
        // Decrypt stored secrets so the active key can be sent to Arvancloud
        // and the admin form can show the plaintext again.
        foreach ( $keys as &$entry ) {
            if ( is_array( $entry ) && isset( $entry['key'] ) ) {
                $entry['key'] = self::decrypt_secret( (string) $entry['key'] );
            }
        }
        return $keys;
    }

    /**
     * Get the first active API key string (used by Arvan_Api class).
     *
     * @return string  The key value, or empty string if none.
     */
    public static function get_active_api_key(): string {
        $keys = self::get_api_keys();
        if ( ! empty( $keys[0]['key'] ) ) {
            return $keys[0]['key'];
        }
        // Fallback to legacy single key.
        return (string) get_option( 'arp_api_key', '' );
    }

    /**
     * Remove an API key by index.
     */
    public static function remove_api_key( int $index ): void {
        $keys = self::get_api_keys();
        if ( isset( $keys[ $index ] ) ) {
            array_splice( $keys, $index, 1 );
            // get_api_keys() returns decrypted plaintext — re-encrypt the
            // remaining keys before persisting them.
            update_option( 'arp_api_keys', wp_json_encode( self::sanitize_api_key_entries( $keys ) ) );
        }
    }

    /**
     * Handle add/remove actions for API keys (nonce-protected).
     */
    public static function handle_api_keys_action(): void {
        if ( ! isset( $_POST['arp_api_keys_action'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_arp_api_keys_nonce'] ?? '' ) ), 'arp_api_keys_action' ) ) {
            return;
        }

        $action = sanitize_text_field( wp_unslash( $_POST['arp_api_keys_action'] ) );

        if ( 'remove' === $action && isset( $_POST['arp_remove_key_index'] ) ) {
            $index = (int) $_POST['arp_remove_key_index'];
            self::remove_api_key( $index );
            wp_safe_redirect( admin_url( 'admin.php?page=arvan-reseller&key_removed=1' ) );
            exit;
        }
    }

    /* =================================================================
     * Demo helper: backfill hourly usage logs for every active service
     * so the demo video shows a populated usage log immediately.
     * ================================================================*/
    public static function handle_simulate_usage_action(): void {
        if ( ! isset( $_POST['arp_simulate_usage'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_arp_simulate_usage_nonce'] ?? '' ) ), 'arp_simulate_usage' ) ) {
            return;
        }

        $inserted = self::run_usage_simulation();
        wp_safe_redirect( admin_url( 'admin.php?page=arp-services-tracking&usage_simulated=' . $inserted ) );
        exit;
    }

    /**
     * Run the accounting cron once right now (admin button for the demo).
     * Suspend/terminate calls hit the Arvancloud API; without a configured
     * key they fail gracefully while the LOCAL statuses still update.
     */
    public static function handle_run_cron_action(): void {
        if ( ! isset( $_POST['arp_run_cron'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_arp_run_cron_nonce'] ?? '' ) ), 'arp_run_cron' ) ) {
            return;
        }

        if ( class_exists( 'Arvan_Reseller_Cron' ) ) {
            Arvan_Reseller_Cron::run();
        }
        wp_safe_redirect( admin_url( 'admin.php?page=arp-services-tracking&cron_ran=1' ) );
        exit;
    }

    /**
     * Run the daily settlement once right now (admin button for the demo).
     * Aggregates the usage logs into a wp_arvan_settlements row.
     */
    public static function handle_run_settlement_action(): void {
        if ( ! isset( $_POST['arp_run_settlement'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_arp_run_settlement_nonce'] ?? '' ) ), 'arp_run_settlement' ) ) {
            return;
        }

        if ( class_exists( 'Arvan_Reseller_Cron' ) ) {
            Arvan_Reseller_Cron::run_settlement();
        }
        wp_safe_redirect( admin_url( 'admin.php?page=arp-services-tracking&settlement_ran=1' ) );
        exit;
    }

    /**
     * Full automated demo scenario: backfill 30 days of hourly usage for every
     * active service, drain the owners' wallets, then run the cron twice so
     * the auto-suspend and auto-terminate flow is visible in the demo video.
     */
    public static function handle_demo_scenario_action(): void {
        if ( ! isset( $_POST['arp_demo_scenario'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_arp_demo_scenario_nonce'] ?? '' ) ), 'arp_demo_scenario' ) ) {
            return;
        }

        $summary = self::run_demo_scenario();
        wp_safe_redirect( admin_url( 'admin.php?page=arp-services-tracking&demo_scenario=' . rawurlencode( $summary ) ) );
        exit;
    }

    /**
     * Execute the demo scenario and return a CSV-ish summary string
     * "backfilled,drained,affected" for the redirect notice.
     */
    private static function run_demo_scenario(): string {
        global $wpdb;

        $services = Arvan_Reseller_Services::get_all_active_services();
        if ( empty( $services ) ) {
            return '0,0,0';
        }

        $log_table    = $wpdb->prefix . 'arvan_usage_logs';
        $wallet_table = $wpdb->prefix . 'arvan_wallets';
        $days         = 30;
        $hours        = $days * 24;
        $margin       = (float) get_option( 'arp_margin_percentage', 0 );
        $backfilled   = 0;
        $drained      = 0;

        foreach ( $services as $svc ) {
            $monthly_raw = Arvan_Reseller_Services::get_meta( (int) $svc->id, (int) $svc->user_id, 'monthly_price' );
            $monthly = ( null !== $monthly_raw && is_numeric( $monthly_raw ) )
                ? (float) $monthly_raw
                : round( Arvan_Reseller_Services::estimate_monthly_price( (string) $svc->product_type ) * ( 1 + $margin / 100 ), 2 );
            $hourly = round( $monthly / 720, 6 );

            // Bulk backfill: one INSERT with 30 days of hourly records.
            $values = array();
            $params = array();
            for ( $h = $hours - 1; $h >= 0; $h-- ) {
                $values[] = '(%d, %s, %s, %s)';
                $params[] = (int) $svc->id;
                $params[] = number_format( $hourly, 4, '.', '' );
                $params[] = wp_json_encode( array( 'hourly_rate' => $hourly, 'monthly_price' => $monthly ) );
                $params[] = gmdate( 'Y-m-d H:i:s', time() - $h * 3600 );
            }
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query(
                $wpdb->prepare(
                    "INSERT INTO {$log_table} (service_id, amount_deducted, usage_data, timestamp) VALUES " . implode( ', ', $values ),
                    $params
                )
            );
            $backfilled += $hours;

            // Drain the owner's wallet to zero so billing stops immediately.
            Arvan_Reseller_Wallet::ensure_wallet( (int) $svc->user_id );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $updated = $wpdb->query(
                $wpdb->prepare( "UPDATE {$wallet_table} SET balance = 0 WHERE user_id = %d", (int) $svc->user_id )
            );
            if ( $updated ) {
                $drained++;
            }
        }

        // First cron pass suspends (active → deactive); the second pass
        // terminates (deactive + 72h grace already expired).
        $before = self::demo_status_counts();
        if ( class_exists( 'Arvan_Reseller_Cron' ) ) {
            Arvan_Reseller_Cron::run();
            Arvan_Reseller_Cron::run();
        }
        $after = self::demo_status_counts();

        $affected = ( $after['suspended'] + $after['terminated'] ) - ( $before['suspended'] + $before['terminated'] );
        return $backfilled . ',' . $drained . ',' . max( 0, $affected );
    }

    /**
     * Count services currently in suspended (deactive) and terminated states.
     */
    private static function demo_status_counts(): array {
        global $wpdb;

        $table = $wpdb->prefix . 'arvan_services';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return array(
            'suspended'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'deactive'" ),
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            'terminated' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'terminated'" ),
        );
    }

    /**
     * Insert 12 hourly usage-log records per active service (past 12 hours)
     * using the same math as the billing cron (monthly/720 + reseller margin).
     *
     * @return int Number of log rows inserted.
     */
    private static function run_usage_simulation(): int {
        $services = Arvan_Reseller_Services::get_all_active_services();
        if ( empty( $services ) ) {
            return 0;
        }

        $margin = (float) get_option( 'arp_margin_percentage', 0 );
        $inserted = 0;

        foreach ( $services as $svc ) {
            $monthly_raw = Arvan_Reseller_Services::get_meta( (int) $svc->id, (int) $svc->user_id, 'monthly_price' );
            $monthly = ( null !== $monthly_raw && is_numeric( $monthly_raw ) )
                ? (float) $monthly_raw
                : round( Arvan_Reseller_Services::estimate_monthly_price( (string) $svc->product_type ) * ( 1 + $margin / 100 ), 2 );

            $hourly = round( $monthly / 720, 6 );

            // Backfill 12 hourly deductions (last 12 hours).
            for ( $h = 11; $h >= 0; $h-- ) {
                $ts = gmdate( 'Y-m-d H:i:s', time() - $h * 3600 );
                $res = Arvan_Reseller_Services::log_usage(
                    (int) $svc->id,
                    $hourly,
                    array(
                        'hourly_rate'   => $hourly,
                        'monthly_price' => $monthly,
                    ),
                    $ts
                );
                if ( ! is_wp_error( $res ) ) {
                    $inserted++;
                }
            }
        }

        return $inserted;
    }

    /* =================================================================
     * Field Renderers
     * ================================================================*/

    /* ── Access Token ──────────────────────────────────────────── */
    public static function field_access_token(): void {
        $val = esc_attr( get_option( 'arp_access_token', '' ) );
        $valid = self::is_token_valid();
        $status_html = $valid
            ? '<span style="color:#28a745;font-weight:600;">✓ ' . esc_html__( 'Valid', 'arvan-reseller-plugin' ) . '</span>'
            : '<span style="color:#dc3545;font-weight:600;">✗ ' . esc_html__( 'Invalid or missing', 'arvan-reseller-plugin' ) . '</span>';

        printf(
            '<input type="password" name="arp_access_token" value="%s" class="regular-text" autocomplete="off" />',
            $val
        );
        echo ' ' . $status_html;
        echo '<p class="description">' . esc_html__( 'Enter your authorized access token. This is validated against the secure hash file before activating reseller features.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Multi-Key API Management ──────────────────────────────── */
    public static function field_api_keys(): void {
        $keys = self::get_api_keys();

        echo '<div id="arp-api-keys-list">';
        if ( ! empty( $keys ) ) {
            foreach ( $keys as $idx => $entry ) {
                self::render_api_key_row( $idx, $entry['label'] ?? '', $entry['key'] ?? '' );
            }
        } else {
            echo '<p class="description" id="arp-api-keys-empty" style="color:#888;">' . esc_html__( 'No API keys added yet. Use the button below to add your first Arvancloud key.', 'arvan-reseller-plugin' ) . '</p>';
        }
        echo '</div>';

        echo '<button type="button" id="arp-api-key-add" class="button button-secondary" style="margin-top:8px;">➕ ' . esc_html__( 'Add API Key', 'arvan-reseller-plugin' ) . '</button>';

        echo '<p class="description" style="margin-top:8px;">' . esc_html__( 'Add multiple Arvancloud API keys with labels. The first key is used by default for all API calls.', 'arvan-reseller-plugin' ) . '</p>';
        ?>
        <script>
        (function(){
            var list   = document.getElementById('arp-api-keys-list');
            var addBtn = document.getElementById('arp-api-key-add');
            if (!list || !addBtn) return;
            var seq = <?php echo (int) ( count( $keys ) + 1 ); ?>;
            var placeholder = <?php echo wp_json_encode( esc_attr__( 'Label', 'arvan-reseller-plugin' ) ); ?>;
            function rowHtml(index, label, key){
                return '<div class="arp-api-key-row" style="margin-bottom:6px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">'
                    + '<input type="text" name="arp_api_keys[' + index + '][label]" value="' + label + '" placeholder="' + placeholder + '" class="regular-text" style="width:180px;" />'
                    + '<input type="password" name="arp_api_keys[' + index + '][key]" value="' + key + '" class="regular-text" style="width:300px;" autocomplete="off" />'
                    + '<button type="button" class="button arp-api-key-remove" style="color:#dc3545;">✕</button>'
                    + '</div>';
            }
            function renumber(){
                var rows = list.querySelectorAll('.arp-api-key-row');
                for (var i = 0; i < rows.length; i++) {
                    var inputs = rows[i].querySelectorAll('input');
                    if (inputs.length >= 2) {
                        inputs[0].name = 'arp_api_keys[' + i + '][label]';
                        inputs[1].name = 'arp_api_keys[' + i + '][key]';
                    }
                }
                var empty = document.getElementById('arp-api-keys-empty');
                if (empty) empty.style.display = rows.length ? 'none' : '';
            }
            addBtn.addEventListener('click', function(){
                list.insertAdjacentHTML('beforeend', rowHtml(seq, '', ''));
                seq++;
                renumber();
            });
            list.addEventListener('click', function(e){
                var target = e.target;
                if (target && target.classList && target.classList.contains('arp-api-key-remove')) {
                    var row = target.closest ? target.closest('.arp-api-key-row') : target.parentNode;
                    if (row) row.remove();
                    renumber();
                }
            });
            // Keep indices sequential before the options form is saved.
            var form = list.closest ? list.closest('form') : null;
            if (form) form.addEventListener('submit', renumber);
        })();
        </script>
        <?php
    }

    /**
     * Render a single API-key row (label + key + client-side remove).
     */
    private static function render_api_key_row( int $index, string $label, string $key ): void {
        echo '<div class="arp-api-key-row" style="margin-bottom:6px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">';
        printf(
            '<input type="text" name="arp_api_keys[%d][label]" value="%s" placeholder="%s" class="regular-text" style="width:180px;" />',
            $index,
            esc_attr( $label ),
            esc_attr__( 'Label', 'arvan-reseller-plugin' )
        );
        printf(
            '<input type="password" name="arp_api_keys[%d][key]" value="%s" class="regular-text" style="width:300px;" autocomplete="off" />',
            $index,
            esc_attr( $key )
        );
        echo '<button type="button" class="button arp-api-key-remove" style="color:#dc3545;">✕</button>';
        echo '</div>';
    }

    /* ── Agent API: Endpoint URL ──────────────────────────────── */
    public static function field_agent_api_url(): void {
        $val = esc_attr( get_option( 'arp_agent_api_url', 'https://api.openai.com/v1/chat/completions' ) );
        printf(
            '<input type="url" name="arp_agent_api_url" value="%s" class="regular-text" style="width:420px;max-width:100%%;" placeholder="https://api.openai.com/v1/chat/completions" />',
            $val
        );
        echo '<p class="description">' . esc_html__( 'OpenAI-compatible chat completions endpoint used by the agent (OpenAI, Gemini, or any compatible gateway).', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Agent API: Key ───────────────────────────────────────── */
    public static function field_agent_api_key(): void {
        $stored = (string) get_option( 'arp_agent_api_key', '' );
        $status = '' !== $stored
            ? '<span style="color:#28a745;font-weight:600;">✓ ' . esc_html__( 'Key set', 'arvan-reseller-plugin' ) . '</span>'
            : '<span style="color:#dc3545;font-weight:600;">✗ ' . esc_html__( 'Not set', 'arvan-reseller-plugin' ) . '</span>';

        printf(
            '<input type="password" name="arp_agent_api_key" value="" class="regular-text" style="width:420px;max-width:100%%;" autocomplete="new-password" placeholder="%s" />',
            esc_attr__( 'Enter a new API key...', 'arvan-reseller-plugin' )
        );
        echo ' ' . $status;
        echo '<p class="description">' . esc_html__( 'Leave blank to keep the current key. Stored encrypted when ARP_ENCRYPTION_KEY is defined.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Agent API: Model ─────────────────────────────────────── */
    public static function field_agent_model(): void {
        $val = esc_attr( get_option( 'arp_agent_model', 'gpt-4o' ) );
        printf(
            '<input type="text" name="arp_agent_model" value="%s" class="regular-text" style="width:220px;" placeholder="gpt-4o" />',
            $val
        );
        echo '<p class="description">' . esc_html__( 'Model identifier sent to the agent endpoint (e.g. gpt-4o, gpt-4o-mini, gemini-2.0-flash).', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Agent API: Charge toggle ─────────────────────────────── */
    public static function field_agent_charge_enabled(): void {
        $val = (string) get_option( 'arp_agent_charge_enabled', '1' );
        // Hidden input guarantees the option is updated even when unchecked.
        echo '<input type="hidden" name="arp_agent_charge_enabled" value="0" />';
        printf(
            '<label><input type="checkbox" name="arp_agent_charge_enabled" value="1"%s /> %s</label>',
            '1' === $val ? ' checked="checked"' : '',
            esc_html__( 'Let the smart assistant credit user wallets (mock top-ups).', 'arvan-reseller-plugin' )
        );
        echo '<p class="description">' . esc_html__( 'Recommended: OFF in production. When disabled, the agent refuses any wallet top-up request.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Agent API: Floating chat icon ────────────────────────── */
    public static function field_chat_icon_enabled(): void {
        $val = (string) get_option( 'arp_chat_icon_enabled', '1' );
        // Hidden input guarantees the option is updated even when unchecked.
        echo '<input type="hidden" name="arp_chat_icon_enabled" value="0" />';
        printf(
            '<label><input type="checkbox" name="arp_chat_icon_enabled" value="1"%s /> %s</label>',
            '1' === $val ? ' checked="checked"' : '',
            esc_html__( 'Show the floating smart-support chat icon on all plugin pages (except the chat page itself).', 'arvan-reseller-plugin' )
        );
        echo '<p class="description">' . esc_html__( 'The icon opens the smart assistant chat in the bottom-right corner so users can chat from any store page.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Agent API: Floating chat icon position ──────────────── */
    public static function field_chat_icon_position(): void {
        $val = (string) get_option( 'arp_chat_icon_position', 'bottom-right' );
        $options = array(
            'bottom-right' => __( 'Bottom right', 'arvan-reseller-plugin' ),
            'bottom-left'  => __( 'Bottom left', 'arvan-reseller-plugin' ),
        );
        echo '<select name="arp_chat_icon_position">';
        foreach ( $options as $value => $label ) {
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr( $value ),
                $value === $val ? ' selected="selected"' : '',
                esc_html( $label )
            );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Which corner of the screen the floating chat icon (and its popup) sits in.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Agent API: Floating chat icon color ──────────────────── */
    public static function field_chat_icon_color(): void {
        $val = esc_attr( (string) get_option( 'arp_chat_icon_color', '#0066ff' ) );
        printf(
            '<input type="color" name="arp_chat_icon_color" value="%s" /> ',
            $val
        );
        echo '<code>' . $val . '</code>';
        echo '<p class="description">' . esc_html__( 'Background color of the floating chat icon.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Agent API: Floating chat icon size ───────────────────── */
    public static function field_chat_icon_size(): void {
        $val = (int) get_option( 'arp_chat_icon_size', 58 );
        printf(
            '<input type="number" name="arp_chat_icon_size" value="%d" min="36" max="96" step="1" class="small-text" />',
            $val
        );
        echo ' <span>px</span>';
        echo '<p class="description">' . esc_html__( 'Diameter of the round launcher button (36–96 px).', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Agent API: Floating chat icon avatar ─────────────────── */
    public static function field_chat_icon_avatar(): void {
        $current = (string) get_option( 'arp_chat_icon_avatar', '💬' );
        $presets = array(
            '💬' => __( 'Chat bubble (default)', 'arvan-reseller-plugin' ),
            '🤖' => __( 'Robot', 'arvan-reseller-plugin' ),
            '💭' => __( 'Thought bubble', 'arvan-reseller-plugin' ),
            '🎧' => __( 'Headset', 'arvan-reseller-plugin' ),
            '✉️' => __( 'Envelope', 'arvan-reseller-plugin' ),
            '🛟' => __( 'Life buoy', 'arvan-reseller-plugin' ),
            '👋' => __( 'Wave', 'arvan-reseller-plugin' ),
            '🤝' => __( 'Handshake', 'arvan-reseller-plugin' ),
            '😊' => __( 'Smile', 'arvan-reseller-plugin' ),
            '💡' => __( 'Light bulb', 'arvan-reseller-plugin' ),
        );

        // Hidden input carries the final value; the preset grid + custom
        // field below only feed into it (no JS needed to save).
        printf(
            '<input type="hidden" name="arp_chat_icon_avatar" id="arp-chat-avatar-value" value="%s" />',
            esc_attr( $current )
        );

        // Live preview, the exact size/shape of the real launcher.
        echo '<div id="arp-chat-avatar-preview" style="width:58px;height:58px;border-radius:50%;background:#0066ff;color:#fff;display:flex;align-items:center;justify-content:center;font-size:24px;line-height:1;margin-bottom:10px;overflow:hidden;" title="' . esc_attr__( 'Icon preview', 'arvan-reseller-plugin' ) . '">'
            . esc_html( $current ) . '</div>';

        echo '<div id="arp-chat-avatar-presets" style="display:flex;flex-wrap:wrap;gap:6px;max-width:360px;margin-bottom:10px;">';
        foreach ( $presets as $icon => $label ) {
            printf(
                '<button type="button" class="button button-small arp-chat-avatar-preset%s" data-icon="%s" title="%s" style="font-size:18px;line-height:1;padding:4px 8px;">%s</button>',
                $icon === $current ? ' button-primary' : '',
                esc_attr( $icon ),
                esc_attr( $label ),
                esc_html( $icon )
            );
        }
        echo '</div>';

        printf(
            '<input type="text" id="arp-chat-avatar-custom" class="regular-text" value="%s" placeholder="💬" style="width:320px;max-width:100%%;" />',
            esc_attr( $current )
        );
        echo '<p class="description">' . esc_html__( 'Click a preset above, or type any emoji, short text, or image URL. Empty uses the built-in 💬 icon (always shown).', 'arvan-reseller-plugin' ) . '</p>';
        ?>
        <script>
        (function(){
            var hidden   = document.getElementById('arp-chat-avatar-value');
            var custom   = document.getElementById('arp-chat-avatar-custom');
            var preview  = document.getElementById('arp-chat-avatar-preview');
            var buttons  = document.querySelectorAll('.arp-chat-avatar-preset');
            if (!hidden || !custom) return;

            function markActive(v) {
                for (var i = 0; i < buttons.length; i++) {
                    buttons[i].classList.toggle('button-primary', buttons[i].getAttribute('data-icon') === v);
                }
            }
            function sync(v) {
                hidden.value = v;
                custom.value = v;
                if (preview) preview.textContent = v;
                markActive(v);
            }
            for (var i = 0; i < buttons.length; i++) {
                buttons[i].addEventListener('click', function(){
                    sync(this.getAttribute('data-icon'));
                });
            }
            custom.addEventListener('input', function(){
                hidden.value = this.value;
                if (preview) preview.textContent = this.value;
                markActive(this.value);
            });
            custom.addEventListener('change', function(){
                sync(this.value);
            });
        })();
        </script>
        <?php
    }

    /* ── Agent API: Charge max ────────────────────────────────── */
    public static function field_agent_charge_max(): void {
        $val = (float) get_option( 'arp_agent_charge_max', 100 );
        printf(
            '<input type="number" name="arp_agent_charge_max" value="%s" min="0" step="0.01" class="small-text" />',
            esc_attr( $val )
        );
        echo ' <span>' . esc_html__( 'units', 'arvan-reseller-plugin' ) . '</span>';
        echo '<p class="description">' . esc_html__( 'Maximum amount a single top-up request may credit. 0 means unlimited.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Billing: Margin ───────────────────────────────────────── */
    public static function field_margin(): void {
        if ( ! self::is_token_valid() ) {
            echo '<p style="color:#dc3545;">' . esc_html__( 'Please enter a valid Access Token first to enable margin settings.', 'arvan-reseller-plugin' ) . '</p>';
            return;
        }

        $val = (float) get_option( 'arp_margin_percentage', 0 );
        printf(
            '<input type="number" name="arp_margin_percentage" value="%s" min="0" max="20" step="0.01" class="small-text" />',
            esc_attr( $val )
        );
        echo ' <span>%</span>';
        echo '<p class="description">' . esc_html__( 'Markup applied on top of Arvan cost (0–20%). Only available when Access Token is valid.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Billing: Threshold ────────────────────────────────────── */
    public static function field_threshold(): void {
        $val = (float) get_option( 'arp_low_balance_threshold', 0 );
        printf(
            '<input type="number" name="arp_low_balance_threshold" value="%s" min="0" step="0.01" class="small-text" />',
            esc_attr( $val )
        );
        echo '<p class="description">' . esc_html__( 'Alert when any user wallet balance falls below this amount.', 'arvan-reseller-plugin' ) . '</p>';
    }

    public static function sanitize_mock_mode( $raw ): string {
        return '1' === sanitize_text_field( wp_unslash( $raw ) ) ? '1' : '0';
    }

    /* ── Billing: Mock Mode ────────────────────────────────────── */
    public static function field_mock_mode(): void {
        $val = (bool) get_option( 'arp_mock_mode', false );
        printf(
            '<label><input type="checkbox" name="arp_mock_mode" value="1"%s /> %s</label>',
            $val ? ' checked' : '',
            esc_html__( 'Enable local mock responses for Arvancloud API (no real HTTP calls)', 'arvan-reseller-plugin' )
        );
        echo '<p class="description">' . esc_html__( 'Use this in local development when api.arvancloud.ir is not reachable. When enabled, all API calls return fake success responses instead of making real HTTP requests. If the API hostname cannot be resolved at all (DNS failure), the plugin falls back to mock responses automatically regardless of this setting.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Branding: Logo ────────────────────────────────────────── */
    public static function field_brand_logo(): void {
        $val = esc_url( get_option( 'arp_brand_logo', '' ) );
        printf(
            '<input type="url" name="arp_brand_logo" value="%s" class="regular-text" placeholder="https://example.com/logo.png" />',
            $val
        );
        if ( '' !== $val ) {
            echo '<br><img src="' . $val . '" style="max-height:60px;margin-top:8px;border:1px solid #ddd;border-radius:4px;" alt="" />';
        }
        echo '<p class="description">' . esc_html__( 'URL of your reseller logo. Recommended size: 200×60px.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Branding: Business Name ───────────────────────────────── */
    public static function field_brand_name(): void {
        $val = esc_attr( get_option( 'arp_brand_name', '' ) );
        printf(
            '<input type="text" name="arp_brand_name" value="%s" class="regular-text" placeholder="%s" />',
            $val,
            esc_attr__( 'Your Business Name', 'arvan-reseller-plugin' )
        );
        echo '<p class="description">' . esc_html__( 'Displayed on invoices, emails, and frontend pages.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Branding: About Us ────────────────────────────────────── */
    public static function field_brand_about(): void {
        $val = esc_textarea( get_option( 'arp_brand_about', '' ) );
        printf(
            '<textarea name="arp_brand_about" rows="4" class="large-text" placeholder="%s">%s</textarea>',
            esc_attr__( 'Tell your customers about your reseller business...', 'arvan-reseller-plugin' ),
            $val
        );
        echo '<p class="description">' . esc_html__( 'Short description shown on the frontend "About" section.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Branding: Contact ─────────────────────────────────────── */
    public static function field_brand_contact(): void {
        $val = esc_textarea( get_option( 'arp_brand_contact', '' ) );
        printf(
            '<textarea name="arp_brand_contact" rows="3" class="large-text" placeholder="%s">%s</textarea>',
            esc_attr__( "Phone: +98-xxx-xxxxxxx\nEmail: support@example.com\nTelegram: @example", 'arvan-reseller-plugin' ),
            $val
        );
        echo '<p class="description">' . esc_html__( 'Contact details displayed on emails and frontend. One per line.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* ── Branding: Color Theme ─────────────────────────────────── */
    public static function field_theme_color(): void {
        $val = (string) get_option( 'arp_theme_color', 'blue' );
        $options = array(
            'blue'   => __( 'Blue (Default)', 'arvan-reseller-plugin' ),
            'violet' => __( 'Violet', 'arvan-reseller-plugin' ),
        );

        echo '<select name="arp_theme_color" id="arp_theme_color" class="regular-text">';
        foreach ( $options as $key => $label ) {
            $sel = ( $val === $key ) ? ' selected="selected"' : '';
            printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), $sel, esc_html( $label ) );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Choose the color theme for your storefront. The theme changes the primary color of cards, buttons and prices across all store pages.', 'arvan-reseller-plugin' ) . '</p>';
    }

    /* =================================================================
     * Sorkhab Admin Styles — shared across admin pages
     * ================================================================*/
    public static function admin_styles(): void {
        static $done = false;
        if ( $done ) return;
        $done = true;
        ?>
        <style id="arp-admin-sorkhab">
            /* Sorkhab Admin Design System */
            :root {
                --arp-pri: #0066ff; --arp-pri-h: #0052cc; --arp-pri-a: #003d99;
                --arp-pri-l: #e8f2ff; --arp-pri-glow: rgba(0,102,255,.15);
                --arp-dark: #1c2836; --arp-text: #212529; --arp-text2: #6c757d;
                --arp-suc: #22c55e; --arp-dan: #ef4444; --arp-warn: #f59e0b;
                --arp-bg: #f8f9fa; --arp-border: #e5e7eb; --arp-radius: 12px;
                --arp-font: 'Vazirmatn',Tahoma,'Segoe UI',Arial,sans-serif;
            }
            .arp-admin * { box-sizing: border-box; }
            .arp-admin { font-family: var(--arp-font); direction: ltr; }
            .arp-admin-section {
                background: #fff; border: 1px solid var(--arp-border);
                border-radius: var(--arp-radius); overflow: hidden;
                box-shadow: 0 2px 8px rgba(0,0,0,.06); margin-bottom: 24px;
            }
            .arp-admin-header {
                display: flex; align-items: center; justify-content: space-between;
                padding: 20px 24px; border-bottom: 1px solid #f3f4f6; background: #fafafa;
            }
            .arp-admin-header h2 { margin: 0; font-size: 18px; font-weight: 700; color: var(--arp-dark); }
            .arp-admin-body { padding: 24px; }
            .arp-admin-table-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }
            .arp-admin-table-scroll table { min-width: 700px; }
            .arp-admin-table { width: 100%; border-collapse: collapse; font-size: 14px; }
            .arp-admin-table thead th {
                background: var(--arp-dark); color: #fff; padding: 12px 16px;
                text-align: right; font-size: 12px; font-weight: 600;
                text-transform: uppercase; letter-spacing: .03em;
            }
            .arp-admin-table tbody td {
                padding: 10px 16px; border-bottom: 1px solid #f3f4f6;
                color: var(--arp-text); font-size: 13px;
            }
            .arp-admin-table tbody tr:nth-child(even) { background: #f9fafb; }
            .arp-admin-table tbody tr:hover { background: var(--arp-pri-l); }
            .arp-badge { display: inline-flex; align-items: center; padding: 2px 10px;
                border-radius: 9999px; font-size: 12px; font-weight: 600; }
            .arp-badge-success { background: #dcfce7; color: #166534; }
            .arp-badge-danger { background: #fee2e2; color: #991b1b; }
            .arp-badge-warning { background: #fef3c7; color: #92400e; }
            .arp-badge-default { background: #f3f4f6; color: #6c757d; }
            .arp-badge-primary { background: var(--arp-pri-l); color: #003d99; }
            /* Sorkhab Button Component
             * https://sorkhab.arvancloud.ir/components/button/
             * Medium: h-40px, px-16px, py-10px, radius-12px, icon-20px
             * Small:  h-32px, px-16px, py-6px,  radius-8px,  icon-20px
             * Stroke: 1px across all variants
             */
            .arp-admin-btn {
                display: inline-flex; align-items: center; justify-content: center; gap: 8px;
                height: 40px; padding: 10px 16px; border-radius: 12px; font-size: 14px;
                font-weight: 600; border: 1px solid transparent; cursor: pointer;
                text-decoration: none; transition: all .2s; line-height: 20px;
            }
            .arp-admin-btn-primary {
                background: var(--arp-pri); color: #fff; border-color: var(--arp-pri);
                box-shadow: 0 1px 2px rgba(0,0,0,.05);
            }
            .arp-admin-btn-primary:hover {
                background: var(--arp-pri-h); box-shadow: 0 4px 12px rgba(0,102,255,.3);
            }
            .arp-admin-btn-secondary {
                background: #fff; color: var(--arp-text); border-color: var(--arp-border);
            }
            .arp-admin-btn-secondary:hover { background: #f9fafb; }
            .arp-admin-btn-ghost {
                background: transparent; color: var(--arp-text2); border-color: transparent;
            }
            .arp-admin-btn-ghost:hover { background: #f3f4f6; }
            .arp-admin-btn-tertiary {
                background: #f3f4f6; color: var(--arp-text); border-color: transparent;
            }
            .arp-admin-btn-tertiary:hover { background: #e5e7eb; }
            .arp-admin-btn-danger {
                background: var(--arp-dan); color: #fff; border-color: var(--arp-dan);
            }
            .arp-admin-btn-danger:hover { background: #dc2626; }
            .arp-admin-btn-sm {
                height: 32px; padding: 6px 16px; border-radius: 8px; font-size: 12px;
                line-height: 20px;
            }
            .arp-admin-section-header {
                display: flex; align-items: center; justify-content: space-between;
                flex-wrap: wrap; gap: 12px;
            }
            .arp-admin-pagination { display: flex; align-items: center; justify-content: space-between; padding-top: 16px; border-top: 1px solid #f3f4f6; margin-top: 16px; }
            .arp-admin-pagination-nav { display: flex; align-items: center; gap: 4px; }
            .arp-admin-page-link {
                display: flex; align-items: center; justify-content: center;
                min-width: 32px; height: 32px; padding: 0 8px; border: 1px solid var(--arp-border);
                border-radius: 8px; font-size: 12px; color: #4b5563; text-decoration: none;
                transition: all .2s;
            }
            .arp-admin-page-link:hover { background: #f3f4f6; }
            .arp-admin-page-link.active { background: var(--arp-pri); color: #fff; border-color: var(--arp-pri); font-weight: 700; }
            .arp-admin-page-link.disabled { color: #d1d5db; pointer-events: none; }
            .arp-admin-empty { text-align: center; padding: 48px 24px; color: var(--arp-text2); }
            .arp-admin-empty-icon { font-size: 48px; margin-bottom: 12px; }
            .arp-admin-stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 24px; }
            .arp-admin-stat-card {
                background: #fff; border: 1px solid var(--arp-border); border-radius: 12px;
                padding: 16px 20px; text-align: center;
            }
            .arp-admin-stat-card .stat-value { font-size: 24px; font-weight: 800; color: var(--arp-dark); }
            .arp-admin-stat-card .stat-label { font-size: 12px; color: var(--arp-text2); margin-top: 4px; }
            .arp-admin-input {
                height: 40px; padding: 0 12px; border: 1px solid var(--arp-border);
                border-radius: 8px; font-size: 14px; background: #fff;
                transition: all .2s; width: 100%;
            }
            .arp-admin-input:focus { border-color: var(--arp-pri); box-shadow: 0 0 0 3px var(--arp-pri-glow); outline: none; }
            .arp-admin-container { width: 100%; }
            /* ── Responsive: Tablet (≤ 960px) ─────────────── */
            @media (max-width: 960px) {
                .arp-admin-stat-grid { grid-template-columns: repeat(2, 1fr); }
                .arp-admin-header h2 { font-size: 16px; }
                .wrap.arp-admin { padding: 16px 12px !important; }
            }
            @media (max-width: 480px) {
                .wrap.arp-admin { padding: 12px 8px !important; }
            }
            /* ── Responsive: Mobile (≤ 768px) ─────────────── */
            @media (max-width: 768px) {
                .arp-admin-body { padding: 16px; }
                .arp-admin-header { flex-direction: column; gap: 12px; align-items: flex-start; padding: 16px; }
                .arp-admin-stat-grid { grid-template-columns: repeat(2, 1fr); gap: 10px; }
                .arp-admin-stat-card .stat-value { font-size: 20px; }
                .arp-admin-stat-card { padding: 12px 14px; }
                .arp-admin-table-scroll table { min-width: 600px; }
                .arp-admin-pagination { flex-direction: column; gap: 8px; align-items: center; }
                .arp-admin-btn { font-size: 13px; padding: 8px 14px; }
            }
            /* ── Responsive: Small Mobile (≤ 480px) ──────────── */
            @media (max-width: 480px) {
                .arp-admin-body { padding: 12px; }
                .arp-admin-header { padding: 12px; }
                .arp-admin-stat-grid { grid-template-columns: 1fr 1fr; gap: 8px; }
                .arp-admin-stat-card .stat-value { font-size: 18px; }
                .arp-admin-stat-card { padding: 10px 12px; }
                .arp-admin-btn { font-size: 12px; padding: 6px 12px; height: 36px; }
                .arp-admin-btn-sm { height: 28px; padding: 4px 10px; font-size: 11px; }
                .arp-admin-page-link { min-width: 28px; height: 28px; font-size: 11px; }
            }
        </style>
        <?php
    }

    /* =================================================================
     * Sorkhab Pagination Helper
     * ================================================================*/
    private static function render_pagination( int $current, int $total, string $base_url ): void {
        if ( $total <= 1 ) return;
        $start = max( 1, $current - 2 );
        $end   = min( $total, $current + 2 );
        if ( $start > 1 ) $start++;
        if ( $end < $total ) $end--;

        echo '<div class="arp-admin-pagination">';
        echo '<span class="text-sm" style="color:var(--arp-text2);">' . sprintf( esc_html__( 'Page %d of %d', 'arvan-reseller-plugin' ), $current, $total ) . '</span>';
        echo '<div class="arp-admin-pagination-nav">';

        // Previous
        if ( $current > 1 ) {
            echo '<a href="' . esc_url( add_query_arg( 'arp_page', $current - 1, $base_url ) ) . '" class="arp-admin-page-link">&#8249;</a>';
        } else {
            echo '<span class="arp-admin-page-link disabled">&#8249;</span>';
        }

        // Page 1
        echo self::render_page_link( 1, $current, $base_url );
        if ( $start > 2 ) {
            echo '<span class="arp-admin-page-link" style="border:none;pointer-events:none;">&#8230;</span>';
        }
        for ( $p = max( 2, $start ); $p <= min( $total - 1, $end ); $p++ ) {
            echo self::render_page_link( $p, $current, $base_url );
        }
        if ( $end < $total - 1 ) {
            echo '<span class="arp-admin-page-link" style="border:none;pointer-events:none;">&#8230;</span>';
        }
        if ( $total > 1 ) {
            echo self::render_page_link( $total, $current, $base_url );
        }

        // Next
        if ( $current < $total ) {
            echo '<a href="' . esc_url( add_query_arg( 'arp_page', $current + 1, $base_url ) ) . '" class="arp-admin-page-link">&#8250;</a>';
        } else {
            echo '<span class="arp-admin-page-link disabled">&#8250;</span>';
        }

        echo '</div></div>';
    }

    private static function render_page_link( int $page, int $current, string $base_url ): string {
        if ( $page === $current ) {
            return '<span class="arp-admin-page-link active" aria-current="page">' . $page . '</span>';
        }
        return '<a href="' . esc_url( add_query_arg( 'arp_page', $page, $base_url ) ) . '" class="arp-admin-page-link">' . $page . '</a>';
    }

    /* =================================================================
     * Admin Page Render (Settings — Sorkhab)
     * ================================================================*/
    public static function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'arvan-reseller-plugin' ) );
        }

        self::admin_styles();

        // Key removal notice.
        if ( isset( $_GET['key_removed'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'API key removed.', 'arvan-reseller-plugin' ) . '</p></div>';
        }
        ?>
        <div class="wrap arp-admin" style="background:var(--arp-bg);min-height:100vh;padding:20px;">
            <div style="max-width:960px;margin:0 auto;" class="arp-admin-container">

                <!-- Breadcrumb -->
                <nav aria-label="Breadcrumb" class="mb-4">
                    <ol style="display:flex;align-items:center;gap:8px;list-style:none;padding:0;margin:0;font-size:14px;color:#6c757d;">
                        <li>🏠 <?php esc_html_e( 'WordPress', 'arvan-reseller-plugin' ); ?></li>
                        <li aria-hidden="true" style="color:#d1d5db;">/</li>
                        <li style="color:var(--arp-dark);font-weight:600;"><?php esc_html_e( 'Arvan Reseller', 'arvan-reseller-plugin' ); ?></li>
                    </ol>
                </nav>

                <!-- Section: Settings -->
                <div class="arp-admin-section">
                    <div class="arp-admin-header">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <span style="font-size:24px;">⚙️</span>
                            <div>
                                <h2><?php esc_html_e( 'Arvan Reseller Settings', 'arvan-reseller-plugin' ); ?></h2>
                                <p style="margin:2px 0 0;font-size:12px;color:var(--arp-text2);">
                                    <?php esc_html_e( 'Configure API keys, billing, and branding', 'arvan-reseller-plugin' ); ?>
                                </p>
                            </div>
                        </div>
                        <div style="display:flex;gap:8px;">
                            <?php
                            $demo_url = admin_url( 'admin.php?page=arp-create-demo-pages' );
                            $nonce    = wp_create_nonce( 'arp_create_demo_pages' );
                            ?>
                            <a href="<?php echo esc_url( $demo_url . '&action=create&_wpnonce=' . $nonce ); ?>"
                               class="arp-admin-btn arp-admin-btn-secondary"
                               onclick="return confirm('<?php esc_attr_e( 'Create demo pages with shortcodes?', 'arvan-reseller-plugin' ); ?>');">
                                📄 <?php esc_html_e( 'Create Demo Pages', 'arvan-reseller-plugin' ); ?>
                            </a>
                        </div>
                    </div>
                    <div class="arp-admin-body">

                        <?php if ( ! self::is_token_valid() ) : ?>
                            <div role="alert" style="display:flex;align-items:center;gap:12px;padding:12px 16px;border-radius:8px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;margin-bottom:20px;font-size:14px;">
                                <span style="font-size:18px;">⚠️</span>
                                <div><strong><?php esc_html_e( 'Access Token Required', 'arvan-reseller-plugin' ); ?></strong> — <?php esc_html_e( 'Please enter a valid Access Token to activate reseller features.', 'arvan-reseller-plugin' ); ?></div>
                            </div>
                        <?php endif; ?>

                        <?php
                        // Settings grouped into tabs. Each tab renders one or more
                        // registered settings sections (see register_settings()).
                        $tabs = array(
                            'credentials' => array(
                                'icon'     => '🔑',
                                'title'    => __( 'Credentials', 'arvan-reseller-plugin' ),
                                'sections' => array( 'arp_section_token', 'arp_section_api_keys' ),
                            ),
                            'agent'       => array(
                                'icon'     => '🤖',
                                'title'    => __( 'Smart Support Agent', 'arvan-reseller-plugin' ),
                                'sections' => array( 'arp_section_agent_api' ),
                            ),
                            'billing'     => array(
                                'icon'     => '💰',
                                'title'    => __( 'Billing', 'arvan-reseller-plugin' ),
                                'sections' => array( 'arp_section_billing' ),
                            ),
                            'branding'    => array(
                                'icon'     => '🎨',
                                'title'    => __( 'Branding', 'arvan-reseller-plugin' ),
                                'sections' => array( 'arp_section_branding' ),
                            ),
                        );

                        $wp_sections = $GLOBALS['wp_settings_sections'][ self::PAGE_SLUG ] ?? array();
                        ?>
                        <form method="post" action="options.php">
                            <?php settings_fields( self::OPTION_GROUP ); ?>

                            <!-- Tab navigation -->
                            <div class="arp-settings-tabs" style="display:flex;gap:8px;flex-wrap:wrap;border-bottom:2px solid #e5e7eb;margin-bottom:18px;">
                                <?php $first_tab = true; foreach ( $tabs as $key => $tab ) : ?>
                                    <button type="button"
                                            class="arp-settings-tab arp-admin-btn <?php echo $first_tab ? 'arp-admin-btn-primary arp-settings-tab-active' : 'arp-admin-btn-secondary'; ?>"
                                            data-tab="<?php echo esc_attr( $key ); ?>"
                                            aria-selected="<?php echo $first_tab ? 'true' : 'false'; ?>"
                                            style="border-radius:10px 10px 0 0;border-bottom:none;margin-bottom:-2px;">
                                        <?php echo esc_html( $tab['icon'] . ' ' . $tab['title'] ); ?>
                                    </button>
                                <?php $first_tab = false; endforeach; ?>
                            </div>

                            <!-- Tab panels -->
                            <?php $first_tab = true; foreach ( $tabs as $key => $tab ) : ?>
                                <div class="arp-settings-panel" data-panel="<?php echo esc_attr( $key ); ?>" style="<?php echo $first_tab ? '' : 'display:none;'; ?>">
                                    <?php foreach ( $tab['sections'] as $section_id ) :
                                        $section = $wp_sections[ $section_id ] ?? null;
                                        if ( ! $section ) {
                                            continue;
                                        }
                                        ?>
                                        <div class="arp-settings-card arp-card" style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;margin-bottom:16px;overflow:hidden;">
                                            <div style="padding:14px 18px;border-bottom:1px solid #f3f4f6;">
                                                <h3 style="margin:0;font-size:15px;font-weight:700;color:#1c2836;"><?php echo esc_html( $section['title'] ); ?></h3>
                                                <?php if ( ! empty( $section['callback'] ) && is_callable( $section['callback'] ) ) : ?>
                                                    <div style="margin-top:4px;font-size:12px;color:#6b7280;"><?php call_user_func( $section['callback'] ); ?></div>
                                                <?php endif; ?>
                                            </div>
                                            <div style="padding:18px;">
                                                <table class="form-table" role="presentation">
                                                    <?php do_settings_fields( self::PAGE_SLUG, $section_id ); ?>
                                                </table>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php $first_tab = false; endforeach; ?>

                            <div style="padding-top:16px;">
                                <button type="submit" class="arp-admin-btn arp-admin-btn-primary">
                                    💾 <?php esc_html_e( 'Save Changes', 'arvan-reseller-plugin' ); ?>
                                </button>
                            </div>
                        </form>

                        <script>
                        (function(){
                            var tabs   = document.querySelectorAll('.arp-settings-tab');
                            var panels = document.querySelectorAll('.arp-settings-panel');
                            function activate(key){
                                for (var i = 0; i < tabs.length; i++) {
                                    var on = tabs[i].getAttribute('data-tab') === key;
                                    tabs[i].classList.toggle('arp-settings-tab-active', on);
                                    tabs[i].setAttribute('aria-selected', on ? 'true' : 'false');
                                    tabs[i].classList.toggle('arp-admin-btn-primary', on);
                                    tabs[i].classList.toggle('arp-admin-btn-secondary', !on);
                                }
                                for (var j = 0; j < panels.length; j++) {
                                    panels[j].style.display = panels[j].getAttribute('data-panel') === key ? '' : 'none';
                                }
                                try { localStorage.setItem('arp-settings-tab', key); } catch (e) {}
                            }
                            for (var k = 0; k < tabs.length; k++) {
                                tabs[k].addEventListener('click', function(){ activate(this.getAttribute('data-tab')); });
                            }
                            var saved = null;
                            try { saved = localStorage.getItem('arp-settings-tab'); } catch (e) {}
                            if (saved) activate(saved);
                        })();
                        </script>
                    </div>
                </div>

            </div>
        </div>
        <?php
    }

    /* =================================================================
     * Wallet Logs — Admin reporting page
     * ================================================================*/
    public static function render_wallet_logs(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'arvan-reseller-plugin' ) );
        }

        self::admin_styles();

        global $wpdb;
        $page     = max( 1, isset( $_GET['arp_page'] ) ? (int) $_GET['arp_page'] : 1 );
        $per_page = 20;
        $offset   = max( 0, ( $page - 1 ) * $per_page );
        $tx_table = $wpdb->prefix . 'arvan_transactions';
        $wl_table = $wpdb->prefix . 'arvan_wallets';

        // Filters: transaction type, direction (credit/debit), user ID.
        $f_type = isset( $_GET['arp_type'] ) ? sanitize_text_field( wp_unslash( $_GET['arp_type'] ) ) : '';
        $f_dir  = isset( $_GET['arp_dir'] ) ? sanitize_text_field( wp_unslash( $_GET['arp_dir'] ) ) : '';
        $f_user = isset( $_GET['arp_user'] ) ? max( 0, (int) $_GET['arp_user'] ) : 0;
        list( $where_sql, $where_params ) = self::wallet_logs_where( $f_type, $f_dir, $f_user );

        // Check table existence.
        $tx_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tx_table ) );

        $total     = 0;
        $logs      = array();
        $total_bal = 0;
        $user_count = 0;

        if ( $tx_exists ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tx_table} t WHERE {$where_sql}", $where_params ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $logs = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT t.id, t.user_id, t.amount, t.type, t.description, t.created_at
                     FROM {$tx_table} t
                     WHERE {$where_sql}
                     ORDER BY t.created_at DESC
                     LIMIT %d OFFSET %d",
                    array_merge( $where_params, array( $per_page, $offset ) )
                )
            );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $total_bal = (float) $wpdb->get_var( "SELECT COALESCE(SUM(balance),0) FROM {$wl_table}" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $user_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wl_table}" );
        }

        // Pagination base URL keeps the current filters.
        $filter_args = array();
        if ( '' !== $f_type ) { $filter_args['arp_type'] = $f_type; }
        if ( '' !== $f_dir )  { $filter_args['arp_dir']  = $f_dir; }
        if ( $f_user > 0 )    { $filter_args['arp_user'] = $f_user; }
        $pages    = max( 1, (int) ceil( $total / $per_page ) );
        $base_url = admin_url( 'admin.php?page=arp-wallet-logs' ) . ( $filter_args ? '&' . http_build_query( $filter_args ) : '' );
        $csv_url  = $base_url . '&arp_export=csv';

        $credit_sum = 0;
        $debit_sum  = 0;
        if ( $tx_exists ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $credit_sum = (float) $wpdb->get_var( "SELECT COALESCE(SUM(amount),0) FROM {$tx_table} WHERE type IN ('credit','topup','refund')" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $debit_sum = (float) $wpdb->get_var( "SELECT COALESCE(SUM(amount),0) FROM {$tx_table} WHERE type IN ('debit','purchase','usage')" );
        }

        ?>
        <div class="wrap arp-admin" style="background:var(--arp-bg);min-height:100vh;padding:20px;">
            <div style="max-width:1200px;margin:0 auto;">

                <!-- Breadcrumb -->
                <nav aria-label="Breadcrumb" class="mb-4">
                    <ol style="display:flex;align-items:center;gap:8px;list-style:none;padding:0;margin:0;font-size:14px;color:#6c757d;">
                        <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>" style="color:var(--arp-pri);text-decoration:none;"><?php esc_html_e( 'Arvan Reseller', 'arvan-reseller-plugin' ); ?></a></li>
                        <li aria-hidden="true" style="color:#d1d5db;">/</li>
                        <li style="color:var(--arp-dark);font-weight:600;"><?php esc_html_e( 'Wallet Logs', 'arvan-reseller-plugin' ); ?></li>
                    </ol>
                </nav>

                <!-- Stats Grid -->
                <div class="arp-admin-stat-grid">
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-pri);">$<?php echo esc_html( number_format( $total_bal, 2 ) ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Total Balance', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-suc);">$<?php echo esc_html( number_format( $credit_sum, 2 ) ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Total Credits', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-dan);">$<?php echo esc_html( number_format( $debit_sum, 2 ) ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Total Debits', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value"><?php echo esc_html( $user_count ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Active Wallets', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                </div>

                <!-- Section: All Transactions -->
                <div class="arp-admin-section">
                    <div class="arp-admin-header" style="justify-content:space-between;">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <span style="font-size:24px;">📋</span>
                            <div>
                                <h2><?php esc_html_e( 'All Transactions', 'arvan-reseller-plugin' ); ?></h2>
                                <p style="margin:2px 0 0;font-size:12px;color:var(--arp-text2);">
                                    <?php printf( esc_html__( '%d total transactions', 'arvan-reseller-plugin' ), $total ); ?>
                                </p>
                            </div>
                        </div>
                        <form method="get" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0;">
                            <input type="hidden" name="page" value="arp-wallet-logs" />
                            <select name="arp_type">
                                <option value=""><?php esc_html_e( 'All types', 'arvan-reseller-plugin' ); ?></option>
                                <?php foreach ( array( 'credit', 'topup', 'refund', 'debit', 'purchase', 'usage' ) as $t ) : ?>
                                    <option value="<?php echo esc_attr( $t ); ?>"<?php selected( $f_type, $t ); ?>>
                                        <?php echo esc_html( ucfirst( $t ) ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <select name="arp_dir">
                                <option value=""><?php esc_html_e( 'All directions', 'arvan-reseller-plugin' ); ?></option>
                                <option value="credit"<?php selected( $f_dir, 'credit' ); ?>>+ <?php esc_html_e( 'Credits', 'arvan-reseller-plugin' ); ?></option>
                                <option value="debit"<?php selected( $f_dir, 'debit' ); ?>>− <?php esc_html_e( 'Debits', 'arvan-reseller-plugin' ); ?></option>
                            </select>
                            <input type="number" name="arp_user" min="0" step="1" value="<?php echo esc_attr( $f_user ); ?>" placeholder="<?php esc_attr_e( 'User ID', 'arvan-reseller-plugin' ); ?>" style="width:90px;" />
                            <button type="submit" class="button"><?php esc_html_e( 'Apply', 'arvan-reseller-plugin' ); ?></button>
                            <a class="button" href="<?php echo esc_url( $csv_url ); ?>" style="color:#0f766e;border-color:#14b8a6;background:#f0fdfa;">
                                ⬇ <?php esc_html_e( 'Export CSV', 'arvan-reseller-plugin' ); ?>
                            </a>
                        </form>
                    </div>
                    <div class="arp-admin-body">
                        <?php if ( empty( $logs ) ) : ?>
                            <div class="arp-admin-empty">
                                <div class="arp-admin-empty-icon">📭</div>
                                <p><?php esc_html_e( 'No transactions found.', 'arvan-reseller-plugin' ); ?></p>
                            </div>
                        <?php else : ?>
                            <div class="arp-admin-table-scroll">
                                <table class="arp-admin-table">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e( 'ID', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'User ID', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Type', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Amount', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Description', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Date', 'arvan-reseller-plugin' ); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $logs as $log ) : ?>
                                            <tr>
                                                <td style="font-family:monospace;font-size:12px;color:var(--arp-text2);">#<?php echo esc_html( $log->id ); ?></td>
                                                <td>
                                                    <a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $log->user_id ) ); ?>" style="color:var(--arp-pri);text-decoration:none;font-weight:600;">
                                                        #<?php echo esc_html( $log->user_id ); ?>
                                                    </a>
                                                </td>
                                                <td>
                                                    <?php
                                                    $type_variants = array(
                                                        'credit'  => 'success', 'topup'   => 'success', 'refund' => 'success',
                                                        'debit'   => 'danger',  'purchase' => 'danger',  'usage' => 'danger',
                                                    );
                                                    $variant = $type_variants[ $log->type ] ?? 'default';
                                                    ?>
                                                    <span class="arp-badge arp-badge-<?php echo esc_attr( $variant ); ?>">
                                                        <?php echo esc_html( ucfirst( $log->type ) ); ?>
                                                    </span>
                                                </td>
                                                <td style="font-weight:600;">
                                                    <?php
                                                    $is_credit = in_array( $log->type, array( 'credit', 'topup', 'refund' ), true );
                                                    $sign = $is_credit ? '+' : '-';
                                                    $clr  = $is_credit ? 'var(--arp-suc)' : 'var(--arp-dan)';
                                                    ?>
                                                    <span style="color:<?php echo esc_attr( $clr ); ?>;">
                                                        <?php echo esc_html( $sign . '$' . number_format( (float) $log->amount, 2 ) ); ?>
                                                    </span>
                                                </td>
                                                <td style="max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                                    <?php echo esc_html( $log->description ); ?>
                                                </td>
                                                <td style="white-space:nowrap;color:var(--arp-text2);">
                                                    <?php echo esc_html( $log->created_at ); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php self::render_pagination( $page, $pages, $base_url ); ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Stream the filtered wallet transactions as CSV. Hooked on admin_init so
     * it runs BEFORE WordPress prints any admin output — calling header()
     * inside a page callback fails with "headers already sent".
     */
    public static function handle_wallet_logs_export(): void {
        if ( ! isset( $_GET['arp_export'] ) || 'csv' !== $_GET['arp_export'] ) {
            return;
        }
        if ( ! isset( $_GET['page'] ) || 'arp-wallet-logs' !== $_GET['page'] ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'arvan-reseller-plugin' ) );
        }

        self::export_wallet_logs_csv();
        exit;
    }

    /**
     * Build the WHERE clause + params for the wallet-transactions listing
     * (shared by the admin table and the CSV export).
     *
     * @param string $type  Exact transaction type ('' = all).
     * @param string $dir   'credit' | 'debit' | '' (grouped by direction).
     * @param int    $user  User ID filter (0 = all users).
     * @return array{0: string, 1: array<int, string|int>}
     */
    private static function wallet_logs_where( string $type, string $dir, int $user ): array {
        $where  = array( '1=1' );
        $params = array();

        if ( in_array( $type, array( 'credit', 'topup', 'refund', 'debit', 'purchase', 'usage' ), true ) ) {
            $where[]  = 't.type = %s';
            $params[] = $type;
        }
        if ( 'credit' === $dir ) {
            $where[] = "t.type IN ('credit','topup','refund')";
        } elseif ( 'debit' === $dir ) {
            $where[] = "t.type IN ('debit','purchase','usage')";
        }
        if ( $user > 0 ) {
            $where[]  = 't.user_id = %d';
            $params[] = $user;
        }

        return array( implode( ' AND ', $where ), $params );
    }

    /**
     * Stream the filtered wallet transactions as a UTF-8 CSV download.
     */
    private static function export_wallet_logs_csv(): void {
        global $wpdb;

        $tx_table = $wpdb->prefix . 'arvan_transactions';
        $f_type   = isset( $_GET['arp_type'] ) ? sanitize_text_field( wp_unslash( $_GET['arp_type'] ) ) : '';
        $f_dir    = isset( $_GET['arp_dir'] ) ? sanitize_text_field( wp_unslash( $_GET['arp_dir'] ) ) : '';
        $f_user   = isset( $_GET['arp_user'] ) ? max( 0, (int) $_GET['arp_user'] ) : 0;
        list( $where_sql, $where_params ) = self::wallet_logs_where( $f_type, $f_dir, $f_user );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT t.id, t.user_id, t.amount, t.type, t.description, t.created_at
                 FROM {$tx_table} t
                 WHERE {$where_sql}
                 ORDER BY t.created_at DESC
                 LIMIT 100000",
                $where_params
            )
        );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="arvan-wallet-logs-' . gmdate( 'Ymd-His' ) . '.csv"' );

        $out = fopen( 'php://output', 'w' );
        fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel opens Persian text correctly.
        fputcsv( $out, array( 'id', 'user_id', 'type', 'amount', 'description', 'created_at' ) );
        foreach ( $rows as $row ) {
            fputcsv( $out, array(
                $row->id,
                $row->user_id,
                $row->type,
                number_format( (float) $row->amount, 4, '.', '' ),
                $row->description,
                $row->created_at,
            ) );
        }
        fclose( $out );
        exit;
    }

    /* =================================================================
     * Reseller Report — monthly revenue & reseller share with a chart
     * ================================================================*/
    public static function render_reseller_report(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'arvan-reseller-plugin' ) );
        }

        self::admin_styles();

        global $wpdb;
        $logs_table = $wpdb->prefix . 'arvan_usage_logs';
        $cutoff     = gmdate( 'Y-m-01', strtotime( '-11 months' ) );
        $margin     = (float) get_option( 'arp_margin_percentage', 0 );

        $logs_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $logs_table ) );
        $rows        = array();
        if ( $logs_exists ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT DATE_FORMAT(timestamp, '%%Y-%%m') AS month,
                            SUM(amount_deducted) AS revenue,
                            COUNT(*) AS records
                     FROM {$logs_table}
                     WHERE timestamp >= %s
                     GROUP BY month
                     ORDER BY month ASC",
                    $cutoff
                )
            );
        }

        // Build a full 12-month series (zero-filled for months without usage).
        $months = array();
        for ( $i = 11; $i >= 0; $i-- ) {
            $key = gmdate( 'Y-m', strtotime( "-{$i} months" ) );
            $months[ $key ] = array( 'month' => $key, 'revenue' => 0.0, 'records' => 0 );
        }
        foreach ( $rows as $r ) {
            if ( isset( $months[ $r->month ] ) ) {
                $months[ $r->month ]['revenue'] = (float) $r->revenue;
                $months[ $r->month ]['records'] = (int) $r->records;
            }
        }

        // Reseller share: revenue already includes the margin markup, so
        // share = base × margin = revenue × margin / (1 + margin).
        $share_factor  = $margin > 0 ? $margin / ( 1 + $margin ) : 0.0;
        $total_revenue = 0.0;
        $total_records = 0;
        foreach ( $months as $m ) {
            $total_revenue += $m['revenue'];
            $total_records += $m['records'];
        }
        $total_share  = $total_revenue * $share_factor;
        $max_revenue  = max( 1.0, max( array_column( $months, 'revenue' ) ) );
        $has_data     = $total_records > 0;

        ?>
        <div class="wrap arp-admin" style="background:var(--arp-bg);min-height:100vh;padding:20px;">
            <div style="max-width:1200px;margin:0 auto;">

                <!-- Breadcrumb -->
                <nav aria-label="Breadcrumb" class="mb-4">
                    <ol style="display:flex;align-items:center;gap:8px;list-style:none;padding:0;margin:0;font-size:14px;color:#6c757d;">
                        <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>" style="color:var(--arp-pri);text-decoration:none;"><?php esc_html_e( 'Arvan Reseller', 'arvan-reseller-plugin' ); ?></a></li>
                        <li aria-hidden="true" style="color:#d1d5db;">/</li>
                        <li style="color:var(--arp-dark);font-weight:600;"><?php esc_html_e( 'Reseller Report', 'arvan-reseller-plugin' ); ?></li>
                    </ol>
                </nav>

                <!-- Summary Cards -->
                <div class="arp-admin-stat-grid">
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-pri);">$<?php echo esc_html( number_format( $total_revenue, 2 ) ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Revenue (12 months)', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-suc);">$<?php echo esc_html( number_format( $total_share, 2 ) ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Reseller Share', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value"><?php echo esc_html( number_format( $margin, 2 ) ); ?>%</div>
                        <div class="stat-label"><?php esc_html_e( 'Margin', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value"><?php echo esc_html( number_format( $total_records, 0 ) ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Usage Records', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                </div>

                <!-- Monthly chart + table -->
                <div class="arp-admin-section">
                    <div class="arp-admin-header">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <span style="font-size:24px;">📈</span>
                            <div>
                                <h2><?php esc_html_e( 'Monthly Revenue', 'arvan-reseller-plugin' ); ?></h2>
                                <p style="margin:2px 0 0;font-size:12px;color:var(--arp-text2);"><?php esc_html_e( 'Billed consumption per month (last 12 months)', 'arvan-reseller-plugin' ); ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="arp-admin-body">
                        <?php if ( ! $has_data ) : ?>
                            <div class="arp-admin-empty">
                                <div class="arp-admin-empty-icon">📭</div>
                                <p><?php esc_html_e( 'No usage records yet — run the demo scenario or wait for the billing cron.', 'arvan-reseller-plugin' ); ?></p>
                            </div>
                        <?php else : ?>
                            <div style="display:flex;align-items:flex-end;gap:6px;height:160px;padding:16px;background:#f8fafc;border:1px solid var(--arp-border);border-radius:10px;margin-bottom:16px;overflow-x:auto;">
                                <?php foreach ( $months as $m ) :
                                    $bar_h = (int) round( $m['revenue'] / $max_revenue * 120 );
                                ?>
                                    <div style="flex:1 1 0;min-width:34px;display:flex;flex-direction:column;align-items:center;gap:4px;" title="<?php echo esc_attr( $m['month'] . ' — $' . number_format( $m['revenue'], 2 ) ); ?>">
                                        <span style="font-size:10px;color:var(--arp-text2);"><?php echo esc_html( number_format( $m['revenue'], 2 ) ); ?></span>
                                        <div style="width:100%;max-width:34px;height:<?php echo esc_attr( $bar_h ); ?>px;background:var(--arp-primary-500,#0066ff);border-radius:4px 4px 0 0;"></div>
                                        <span style="font-size:10px;color:var(--arp-text2);"><?php echo esc_html( wp_date( 'M', strtotime( $m['month'] . '-01' ) ) ); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="arp-admin-table-scroll">
                                <table class="arp-admin-table">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e( 'Month', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Revenue', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Reseller Share', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Usage Records', 'arvan-reseller-plugin' ); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $months as $m ) : ?>
                                            <tr>
                                                <td style="font-weight:600;color:var(--arp-dark);"><?php echo esc_html( wp_date( 'F Y', strtotime( $m['month'] . '-01' ) ) ); ?></td>
                                                <td style="font-weight:600;color:var(--arp-pri);">$<?php echo esc_html( number_format( $m['revenue'], 2 ) ); ?></td>
                                                <td style="color:var(--arp-suc);">$<?php echo esc_html( number_format( $m['revenue'] * $share_factor, 2 ) ); ?></td>
                                                <td style="color:var(--arp-text2);"><?php echo esc_html( number_format( $m['records'], 0 ) ); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /* =================================================================
     * Settlements — Admin reporting page (settlement cron history)
     * ================================================================*/
    public static function render_settlements(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'arvan-reseller-plugin' ) );
        }

        self::admin_styles();

        global $wpdb;
        $page      = max( 1, isset( $_GET['arp_page'] ) ? (int) $_GET['arp_page'] : 1 );
        $per_page  = 20;
        $offset    = max( 0, ( $page - 1 ) * $per_page );
        $set_table = $wpdb->prefix . 'arvan_settlements';

        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $set_table ) );

        $total        = 0;
        $rows         = array();
        $total_settle = 0.0;
        $last_settle  = get_option( 'arp_last_settlement_at', '' );

        if ( $exists ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$set_table}" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, period_start, period_end, total_amount, services_count, status, created_at
                     FROM {$set_table}
                     ORDER BY created_at DESC
                     LIMIT %d OFFSET %d",
                    $per_page,
                    $offset
                )
            );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $total_settle = (float) $wpdb->get_var( "SELECT COALESCE(SUM(total_amount),0) FROM {$set_table}" );
        }

        $pages    = max( 1, (int) ceil( $total / $per_page ) );
        $base_url = admin_url( 'admin.php?page=arp-settlements' );

        ?>
        <div class="wrap arp-admin" style="background:var(--arp-bg);min-height:100vh;padding:20px;">
            <div style="max-width:1200px;margin:0 auto;">

                <!-- Breadcrumb -->
                <nav aria-label="Breadcrumb" class="mb-4">
                    <ol style="display:flex;align-items:center;gap:8px;list-style:none;padding:0;margin:0;font-size:14px;color:#6c757d;">
                        <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>" style="color:var(--arp-pri);text-decoration:none;"><?php esc_html_e( 'Arvan Reseller', 'arvan-reseller-plugin' ); ?></a></li>
                        <li aria-hidden="true" style="color:#d1d5db;">/</li>
                        <li style="color:var(--arp-dark);font-weight:600;"><?php esc_html_e( 'Settlements', 'arvan-reseller-plugin' ); ?></li>
                    </ol>
                </nav>

                <!-- Stats Grid -->
                <div class="arp-admin-stat-grid">
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-pri);">$<?php echo esc_html( number_format( $total_settle, 2 ) ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Total Settled', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value"><?php echo esc_html( $total ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Settlement Periods', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="font-size:14px;"><?php echo $last_settle ? esc_html( $last_settle ) : '—'; ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Last Settlement', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                </div>

                <!-- Section: Settlement history -->
                <div class="arp-admin-section">
                    <div class="arp-admin-header">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <span style="font-size:24px;">🧾</span>
                            <div>
                                <h2><?php esc_html_e( 'Settlement History', 'arvan-reseller-plugin' ); ?></h2>
                                <p style="margin:2px 0 0;font-size:12px;color:var(--arp-text2);">
                                    <?php esc_html_e( 'Aggregated usage settled to the Arvan account each period.', 'arvan-reseller-plugin' ); ?>
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="arp-admin-body">
                        <?php if ( empty( $rows ) ) : ?>
                            <div class="arp-admin-empty">
                                <div class="arp-admin-empty-icon">📭</div>
                                <p><?php esc_html_e( 'No settlements recorded yet. The daily settlement cron will create the first entry.', 'arvan-reseller-plugin' ); ?></p>
                            </div>
                        <?php else : ?>
                            <div class="arp-admin-table-scroll">
                                <table class="arp-admin-table">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e( 'Period', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Services', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Amount', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Status', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Recorded At', 'arvan-reseller-plugin' ); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $rows as $row ) : ?>
                                            <tr>
                                                <td><?php echo esc_html( $row->period_start . ' → ' . $row->period_end ); ?></td>
                                                <td><?php echo esc_html( $row->services_count ); ?></td>
                                                <td style="color:var(--arp-pri);font-weight:600;">$<?php echo esc_html( number_format( (float) $row->total_amount, 2 ) ); ?></td>
                                                <td><span class="arp-admin-badge" style="background:var(--arp-suc);"><?php echo esc_html( $row->status ); ?></span></td>
                                                <td><?php echo esc_html( $row->created_at ); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php self::render_pagination( $page, $pages, $base_url ); ?>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </div>
        <?php
    }

    /* =================================================================
     * Services Tracking — Admin reporting page
     * ================================================================*/
    public static function render_services_tracking(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'arvan-reseller-plugin' ) );
        }

        self::admin_styles();

        global $wpdb;
        $page     = max( 1, isset( $_GET['arp_page'] ) ? (int) $_GET['arp_page'] : 1 );
        $per_page = 20;
        $offset   = max( 0, ( $page - 1 ) * $per_page );
        $svc_table = $wpdb->prefix . 'arvan_services';
        $usage_table = $wpdb->prefix . 'arvan_usage_logs';

        $svc_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $svc_table ) );

        $total        = 0;
        $services     = array();
        $active_count = 0;
        $pending_count = 0;
        $suspended_count = 0;
        $terminated_count = 0;

        if ( $svc_exists ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$svc_table}" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $active_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$svc_table} WHERE status = 'active'" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $pending_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$svc_table} WHERE status = 'pending'" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $suspended_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$svc_table} WHERE status IN ('deactive', 'suspended')" );

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $services = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT s.id, s.user_id, s.resource_id, s.product_type, s.status, s.created_at,
                            (SELECT MAX(u.timestamp) FROM {$usage_table} u WHERE u.service_id = s.id) AS last_deduction,
                            (SELECT COALESCE(SUM(u.amount_deducted),0) FROM {$usage_table} u WHERE u.service_id = s.id) AS total_usage
                     FROM {$svc_table} s
                     ORDER BY s.created_at DESC
                     LIMIT %d OFFSET %d",
                    $per_page,
                    $offset
                )
            );
        }

        $pages    = max( 1, (int) ceil( $total / $per_page ) );
        $base_url = admin_url( 'admin.php?page=arp-services-tracking' );

        // Cron status.
        $cron_next = wp_next_scheduled( 'arp_hourly_accounting' );
        $cron_active = $cron_next !== false && $cron_next > time();

        ?>
        <div class="wrap arp-admin" style="background:var(--arp-bg);min-height:100vh;padding:20px;">
            <div style="max-width:1200px;margin:0 auto;">

                <!-- Breadcrumb -->
                <nav aria-label="Breadcrumb" class="mb-4">
                    <ol style="display:flex;align-items:center;gap:8px;list-style:none;padding:0;margin:0;font-size:14px;color:#6c757d;">
                        <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>" style="color:var(--arp-pri);text-decoration:none;"><?php esc_html_e( 'Arvan Reseller', 'arvan-reseller-plugin' ); ?></a></li>
                        <li aria-hidden="true" style="color:#d1d5db;">/</li>
                        <li style="color:var(--arp-dark);font-weight:600;"><?php esc_html_e( 'Services Tracking', 'arvan-reseller-plugin' ); ?></li>
                    </ol>
                </nav>

                <?php if ( isset( $_GET['usage_simulated'] ) ) : ?>
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;padding:12px 16px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:12px;color:#065f46;">
                        <span style="font-size:18px;">✅</span>
                        <strong style="font-size:14px;">
                            <?php
                            /* translators: %d: number of usage-log rows inserted */
                            printf( esc_html__( 'Demo: %d usage records inserted across your services.', 'arvan-reseller-plugin' ), (int) $_GET['usage_simulated'] );
                            ?>
                        </strong>
                    </div>
                <?php endif; ?>

                <?php if ( isset( $_GET['cron_ran'] ) ) : ?>
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;padding:12px 16px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;color:#1e40af;">
                        <span style="font-size:18px;">▶</span>
                        <strong style="font-size:14px;"><?php esc_html_e( 'The accounting cron ran manually — check the statuses below.', 'arvan-reseller-plugin' ); ?></strong>
                    </div>
                <?php endif; ?>

                <?php if ( isset( $_GET['settlement_ran'] ) ) : ?>
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;padding:12px 16px;background:#f5f3ff;border:1px solid #ddd6fe;border-radius:12px;color:#5b21b6;">
                        <span style="font-size:18px;">💰</span>
                        <strong style="font-size:14px;"><?php esc_html_e( 'The daily settlement ran manually — see the Settlements page for the new record.', 'arvan-reseller-plugin' ); ?></strong>
                    </div>
                <?php endif; ?>

                <?php if ( isset( $_GET['demo_scenario'] ) ) :
                    $ds_parts    = explode( ',', (string) $_GET['demo_scenario'] );
                    $ds_backfill = (int) ( $ds_parts[0] ?? 0 );
                    $ds_drained  = (int) ( $ds_parts[1] ?? 0 );
                    $ds_affected = (int) ( $ds_parts[2] ?? 0 );
                ?>
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;padding:12px 16px;background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;color:#9a3412;">
                        <span style="font-size:18px;">🚀</span>
                        <strong style="font-size:14px;">
                            <?php
                            /* translators: 1: backfilled records, 2: drained wallets, 3: affected services */
                            printf(
                                esc_html__( 'Demo scenario complete: %1$d usage records backfilled, %2$d wallet(s) drained, %3$d service(s) suspended or terminated.', 'arvan-reseller-plugin' ),
                                $ds_backfill,
                                $ds_drained,
                                $ds_affected
                            );
                            ?>
                        </strong>
                    </div>
                <?php endif; ?>

                <!-- Stats Grid -->
                <div class="arp-admin-stat-grid">
                    <div class="arp-admin-stat-card">
                        <div class="stat-value"><?php echo esc_html( $total ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Total Services', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-suc);"><?php echo esc_html( $active_count ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Active', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-warn);"><?php echo esc_html( $pending_count ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Pending', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-warn);"><?php echo esc_html( $suspended_count ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Suspended', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-dan);"><?php echo esc_html( $terminated_count ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Terminated', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                </div>

                <!-- Cron Status -->
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px;padding:12px 16px;background:#fff;border:1px solid var(--arp-border);border-radius:12px;">
                    <span style="font-size:18px;"><?php echo $cron_active ? '🟢' : '🔴'; ?></span>
                    <div>
                        <strong style="font-size:14px;"><?php esc_html_e( 'Cron Job', 'arvan-reseller-plugin' ); ?></strong>
                        <span style="font-size:12px;color:var(--arp-text2);margin-left:8px;">
                            <?php
                            if ( $cron_active ) {
                                /* translators: %s: next run time */
                                printf( esc_html__( 'Active — next run: %s', 'arvan-reseller-plugin' ), wp_date( 'Y-m-d H:i:s', $cron_next ) );
                            } else {
                                esc_html_e( 'Not scheduled', 'arvan-reseller-plugin' );
                            }
                            ?>
                        </span>
                    </div>
                </div>

                <!-- Section: All Services -->
                <div class="arp-admin-section">
                    <div class="arp-admin-header">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <span style="font-size:24px;">📦</span>
                            <div>
                                <h2><?php esc_html_e( 'All Services', 'arvan-reseller-plugin' ); ?></h2>
                                <p style="margin:2px 0 0;font-size:12px;color:var(--arp-text2);">
                                    <?php printf( esc_html__( '%d total services', 'arvan-reseller-plugin' ), $total ); ?>
                                </p>
                            </div>
                        </div>
                        <?php if ( ! empty( $services ) ) : ?>
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <form method="post" style="display:inline-flex;margin:0;">
                                    <?php wp_nonce_field( 'arp_simulate_usage', '_arp_simulate_usage_nonce' ); ?>
                                    <input type="hidden" name="arp_simulate_usage" value="1" />
                                    <button type="submit" class="button button-secondary" style="color:#0f766e;border-color:#14b8a6;background:#f0fdfa;">
                                        🧪 <?php esc_html_e( 'Simulate Usage (Demo)', 'arvan-reseller-plugin' ); ?>
                                    </button>
                                </form>
                                <form method="post" style="display:inline-flex;margin:0;">
                                    <?php wp_nonce_field( 'arp_run_cron', '_arp_run_cron_nonce' ); ?>
                                    <input type="hidden" name="arp_run_cron" value="1" />
                                    <button type="submit" class="button button-secondary" style="color:#1e40af;border-color:#3b82f6;background:#eff6ff;">
                                        ▶ <?php esc_html_e( 'Run Cron Now', 'arvan-reseller-plugin' ); ?>
                                    </button>
                                </form>
                                <form method="post" style="display:inline-flex;margin:0;">
                                    <?php wp_nonce_field( 'arp_run_settlement', '_arp_run_settlement_nonce' ); ?>
                                    <input type="hidden" name="arp_run_settlement" value="1" />
                                    <button type="submit" class="button button-secondary" style="color:#5b21b6;border-color:#8b5cf6;background:#f5f3ff;">
                                        💰 <?php esc_html_e( 'Run Settlement Now', 'arvan-reseller-plugin' ); ?>
                                    </button>
                                </form>
                                <form method="post" style="display:inline-flex;margin:0;">
                                    <?php wp_nonce_field( 'arp_demo_scenario', '_arp_demo_scenario_nonce' ); ?>
                                    <input type="hidden" name="arp_demo_scenario" value="1" />
                                    <button type="submit" class="button button-secondary" style="color:#9a3412;border-color:#f59e0b;background:#fffbeb;"
                                            onclick="return confirm('<?php echo esc_js( __( 'This will backfill 30 days of usage, drain wallets to 0 and run the cron (suspend/terminate). Continue?', 'arvan-reseller-plugin' ) ); ?>');">
                                        🚀 <?php esc_html_e( 'Demo Scenario: 30 days + suspend/terminate', 'arvan-reseller-plugin' ); ?>
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="arp-admin-body">
                        <?php if ( empty( $services ) ) : ?>
                            <div class="arp-admin-empty">
                                <div class="arp-admin-empty-icon">📭</div>
                                <p><?php esc_html_e( 'No services found.', 'arvan-reseller-plugin' ); ?></p>
                            </div>
                        <?php else : ?>
                            <div class="arp-admin-table-scroll">
                                <table class="arp-admin-table">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e( 'ID', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'User ID', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Resource ID', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Product', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Status', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Last Deduction', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Total Usage', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Created', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Usage', 'arvan-reseller-plugin' ); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $services as $svc ) :
                                            $svc_usage_logs  = Arvan_Reseller_Services::get_usage_logs( (int) $svc->id, (int) $svc->user_id, 1, 50 );
                                            $svc_usage_total = 0.0;
                                            foreach ( $svc_usage_logs as $svc_usage_log ) {
                                                $svc_usage_total += (float) $svc_usage_log->amount_deducted;
                                            }
                                        ?>
                                            <tr>
                                                <td style="font-family:monospace;font-size:12px;color:var(--arp-text2);">#<?php echo esc_html( $svc->id ); ?></td>
                                                <td>
                                                    <a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $svc->user_id ) ); ?>" style="color:var(--arp-pri);text-decoration:none;font-weight:600;">
                                                        #<?php echo esc_html( $svc->user_id ); ?>
                                                    </a>
                                                </td>
                                                <td>
                                                    <code style="font-size:12px;background:#f3f4f6;padding:2px 8px;border-radius:4px;color:var(--arp-text);">
                                                        <?php echo esc_html( $svc->resource_id ); ?>
                                                    </code>
                                                </td>
                                                <td style="font-weight:600;color:var(--arp-dark);">
                                                    <?php echo esc_html( $svc->product_type ); ?>
                                                </td>
                                                <td>
                                                    <?php
                                                    $status_variants = array(
                                                        'active'     => 'success',
                                                        'pending'    => 'warning',
                                                        'deactive'   => 'warning',
                                                        'suspended'  => 'danger',
                                                        'terminated' => 'default',
                                                    );
                                                    $s_variant = $status_variants[ $svc->status ] ?? 'default';
                                                    ?>
                                                    <span class="arp-badge arp-badge-<?php echo esc_attr( $s_variant ); ?>">
                                                        <?php echo esc_html( ucfirst( $svc->status ) ); ?>
                                                    </span>
                                                </td>
                                                <td style="font-size:12px;color:var(--arp-text2);white-space:nowrap;">
                                                    <?php echo $svc->last_deduction ? esc_html( $svc->last_deduction ) : '<span style="color:#d1d5db;">—</span>'; ?>
                                                </td>
                                                <td style="font-weight:600;color:var(--arp-pri);">
                                                    $<?php echo esc_html( number_format( (float) $svc->total_usage, 4 ) ); ?>
                                                </td>
                                                <td style="white-space:nowrap;color:var(--arp-text2);">
                                                    <?php echo esc_html( $svc->created_at ); ?>
                                                </td>
                                                <td>
                                                    <button type="button" class="button button-small arp-admin-usage-open" data-usage-id="<?php echo esc_attr( $svc->id ); ?>" aria-expanded="false">
                                                        📊 <?php esc_html_e( 'Usage', 'arvan-reseller-plugin' ); ?>
                                                    </button>
                                                </td>
                                            </tr>
                                            <tr class="arp-admin-usage-row" id="arp-admin-usage-<?php echo esc_attr( $svc->id ); ?>" style="display:none;background:#f8fafc;">
                                                <td colspan="9" style="padding:16px;">
                                                    <div style="background:#fff;border:1px solid var(--arp-border);border-radius:10px;overflow:hidden;">
                                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 16px;background:#1a2634;color:#fff;">
                                                            <strong style="font-size:13px;">📊 <?php esc_html_e( 'Usage log', 'arvan-reseller-plugin' ); ?> — <?php echo esc_html( $svc->product_type ); ?></strong>
                                                            <span style="font-size:12px;color:#cbd5e1;">
                                                                <?php
                                                                printf(
                                                                    /* translators: 1: total amount, 2: record count */
                                                                    esc_html__( 'Total: %1$s · %2$d record(s)', 'arvan-reseller-plugin' ),
                                                                    '$' . number_format( $svc_usage_total, 4 ),
                                                                    count( $svc_usage_logs )
                                                                );
                                                                ?>
                                                            </span>
                                                        </div>
                                                        <?php if ( empty( $svc_usage_logs ) ) : ?>
                                                            <p style="margin:0;padding:24px;text-align:center;font-size:13px;color:var(--arp-text2);"><?php esc_html_e( 'No usage records yet — use the “Simulate Usage (Demo)” button to backfill hourly history.', 'arvan-reseller-plugin' ); ?></p>
                                                        <?php else : ?>
                                                            <div class="arp-admin-table-scroll">
                                                                <table class="arp-admin-table" style="font-size:12px;">
                                                                    <thead>
                                                                        <tr>
                                                                            <th><?php esc_html_e( 'Time', 'arvan-reseller-plugin' ); ?></th>
                                                                            <th><?php esc_html_e( 'Deducted', 'arvan-reseller-plugin' ); ?></th>
                                                                            <th><?php esc_html_e( 'Hourly rate', 'arvan-reseller-plugin' ); ?></th>
                                                                            <th><?php esc_html_e( 'Monthly price', 'arvan-reseller-plugin' ); ?></th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <?php foreach ( $svc_usage_logs as $svc_usage_log ) :
                                                                            $svc_usage_meta = json_decode( (string) $svc_usage_log->usage_data, true );
                                                                            $svc_hourly     = is_array( $svc_usage_meta ) && isset( $svc_usage_meta['hourly_rate'] ) ? (float) $svc_usage_meta['hourly_rate'] : null;
                                                                            $svc_monthly    = is_array( $svc_usage_meta ) && isset( $svc_usage_meta['monthly_price'] ) ? (float) $svc_usage_meta['monthly_price'] : null;
                                                                        ?>
                                                                            <tr>
                                                                                <td style="white-space:nowrap;color:var(--arp-text2);"><?php echo esc_html( $svc_usage_log->timestamp ); ?></td>
                                                                                <td style="font-weight:600;"><?php echo esc_html( '$' . number_format( (float) $svc_usage_log->amount_deducted, 4 ) ); ?></td>
                                                                                <td style="color:var(--arp-text2);"><?php echo null !== $svc_hourly ? esc_html( '$' . number_format( $svc_hourly, 6 ) ) : '—'; ?></td>
                                                                                <td style="color:var(--arp-text2);"><?php echo null !== $svc_monthly ? esc_html( '$' . number_format( $svc_monthly, 2 ) ) : '—'; ?></td>
                                                                            </tr>
                                                                        <?php endforeach; ?>
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php self::render_pagination( $page, $pages, $base_url ); ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <script>
        (function(){
            var buttons = document.querySelectorAll('.arp-admin-usage-open');
            for (var i = 0; i < buttons.length; i++) {
                buttons[i].addEventListener('click', function(){
                    var row = document.getElementById('arp-admin-usage-' + this.getAttribute('data-usage-id'));
                    if (!row) return;
                    var isOpen = row.style.display !== 'none';
                    row.style.display = isOpen ? 'none' : '';
                    this.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
                });
            }
        })();
        </script>
        <?php
    }

    /* =================================================================
     * Users Overview — Admin page showing all users with wallets & services
     * ================================================================*/
    public static function render_users_overview(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'arvan-reseller-plugin' ) );
        }

        self::admin_styles();

        global $wpdb;
        $page     = max( 1, isset( $_GET['arp_page'] ) ? (int) $_GET['arp_page'] : 1 );
        $per_page = 20;
        $offset   = max( 0, ( $page - 1 ) * $per_page );

        $wl_table  = $wpdb->prefix . 'arvan_wallets';
        $svc_table = $wpdb->prefix . 'arvan_services';
        $wl_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wl_table ) );

        $total_users = 0;
        $users       = array();
        $total_bal   = 0;
        $total_svc   = 0;

        if ( $wl_exists ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $total_users = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wl_table}" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $total_bal = (float) $wpdb->get_var( "SELECT COALESCE(SUM(balance),0) FROM {$wl_table}" );

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $users = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT w.user_id, w.balance, w.updated_at,
                            (SELECT COUNT(*) FROM {$svc_table} s WHERE s.user_id = w.user_id) AS service_count,
                            (SELECT COUNT(*) FROM {$svc_table} s2 WHERE s2.user_id = w.user_id AND s2.status = 'active') AS active_services
                     FROM {$wl_table} w
                     ORDER BY w.balance DESC
                     LIMIT %d OFFSET %d",
                    $per_page,
                    $offset
                )
            );

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $total_svc = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$svc_table}" );
        }

        $pages    = max( 1, (int) ceil( $total_users / $per_page ) );
        $base_url = admin_url( 'admin.php?page=arp-users-overview' );

        ?>
        <div class="wrap arp-admin" style="background:var(--arp-bg);min-height:100vh;padding:20px;">
            <div style="max-width:1200px;margin:0 auto;">

                <!-- Breadcrumb -->
                <nav aria-label="Breadcrumb" class="mb-4">
                    <ol style="display:flex;align-items:center;gap:8px;list-style:none;padding:0;margin:0;font-size:14px;color:#6c757d;">
                        <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>" style="color:var(--arp-pri);text-decoration:none;"><?php esc_html_e( 'Arvan Reseller', 'arvan-reseller-plugin' ); ?></a></li>
                        <li aria-hidden="true" style="color:#d1d5db;">/</li>
                        <li style="color:var(--arp-dark);font-weight:600;"><?php esc_html_e( 'Users Overview', 'arvan-reseller-plugin' ); ?></li>
                    </ol>
                </nav>

                <!-- Stats -->
                <div class="arp-admin-stat-grid">
                    <div class="arp-admin-stat-card">
                        <div class="stat-value"><?php echo esc_html( $total_users ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Total Users', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-pri);">$<?php echo esc_html( number_format( $total_bal, 2 ) ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Total Balance', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-suc);"><?php echo esc_html( $total_svc ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Total Services', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                </div>

                <!-- Section -->
                <div class="arp-admin-section">
                    <div class="arp-admin-header">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <span style="font-size:24px;">👥</span>
                            <div>
                                <h2><?php esc_html_e( 'All Users', 'arvan-reseller-plugin' ); ?></h2>
                                <p style="margin:2px 0 0;font-size:12px;color:var(--arp-text2);">
                                    <?php printf( esc_html__( '%d users with wallets', 'arvan-reseller-plugin' ), $total_users ); ?>
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="arp-admin-body">
                        <?php if ( empty( $users ) ) : ?>
                            <div class="arp-admin-empty">
                                <div class="arp-admin-empty-icon">👥</div>
                                <p><?php esc_html_e( 'No users with wallets yet.', 'arvan-reseller-plugin' ); ?></p>
                            </div>
                        <?php else : ?>
                            <div class="arp-admin-table-scroll">
                                <table class="arp-admin-table">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e( 'User ID', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Username', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Balance', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Services', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Active', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Last Activity', 'arvan-reseller-plugin' ); ?></th>
                                            <th><?php esc_html_e( 'Actions', 'arvan-reseller-plugin' ); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $users as $u ) : ?>
                                            <?php $userdata = get_userdata( $u->user_id ); ?>
                                            <tr>
                                                <td style="font-family:monospace;font-size:12px;color:var(--arp-text2);">#<?php echo esc_html( $u->user_id ); ?></td>
                                                <td style="font-weight:600;color:var(--arp-dark);">
                                                    <?php echo esc_html( $userdata ? $userdata->user_login : '#' . $u->user_id ); ?>
                                                </td>
                                                <td style="font-weight:700;color:var(--arp-pri);">
                                                    $<?php echo esc_html( number_format( (float) $u->balance, 2 ) ); ?>
                                                </td>
                                                <td>
                                                    <span class="arp-badge arp-badge-primary">
                                                        <?php echo esc_html( $u->service_count ); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ( (int) $u->active_services > 0 ) : ?>
                                                        <span class="arp-badge arp-badge-success">
                                                            <?php echo esc_html( $u->active_services ); ?>
                                                        </span>
                                                    <?php else : ?>
                                                        <span style="color:#d1d5db;">—</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="font-size:12px;color:var(--arp-text2);white-space:nowrap;">
                                                    <?php echo esc_html( $u->updated_at ); ?>
                                                </td>
                                                <td>
                                                    <a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $u->user_id ) ); ?>"
                                                       class="arp-admin-btn arp-admin-btn-secondary" style="height:30px;padding:0 10px;font-size:11px;">
                                                        👁️ <?php esc_html_e( 'View', 'arvan-reseller-plugin' ); ?>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php self::render_pagination( $page, $pages, $base_url ); ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /* =================================================================
     * Frontend Pages — Admin overview of all frontend demo pages
     * ================================================================*/
    public static function render_frontend_pages(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'arvan-reseller-plugin' ) );
        }

        self::admin_styles();

        // Define the expected frontend pages.
        // Titles use __() so they change with WordPress locale.
        $expected = array(
            array( 'slug' => 'arp-buy-cloud-server', 'title' => __( 'Buy Cloud Server', 'arvan-reseller-plugin' ),           'shortcode' => 'arvan_vps',                'icon' => '🖥️' ),
            array( 'slug' => 'arp-cdn-plans',        'title' => __( 'Order CDN', 'arvan-reseller-plugin' ),                'shortcode' => 'arvan_cdn',               'icon' => '🌐' ),
            array( 'slug' => 'arp-object-storage',   'title' => __( 'Object Storage', 'arvan-reseller-plugin' ),            'shortcode' => 'arvan_object_storage',     'icon' => '☁️' ),
            array( 'slug' => 'arp-my-wallet',        'title' => __( 'My Wallet', 'arvan-reseller-plugin' ),                 'shortcode' => 'arvan_wallet',             'icon' => '💰' ),
            array( 'slug' => 'arp-my-services',      'title' => __( 'My Services', 'arvan-reseller-plugin' ),               'shortcode' => 'arvan_my_services',        'icon' => '📦' ),
            array( 'slug' => 'arp-agent-chat',       'title' => __( 'Smart Support', 'arvan-reseller-plugin' ),             'shortcode' => 'arvan_agent_chat',         'icon' => '🤖' ),
        );

        $existing_count = 0;
        $missing_count  = 0;

        // Resolve each page.
        $pages_data = array();
        foreach ( $expected as $exp ) {
            $obj = get_page_by_path( $exp['slug'] );
            $exists = $obj && 'publish' === $obj->post_status;
            $pages_data[] = array(
                'slug'      => $exp['slug'],
                'title'     => $exp['title'],
                'shortcode' => $exp['shortcode'],
                'icon'      => $exp['icon'],
                'exists'    => $exists,
                'id'        => $exists ? $obj->ID : 0,
                'url'       => $exists ? get_permalink( $obj->ID ) : '',
                'edit_url'  => $exists ? get_edit_post_link( $obj->ID, 'raw' ) : '',
            );
            if ( $exists ) {
                $existing_count++;
            } else {
                $missing_count++;
            }
        }

        ?>
        <div class="wrap arp-admin" style="background:var(--arp-bg);min-height:100vh;padding:20px;">
            <div style="max-width:1000px;margin:0 auto;">

                <!-- Breadcrumb -->
                <nav aria-label="Breadcrumb" class="mb-4">
                    <ol style="display:flex;align-items:center;gap:8px;list-style:none;padding:0;margin:0;font-size:14px;color:#6c757d;">
                        <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>" style="color:var(--arp-pri);text-decoration:none;"><?php esc_html_e( 'Arvan Reseller', 'arvan-reseller-plugin' ); ?></a></li>
                        <li aria-hidden="true" style="color:#d1d5db;">/</li>
                        <li style="color:var(--arp-dark);font-weight:600;"><?php esc_html_e( 'Frontend Pages', 'arvan-reseller-plugin' ); ?></li>
                    </ol>
                </nav>

                <!-- Stats -->
                <div class="arp-admin-stat-grid">
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-suc);"><?php echo esc_html( $existing_count ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Published', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value" style="color:var(--arp-dan);"><?php echo esc_html( $missing_count ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Missing', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                    <div class="arp-admin-stat-card">
                        <div class="stat-value"><?php echo esc_html( count( $expected ) ); ?></div>
                        <div class="stat-label"><?php esc_html_e( 'Total Pages', 'arvan-reseller-plugin' ); ?></div>
                    </div>
                </div>

                <!-- Section -->
                <div class="arp-admin-section">
                    <div class="arp-admin-header">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <span style="font-size:24px;">📄</span>
                            <div>
                                <h2><?php esc_html_e( 'Frontend Pages Status', 'arvan-reseller-plugin' ); ?></h2>
                                <p style="margin:2px 0 0;font-size:12px;color:var(--arp-text2);">
                                    <?php esc_html_e( 'These pages are displayed on the public website via shortcodes.', 'arvan-reseller-plugin' ); ?>
                                </p>
                            </div>
                        </div>
                        <div style="display:flex;gap:8px;">
                            <?php
                            $nonce = wp_create_nonce( 'arp_create_demo_pages' );
                            $create_url = admin_url( 'admin.php?page=arp-create-demo-pages&action=create&_wpnonce=' . $nonce );
                            ?>
                            <a href="<?php echo esc_url( $create_url ); ?>"
                               class="arp-admin-btn arp-admin-btn-primary" style="height:36px;padding:0 14px;font-size:13px;"
                               onclick="return confirm('<?php esc_attr_e( 'Create missing demo pages?', 'arvan-reseller-plugin' ); ?>');">
                                ➕ <?php esc_html_e( 'Create Missing Pages', 'arvan-reseller-plugin' ); ?>
                            </a>
                        </div>
                    </div>
                    <div class="arp-admin-body">
                        <div class="arp-admin-table-scroll">
                            <table class="arp-admin-table">
                                <thead>
                                    <tr>
                                        <th style="width:40px;"></th>
                                        <th><?php esc_html_e( 'Page', 'arvan-reseller-plugin' ); ?></th>
                                        <th><?php esc_html_e( 'Shortcode', 'arvan-reseller-plugin' ); ?></th>
                                        <th><?php esc_html_e( 'Status', 'arvan-reseller-plugin' ); ?></th>
                                        <th><?php esc_html_e( 'Actions', 'arvan-reseller-plugin' ); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ( $pages_data as $pd ) : ?>
                                        <tr>
                                            <td style="font-size:18px;text-align:center;"><?php echo esc_html( $pd['icon'] ); ?></td>
                                            <td style="font-weight:600;color:var(--arp-dark);">
                                                <?php echo esc_html( $pd['title'] ); ?>
                                                <span style="font-size:11px;color:var(--arp-text2);display:block;">/<?php echo esc_html( $pd['slug'] ); ?></span>
                                            </td>
                                            <td>
                                                <code style="font-size:12px;background:#f3f4f6;padding:2px 8px;border-radius:4px;color:var(--arp-text);">
                                                    [<?php echo esc_html( $pd['shortcode'] ); ?>]
                                                </code>
                                            </td>
                                            <td>
                                                <?php if ( $pd['exists'] ) : ?>
                                                    <span class="arp-badge arp-badge-success">✅ <?php esc_html_e( 'Published', 'arvan-reseller-plugin' ); ?></span>
                                                <?php else : ?>
                                                    <span class="arp-badge arp-badge-danger">❌ <?php esc_html_e( 'Missing', 'arvan-reseller-plugin' ); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div style="display:flex;gap:6px;">
                                                    <?php if ( $pd['exists'] && $pd['url'] ) : ?>
                                                        <a href="<?php echo esc_url( $pd['url'] ); ?>" target="_blank"
                                                           class="arp-admin-btn arp-admin-btn-secondary" style="height:28px;padding:0 10px;font-size:11px;">
                                                            👁️ <?php esc_html_e( 'View', 'arvan-reseller-plugin' ); ?>
                                                        </a>
                                                    <?php endif; ?>
                                                    <?php if ( $pd['exists'] && $pd['edit_url'] ) : ?>
                                                        <a href="<?php echo esc_url( $pd['edit_url'] ); ?>" target="_blank"
                                                           class="arp-admin-btn arp-admin-btn-secondary" style="height:28px;padding:0 10px;font-size:11px;">
                                                            ✏️ <?php esc_html_e( 'Edit', 'arvan-reseller-plugin' ); ?>
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div style="margin-top:20px;padding:14px 18px;background:#e8f2ff;border:1px solid #a3ccff;border-radius:10px;font-size:13px;color:#003d99;">
                            <strong>💡 <?php esc_html_e( 'How it works:', 'arvan-reseller-plugin' ); ?></strong>
                            <?php esc_html_e( 'All customer-facing pages are rendered on the frontend using WordPress shortcodes. The admin area provides reporting and settings only — no purchase forms or service management inside wp-admin.', 'arvan-reseller-plugin' ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /* =================================================================
     * Demo Pages Creator
     * Creates frontend pages with shortcodes for quick demo setup.
     * ================================================================*/
    public static function render_create_demo_pages(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'arvan-reseller-plugin' ) );
        }

        self::admin_styles();

        $result = self::create_demo_pages();
        ?>
        <div class="wrap arp-admin" style="background:var(--arp-bg);min-height:100vh;padding:20px;">
            <div style="max-width:800px;margin:0 auto;">
                <nav aria-label="Breadcrumb" class="mb-4">
                    <ol style="display:flex;align-items:center;gap:8px;list-style:none;padding:0;margin:0;font-size:14px;color:#6c757d;">
                        <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>" style="color:var(--arp-pri);text-decoration:none;"><?php esc_html_e( 'Arvan Reseller', 'arvan-reseller-plugin' ); ?></a></li>
                        <li aria-hidden="true" style="color:#d1d5db;">/</li>
                        <li style="color:var(--arp-dark);font-weight:600;"><?php esc_html_e( 'Create Demo Pages', 'arvan-reseller-plugin' ); ?></li>
                    </ol>
                </nav>

                <div class="arp-admin-section">
                    <div class="arp-admin-header">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <span style="font-size:24px;">📄</span>
                            <h2><?php esc_html_e( 'Demo Pages Creator', 'arvan-reseller-plugin' ); ?></h2>
                        </div>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>"
                           class="arp-admin-btn arp-admin-btn-secondary" style="height:36px;padding:0 14px;font-size:13px;">
                            ← <?php esc_html_e( 'Back to Settings', 'arvan-reseller-plugin' ); ?>
                        </a>
                    </div>
                    <div class="arp-admin-body">
                        <div style="display:flex;flex-direction:column;gap:12px;">
                            <?php foreach ( $result['pages'] as $page_info ) : ?>
                                <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 18px;background:var(--arp-bg);border:1px solid var(--arp-border);border-radius:10px;">
                                    <div style="display:flex;align-items:center;gap:12px;">
                                        <span style="font-size:20px;">
                                            <?php echo $page_info['created'] ? '✅' : '⏭️'; ?>
                                        </span>
                                        <div>
                                            <strong style="font-size:14px;color:var(--arp-dark);">
                                                <?php echo esc_html( $page_info['title'] ); ?>
                                            </strong>
                                            <p style="margin:2px 0 0;font-size:12px;color:var(--arp-text2);">
                                                <?php esc_html_e( 'Shortcode:', 'arvan-reseller-plugin' ); ?> <code style="background:#f3f4f6;padding:1px 6px;border-radius:3px;">
                                                    [<?php echo esc_html( $page_info['shortcode'] ); ?>]
                                                </code>
                                            </p>
                                        </div>
                                    </div>
                                    <div>
                                        <?php if ( $page_info['created'] && ! empty( $page_info['url'] ) ) : ?>
                                            <a href="<?php echo esc_url( $page_info['url'] ); ?>" target="_blank"
                                               class="arp-admin-btn arp-admin-btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">
                                                👁️ <?php esc_html_e( 'View', 'arvan-reseller-plugin' ); ?>
                                            </a>
                                        <?php elseif ( ! empty( $page_info['existing_url'] ) ) : ?>
                                            <a href="<?php echo esc_url( $page_info['existing_url'] ); ?>" target="_blank"
                                               class="arp-admin-btn arp-admin-btn-secondary" style="height:32px;padding:0 12px;font-size:12px;">
                                                👁️ <?php esc_html_e( 'Exists', 'arvan-reseller-plugin' ); ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div style="margin-top:20px;padding:14px 18px;background:#e8f2ff;border:1px solid #a3ccff;border-radius:10px;font-size:13px;color:#003d99;">
                            <strong>💡 <?php esc_html_e( 'Tip:', 'arvan-reseller-plugin' ); ?></strong>
                            <?php esc_html_e( 'These pages use WordPress shortcodes. Your customers can access them from your website frontend. You can edit the page content in Pages → All Pages.', 'arvan-reseller-plugin' ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Create demo frontend pages with shortcodes.
     *
     * @return array{created: int, skipped: int, pages: array}
     */
    public static function create_demo_pages(): array {
        /*
         * Frontend pages — all customer-facing features.
         * Each page contains a single shortcode that renders the full UI.
         * wp-admin only provides settings, reporting, and tracking.
         *
         * Design: All shortcodes output Sorkhab-compliant HTML:
         *   - Border-radius: 8px (buttons) / 12px (cards)
         *   - Primary color: #0066ff
         *   - Text color: #1c2836
         *   - Full RTL support via dir="rtl"
         *   - Tailwind CSS CDN with Sorkhab theme tokens
         */
        $demo_pages = array(
            array(
                'title'     => __( 'Buy Cloud Server', 'arvan-reseller-plugin' ),
                'slug'      => 'arp-buy-cloud-server',
                'shortcode' => 'arvan_vps',
                'content'   => "<!-- wp:paragraph -->\n<p>" . __( 'To buy a cloud server, choose your desired plan.', 'arvan-reseller-plugin' ) . "</p>\n<!-- /wp:paragraph -->\n\n[arvan_vps]",
            ),
            array(
                'title'     => __( 'Order CDN', 'arvan-reseller-plugin' ),
                'slug'      => 'arp-cdn-plans',
                'shortcode' => 'arvan_cdn',
                'content'   => "<!-- wp:paragraph -->\n<p>" . __( 'Use CDN to speed up your website content delivery.', 'arvan-reseller-plugin' ) . "</p>\n<!-- /wp:paragraph -->\n\n[arvan_cdn]",
            ),
            array(
                'title'     => __( 'Object Storage', 'arvan-reseller-plugin' ),
                'slug'      => 'arp-object-storage',
                'shortcode' => 'arvan_object_storage',
                'content'   => "<!-- wp:paragraph -->\n<p>" . __( 'S3-compatible object storage for your data.', 'arvan-reseller-plugin' ) . "</p>\n<!-- /wp:paragraph -->\n\n[arvan_object_storage]",
            ),
            array(
                'title'     => __( 'My Wallet', 'arvan-reseller-plugin' ),
                'slug'      => 'arp-my-wallet',
                'shortcode' => 'arvan_wallet',
                'content'   => "<!-- wp:paragraph -->\n<p>" . __( 'View your balance, top up your account and see transaction history.', 'arvan-reseller-plugin' ) . "</p>\n<!-- /wp:paragraph -->\n\n[arvan_wallet]",
            ),
            array(
                'title'     => __( 'My Services', 'arvan-reseller-plugin' ),
                'slug'      => 'arp-my-services',
                'shortcode' => 'arvan_my_services',
                'content'   => "<!-- wp:paragraph -->\n<p>" . __( 'View your active services.', 'arvan-reseller-plugin' ) . "</p>\n<!-- /wp:paragraph -->\n\n[arvan_my_services]",
            ),
            array(
                'title'     => __( 'Smart Support', 'arvan-reseller-plugin' ),
                'slug'      => 'arp-agent-chat',
                'shortcode' => 'arvan_agent_chat',
                'content'   => "<!-- wp:paragraph -->\n<p>" . __( 'Chat with the Arvan AI assistant for support and guidance.', 'arvan-reseller-plugin' ) . "</p>\n<!-- /wp:paragraph -->\n\n[arvan_agent_chat]",
            ),
        );

        $created = 0;
        $skipped = 0;
        $pages   = array();

        foreach ( $demo_pages as $dp ) {
            // Check if page already exists.
            $existing = get_page_by_path( $dp['slug'] );
            if ( $existing ) {
                $repaired = false;

                // Older plugin versions stored content templates in single-quoted
                // PHP strings, so "\n" was written to the database as literal
                // backslash-n characters. That corruption breaks the Gutenberg
                // block markup ("<!-- wp:paragraph -->n<p>…") and looks bad on the
                // frontend. Older versions also baked in the untranslated English
                // intro text. Repair any page carrying either signature.
                $current_content = isset( $existing->post_content ) ? (string) $existing->post_content : '';
                $legacy_english  = array(
                    'To buy a cloud server, choose your desired plan.',
                    'Use CDN to speed up your website content delivery.',
                    'S3-compatible object storage for your data.',
                    'View your balance, top up your account and see transaction history.',
                    'View your active services.',
                    'Chat with the Arvan AI assistant for support and guidance.',
                );
                $corrupted       = false !== strpos( $current_content, '-->n' )
                                || false !== strpos( $current_content, "\\n" );
                $is_legacy       = false;
                foreach ( $legacy_english as $frag ) {
                    if ( false !== strpos( $current_content, $frag ) ) {
                        $is_legacy = true;
                        break;
                    }
                }
                if ( ( $corrupted || $is_legacy ) && $current_content !== $dp['content'] ) {
                    wp_update_post( array(
                        'ID'           => $existing->ID,
                        'post_content' => $dp['content'],
                    ) );
                    $repaired = true;
                }

                // Refresh titles that are still in the original English
                // (pages created before the fa_IR locale was active).
                $english_titles = array(
                    'Buy Cloud Server',
                    'Order CDN',
                    'Object Storage',
                    'My Wallet',
                    'My Services',
                    'Smart Support',
                );
                if ( in_array( $existing->post_title, $english_titles, true ) && $existing->post_title !== $dp['title'] ) {
                    wp_update_post( array(
                        'ID'         => $existing->ID,
                        'post_title' => $dp['title'],
                    ) );
                    $repaired = true;
                }

                $skipped++;
                $pages[] = array(
                    'title'        => $dp['title'],
                    'shortcode'    => $dp['shortcode'],
                    'created'      => false,
                    'repaired'     => $repaired,
                    'url'          => '',
                    'existing_url' => get_permalink( $existing->ID ),
                );
                continue;
            }

            $page_id = wp_insert_post( array(
                'post_title'   => $dp['title'],
                'post_name'    => $dp['slug'],
                'post_content' => $dp['content'],
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ) );

            if ( $page_id && ! is_wp_error( $page_id ) ) {
                $created++;
                $pages[] = array(
                    'title'        => $dp['title'],
                    'shortcode'    => $dp['shortcode'],
                    'created'      => true,
                    'url'          => get_permalink( $page_id ),
                    'existing_url' => '',
                );
            } else {
                $pages[] = array(
                    'title'        => $dp['title'],
                    'shortcode'    => $dp['shortcode'],
                    'created'      => false,
                    'url'          => '',
                    'existing_url' => '',
                );
            }
        }

        return array(
            'created' => $created,
            'skipped' => $skipped,
            'pages'   => $pages,
        );
    }

    /**
     * Handle demo pages creation via admin action (nonce-protected).
     */
    public static function handle_demo_pages_action(): void {
        if ( ! isset( $_GET['page'] ) || 'arp-create-demo-pages' !== sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) {
            return;
        }
        if ( ! isset( $_GET['action'] ) || 'create' !== sanitize_text_field( wp_unslash( $_GET['action'] ) ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'arvan-reseller-plugin' ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'arp_create_demo_pages' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'arvan-reseller-plugin' ) );
        }
        // Render is handled by the menu callback.
    }

    /* =================================================================
     * Frontend: Full-width layout for demo pages (no sidebar)
     * ================================================================*/

    /**
     * Frontend page slugs created by the demo page creator.
     */
    private static function get_frontend_slugs(): array {
        return array(
            'arp-buy-cloud-server',
            'arp-cdn-plans',
            'arp-object-storage',
            'arp-my-wallet',
            'arp-my-services',
            'arp-agent-chat',
        );
    }

    /**
     * Add arp-fullwidth body class on demo pages so themes can remove the sidebar.
     */
    public static function add_frontend_body_classes( array $classes ): array {
        if ( ! is_page() ) {
            return $classes;
        }

        global $post;
        if ( ! $post instanceof WP_Post ) {
            return $classes;
        }

        $slug = $post->post_name ?? '';
        if ( in_array( $slug, self::get_frontend_slugs(), true ) ) {
            $classes[] = 'arp-fullwidth';
        }

        return $classes;
    }

    /**
     * Enqueue inline CSS on demo pages to force full-width layout + hide sidebar.
     * This works even if the theme doesn't support arp-fullwidth class.
     */
    public static function enqueue_frontend_styles(): void {
        if ( ! is_page() ) {
            return;
        }

        global $post;
        if ( ! $post instanceof WP_Post ) {
            return;
        }

        $slug = $post->post_name ?? '';
        if ( ! in_array( $slug, self::get_frontend_slugs(), true ) ) {
            return;
        }

        wp_register_style( 'arp-frontend-demo', false );
        wp_enqueue_style( 'arp-frontend-demo' );
        add_action( 'wp_head', array( __CLASS__, 'inject_frontend_styles' ) );
    }

    /**
     * Inject CSS to force full-width and remove sidebar on demo pages.
     * Covers common theme layouts: twentytwentyone, twentytwentytwo, twentytwentythree,
     * astra, generatepress, flatsome, woodmart, and generic .site-content / .main-content.
     */
    public static function inject_frontend_styles(): void {
        static $done = false;
        if ( $done ) {
            return;
        }
        $done = true;
        ?>
        <style id="arp-frontend-demo-css">
            /* ── Replace the theme header with the plugin store header ──
             * The plugin renders its own branded store header via
             * wp_body_open, so hide the theme's header bar (and any
             * English menu it contains) on storefront pages. */
            body.arp-fullwidth .site-header,
            body.arp-fullwidth #masthead,
            body.arp-fullwidth header.site-header,
            body.arp-fullwidth .main-header,
            body.arp-fullwidth .header-wrapper,
            body.arp-fullwidth .header,
            body.arp-fullwidth .navbar,
            body.arp-fullwidth .main-navigation,
            body.arp-fullwidth .primary-navigation,
            body.arp-fullwidth .top-bar,
            body.arp-fullwidth .site-branding,
            body.arp-fullwidth .masthead,
            body.arp-fullwidth .site-head,
            body.arp-fullwidth .theme-header {
                display: none !important;
            }

            /* ── Full-width: Force no sidebar ────────────────────── */
            body.arp-fullwidth .site-content,
            body.arp-fullwidth .main-content,
            body.arp-fullwidth #content,
            body.arp-fullwidth #main,
            body.arp-fullwidth .content-area,
            body.arp-fullwidth article,
            body.arp-fullwidth .page-content,
            body.arp-fullwidth .entry-content {
                max-width: 100% !important;
                width: 100% !important;
                float: none !important;
            }

            body.arp-fullwidth .widget-area,
            body.arp-fullwidth .sidebar,
            body.arp-fullwidth aside,
            body.arp-fullwidth .site-sidebar,
            body.arp-fullwidth .secondary,
            body.arp-fullwidth .page-sidebar {
                display: none !important;
            }

            body.arp-fullwidth .site-main,
            body.arp-fullwidth .main-column,
            body.arp-fullwidth .col-md-8,
            body.arp-fullwidth .col-lg-8,
            body.arp-fullwidth .col-9,
            body.arp-fullwidth .col-12 {
                width: 100% !important;
                max-width: 100% !important;
                flex: 0 0 100% !important;
            }

            /* ── Center content with max-width for readability ───── */
            body.arp-fullwidth .entry-content,
            body.arp-fullwidth .page-content {
                max-width: 1440px;
                margin: 0 auto;
            }

            /* ── Twenty Twenty-One / Twenty Twenty-Two / Twenty Twenty-Three ─ */
            body.arp-fullwidth .wp-site-blocks > .wp-block-group,
            body.arp-fullwidth .wp-site-blocks > main {
                max-width: 1440px !important;
                margin: 0 auto !important;
            }
        </style>
        <?php
    }

    /* =================================================================
     * Low-Balance Admin Notice
     * ================================================================*/
    public static function low_balance_notice(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        global $wpdb;
        $threshold = (float) get_option( 'arp_low_balance_threshold', 0 );
        if ( $threshold <= 0 ) {
            return;
        }

        $table   = $wpdb->prefix . 'arvan_wallets';
        $exists  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( ! $exists ) {
            return;
        }

        $low_users = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE balance < %f",
                $threshold
            )
        );

        if ( $low_users > 0 ) {
            printf(
                '<div class="notice notice-warning is-dismissible"><p><strong>%s</strong> %s</p></div>',
                esc_html__( 'Arvan Reseller:', 'arvan-reseller-plugin' ),
                esc_html(
                    sprintf(
                        _n(
                            '%1$d wallet is below the low-balance threshold of %2$s.',
                            '%1$d wallets are below the low-balance threshold of %2$s.',
                            (int) $low_users,
                            'arvan-reseller-plugin'
                        ),
                        (int) $low_users,
                        number_format( $threshold, 2 )
                    )
                )
            );
        }
    }
}
