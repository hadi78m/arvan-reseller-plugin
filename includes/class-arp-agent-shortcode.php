<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Frontend chat interface for the Arvan Agent.
 *
 * Shortcode:  [arvan_agent_chat]
 *
 * Registers:
 * • A REST API endpoint  POST /arp/v1/chat
 * • An inline chat UI with RTL support, typing indicator, tool-call display
 * • Session persistence via localStorage (session_id)
 *
 * Security
 * ────────
 * • REST endpoint requires nonce verification: the standard `wp_rest` nonce is
 *   sent via the X-WP-Nonce header so core cookie authentication kicks in, and
 *   a second-layer arp_chat_nonce check runs inside the callback.
 * • Logged-in users only — get_current_user_id() for all operations.
 * • All input sanitised before passing to Agent Runner.
 */
final class Arvan_Reseller_Agent_Shortcode {

    private const REST_NAMESPACE = 'arp/v1';
    private const REST_ROUTE     = 'chat';

    /* =================================================================
     * Bootstrap
     * ================================================================*/

    public static function init(): void {
        add_shortcode( 'arvan_agent_chat', array( __CLASS__, 'render_shortcode' ) );
        add_action( 'rest_api_init', array( __CLASS__, 'register_rest_route' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
        add_action( 'wp_footer', array( __CLASS__, 'render_floating_widget' ) );
    }

    /* =================================================================
     * REST API Registration
     * ================================================================*/

    public static function register_rest_route(): void {
        register_rest_route(
            self::REST_NAMESPACE,
            '/' . self::REST_ROUTE,
            array(
                'methods'             => 'POST',
                'callback'            => array( __CLASS__, 'handle_chat_request' ),
                'permission_callback' => '__return_true', // Auth checked inside callback.
                'args'                => array(
                    'message'    => array(
                        'required'          => true,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_textarea_field',
                    ),
                    'session_id' => array(
                        'required'          => false,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'nonce'      => array(
                        'required'          => true,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            )
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/chat/reset',
            array(
                'methods'             => 'POST',
                'callback'            => array( __CLASS__, 'handle_reset_request' ),
                'permission_callback' => '__return_true', // Auth checked inside callback.
                'args'                => array(
                    'session_id' => array(
                        'required'          => false,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'nonce'      => array(
                        'required'          => true,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            )
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/chat/history',
            array(
                'methods'             => 'GET',
                'callback'            => array( __CLASS__, 'handle_history_request' ),
                'permission_callback' => '__return_true', // Auth checked inside callback.
                'args'                => array(
                    'session_id' => array(
                        'required'          => false,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'nonce'      => array(
                        'required'          => true,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            )
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/chat/unread',
            array(
                'methods'             => 'GET',
                'callback'            => array( __CLASS__, 'handle_unread_request' ),
                'permission_callback' => '__return_true', // Auth checked inside callback.
                'args'                => array(
                    'session_id' => array(
                        'required'          => false,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'nonce'      => array(
                        'required'          => true,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            )
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/chat/seen',
            array(
                'methods'             => 'POST',
                'callback'            => array( __CLASS__, 'handle_seen_request' ),
                'permission_callback' => '__return_true', // Auth checked inside callback.
                'args'                => array(
                    'nonce' => array(
                        'required'          => true,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            )
        );
    }

    /* =================================================================
     * REST API Callback
     * ================================================================*/

    public static function handle_chat_request( WP_REST_Request $request ): WP_REST_Response {
        // ── Authentication ───────────────────────────────────────
        if ( ! is_user_logged_in() ) {
            return new WP_REST_Response( array(
                'success' => false,
                'error'   => __( 'Please log in to use the chat.', 'arvan-reseller-plugin' ),
            ), 401 );
        }

        // ── Nonce verification ──────────────────────────────────
        $nonce = $request->get_param( 'nonce' );
        if ( ! wp_verify_nonce( $nonce, 'arp_chat_nonce' ) ) {
            return new WP_REST_Response( array(
                'success' => false,
                'error'   => __( 'Security check failed.', 'arvan-reseller-plugin' ),
            ), 403 );
        }

        // ── Input ───────────────────────────────────────────────
        $message    = $request->get_param( 'message' );
        $session_id = $request->get_param( 'session_id' ) ?? '';

        if ( '' === trim( $message ) ) {
            return new WP_REST_Response( array(
                'success' => false,
                'error'   => __( 'Message cannot be empty.', 'arvan-reseller-plugin' ),
            ), 400 );
        }

        // ── Run Agent ───────────────────────────────────────────
        $result = Arvan_Reseller_Agent_Runner::run( $message, $session_id );

        // ── Format response ─────────────────────────────────────
        $response = array(
            'success'    => true,
            'answer'     => $result['answer'] ?? '',
            'session_id' => $result['session_id'] ?? '',
            'iterations' => $result['iterations'] ?? 0,
        );

        if ( ! empty( $result['tool_calls'] ) ) {
            $response['tool_calls'] = array_map( function ( $tc ) {
                return array(
                    'tool'        => $tc['tool'] ?? '',
                    'arguments'   => $tc['arguments'] ?? array(),
                    'status'      => $tc['observation']['status'] ?? 'unknown',
                );
            }, $result['tool_calls'] );
        }

        if ( ! empty( $result['error'] ) ) {
            // Configuration hints (agent endpoint/key, API keys) are admin
            // tasks — end users just see that the assistant is unavailable.
            $response['error'] = ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) )
                ? $result['error']
                : __( 'The smart assistant is temporarily unavailable. Please try again later.', 'arvan-reseller-plugin' );
        }

        return new WP_REST_Response( $response, 200 );
    }

    /**
     * POST /arp/v1/chat/reset — clear the current session history and issue
     * a brand-new session_id so the user can start a fresh conversation.
     */
    public static function handle_reset_request( WP_REST_Request $request ): WP_REST_Response {
        // ── Authentication ───────────────────────────────────────
        if ( ! is_user_logged_in() ) {
            return new WP_REST_Response( array(
                'success' => false,
                'error'   => __( 'Please log in to use the chat.', 'arvan-reseller-plugin' ),
            ), 401 );
        }

        // ── Nonce verification ──────────────────────────────────
        $nonce = $request->get_param( 'nonce' );
        if ( ! wp_verify_nonce( $nonce, 'arp_chat_nonce' ) ) {
            return new WP_REST_Response( array(
                'success' => false,
                'error'   => __( 'Security check failed.', 'arvan-reseller-plugin' ),
            ), 403 );
        }

        // ── Clear current session (if any) and mint a fresh one ──
        $user_id    = get_current_user_id();
        $session_id = sanitize_text_field( (string) $request->get_param( 'session_id' ) );

        if ( '' !== $session_id ) {
            Arvan_Reseller_Agent_Runner::clear_session( $user_id, $session_id );
        }

        return new WP_REST_Response( array(
            'success'    => true,
            'session_id' => Arvan_Reseller_Agent_Runner::new_session_id(),
        ), 200 );
    }

    /**
     * GET /arp/v1/chat/history — return the stored conversation for a session
     * so the frontend can restore the chat after a page reload.
     *
     * User-isolated: history is read through load_session_history( user_id ),
     * so a session can only be read by the user who owns it.
     */
    public static function handle_history_request( WP_REST_Request $request ): WP_REST_Response {
        // ── Authentication ───────────────────────────────────────
        if ( ! is_user_logged_in() ) {
            return new WP_REST_Response( array(
                'success' => false,
                'error'   => __( 'Please log in to use the chat.', 'arvan-reseller-plugin' ),
            ), 401 );
        }

        // ── Nonce verification ──────────────────────────────────
        $nonce = $request->get_param( 'nonce' );
        if ( ! wp_verify_nonce( $nonce, 'arp_chat_nonce' ) ) {
            return new WP_REST_Response( array(
                'success' => false,
                'error'   => __( 'Security check failed.', 'arvan-reseller-plugin' ),
            ), 403 );
        }

        // ── Load history (user-isolated) ────────────────────────
        $session_id = sanitize_text_field( (string) $request->get_param( 'session_id' ) );
        $user_id    = get_current_user_id();

        $messages = array();
        if ( '' !== $session_id ) {
            $messages = Arvan_Reseller_Agent_Runner::load_session_history( $user_id, $session_id );
        }

        return new WP_REST_Response( array(
            'success'    => true,
            'session_id' => $session_id,
            'count'      => count( $messages ),
            'messages'   => $messages,
        ), 200 );
    }

    /**
     * GET /arp/v1/chat/unread — number of assistant messages the user has not
     * seen yet across ALL of the user's sessions (drives the badge on the
     * floating icon; $session_id is accepted but ignored).
     */
    public static function handle_unread_request( WP_REST_Request $request ): WP_REST_Response {
        // ── Authentication ───────────────────────────────────────
        if ( ! is_user_logged_in() ) {
            return new WP_REST_Response( array(
                'success' => false,
                'error'   => __( 'Please log in to use the chat.', 'arvan-reseller-plugin' ),
            ), 401 );
        }

        // ── Nonce verification ──────────────────────────────────
        $nonce = $request->get_param( 'nonce' );
        if ( ! wp_verify_nonce( $nonce, 'arp_chat_nonce' ) ) {
            return new WP_REST_Response( array(
                'success' => false,
                'error'   => __( 'Security check failed.', 'arvan-reseller-plugin' ),
            ), 403 );
        }

        $session_id = sanitize_text_field( (string) $request->get_param( 'session_id' ) );

        return new WP_REST_Response( array(
            'success' => true,
            'count'   => Arvan_Reseller_Agent_Runner::unread_count( get_current_user_id(), $session_id ),
        ), 200 );
    }

    /**
     * POST /arp/v1/chat/seen — mark all messages up to now as read for the
     * current user, so the floating-icon badge clears.
     */
    public static function handle_seen_request( WP_REST_Request $request ): WP_REST_Response {
        // ── Authentication ───────────────────────────────────────
        if ( ! is_user_logged_in() ) {
            return new WP_REST_Response( array(
                'success' => false,
                'error'   => __( 'Please log in to use the chat.', 'arvan-reseller-plugin' ),
            ), 401 );
        }

        // ── Nonce verification ──────────────────────────────────
        $nonce = $request->get_param( 'nonce' );
        if ( ! wp_verify_nonce( $nonce, 'arp_chat_nonce' ) ) {
            return new WP_REST_Response( array(
                'success' => false,
                'error'   => __( 'Security check failed.', 'arvan-reseller-plugin' ),
            ), 403 );
        }

        Arvan_Reseller_Agent_Runner::mark_seen( get_current_user_id() );

        return new WP_REST_Response( array(
            'success' => true,
            'count'   => 0,
        ), 200 );
    }

    /* =================================================================
     * Asset Enqueue
     * ================================================================*/

    public static function enqueue_assets(): void {
        // Only enqueue on pages that use the shortcode.
        global $post;
        if ( ! is_a( $post, 'WP_Post' ) || ! has_shortcode( $post->post_content, 'arvan_agent_chat' ) ) {
            return;
        }

        wp_register_style( 'arp-agent-chat', false );
        wp_enqueue_style( 'arp-agent-chat' );
        add_action( 'wp_head', array( __CLASS__, 'inject_chat_styles' ) );
    }

    /* =================================================================
     * Chat UI Styles (Sorkhab Design System) — RTL-aware
     * ================================================================*/

    public static function inject_chat_styles(): void {
        static $done = false;
        if ( $done ) return;
        $done = true;

        $direction = is_rtl() ? 'rtl' : 'ltr';
        ?>
        <style id="arp-agent-chat-styles">
            .arp-chat-wrap {
                font-family: Tahoma, 'Segoe UI', Arial, sans-serif;
                direction: <?php echo esc_attr( $direction ); ?>;
                max-width: 720px;
                margin: 1rem auto;
                background: #fff;
                border: 1px solid #dee2e6;
                border-radius: 12px;
                overflow: hidden;
                box-shadow: 0 4px 24px rgba(0,0,0,.08);
            }
            .arp-chat-header {
                background: #1c2836;
                color: #fff;
                padding: 1rem 1.25rem;
                display: flex;
                align-items: center;
                gap: .75rem;
            }
            .arp-chat-header .arp-avatar {
                width: 40px; height: 40px;
                background: #0066ff;
                border-radius: 50%;
                display: flex; align-items: center; justify-content: center;
                font-size: 1.2rem;
            }
            .arp-chat-header h4 { margin: 0; font-size: 1rem; }
            .arp-chat-header .arp-status-dot {
                width: 8px; height: 8px;
                background: #28a745;
                border-radius: 50%;
                margin-right: auto;
            }
            .arp-chat-reset {
                background: transparent;
                color: #fff;
                border: 1px solid rgba(255,255,255,.35);
                border-radius: 8px;
                padding: .3rem .7rem;
                font-size: .8rem;
                cursor: pointer;
                white-space: nowrap;
            }
            .arp-chat-reset:hover { background: rgba(255,255,255,.14); }
            .arp-chat-reset:disabled { opacity: .5; cursor: not-allowed; }
            .arp-chat-messages {
                min-height: 280px;
                max-height: 420px;
                overflow-y: auto;
                padding: 1rem;
                display: flex;
                flex-direction: column;
                gap: .75rem;
                background: #f8f9fa;
            }
            .arp-msg {
                max-width: 80%;
                padding: .6rem 1rem;
                border-radius: 12px;
                font-size: .9rem;
                line-height: 1.5;
                word-wrap: break-word;
                position: relative;
            }
            .arp-msg--user {
                align-self: flex-start;
                background: #0066ff;
                color: #fff;
                border-bottom-right-radius: 4px;
            }
            .arp-msg--assistant {
                align-self: flex-end;
                background: #fff;
                color: #212529;
                border: 1px solid #dee2e6;
                border-bottom-left-radius: 4px;
            }
            .arp-msg--tool {
                align-self: flex-end;
                background: #e9ecef;
                color: #495057;
                font-size: .8rem;
                font-family: 'Courier New', monospace;
                border-radius: 8px;
                max-width: 90%;
            }
            .arp-msg--tool .arp-tool-name {
                display: inline-block;
                background: #1c2836;
                color: #fff;
                padding: .1rem .4rem;
                border-radius: 4px;
                font-size: .75rem;
                margin-bottom: .25rem;
            }
            .arp-msg--error {
                align-self: center;
                background: #f8d7da;
                color: #721c24;
                border: 1px solid #dc3545;
                text-align: center;
                font-size: .85rem;
            }
            .arp-typing {
                align-self: flex-end;
                background: #fff;
                border: 1px solid #dee2e6;
                border-radius: 12px;
                padding: .6rem 1rem;
                display: none;
                gap: .3rem;
                align-items: center;
            }
            .arp-typing.active { display: flex; }
            .arp-typing span {
                width: 6px; height: 6px;
                background: #0066ff;
                border-radius: 50%;
                animation: arp-bounce .6s infinite alternate;
            }
            .arp-typing span:nth-child(2) { animation-delay: .2s; }
            .arp-typing span:nth-child(3) { animation-delay: .4s; }
            @keyframes arp-bounce { to { opacity: .3; transform: translateY(-4px); } }

            .arp-chat-input-wrap {
                display: flex;
                padding: .75rem;
                gap: .5rem;
                border-top: 1px solid #dee2e6;
                background: #fff;
            }
            .arp-chat-input {
                flex: 1;
                min-width: 0;
                padding: .6rem 1rem;
                border: 1px solid #dee2e6;
                border-radius: 8px;
                font-size: .9rem;
                font-family: inherit;
                resize: none;
                direction: <?php echo esc_attr( $direction ); ?>;
                outline: none;
            }
            .arp-chat-input:focus { border-color: #0066ff; }
            .arp-chat-send {
                background: #0066ff;
                color: #fff;
                border: none;
                border-radius: 8px;
                padding: .6rem 1.25rem;
                font-size: .9rem;
                cursor: pointer;
                white-space: nowrap;
            }
            .arp-chat-send:hover { background: #0052cc; }
            .arp-chat-send:disabled { opacity: .5; cursor: not-allowed; }
            .arp-msg-time {
                font-size: .68rem;
                color: #9ca3af;
                margin-top: .35rem;
                text-align: left;
                direction: ltr;
            }
            .arp-chat-launcher {
                position: fixed;
                bottom: 24px;
                right: 24px;
                z-index: 99990;
                width: 58px;
                height: 58px;
                border-radius: 50%;
                background: #0066ff;
                color: #fff;
                border: none;
                font-size: 1.6rem;
                cursor: pointer;
                box-shadow: 0 6px 20px rgba(0,0,0,.25);
                display: flex;
                align-items: center;
                justify-content: center;
                transition: transform .15s ease;
            }
            .arp-chat-launcher:hover { transform: scale(1.06); }
            .arp-chat-launcher .arp-chat-avatar-img {
                width: 70%;
                height: 70%;
                border-radius: 50%;
                object-fit: cover;
            }
            /* Default launcher icon is a pure-CSS chat bubble (borders drawn
               with currentColor). No SVG, no emoji font, no image — it renders
               identically on every browser/OS. The custom-avatar modifier hides
               it when an emoji/text/URL avatar is configured. */
            .arp-chat-launcher::before {
                content: "";
                position: absolute;
                width: 52%;
                height: 42%;
                border: 2.5px solid currentColor;
                border-radius: 45%;
                top: 46%;
                left: 50%;
                transform: translate(-50%, -50%);
            }
            .arp-chat-launcher::after {
                content: "";
                position: absolute;
                width: 7px;
                height: 7px;
                border-right: 2.5px solid currentColor;
                border-bottom: 2.5px solid currentColor;
                transform: rotate(45deg);
                top: 53%;
                left: 50%;
                margin-left: -3px;
                background: inherit;
            }
            .arp-chat-launcher--custom::before,
            .arp-chat-launcher--custom::after { display: none; }
            .arp-chat-avatar-fallback {
                line-height: 1;
            }
            /* Flashing ring when a new reply arrives in the background. */
            .arp-chat-launcher--flash { animation: arp-launcher-flash .9s ease-in-out 3; }
            @keyframes arp-launcher-flash {
                0%, 100% { box-shadow: 0 0 0 0 rgba(220,53,69,0); transform: scale(1); }
                50%      { box-shadow: 0 0 0 12px rgba(220,53,69,.45); transform: scale(1.12); }
            }
            /* Per-user personalization panel (drag + color), shown on
               right-click / long-press of the launcher. */
            .arp-chat-personalize {
                position: fixed;
                z-index: 99993;
                min-width: 215px;
                background: #fff;
                border: 1px solid #dee2e6;
                border-radius: 12px;
                box-shadow: 0 10px 30px rgba(0,0,0,.2);
                padding: .7rem .85rem;
                display: none;
                flex-direction: column;
                gap: .55rem;
                font-size: .82rem;
                color: #212529;
            }
            .arp-chat-personalize.arp-chat-personalize--show { display: flex; }
            .arp-chat-personalize label {
                display: flex;
                align-items: center;
                gap: .5rem;
                cursor: pointer;
                margin: 0;
            }
            .arp-chat-personalize input[type="color"] {
                width: 46px;
                height: 30px;
                padding: 0;
                border: 1px solid #dee2e6;
                border-radius: 6px;
                background: none;
                cursor: pointer;
            }
            .arp-chat-personalize .arp-personalize-btn {
                background: #f1f3f5;
                border: 1px solid #dee2e6;
                border-radius: 8px;
                padding: .35rem .6rem;
                font-size: .8rem;
                cursor: pointer;
                color: #212529;
            }
            .arp-chat-personalize .arp-personalize-btn:hover { background: #e9ecef; }
            .arp-chat-badge {
                position: absolute;
                top: -4px;
                right: -4px;
                min-width: 20px;
                height: 20px;
                padding: 0 5px;
                border-radius: 10px;
                background: #dc3545;
                color: #fff;
                font-size: .7rem;
                font-weight: 700;
                line-height: 20px;
                text-align: center;
                box-shadow: 0 0 0 2px #fff;
                display: none;
            }
            .arp-chat-launcher .arp-chat-badge.arp-chat-badge--show { display: block; }
            .arp-chat-popup {
                position: fixed;
                bottom: 92px;
                right: 24px;
                z-index: 99991;
                width: 400px;
                max-width: calc(100vw - 32px);
                box-shadow: 0 12px 40px rgba(0,0,0,.28);
                border-radius: 14px;
                overflow: hidden;
                background: #fff;
            }
            .arp-chat-popup .arp-chat-wrap {
                margin: 0;
                max-width: 100%;
                box-shadow: none;
                border: none;
            }
            /* Bottom-left variant (admin-configurable position). */
            .arp-launcher-left { left: 24px; right: auto !important; }
            .arp-popup-left { left: 24px; right: auto !important; }
            /* Guest (logged-out) popup CTA. */
            .arp-chat-guest-cta {
                padding: 1rem;
                border-top: 1px solid #dee2e6;
                background: #fff;
            }
            .arp-chat-login {
                display: block;
                text-align: center;
                background: #0066ff;
                color: #fff;
                text-decoration: none;
                padding: .7rem 1rem;
                border-radius: 8px;
                font-size: .95rem;
                font-weight: 600;
            }
            .arp-chat-login:hover { background: #0052cc; color: #fff; }
            @media (max-width: 640px) {
                .arp-chat-popup { right: 16px; left: 16px; width: auto; bottom: 84px; }
                .arp-chat-launcher { right: 16px; bottom: 16px; }
                .arp-launcher-left { left: 16px; right: auto !important; }
                .arp-popup-left { left: 16px; right: auto !important; }
            }
        </style>
        <?php
    }

    /* =================================================================
     * Shortcode Renderer
     * ================================================================*/

    public static function render_shortcode( array $atts = array() ): string {
        if ( ! is_user_logged_in() ) {
            return '<p>'
                . sprintf(
                    /* translators: %s: login page URL */
                    esc_html__( 'Please %slog in%s to use the smart chat.', 'arvan-reseller-plugin' ),
                    '<a href="' . esc_url( wp_login_url() ) . '">',
                    '</a>'
                )
                . '</p>';
        }

        // The smart-support page renders the full chat panel. The same panel is
        // reused by the floating chat icon on the other plugin pages.
        return self::render_chat_panel();
    }

    /**
     * Render the chat panel (header + messages + input + script).
     *
     * Used by [arvan_agent_chat] and by the floating chat icon. Exactly one
     * instance is rendered per page, so the element IDs stay unique.
     */
    public static function render_chat_panel(): string {
        $nonce      = wp_create_nonce( 'arp_chat_nonce' );
        $rest_nonce = wp_create_nonce( 'wp_rest' );

        ob_start();
        ?>
        <div class="arp-chat-wrap" dir="<?php echo esc_attr( is_rtl() ? 'rtl' : 'ltr' ); ?>" id="arp-agent-chat">
            <!-- Header -->
            <div class="arp-chat-header">
                <div class="arp-avatar">🤖</div>
                <h4><?php esc_html_e( 'Arvan Smart Assistant', 'arvan-reseller-plugin' ); ?></h4>
                <div class="arp-status-dot"></div>
                <button type="button" class="arp-chat-reset" id="arp-chat-history" title="<?php esc_attr_e( 'Show or hide the conversation history.', 'arvan-reseller-plugin' ); ?>" aria-pressed="false" style="display:none;">📜 <?php esc_html_e( 'History', 'arvan-reseller-plugin' ); ?></button>
                <button type="button" class="arp-chat-reset" id="arp-chat-reset" title="<?php esc_attr_e( 'Start a new conversation. The current chat history will be cleared.', 'arvan-reseller-plugin' ); ?>">🔄 <?php esc_html_e( 'New Chat', 'arvan-reseller-plugin' ); ?></button>
            </div>

            <!-- Messages -->
            <div class="arp-chat-messages" id="arp-chat-messages">
                <div class="arp-msg arp-msg--assistant">
                    <?php esc_html_e( 'Hello! 👋 I\'m the Arvan Smart Assistant. I can help you manage your services and wallet. How can I help you?', 'arvan-reseller-plugin' ); ?>
                </div>
                <!-- Typing indicator -->
                <div class="arp-typing" id="arp-typing">
                    <span></span><span></span><span></span>
                </div>
            </div>

            <!-- Input -->
            <div class="arp-chat-input-wrap">
                <textarea
                    class="arp-chat-input"
                    id="arp-chat-input"
                    rows="1"
                    placeholder="<?php esc_attr_e( 'Type your message...', 'arvan-reseller-plugin' ); ?>"
                ></textarea>
                <button class="arp-chat-send" id="arp-chat-send"><?php esc_html_e( 'Send', 'arvan-reseller-plugin' ); ?></button>
            </div>
        </div>

        <script>
        (function(){
            var wrap      = document.getElementById('arp-agent-chat');
            var messages  = document.getElementById('arp-chat-messages');
            var input     = document.getElementById('arp-chat-input');
            var sendBtn   = document.getElementById('arp-chat-send');
            var typing    = document.getElementById('arp-typing');
            var nonce     = <?php echo wp_json_encode( $nonce ); ?>;
            var restNonce = <?php echo wp_json_encode( $rest_nonce ); ?>;
            var restUrl   = <?php echo wp_json_encode( rest_url( 'arp/v1/chat' ) ); ?>;
            var resetUrl  = <?php echo wp_json_encode( rest_url( 'arp/v1/chat/reset' ) ); ?>;
            var historyUrl = <?php echo wp_json_encode( rest_url( 'arp/v1/chat/history' ) ); ?>;
            var resetBtn   = document.getElementById('arp-chat-reset');
            var historyBtn = document.getElementById('arp-chat-history');
            var sessionId  = localStorage.getItem('arp_session_id') || '';
            var historyVisible = false;
            var historyLoaded  = false;
            var welcomeMsg  = messages.querySelector('.arp-msg');
            var historyLabel = <?php echo wp_json_encode( __( 'History', 'arvan-reseller-plugin' ) ); ?>;
            var i18n = {
                errorProcessing: <?php echo wp_json_encode( __( 'Error processing server response.', 'arvan-reseller-plugin' ) ); ?>,
                unknownError: <?php echo wp_json_encode( __( 'Unknown error.', 'arvan-reseller-plugin' ) ); ?>,
                connectionError: <?php echo wp_json_encode( __( 'Connection error.', 'arvan-reseller-plugin' ) ); ?>,
                confirmReset: <?php echo wp_json_encode( __( 'Start a new conversation? The current chat history will be cleared.', 'arvan-reseller-plugin' ) ); ?>
            };

            // Sound preference is shared with the floating widget
            // (localStorage key arp_chat_sound, default on).
            var soundEnabled = true;
            try { soundEnabled = (localStorage.getItem('arp_chat_sound') || '1') !== '0'; } catch(e) {}

            // Tiny Web Audio two-tone chime — no audio file needed.
            function playSound() {
                if (!soundEnabled) return;
                try {
                    var AC = window.AudioContext || window.webkitAudioContext;
                    if (!AC) return;
                    var ctx = new AC();
                    var now = ctx.currentTime;
                    [0, 0.18].forEach(function(delay, i) {
                        var osc  = ctx.createOscillator();
                        var gain = ctx.createGain();
                        osc.type = 'sine';
                        osc.frequency.value = i === 0 ? 880 : 660;
                        gain.gain.setValueAtTime(0.0001, now + delay);
                        gain.gain.exponentialRampToValueAtTime(0.16, now + delay + 0.02);
                        gain.gain.exponentialRampToValueAtTime(0.0001, now + delay + 0.24);
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now + delay);
                        osc.stop(now + delay + 0.26);
                    });
                } catch(e) {}
            }

            // Flash the browser tab title so a background tab gets noticed.
            function flashTitle() {
                var orig = document.title;
                var flash = <?php echo wp_json_encode( '🔔 ' . __( 'New reply', 'arvan-reseller-plugin' ) ); ?>;
                var flag = false;
                var iv = setInterval(function() {
                    document.title = flag ? orig : flash;
                    flag = !flag;
                }, 900);
                setTimeout(function() { clearInterval(iv); document.title = orig; }, 5200);
            }

            // Called when an assistant reply arrives while the page is in a
            // background tab, so the user notices it even when not watching.
            function notifyBackground() {
                playSound();
                flashTitle();
            }

            function scrollToBottom() {
                messages.scrollTop = messages.scrollHeight;
            }

            function formatTime(ts) {
                if (!ts) return '';
                var m = String(ts).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
                if (!m) return String(ts);
                return m[1] + '/' + m[2] + '/' + m[3] + ' ' + m[4] + ':' + m[5];
            }

            function clearMessages(keepWelcome) {
                var msgs = messages.querySelectorAll('.arp-msg');
                for (var i = 0; i < msgs.length; i++) {
                    if (keepWelcome && msgs[i] === welcomeMsg) continue;
                    msgs[i].remove();
                }
            }

            function addMessage(role, content, toolCalls, time) {
                var div = document.createElement('div');
                div.className = 'arp-msg arp-msg--' + role;

                if (role === 'tool') {
                    var parsed = {};
                    try { parsed = JSON.parse(content); } catch(e) {}
                    var toolName = parsed.tool || 'tool';
                    var status   = parsed.status || 'unknown';
                    div.innerHTML = '<span class="arp-tool-name">' + escHtml(toolName) + ' [' + escHtml(status) + ']</span>';
                } else {
                    div.textContent = content;
                }

                if (time) {
                    var t = document.createElement('div');
                    t.className = 'arp-msg-time';
                    t.textContent = formatTime(time);
                    div.appendChild(t);
                }

                messages.insertBefore(div, typing);
                scrollToBottom();
            }

            function addError(msg) {
                var div = document.createElement('div');
                div.className = 'arp-msg arp-msg--error';
                div.textContent = msg;
                messages.insertBefore(div, typing);
                scrollToBottom();
            }

            function escHtml(s) {
                var d = document.createElement('div');
                d.appendChild(document.createTextNode(s));
                return d.innerHTML;
            }

            function showConversation() {
                messages.style.display = '';
                historyVisible = true;
                if (historyBtn) {
                    historyBtn.style.display = '';
                    historyBtn.setAttribute('aria-pressed', 'true');
                }
            }

            function toggleHistory() {
                if (historyVisible) {
                    messages.style.display = 'none';
                    historyVisible = false;
                    if (historyBtn) historyBtn.setAttribute('aria-pressed', 'false');
                    return;
                }
                // History is only loaded (and shown) when the user clicks the
                // button — after a reload the chat starts empty.
                if (!historyLoaded) {
                    loadHistory();
                    return;
                }
                showConversation();
                scrollToBottom();
            }

            // Fetch the stored conversation (user-isolated on the server) and
            // rebuild the message list. Only called when History is clicked.
            function loadHistory() {
                var url = historyUrl + '?session_id=' + encodeURIComponent(sessionId) + '&nonce=' + encodeURIComponent(nonce);
                var xhr = new XMLHttpRequest();
                xhr.open('GET', url, true);
                xhr.setRequestHeader('X-WP-Nonce', restNonce);
                xhr.onreadystatechange = function() {
                    if (xhr.readyState !== 4) return;
                    var res = null;
                    try { res = JSON.parse(xhr.responseText); } catch(e) { return; }
                    if (!res || !res.success) return;

                    var msgs = res.messages || [];
                    if (!msgs.length) {
                        // Session exists but has no messages — nothing to show.
                        if (historyBtn) historyBtn.style.display = 'none';
                        historyVisible = false;
                        historyLoaded = true;
                        return;
                    }

                    // Rebuild from the stored history to avoid duplicating
                    // messages that were already added live on this page.
                    clearMessages(true);
                    for (var i = 0; i < msgs.length; i++) {
                        var m = msgs[i];
                        if (!m || typeof m.content !== 'string') continue;
                        addMessage(m.role === 'user' ? 'user' : (m.role === 'tool' ? 'tool' : 'assistant'), m.content, null, m.created_at || '');
                    }

                    historyLoaded = true;
                    showConversation();

                    // Show the session message count on the History button.
                    var count = res.count || msgs.length;
                    if (historyBtn) historyBtn.textContent = '📜 ' + historyLabel + ' (' + count + ')';
                    scrollToBottom();
                };
                xhr.send();
            }

            function sendMessage() {
                var text = input.value.trim();
                if (!text) return;

                // Sending a message makes the conversation visible again.
                if (!historyVisible) showConversation();

                addMessage('user', text);
                input.value = '';
                input.style.height = 'auto';
                sendBtn.disabled = true;
                typing.classList.add('active');
                scrollToBottom();

                var xhr = new XMLHttpRequest();
                xhr.open('POST', restUrl, true);
                xhr.setRequestHeader('Content-Type', 'application/json');
                xhr.setRequestHeader('X-WP-Nonce', restNonce);
                xhr.onreadystatechange = function() {
                    if (xhr.readyState !== 4) return;
                    typing.classList.remove('active');
                    sendBtn.disabled = false;

                    try {
                        var res = JSON.parse(xhr.responseText);
                    } catch(e) {
                        addError(i18n.errorProcessing);
                        return;
                    }

                    if (!res.success) {
                        addError(res.error || i18n.unknownError);
                        return;
                    }

                    // Save session ID.
                    if (res.session_id) {
                        sessionId = res.session_id;
                        localStorage.setItem('arp_session_id', sessionId);
                    }

                    // Show tool calls.
                    if (res.tool_calls && res.tool_calls.length) {
                        for (var i = 0; i < res.tool_calls.length; i++) {
                            addMessage('tool', JSON.stringify(res.tool_calls[i]));
                        }
                    }

                    // Show answer.
                    if (res.answer) {
                        addMessage('assistant', res.answer);
                        // The user switched to another tab — let them know the
                        // reply is ready (sound + flashing title).
                        if (document.hidden) {
                            notifyBackground();
                        }
                    }
                };
                xhr.onerror = function() {
                    typing.classList.remove('active');
                    sendBtn.disabled = false;
                    addError(i18n.connectionError);
                };

                xhr.send(JSON.stringify({
                    message: text,
                    session_id: sessionId,
                    nonce: nonce
                }));
            }

            function resetChat() {
                if (!confirm(i18n.confirmReset)) return;
                resetBtn.disabled = true;

                var xhr = new XMLHttpRequest();
                xhr.open('POST', resetUrl, true);
                xhr.setRequestHeader('Content-Type', 'application/json');
                xhr.setRequestHeader('X-WP-Nonce', restNonce);
                xhr.onreadystatechange = function() {
                    if (xhr.readyState !== 4) return;
                    resetBtn.disabled = false;

                    try {
                        var res = JSON.parse(xhr.responseText);
                    } catch(e) {
                        return;
                    }

                    if (!res.success) {
                        addError(res.error || i18n.unknownError);
                        return;
                    }

                    // Fresh session + clear the message list (welcome bubble stays).
                    sessionId = res.session_id || '';
                    localStorage.setItem('arp_session_id', sessionId);

                    clearMessages(true);
                    historyLoaded = false;
                    // No history in a brand-new conversation — hide the History button.
                    if (historyBtn) {
                        historyBtn.style.display = 'none';
                        historyBtn.textContent = '📜 ' + historyLabel;
                        historyBtn.setAttribute('aria-pressed', 'false');
                    }
                    historyVisible = false;
                    messages.style.display = '';
                    scrollToBottom();
                };
                xhr.onerror = function() {
                    resetBtn.disabled = false;
                    addError(i18n.connectionError);
                };

                xhr.send(JSON.stringify({
                    session_id: sessionId,
                    nonce: nonce
                }));
            }

            resetBtn.addEventListener('click', resetChat);
            if (historyBtn) historyBtn.addEventListener('click', toggleHistory);
            sendBtn.addEventListener('click', sendMessage);
            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    sendMessage();
                }
            });

            // Auto-resize textarea.
            input.addEventListener('input', function() {
                this.style.height = 'auto';
                this.style.height = Math.min(this.scrollHeight, 120) + 'px';
            });

            // A stored session may have history — show the History button, but
            // keep the chat empty until the user actually clicks it.
            if (sessionId && historyBtn) {
                historyBtn.style.display = '';
            }
            scrollToBottom();
        })();
        </script>
        <?php
        return ob_get_clean();
    }

    /* =================================================================
     * Floating chat icon (bottom-right corner)
     * ================================================================*/

    /**
     * Render a floating smart-support chat icon on every plugin page except
     * the smart-support chat page itself, when the admin has enabled it.
     *
     * Hooked on wp_footer. Clicking the icon opens an inline chat popup so the
     * user can talk to the assistant from anywhere in the store. Logged-out
     * visitors get a compact popup with a "Login to chat" button instead.
     *
     * The launcher look (corner, color, size, avatar) is configurable in the
     * admin under Agent API (Smart Support). A red badge shows the number of
     * unread assistant replies (across ALL of the user's sessions) while the
     * popup is closed.
     *
     * Per-user personalization (saved in localStorage):
     *  • drag the launcher anywhere with the pointer (position persisted);
     *  • right-click / long-press the launcher → color picker + sound toggle +
     *    "reset" panel.
     * When a new reply arrives while the popup is closed, the launcher plays a
     * short sound and flashes so the user notices it in the background.
     *
     * The default icon is the plain-text 💬 emoji (no SVG, no external font)
     * so it renders on every browser/OS; admins can override it with any
     * emoji, short text, or image URL in the settings.
     */
    public static function render_floating_widget(): void {
        if ( ! (bool) get_option( 'arp_chat_icon_enabled', 1 ) ) {
            return;
        }
        // Plugin pages only, and never on the chat page itself.
        if ( ! self::is_plugin_page() || self::is_chat_page() ) {
            return;
        }

        // Ensure the chat styles exist on pages without the shortcode.
        self::inject_chat_styles();

        // ── Admin-configurable launcher appearance ──────────────
        $position = (string) get_option( 'arp_chat_icon_position', 'bottom-right' );
        $color    = (string) get_option( 'arp_chat_icon_color', '#0066ff' );
        $size     = max( 36, min( 96, (int) get_option( 'arp_chat_icon_size', 58 ) ) );
        $avatar   = (string) get_option( 'arp_chat_icon_avatar', '💬' );

        $is_left      = 'bottom-left' === $position;
        $launcher_cls = 'arp-chat-launcher' . ( $is_left ? ' arp-launcher-left' : '' );
        $popup_cls    = 'arp-chat-popup' . ( $is_left ? ' arp-popup-left' : '' );
        $launcher_style = sprintf(
            'background:%1$s;color:#fff;width:%2$dpx;height:%2$dpx;font-size:%3$dpx;',
            esc_attr( $color ),
            $size,
            (int) round( $size * 0.4 )
        );

        // The launcher ALWAYS shows an icon. The default is a pure-CSS chat
        // bubble drawn on ::before/::after — zero dependencies (no SVG, no
        // emoji font, no image, no JS). Admins can still override it with any
        // emoji/text or an image URL; a broken image falls back to the CSS
        // bubble in the widget script.
        $avatar = trim( $avatar );
        $is_default_icon = ( '' === $avatar || '💬' === $avatar );
        if ( $is_default_icon ) {
            $avatar_html = ''; // CSS bubble only.
        } elseif ( preg_match( '#^https?://#i', $avatar ) ) {
            $avatar_html = '<img class="arp-chat-avatar-img" src="' . esc_url( $avatar ) . '" alt="" />';
        } else {
            $avatar_html = '<span class="arp-chat-avatar-fallback">' . esc_html( $avatar ) . '</span>';
        }
        if ( ! $is_default_icon ) {
            $launcher_cls .= ' arp-chat-launcher--custom';
        }

        $logged_in = is_user_logged_in();
        $dir       = is_rtl() ? 'rtl' : 'ltr';
        $nonce     = wp_create_nonce( 'arp_chat_nonce' );
        $rest_nonce = wp_create_nonce( 'wp_rest' );
        ?>
        <button type="button" class="<?php echo esc_attr( $launcher_cls ); ?>" id="arp-chat-launcher" aria-expanded="false" aria-label="<?php esc_attr_e( 'Open smart support chat', 'arvan-reseller-plugin' ); ?>" style="<?php echo esc_attr( $launcher_style ); ?>">
            <?php echo $avatar_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <span class="arp-chat-badge" id="arp-chat-badge"></span>
        </button>
        <div class="<?php echo esc_attr( $popup_cls ); ?>" id="arp-chat-popup" style="display:none;" dir="<?php echo esc_attr( $dir ); ?>">
            <?php
            if ( $logged_in ) {
                echo self::render_chat_panel(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } else {
                echo self::render_guest_panel(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            ?>
        </div>
        <div class="arp-chat-personalize" id="arp-chat-personalize" dir="<?php echo esc_attr( $dir ); ?>">
            <label for="arp-launcher-color">🎨 <?php esc_html_e( 'Icon color', 'arvan-reseller-plugin' ); ?> <input type="color" id="arp-launcher-color" value="<?php echo esc_attr( $color ); ?>" /></label>
            <label for="arp-chat-sound-toggle"><input type="checkbox" id="arp-chat-sound-toggle" checked="checked" /> 🔔 <?php esc_html_e( 'Sound alerts', 'arvan-reseller-plugin' ); ?></label>
            <label for="arp-chat-notif-toggle"><input type="checkbox" id="arp-chat-notif-toggle" checked="checked" /> 📣 <?php esc_html_e( 'System notifications', 'arvan-reseller-plugin' ); ?></label>
            <button type="button" class="arp-personalize-btn" id="arp-launcher-reset">↺ <?php esc_html_e( 'Reset position and color', 'arvan-reseller-plugin' ); ?></button>
        </div>
        <script>
        (function(){
            var launcher = document.getElementById('arp-chat-launcher');
            var popup    = document.getElementById('arp-chat-popup');
            var badge    = document.getElementById('arp-chat-badge');
            var personalize = document.getElementById('arp-chat-personalize');
            var colorInput  = document.getElementById('arp-launcher-color');
            var soundToggle = document.getElementById('arp-chat-sound-toggle');
            var resetBtn    = document.getElementById('arp-launcher-reset');
            if (!launcher || !popup) return;

            var loggedIn = <?php echo $logged_in ? 'true' : 'false'; ?>;
            var nonce     = <?php echo wp_json_encode( $nonce ); ?>;
            var restNonce = <?php echo wp_json_encode( $rest_nonce ); ?>;
            var unreadUrl = <?php echo wp_json_encode( rest_url( 'arp/v1/chat/unread' ) ); ?>;
            var seenUrl   = <?php echo wp_json_encode( rest_url( 'arp/v1/chat/seen' ) ); ?>;
            var adminColor = <?php echo wp_json_encode( $color ); ?>;

            var POS_KEY   = 'arp_launcher_pos';
            var COLOR_KEY = 'arp_launcher_color';
            var SOUND_KEY = 'arp_chat_sound';
            var NOTIF_KEY = 'arp_chat_notif';
            var notifTitle = <?php echo wp_json_encode( __( 'New reply', 'arvan-reseller-plugin' ) ); ?>;
            var notifBody  = <?php echo wp_json_encode( __( 'You have a new reply from the smart support assistant.', 'arvan-reseller-plugin' ) ); ?>;

            // Keep the icon readable: white on dark backgrounds, dark on light
            // ones — so a custom light color can never make the icon vanish.
            function isLightColor(hex) {
                var c = String(hex || '').replace('#', '');
                if (c.length === 3) c = c[0] + c[0] + c[1] + c[1] + c[2] + c[2];
                if (!/^[0-9a-fA-F]{6}$/.test(c)) return false;
                var r = parseInt(c.substr(0, 2), 16);
                var g = parseInt(c.substr(2, 2), 16);
                var b = parseInt(c.substr(4, 2), 16);
                return (0.299 * r + 0.587 * g + 0.114 * b) > 150;
            }
            function applyIconColor(bg) {
                launcher.style.color = isLightColor(bg) ? '#1c2836' : '#ffffff';
            }

            function readStore(key)   { try { return localStorage.getItem(key); } catch(e) { return null; } }
            function writeStore(key, v) { try { localStorage.setItem(key, v); } catch(e) {} }
            function removeStore(key) { try { localStorage.removeItem(key); } catch(e) {} }

            /* ── Per-user look (color) ─────────────────────────── */
            var currentColor = readStore(COLOR_KEY) || adminColor;
            if (readStore(COLOR_KEY)) {
                launcher.style.background = currentColor;
            }
            applyIconColor(currentColor);
            if (colorInput) colorInput.value = currentColor;

            /* ── Custom image avatar: if it fails to load, restore the built-in
                 CSS bubble so the launcher is never empty. The error event can
                 fire before the listener attaches (cached/instant failures), so
                 also check img.complete right away. ── */
            var avatarImg = launcher.querySelector('.arp-chat-avatar-img');
            function restoreBuiltinIcon() {
                if (!avatarImg) return;
                if (avatarImg.remove) avatarImg.remove();
                avatarImg = null;
                launcher.classList.remove('arp-chat-launcher--custom');
            }
            if (avatarImg) {
                avatarImg.addEventListener('error', restoreBuiltinIcon);
                if (avatarImg.complete && avatarImg.naturalWidth === 0) restoreBuiltinIcon();
            }

            /* ── Per-user position (drag) ──────────────────────── */
            var pos = null;
            try { pos = JSON.parse(readStore(POS_KEY) || 'null'); } catch(e) { pos = null; }
            if (pos && typeof pos.left === 'number' && typeof pos.top === 'number') {
                launcher.style.left   = pos.left + 'px';
                launcher.style.top    = pos.top + 'px';
                launcher.style.right  = 'auto';
                launcher.style.bottom = 'auto';
            }

            /* ── Sound + system-notification preferences (shared) ─ */
            var soundEnabled = readStore(SOUND_KEY) !== '0';
            if (soundToggle) soundToggle.checked = soundEnabled;
            var notifEnabled = readStore(NOTIF_KEY) !== '0';
            var notifToggle  = document.getElementById('arp-chat-notif-toggle');
            if (notifToggle) notifToggle.checked = notifEnabled;

            function setBadge(count) {
                if (!badge) return;
                var show = loggedIn && popup.style.display === 'none' && count > 0;
                if (show) {
                    badge.textContent = count > 99 ? '99+' : String(count);
                    badge.classList.add('arp-chat-badge--show');
                } else {
                    badge.classList.remove('arp-chat-badge--show');
                }
            }

            /* ── Background notification: sound + flashing icon ─── */
            function playSound() {
                if (!soundEnabled) return;
                try {
                    var AC = window.AudioContext || window.webkitAudioContext;
                    if (!AC) return;
                    var ctx = new AC();
                    var now = ctx.currentTime;
                    [0, 0.18].forEach(function(delay, i) {
                        var osc  = ctx.createOscillator();
                        var gain = ctx.createGain();
                        osc.type = 'sine';
                        osc.frequency.value = i === 0 ? 880 : 660;
                        gain.gain.setValueAtTime(0.0001, now + delay);
                        gain.gain.exponentialRampToValueAtTime(0.16, now + delay + 0.02);
                        gain.gain.exponentialRampToValueAtTime(0.0001, now + delay + 0.24);
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now + delay);
                        osc.stop(now + delay + 0.26);
                    });
                } catch(e) {}
            }

            function flashLauncher() {
                if (!launcher) return;
                launcher.classList.remove('arp-chat-launcher--flash');
                void launcher.offsetWidth; // restart the animation
                launcher.classList.add('arp-chat-launcher--flash');
            }

            /* ── Browser system notification (background tabs) ──── */
            function requestNotifPermission() {
                if (!notifEnabled || !('Notification' in window)) return;
                if (Notification.permission === 'default') {
                    try { Notification.requestPermission(); } catch(e) {}
                }
            }
            function notifySystem() {
                if (!notifEnabled || !('Notification' in window)) return;
                if (Notification.permission !== 'granted') {
                    // Ask on the next launcher click (user gesture).
                    requestNotifPermission();
                    return;
                }
                try {
                    var n = new Notification(notifTitle, {
                        body: notifBody,
                        tag: 'arp-chat',
                        silent: true // the launcher sound is played separately
                    });
                    n.onclick = function() {
                        try { window.focus(); } catch(e) {}
                        openPopup();
                        n.close();
                    };
                } catch(e) {}
            }

            var lastUnread  = 0;
            var notifiedFor = 0;
            var firstPoll   = true;

            function handleUnreadCount(count) {
                if (count === 0) {
                    notifiedFor = 0; // everything seen — allow notifying again later
                }
                if (!firstPoll && count > lastUnread && count > notifiedFor) {
                    notifiedFor = count;
                    if (popup.style.display === 'none') {
                        playSound();
                        flashLauncher();
                        // Only bother the user with a system notification when
                        // the tab itself is in the background.
                        if (document.hidden) notifySystem();
                    }
                }
                firstPoll = false;
                lastUnread = count;
                setBadge(count);
            }

            function markSeen() {
                if (!loggedIn) return;
                var x = new XMLHttpRequest();
                x.open('POST', seenUrl, true);
                x.setRequestHeader('Content-Type', 'application/json');
                x.setRequestHeader('X-WP-Nonce', restNonce);
                x.send(JSON.stringify({ nonce: nonce }));
            }

            function refreshUnread() {
                if (!loggedIn) return;
                // While the popup is open the user is reading — no badge/poll.
                if (popup.style.display !== 'none') return;
                var sid = localStorage.getItem('arp_session_id') || '';
                var x = new XMLHttpRequest();
                x.open('GET', unreadUrl + '?session_id=' + encodeURIComponent(sid) + '&nonce=' + encodeURIComponent(nonce), true);
                x.setRequestHeader('X-WP-Nonce', restNonce);
                x.onreadystatechange = function() {
                    if (x.readyState !== 4) return;
                    var count = 0;
                    try {
                        var res = JSON.parse(x.responseText);
                        count = res && res.success ? (res.count || 0) : 0;
                    } catch(e) { count = 0; }
                    handleUnreadCount(count);
                };
                x.send();
            }

            /* ── Popup placement (follows the launcher position) ── */
            function openPopup() {
                popup.style.display = 'block';
                launcher.setAttribute('aria-expanded', 'true');
                var lr = launcher.getBoundingClientRect();
                var vw = window.innerWidth;
                var vh = window.innerHeight;
                var pw = Math.min(popup.offsetWidth || 400, vw - 32);
                var ph = popup.offsetHeight || 500;
                if (lr.right >= pw + 16) {
                    popup.style.right = (vw - lr.right) + 'px';
                    popup.style.left  = '';
                } else {
                    popup.style.left  = Math.max(16, Math.min(lr.left, vw - pw - 16)) + 'px';
                    popup.style.right = '';
                }
                var belowSpace = vh - lr.bottom - 12;
                var aboveSpace = lr.top - 12;
                if (belowSpace >= ph) {
                    popup.style.top    = (lr.bottom + 12) + 'px';
                    popup.style.bottom = '';
                } else if (aboveSpace >= ph) {
                    popup.style.bottom = (vh - lr.top + 12) + 'px';
                    popup.style.top    = '';
                } else {
                    popup.style.bottom = Math.max(8, vh - lr.top + 12) + 'px';
                    popup.style.top    = '';
                }
                closePersonalize();
            }

            function closePopup() {
                popup.style.display = 'none';
                launcher.setAttribute('aria-expanded', 'false');
            }

            function togglePopup() {
                if (popup.style.display !== 'none') {
                    closePopup();
                } else {
                    openPopup();
                }
                // Opening or closing the popup means the conversation was seen.
                markSeen();
                setBadge(0);
            }

            /* ── Drag to move the launcher (per-user, saved) ────── */
            var drag = null;
            var suppressClick = false;

            launcher.addEventListener('pointerdown', function(e) {
                if (e.pointerType === 'mouse' && e.button !== 0) return;
                var rect = launcher.getBoundingClientRect();
                drag = {
                    startX: e.clientX,
                    startY: e.clientY,
                    startLeft: pos ? pos.left : rect.left,
                    startTop:  pos ? pos.top : rect.top,
                    moved: false
                };
                try { launcher.setPointerCapture(e.pointerId); } catch(err) {}
                e.preventDefault();
            });

            launcher.addEventListener('pointermove', function(e) {
                if (!drag) return;
                var dx = e.clientX - drag.startX;
                var dy = e.clientY - drag.startY;
                if (!drag.moved && Math.abs(dx) < 4 && Math.abs(dy) < 4) return;
                drag.moved = true;
                var size = launcher.offsetWidth;
                var left = Math.max(8, Math.min(drag.startLeft + dx, window.innerWidth  - size - 8));
                var top  = Math.max(8, Math.min(drag.startTop  + dy, window.innerHeight - size - 8));
                launcher.style.left   = left + 'px';
                launcher.style.top    = top + 'px';
                launcher.style.right  = 'auto';
                launcher.style.bottom = 'auto';
            });

            launcher.addEventListener('pointerup', function() {
                if (!drag) return;
                var wasMoved = drag.moved;
                drag = null;
                if (wasMoved) {
                    suppressClick = true;
                    pos = {
                        left: parseFloat(launcher.style.left) || 0,
                        top:  parseFloat(launcher.style.top)  || 0
                    };
                    writeStore(POS_KEY, JSON.stringify(pos));
                }
            });

            launcher.addEventListener('click', function() {
                if (suppressClick) { suppressClick = false; return; }
                togglePopup();
                requestNotifPermission(); // ask on the first user gesture
            });

            /* ── Personalization panel (right-click / long-press) ─ */
            function openPersonalize() {
                if (!personalize) return;
                var lr = launcher.getBoundingClientRect();
                var vw = window.innerWidth;
                var vh = window.innerHeight;
                var pw = personalize.offsetWidth  || 215;
                var ph = personalize.offsetHeight || 130;
                personalize.classList.add('arp-chat-personalize--show');
                personalize.style.left = Math.max(8, Math.min(lr.right - pw, vw - pw - 8)) + 'px';
                personalize.style.top  = Math.max(8, Math.min(lr.bottom + 8, vh - ph - 8)) + 'px';
            }
            function closePersonalize() {
                if (personalize) personalize.classList.remove('arp-chat-personalize--show');
            }

            launcher.addEventListener('contextmenu', function(e) {
                e.preventDefault();
                if (personalize && personalize.classList.contains('arp-chat-personalize--show')) {
                    closePersonalize();
                } else {
                    openPersonalize();
                }
            });

            document.addEventListener('click', function(e) {
                if (!personalize || !personalize.classList.contains('arp-chat-personalize--show')) return;
                if (personalize === e.target || (personalize.contains && personalize.contains(e.target))) return;
                closePersonalize();
            });

            if (colorInput) {
                colorInput.addEventListener('input', function() {
                    currentColor = this.value;
                    launcher.style.background = currentColor;
                    applyIconColor(currentColor);
                    writeStore(COLOR_KEY, currentColor);
                });
            }

            if (soundToggle) {
                soundToggle.addEventListener('change', function() {
                    soundEnabled = this.checked;
                    writeStore(SOUND_KEY, soundEnabled ? '1' : '0');
                });
            }

            if (notifToggle) {
                notifToggle.addEventListener('change', function() {
                    notifEnabled = this.checked;
                    writeStore(NOTIF_KEY, notifEnabled ? '1' : '0');
                    if (notifEnabled) requestNotifPermission();
                });
            }

            if (resetBtn) {
                resetBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    removeStore(POS_KEY);
                    removeStore(COLOR_KEY);
                    removeStore(SOUND_KEY);
                    removeStore(NOTIF_KEY);
                    window.location.reload();
                });
            }

            // Poll for new assistant replies while the popup is closed.
            setInterval(refreshUnread, 30000);
            refreshUnread();
        })();
        </script>
        <?php
    }

    /**
     * Compact popup for logged-out visitors: a short welcome message and a
     * "Login to chat" button. Guests can't chat until they sign in.
     */
    public static function render_guest_panel(): string {
        $login_url = function_exists( 'get_permalink' ) ? get_permalink() : home_url();

        ob_start();
        ?>
        <div class="arp-chat-wrap arp-chat-guest" dir="<?php echo esc_attr( is_rtl() ? 'rtl' : 'ltr' ); ?>">
            <div class="arp-chat-header">
                <div class="arp-avatar">🤖</div>
                <h4><?php esc_html_e( 'Arvan Smart Assistant', 'arvan-reseller-plugin' ); ?></h4>
                <div class="arp-status-dot"></div>
            </div>
            <div class="arp-chat-messages">
                <div class="arp-msg arp-msg--assistant">
                    <?php esc_html_e( 'Hello! 👋 Please log in to chat with the smart support assistant.', 'arvan-reseller-plugin' ); ?>
                </div>
            </div>
            <div class="arp-chat-guest-cta">
                <a class="arp-chat-login" href="<?php echo esc_url( wp_login_url( $login_url ) ); ?>">🔐 <?php esc_html_e( 'Login to chat', 'arvan-reseller-plugin' ); ?></a>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * True when the current page contains the [arvan_agent_chat] shortcode.
     */
    private static function is_chat_page(): bool {
        global $post;
        return is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'arvan_agent_chat' );
    }

    /**
     * True when the current page is one of the plugin's frontend pages
     * (any page that renders an arvan_* shortcode).
     */
    private static function is_plugin_page(): bool {
        global $post;
        if ( ! is_a( $post, 'WP_Post' ) ) {
            return false;
        }
        $tags = array(
            'arvan_products',
            'arvan_order',
            'arvan_my_services',
            'arvan_cdn',
            'arvan_object_storage',
            'arvan_vps',
            'arvan_wallet',
            'arvan_agent_chat',
        );
        foreach ( $tags as $tag ) {
            if ( has_shortcode( $post->post_content, $tag ) ) {
                return true;
            }
        }
        return false;
    }
}
