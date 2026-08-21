<?php
/**
 * Standalone test suite for Arvan_Reseller_Wallet credit/debit flow.
 *
 * Run:  php arvan-reseller-plugin/tests/test-wallet.php
 * Requirements: PHP 7.4+
 *
 * Regression guard: adjust_balance() previously only defined $abs_amount inside
 * the debit branch, so every CREDIT triggered
 *   "Warning: Undefined variable $abs_amount in class-arp-wallet.php"
 * on the frontend. These tests pin the fix and assert the credit path is
 * warning-free, the balance is credited, and debits still work atomically.
 */

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../../' );
}
if ( ! defined( 'OBJECT' ) ) {
    define( 'OBJECT', 'OBJECT' );
}
if ( ! function_exists( '__' ) ) {
    function __( $text, $domain = 'default' ) { return $text; }
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( $str ) { return trim( (string) $str ); }
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
    function wp_strip_all_tags( $str ) { return strip_tags( (string) $str ); }
}
if ( ! class_exists( 'WP_Error' ) ) {
    class WP_Error {
        private $code = '';
        private $messages = array();
        public function __construct( $code = '', $message = '' ) {
            $this->code = $code;
            $this->messages[ $code ] = array( $message );
        }
        public function get_error_code() { return $this->code; }
        public function get_error_message() {
            return isset( $this->messages[ $this->code ][0] ) ? $this->messages[ $this->code ][0] : '';
        }
    }
}

/* ─── Minimal $wpdb stub for the wallet tables ─────────────────────── */

class WalletWpdbStub {
    public $prefix    = 'wp_';
    public $insert_id = 0;
    private $tables   = array();
    private $ai       = array();

    public function get_charset_collate() { return ''; }

    public function prepare( $query, ...$args ) {
        $parts = explode( '%', $query );
        $result = $parts[0];
        $arg_idx = 0;
        for ( $i = 1, $c = count( $parts ); $i < $c; $i++ ) {
            $ch = $parts[ $i ][0] ?? '';
            $rest = substr( $parts[ $i ], 1 );
            $val = $args[ $arg_idx ] ?? '';
            if ( 'd' === $ch ) {
                $result .= (int) $val . $rest;
            } elseif ( 's' === $ch ) {
                $result .= "'" . addslashes( (string) $val ) . "'" . $rest;
            } elseif ( 'f' === $ch ) {
                $result .= (float) $val . $rest;
            } else {
                $result .= '%' . $parts[ $i ];
            }
            if ( in_array( $ch, array( 'd', 's', 'f' ), true ) ) {
                $arg_idx++;
            }
        }
        return $result;
    }

    public function query( $sql ) {
        // Transactions — accept and ignore (no-op) like InnoDB would.
        if ( preg_match( '/^\s*(START TRANSACTION|COMMIT|ROLLBACK)\s*;?\s*$/i', $sql ) ) {
            return true;
        }
        // UPDATE wp_arvan_wallets SET balance = balance (+|-) X WHERE user_id = N [AND balance >= X]
        if ( preg_match( '/^UPDATE (\S+)\s+SET balance = balance ([+-]) ([\d.]+)\s+WHERE user_id = (\d+)/is', $sql, $m ) ) {
            $table  = $m[1];
            $op     = $m[2];
            $amount = (float) $m[3];
            $user   = (int) $m[4];
            if ( ! isset( $this->tables[ $table ] ) ) {
                return 0;
            }
            foreach ( $this->tables[ $table ] as $id => $row ) {
                if ( (int) $row['user_id'] !== $user ) {
                    continue;
                }
                $new_balance = '+' === $op
                    ? (float) $row['balance'] + $amount
                    : (float) $row['balance'] - $amount;
                if ( $new_balance < 0 ) {
                    return 0; // debit guard failed → insufficient funds
                }
                $this->tables[ $table ][ $id ]['balance'] = number_format( $new_balance, 4, '.', '' );
                return 1;
            }
            return 0;
        }
        return 0;
    }

    public function get_row( $sql ) {
        if ( preg_match( '/SELECT (.+) FROM (\S+) WHERE user_id = (\d+)/i', $sql, $m ) ) {
            $table = $m[2];
            $user  = (int) $m[3];
            if ( ! isset( $this->tables[ $table ] ) ) {
                return null;
            }
            foreach ( $this->tables[ $table ] as $row ) {
                if ( (int) $row['user_id'] === $user ) {
                    return (object) $row;
                }
            }
        }
        return null;
    }

    public function get_results( $sql, $output = OBJECT ) {
        if ( preg_match( '/FROM (\S+)\s+WHERE user_id = (\d+)/i', $sql, $m ) ) {
            $table = $m[1];
            $user  = (int) $m[2];
            $rows  = array();
            if ( isset( $this->tables[ $table ] ) ) {
                foreach ( $this->tables[ $table ] as $row ) {
                    if ( (int) $row['user_id'] === $user ) {
                        $rows[] = $row;
                    }
                }
            }
            usort( $rows, function ( $a, $b ) { return $b['id'] - $a['id']; } );
            return array_map( function ( $r ) { return (object) $r; }, $rows );
        }
        return array();
    }

    public function insert( $table, $data, $format = null ) {
        if ( ! isset( $this->tables[ $table ] ) ) {
            $this->tables[ $table ] = array();
            $this->ai[ $table ] = 0;
        }
        $this->ai[ $table ]++;
        $id = $this->ai[ $table ];
        $data['id'] = $id;
        $data['created_at'] = date( 'Y-m-d H:i:s' );
        $this->tables[ $table ][ $id ] = $data;
        $this->insert_id = $id;
        return true;
    }
}

$wpdb = new WalletWpdbStub();

require_once dirname( __DIR__ ) . '/includes/class-arp-wallet.php';

/* ─── Test harness ─────────────────────────────────────────────────── */

$passes = 0;
$failures = array();

function check( $label, $cond, $msg = '' ) {
    global $passes, $failures;
    if ( $cond ) {
        $passes++;
        echo "  PASS: {$label}\n";
    } else {
        $failures[] = $label . ( '' !== $msg ? " — {$msg}" : '' );
        echo "  FAIL: {$label}\n";
    }
}

function wallet_balance( $user_id ) {
    return Arvan_Reseller_Wallet::get_balance( $user_id );
}

/* ── 1. Regression: credit is warning-free ─────────────────────────── */

$notices = array();
set_error_handler( function ( $severity, $message ) use ( &$notices ) {
    $notices[] = $message;
    return true; // suppress so the flow continues
} );

$credit = Arvan_Reseller_Wallet::credit( 1, 50.0, 'Test top-up' );

restore_error_handler();

check( 'credit returns true', true === $credit, is_wp_error_msg( $credit ) );
check( 'credit: NO PHP warnings/notices (abs_amount regression)', empty( $notices ), implode( ' | ', $notices ) );
check( 'credit: balance is 50.0000', '50.0000' === wallet_balance( 1 ), (string) wallet_balance( 1 ) );
check( 'credit: wallet row created', null !== Arvan_Reseller_Wallet::summary( 1 ) );

/* ── 2. Debit still works ──────────────────────────────────────────── */

$debit = Arvan_Reseller_Wallet::debit( 1, 20.0, 'Buy service' );
check( 'debit returns true', true === $debit, is_wp_error_msg( $debit ) );
check( 'debit: balance is 30.0000', '30.0000' === wallet_balance( 1 ), (string) wallet_balance( 1 ) );

/* ── 3. Insufficient funds is rejected atomically ──────────────────── */

$over = Arvan_Reseller_Wallet::debit( 1, 100.0, 'Too much' );
check( 'overdraft rejected', is_a( $over, 'WP_Error' ) && 'arp_insufficient_funds' === $over->get_error_code() );
check( 'overdraft leaves balance untouched', '30.0000' === wallet_balance( 1 ), (string) wallet_balance( 1 ) );

/* ── 4. Invalid amounts rejected ───────────────────────────────────── */

check( 'credit(0) rejected', is_a( Arvan_Reseller_Wallet::credit( 1, 0 ), 'WP_Error' ) );
check( 'debit(-5) rejected', is_a( Arvan_Reseller_Wallet::debit( 1, -5 ), 'WP_Error' ) );

/* ── 5. Transactions are logged ────────────────────────────────────── */

$txns = Arvan_Reseller_Wallet::get_transactions( 1 );
check( 'two transactions logged', 2 === count( $txns ), 'Count: ' . count( $txns ) );
check( 'newest first (debit on top)', 'debit' === ( $txns[0]->type ?? '' ), $txns[0]->type ?? 'none' );
check( 'amount stored positively (20.0000)', '20.0000' === ( $txns[0]->amount ?? '' ), $txns[0]->amount ?? 'none' );

/* ─── Results ──────────────────────────────────────────────────────── */

function is_wp_error_msg( $v ) {
    return is_a( $v, 'WP_Error' ) ? $v->get_error_message() : '';
}

echo "\nRESULTS: {$passes} passed, " . count( $failures ) . " failed\n";
if ( $failures ) {
    foreach ( $failures as $f ) {
        echo "  ❌ {$f}\n";
    }
    exit( 1 );
}
echo "✅ All tests passed!\n";
