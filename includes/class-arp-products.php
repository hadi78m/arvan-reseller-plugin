<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Frontend shortcodes for product display and ordering.
 *
 * Shortcodes
 * ──────────
 * [arvan_products]         – Pricing cards: Arvan base price + reseller margin.
 * [arvan_order]            – Order form for a specific product.
 * [arvan_my_services]      – User's active services list with status (paginated).
 * [arvan_cdn]              – CDN pricing cards and order form.
 * [arvan_object_storage]   – Object storage pricing cards and order form.
 * [arvan_vps]              – VPS configurator (CPU/RAM/Disk) and order form.
 *
 * Design: Tailwind CSS + Sorkhab Design System
 *         https://sorkhab.arvancloud.ir
 */
final class Arvan_Reseller_Products {

    private const SERVICES_PER_PAGE = 10;

    /* =================================================================
     * Catalogues
     * ================================================================*/

    private static function get_cloud_plans(): array {
        $result = Arvan_Reseller_Arvan_Api::list_cloud_server_plans();
        if ( is_wp_error( $result ) ) {
            return self::static_cloud_plans();
        }
        $plans = $result['data'] ?? $result['plans'] ?? $result;
        if ( ! is_array( $plans ) ) {
            return self::static_cloud_plans();
        }
        $catalogue = [];
        foreach ( $plans as $plan ) {
            $catalogue[] = array(
                'slug'        => $plan['id'] ?? $plan['slug'] ?? '',
                'name'        => $plan['name'] ?? '',
                'vcpus'       => (int) ( $plan['vcpus'] ?? $plan['cpu'] ?? 0 ),
                'ram_gb'      => (int) ( $plan['ram'] ?? $plan['memory'] ?? 0 ),
                'disk_gb'     => (int) ( $plan['disk'] ?? $plan['storage'] ?? 0 ),
                'base_price'  => (float) ( $plan['price'] ?? $plan['base_price'] ?? 0 ),
                'region'      => $plan['region'] ?? 'ir-thr',
                'plan_id'     => $plan['id'] ?? $plan['slug'] ?? '',
                'image_id'    => $plan['image'] ?? 'ubuntu-2204',
                'description' => $plan['description'] ?? '',
            );
        }
        return $catalogue;
    }

    private static function static_cloud_plans(): array {
        return array(
            array( 'slug' => 'vs-s', 'name' => __( 'vServer S', 'arvan-reseller-plugin' ), 'vcpus' => 2, 'ram_gb' => 2, 'disk_gb' => 40, 'base_price' => 9.00, 'region' => 'ir-thr', 'plan_id' => 'v4.2cpu-2ram', 'image_id' => 'ubuntu-2204', 'description' => __( '2 vCPU, 2 GB RAM, 40 GB SSD — ideal for small apps.', 'arvan-reseller-plugin' ) ),
            array( 'slug' => 'vs-m', 'name' => __( 'vServer M', 'arvan-reseller-plugin' ), 'vcpus' => 4, 'ram_gb' => 4, 'disk_gb' => 80, 'base_price' => 18.00, 'region' => 'ir-thr', 'plan_id' => 'v4.4cpu-4ram', 'image_id' => 'ubuntu-2204', 'description' => __( '4 vCPU, 4 GB RAM, 80 GB SSD — mid-range workloads.', 'arvan-reseller-plugin' ) ),
            array( 'slug' => 'vs-l', 'name' => __( 'vServer L', 'arvan-reseller-plugin' ), 'vcpus' => 8, 'ram_gb' => 8, 'disk_gb' => 160, 'base_price' => 36.00, 'region' => 'ir-thr', 'plan_id' => 'v4.8cpu-8ram', 'image_id' => 'ubuntu-2204', 'description' => __( '8 vCPU, 8 GB RAM, 160 GB SSD — production workloads.', 'arvan-reseller-plugin' ) ),
        );
    }

    private static function get_cdn_plans(): array {
        $result = Arvan_Reseller_Arvan_Api::list_cdn_plans();
        if ( is_wp_error( $result ) ) {
            return self::static_cdn_plans();
        }
        $plans = $result['data'] ?? $result['plans'] ?? $result;
        if ( ! is_array( $plans ) ) {
            return self::static_cdn_plans();
        }
        $catalogue = [];
        foreach ( $plans as $plan ) {
            $catalogue[] = array(
                'slug'         => $plan['id'] ?? $plan['slug'] ?? '',
                'name'         => $plan['name'] ?? '',
                'bandwidth_gb' => (int) ( $plan['bandwidth'] ?? $plan['bandwidth_gb'] ?? 0 ),
                'base_price'   => (float) ( $plan['price'] ?? $plan['base_price'] ?? 0 ),
                'plan_id'      => $plan['id'] ?? $plan['slug'] ?? '',
                'description'  => $plan['description'] ?? '',
            );
        }
        return $catalogue;
    }

    private static function static_cdn_plans(): array {
        return array(
            array( 'slug' => 'cdn-basic', 'name' => __( 'CDN Basic', 'arvan-reseller-plugin' ), 'bandwidth_gb' => 100, 'base_price' => 5.00, 'plan_id' => 'cdn-basic-100gb', 'description' => __( '100 GB bandwidth, standard caching, SSL included.', 'arvan-reseller-plugin' ) ),
            array( 'slug' => 'cdn-pro', 'name' => __( 'CDN Pro', 'arvan-reseller-plugin' ), 'bandwidth_gb' => 500, 'base_price' => 20.00, 'plan_id' => 'cdn-pro-500gb', 'description' => __( '500 GB bandwidth, advanced caching, WAF, DDoS protection.', 'arvan-reseller-plugin' ) ),
            array( 'slug' => 'cdn-enterprise', 'name' => __( 'CDN Enterprise', 'arvan-reseller-plugin' ), 'bandwidth_gb' => 2000, 'base_price' => 60.00, 'plan_id' => 'cdn-enterprise-2tb', 'description' => __( '2 TB bandwidth, dedicated support, custom rules, SLA 99.99%.', 'arvan-reseller-plugin' ) ),
        );
    }

    private static function get_storage_plans(): array {
        $result = Arvan_Reseller_Arvan_Api::list_object_storage_plans();
        if ( is_wp_error( $result ) ) {
            return self::static_storage_plans();
        }
        $plans = $result['data'] ?? $result['plans'] ?? $result;
        if ( ! is_array( $plans ) ) {
            return self::static_storage_plans();
        }
        $catalogue = [];
        foreach ( $plans as $plan ) {
            $catalogue[] = array(
                'slug'        => $plan['id'] ?? $plan['slug'] ?? '',
                'name'        => $plan['name'] ?? '',
                'storage_gb'  => (int) ( $plan['storage'] ?? $plan['storage_gb'] ?? 0 ),
                'base_price'  => (float) ( $plan['price'] ?? $plan['base_price'] ?? 0 ),
                'plan_id'     => $plan['id'] ?? $plan['slug'] ?? '',
                'description' => $plan['description'] ?? '',
            );
        }
        return $catalogue;
    }

    private static function static_storage_plans(): array {
        return array(
            array( 'slug' => 'oss-s', 'name' => __( 'Object Storage S', 'arvan-reseller-plugin' ), 'storage_gb' => 50, 'base_price' => 3.00, 'plan_id' => 'oss-50gb', 'description' => __( '50 GB storage, 1 GB egress/month, S3-compatible API.', 'arvan-reseller-plugin' ) ),
            array( 'slug' => 'oss-m', 'name' => __( 'Object Storage M', 'arvan-reseller-plugin' ), 'storage_gb' => 200, 'base_price' => 10.00, 'plan_id' => 'oss-200gb', 'description' => __( '200 GB storage, 5 GB egress/month, versioning enabled.', 'arvan-reseller-plugin' ) ),
            array( 'slug' => 'oss-l', 'name' => __( 'Object Storage L', 'arvan-reseller-plugin' ), 'storage_gb' => 1000, 'base_price' => 40.00, 'plan_id' => 'oss-1tb', 'description' => __( '1 TB storage, 20 GB egress/month, cross-region replication.', 'arvan-reseller-plugin' ) ),
            array( 'slug' => 'oss-xl', 'name' => __( 'Object Storage XL', 'arvan-reseller-plugin' ), 'storage_gb' => 5000, 'base_price' => 150.00, 'plan_id' => 'oss-5tb', 'description' => __( '5 TB storage, 100 GB egress/month, lifecycle policies.', 'arvan-reseller-plugin' ) ),
        );
    }

    private static function vps_configs(): array {
        return array(
            'cpu' => array(
                1  => array( 'label' => __( '1 vCPU', 'arvan-reseller-plugin' ),  'base_price' => 3.00 ),
                2  => array( 'label' => __( '2 vCPU', 'arvan-reseller-plugin' ),  'base_price' => 6.00 ),
                4  => array( 'label' => __( '4 vCPU', 'arvan-reseller-plugin' ),  'base_price' => 12.00 ),
                8  => array( 'label' => __( '8 vCPU', 'arvan-reseller-plugin' ),  'base_price' => 24.00 ),
                16 => array( 'label' => __( '16 vCPU', 'arvan-reseller-plugin' ), 'base_price' => 48.00 ),
            ),
            'ram' => array(
                1  => array( 'label' => __( '1 GB', 'arvan-reseller-plugin' ),  'base_price' => 2.00 ),
                2  => array( 'label' => __( '2 GB', 'arvan-reseller-plugin' ),  'base_price' => 4.00 ),
                4  => array( 'label' => __( '4 GB', 'arvan-reseller-plugin' ),  'base_price' => 8.00 ),
                8  => array( 'label' => __( '8 GB', 'arvan-reseller-plugin' ),  'base_price' => 16.00 ),
                16 => array( 'label' => __( '16 GB', 'arvan-reseller-plugin' ), 'base_price' => 32.00 ),
                32 => array( 'label' => __( '32 GB', 'arvan-reseller-plugin' ), 'base_price' => 64.00 ),
            ),
            'disk' => array(
                20  => array( 'label' => __( '20 GB SSD', 'arvan-reseller-plugin' ),  'base_price' => 1.00 ),
                40  => array( 'label' => __( '40 GB SSD', 'arvan-reseller-plugin' ),  'base_price' => 2.00 ),
                80  => array( 'label' => __( '80 GB SSD', 'arvan-reseller-plugin' ),  'base_price' => 4.00 ),
                160 => array( 'label' => __( '160 GB SSD', 'arvan-reseller-plugin' ), 'base_price' => 8.00 ),
                320 => array( 'label' => __( '320 GB SSD', 'arvan-reseller-plugin' ), 'base_price' => 16.00 ),
            ),
        );
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                            */
    /* ------------------------------------------------------------------ */

    private static function find_product( string $slug, array $catalogue = null ): ?array {
        $list = $catalogue ?? self::get_cloud_plans();
        foreach ( $list as $p ) {
            if ( $p['slug'] === $slug ) {
                return $p;
            }
        }
        return null;
    }

    private static function reseller_price( float $base ): float {
        $margin = (float) get_option( 'arp_margin_percentage', 0 );
        return round( $base * ( 1 + $margin / 100 ), 2 );
    }

    /**
     * Resolve the frontend "My Services" page URL (used by the VPS success box).
     */
    private static function my_services_url(): string {
        if ( ! function_exists( 'get_page_by_path' ) || ! function_exists( 'get_permalink' ) ) {
            return '';
        }
        $page = get_page_by_path( 'arp-my-services' );
        if ( $page && is_object( $page ) && 'publish' === ( $page->post_status ?? '' ) ) {
            return (string) get_permalink( $page->ID );
        }
        return '';
    }

    private static function require_login( string $context ): string {
        if ( is_user_logged_in() ) {
            return '';
        }
        return '<div class="arp-card-wrap arp-wrap arp-sorkhab-container font-sorkhab bg-white border border-gray-200 rounded-card p-6 max-w-xl mx-auto">'
            . '<p class="text-gray-600">'
            . sprintf(
                esc_html__( 'Please %1$s%2$slog in%3$s to %4$s.', 'arvan-reseller-plugin' ),
                '',
                '<a href="' . esc_url( wp_login_url() ) . '" class="text-sorkhab-500 hover:underline font-semibold">',
                '</a>',
                esc_html( $context )
            )
            . '</p></div>';
    }

    private static function process_order( int $user_id, array $product ): ?array {
        if ( empty( $_POST['arp_order_submit'] ) || empty( $product ) ) {
            return null;
        }
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['arp_order_nonce'] ?? '' ) ), 'arp_order_' . $user_id ) ) {
            return array( 'type' => 'error', 'message' => __( 'Security check failed.', 'arvan-reseller-plugin' ) );
        }

        $price = self::reseller_price( (float) $product['base_price'] );

        // Provision through the real Arvancloud API: debit → create_server →
        // store the REAL resource ID returned by Arvancloud.
        $result = Arvan_Reseller_Services::provision_resource(
            $user_id,
            $product['name'],
            'vps',
            array(
                'name'     => 'vps-' . $user_id . '-' . time(),
                'plan_id'  => $product['plan_id'] ?? '',
                'region'   => $product['region'] ?? 'ir-thr',
                'image_id' => $product['image_id'] ?? 'ubuntu-2204',
            ),
            $price
        );

        if ( is_wp_error( $result ) ) {
            // Configuration hints (e.g. a missing API key) are admin-only —
            // end users see a generic "temporarily unavailable" notice.
            return array( 'type' => 'error', 'message' => Arvan_Reseller_Arvan_Api::user_error_message( $result ) );
        }

        return array( 'type' => 'success', 'message' => sprintf( __( 'Service provisioned successfully! Resource ID: %s', 'arvan-reseller-plugin' ), $result['resource_id'] ) );
    }

    /* =================================================================
     * Bootstrap
     * ================================================================*/
    public static function init(): void {
        add_shortcode( 'arvan_products',         array( __CLASS__, 'shortcode_products' ) );
        add_shortcode( 'arvan_order',            array( __CLASS__, 'shortcode_order' ) );
        add_shortcode( 'arvan_my_services',      array( __CLASS__, 'shortcode_my_services' ) );
        add_shortcode( 'arvan_cdn',              array( __CLASS__, 'shortcode_cdn' ) );
        add_shortcode( 'arvan_object_storage',   array( __CLASS__, 'shortcode_object_storage' ) );
        add_shortcode( 'arvan_vps',              array( __CLASS__, 'shortcode_vps' ) );
        add_action( 'wp_head', array( __CLASS__, 'inject_styles' ) );
    }

    public static function inject_styles(): void {
        // Shared via Arvan_Reseller_Gateway::inject_styles().
    }

    /* =================================================================
     * [arvan_products] — Pricing cards
     * ================================================================*/
    public static function shortcode_products(): string {
        $login = self::require_login( __( 'view plans', 'arvan-reseller-plugin' ) );
        if ( '' !== $login ) {
            return $login;
        }
        $margin    = (float) get_option( 'arp_margin_percentage', 0 );
        $catalogue = self::get_cloud_plans();
        $dir       = is_rtl() ? 'rtl' : 'ltr';

        ob_start();
        ?>
        <div class="arp-card-wrap arp-wrap arp-sorkhab-container font-sorkhab <?php echo esc_attr( $dir ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
            <div class="w-full">
                <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                    <div class="sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-6 py-5">
                        <h3 class="text-white text-lg font-bold m-0 flex items-center gap-2">
                            <span class="text-2xl">🖥️</span> <?php esc_html_e( 'Arvan Virtual Server Plans', 'arvan-reseller-plugin' ); ?>
                        </h3>
                        <p class="text-white/60 text-xs mt-1 m-0">
                            <?php printf( esc_html__( 'Reseller margin: %s%% on top of Arvan base price.', 'arvan-reseller-plugin' ), esc_html( $margin ) ); ?>
                        </p>
                    </div>
                    <div class="arp-card-body p-6">
                        <div class="arp-sorkhab-grid grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                            <?php foreach ( $catalogue as $p ) :
                                $price = self::reseller_price( $p['base_price'] );
                            ?>
                                <div class="arp-card sorkhab-card bg-white border border-gray-200 rounded-card shadow-card flex flex-col overflow-hidden hover:shadow-card-lg hover:-translate-y-0.5 transition-all duration-300">
                                    <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-5 py-4 text-center">
                                        <h4 class="text-white text-base font-bold m-0 mb-1"><?php echo esc_html( $p['name'] ); ?></h4>
                                        <span class="inline-block bg-sorkhab-500 text-white text-[10px] font-semibold px-2.5 py-0.5 rounded-full"><?php esc_html_e( 'Virtual Server', 'arvan-reseller-plugin' ); ?></span>
                                    </div>
                                    <div class="arp-card-body sorkhab-card-body p-5 flex flex-col flex-1">
                                        <div class="text-center mb-4 pb-4 border-b border-gray-100">
                                            <span class="text-gray-400 text-sm font-semibold">$</span><span class="arp-card-price text-3xl font-extrabold text-sorkhab-500 leading-none"><?php echo esc_html( number_format( $price, 2 ) ); ?></span>
                                            <span class="block text-xs text-gray-400 mt-1"><bdi><?php esc_html_e( '/ month', 'arvan-reseller-plugin' ); ?></bdi></span>
                                        </div>
                                        <ul class="list-none p-0 m-0 mb-4 flex-1 space-y-1.5">
                                            <li class="flex items-center gap-2 text-sm text-gray-700">
                                                <span class="text-green-500 font-bold">✔</span>
                                                <?php printf( esc_html__( '%d vCPU', 'arvan-reseller-plugin' ), $p['vcpus'] ); ?>
                                            </li>
                                            <li class="flex items-center gap-2 text-sm text-gray-700">
                                                <span class="text-green-500 font-bold">✔</span>
                                                <?php printf( esc_html__( '%d GB RAM', 'arvan-reseller-plugin' ), $p['ram_gb'] ); ?>
                                            </li>
                                            <li class="flex items-center gap-2 text-sm text-gray-700">
                                                <span class="text-green-500 font-bold">✔</span>
                                                <?php printf( esc_html__( '%d GB SSD', 'arvan-reseller-plugin' ), $p['disk_gb'] ); ?>
                                            </li>
                                            <li class="flex items-center gap-2 text-xs text-gray-400 pt-1">
                                                <?php echo esc_html( $p['description'] ); ?>
                                            </li>
                                        </ul>
                                        <a href="<?php echo esc_url( add_query_arg( 'arp_product', $p['slug'] ) ); ?>"
                                           class="arp-btn-primary block w-full text-center h-10 px-4 py-[10px] bg-sorkhab-500 hover:bg-sorkhab-600 active:bg-sorkhab-700 text-white font-semibold text-sm leading-5 rounded-xl shadow-sm hover:shadow-btn transition-all no-underline">
                                            <?php esc_html_e( 'Order Now', 'arvan-reseller-plugin' ); ?>
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /* =================================================================
     * [arvan_order] — Order form + provisioning
     * ================================================================*/
    public static function shortcode_order(): string {
        $login = self::require_login( __( 'place an order', 'arvan-reseller-plugin' ) );
        if ( '' !== $login ) {
            return $login;
        }
        $user_id = get_current_user_id();
        $slug    = sanitize_text_field( wp_unslash( $_GET['arp_product'] ?? '' ) );
        $product = $slug ? self::find_product( $slug ) : null;
        $flash   = self::process_order( $user_id, $product ? $product : array() );
        $dir     = is_rtl() ? 'rtl' : 'ltr';

        if ( null === $product ) {
            return '<div class="arp-card-wrap arp-wrap arp-sorkhab-container font-sorkhab ' . esc_attr( $dir ) . ' max-w-xl mx-auto"><div class="bg-white border border-gray-200 rounded-card p-6 text-center">'
                . '<p class="text-gray-500 text-sm">' . esc_html__( 'Invalid product. Please choose from the', 'arvan-reseller-plugin' )
                . ' <a href="' . esc_url( remove_query_arg( 'arp_product' ) ) . '" class="text-sorkhab-500 hover:underline font-semibold">' . esc_html__( 'product list', 'arvan-reseller-plugin' ) . '</a>.</p></div></div>';
        }

        $price      = self::reseller_price( $product['base_price'] );
        $balance    = Arvan_Reseller_Wallet::get_balance( $user_id );
        $balance_f  = $balance !== null ? (float) $balance : 0.0;
        $can_afford = $balance_f >= $price;

        ob_start();
        ?>
        <div class="arp-card-wrap arp-wrap arp-sorkhab-container font-sorkhab <?php echo esc_attr( $dir ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
            <div class="max-w-2xl mx-auto">
                <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                    <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-6 py-5 flex items-center gap-3">
                        <span class="text-2xl">🛒</span>
                        <h3 class="text-white text-lg font-bold m-0"><?php esc_html_e( 'Order:', 'arvan-reseller-plugin' ); ?> <?php echo esc_html( $product['name'] ); ?></h3>
                    </div>
                    <div class="arp-card-body p-6">
                        <?php if ( $flash ) : ?>
                            <div class="mb-4 px-4 py-3 rounded-btn text-sm font-medium <?php echo 'success' === $flash['type'] ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200'; ?>">
                                <?php echo esc_html( $flash['message'] ); ?>
                            </div>
                        <?php endif; ?>

                        <div class="space-y-3 mb-5">
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Plan', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm font-bold text-dark-800"><?php echo esc_html( $product['name'] ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Specifications', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-xs text-gray-600 text-right max-w-[60%]"><?php echo esc_html( $product['description'] ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Arvan Base Price', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm text-gray-600">$<?php echo esc_html( number_format( $product['base_price'], 2 ) ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Current Balance', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm text-gray-600">$<?php echo esc_html( number_format( $balance_f, 2 ) ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 bg-sorkhab-50 px-3 rounded-btn -mx-3">
                                <span class="text-sm font-bold text-dark-800"><?php esc_html_e( 'Final Price', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-lg font-extrabold text-sorkhab-500">$<?php echo esc_html( number_format( $price, 2 ) ); ?></span>
                            </div>
                        </div>

                        <?php if ( $can_afford ) : ?>
                            <form method="post" class="flex flex-col sm:flex-row gap-3">
                                <?php wp_nonce_field( 'arp_order_' . $user_id, 'arp_order_nonce' ); ?>
                                <input type="hidden" name="arp_order_product" value="<?php echo esc_attr( $slug ); ?>" />
                                <button type="submit" name="arp_order_submit" value="1"
                                        class="arp-btn-primary flex-1 h-10 px-4 py-[10px] bg-sorkhab-500 hover:bg-sorkhab-600 active:bg-sorkhab-700 text-white font-semibold text-sm leading-5 rounded-xl shadow-sm hover:shadow-btn transition-all cursor-pointer border-0">
                                    ✅ <?php printf( esc_html__( 'Confirm Purchase — %s', 'arvan-reseller-plugin' ), esc_html( '$' . number_format( $price, 2 ) ) ); ?>
                                </button>
                                <a href="<?php echo esc_url( remove_query_arg( 'arp_product' ) ); ?>"
                                   class="h-10 px-4 py-[10px] border border-gray-200 rounded-xl text-sm text-gray-700 font-medium leading-5 hover:bg-gray-50 active:bg-gray-100 transition no-underline flex items-center justify-center gap-2 bg-white">
                                    <?php esc_html_e( 'Cancel', 'arvan-reseller-plugin' ); ?>
                                </a>
                            </form>
                        <?php else : ?>
                            <div class="px-4 py-3 rounded-btn text-sm bg-red-50 text-red-800 border border-red-200">
                                ⚠️ <?php printf( esc_html__( 'Insufficient balance. You need %1$s but only have %2$s.', 'arvan-reseller-plugin' ), esc_html( '$' . number_format( $price, 2 ) ), esc_html( '$' . number_format( $balance_f, 2 ) ) ); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /* =================================================================
     * [arvan_my_services] — Responsive paginated table
     * ================================================================*/
    public static function shortcode_my_services(): string {
        $login = self::require_login( __( 'view your services', 'arvan-reseller-plugin' ) );
        if ( '' !== $login ) {
            return $login;
        }
        $user_id        = get_current_user_id();
        $page           = max( 1, isset( $_GET['arp_page'] ) ? (int) $_GET['arp_page'] : 1 );
        $per_page       = 10;
        $services       = Arvan_Reseller_Services::get_user_services( $user_id, $page, $per_page );
        $total_services = Arvan_Reseller_Services::count_user_services( $user_id );
        $pages          = max( 1, (int) ceil( $total_services / $per_page ) );
        $dir            = is_rtl() ? 'rtl' : 'ltr';
        $flash          = null;

        if ( ! empty( $_POST['arp_cancel_service'] ) ) {
            $flash = self::cancel_service( $user_id );
        }

        ob_start();
        ?>
        <div class="arp-card-wrap arp-wrap arp-sorkhab-container font-sorkhab <?php echo esc_attr( $dir ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
            <div class="w-full">
                <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                    <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-6 py-5 flex items-center gap-3">
                        <span class="text-2xl">📦</span>
                        <h3 class="text-white text-lg font-bold m-0"><?php esc_html_e( 'My Services', 'arvan-reseller-plugin' ); ?></h3>
                    </div>
                    <div class="arp-card-body p-6">
                        <?php if ( $flash ) : ?>
                            <div class="mb-4 px-4 py-3 rounded-btn text-sm font-medium <?php echo 'success' === $flash['type'] ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200'; ?>">
                                <?php echo esc_html( $flash['message'] ); ?>
                            </div>
                        <?php endif; ?>

                        <!-- Cancel confirmation modal -->
                        <div id="arp-cancel-modal" class="fixed inset-0 z-50" style="display:none;align-items:center;justify-content:center;background:rgba(15,23,42,.55);" role="dialog" aria-modal="true">
                            <div class="bg-white rounded-card shadow-card-lg max-w-md w-full p-6 mx-4">
                                <h4 class="text-lg font-bold text-dark-800 m-0 mb-1">🗑 <?php esc_html_e( 'Cancel Service', 'arvan-reseller-plugin' ); ?></h4>
                                <p class="text-sm text-gray-500 mb-4"><?php esc_html_e( 'This service will be terminated and any unused time refunded to your wallet. This cannot be undone.', 'arvan-reseller-plugin' ); ?></p>
                                <div class="space-y-2 mb-5 text-sm">
                                    <div class="flex justify-between items-center border-b border-gray-100 py-2">
                                        <span class="text-gray-500"><?php esc_html_e( 'Product', 'arvan-reseller-plugin' ); ?></span>
                                        <span class="font-semibold text-dark-800" id="arp-cancel-type"></span>
                                    </div>
                                    <div class="flex justify-between items-center border-b border-gray-100 py-2">
                                        <span class="text-gray-500"><?php esc_html_e( 'Resource', 'arvan-reseller-plugin' ); ?></span>
                                        <code class="text-xs bg-gray-100 px-2 py-0.5 rounded text-gray-700" id="arp-cancel-resource"></code>
                                    </div>
                                    <div class="flex justify-between items-center border-b border-gray-100 py-2">
                                        <span class="text-gray-500"><?php esc_html_e( 'Created', 'arvan-reseller-plugin' ); ?></span>
                                        <span class="font-semibold text-dark-800" id="arp-cancel-created"></span>
                                    </div>
                                </div>
                                <div class="flex gap-3">
                                    <button type="button" id="arp-cancel-confirm" class="flex-1 h-10 px-4 rounded-xl bg-red-600 hover:bg-red-700 text-white font-semibold text-sm cursor-pointer border-0">🗑 <?php esc_html_e( 'Confirm Cancel', 'arvan-reseller-plugin' ); ?></button>
                                    <button type="button" id="arp-cancel-close" class="flex-1 h-10 px-4 rounded-xl border border-gray-200 text-sm text-gray-700 font-medium hover:bg-gray-50 cursor-pointer bg-white"><?php esc_html_e( 'Close', 'arvan-reseller-plugin' ); ?></button>
                                </div>
                            </div>
                        </div>

                        <script>
                        (function(){
                            var modal = document.getElementById('arp-cancel-modal');
                            if (!modal) return;
                            var pendingForm = null;
                            function openModal(btn){
                                pendingForm = document.getElementById(btn.getAttribute('data-form'));
                                function set(id, v){ var el = modal.querySelector('#' + id); if (el) el.textContent = v; }
                                set('arp-cancel-type', btn.getAttribute('data-type'));
                                set('arp-cancel-resource', btn.getAttribute('data-resource'));
                                set('arp-cancel-created', btn.getAttribute('data-created'));
                                modal.style.display = 'flex';
                            }
                            function closeModal(){ modal.style.display = 'none'; pendingForm = null; }
                            var opens = document.querySelectorAll('.arp-cancel-open');
                            for (var i = 0; i < opens.length; i++) {
                                opens[i].addEventListener('click', function(){ openModal(this); });
                            }
                            var confirmBtn = modal.querySelector('#arp-cancel-confirm');
                            if (confirmBtn) confirmBtn.addEventListener('click', function(){ if (pendingForm) pendingForm.submit(); });
                            var closeBtn = modal.querySelector('#arp-cancel-close');
                            if (closeBtn) closeBtn.addEventListener('click', closeModal);
                            modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });

                            // Per-service usage log (ریزمصرف) toggle.
                            var usageButtons = document.querySelectorAll('.arp-usage-open');
                            for (var j = 0; j < usageButtons.length; j++) {
                                usageButtons[j].addEventListener('click', function(){
                                    var row = document.getElementById('arp-usage-' + this.getAttribute('data-usage-id'));
                                    if (!row) return;
                                    var isOpen = row.style.display !== 'none';
                                    row.style.display = isOpen ? 'none' : '';
                                    this.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
                                });
                            }
                        })();
                        </script>

                        <?php if ( empty( $services ) ) : ?>
                            <div class="text-center py-12">
                                <p class="text-4xl mb-3">📭</p>
                                <p class="text-gray-400 text-sm"><?php esc_html_e( 'You don\'t have any active services yet.', 'arvan-reseller-plugin' ); ?></p>
                            </div>
                        <?php else : ?>
                            <div class="arp-table-wrap border border-gray-100 rounded-card overflow-hidden">
                                <table class="w-full text-sm">
                                    <thead>
                                        <tr class="bg-dark-800 text-white">
                                            <th class="px-4 py-3 text-right font-semibold"><?php esc_html_e( 'ID', 'arvan-reseller-plugin' ); ?></th>
                                            <th class="px-4 py-3 text-right font-semibold"><?php esc_html_e( 'Resource ID', 'arvan-reseller-plugin' ); ?></th>
                                            <th class="px-4 py-3 text-right font-semibold"><?php esc_html_e( 'Product', 'arvan-reseller-plugin' ); ?></th>
                                            <th class="px-4 py-3 text-right font-semibold"><?php esc_html_e( 'Status', 'arvan-reseller-plugin' ); ?></th>
                                            <th class="px-4 py-3 text-right font-semibold"><?php esc_html_e( 'Created', 'arvan-reseller-plugin' ); ?></th>
                                            <th class="px-4 py-3 text-right font-semibold"><?php esc_html_e( 'Actions', 'arvan-reseller-plugin' ); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $services as $i => $svc ) : ?>
                                            <tr class="<?php echo $i % 2 === 0 ? 'bg-white' : 'bg-gray-50/50'; ?> hover:bg-sorkhab-50/50 transition">
                                                <td class="px-4 py-3 border-b border-gray-100 text-gray-600"><?php echo esc_html( $svc->id ); ?></td>
                                                <td class="px-4 py-3 border-b border-gray-100">
                                                    <code class="text-xs bg-gray-100 px-2 py-0.5 rounded text-gray-700"><?php echo esc_html( $svc->resource_id ); ?></code>
                                                </td>
                                                <td class="px-4 py-3 border-b border-gray-100 font-medium text-dark-800"><?php echo esc_html( $svc->product_type ); ?></td>
                                                <td class="px-4 py-3 border-b border-gray-100">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold
                                                        <?php
                                                        switch ( $svc->status ) {
                                                            case 'active':    echo 'bg-green-100 text-green-700'; break;
                                                            case 'pending':   echo 'bg-yellow-100 text-yellow-700'; break;
                                                            case 'suspended': echo 'bg-red-100 text-red-700'; break;
                                                            default:          echo 'bg-gray-100 text-gray-600'; break;
                                                        }
                                                        ?>">
                                                        <?php echo esc_html( ucfirst( $svc->status ) ); ?>
                                                    </span>
                                                </td>
                                                <td class="px-4 py-3 border-b border-gray-100 text-gray-500 whitespace-nowrap"><?php echo esc_html( $svc->created_at ); ?></td>
                                                <td class="px-4 py-3 border-b border-gray-100">
                                                    <div class="flex gap-2 items-center">
                                                        <button type="button"
                                                                class="arp-usage-open inline-flex items-center gap-1 px-3 h-8 text-xs font-semibold rounded-btn border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100 transition cursor-pointer"
                                                                data-usage-id="<?php echo esc_attr( $svc->id ); ?>"
                                                                aria-expanded="false">
                                                            📊 <?php esc_html_e( 'Usage', 'arvan-reseller-plugin' ); ?>
                                                        </button>
                                                        <?php if ( in_array( $svc->status, array( 'active', 'pending', 'deactive' ), true ) ) : ?>
                                                            <form method="post" id="arp-cancel-form-<?php echo esc_attr( $svc->id ); ?>" style="display:none;">
                                                                <?php wp_nonce_field( 'arp_cancel_' . $user_id, 'arp_service_nonce' ); ?>
                                                                <input type="hidden" name="arp_cancel_service" value="1" />
                                                                <input type="hidden" name="arp_service_id" value="<?php echo esc_attr( $svc->id ); ?>" />
                                                            </form>
                                                            <button type="button"
                                                                    class="arp-cancel-open inline-flex items-center gap-1 px-3 h-8 text-xs font-semibold rounded-btn border border-red-200 bg-red-50 text-red-700 hover:bg-red-100 transition cursor-pointer"
                                                                    data-form="arp-cancel-form-<?php echo esc_attr( $svc->id ); ?>"
                                                                    data-type="<?php echo esc_attr( $svc->product_type ); ?>"
                                                                    data-resource="<?php echo esc_attr( $svc->resource_id ); ?>"
                                                                    data-created="<?php echo esc_attr( $svc->created_at ); ?>">
                                                                🗑 <?php esc_html_e( 'Cancel', 'arvan-reseller-plugin' ); ?>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php
                                            $usage_logs  = Arvan_Reseller_Services::get_usage_logs( (int) $svc->id, $user_id, 1, 720 ); // up to 30 days
                                            $usage_total = 0.0;
                                            $usage_daily = array(); // 'Y-m-d' => sum
                                            foreach ( $usage_logs as $usage_log ) {
                                                $usage_total += (float) $usage_log->amount_deducted;
                                                $usage_day = substr( (string) $usage_log->timestamp, 0, 10 );
                                                $usage_daily[ $usage_day ] = ( $usage_daily[ $usage_day ] ?? 0 ) + (float) $usage_log->amount_deducted;
                                            }
                                            $usage_table_rows = array_slice( $usage_logs, 0, 50 );
                                            $usage_max_day    = $usage_daily ? max( $usage_daily ) : 0.0;
                                            ?>
                                            <tr class="bg-gray-50/50" id="arp-usage-<?php echo esc_attr( $svc->id ); ?>" style="display:none;">
                                                <td colspan="6" class="px-4 py-3 border-b border-gray-100">
                                                    <div class="bg-white rounded-card border border-gray-200 overflow-hidden">
                                                        <div class="px-4 py-2.5 bg-dark-800 flex items-center justify-between gap-2">
                                                            <span class="text-white text-sm font-bold">📊 <?php esc_html_e( 'Usage log', 'arvan-reseller-plugin' ); ?></span>
                                                            <span class="text-xs text-gray-300">
                                                                <?php
                                                                printf(
                                                                    /* translators: 1: total amount, 2: record count */
                                    esc_html__( 'Total: %1$s · %2$d record(s)', 'arvan-reseller-plugin' ),
                                    '$' . number_format( $usage_total, 4 ),
                                    count( $usage_logs )
                                );
                                                                ?>
                                                            </span>
                                                        </div>
                                                        <?php if ( empty( $usage_logs ) ) : ?>
                                                            <p class="text-sm text-gray-400 px-4 py-6 text-center m-0"><?php esc_html_e( 'No usage records yet — the hourly billing cron will record consumption here.', 'arvan-reseller-plugin' ); ?></p>
                                                        <?php else : ?>
                                                            <div class="arp-usage-chart" style="display:flex;align-items:flex-end;gap:3px;height:78px;padding:12px 14px;background:#f8fafc;border-bottom:1px solid #e5e7eb;overflow-x:auto;" title="<?php esc_attr_e( 'Daily consumption (last 30 days)', 'arvan-reseller-plugin' ); ?>">
                                                                <?php foreach ( $usage_daily as $usage_day => $usage_sum ) :
                                                                    $usage_bar_h = $usage_max_day > 0 ? max( 4, (int) round( $usage_sum / $usage_max_day * 56 ) ) : 4;
                                                                ?>
                                                                    <div style="flex:1 1 0;min-width:14px;display:flex;flex-direction:column;align-items:center;gap:2px;" title="<?php echo esc_attr( $usage_day . ' — $' . number_format( $usage_sum, 2 ) ); ?>">
                                                                        <div style="width:100%;max-width:22px;height:<?php echo (int) $usage_bar_h; ?>px;background:var(--arp-primary-500,#0066ff);border-radius:3px 3px 0 0;"></div>
                                                                        <span style="font-size:9px;line-height:1;color:#9ca3af;"><?php echo esc_html( substr( (string) $usage_day, 5 ) ); ?></span>
                                                                    </div>
                                                                <?php endforeach; ?>
                                                            </div>
                                                            <div class="arp-table-wrap overflow-x-auto">
                                                                <table class="w-full text-xs">
                                                                    <thead>
                                                                        <tr class="bg-gray-100 text-gray-600">
                                                                            <th class="px-4 py-2 text-right font-semibold"><?php esc_html_e( 'Time', 'arvan-reseller-plugin' ); ?></th>
                                                                            <th class="px-4 py-2 text-right font-semibold"><?php esc_html_e( 'Deducted', 'arvan-reseller-plugin' ); ?></th>
                                                                            <th class="px-4 py-2 text-right font-semibold"><?php esc_html_e( 'Hourly rate', 'arvan-reseller-plugin' ); ?></th>
                                                                            <th class="px-4 py-2 text-right font-semibold"><?php esc_html_e( 'Monthly price', 'arvan-reseller-plugin' ); ?></th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <?php foreach ( $usage_table_rows as $usage_log ) :
                                                                            $usage_meta = json_decode( (string) $usage_log->usage_data, true );
                                                                            $hourly     = is_array( $usage_meta ) && isset( $usage_meta['hourly_rate'] ) ? (float) $usage_meta['hourly_rate'] : null;
                                                                            $monthly    = is_array( $usage_meta ) && isset( $usage_meta['monthly_price'] ) ? (float) $usage_meta['monthly_price'] : null;
                                                                        ?>
                                                                            <tr class="border-t border-gray-100">
                                                                                <td class="px-4 py-2 text-gray-500 whitespace-nowrap"><?php echo esc_html( $usage_log->timestamp ); ?></td>
                                                                                <td class="px-4 py-2 font-semibold text-dark-800"><?php echo esc_html( '$' . number_format( (float) $usage_log->amount_deducted, 4 ) ); ?></td>
                                                                                <td class="px-4 py-2 text-gray-600"><?php echo null !== $hourly ? esc_html( '$' . number_format( $hourly, 6 ) ) : '—'; ?></td>
                                                                                <td class="px-4 py-2 text-gray-600"><?php echo null !== $monthly ? esc_html( '$' . number_format( $monthly, 2 ) ) : '—'; ?></td>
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
                            <?php if ( $pages > 1 ) :
                                $services_page_url = self::my_services_url();
                            ?>
                                <div class="arp-pagination" style="display:flex;align-items:center;justify-content:center;gap:6px;margin-top:16px;flex-wrap:wrap;">
                                    <?php if ( $page > 1 ) : ?>
                                        <a href="<?php echo esc_url( add_query_arg( 'arp_page', $page - 1, $services_page_url ) ); ?>" class="h-8 px-3 inline-flex items-center rounded-lg border border-gray-200 bg-white text-xs text-gray-600 font-medium hover:bg-gray-50 no-underline">→ <?php esc_html_e( 'Prev', 'arvan-reseller-plugin' ); ?></a>
                                    <?php endif; ?>
                                    <?php for ( $p = 1; $p <= $pages; $p++ ) : ?>
                                        <a href="<?php echo esc_url( add_query_arg( 'arp_page', $p, $services_page_url ) ); ?>" class="h-8 px-3 inline-flex items-center rounded-lg border text-xs font-semibold no-underline <?php echo $p === $page ? 'bg-sorkhab-500 text-white border-sorkhab-500' : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'; ?>"><?php echo esc_html( $p ); ?></a>
                                    <?php endfor; ?>
                                    <?php if ( $page < $pages ) : ?>
                                        <a href="<?php echo esc_url( add_query_arg( 'arp_page', $page + 1, $services_page_url ) ); ?>" class="h-8 px-3 inline-flex items-center rounded-lg border border-gray-200 bg-white text-xs text-gray-600 font-medium hover:bg-gray-50 no-underline"><?php esc_html_e( 'Next', 'arvan-reseller-plugin' ); ?> ←</a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /* =================================================================
     * [arvan_cdn] — CDN pricing cards
     * ================================================================*/
    public static function shortcode_cdn(): string {
        $login = self::require_login( __( 'order CDN services', 'arvan-reseller-plugin' ) );
        if ( '' !== $login ) {
            return $login;
        }
        $user_id   = get_current_user_id();
        $catalogue = self::get_cdn_plans();
        $selected  = sanitize_text_field( wp_unslash( $_GET['arp_cdn'] ?? '' ) );
        $flash     = null;
        $dir       = is_rtl() ? 'rtl' : 'ltr';

        if ( ! empty( $_POST['arp_cdn_order'] ) ) {
            $flash = self::handle_cdn_order( $user_id );
        }

        ob_start();

        // Live configurator: the ?arp_cdn= parameter now preselects a plan
        // (kept in the URL via history.pushState so a refresh preserves it).
        self::render_cdn_pricing( $user_id, $catalogue, $flash, $selected );

        return ob_get_clean();
    }

    private static function render_cdn_pricing( int $user_id, array $catalogue, ?array $flash, string $initial = '' ): void {
        $dir        = is_rtl() ? 'rtl' : 'ltr';
        $balance    = Arvan_Reseller_Wallet::get_balance( $user_id );
        $balance_f  = $balance !== null ? (float) $balance : 0.0;
        $default    = ( '' !== $initial ? ( self::find_product( $initial, $catalogue ) ?? ( $catalogue[0] ?? null ) ) : ( $catalogue[0] ?? null ) );
        $def_price  = $default ? self::reseller_price( $default['base_price'] ) : 0.0;
        $def_afford = $balance_f >= $def_price;
        ?>
        <div class="arp-card-wrap arp-wrap arp-sorkhab-container font-sorkhab <?php echo esc_attr( $dir ); ?>" dir="<?php echo esc_attr( $dir ); ?>" id="arp-cdn-configurator">
            <div class="w-full space-y-5">
                <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                    <div class="sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-6 py-5">
                        <h3 class="text-white text-lg font-bold m-0 flex items-center gap-2">
                            <span class="text-2xl">🌐</span> <?php esc_html_e( 'CDN Plans', 'arvan-reseller-plugin' ); ?>
                        </h3>
                    </div>
                    <div class="arp-card-body p-6">
                        <?php if ( $flash ) : ?>
                            <div class="mb-4 px-4 py-3 rounded-btn text-sm font-medium <?php echo 'success' === $flash['type'] ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200'; ?>">
                                <?php echo esc_html( $flash['message'] ); ?>
                            </div>
                        <?php endif; ?>
                        <div class="arp-sorkhab-grid grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                            <?php foreach ( $catalogue as $i => $plan ) :
                                $price  = self::reseller_price( $plan['base_price'] );
                                $active = ( null !== $default && $plan['slug'] === $default['slug'] );
                            ?>
                                <label data-slug="<?php echo esc_attr( $plan['slug'] ); ?>"
                                       data-name="<?php echo esc_attr( $plan['name'] ); ?>"
                                       data-bandwidth="<?php printf( esc_attr__( '%d GB', 'arvan-reseller-plugin' ), $plan['bandwidth_gb'] ); ?>"
                                       data-price="<?php echo esc_attr( number_format( $price, 2 ) ); ?>"
                                       class="arp-card sorkhab-card bg-white border-2 <?php echo $active ? 'border-sorkhab-500 bg-sorkhab-50 shadow-glow' : 'border-gray-200 bg-white hover:border-sorkhab-300 hover:bg-sorkhab-50/50'; ?> rounded-card shadow-card flex flex-col overflow-hidden hover:shadow-card-lg hover:-translate-y-0.5 transition-all duration-300 cursor-pointer">
                                    <input type="radio" name="arp_cdn_select" value="<?php echo esc_attr( $plan['slug'] ); ?>" <?php checked( $active, true ); ?> class="hidden" />
                                    <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-5 py-4 text-center">
                                        <h4 class="text-white text-base font-bold m-0 mb-1"><?php echo esc_html( $plan['name'] ); ?></h4>
                                        <span class="inline-block bg-sorkhab-500 text-white text-[10px] font-semibold px-2.5 py-0.5 rounded-full"><?php esc_html_e( 'CDN', 'arvan-reseller-plugin' ); ?></span>
                                    </div>
                                    <div class="arp-card-body sorkhab-card-body p-5 flex flex-col flex-1">
                                        <div class="text-center mb-4 pb-4 border-b border-gray-100">
                                            <span class="text-gray-400 text-sm font-semibold">$</span><span class="arp-card-price text-3xl font-extrabold text-sorkhab-500 leading-none"><?php echo esc_html( number_format( $price, 2 ) ); ?></span>
                                            <span class="block text-xs text-gray-400 mt-1"><bdi><?php esc_html_e( '/ month', 'arvan-reseller-plugin' ); ?></bdi></span>
                                        </div>
                                        <ul class="list-none p-0 m-0 mb-4 flex-1 space-y-1.5">
                                            <li class="flex items-center gap-2 text-sm text-gray-700">
                                                <span class="text-green-500 font-bold">✔</span>
                                                <?php printf( esc_html__( '%d GB Bandwidth', 'arvan-reseller-plugin' ), $plan['bandwidth_gb'] ); ?>
                                            </li>
                                            <li class="flex items-center gap-2 text-sm text-gray-700">
                                                <span class="text-green-500 font-bold">✔</span> <?php esc_html_e( 'SSL Included', 'arvan-reseller-plugin' ); ?>
                                            </li>
                                            <li class="flex items-center gap-2 text-sm text-gray-700">
                                                <span class="text-green-500 font-bold">✔</span> <?php esc_html_e( 'Standard Caching', 'arvan-reseller-plugin' ); ?>
                                            </li>
                                            <li class="flex items-center gap-2 text-xs text-gray-400 pt-1">
                                                <?php echo esc_html( $plan['description'] ); ?>
                                            </li>
                                        </ul>
                                        <span class="arp-btn-primary block w-full text-center h-10 px-4 py-[10px] bg-sorkhab-500 hover:bg-sorkhab-600 active:bg-sorkhab-700 text-white font-semibold text-sm leading-5 rounded-xl shadow-sm hover:shadow-btn transition-all">
                                            <?php esc_html_e( 'Select', 'arvan-reseller-plugin' ); ?>
                                        </span>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Live order panel -->
                <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                    <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-sorkhab-500 to-sorkhab-600 px-5 py-4 flex items-center gap-3">
                        <span class="text-xl">📋</span>
                        <h4 class="text-white font-bold text-base m-0"><?php esc_html_e( 'Order Summary', 'arvan-reseller-plugin' ); ?></h4>
                    </div>
                    <div class="arp-card-body sorkhab-card-body p-5">
                        <div class="space-y-2 mb-4">
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Plan', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm font-semibold text-dark-800" id="arp-cdn-sum-name"><?php echo esc_html( $default ? $default['name'] : '' ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Bandwidth', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm font-semibold text-dark-800" id="arp-cdn-sum-bandwidth"><?php if ( $default ) { printf( esc_html__( '%d GB', 'arvan-reseller-plugin' ), $default['bandwidth_gb'] ); } ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Current Balance', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm text-gray-600">$<?php echo esc_html( number_format( $balance_f, 2 ) ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 bg-sorkhab-50 px-3 rounded-btn -mx-3">
                                <span class="text-sm font-bold text-dark-800"><?php esc_html_e( 'Final Price', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-lg font-extrabold text-sorkhab-500" id="arp-cdn-sum-price">$<?php echo esc_html( number_format( $def_price, 2 ) ); ?>/mo</span>
                            </div>
                        </div>

                        <div id="arp-cdn-action">
                            <form method="post" id="arp-cdn-confirm" class="flex flex-col gap-3" style="<?php echo $def_afford ? '' : 'display:none;'; ?>">
                                <?php wp_nonce_field( 'arp_order_' . $user_id, 'arp_order_nonce' ); ?>
                                <input type="hidden" name="arp_cdn_order" value="1" />
                                <input type="hidden" name="arp_cdn_plan" id="arp-cdn-h-plan" value="<?php echo esc_attr( $default ? $default['slug'] : '' ); ?>" />
                                <label class="block">
                                    <span class="text-sm font-semibold text-dark-800 mb-1 block"><?php esc_html_e( 'Your Domain', 'arvan-reseller-plugin' ); ?></span>
                                    <input type="text" name="arp_cdn_domain" required dir="ltr" placeholder="cdn.example.com"
                                           class="w-full h-10 px-3 border border-gray-200 rounded-xl text-sm" />
                                    <span class="text-xs text-gray-400 mt-1 block"><?php esc_html_e( 'The domain you want to accelerate with CDN.', 'arvan-reseller-plugin' ); ?></span>
                                    <div id="arp-cdn-domain-error" class="text-xs text-red-600 mt-1" style="display:none;"><?php esc_html_e( 'Please enter a valid domain name (e.g. cdn.example.com).', 'arvan-reseller-plugin' ); ?></div>
                                </label>
                                <button type="submit" id="arp-cdn-submit" class="arp-btn-primary flex-1 h-10 px-4 py-[10px] bg-sorkhab-500 hover:bg-sorkhab-600 active:bg-sorkhab-700 text-white font-semibold text-sm leading-5 rounded-xl shadow-sm hover:shadow-btn transition-all cursor-pointer border-0">
                                    ✅ <?php printf( esc_html__( 'Confirm Purchase — %s', 'arvan-reseller-plugin' ), '<span id="arp-cdn-confirm-price">' . esc_html( '$' . number_format( $def_price, 2 ) ) . '</span>' ); ?>
                                </button>
                            </form>
                            <div id="arp-cdn-insufficient" class="px-4 py-3 rounded-btn text-sm bg-red-50 text-red-800 border border-red-200" style="<?php echo $def_afford ? 'display:none;' : ''; ?>">
                                ⚠️ <?php printf( esc_html__( 'Insufficient balance. You need %1$s but only have %2$s.', 'arvan-reseller-plugin' ), '<span id="arp-cdn-need">' . esc_html( '$' . number_format( $def_price, 2 ) ) . '</span>', esc_html( '$' . number_format( $balance_f, 2 ) ) ); ?>
                            </div>
                        </div>

                        <script>
                        (function(){
                            var root = document.getElementById('arp-cdn-configurator');
                            if (!root) return;
                            var balance = <?php echo (float) $balance_f; ?>;

                            function fmt(n) { return '$' + n.toFixed(2); }
                            function setText(id, text) { var el = root.querySelector('#' + id); if (el) el.textContent = text; }

                            function update() {
                                var input = root.querySelector('input[name="arp_cdn_select"]:checked');
                                if (!input) return;
                                var card = input.closest('label');
                                var cards = root.querySelectorAll('label[data-slug]');
                                for (var i = 0; i < cards.length; i++) {
                                    cards[i].classList.remove('border-sorkhab-500', 'bg-sorkhab-50', 'shadow-glow');
                                    cards[i].classList.add('border-gray-200');
                                }
                                card.classList.remove('border-gray-200');
                                card.classList.add('border-sorkhab-500', 'bg-sorkhab-50', 'shadow-glow');

                                var price = parseFloat(card.getAttribute('data-price')) || 0;
                                setText('arp-cdn-sum-name', card.getAttribute('data-name'));
                                setText('arp-cdn-sum-bandwidth', card.getAttribute('data-bandwidth'));
                                setText('arp-cdn-sum-price', fmt(price) + '/mo');
                                setText('arp-cdn-confirm-price', fmt(price));
                                setText('arp-cdn-need', fmt(price));

                                var hid = root.querySelector('#arp-cdn-h-plan');
                                if (hid) hid.value = input.value;

                                var form = root.querySelector('#arp-cdn-confirm');
                                var ins  = root.querySelector('#arp-cdn-insufficient');
                                var canAfford = balance >= price;
                                if (form) form.style.display = canAfford ? '' : 'none';
                                if (ins) ins.style.display = canAfford ? 'none' : '';
                            }

                            var radios = root.querySelectorAll('input[name="arp_cdn_select"]');
                            for (var i = 0; i < radios.length; i++) {
                                radios[i].addEventListener('change', function () {
                                    update();
                                    // Keep the chosen plan in the URL so a refresh preserves it.
                                    var u = new URL(window.location.href);
                                    u.searchParams.set('arp_cdn', this.value);
                                    history.pushState(null, '', u.toString());
                                });
                            }
                            update();

                            // Live domain validation (mirrors server-side sanitize_domain()).
                            var domainInput = root.querySelector('input[name="arp_cdn_domain"]');
                            var domainError = root.querySelector('#arp-cdn-domain-error');
                            var submitBtn   = root.querySelector('#arp-cdn-submit');

                            function cleanHost(v) {
                                v = (v || '').trim();
                                if (!v) return '';
                                try {
                                    var u = new URL(v.indexOf('://') === -1 ? 'https://' + v : v);
                                    v = u.hostname;
                                } catch (e) { return ''; }
                                return v.replace(/\.$/, '').toLowerCase();
                            }
                            function validateDomain() {
                                var h = cleanHost(domainInput ? domainInput.value : '');
                                var ok = /^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/.test(h);
                                if (domainError) domainError.style.display = ok ? 'none' : '';
                                if (submitBtn) submitBtn.disabled = !ok;
                                return ok;
                            }
                            if (domainInput) {
                                domainInput.addEventListener('input', validateDomain);
                                domainInput.addEventListener('change', validateDomain);
                                if (submitBtn && domainInput.form) {
                                    domainInput.form.addEventListener('submit', function (e) {
                                        if (!validateDomain()) { e.preventDefault(); domainInput.focus(); }
                                    });
                                }
                            }
                            validateDomain();
                        })();
                        </script>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private static function render_cdn_order( int $user_id, array $plan ): void {
        $price      = self::reseller_price( $plan['base_price'] );
        $balance    = Arvan_Reseller_Wallet::get_balance( $user_id );
        $balance_f  = $balance !== null ? (float) $balance : 0.0;
        $can_afford = $balance_f >= $price;
        $dir        = is_rtl() ? 'rtl' : 'ltr';
        ?>
        <div class="arp-card-wrap arp-wrap arp-sorkhab-container font-sorkhab <?php echo esc_attr( $dir ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
            <div class="max-w-2xl mx-auto">
                <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                    <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-6 py-5 flex items-center gap-3">
                        <span class="text-2xl">🌐</span>
                        <h3 class="text-white text-lg font-bold m-0"><?php esc_html_e( 'Order:', 'arvan-reseller-plugin' ); ?> <?php echo esc_html( $plan['name'] ); ?></h3>
                    </div>
                    <div class="arp-card-body p-6">
                        <div class="space-y-3 mb-5">
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Plan', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm font-bold text-dark-800"><?php echo esc_html( $plan['name'] ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Bandwidth', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm text-gray-600"><?php printf( esc_html__( '%d GB/month', 'arvan-reseller-plugin' ), $plan['bandwidth_gb'] ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Current Balance', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm text-gray-600">$<?php echo esc_html( number_format( $balance_f, 2 ) ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 bg-sorkhab-50 px-3 rounded-btn -mx-3">
                                <span class="text-sm font-bold text-dark-800"><?php esc_html_e( 'Final Price', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-lg font-extrabold text-sorkhab-500">$<?php echo esc_html( number_format( $price, 2 ) ); ?>/mo</span>
                            </div>
                        </div>
                        <?php if ( $can_afford ) : ?>
                            <form method="post" class="flex flex-col gap-3">
                                <?php wp_nonce_field( 'arp_order_' . $user_id, 'arp_order_nonce' ); ?>
                                <input type="hidden" name="arp_cdn_order" value="1" />
                                <input type="hidden" name="arp_cdn_plan" value="<?php echo esc_attr( $plan['slug'] ); ?>" />
                                <label class="block">
                                    <span class="text-sm font-semibold text-dark-800 mb-1 block"><?php esc_html_e( 'Your Domain', 'arvan-reseller-plugin' ); ?></span>
                                    <input type="text" name="arp_cdn_domain" required dir="ltr" placeholder="cdn.example.com"
                                           class="w-full h-10 px-3 border border-gray-200 rounded-xl text-sm" />
                                    <span class="text-xs text-gray-400 mt-1 block"><?php esc_html_e( 'The domain you want to accelerate with CDN.', 'arvan-reseller-plugin' ); ?></span>
                                </label>
                                <button type="submit" class="arp-btn-primary flex-1 h-10 px-4 py-[10px] bg-sorkhab-500 hover:bg-sorkhab-600 active:bg-sorkhab-700 text-white font-semibold text-sm leading-5 rounded-xl shadow-sm hover:shadow-btn transition-all cursor-pointer border-0">
                                    ✅ <?php printf( esc_html__( 'Confirm Purchase — %s', 'arvan-reseller-plugin' ), esc_html( '$' . number_format( $price, 2 ) ) ); ?>
                                </button>
                                <a href="<?php echo esc_url( remove_query_arg( 'arp_cdn' ) ); ?>" class="h-10 px-4 py-[10px] border border-gray-200 rounded-xl text-sm text-gray-700 font-medium leading-5 hover:bg-gray-50 active:bg-gray-100 transition no-underline flex items-center justify-center gap-2 bg-white">
                                    <?php esc_html_e( 'Cancel', 'arvan-reseller-plugin' ); ?>
                                </a>
                            </form>
                        <?php else : ?>
                            <div class="px-4 py-3 rounded-btn text-sm bg-red-50 text-red-800 border border-red-200">
                                ⚠️ <?php esc_html_e( 'Insufficient balance.', 'arvan-reseller-plugin' ); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private static function handle_cdn_order( int $user_id ): ?array {
        if ( empty( $_POST['arp_cdn_plan'] ) ) {
            return null;
        }
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['arp_order_nonce'] ?? '' ) ), 'arp_order_' . $user_id ) ) {
            return array( 'type' => 'error', 'message' => __( 'Security check failed.', 'arvan-reseller-plugin' ) );
        }
        $slug = sanitize_text_field( wp_unslash( $_POST['arp_cdn_plan'] ) );
        $plan = self::find_product( $slug, self::get_cdn_plans() );
        if ( ! $plan ) {
            return array( 'type' => 'error', 'message' => __( 'Invalid CDN plan.', 'arvan-reseller-plugin' ) );
        }

        // A real CDN service needs a real domain to attach to.
        $domain = Arvan_Reseller_Arvan_Api::sanitize_domain(
            sanitize_text_field( wp_unslash( $_POST['arp_cdn_domain'] ?? '' ) )
        );
        if ( '' === $domain ) {
            return array( 'type' => 'error', 'message' => __( 'Please enter a valid domain name (e.g. cdn.example.com).', 'arvan-reseller-plugin' ) );
        }

        $price = self::reseller_price( $plan['base_price'] );

        // Provision through the real Arvancloud API and store the REAL resource ID.
        $result = Arvan_Reseller_Services::provision_resource(
            $user_id,
            $plan['name'],
            'cdn',
            array(
                'domain'  => $domain,
                'plan_id' => $plan['plan_id'] ?? '',
            ),
            $price
        );

        if ( is_wp_error( $result ) ) {
            // Configuration hints (e.g. a missing API key) are admin-only —
            // end users see a generic "temporarily unavailable" notice.
            return array( 'type' => 'error', 'message' => Arvan_Reseller_Arvan_Api::user_error_message( $result ) );
        }

        return array( 'type' => 'success', 'message' => sprintf( __( 'CDN service provisioned! Resource ID: %s', 'arvan-reseller-plugin' ), $result['resource_id'] ) );
    }

    /* =================================================================
     * [arvan_object_storage] — Object Storage pricing cards
     * ================================================================*/
    public static function shortcode_object_storage(): string {
        $login = self::require_login( __( 'order object storage', 'arvan-reseller-plugin' ) );
        if ( '' !== $login ) {
            return $login;
        }
        $user_id   = get_current_user_id();
        $catalogue = self::get_storage_plans();
        $selected  = sanitize_text_field( wp_unslash( $_GET['arp_oss'] ?? '' ) );
        $flash     = null;
        $dir       = is_rtl() ? 'rtl' : 'ltr';

        if ( ! empty( $_POST['arp_oss_order'] ) ) {
            $flash = self::handle_oss_order( $user_id );
        }

        ob_start();

        // Live configurator: the ?arp_oss= parameter now preselects a plan
        // (kept in the URL via history.pushState so a refresh preserves it).
        self::render_oss_pricing( $user_id, $catalogue, $flash, $selected );

        return ob_get_clean();
    }

    private static function render_oss_pricing( int $user_id, array $catalogue, ?array $flash, string $initial = '' ): void {
        $dir        = is_rtl() ? 'rtl' : 'ltr';
        $balance    = Arvan_Reseller_Wallet::get_balance( $user_id );
        $balance_f  = $balance !== null ? (float) $balance : 0.0;
        $default    = ( '' !== $initial ? ( self::find_product( $initial, $catalogue ) ?? ( $catalogue[0] ?? null ) ) : ( $catalogue[0] ?? null ) );
        $def_price  = $default ? self::reseller_price( $default['base_price'] ) : 0.0;
        $def_afford = $balance_f >= $def_price;
        ?>
        <div class="arp-card-wrap arp-wrap arp-sorkhab-container font-sorkhab <?php echo esc_attr( $dir ); ?>" dir="<?php echo esc_attr( $dir ); ?>" id="arp-oss-configurator">
            <div class="w-full space-y-5">
                <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                    <div class="sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-6 py-5">
                        <h3 class="text-white text-lg font-bold m-0 flex items-center gap-2">
                            <span class="text-2xl">☁️</span> <?php esc_html_e( 'Object Storage Plans', 'arvan-reseller-plugin' ); ?>
                        </h3>
                    </div>
                    <div class="arp-card-body p-6">
                        <?php if ( $flash ) : ?>
                            <div class="mb-4 px-4 py-3 rounded-btn text-sm font-medium <?php echo 'success' === $flash['type'] ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200'; ?>">
                                <?php echo esc_html( $flash['message'] ); ?>
                            </div>
                        <?php endif; ?>
                        <div class="arp-sorkhab-grid grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5">
                            <?php foreach ( $catalogue as $i => $plan ) :
                                $price  = self::reseller_price( $plan['base_price'] );
                                $active = ( null !== $default && $plan['slug'] === $default['slug'] );
                            ?>
                                <label data-slug="<?php echo esc_attr( $plan['slug'] ); ?>"
                                       data-name="<?php echo esc_attr( $plan['name'] ); ?>"
                                       data-storage="<?php printf( esc_attr__( '%d GB', 'arvan-reseller-plugin' ), $plan['storage_gb'] ); ?>"
                                       data-price="<?php echo esc_attr( number_format( $price, 2 ) ); ?>"
                                       class="arp-card sorkhab-card bg-white border-2 <?php echo $active ? 'border-sorkhab-500 bg-sorkhab-50 shadow-glow' : 'border-gray-200 bg-white hover:border-sorkhab-300 hover:bg-sorkhab-50/50'; ?> rounded-card shadow-card flex flex-col overflow-hidden hover:shadow-card-lg hover:-translate-y-0.5 transition-all duration-300 cursor-pointer">
                                    <input type="radio" name="arp_oss_select" value="<?php echo esc_attr( $plan['slug'] ); ?>" <?php checked( $active, true ); ?> class="hidden" />
                                    <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-5 py-4 text-center">
                                        <h4 class="text-white text-base font-bold m-0 mb-1"><?php echo esc_html( $plan['name'] ); ?></h4>
                                        <span class="inline-block bg-sorkhab-500 text-white text-[10px] font-semibold px-2.5 py-0.5 rounded-full"><?php esc_html_e( 'Storage', 'arvan-reseller-plugin' ); ?></span>
                                    </div>
                                    <div class="arp-card-body sorkhab-card-body p-5 flex flex-col flex-1">
                                        <div class="text-center mb-4 pb-4 border-b border-gray-100">
                                            <span class="text-gray-400 text-sm font-semibold">$</span><span class="arp-card-price text-3xl font-extrabold text-sorkhab-500 leading-none"><?php echo esc_html( number_format( $price, 2 ) ); ?></span>
                                            <span class="block text-xs text-gray-400 mt-1"><bdi><?php esc_html_e( '/ month', 'arvan-reseller-plugin' ); ?></bdi></span>
                                        </div>
                                        <ul class="list-none p-0 m-0 mb-4 flex-1 space-y-1.5">
                                            <li class="flex items-center gap-2 text-sm text-gray-700">
                                                <span class="text-green-500 font-bold">✔</span>
                                                <?php printf( esc_html__( '%d GB Storage', 'arvan-reseller-plugin' ), $plan['storage_gb'] ); ?>
                                            </li>
                                            <li class="flex items-center gap-2 text-sm text-gray-700">
                                                <span class="text-green-500 font-bold">✔</span> <?php esc_html_e( 'S3-Compatible API', 'arvan-reseller-plugin' ); ?>
                                            </li>
                                            <li class="flex items-center gap-2 text-xs text-gray-400 pt-1">
                                                <?php echo esc_html( $plan['description'] ); ?>
                                            </li>
                                        </ul>
                                        <span class="arp-btn-primary block w-full text-center h-10 px-4 py-[10px] bg-sorkhab-500 hover:bg-sorkhab-600 active:bg-sorkhab-700 text-white font-semibold text-sm leading-5 rounded-xl shadow-sm hover:shadow-btn transition-all">
                                            <?php esc_html_e( 'Select', 'arvan-reseller-plugin' ); ?>
                                        </span>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Live order panel -->
                <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                    <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-sorkhab-500 to-sorkhab-600 px-5 py-4 flex items-center gap-3">
                        <span class="text-xl">📋</span>
                        <h4 class="text-white font-bold text-base m-0"><?php esc_html_e( 'Order Summary', 'arvan-reseller-plugin' ); ?></h4>
                    </div>
                    <div class="arp-card-body sorkhab-card-body p-5">
                        <div class="space-y-2 mb-4">
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Plan', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm font-semibold text-dark-800" id="arp-oss-sum-name"><?php echo esc_html( $default ? $default['name'] : '' ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Storage', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm font-semibold text-dark-800" id="arp-oss-sum-storage"><?php if ( $default ) { printf( esc_html__( '%d GB', 'arvan-reseller-plugin' ), $default['storage_gb'] ); } ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Current Balance', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm text-gray-600">$<?php echo esc_html( number_format( $balance_f, 2 ) ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 bg-sorkhab-50 px-3 rounded-btn -mx-3">
                                <span class="text-sm font-bold text-dark-800"><?php esc_html_e( 'Final Price', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-lg font-extrabold text-sorkhab-500" id="arp-oss-sum-price">$<?php echo esc_html( number_format( $def_price, 2 ) ); ?>/mo</span>
                            </div>
                        </div>

                        <div id="arp-oss-action">
                            <form method="post" id="arp-oss-confirm" class="flex flex-col gap-3" style="<?php echo $def_afford ? '' : 'display:none;'; ?>">
                                <?php wp_nonce_field( 'arp_order_' . $user_id, 'arp_order_nonce' ); ?>
                                <input type="hidden" name="arp_oss_order" value="1" />
                                <input type="hidden" name="arp_oss_plan" id="arp-oss-h-plan" value="<?php echo esc_attr( $default ? $default['slug'] : '' ); ?>" />
                                <label class="block">
                                    <span class="text-sm font-semibold text-dark-800 mb-1 block"><?php esc_html_e( 'Bucket Name', 'arvan-reseller-plugin' ); ?></span>
                                    <input type="text" name="arp_oss_name" required dir="ltr" placeholder="my-storage-bucket"
                                           class="w-full h-10 px-3 border border-gray-200 rounded-xl text-sm" />
                                    <span class="text-xs text-gray-400 mt-1 block"><?php esc_html_e( 'Lowercase letters, numbers and dashes (S3 naming rules).', 'arvan-reseller-plugin' ); ?></span>
                                    <div id="arp-oss-name-error" class="text-xs text-red-600 mt-1" style="display:none;"><?php esc_html_e( 'Please enter a valid bucket name (lowercase letters, numbers and dashes).', 'arvan-reseller-plugin' ); ?></div>
                                </label>
                                <button type="submit" id="arp-oss-submit" class="arp-btn-primary flex-1 h-10 px-4 py-[10px] bg-sorkhab-500 hover:bg-sorkhab-600 active:bg-sorkhab-700 text-white font-semibold text-sm leading-5 rounded-xl shadow-sm hover:shadow-btn transition-all cursor-pointer border-0">
                                    ✅ <?php printf( esc_html__( 'Confirm Purchase — %s', 'arvan-reseller-plugin' ), '<span id="arp-oss-confirm-price">' . esc_html( '$' . number_format( $def_price, 2 ) ) . '</span>' ); ?>
                                </button>
                            </form>
                            <div id="arp-oss-insufficient" class="px-4 py-3 rounded-btn text-sm bg-red-50 text-red-800 border border-red-200" style="<?php echo $def_afford ? 'display:none;' : ''; ?>">
                                ⚠️ <?php printf( esc_html__( 'Insufficient balance. You need %1$s but only have %2$s.', 'arvan-reseller-plugin' ), '<span id="arp-oss-need">' . esc_html( '$' . number_format( $def_price, 2 ) ) . '</span>', esc_html( '$' . number_format( $balance_f, 2 ) ) ); ?>
                            </div>
                        </div>

                        <script>
                        (function(){
                            var root = document.getElementById('arp-oss-configurator');
                            if (!root) return;
                            var balance = <?php echo (float) $balance_f; ?>;

                            function fmt(n) { return '$' + n.toFixed(2); }
                            function setText(id, text) { var el = root.querySelector('#' + id); if (el) el.textContent = text; }

                            function update() {
                                var input = root.querySelector('input[name="arp_oss_select"]:checked');
                                if (!input) return;
                                var card = input.closest('label');
                                var cards = root.querySelectorAll('label[data-slug]');
                                for (var i = 0; i < cards.length; i++) {
                                    cards[i].classList.remove('border-sorkhab-500', 'bg-sorkhab-50', 'shadow-glow');
                                    cards[i].classList.add('border-gray-200');
                                }
                                card.classList.remove('border-gray-200');
                                card.classList.add('border-sorkhab-500', 'bg-sorkhab-50', 'shadow-glow');

                                var price = parseFloat(card.getAttribute('data-price')) || 0;
                                setText('arp-oss-sum-name', card.getAttribute('data-name'));
                                setText('arp-oss-sum-storage', card.getAttribute('data-storage'));
                                setText('arp-oss-sum-price', fmt(price) + '/mo');
                                setText('arp-oss-confirm-price', fmt(price));
                                setText('arp-oss-need', fmt(price));

                                var hid = root.querySelector('#arp-oss-h-plan');
                                if (hid) hid.value = input.value;

                                var form = root.querySelector('#arp-oss-confirm');
                                var ins  = root.querySelector('#arp-oss-insufficient');
                                var canAfford = balance >= price;
                                if (form) form.style.display = canAfford ? '' : 'none';
                                if (ins) ins.style.display = canAfford ? 'none' : '';
                            }

                            var radios = root.querySelectorAll('input[name="arp_oss_select"]');
                            for (var i = 0; i < radios.length; i++) {
                                radios[i].addEventListener('change', function () {
                                    update();
                                    // Keep the chosen plan in the URL so a refresh preserves it.
                                    var u = new URL(window.location.href);
                                    u.searchParams.set('arp_oss', this.value);
                                    history.pushState(null, '', u.toString());
                                });
                            }
                            update();

                            // Live bucket-name validation (mirrors the server-side S3 rule).
                            var bucketInput = root.querySelector('input[name="arp_oss_name"]');
                            var bucketError = root.querySelector('#arp-oss-name-error');
                            var submitBtn   = root.querySelector('#arp-oss-submit');

                            function validateBucket() {
                                var v = (bucketInput ? bucketInput.value : '').trim().toLowerCase();
                                var ok = /^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/.test(v);
                                if (bucketError) bucketError.style.display = ok ? 'none' : '';
                                if (submitBtn) submitBtn.disabled = !ok;
                                return ok;
                            }
                            if (bucketInput) {
                                bucketInput.addEventListener('input', validateBucket);
                                bucketInput.addEventListener('change', validateBucket);
                                if (submitBtn && bucketInput.form) {
                                    bucketInput.form.addEventListener('submit', function (e) {
                                        if (!validateBucket()) { e.preventDefault(); bucketInput.focus(); }
                                    });
                                }
                            }
                            validateBucket();
                        })();
                        </script>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private static function render_oss_order( int $user_id, array $plan ): void {
        $price      = self::reseller_price( $plan['base_price'] );
        $balance    = Arvan_Reseller_Wallet::get_balance( $user_id );
        $balance_f  = $balance !== null ? (float) $balance : 0.0;
        $can_afford = $balance_f >= $price;
        $dir        = is_rtl() ? 'rtl' : 'ltr';
        ?>
        <div class="arp-card-wrap arp-wrap arp-sorkhab-container font-sorkhab <?php echo esc_attr( $dir ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
            <div class="max-w-2xl mx-auto">
                <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                    <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-6 py-5 flex items-center gap-3">
                        <span class="text-2xl">☁️</span>
                        <h3 class="text-white text-lg font-bold m-0"><?php esc_html_e( 'Order:', 'arvan-reseller-plugin' ); ?> <?php echo esc_html( $plan['name'] ); ?></h3>
                    </div>
                    <div class="arp-card-body p-6">
                        <div class="space-y-3 mb-5">
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Plan', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm font-bold text-dark-800"><?php echo esc_html( $plan['name'] ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Storage', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm text-gray-600"><?php echo esc_html( $plan['storage_gb'] . ' GB' ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Current Balance', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm text-gray-600">$<?php echo esc_html( number_format( $balance_f, 2 ) ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 bg-sorkhab-50 px-3 rounded-btn -mx-3">
                                <span class="text-sm font-bold text-dark-800"><?php esc_html_e( 'Final Price', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-lg font-extrabold text-sorkhab-500">$<?php echo esc_html( number_format( $price, 2 ) ); ?>/mo</span>
                            </div>
                        </div>
                        <?php if ( $can_afford ) : ?>
                            <form method="post" class="flex flex-col gap-3">
                                <?php wp_nonce_field( 'arp_order_' . $user_id, 'arp_order_nonce' ); ?>
                                <input type="hidden" name="arp_oss_order" value="1" />
                                <input type="hidden" name="arp_oss_plan" value="<?php echo esc_attr( $plan['slug'] ); ?>" />
                                <label class="block">
                                    <span class="text-sm font-semibold text-dark-800 mb-1 block"><?php esc_html_e( 'Bucket Name', 'arvan-reseller-plugin' ); ?></span>
                                    <input type="text" name="arp_oss_name" required dir="ltr" placeholder="my-storage-bucket"
                                           class="w-full h-10 px-3 border border-gray-200 rounded-xl text-sm" />
                                    <span class="text-xs text-gray-400 mt-1 block"><?php esc_html_e( 'Lowercase letters, numbers and dashes (S3 naming rules).', 'arvan-reseller-plugin' ); ?></span>
                                </label>
                                <button type="submit" class="arp-btn-primary flex-1 h-10 px-4 py-[10px] bg-sorkhab-500 hover:bg-sorkhab-600 active:bg-sorkhab-700 text-white font-semibold text-sm leading-5 rounded-xl shadow-sm hover:shadow-btn transition-all cursor-pointer border-0">
                                    ✅ <?php printf( esc_html__( 'Confirm Purchase — %s', 'arvan-reseller-plugin' ), esc_html( '$' . number_format( $price, 2 ) ) ); ?>
                                </button>
                                <a href="<?php echo esc_url( remove_query_arg( 'arp_oss' ) ); ?>" class="h-10 px-4 py-[10px] border border-gray-200 rounded-xl text-sm text-gray-700 font-medium leading-5 hover:bg-gray-50 active:bg-gray-100 transition no-underline flex items-center justify-center gap-2 bg-white">
                                    <?php esc_html_e( 'Cancel', 'arvan-reseller-plugin' ); ?>
                                </a>
                            </form>
                        <?php else : ?>
                            <div class="px-4 py-3 rounded-btn text-sm bg-red-50 text-red-800 border border-red-200">
                                ⚠️ <?php esc_html_e( 'Insufficient balance.', 'arvan-reseller-plugin' ); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private static function handle_oss_order( int $user_id ): ?array {
        if ( empty( $_POST['arp_oss_plan'] ) ) {
            return null;
        }
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['arp_order_nonce'] ?? '' ) ), 'arp_order_' . $user_id ) ) {
            return array( 'type' => 'error', 'message' => __( 'Security check failed.', 'arvan-reseller-plugin' ) );
        }
        $slug = sanitize_text_field( wp_unslash( $_POST['arp_oss_plan'] ) );
        $plan = self::find_product( $slug, self::get_storage_plans() );
        if ( ! $plan ) {
            return array( 'type' => 'error', 'message' => __( 'Invalid storage plan.', 'arvan-reseller-plugin' ) );
        }

        // A real Object Storage service needs a bucket name (S3 naming rules).
        $bucket = strtolower( sanitize_text_field( wp_unslash( $_POST['arp_oss_name'] ?? '' ) ) );
        if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/', $bucket ) ) {
            return array( 'type' => 'error', 'message' => __( 'Please enter a valid bucket name (lowercase letters, numbers and dashes).', 'arvan-reseller-plugin' ) );
        }

        $price = self::reseller_price( $plan['base_price'] );

        // Provision through the real Arvancloud API and store the REAL resource ID.
        $result = Arvan_Reseller_Services::provision_resource(
            $user_id,
            $plan['name'],
            'oss',
            array(
                'name'    => $bucket,
                'plan_id' => $plan['plan_id'] ?? '',
                'region'  => 'ir-thr',
            ),
            $price
        );

        if ( is_wp_error( $result ) ) {
            // Configuration hints (e.g. a missing API key) are admin-only —
            // end users see a generic "temporarily unavailable" notice.
            return array( 'type' => 'error', 'message' => Arvan_Reseller_Arvan_Api::user_error_message( $result ) );
        }

        return array( 'type' => 'success', 'message' => sprintf( __( 'Object storage provisioned! Resource ID: %s', 'arvan-reseller-plugin' ), $result['resource_id'] ) );
    }

    /* =================================================================
     * [arvan_vps] — VPS Configurator
     * ================================================================*/
    public static function shortcode_vps(): string {
        $login = self::require_login( __( 'configure a VPS', 'arvan-reseller-plugin' ) );
        if ( '' !== $login ) {
            return $login;
        }

        $user_id = get_current_user_id();
        $configs = self::vps_configs();
        $flash   = null;
        $dir     = is_rtl() ? 'rtl' : 'ltr';

        if ( ! empty( $_POST['arp_vps_order'] ) ) {
            $flash = self::handle_vps_order( $user_id );
        }

        $cpu  = isset( $_GET['arp_vps_cpu'] ) ? (int) $_GET['arp_vps_cpu'] : 2;
        $ram  = isset( $_GET['arp_vps_ram'] ) ? (int) $_GET['arp_vps_ram'] : 2;
        $disk = isset( $_GET['arp_vps_disk'] ) ? (int) $_GET['arp_vps_disk'] : 40;

        if ( ! isset( $configs['cpu'][ $cpu ] ) ) $cpu = 2;
        if ( ! isset( $configs['ram'][ $ram ] ) ) $ram = 2;
        if ( ! isset( $configs['disk'][ $disk ] ) ) $disk = 40;

        $total_base  = $configs['cpu'][ $cpu ]['base_price'] + $configs['ram'][ $ram ]['base_price'] + $configs['disk'][ $disk ]['base_price'];
        $total_price = self::reseller_price( $total_base );
        $margin_pct  = (float) get_option( 'arp_margin_percentage', 0 );
        $margin_amt  = round( $total_base * $margin_pct / 100, 2 );
        $balance     = Arvan_Reseller_Wallet::get_balance( $user_id );
        $balance_f   = $balance !== null ? (float) $balance : 0.0;
        $can_afford  = $balance_f >= $total_price;

        ob_start();

        // Helper for rendering option grids
        $render_options = function ( string $type, int $current ) use ( $configs, $dir ) {
            foreach ( $configs[ $type ] as $val => $cfg ) :
                $active = $val === $current;
                ?>
                <label data-label="<?php echo esc_attr( $cfg['label'] ); ?>" data-base="<?php echo esc_attr( $cfg['base_price'] ); ?>" data-price="<?php echo esc_attr( number_format( self::reseller_price( $cfg['base_price'] ), 2 ) ); ?>" class="flex flex-col items-center p-2 sm:p-3 border-2 <?php echo $active ? 'border-sorkhab-500 bg-sorkhab-50 shadow-glow' : 'border-gray-200 bg-white hover:border-sorkhab-300 hover:bg-sorkhab-50/50'; ?> rounded-xl cursor-pointer transition-all text-center min-w-[64px] sm:min-w-[80px] flex-1">
                    <input type="radio" name="arp_vps_<?php echo esc_attr( $type ); ?>" value="<?php echo esc_attr( $val ); ?>" <?php checked( $val, $current ); ?> class="hidden" />
                    <span class="font-bold text-sm text-dark-800 mb-0.5"><?php echo esc_html( $cfg['label'] ); ?></span>
                    <span class="text-xs text-gray-400">$<?php echo esc_html( number_format( self::reseller_price( $cfg['base_price'] ), 2 ) ); ?></span>
                </label>
            <?php
            endforeach;
        };
        ?>
        <div class="arp-card-wrap arp-wrap arp-sorkhab-container font-sorkhab <?php echo esc_attr( $dir ); ?>" dir="<?php echo esc_attr( $dir ); ?>" id="arp-vps-configurator">
            <div class="w-full space-y-5">
                <!-- Flash message -->
                <?php if ( $flash ) : ?>
                    <?php if ( 'success' === $flash['type'] && isset( $flash['config'] ) ) : ?>
                        <div class="px-4 py-3 rounded-btn text-sm font-medium bg-green-50 text-green-800 border border-green-200">
                            <strong class="block mb-2">✅ <?php esc_html_e( 'Your VPS has been ordered successfully!', 'arvan-reseller-plugin' ); ?></strong>
                            <ul class="list-none p-0 m-0 space-y-1">
                                <li><?php esc_html_e( 'Configuration', 'arvan-reseller-plugin' ); ?>: <b><?php echo esc_html( $flash['config'] ); ?></b></li>
                                <li><?php esc_html_e( 'Amount charged', 'arvan-reseller-plugin' ); ?>: <b>$<?php echo esc_html( number_format( (float) $flash['amount'], 2 ) ); ?></b></li>
                                <li><?php esc_html_e( 'New balance', 'arvan-reseller-plugin' ); ?>: <b>$<?php echo esc_html( number_format( (float) $flash['balance'], 2 ) ); ?></b></li>
                            </ul>
                            <?php $svc_url = self::my_services_url(); if ( '' !== $svc_url ) : ?>
                                <a href="<?php echo esc_url( $svc_url ); ?>" class="inline-block mt-2 font-semibold underline"><?php esc_html_e( 'View My Services', 'arvan-reseller-plugin' ); ?></a>
                            <?php endif; ?>
                        </div>
                    <?php else : ?>
                        <div class="px-4 py-3 rounded-btn text-sm font-medium bg-red-50 text-red-800 border border-red-200">
                            <?php echo esc_html( $flash['message'] ); ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <form method="get" class="space-y-5">
                    <div class="grid gap-5 lg:grid-cols-3">
                    <!-- CPU Card -->
                    <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                        <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-5 py-4 flex items-center gap-3">
                            <span class="text-xl">🖥️</span>
                            <h4 class="text-white font-bold text-base m-0"><?php esc_html_e( 'CPU', 'arvan-reseller-plugin' ); ?></h4>
                        </div>
                        <div class="arp-card-body sorkhab-card-body p-5">
                            <div class="flex flex-wrap gap-3">
                                <?php $render_options( 'cpu', $cpu ); ?>
                            </div>
                        </div>
                    </div>

                    <!-- RAM Card -->
                    <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                        <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-5 py-4 flex items-center gap-3">
                            <span class="text-xl">💾</span>
                            <h4 class="text-white font-bold text-base m-0"><?php esc_html_e( 'RAM', 'arvan-reseller-plugin' ); ?></h4>
                        </div>
                        <div class="arp-card-body sorkhab-card-body p-5">
                            <div class="flex flex-wrap gap-3">
                                <?php $render_options( 'ram', $ram ); ?>
                            </div>
                        </div>
                    </div>

                    <!-- Disk Card -->
                    <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                        <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-dark-800 to-dark-700 px-5 py-4 flex items-center gap-3">
                            <span class="text-xl">💿</span>
                            <h4 class="text-white font-bold text-base m-0"><?php esc_html_e( 'Disk', 'arvan-reseller-plugin' ); ?></h4>
                        </div>
                        <div class="arp-card-body sorkhab-card-body p-5">
                            <div class="flex flex-wrap gap-3">
                                <?php $render_options( 'disk', $disk ); ?>
                            </div>
                        </div>
                    </div>
                    </div><!-- /grid: CPU+RAM+Disk -->

                    <button type="submit"
                            class="arp-btn-primary h-10 px-4 py-[10px] bg-sorkhab-500 hover:bg-sorkhab-600 active:bg-sorkhab-700 text-white font-semibold text-sm leading-5 rounded-xl shadow-sm hover:shadow-btn transition-all cursor-pointer border-0">
                        🔄 <?php esc_html_e( 'Update Price', 'arvan-reseller-plugin' ); ?>
                    </button>
                </form>

                <!-- Order Summary Card -->
                <div class="arp-card bg-white border border-gray-200 rounded-card shadow-card overflow-hidden">
                    <div class="arp-card-header sorkhab-card-header bg-gradient-to-l from-sorkhab-500 to-sorkhab-600 px-5 py-4 flex items-center gap-3">
                        <span class="text-xl">📋</span>
                        <h4 class="text-white font-bold text-base m-0"><?php esc_html_e( 'Order Summary', 'arvan-reseller-plugin' ); ?></h4>
                    </div>
                    <div class="arp-card-body sorkhab-card-body p-5">
                        <div class="space-y-2 mb-4">
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'CPU', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm font-semibold text-dark-800" id="arp-vps-sum-cpu"><?php echo esc_html( $configs['cpu'][ $cpu ]['label'] ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'RAM', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm font-semibold text-dark-800" id="arp-vps-sum-ram"><?php echo esc_html( $configs['ram'][ $ram ]['label'] ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Disk', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm font-semibold text-dark-800" id="arp-vps-sum-disk"><?php echo esc_html( $configs['disk'][ $disk ]['label'] ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Current Balance', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm text-gray-600">$<?php echo esc_html( number_format( $balance_f, 2 ) ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php esc_html_e( 'Base Price', 'arvan-reseller-plugin' ); ?></span>
                                <span class="text-sm font-semibold text-dark-800" id="arp-vps-sum-base">$<?php echo esc_html( number_format( $total_base, 2 ) ); ?></span>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-sm text-gray-500"><?php printf( esc_html__( 'Reseller Margin (%s%%)', 'arvan-reseller-plugin' ), esc_html( $margin_pct ) ); ?></span>
                                <span class="text-sm font-semibold text-dark-800" id="arp-vps-sum-margin">$<?php echo esc_html( number_format( $margin_amt, 2 ) ); ?></span>
                            </div>
                        </div>
                        <div class="flex justify-between items-center py-3 bg-sorkhab-50 px-4 rounded-btn -mx-5 mb-5">
                            <span class="font-bold text-dark-800"><?php esc_html_e( 'Monthly Total', 'arvan-reseller-plugin' ); ?></span>
                            <span class="text-2xl font-extrabold text-sorkhab-500" id="arp-vps-total">$<?php echo esc_html( number_format( $total_price, 2 ) ); ?></span>
                        </div>

                        <div id="arp-vps-action">
                            <form method="post" id="arp-vps-confirm" style="<?php echo $can_afford ? '' : 'display:none;'; ?>">
                                <?php wp_nonce_field( 'arp_order_' . $user_id, 'arp_order_nonce' ); ?>
                                <input type="hidden" name="arp_vps_order" value="1" />
                                <input type="hidden" name="arp_vps_cpu" id="arp-vps-h-cpu" value="<?php echo esc_attr( $cpu ); ?>" />
                                <input type="hidden" name="arp_vps_ram" id="arp-vps-h-ram" value="<?php echo esc_attr( $ram ); ?>" />
                                <input type="hidden" name="arp_vps_disk" id="arp-vps-h-disk" value="<?php echo esc_attr( $disk ); ?>" />
                                <button type="submit" class="arp-btn-primary w-full h-10 px-4 py-[10px] bg-sorkhab-500 hover:bg-sorkhab-600 active:bg-sorkhab-700 text-white font-semibold text-sm leading-5 rounded-xl shadow-sm hover:shadow-btn transition-all cursor-pointer border-0">
                                    ✅ <?php printf( esc_html__( 'Confirm Purchase — %s', 'arvan-reseller-plugin' ), '<span id="arp-vps-confirm-price">' . esc_html( '$' . number_format( $total_price, 2 ) ) . '</span>' ); ?>
                                </button>
                            </form>
                            <div id="arp-vps-insufficient" class="px-4 py-3 rounded-btn text-sm bg-red-50 text-red-800 border border-red-200" style="<?php echo $can_afford ? 'display:none;' : ''; ?>">
                                ⚠️ <?php printf( esc_html__( 'Insufficient balance. You need %1$s but only have %2$s.', 'arvan-reseller-plugin' ), '<span id="arp-vps-need">' . esc_html( '$' . number_format( $total_price, 2 ) ) . '</span>', esc_html( '$' . number_format( $balance_f, 2 ) ) ); ?>
                            </div>
                        </div>

                        <script>
                        (function(){
                            var root = document.getElementById('arp-vps-configurator');
                            if (!root) return;

                            var balance = <?php echo (float) $balance_f; ?>;
                            var marginRate = <?php echo (float) ( $margin_pct / 100 ); ?>;

                            function fmt(n) { return '$' + n.toFixed(2); }

                            function setText(id, text) {
                                var el = root.querySelector('#' + id);
                                if (el) el.textContent = text;
                            }

                            function update() {
                                var picks = [];
                                ['cpu', 'ram', 'disk'].forEach(function (type) {
                                    var input = root.querySelector('input[name="arp_vps_' + type + '"]:checked');
                                    if (!input) return;
                                    var label = input.closest('label');
                                    var card  = label.parentElement;
                                    var labels = card.querySelectorAll('label');
                                    for (var i = 0; i < labels.length; i++) {
                                        labels[i].classList.remove('border-sorkhab-500', 'bg-sorkhab-50', 'shadow-glow');
                                        labels[i].classList.add('border-gray-200', 'bg-white');
                                    }
                                    label.classList.remove('border-gray-200', 'bg-white');
                                    label.classList.add('border-sorkhab-500', 'bg-sorkhab-50', 'shadow-glow');
                                    picks.push({ type: type, input: input, label: label });
                                });

                                var baseTotal = 0;
                                for (var j = 0; j < picks.length; j++) {
                                    baseTotal += parseFloat(picks[j].label.getAttribute('data-base')) || 0;
                                }
                                var marginAmt = Math.round(baseTotal * marginRate * 100) / 100;
                                var total = Math.round((baseTotal + marginAmt) * 100) / 100;

                                setText('arp-vps-sum-base', fmt(baseTotal));
                                setText('arp-vps-sum-margin', fmt(marginAmt));

                                for (var k = 0; k < picks.length; k++) {
                                    var p = picks[k];
                                    if (p.type === 'cpu')  setText('arp-vps-sum-cpu', p.label.getAttribute('data-label'));
                                    if (p.type === 'ram')  setText('arp-vps-sum-ram', p.label.getAttribute('data-label'));
                                    if (p.type === 'disk') setText('arp-vps-sum-disk', p.label.getAttribute('data-label'));
                                    var hid = root.querySelector('#arp-vps-h-' + p.type);
                                    if (hid) hid.value = p.input.value;
                                }

                                setText('arp-vps-total', fmt(total));
                                setText('arp-vps-confirm-price', fmt(total));
                                setText('arp-vps-need', fmt(total));

                                var confirmForm  = root.querySelector('#arp-vps-confirm');
                                var insufficient = root.querySelector('#arp-vps-insufficient');
                                var canAfford = balance >= total;
                                if (confirmForm)  confirmForm.style.display  = canAfford ? '' : 'none';
                                if (insufficient) insufficient.style.display = canAfford ? 'none' : '';
                            }

                            var radios = root.querySelectorAll('input[name^="arp_vps_"]');
                            for (var i = 0; i < radios.length; i++) {
                                radios[i].addEventListener('change', update);
                            }
                            update();
                        })();
                        </script>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function handle_vps_order( int $user_id ): ?array {
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['arp_order_nonce'] ?? '' ) ), 'arp_order_' . $user_id ) ) {
            return array( 'type' => 'error', 'message' => __( 'Security check failed.', 'arvan-reseller-plugin' ) );
        }
        $configs = self::vps_configs();
        $cpu     = isset( $_POST['arp_vps_cpu'] ) ? (int) $_POST['arp_vps_cpu'] : 0;
        $ram     = isset( $_POST['arp_vps_ram'] ) ? (int) $_POST['arp_vps_ram'] : 0;
        $disk    = isset( $_POST['arp_vps_disk'] ) ? (int) $_POST['arp_vps_disk'] : 0;
        if ( ! isset( $configs['cpu'][ $cpu ], $configs['ram'][ $ram ], $configs['disk'][ $disk ] ) ) {
            return array( 'type' => 'error', 'message' => __( 'Invalid VPS configuration.', 'arvan-reseller-plugin' ) );
        }
        $total_base  = $configs['cpu'][ $cpu ]['base_price'] + $configs['ram'][ $ram ]['base_price'] + $configs['disk'][ $disk ]['base_price'];
        $total_price = self::reseller_price( $total_base );
        $product_type = sprintf( 'VPS %d/%d/%d', $cpu, $ram, $disk );

        // Provision through the real Arvancloud API and store the REAL resource ID.
        $result = Arvan_Reseller_Services::provision_resource(
            $user_id,
            $product_type,
            'vps',
            array(
                'name'     => 'vps-' . $user_id . '-' . time(),
                'plan_id'  => sprintf( 'v4.%dcpu-%dram', $cpu, $ram ),
                'region'   => 'ir-thr',
                'image_id' => 'ubuntu-2204',
            ),
            $total_price
        );

        if ( is_wp_error( $result ) ) {
            // Configuration hints (e.g. a missing API key) are admin-only —
            // end users see a generic "temporarily unavailable" notice.
            return array( 'type' => 'error', 'message' => Arvan_Reseller_Arvan_Api::user_error_message( $result ) );
        }

        $new_balance = Arvan_Reseller_Wallet::get_balance( $user_id );

        return array(
            'type'    => 'success',
            'message' => sprintf( __( 'VPS provisioned! Resource ID: %s', 'arvan-reseller-plugin' ), $result['resource_id'] ),
            'config'  => $product_type,
            'amount'  => $total_price,
            'balance' => null !== $new_balance ? (float) $new_balance : 0.0,
        );
    }

    /**
     * Cancel (terminate) a service on behalf of its owner.
     *
     * Server-side validation: the service row must belong to the current user
     * (get_service is user-isolated) and the request must pass the per-user
     * nonce. Best-effort provider API deletion (VPS → delete_server,
     * CDN → deactivate_domain), then the row is marked 'terminated' locally so
     * billing for it stops immediately.
     *
     * @param int $user_id Current user ID (already verified logged-in).
     * @return array Flash message {type, message}.
     */
    private static function cancel_service( int $user_id ): array {
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['arp_service_nonce'] ?? '' ) ), 'arp_cancel_' . $user_id ) ) {
            return array( 'type' => 'error', 'message' => __( 'Security check failed.', 'arvan-reseller-plugin' ) );
        }

        $service_id = (int) ( $_POST['arp_service_id'] ?? 0 );
        $svc        = Arvan_Reseller_Services::get_service( $service_id, $user_id );
        if ( ! $svc ) {
            return array( 'type' => 'error', 'message' => __( 'Service not found.', 'arvan-reseller-plugin' ) );
        }
        if ( in_array( $svc->status, array( 'terminated', 'cancelled' ), true ) ) {
            return array( 'type' => 'error', 'message' => __( 'This service has already been cancelled.', 'arvan-reseller-plugin' ) );
        }

        $label     = strtolower( (string) $svc->product_type );
        $api_error = null;

        if ( false !== strpos( $label, 'vps' ) || false !== strpos( $label, 'server' ) ) {
            $api_result = Arvan_Reseller_Arvan_Api::delete_server( $svc->resource_id );
        } elseif ( false !== strpos( $label, 'cdn' ) ) {
            $api_result = Arvan_Reseller_Arvan_Api::delete_domain( $svc->resource_id );
        } else {
            // Object Storage buckets.
            $api_result = Arvan_Reseller_Arvan_Api::delete_bucket( $svc->resource_id );
        }

        if ( is_wp_error( $api_result ) ) {
            // Configuration hints (e.g. a missing API key) are admin-only —
            // end users see a generic "temporarily unavailable" notice.
            $api_error = Arvan_Reseller_Arvan_Api::user_error_message( $api_result );
        }

        // Mark locally as terminated regardless — billing for this row stops now.
        Arvan_Reseller_Services::update_status( $service_id, $user_id, 'terminated' );

        // Pro-rata refund for the unused portion of the current billing period.
        $refund = self::refund_remaining_period( $svc );
        if ( $refund > 0 ) {
            Arvan_Reseller_Wallet::credit(
                $user_id,
                $refund,
                sprintf( __( 'Refund: %s (service cancelled)', 'arvan-reseller-plugin' ), $svc->product_type ),
                'refund'
            );
        }

        if ( null !== $api_error ) {
            return array(
                'type'    => 'error',
                'message' => sprintf( __( 'Service cancelled locally, but the provider reported: %s', 'arvan-reseller-plugin' ), $api_error ),
                'refund'  => $refund,
            );
        }

        $message = __( 'Service cancelled successfully.', 'arvan-reseller-plugin' );
        if ( $refund > 0 ) {
            $message .= ' ' . sprintf( __( '%s refunded for unused time.', 'arvan-reseller-plugin' ), '$' . number_format( $refund, 2 ) );
        }

        return array( 'type' => 'success', 'message' => $message, 'refund' => $refund );
    }

    /**
     * Pro-rata refund for the unused portion of the current hourly billing period.
     *
     * Services are billed hourly (monthly price / 720) by the billing cron. The
     * last usage-log timestamp marks the start of the current hour; the user is
     * refunded the fraction of that hour that has not elapsed yet.
     *
     * @param object $svc Service row (must already be ownership-verified).
     * @return float Refund amount in system units (0 when nothing is due).
     */
    private static function refund_remaining_period( object $svc ): float {
        $monthly_raw = Arvan_Reseller_Services::get_meta( (int) $svc->id, (int) $svc->user_id, 'monthly_price' );
        $monthly     = ( null !== $monthly_raw && is_numeric( $monthly_raw ) )
            ? (float) $monthly_raw
            : self::reseller_price( Arvan_Reseller_Services::estimate_monthly_price( (string) $svc->product_type ) );

        $hourly = round( $monthly / 720, 6 );

        $logs    = Arvan_Reseller_Services::get_usage_logs( (int) $svc->id, (int) $svc->user_id, 1, 1 );
        $last_ts = ! empty( $logs ) ? strtotime( $logs[0]->timestamp ) : 0;

        $elapsed = $last_ts ? max( 0, time() - $last_ts ) : 0;
        $frac    = max( 0.0, min( 1.0, 1 - ( $elapsed / 3600 ) ) );

        return round( $hourly * $frac, 2 );
    }
}
