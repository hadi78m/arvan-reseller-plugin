<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Tool definitions and execution layer for LLM function calling.
 *
 * Provides:
 * • get_tool_definitions() — OpenAI / Gemini compatible JSON schema array.
 * • execute_tool( $name, $args ) — Dispatches to existing plugin classes
 *   and returns a structured Observation array.
 *
 * Security
 * ────────
 * • Every tool enforces user isolation via get_current_user_id().
 * • Domain inputs are sanitised through Arvan_Reseller_Arvan_Api::sanitize_domain().
 * • All arguments are sanitised before being passed to downstream classes.
 */
final class Arvan_Reseller_Agent_Tools {

    /* =================================================================
     * Tool Schema Definitions (OpenAI function-calling format)
     *
     * Also compatible with:
     * • Google Gemini  function_declarations
     * • Anthropic       tool_use
     * • OSS / local     any JSON-Schema-aware agent
     * ================================================================*/

    /**
     * Return the full list of available tool schemas.
     *
     * @return array<int, array{
     *     type: string,
     *     function: array{
     *         name: string,
     *         description: string,
     *         parameters: array
     *     }
     * }>
     */
    public static function get_tool_definitions(): array {
        return array(
            /* ── arvan_create_service ──────────────────────────── */
            array(
                'type'     => 'function',
                'function' => array(
                    'name'        => 'arvan_create_service',
                    'description' => 'Provision a new Arvancloud service (vServer). Debits the user wallet, calls the Arvancloud API, and links the resource to the user account.',
                    'parameters'  => array(
                        'type'       => 'object',
                        'properties' => array(
                            'domain' => array(
                                'type'        => 'string',
                                'description' => 'The domain or hostname for the service. Will be sanitised (lowercase, Punycode).',
                            ),
                            'product_type' => array(
                                'type'        => 'string',
                                'description' => 'Product type label, e.g. "vServer S", "vServer M", "vServer L".',
                                'enum'        => array( 'vServer S', 'vServer M', 'vServer L' ),
                            ),
                        ),
                        'required' => array( 'domain', 'product_type' ),
                    ),
                ),
            ),

            /* ── arvan_deactivate_service ──────────────────────── */
            array(
                'type'     => 'function',
                'function' => array(
                    'name'        => 'arvan_deactivate_service',
                    'description' => 'Deactivate (suspend) an Arvancloud service by setting its domain status to "deactive" via the PUT domains/{domain}/status endpoint.',
                    'parameters'  => array(
                        'type'       => 'object',
                        'properties' => array(
                            'domain' => array(
                                'type'        => 'string',
                                'description' => 'The domain or hostname of the service to deactivate.',
                            ),
                        ),
                        'required' => array( 'domain' ),
                    ),
                ),
            ),

            /* ── wallet_get_balance ────────────────────────────── */
            array(
                'type'     => 'function',
                'function' => array(
                    'name'        => 'wallet_get_balance',
                    'description' => 'Retrieve the current wallet balance for the authenticated user.',
                    'parameters'  => array(
                        'type'       => 'object',
                        'properties' => new \stdClass(), // Empty object — no parameters.
                        'required'   => array(),
                    ),
                ),
            ),

            /* ── wallet_charge_mock ────────────────────────────── */
            array(
                'type'     => 'function',
                'function' => array(
                    'name'        => 'wallet_charge_mock',
                    'description' => 'Simulate a wallet top-up by crediting the authenticated user\'s virtual wallet with the specified amount. NEVER credit the wallet unless the user has explicitly confirmed the exact amount in their latest message: first call this tool with confirmed=false to request confirmation, then — only after the user explicitly agrees — call it again with confirmed=true and the same amount.',
                    'parameters'  => array(
                        'type'       => 'object',
                        'properties' => array(
                            'amount' => array(
                                'type'        => 'number',
                                'description' => 'The amount to credit (must be positive and within the admin-configured per-request maximum).',
                                'minimum'     => 0.01,
                            ),
                            'confirmed' => array(
                                'type'        => 'boolean',
                                'description' => 'Must be true ONLY when the user explicitly confirmed the charge in their latest message.',
                            ),
                        ),
                        'required' => array( 'amount', 'confirmed' ),
                    ),
                ),
            ),
        );
    }

    /* =================================================================
     * Tool Execution Dispatcher
     * ================================================================*/

    /**
     * Execute a tool by name and return a structured Observation.
     *
     * @param string $tool_name  One of the names from get_tool_definitions().
     * @param array  $args       Arguments supplied by the LLM.
     * @return array{status: string, tool: string, result: mixed, error?: string}
     */
    public static function execute_tool( string $tool_name, array $args ): array {
        // All tools require an authenticated user.
        if ( ! is_user_logged_in() ) {
            return self::observation( $tool_name, 'error', null, __( 'Authentication required. Please log in.', 'arvan-reseller-plugin' ) );
        }

        $user_id = get_current_user_id();

        switch ( $tool_name ) {
            case 'arvan_create_service':
                return self::tool_create_service( $user_id, $args );

            case 'arvan_deactivate_service':
                return self::tool_deactivate_service( $args );

            case 'wallet_get_balance':
                return self::tool_get_balance( $user_id );

            case 'wallet_charge_mock':
                return self::tool_charge_mock( $user_id, $args );

            default:
                return self::observation( $tool_name, 'error', null, sprintf( __( 'Unknown tool: %s', 'arvan-reseller-plugin' ), sanitize_text_field( $tool_name ) ) );
        }
    }

    /* =================================================================
     * Individual Tool Implementations
     * ================================================================*/

    /**
     * arvan_create_service — provision a new vServer.
     */
    private static function tool_create_service( int $user_id, array $args ): array {
        $domain       = sanitize_text_field( wp_unslash( $args['domain'] ?? '' ) );
        $product_type = sanitize_text_field( wp_unslash( $args['product_type'] ?? '' ) );

        if ( '' === $domain || '' === $product_type ) {
            return self::observation( 'arvan_create_service', 'error', null, __( 'Both "domain" and "product_type" are required.', 'arvan-reseller-plugin' ) );
        }

        // Sanitise domain.
        $clean_domain = Arvan_Reseller_Arvan_Api::sanitize_domain( $domain );
        if ( '' === $clean_domain ) {
            return self::observation( 'arvan_create_service', 'error', null, sprintf( __( 'Invalid domain: %s', 'arvan-reseller-plugin' ), $domain ) );
        }

        // Look up product pricing from the catalogue.
        $catalogue = self::product_catalogue();
        $product   = null;
        foreach ( $catalogue as $p ) {
            if ( $p['name'] === $product_type ) {
                $product = $p;
                break;
            }
        }

        if ( ! $product ) {
            return self::observation( 'arvan_create_service', 'error', null, sprintf( __( 'Unknown product type: %s', 'arvan-reseller-plugin' ), $product_type ) );
        }

        $margin = (float) get_option( 'arp_margin_percentage', 0 );
        $cost   = round( $product['base_price'] * ( 1 + $margin / 100 ), 4 );

        // Provision via Services class (debit → API → DB).
        $result = Arvan_Reseller_Services::provision(
            $user_id,
            $product_type,
            array(
                'name'     => $clean_domain,
                'plan_id'  => $product['plan_id'],
                'region'   => $product['region'],
                'image_id' => $product['image_id'],
            ),
            $cost
        );

        if ( is_wp_error( $result ) ) {
            // Configuration hints (e.g. a missing API key) are admin-only.
            return self::observation( 'arvan_create_service', 'error', null, Arvan_Reseller_Arvan_Api::user_error_message( $result ) );
        }

        return self::observation( 'arvan_create_service', 'success', array(
            'service_id'   => $result['id'],
            'resource_id'  => $result['resource_id'],
            'product_type' => $result['product_type'],
            'status'       => $result['status'],
            'cost_charged' => $cost,
            'domain'       => $clean_domain,
        ) );
    }

    /**
     * arvan_deactivate_service — PUT domains/{domain}/status {status: deactive}.
     */
    private static function tool_deactivate_service( array $args ): array {
        $domain = sanitize_text_field( wp_unslash( $args['domain'] ?? '' ) );

        if ( '' === $domain ) {
            return self::observation( 'arvan_deactivate_service', 'error', null, __( '"domain" parameter is required.', 'arvan-reseller-plugin' ) );
        }

        $clean_domain = Arvan_Reseller_Arvan_Api::sanitize_domain( $domain );
        if ( '' === $clean_domain ) {
            return self::observation( 'arvan_deactivate_service', 'error', null, sprintf( __( 'Invalid domain: %s', 'arvan-reseller-plugin' ), $domain ) );
        }

        $result = Arvan_Reseller_Arvan_Api::deactivate_domain( $clean_domain );

        if ( is_wp_error( $result ) ) {
            // Configuration hints (e.g. a missing API key) are admin-only.
            return self::observation( 'arvan_deactivate_service', 'error', null, Arvan_Reseller_Arvan_Api::user_error_message( $result ) );
        }

        return self::observation( 'arvan_deactivate_service', 'success', array(
            'domain' => $clean_domain,
            'status' => 'deactive',
            'api_response' => $result,
        ) );
    }

    /**
     * wallet_get_balance — return the current wallet balance.
     */
    private static function tool_get_balance( int $user_id ): array {
        $balance = Arvan_Reseller_Wallet::get_balance( $user_id );

        if ( null === $balance ) {
            // Auto-create wallet if it doesn't exist.
            Arvan_Reseller_Wallet::ensure_wallet( $user_id );
            $balance = '0.0000';
        }

        return self::observation( 'wallet_get_balance', 'success', array(
            'user_id' => $user_id,
            'balance' => $balance,
        ) );
    }

    /**
     * wallet_charge_mock — credit the wallet with a simulated payment.
     */
    private static function tool_charge_mock( int $user_id, array $args ): array {
        // 1. Admin toggle: agent-performed top-ups can be disabled entirely.
        if ( ! (bool) get_option( 'arp_agent_charge_enabled', 1 ) ) {
            return self::observation( 'wallet_charge_mock', 'error', null, __( 'Wallet top-ups through the assistant are disabled by the administrator.', 'arvan-reseller-plugin' ) );
        }

        $amount = (float) ( $args['amount'] ?? 0 );

        if ( $amount <= 0 ) {
            return self::observation( 'wallet_charge_mock', 'error', null, __( 'Amount must be a positive number.', 'arvan-reseller-plugin' ) );
        }

        // 2. Admin-configured per-request amount cap (0 = unlimited).
        $max = (float) get_option( 'arp_agent_charge_max', 100 );
        if ( $max > 0 && $amount > $max ) {
            return self::observation( 'wallet_charge_mock', 'error', null, sprintf( __( 'Amount exceeds the allowed maximum of %1$s units per request.', 'arvan-reseller-plugin' ), $max ) );
        }

        // 3. Explicit user confirmation in the current message. The tool is
        // only allowed to credit when called with confirmed=true; otherwise it
        // returns a confirm_required observation so the model asks the user.
        $confirmed = ! empty( $args['confirmed'] );
        if ( ! $confirmed ) {
            return self::observation( 'wallet_charge_mock', 'confirm_required', null,
                sprintf( __( 'Confirmation required: ask the user to explicitly confirm charging %1$s units, then call wallet_charge_mock again with confirmed=true and the same amount.', 'arvan-reseller-plugin' ), $amount )
            );
        }

        $result = Arvan_Reseller_Wallet::credit(
            $user_id,
            $amount,
            'Agent simulated top-up',
            'agent_topup'
        );

        if ( is_wp_error( $result ) ) {
            return self::observation( 'wallet_charge_mock', 'error', null, $result->get_error_message() );
        }

        $new_balance = Arvan_Reseller_Wallet::get_balance( $user_id );

        return self::observation( 'wallet_charge_mock', 'success', array(
            'user_id'     => $user_id,
            'amount'      => $amount,
            'new_balance' => $new_balance,
        ) );
    }

    /* =================================================================
     * Helpers
     * ================================================================*/

    /**
     * Build a standardised observation array.
     *
     * @param string      $tool_name
     * @param string      $status    'success' or 'error'.
     * @param mixed       $result    Payload on success.
     * @param string|null $error     Error message on failure.
     * @return array
     */
    private static function observation( string $tool_name, string $status, $result = null, ?string $error = null ): array {
        $obs = array(
            'status' => $status,
            'tool'   => $tool_name,
            'result' => $result,
        );

        if ( null !== $error ) {
            $obs['error'] = $error;
        }

        return $obs;
    }

    /**
     * Hardcoded product catalogue (mirrors Arvan_Reseller_Products).
     *
     * @return array<int, array>
     */
    private static function product_catalogue(): array {
        return array(
            array(
                'slug'     => 'vs-s',
                'name'     => 'vServer S',
                'plan_id'  => 'v4.2cpu-2ram',
                'region'   => 'ir-thr',
                'image_id' => 'ubuntu-2204',
                'base_price' => 9.00,
            ),
            array(
                'slug'     => 'vs-m',
                'name'     => 'vServer M',
                'plan_id'  => 'v4.4cpu-4ram',
                'region'   => 'ir-thr',
                'image_id' => 'ubuntu-2204',
                'base_price' => 18.00,
            ),
            array(
                'slug'     => 'vs-l',
                'name'     => 'vServer L',
                'plan_id'  => 'v4.8cpu-8ram',
                'region'   => 'ir-thr',
                'image_id' => 'ubuntu-2204',
                'base_price' => 36.00,
            ),
        );
    }
}
