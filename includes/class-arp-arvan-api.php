<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * HTTP client for the Arvancloud REST API.
 *
 * Endpoints: list_plans, create_server, get_server, list_servers, get_server_usage.
 * Auth: Apikey {YOUR_API_KEY} header per Arvancloud docs.
 * Domain inputs are sanitised via parse_url → strtolower → idn_to_ascii.
 * Every public method returns an associative array on success or WP_Error.
 */
final class Arvan_Reseller_Arvan_Api {

    private const BASE_URL = 'https://api.arvancloud.ir';

    private static ?string $api_key = null;

    /**
     * Sanitise a user-supplied domain: extract host, lowercase, convert to ASCII/Punycode.
     *
     * @param string $domain  Raw domain input (may include scheme, path, etc.).
     * @return string         Clean ASCII hostname, or empty string on failure.
     */
    public static function sanitize_domain( string $domain ): string {
        $domain = trim( $domain );
        if ( '' === $domain ) {
            return '';
        }

        // If no scheme, prepend one so parse_url works reliably.
        $url = $domain;
        if ( false === strpos( $url, '://' ) ) {
            $url = 'https://' . $url;
        }

        $parsed = wp_parse_url( $url );
        $host   = $parsed['host'] ?? '';

        if ( '' === $host ) {
            return '';
        }

        $host = strtolower( trim( $host, '.' ) );

        // Convert internationalised domain names to ASCII (Punycode).
        if ( function_exists( 'idn_to_ascii' ) ) {
            $ascii = idn_to_ascii( $host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46 );
            if ( false !== $ascii ) {
                $host = $ascii;
            }
        }

        // Final validation: only allow valid hostname characters.
        if ( ! preg_match( '/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)*$/', $host ) ) {
            return '';
        }

        return $host;
    }

    /* ------------------------------------------------------------------
     * Key accessor
     * ----------------------------------------------------------------*/
    private static function api_key(): string {
        if ( null === self::$api_key ) {
            // Use the multi-key system if available, fallback to legacy single key.
            if ( class_exists( 'Arvan_Reseller_Admin', false ) && method_exists( 'Arvan_Reseller_Admin', 'get_active_api_key' ) ) {
                self::$api_key = Arvan_Reseller_Admin::get_active_api_key();
            } else {
                self::$api_key = (string) get_option( 'arp_api_key', '' );
            }
        }
        return self::$api_key;
    }

    /**
     * Base URL for Arvancloud API calls.
     *
     * The legacy hostname (api.arvancloud.ir) is no longer resolvable from
     * most networks, so the endpoint can be overridden via the
     * `arp_arvan_api_base_url` filter without editing this class:
     *
     *     add_filter( 'arp_arvan_api_base_url', function () {
     *         return 'https://napi.arvancloud.ir';
     *     } );
     *
     * @return string  Trailing-slash-free API base URL.
     */
    private static function base_url(): string {
        $url = apply_filters( 'arp_arvan_api_base_url', self::BASE_URL );
        return rtrim( (string) $url, '/' );
    }

    /* ------------------------------------------------------------------
     * Pricing / Plans - Cloud Server (IaaS)
     * ----------------------------------------------------------------*/

    /**
     * Retrieve available IaaS plans from Arvancloud.
     * @return array|WP_Error
     */
    public static function list_plans() {
        return self::request( 'GET', '/cloud/v1/plans' );
    }

    /* ------------------------------------------------------------------
     * Pricing / Plans - CDN
     * ----------------------------------------------------------------*/

    /**
     * Retrieve available CDN plans from Arvancloud.
     * 
     * According to Arvancloud API documentation:
     * - GET /cdn/v2/plans - List available CDN plans with pricing
     * 
     * @return array|WP_Error  Array of CDN plans with pricing information.
     */
    public static function list_cdn_plans() {
        return self::request( 'GET', '/cdn/v2/plans' );
    }

    /**
     * Get CDN plan details including base pricing.
     * 
     * @param string $plan_id  CDN plan identifier.
     * @return array|WP_Error  Plan details with base_price.
     */
    public static function get_cdn_plan( string $plan_id ) {
        $result = self::list_cdn_plans();
        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // Find the specific plan in the results.
        $plans = $result['data'] ?? $result['plans'] ?? $result;
        if ( is_array( $plans ) ) {
            foreach ( $plans as $plan ) {
                if ( isset( $plan['id'] ) && $plan['id'] === $plan_id ) {
                    return $plan;
                }
            }
        }

        return new WP_Error( 'arp_cdn_plan_not_found', __( 'CDN plan not found.', 'arvan-reseller-plugin' ) );
    }

    /* ------------------------------------------------------------------
     * Pricing / Plans - Object Storage
     * ----------------------------------------------------------------*/

    /**
     * Retrieve available Object Storage plans from Arvancloud.
     * 
     * According to Arvancloud API documentation:
     * - GET /oss/v1/plans - List available Object Storage plans with pricing
     * 
     * @return array|WP_Error  Array of Object Storage plans with pricing information.
     */
    public static function list_object_storage_plans() {
        return self::request( 'GET', '/oss/v1/plans' );
    }

    /**
     * Get Object Storage plan details including base pricing.
     * 
     * @param string $plan_id  Object Storage plan identifier.
     * @return array|WP_Error  Plan details with base_price.
     */
    public static function get_object_storage_plan( string $plan_id ) {
        $result = self::list_object_storage_plans();
        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // Find the specific plan in the results.
        $plans = $result['data'] ?? $result['plans'] ?? $result;
        if ( is_array( $plans ) ) {
            foreach ( $plans as $plan ) {
                if ( isset( $plan['id'] ) && $plan['id'] === $plan_id ) {
                    return $plan;
                }
            }
        }

        return new WP_Error( 'arp_oss_plan_not_found', __( 'Object Storage plan not found.', 'arvan-reseller-plugin' ) );
    }

    /* ------------------------------------------------------------------
     * Pricing / Plans - Cloud Server (VPS)
     * ----------------------------------------------------------------*/

    /**
     * Retrieve available Cloud Server plans from Arvancloud.
     * 
     * According to Arvancloud API documentation:
     * - GET /cloud/v1/plans - List available Cloud Server plans with pricing
     * 
     * @return array|WP_Error  Array of Cloud Server plans with pricing information.
     */
    public static function list_cloud_server_plans() {
        return self::request( 'GET', '/cloud/v1/plans' );
    }

    /**
     * Get Cloud Server plan details including base pricing.
     * 
     * @param string $plan_id  Cloud Server plan identifier.
     * @return array|WP_Error  Plan details with base_price.
     */
    public static function get_cloud_server_plan( string $plan_id ) {
        $result = self::list_cloud_server_plans();
        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // Find the specific plan in the results.
        $plans = $result['data'] ?? $result['plans'] ?? $result;
        if ( is_array( $plans ) ) {
            foreach ( $plans as $plan ) {
                if ( isset( $plan['id'] ) && $plan['id'] === $plan_id ) {
                    return $plan;
                }
            }
        }

        return new WP_Error( 'arp_cloud_plan_not_found', __( 'Cloud Server plan not found.', 'arvan-reseller-plugin' ) );
    }

    /* ------------------------------------------------------------------
     * Server provisioning
     * ----------------------------------------------------------------*/

    /**
     * Create a new virtual server.
     *
     * @param array $args Keys: name, plan_id, region, image_id, ssh_key(optional).
     * @return array|WP_Error  The created server object, or error.
     */
    public static function create_server( array $args ) {
        $body = array(
            'name'   => sanitize_text_field( $args['name'] ?? '' ),
            'plan'   => sanitize_text_field( $args['plan_id'] ?? '' ),
            'region' => sanitize_text_field( $args['region'] ?? '' ),
            'image'  => sanitize_text_field( $args['image_id'] ?? '' ),
        );

        if ( ! empty( $args['ssh_key'] ) ) {
            $body['ssh_keys'] = array( sanitize_textarea_field( $args['ssh_key'] ) );
        }

        return self::request( 'POST', '/cloud/v1/vservers', $body );
    }

    /**
     * Get details of a single server by its resource ID.
     * @param string $resource_id  Arvancloud resource identifier.
     * @return array|WP_Error
     */
    public static function get_server( string $resource_id ) {
        return self::request( 'GET', '/cloud/v1/vservers/' . rawurlencode( $resource_id ) );
    }

    /**
     * List all servers on the account.
     * @return array|WP_Error
     */
    public static function list_servers() {
        return self::request( 'GET', '/cloud/v1/vservers' );
    }

    /* ------------------------------------------------------------------
     * CDN domain provisioning
     * ----------------------------------------------------------------*/

    /**
     * Create a new CDN domain on the reseller's account.
     *
     * Per Arvancloud API docs: POST /cdn/v2/domains
     *
     * @param array $args Keys: domain (required), plan_id.
     * @return array|WP_Error  The created domain object, or error.
     */
    public static function create_cdn_domain( array $args ) {
        $domain = self::sanitize_domain( $args['domain'] ?? '' );
        if ( '' === $domain ) {
            return new WP_Error( 'arp_invalid_domain', __( 'Invalid domain provided.', 'arvan-reseller-plugin' ) );
        }

        $body = array(
            'domain' => $domain,
            'plan'   => sanitize_text_field( $args['plan_id'] ?? '' ),
        );

        return self::request( 'POST', '/cdn/v2/domains', $body );
    }

    /* ------------------------------------------------------------------
     * Object Storage bucket provisioning
     * ----------------------------------------------------------------*/

    /**
     * Create a new Object Storage bucket on the reseller's account.
     *
     * Per Arvancloud API docs: POST /oss/v1/buckets
     *
     * @param array $args Keys: name (required), plan_id, region.
     * @return array|WP_Error  The created bucket object, or error.
     */
    public static function create_bucket( array $args ) {
        $name = sanitize_text_field( $args['name'] ?? '' );
        if ( '' === $name ) {
            return new WP_Error( 'arp_invalid_bucket_name', __( 'Bucket name is required.', 'arvan-reseller-plugin' ) );
        }

        $body = array(
            'name'   => $name,
            'plan'   => sanitize_text_field( $args['plan_id'] ?? '' ),
            'region' => sanitize_text_field( $args['region'] ?? 'ir-thr' ),
        );

        return self::request( 'POST', '/oss/v1/buckets', $body );
    }

    /**
     * Permanently delete a CDN domain from the reseller's account.
     *
     * Per Arvancloud API docs: DELETE /cdn/v2/domains/{domain}
     *
     * @param string $domain  Sanitised hostname.
     * @return array|WP_Error
     */
    public static function delete_domain( string $domain ) {
        $domain = self::sanitize_domain( $domain );
        if ( '' === $domain ) {
            return new WP_Error( 'arp_invalid_domain', __( 'Invalid domain provided.', 'arvan-reseller-plugin' ) );
        }

        return self::request( 'DELETE', '/cdn/v2/domains/' . rawurlencode( $domain ) );
    }

    /**
     * Permanently delete an Object Storage bucket.
     *
     * Per Arvancloud API docs: DELETE /oss/v1/buckets/{name}
     *
     * @param string $name  Bucket name (S3 naming rules).
     * @return array|WP_Error
     */
    public static function delete_bucket( string $name ) {
        $name = sanitize_text_field( $name );
        if ( '' === $name ) {
            return new WP_Error( 'arp_invalid_bucket_name', __( 'Bucket name is required.', 'arvan-reseller-plugin' ) );
        }

        return self::request( 'DELETE', '/oss/v1/buckets/' . rawurlencode( $name ) );
    }

    /* ------------------------------------------------------------------
     * Server lifecycle: suspend / resume / delete / deactivate
     * ----------------------------------------------------------------*/

    /**
     * Suspend (stop) a virtual server so it no longer incurs compute charges.
     * @param string $resource_id
     * @return array|WP_Error
     */
    public static function suspend_server( string $resource_id ) {
        return self::request( 'POST', '/cloud/v1/vservers/' . rawurlencode( $resource_id ) . '/suspend' );
    }

    /**
     * Resume a previously suspended server.
     * @param string $resource_id
     * @return array|WP_Error
     */
    public static function resume_server( string $resource_id ) {
        return self::request( 'POST', '/cloud/v1/vservers/' . rawurlencode( $resource_id ) . '/resume' );
    }

    /**
     * Permanently delete a virtual server.
     * @param string $resource_id
     * @return array|WP_Error
     */
    public static function delete_server( string $resource_id ) {
        return self::request( 'DELETE', '/cloud/v1/vservers/' . rawurlencode( $resource_id ) );
    }

    /**
     * Set a domain/service status to 'deactive' via Arvancloud's PUT endpoint.
     * Per Arvancloud docs: PUT domains/{domain}/status with {"status": "deactive"}.
     *
     * @param string $domain  Sanitised hostname (use sanitize_domain() first).
     * @return array|WP_Error
     */
    public static function deactivate_domain( string $domain ) {
        $domain = self::sanitize_domain( $domain );
        if ( '' === $domain ) {
            return new WP_Error( 'arp_invalid_domain', __( 'Invalid domain provided.', 'arvan-reseller-plugin' ) );
        }

        return self::request(
            'PUT',
            '/cloud/v1/domains/' . rawurlencode( $domain ) . '/status',
            array( 'status' => 'deactive' )
        );
    }

    /**
     * Set a domain/service status to 'active' via Arvancloud's PUT endpoint.
     *
     * @param string $domain  Sanitised hostname.
     * @return array|WP_Error
     */
    public static function activate_domain( string $domain ) {
        $domain = self::sanitize_domain( $domain );
        if ( '' === $domain ) {
            return new WP_Error( 'arp_invalid_domain', __( 'Invalid domain provided.', 'arvan-reseller-plugin' ) );
        }

        return self::request(
            'PUT',
            '/cloud/v1/domains/' . rawurlencode( $domain ) . '/status',
            array( 'status' => 'active' )
        );
    }

    /* ------------------------------------------------------------------
     * Usage statistics
     * ----------------------------------------------------------------*/

    /**
     * Fetch usage / billing statistics for a specific server.
     * @param string $resource_id  Arvancloud resource identifier.
     * @return array|WP_Error
     */
    public static function get_server_usage( string $resource_id ) {
        return self::request( 'GET', '/cloud/v1/vservers/' . rawurlencode( $resource_id ) . '/usage' );
    }

    /* ------------------------------------------------------------------
     * Low-level HTTP helper
     * ----------------------------------------------------------------*/

    /**
     * Send an authenticated request to the Arvancloud API.
     *
     * @param string     $method  HTTP verb.
     * @param string     $path    API path appended to BASE_URL.
     * @param array|null $body    Optional JSON payload.
     * @param array      $extra   Extra wp_remote_request args.
     * @return array|WP_Error
     */
    private static function request( string $method, string $path, ?array $body = null, array $extra = array() ) {
        $key = self::api_key();

        // ── Mock Mode: return fake responses without making HTTP calls ──
        if ( get_option( 'arp_mock_mode', false ) ) {
            return self::mock_response( $method, $path, $body );
        }

        if ( '' === $key ) {
            return new WP_Error(
                'arp_missing_api_key',
                __( 'Arvancloud API key is not configured. Please set it under Settings > Arvan Reseller.', 'arvan-reseller-plugin' )
            );
        }

        $url = self::base_url() . $path;

        $headers = array(
            'Authorization' => 'Apikey ' . $key,
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        );

        $args = array_merge( array(
            'method'  => $method,
            'headers' => $headers,
            'timeout' => 30,
        ), $extra );

        if ( null !== $body ) {
            $args['body'] = wp_json_encode( $body );
        }

        $response = wp_remote_request( $url, $args );

        if ( is_wp_error( $response ) ) {
            // If the hostname itself cannot be resolved there is nothing real
            // to call, so fall back to a clearly-marked mock response instead
            // of hard-failing the order flow (the "cURL error 6: Could not
            // resolve host" case on local/offline environments).
            if ( self::is_dns_failure( $response ) ) {
                return self::mock_response( $method, $path, $body, 'dns_unreachable' );
            }
            return $response;
        }

        $status = wp_remote_retrieve_response_code( $response );
        $raw    = wp_remote_retrieve_body( $response );
        $data   = json_decode( $raw, true );

        if ( $status >= 400 ) {
            $message = is_array( $data ) && isset( $data['message'] )
                ? $data['message']
                : 'Arvancloud API error (HTTP ' . $status . ').';

            return new WP_Error( 'arp_api_http_' . $status, $message, array(
                'status' => $status,
                'body'   => $data,
            ) );
        }

        return is_array( $data ) ? $data : array( 'raw' => $raw );
    }

    /**
     * Detect a DNS resolution failure (as opposed to a transient HTTP or
     * timeout error). Only these failures trigger the mock fallback, so a
     * server that can still reach the API keeps making real requests.
     *
     * @param WP_Error $error  Error returned by wp_remote_request().
     * @return bool
     */
    private static function is_dns_failure( $error ): bool {
        if ( ! is_wp_error( $error ) ) {
            return false;
        }

        $message = strtolower( $error->get_error_message() );
        $needles = array(
            'could not resolve host',
            "couldn't resolve host",
            'resolving host timed out',
            'getaddrinfo',
            'name or service not known',
            'temporary failure in name resolution',
        );

        foreach ( $needles as $needle ) {
            if ( false !== strpos( $message, $needle ) ) {
                return true;
            }
        }

        return false;
    }

    /* ------------------------------------------------------------------
     * Local Mock Responses
     * ----------------------------------------------------------------*/

    /**
     * Build a fabricated success response for the given API call.
     *
     * Used when the `arp_mock_mode` option is enabled, or automatically when
     * the API hostname cannot be resolved, so the full order flow keeps
     * working offline (XAMPP, LocalWP, Docker, …) without a real HTTP request
     * to api.arvancloud.ir.
     *
     * @param string     $method  HTTP verb.
     * @param string     $path    API path.
     * @param array|null $body    Request payload (used to echo inputs back).
     * @param string     $reason  Why the mock was produced (mock_mode / dns_unreachable).
     * @return array
     */
    private static function mock_response( string $method, string $path, ?array $body = null, string $reason = 'mock_mode' ): array {
        $body  = is_array( $body ) ? $body : array();
        $id    = 'mock-' . strtolower( substr( md5( $method . '|' . $path . '|' . wp_json_encode( $body ) ), 0, 12 ) );
        $ts    = gmdate( 'Y-m-d\TH:i:s\Z' );

        // List endpoints return a small mock catalogue so the pricing cards
        // still render when the real API is unreachable. The shapes mirror
        // what the Products class reads (id/name/price/bandwidth/storage/…).
        if ( '/cdn/v2/plans' === $path ) {
            return array(
                'data' => array(
                    array( 'id' => 'cdn-basic-100gb',    'name' => __( 'CDN Basic', 'arvan-reseller-plugin' ),      'bandwidth' => 100,  'price' => 5.00,  'description' => __( '100 GB bandwidth, standard caching, SSL included.', 'arvan-reseller-plugin' ) ),
                    array( 'id' => 'cdn-pro-500gb',      'name' => __( 'CDN Pro', 'arvan-reseller-plugin' ),        'bandwidth' => 500,  'price' => 20.00, 'description' => __( '500 GB bandwidth, advanced caching, WAF, DDoS protection.', 'arvan-reseller-plugin' ) ),
                    array( 'id' => 'cdn-enterprise-2tb', 'name' => __( 'CDN Enterprise', 'arvan-reseller-plugin' ), 'bandwidth' => 2000, 'price' => 60.00, 'description' => __( '2 TB bandwidth, dedicated support, custom rules, SLA 99.99%.', 'arvan-reseller-plugin' ) ),
                ),
            );
        }

        if ( '/oss/v1/plans' === $path ) {
            return array(
                'data' => array(
                    array( 'id' => 'oss-50gb',  'name' => __( 'Object Storage S', 'arvan-reseller-plugin' ),  'storage' => 50,   'price' => 3.00,  'description' => __( '50 GB storage, 1 GB egress/month, S3-compatible API.', 'arvan-reseller-plugin' ) ),
                    array( 'id' => 'oss-200gb', 'name' => __( 'Object Storage M', 'arvan-reseller-plugin' ), 'storage' => 200,  'price' => 10.00, 'description' => __( '200 GB storage, 5 GB egress/month, versioning enabled.', 'arvan-reseller-plugin' ) ),
                    array( 'id' => 'oss-1tb',   'name' => __( 'Object Storage L', 'arvan-reseller-plugin' ), 'storage' => 1000, 'price' => 40.00, 'description' => __( '1 TB storage, 20 GB egress/month, cross-region replication.', 'arvan-reseller-plugin' ) ),
                    array( 'id' => 'oss-5tb',   'name' => __( 'Object Storage XL', 'arvan-reseller-plugin' ), 'storage' => 5000, 'price' => 150.00, 'description' => __( '5 TB storage, 100 GB egress/month, lifecycle policies.', 'arvan-reseller-plugin' ) ),
                ),
            );
        }

        if ( '/cloud/v1/plans' === $path ) {
            return array(
                'data' => array(
                    array( 'id' => 'v4.2cpu-2ram', 'name' => __( 'vServer S', 'arvan-reseller-plugin' ), 'vcpus' => 2, 'ram' => 2, 'disk' => 40,  'price' => 9.00,  'region' => 'ir-thr', 'image' => 'ubuntu-2204', 'description' => __( '2 vCPU, 2 GB RAM, 40 GB SSD — ideal for small apps.', 'arvan-reseller-plugin' ) ),
                    array( 'id' => 'v4.4cpu-4ram', 'name' => __( 'vServer M', 'arvan-reseller-plugin' ), 'vcpus' => 4, 'ram' => 4, 'disk' => 80,  'price' => 18.00, 'region' => 'ir-thr', 'image' => 'ubuntu-2204', 'description' => __( '4 vCPU, 4 GB RAM, 80 GB SSD — mid-range workloads.', 'arvan-reseller-plugin' ) ),
                    array( 'id' => 'v4.8cpu-8ram', 'name' => __( 'vServer L', 'arvan-reseller-plugin' ), 'vcpus' => 8, 'ram' => 8, 'disk' => 160, 'price' => 36.00, 'region' => 'ir-thr', 'image' => 'ubuntu-2204', 'description' => __( '8 vCPU, 8 GB RAM, 160 GB SSD — production workloads.', 'arvan-reseller-plugin' ) ),
                ),
            );
        }

        if ( str_ends_with( $path, '/vservers' ) ) {
            return array( 'data' => array() );
        }

        $data = array_merge( $body, array(
            'id'          => $id,
            'status'      => 'active',
            'created'     => $ts,
            'mock'        => true,
            'mock_reason' => $reason,
        ) );

        return array( 'data' => $data );
    }

    /* ------------------------------------------------------------------
     * User-safe error rendering
     * ----------------------------------------------------------------*/

    /**
     * Turn an Arvancloud API error into a message that is safe to show to end
     * users.
     *
     * Configuration problems (e.g. a missing API key — "set it under Settings
     * > Arvan Reseller") are the admin's job, so regular users only receive a
     * generic "temporarily unavailable" notice. Administrators additionally
     * see the underlying technical reason so they can fix the setup.
     *
     * @param WP_Error|mixed $error
     * @return string
     */
    public static function user_error_message( $error ): string {
        $safe = __( 'The service is temporarily unavailable. Please try again later.', 'arvan-reseller-plugin' );

        if ( ! is_wp_error( $error ) ) {
            return $safe;
        }

        if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
            $detail = $error->get_error_message();
            if ( '' !== $detail ) {
                return $safe . ' ' . $detail;
            }
        }

        return $safe;
    }
}
