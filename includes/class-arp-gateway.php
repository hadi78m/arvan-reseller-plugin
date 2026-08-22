<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Frontend shortcode: Wallet dashboard + transaction history.
 *
 * Design System: Sorkhab (https://sorkhab.arvancloud.ir)
 * Components: Section, Button, Input/Field, Toast, Table, Pagination, Badge
 */
final class Arvan_Reseller_Gateway {

    private const PER_PAGE = 10;

    public static function init(): void {
        add_shortcode( 'arvan_wallet', array( __CLASS__, 'render_shortcode' ) );
        add_action( 'wp_head', array( __CLASS__, 'inject_styles' ) );
    }

    /* ================================================================
     * Sorkhab Design System — Tailwind CSS CDN + Theme
     * ================================================================ */
    public static function inject_styles(): void {
        static $done = false;
        if ( $done ) return;
        $done = true;

        // All styles (tokens, components, Tailwind utilities, responsive)
        // are now served from assets/arp-frontend.css — no inline CSS
        // or Tailwind CDN needed.
        ?>
        <style id="arp-sorkhab-extra">
            /* Table scroll hint on mobile */
            @media (max-width: 768px) {
                .arp-table-scroll { position: relative; }
                .arp-table-scroll::after {
                    content: '← →'; position: absolute; right: 8px; top: 8px;
                    font-size: 10px; color: #9ca3af; background: rgba(255,255,255,.9);
                    padding: 2px 6px; border-radius: 4px; pointer-events: none;
                }
            }
        </style>
        <?php
    }

    /* ================================================================
     * Shortcode Dispatcher
     * ================================================================ */
    public static function render_shortcode( array $atts = array() ): string {
        if ( ! is_user_logged_in() ) {
            return self::render_login_required();
        }
        $user_id = get_current_user_id();
        self::handle_topup( $user_id );
        $atts = shortcode_atts( array( 'mode' => 'dashboard' ), $atts, 'arvan_wallet' );
        $mode = sanitize_text_field( $atts['mode'] );
        if ( isset( $_GET['arp_mode'] ) && 'history' === sanitize_text_field( wp_unslash( $_GET['arp_mode'] ) ) ) {
            $mode = 'history';
        }
        ob_start();
        if ( 'history' === $mode ) {
            self::render_history( $user_id );
        } else {
            self::render_dashboard( $user_id );
        }
        return ob_get_clean();
    }

    /* ================================================================
     * Section Component — Sorkhab Pattern
     * Anatomy: Header (Icon + Title + Badges + Actions) + Body
     * ================================================================ */
    private static function section_open( string $icon, string $title, string $caption = '', string $badge = '' ): string {
        $dir = is_rtl() ? 'rtl' : 'ltr';
        $html  = '<div class="arp-card-wrap arp arp-sorkhab-container font-sorkhab ' . esc_attr( $dir ) . '" dir="' . esc_attr( $dir ) . '">';
        $html .= '<div class="w-full">';
        $html .= '<div class="bg-white border border-gray-200 rounded-section shadow-card overflow-hidden">';
        // Header
        $html .= '<div class="arp-section-header-flex flex flex-col sm:flex-row sm:items-center sm:justify-between px-6 py-5 border-b border-gray-100 bg-gray-50/50 gap-3">';
        $html .= '<div class="flex items-center gap-3">';
        $html .= '<span class="text-xl flex-shrink-0">' . $icon . '</span>';
        $html .= '<div>';
        $html .= '<div class="flex items-center gap-2">';
        $html .= '<h3 class="text-dark-800 text-lg font-bold m-0">' . esc_html( $title ) . '</h3>';
        if ( $badge ) {
            $html .= '<span class="inline-flex items-center px-2 py-0.5 rounded-badge text-[10px] font-semibold bg-primary-100 text-primary-700">' . esc_html( $badge ) . '</span>';
        }
        $html .= '</div>';
        if ( $caption ) {
            $html .= '<p class="text-gray-400 text-xs mt-0.5 m-0">' . esc_html( $caption ) . '</p>';
        }
        $html .= '</div></div>';
        // Actions slot (right side of header)
        $html .= '<div class="arp-section-actions flex items-center gap-2"></div>';
        $html .= '</div>';
        // Body
        $html .= '<div class="px-6 py-5">';
        return $html;
    }

    private static function section_close(): string {
        return '</div></div></div></div>';
    }

    /* ================================================================
     * Button Components — Sorkhab Design System
     * https://sorkhab.arvancloud.ir/components/button/
     *
     * Sizes:
     *   md: h-40px, px-16px, py-10px, radius-12px, icon-20px
     *   sm: h-32px, px-16px, py-6px,  radius-8px,  icon-20px
     *
     * Variants: upgrade, primary, secondary, ghost, tertiary,
     *           primary-danger, tertiary-danger, ghost-danger
     *
     * Stroke: 1px across all variants (present or invisible)
     * ================================================================ */

    /* ── Base classes (shared) ──────────────────────────────── */
    private static function btn_base( string $extra = '' ): string {
        return 'inline-flex items-center justify-center gap-2 font-semibold transition-all cursor-pointer no-underline ' . $extra;
    }

    /* ── Medium (default): h-40px, radius-12px ─────────────── */
    private static function btn_md_classes(): string {
        return 'h-10 px-4 py-[10px] text-sm leading-5';
    }

    /* ── Small: h-32px, radius-8px ─────────────────────────── */
    private static function btn_sm_classes(): string {
        return 'h-8 px-4 py-[6px] text-xs leading-4 rounded-lg';
    }

    /* ── upgrade ── Only for plan upgrade CTAs ──────────────── */
    private static function btn_upgrade( string $text, string $href = '', string $extra = '' ): string {
        $classes = self::btn_base( 'bg-gradient-to-r from-primary-500 to-primary-600 hover:from-primary-600 hover:to-primary-700 active:from-primary-700 active:to-primary-800 text-white font-bold shadow-btn hover:shadow-lg rounded-xl border-0 ' . self::btn_md_classes() . ' ' . $extra );
        if ( $href ) {
            return '<a href="' . esc_url( $href ) . '" class="' . $classes . '">' . $text . '</a>';
        }
        return '<button type="submit" class="' . $classes . '">' . $text . '</button>';
    }

    /* ── primary ── Main CTA ───────────────────────────────── */
    private static function btn_primary( string $text, string $extra = '', string $attrs = '' ): string {
        $classes = self::btn_base( 'bg-primary-500 hover:bg-primary-600 active:bg-primary-700 text-white shadow-sm hover:shadow-btn rounded-xl border-0 ' . self::btn_md_classes() . ' ' . $extra );
        return '<button type="submit" class="' . $classes . '"' . ( '' !== $attrs ? ' ' . $attrs : '' ) . '>' . $text . '</button>';
    }

    /* ── secondary ── Secondary action ─────────────────────── */
    private static function btn_secondary( string $text, string $href = '', string $extra = '' ): string {
        $classes = self::btn_base( 'bg-white text-gray-700 font-medium border border-gray-200 hover:bg-gray-50 active:bg-gray-100 rounded-xl ' . self::btn_md_classes() . ' ' . $extra );
        if ( $href ) {
            return '<a href="' . esc_url( $href ) . '" class="' . $classes . '">' . $text . '</a>';
        }
        return '<button type="button" class="' . $classes . '">' . $text . '</button>';
    }

    /* ── ghost ── Low-importance (Cancel, dismiss) ─────────── */
    private static function btn_ghost( string $text, string $href = '', string $extra = '' ): string {
        $classes = self::btn_base( 'bg-transparent text-gray-500 font-medium border border-transparent hover:bg-gray-100 active:bg-gray-200 rounded-xl ' . self::btn_md_classes() . ' ' . $extra );
        if ( $href ) {
            return '<a href="' . esc_url( $href ) . '" class="' . $classes . '">' . $text . '</a>';
        }
        return '<button type="button" class="' . $classes . '">' . $text . '</button>';
    }

    /* ── tertiary ── Low-emphasis, can be independent ──────── */
    private static function btn_tertiary( string $text, string $href = '', string $extra = '' ): string {
        $classes = self::btn_base( 'bg-gray-100 text-gray-600 font-medium border border-transparent hover:bg-gray-200 active:bg-gray-300 rounded-xl ' . self::btn_md_classes() . ' ' . $extra );
        if ( $href ) {
            return '<a href="' . esc_url( $href ) . '" class="' . $classes . '">' . $text . '</a>';
        }
        return '<button type="button" class="' . $classes . '">' . $text . '</button>';
    }

    /* ── primary-danger ── Destructive primary ─────────────── */
    private static function btn_danger( string $text, string $extra = '' ): string {
        $classes = self::btn_base( 'bg-danger-500 hover:bg-danger-600 active:bg-danger-700 text-white shadow-sm hover:shadow-lg rounded-xl border-0 ' . self::btn_md_classes() . ' ' . $extra );
        return '<button type="submit" class="' . $classes . '">' . $text . '</button>';
    }

    /* ── tertiary-danger ── Low-emphasis destructive ────────── */
    private static function btn_tertiary_danger( string $text, string $href = '', string $extra = '' ): string {
        $classes = self::btn_base( 'bg-danger-50 text-danger-700 font-medium border border-danger-200 hover:bg-danger-100 active:bg-danger-200 rounded-xl ' . self::btn_md_classes() . ' ' . $extra );
        if ( $href ) {
            return '<a href="' . esc_url( $href ) . '" class="' . $classes . '">' . $text . '</a>';
        }
        return '<button type="button" class="' . $classes . '">' . $text . '</button>';
    }

    /* ── ghost-danger ── Minimal destructive ────────────────── */
    private static function btn_ghost_danger( string $text, string $extra = '' ): string {
        $classes = self::btn_base( 'bg-transparent text-danger-600 font-medium border border-transparent hover:bg-danger-50 active:bg-danger-100 rounded-xl ' . self::btn_md_classes() . ' ' . $extra );
        return '<button type="button" class="' . $classes . '">' . $text . '</button>';
    }

    /* ── Small variants (32px, radius-8px) ─────────────────── */
    private static function btn_primary_sm( string $text, string $extra = '' ): string {
        $classes = self::btn_base( 'bg-primary-500 hover:bg-primary-600 active:bg-primary-700 text-white shadow-sm hover:shadow-btn rounded-lg border-0 ' . self::btn_sm_classes() . ' ' . $extra );
        return '<button type="submit" class="' . $classes . '">' . $text . '</button>';
    }

    private static function btn_secondary_sm( string $text, string $href = '', string $extra = '' ): string {
        $classes = self::btn_base( 'bg-white text-gray-600 font-medium border border-gray-200 hover:bg-gray-50 active:bg-gray-100 rounded-lg ' . self::btn_sm_classes() . ' ' . $extra );
        if ( $href ) {
            return '<a href="' . esc_url( $href ) . '" class="' . $classes . '">' . $text . '</a>';
        }
        return '<button type="button" class="' . $classes . '">' . $text . '</button>';
    }

    private static function btn_ghost_sm( string $text, string $href = '', string $extra = '' ): string {
        $classes = self::btn_base( 'bg-transparent text-gray-500 font-medium border border-transparent hover:bg-gray-100 active:bg-gray-200 rounded-lg ' . self::btn_sm_classes() . ' ' . $extra );
        if ( $href ) {
            return '<a href="' . esc_url( $href ) . '" class="' . $classes . '">' . $text . '</a>';
        }
        return '<button type="button" class="' . $classes . '">' . $text . '</button>';
    }

    private static function btn_tertiary_sm( string $text, string $href = '', string $extra = '' ): string {
        $classes = self::btn_base( 'bg-gray-100 text-gray-600 font-medium border border-transparent hover:bg-gray-200 active:bg-gray-300 rounded-lg ' . self::btn_sm_classes() . ' ' . $extra );
        if ( $href ) {
            return '<a href="' . esc_url( $href ) . '" class="' . $classes . '">' . $text . '</a>';
        }
        return '<button type="button" class="' . $classes . '">' . $text . '</button>';
    }

    /* ================================================================
     * Input / Field Component — Sorkhab Pattern
     * Always inside a Field wrapper with label, hint, error
     * Sizes: sm (32px), md (40px), lg (48px)
     * ================================================================ */
    private static function field_input( string $name, string $label, string $type = 'text', string $placeholder = '', string $hint = '', string $prefix = '', string $suffix = '' ): string {
        $id = 'arp-' . esc_attr( $name );
        $html  = '<div class="space-y-1.5">';
        $html .= '<label for="' . $id . '" class="block text-xs font-semibold text-dark-700">' . esc_html( $label ) . '</label>';
        $html .= '<div class="flex items-center">';
        if ( $prefix ) {
            $html .= '<span class="h-10 px-3 bg-gray-50 border border-r-0 border-gray-200 rounded-l-btn text-sm text-gray-500 flex items-center">' . esc_html( $prefix ) . '</span>';
        }
        $html .= '<input type="' . esc_attr( $type ) . '" id="' . $id . '" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( $placeholder ) . '" '
               . 'class="h-10 px-3 border border-gray-200 text-sm bg-white transition-all w-full'
               . ( $prefix ? ' rounded-r-btn' : ' rounded-btn' )
               . ( $suffix ? ' rounded-r-none' : '' )
               . '" />';
        if ( $suffix ) {
            $html .= '<span class="h-10 px-3 bg-gray-50 border border-l-0 border-gray-200 rounded-r-btn text-sm text-gray-500 flex items-center">' . esc_html( $suffix ) . '</span>';
        }
        $html .= '</div>';
        if ( $hint ) {
            $html .= '<p class="text-xs text-gray-400 m-0">' . esc_html( $hint ) . '</p>';
        }
        $html .= '</div>';
        return $html;
    }

    /* ================================================================
     * Toast Component — Sorkhab Pattern
     * Anatomy: Icon + Title + Message + (Optional Action + Close)
     * Types: success, error, warning
     * ================================================================ */
    private static function toast( string $type, string $title, string $message = '' ): string {
        $icons = array( 'success' => '✅', 'error' => '❌', 'warning' => '⚠️' );
        $colors = array(
            'success' => 'bg-success-50 border-success-200 text-success-800',
            'error'   => 'bg-danger-50 border-danger-200 text-danger-800',
            'warning' => 'bg-warning-50 border-warning-200 text-warning-800',
        );
        $icon  = $icons[ $type ] ?? 'ℹ️';
        $color = $colors[ $type ] ?? 'bg-primary-50 border-primary-200 text-primary-800';

        $html  = '<div role="alert" aria-live="polite" class="flex items-start gap-3 px-4 py-3 rounded-btn border text-sm ' . $color . '">';
        $html .= '<span class="text-base flex-shrink-0 mt-0.5">' . $icon . '</span>';
        $html .= '<div class="flex-1 min-w-0">';
        $html .= '<p class="font-semibold m-0">' . esc_html( $title ) . '</p>';
        if ( $message ) {
            $html .= '<p class="text-xs opacity-80 mt-0.5 m-0">' . esc_html( $message ) . '</p>';
        }
        $html .= '</div>';
        $html .= '</div>';
        return $html;
    }

    /* ================================================================
     * Table Component — Sorkhab Pattern
     * Responsive wrapper + striped rows + hover
     * ================================================================ */
    private static function table_open( array $columns ): string {
        $html  = '<div class="arp-table-scroll border border-gray-100 rounded-section overflow-hidden">';
        $html .= '<table class="w-full text-sm">';
        $html .= '<thead><tr class="bg-dark-800 text-white">';
        foreach ( $columns as $col ) {
            $html .= '<th class="px-4 py-3 text-right font-semibold text-xs uppercase tracking-wider">' . esc_html( $col ) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        return $html;
    }

    private static function table_row( array $cells, int $index, string $extra_class = '' ): string {
        $bg = $index % 2 === 0 ? 'bg-white' : 'bg-gray-50/50';
        $html  = '<tr class="' . $bg . ' hover:bg-primary-50/50 transition ' . $extra_class . '">';
        foreach ( $cells as $cell ) {
            $html .= '<td class="px-4 py-3 border-b border-gray-100 text-gray-600 text-sm">' . $cell . '</td>';
        }
        $html .= '</tr>';
        return $html;
    }

    private static function table_close(): string {
        return '</tbody></table></div>';
    }

    /* ================================================================
     * Pagination Component — Sorkhab Pattern
     * Max 7 items visible, with ellipsis
     * ================================================================ */
    private static function pagination( int $current, int $total, string $base_url ): string {
        if ( $total <= 1 ) return '';
        $start = max( 1, $current - 2 );
        $end   = min( $total, $current + 2 );
        if ( $start > 1 ) $start = $start + 1; // reserve space for first page + ellipsis
        if ( $end < $total ) $end = $end - 1; // reserve space for last page + ellipsis

        $html  = '<nav aria-label="Pagination" class="flex items-center justify-between pt-4 border-t border-gray-100">';
        // Info
        $html .= '<span class="text-xs text-gray-400">' . sprintf( esc_html__( 'Page %d of %d', 'arvan-reseller-plugin' ), $current, $total ) . '</span>';
        // Controls
        $html .= '<div class="flex items-center gap-1">';
        // Previous
        if ( $current > 1 ) {
            $html .= '<a href="' . esc_url( add_query_arg( 'arp_page', $current - 1, $base_url ) ) . '" class="h-8 min-w-[32px] px-2 border border-gray-200 rounded-btn text-xs text-gray-600 hover:bg-gray-50 transition no-underline flex items-center justify-center" aria-label="Previous">‹</a>';
        } else {
            $html .= '<span class="h-8 min-w-[32px] px-2 border border-gray-100 rounded-btn text-xs text-gray-300 flex items-center justify-center">‹</span>';
        }
        // Page 1
        $html .= self::pagination_item( 1, $current, $base_url );
        if ( $start > 2 ) {
            $html .= '<span class="h-8 min-w-[32px] flex items-center justify-center text-xs text-gray-400">…</span>';
        }
        // Middle pages
        for ( $p = max( 2, $start ); $p <= min( $total - 1, $end ); $p++ ) {
            $html .= self::pagination_item( $p, $current, $base_url );
        }
        if ( $end < $total - 1 ) {
            $html .= '<span class="h-8 min-w-[32px] flex items-center justify-center text-xs text-gray-400">…</span>';
        }
        // Last page
        if ( $total > 1 ) {
            $html .= self::pagination_item( $total, $current, $base_url );
        }
        // Next
        if ( $current < $total ) {
            $html .= '<a href="' . esc_url( add_query_arg( 'arp_page', $current + 1, $base_url ) ) . '" class="h-8 min-w-[32px] px-2 border border-gray-200 rounded-btn text-xs text-gray-600 hover:bg-gray-50 transition no-underline flex items-center justify-center" aria-label="Next">›</a>';
        } else {
            $html .= '<span class="h-8 min-w-[32px] px-2 border border-gray-100 rounded-btn text-xs text-gray-300 flex items-center justify-center">›</span>';
        }
        $html .= '</div></nav>';
        return $html;
    }

    private static function pagination_item( int $page, int $current, string $base_url ): string {
        if ( $page === $current ) {
            return '<span class="h-8 min-w-[32px] bg-primary-500 text-white border border-primary-500 rounded-btn text-xs font-bold flex items-center justify-center" aria-current="page">' . $page . '</span>';
        }
        return '<a href="' . esc_url( add_query_arg( 'arp_page', $page, $base_url ) ) . '" class="h-8 min-w-[32px] border border-gray-200 rounded-btn text-xs text-gray-600 hover:bg-gray-50 transition no-underline flex items-center justify-center">' . $page . '</a>';
    }

    /* ================================================================
     * Badge Component — Sorkhab Pattern
     * Variants: success, danger, warning, default
     * ================================================================ */
    private static function badge( string $text, string $variant = 'default' ): string {
        $colors = array(
            'success' => 'bg-success-100 text-success-700',
            'danger'  => 'bg-danger-100 text-danger-700',
            'warning' => 'bg-warning-100 text-warning-700',
            'default' => 'bg-gray-100 text-gray-600',
            'primary' => 'bg-primary-100 text-primary-700',
        );
        $color = $colors[ $variant ] ?? $colors['default'];
        return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-badge text-xs font-semibold ' . $color . '">' . esc_html( $text ) . '</span>';
    }

    /* ================================================================
     * Login Required Page
     * ================================================================ */
    private static function render_login_required(): string {
        $dir = is_rtl() ? 'rtl' : 'ltr';
        return '<div class="arp-card-wrap arp arp-sorkhab-container font-sorkhab ' . esc_attr( $dir ) . '" dir="' . esc_attr( $dir ) . '">'
            . '<div class="max-w-md mx-auto">'
            . '<div class="bg-white border border-gray-200 rounded-section shadow-card p-8 text-center">'
            . '<div class="text-4xl mb-3">🔒</div>'
            . '<p class="text-gray-600 text-sm">'
            . sprintf(
                esc_html__( 'Please %slog in%s to access your wallet.', 'arvan-reseller-plugin' ),
                '<a href="' . esc_url( wp_login_url() ) . '" class="text-primary-500 hover:underline font-semibold">',
                '</a>'
            )
            . '</p></div></div></div>';
    }

    /* ================================================================
     * Dashboard View
     * ================================================================ */
    private static function render_dashboard( int $user_id ): void {
        $summary  = Arvan_Reseller_Wallet::summary( $user_id );
        $balance  = $summary ? $summary['balance'] : '0.0000';
        $threshold = (float) get_option( 'arp_low_balance_threshold', 0 );
        $below     = $threshold > 0 && (float) $balance < $threshold;

        // Flash messages.
        $flash = get_transient( 'arp_flash_' . $user_id );
        if ( $flash ) {
            delete_transient( 'arp_flash_' . $user_id );
        }

        // Inject actions into section header via JS-free approach.
        echo self::section_open( '💰', __( 'Arvan Wallet', 'arvan-reseller-plugin' ), '', '' );

        // Override: replace empty actions slot with back button if needed.
        ?>
        <script>document.querySelector('.arp-section-actions').innerHTML = '<a href="<?php echo esc_url( add_query_arg( 'arp_mode', 'history' ) ); ?>" class="h-8 px-4 py-[6px] bg-primary-500 hover:bg-primary-600 active:bg-primary-700 text-white text-xs font-semibold leading-4 rounded-lg transition no-underline inline-flex items-center gap-1.5">📋 <?php esc_html_e( 'History', 'arvan-reseller-plugin' ); ?></a>';</script>

        <?php
        // Flash messages (Toast pattern)
        if ( $flash ) {
            echo self::toast( $flash['type'], $flash['message'] );
        }

        // Threshold alert (Toast warning)
        if ( $below ) {
            echo self::toast( 'warning', __( 'Low Balance', 'arvan-reseller-plugin' ), sprintf( __( 'Your balance is below the threshold of %s.', 'arvan-reseller-plugin' ), number_format( $threshold, 2 ) ) );
        }

        // Balance display
        ?>
        <div class="text-center py-6 mb-5 border-b border-gray-100">
            <p class="text-xs text-gray-400 uppercase tracking-wider mb-1 m-0"><?php esc_html_e( 'Current Balance', 'arvan-reseller-plugin' ); ?></p>
            <p class="text-4xl font-extrabold text-dark-800 m-0">$<?php echo esc_html( number_format( (float) $balance, 2 ) ); ?></p>
        </div>

        <!-- Top-up Form — Field Component -->
        <form method="post" class="space-y-4">
            <?php wp_nonce_field( 'arp_topup_' . $user_id, 'arp_topup_nonce' ); ?>
            <?php echo self::field_input( 'arp_topup_amount', __( 'Top-up Amount', 'arvan-reseller-plugin' ), 'number', '0.00', __( 'Enter amount to simulate a top-up payment.', 'arvan-reseller-plugin' ), '$' ); ?>
            <div class="flex items-center gap-3 pt-2">
                <?php echo self::btn_primary( '💳 ' . esc_html__( 'Simulate Payment', 'arvan-reseller-plugin' ), '', 'name="arp_topup_submit" value="1"' ); ?>
            </div>
        </form>
        <?php

        echo self::section_close();
    }

    /* ================================================================
     * History View — Table + Pagination
     * ================================================================ */
    private static function render_history( int $user_id ): void {
        $page     = max( 1, isset( $_GET['arp_page'] ) ? (int) $_GET['arp_page'] : 1 );
        $per_page = self::PER_PAGE;
        $total    = Arvan_Reseller_Wallet::count_transactions( $user_id );
        $txns     = Arvan_Reseller_Wallet::get_transactions( $user_id, $page, $per_page );
        $pages    = max( 1, (int) ceil( $total / $per_page ) );
        $back_url = remove_query_arg( 'arp_mode' );

        echo self::section_open( '📋', __( 'Transaction History', 'arvan-reseller-plugin' ), sprintf( __( '%d transactions', 'arvan-reseller-plugin' ), $total ) );

        // Actions slot: back button
        ?>
        <script>document.querySelector('.arp-section-actions').innerHTML = '<a href="<?php echo esc_url( $back_url ); ?>" class="h-8 px-4 py-[6px] border border-gray-200 rounded-lg text-xs text-gray-600 font-medium leading-4 hover:bg-gray-50 active:bg-gray-100 transition no-underline inline-flex items-center gap-1 bg-white">← <?php esc_html_e( 'Back', 'arvan-reseller-plugin' ); ?></a>';</script>
        <?php

        if ( empty( $txns ) ) {
            // Empty state
            ?>
            <div class="text-center py-12">
                <p class="text-4xl mb-3">📭</p>
                <p class="text-gray-400 text-sm"><?php esc_html_e( 'No transactions found.', 'arvan-reseller-plugin' ); ?></p>
            </div>
            <?php
        } else {
            echo self::table_open( array(
                __( 'Date', 'arvan-reseller-plugin' ),
                __( 'Type', 'arvan-reseller-plugin' ),
                __( 'Amount', 'arvan-reseller-plugin' ),
                __( 'Description', 'arvan-reseller-plugin' ),
            ) );

            foreach ( $txns as $i => $txn ) {
                $is_credit = self::is_credit_type( (string) $txn->type );
                $type_badge = $is_credit
                    ? self::badge( __( 'Credit', 'arvan-reseller-plugin' ), 'success' )
                    : self::badge( __( 'Debit', 'arvan-reseller-plugin' ), 'danger' );
                $amount_class = $is_credit ? 'text-success-600 font-bold' : 'text-danger-600 font-bold';
                $amount_prefix = $is_credit ? '+' : '-';

                echo self::table_row( array(
                    '<span class="whitespace-nowrap">' . esc_html( $txn->created_at ) . '</span>',
                    $type_badge,
                    // <bdi> isolates the LTR "-$100.00" fragment so RTL bidi
                    // reordering cannot move the +/- sign to the wrong side.
                    '<span class="' . $amount_class . '"><bdi>' . $amount_prefix . '$' . esc_html( number_format( (float) $txn->amount, 2 ) ) . '</bdi></span>',
                    esc_html( $txn->description ),
                ), $i );
            }

            echo self::table_close();

            // Pagination — Sorkhab Pattern
            echo self::pagination( $page, $pages, remove_query_arg( 'arp_page' ) );
        }

        echo self::section_close();
    }

    /* ================================================================
     * Transaction classification
     * ================================================================ */

    /**
     * Whether a transaction type represents money ADDED to the wallet.
     *
     * Top-ups (topup) and refunds (refund) are credited like 'credit', so the
     * history view must show them with a positive sign — otherwise a top-up
     * appears as a negative debit. Mirrors the admin wallet-log grouping
     * (credit|topup|refund vs debit|purchase|usage).
     */
    private static function is_credit_type( string $type ): bool {
        return in_array( $type, array( 'credit', 'topup', 'refund' ), true );
    }

    /* ================================================================
     * Handle Top-up
     * ================================================================ */
    private static function handle_topup( int $user_id ): void {
        if ( empty( $_POST['arp_topup_submit'] ) ) return;
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['arp_topup_nonce'] ?? '' ) ), 'arp_topup_' . $user_id ) ) return;
        $amount = (float) ( $_POST['arp_topup_amount'] ?? 0 );
        if ( $amount <= 0 ) return;

        $result = Arvan_Reseller_Wallet::credit( $user_id, $amount, __( 'Simulated top-up payment', 'arvan-reseller-plugin' ), 'topup' );

        if ( is_wp_error( $result ) ) {
            set_transient( 'arp_flash_' . $user_id, array( 'type' => 'error', 'message' => $result->get_error_message() ), 60 );
        } else {
            set_transient( 'arp_flash_' . $user_id, array( 'type' => 'success', 'message' => sprintf( __( 'Successfully added %s to your wallet.', 'arvan-reseller-plugin' ), number_format( $amount, 2 ) ) ), 60 );
        }
    }
}
