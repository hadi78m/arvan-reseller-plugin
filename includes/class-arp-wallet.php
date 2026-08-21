<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Manages wp_arvan_wallets and wp_arvan_transactions.
 *
 * Every public method either accepts an explicit $user_id that the caller
 * has already verified, or (for user-facing helpers) derives it from the
 * current logged-in user.  No user-supplied request parameter is ever
 * trusted as a user identifier.
 */
final class Arvan_Reseller_Wallet {

    /* =================================================================
     * Table helpers
     * ================================================================*/

    private static function wallets_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'arvan_wallets';
    }

    private static function transactions_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'arvan_transactions';
    }

    /* =================================================================
     * Wallet lifecycle
     * ================================================================*/

    /**
     * Ensure a wallet row exists for $user_id, creating one with zero
     * balance if it does not.
     *
     * @return int wallet row id
     */
    public static function ensure_wallet( int $user_id ): int {
        global $wpdb;

        $table   = self::wallets_table();
        $wallet  = $wpdb->get_row(
            $wpdb->prepare( "SELECT id FROM {$table} WHERE user_id = %d", $user_id )
        );

        if ( $wallet ) {
            return (int) $wallet->id;
        }

        $wpdb->insert( $table, array(
            'user_id' => $user_id,
            'balance' => '0.0000',
        ), array( '%d', '%s' ) );

        return (int) $wpdb->insert_id;
    }

    /* =================================================================
     * Read
     * ================================================================*/

    /**
     * Return the formatted balance string for a user, or false if the
     * wallet does not exist yet.
     *
     * @param int $user_id WordPress user ID.
     */
    public static function get_balance( int $user_id ): ?string {
        global $wpdb;

        $table  = self::wallets_table();
        $wallet = $wpdb->get_row(
            $wpdb->prepare( "SELECT balance FROM {$table} WHERE user_id = %d", $user_id )
        );

        return $wallet ? $wallet->balance : null;
    }

    /**
     * Return an array of transaction rows for $user_id, newest first.
     *
     * @param int      $user_id WordPress user ID.
     * @param int      $page    1-based page number.
     * @param int      $per_page Rows per page (default 20).
     * @return array<int, object>
     */
    public static function get_transactions( int $user_id, int $page = 1, int $per_page = 20 ): array {
        global $wpdb;

        $table  = self::transactions_table();
        $offset = max( 0, ( $page - 1 ) * $per_page );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, amount, type, description, created_at
                 FROM {$table}
                 WHERE user_id = %d
                 ORDER BY created_at DESC
                 LIMIT %d OFFSET %d",
                $user_id,
                $per_page,
                $offset
            )
        );
    }

    /**
     * Total transaction count for a user (for pagination).
     */
    public static function count_transactions( int $user_id ): int {
        global $wpdb;

        $table = self::transactions_table();
        return (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id )
        );
    }

    /* =================================================================
     * Write – credit & debit  (use DB transactions for atomicity)
     * ================================================================*/

    /**
     * Add funds to a wallet.
     *
     * @param int    $user_id    WordPress user ID.
     * @param float  $amount     Positive number to credit.
     * @param string $description Human-readable note.
     * @param string $type       Transaction type label (default 'credit').
     * @return true|WP_Error
     */
    public static function credit( int $user_id, float $amount, string $description = '', string $type = 'credit' ) {
        if ( $amount <= 0 ) {
            return new WP_Error( 'arp_invalid_amount', __( 'Credit amount must be positive.', 'arvan-reseller-plugin' ) );
        }

        return self::adjust_balance( $user_id, $amount, $description, $type );
    }

    /**
     * Remove funds from a wallet.
     *
     * @param int    $user_id    WordPress user ID.
     * @param float  $amount     Positive number to debit.
     * @param string $description Human-readable note.
     * @param string $type       Transaction type label (default 'debit').
     * @return true|WP_Error    WP_Error with code 'arp_insufficient_funds' when
     *                          the balance is too low.
     */
    public static function debit( int $user_id, float $amount, string $description = '', string $type = 'debit' ) {
        if ( $amount <= 0 ) {
            return new WP_Error( 'arp_invalid_amount', __( 'Debit amount must be positive.', 'arvan-reseller-plugin' ) );
        }

        return self::adjust_balance( $user_id, -$amount, $description, $type );
    }

    /* ------------------------------------------------------------------
     * Core atomic adjust (private)
     * ----------------------------------------------------------------*/

    /**
     * Atomically adjust a wallet balance and log the transaction.
     *
     * Uses a DB transaction so the balance update and the log insert
     * either both succeed or both roll back.
     *
     * @param int    $user_id
     * @param float  $delta     Positive = credit, negative = debit.
     * @param string $description
     * @param string $type
     * @return true|WP_Error
     */
    private static function adjust_balance( int $user_id, float $delta, string $description, string $type ) {
        global $wpdb;

        self::ensure_wallet( $user_id );

        $wallet_table = self::wallets_table();
        $tx_table     = self::transactions_table();

        $wpdb->query( 'START TRANSACTION' );

        // Always positive — used both in the debit guard below and in the
        // transaction log, so credits don't trip an undefined-variable notice.
        $abs_amount = abs( $delta );

        // For debits the WHERE enforces a non-negative balance so a
        // concurrent request can't overdraft; credits skip that guard.
        if ( $delta < 0 ) {
            $sql = $wpdb->prepare(
                "UPDATE {$wallet_table}
                 SET balance = balance - %f
                 WHERE user_id = %d AND balance >= %f",
                $abs_amount,
                $user_id,
                $abs_amount
            );
        } else {
            $sql = $wpdb->prepare(
                "UPDATE {$wallet_table}
                 SET balance = balance + %f
                 WHERE user_id = %d",
                $delta,
                $user_id
            );
        }

        $updated = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL

        if ( ! $updated ) {
            $wpdb->query( 'ROLLBACK' );
            if ( $delta < 0 ) {
                return new WP_Error( 'arp_insufficient_funds', __( 'Insufficient wallet balance.', 'arvan-reseller-plugin' ) );
            }
            return new WP_Error( 'arp_wallet_update_failed', __( 'Failed to update wallet balance.', 'arvan-reseller-plugin' ) );
        }

        // Log the transaction.
        $wpdb->insert( $tx_table, array(
            'user_id'     => $user_id,
            'amount'      => number_format( $abs_amount, 4, '.', '' ),
            'type'        => sanitize_text_field( $type ),
            'description' => wp_strip_all_tags( $description ),
        ), array( '%d', '%s', '%s', '%s' ) );

        if ( ! $wpdb->insert_id ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error( 'arp_txn_log_failed', __( 'Failed to log transaction.', 'arvan-reseller-plugin' ) );
        }

        $wpdb->query( 'COMMIT' );
        return true;
    }

    /* =================================================================
     * Utility: summary suitable for shortcode / API output
     * ================================================================*/

    /**
     * Return a sanitized array describing a user's wallet.
     *
     * @param int $user_id WordPress user ID.
     * @return array{balance: string, wallet_id: int}|null
     */
    public static function summary( int $user_id ): ?array {
        global $wpdb;

        $table  = self::wallets_table();
        $wallet = $wpdb->get_row(
            $wpdb->prepare( "SELECT id, balance FROM {$table} WHERE user_id = %d", $user_id )
        );

        if ( ! $wallet ) {
            return null;
        }

        return array(
            'wallet_id' => (int) $wallet->id,
            'balance'   => number_format( (float) $wallet->balance, 4, '.', '' ),
        );
    }
}
