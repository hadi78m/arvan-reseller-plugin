<?php
/**
 * Standalone test suite for Arvan_Reseller_Agent_Runner memory layer.
 *
 * Run:  php arvan-reseller-plugin/tests/test-agent-runner.php
 * Requirements: PHP 7.4+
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
if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( $str ) { return trim( (string) $str ); }
}
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
    function sanitize_textarea_field( $str ) { return trim( (string) $str ); }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( $data, $options = 0 ) { return json_encode( $data, $options ); }
}
if ( ! function_exists( 'is_user_logged_in' ) ) {
    function is_user_logged_in() { return true; }
}
if ( ! function_exists( 'get_current_user_id' ) ) {
    function get_current_user_id() { return 1; }
}
if ( ! function_exists( 'apply_filters' ) ) {
    function apply_filters( $tag, $value ) { return $value; }
}
if ( ! function_exists( 'get_option' ) ) {
    function get_option( $option, $default = false ) { return $default; }
}
if ( ! function_exists( 'get_user_meta' ) ) {
    function get_user_meta( $user_id, $key = '', $single = false ) {
        global $__test_user_meta;
        $val = $__test_user_meta[ $user_id ][ $key ] ?? '';
        return $single ? $val : array( $val );
    }
}
if ( ! function_exists( 'update_user_meta' ) ) {
    function update_user_meta( $user_id, $key, $value ) {
        global $__test_user_meta;
        $__test_user_meta[ $user_id ][ $key ] = $value;
        return true;
    }
}
if ( ! function_exists( 'current_time' ) ) {
    function current_time( $type = 'mysql' ) { return date( 'Y-m-d H:i:s' ); }
}

/* ─── Array-backed $wpdb mock ──────────────────────────────────────── */

class WpdbArrayMock {
    public $prefix    = 'wp_';
    public $insert_id = 0;

    private $tables = array();
    private $ai     = array();

    public function get_charset_collate() { return ''; }

    /**
     * Substitute %d %s %f placeholders with actual values.
     */
    public function prepare( $query, ...$args ) {
        $parts = explode( '%', $query );
        $result = $parts[0];
        $arg_idx = 0;
        for ( $i = 1, $c = count( $parts ); $i < $c; $i++ ) {
            $ch = $parts[$i][0] ?? '';
            $rest = substr( $parts[$i], 1 );
            $val = $args[ $arg_idx ] ?? '';
            if ( 'd' === $ch ) {
                $result .= (int) $val . $rest;
            } elseif ( 's' === $ch ) {
                $result .= "'" . addslashes( (string) $val ) . "'" . $rest;
            } elseif ( 'f' === $ch ) {
                $result .= (float) $val . $rest;
            } else {
                $result .= '%' . $parts[$i];
            }
            if ( in_array( $ch, array( 'd', 's', 'f' ), true ) ) {
                $arg_idx++;
            }
        }
        return $result;
    }

    public function query( $sql ) {
        if ( preg_match( '/^DELETE FROM (\S+)\s+WHERE (.+)$/is', $sql, $m ) ) {
            return $this->do_delete( $m[1], $m[2] );
        }
        return 0;
    }

    public function get_var( $sql ) {
        if ( preg_match( '/SELECT COUNT\(\*\) FROM (\S+)\s+WHERE (.+)$/is', $sql, $m ) ) {
            return count( $this->do_select( $m[1], $m[2] ) );
        }
        if ( preg_match( '/SELECT id FROM (\S+)\s+WHERE (.+?)\s+ORDER BY (.+?)\s+LIMIT 1 OFFSET (\d+)/is', $sql, $m ) ) {
            $rows = $this->do_select( $m[1], $m[2] );
            usort( $rows, function ( $a, $b ) { return $b['id'] - $a['id']; } );
            $offset = (int) $m[4];
            return isset( $rows[ $offset ] ) ? $rows[ $offset ]['id'] : null;
        }
        return null;
    }

    public function get_row( $sql ) {
        if ( preg_match( '/FROM (\S+)\s+WHERE (.+?)\s+ORDER BY (.+?)$/is', $sql, $m ) ) {
            $rows = $this->do_select( $m[1], $m[2] );
            return ! empty( $rows ) ? (object) end( $rows ) : null;
        }
        return null;
    }

    public function get_results( $sql, $output = OBJECT ) {
        if ( preg_match( '/FROM (\S+)\s+WHERE (.+?)\s+GROUP BY (\w+)/is', $sql, $m ) ) {
            return $this->do_group_by( $this->do_select( $m[1], $m[2] ), $m[3] );
        }
        if ( preg_match( '/FROM (\S+)\s+WHERE (.+?)\s+ORDER BY (.+?)$/is', $sql, $m ) ) {
            $rows = $this->do_select( $m[1], $m[2] );
            usort( $rows, function ( $a, $b ) { return $a['id'] - $b['id']; } );
            if ( ARRAY_A === $output ) return $rows;
            return array_map( function ( $r ) { return (object) $r; }, $rows );
        }
        return array();
    }

    public function insert( $table, $data, $format = null ) {
        if ( ! isset( $this->tables[ $table ] ) ) {
            $this->tables[ $table ] = array();
            $this->ai[ $table ]     = 0;
        }
        $this->ai[ $table ]++;
        $id = $this->ai[ $table ];
        $data['id'] = $id;
        $data['created_at'] = date( 'Y-m-d H:i:s' );
        $this->tables[ $table ][ $id ] = $data;
        $this->insert_id = $id;
        return true;
    }

    private function do_select( string $table, string $where_sql ): array {
        if ( ! isset( $this->tables[ $table ] ) ) return array();
        $conds = $this->parse_where( $where_sql );
        $out = array();
        foreach ( $this->tables[ $table ] as $row ) {
            if ( $this->matches( $row, $conds ) ) $out[] = $row;
        }
        return $out;
    }

    private function do_delete( string $table, string $where_sql ): int {
        if ( ! isset( $this->tables[ $table ] ) ) return 0;
        $conds  = $this->parse_where( $where_sql );
        $deleted = 0;
        foreach ( $this->tables[ $table ] as $id => $row ) {
            if ( $this->matches( $row, $conds ) ) {
                unset( $this->tables[ $table ][ $id ] );
                $deleted++;
            }
        }
        return $deleted;
    }

    private function parse_where( string $sql ): array {
        $conds = array();
        foreach ( preg_split( '/\s+AND\s+/i', $sql ) as $part ) {
            $part = trim( $part );
            if ( preg_match( "/^(\w+)\s*=\s*'([^']*)'$/", $part, $m ) ) {
                $conds[] = array( 'col' => $m[1], 'op' => '=', 'val' => $m[2] );
            } elseif ( preg_match( '/^(\w+)\s*=\s*(\d+)$/', $part, $m ) ) {
                $conds[] = array( 'col' => $m[1], 'op' => '=', 'val' => $m[2] );
            } elseif ( preg_match( '/^(\w+)\s*<\s*(\d+)$/', $part, $m ) ) {
                $conds[] = array( 'col' => $m[1], 'op' => '<', 'val' => (int) $m[2] );
            }
        }
        return $conds;
    }

    private function matches( array $row, array $conds ): bool {
        foreach ( $conds as $c ) {
            $rv = $row[ $c['col'] ] ?? null;
            if ( '=' === $c['op'] && (string) $rv !== (string) $c['val'] ) return false;
            if ( '<' === $c['op'] && (int) $rv >= (int) $c['val'] ) return false;
        }
        return true;
    }

    private function do_group_by( array $rows, string $key ): array {
        $groups = array();
        foreach ( $rows as $row ) { $gk = $row[ $key ] ?? ''; $groups[ $gk ][] = $row; }
        $result = array();
        foreach ( $groups as $gk => $grp ) {
            $result[] = array(
                'session_id'    => $gk,
                'message_count' => count( $grp ),
                'last_activity' => end( $grp )['created_at'] ?? '',
            );
        }
        usort( $result, function ( $a, $b ) { return strcmp( $b['last_activity'], $a['last_activity'] ); } );
        return $result;
    }
}

/* ─── Setup ────────────────────────────────────────────────────────── */

$wpdb = new WpdbArrayMock();
require_once dirname( __DIR__ ) . '/includes/class-arp-agent-runner.php';

/* ─── Test Harness ─────────────────────────────────────────────────── */

$passed = 0;
$failed = 0;
$errors = array();

function arp_test_assert( string $name, bool $cond, string $msg = '' ) {
    global $passed, $failed, $errors;
    if ( $cond ) { $passed++; echo "  ✅ {$name}\n"; }
    else { $failed++; $errors[] = "{$name}: {$msg}"; echo "  ❌ {$name} — {$msg}\n"; }
}

/* =====================================================================
 * TEST 1: save_message + load_session_history (round-trip)
 * ===================================================================*/
echo "\n═══ TEST 1: save_message + load_session_history round-trip ═══\n";

Arvan_Reseller_Agent_Runner::save_message( 1, 'abc', 'user', 'Hello from user' );
Arvan_Reseller_Agent_Runner::save_message( 1, 'abc', 'assistant', 'Hello! How can I help?' );
Arvan_Reseller_Agent_Runner::save_message( 1, 'abc', 'tool', '{"status":"success"}' );

$h = Arvan_Reseller_Agent_Runner::load_session_history( 1, 'abc' );

arp_test_assert( 'history has 3 messages', count( $h ) === 3, 'Got ' . count( $h ) );
arp_test_assert( 'first is user role', 'user' === ( $h[0]['role'] ?? '' ) );
arp_test_assert( 'first content matches', 'Hello from user' === ( $h[0]['content'] ?? '' ) );
arp_test_assert( 'third is tool role', 'tool' === ( $h[2]['role'] ?? '' ) );
arp_test_assert( 'third content is valid JSON', null !== json_decode( $h[2]['content'] ?? '' ), json_last_error_msg() );

/* =====================================================================
 * TEST 2: save_message with tool_calls
 * ===================================================================*/
echo "\n═══ TEST 2: save_message with tool_calls JSON ═══\n";

$tc = array( array( 'id' => 'call_001', 'type' => 'function', 'function' => array( 'name' => 'wallet_get_balance', 'arguments' => '{}' ) ) );
Arvan_Reseller_Agent_Runner::save_message( 1, 'abc', 'assistant', 'Let me check.', $tc );

$h2 = Arvan_Reseller_Agent_Runner::load_session_history( 1, 'abc' );
$last = end( $h2 );

arp_test_assert( 'last is assistant with tool_calls', 'assistant' === ( $last['role'] ?? '' ) && isset( $last['tool_calls'] ), 'role=' . ( $last['role'] ?? 'null' ) );
arp_test_assert( 'correct function name', 'wallet_get_balance' === ( $last['tool_calls'][0]['function']['name'] ?? '' ) );
arp_test_assert( 'correct call ID', 'call_001' === ( $last['tool_calls'][0]['id'] ?? '' ) );
arp_test_assert( 'tool_calls is array', is_array( $last['tool_calls'] ?? null ) );

/* =====================================================================
 * TEST 2b: tool_call_id round-trip (regression for "400 tool_call_id is required")
 * ===================================================================*/
echo "\n═══ TEST 2b: tool_call_id round-trip ═══\n";

// Simulate a full ReAct exchange: assistant issues a tool call, then the
// observation is persisted with the matching tool_call_id.
Arvan_Reseller_Agent_Runner::save_message( 1, 'tc_rt', 'assistant', 'Let me check.', $tc );
Arvan_Reseller_Agent_Runner::save_message( 1, 'tc_rt', 'tool', '{"status":"success"}', null, 'call_001' );

$h3 = Arvan_Reseller_Agent_Runner::load_session_history( 1, 'tc_rt' );
$last3 = end( $h3 );
arp_test_assert( 'tool row keeps tool_call_id across save/load', 'call_001' === ( $last3['tool_call_id'] ?? '' ), 'got=' . ( $last3['tool_call_id'] ?? 'null' ) );

// build_messages() must re-emit tool_call_id so the LLM API accepts history.
$rm = new ReflectionMethod( 'Arvan_Reseller_Agent_Runner', 'build_messages' );
if ( method_exists( $rm, 'setAccessible' ) ) {
    @$rm->setAccessible( true );
}
$built = $rm->invoke( null, 'hello again', $h3 );
$tool_msg = null;
foreach ( $built as $m ) {
    if ( ( $m['role'] ?? '' ) === 'tool' ) {
        $tool_msg = $m;
    }
}
arp_test_assert( 'built tool message has tool_call_id', null !== $tool_msg && 'call_001' === ( $tool_msg['tool_call_id'] ?? '' ), 'missing tool_call_id in built message' );

// Legacy rows (no tool_call_id) must be skipped, not sent to the API.
Arvan_Reseller_Agent_Runner::save_message( 1, 'tc_rt', 'tool', '{"status":"legacy"}' );
$h4 = Arvan_Reseller_Agent_Runner::load_session_history( 1, 'tc_rt' );
$built2 = $rm->invoke( null, 'next', $h4 );
$has_orphan = false;
foreach ( $built2 as $m ) {
    if ( ( $m['role'] ?? '' ) === 'tool' && empty( $m['tool_call_id'] ) ) {
        $has_orphan = true;
    }
}
arp_test_assert( 'orphan tool rows (no tool_call_id) are skipped', ! $has_orphan );

/* =====================================================================
 * TEST 3: User Isolation
 * ===================================================================*/
echo "\n═══ TEST 3: User Isolation ═══\n";

Arvan_Reseller_Agent_Runner::save_message( 2, 'abc', 'user', 'User 2 secret' );
Arvan_Reseller_Agent_Runner::save_message( 2, 'abc', 'assistant', 'User 2 reply' );

$u1 = Arvan_Reseller_Agent_Runner::load_session_history( 1, 'abc' );
$u2 = Arvan_Reseller_Agent_Runner::load_session_history( 2, 'abc' );

arp_test_assert( 'user1 has no user2 data', false === strpos( json_encode( $u1 ), 'User 2 secret' ) );
arp_test_assert( 'user2 has no user1 data', false === strpos( json_encode( $u2 ), 'Hello from user' ) );
arp_test_assert( 'user1 has 4 messages', count( $u1 ) === 4, 'Got ' . count( $u1 ) );
arp_test_assert( 'user2 has 2 messages', count( $u2 ) === 2, 'Got ' . count( $u2 ) );

Arvan_Reseller_Agent_Runner::save_message( 1, 'xyz', 'user', 'X session msg' );
$u1_xyz = Arvan_Reseller_Agent_Runner::load_session_history( 1, 'xyz' );
$u1_abc = Arvan_Reseller_Agent_Runner::load_session_history( 1, 'abc' );

arp_test_assert( 'session xyz has 1 msg', count( $u1_xyz ) === 1 );
arp_test_assert( 'session abc isolated', false === strpos( json_encode( $u1_abc ), 'X session msg' ) );

/* =====================================================================
 * TEST 4: Pruning
 * ===================================================================*/
echo "\n═══ TEST 4: prune_session ═══\n";

$sid = 'prune_test';
for ( $i = 1; $i <= 20; $i++ ) {
    Arvan_Reseller_Agent_Runner::save_message( 3, $sid, ( $i % 2 ? 'user' : 'assistant' ), "Msg #{$i}" );
}

$before = Arvan_Reseller_Agent_Runner::load_session_history( 3, $sid );
arp_test_assert( '20 messages before prune', count( $before ) === 20, 'Got ' . count( $before ) );

$deleted = Arvan_Reseller_Agent_Runner::prune_session( 3, $sid );
arp_test_assert( 'prune deleted 5', $deleted === 5, 'Got ' . $deleted );

$after = Arvan_Reseller_Agent_Runner::load_session_history( 3, $sid );
arp_test_assert( '15 messages after prune', count( $after ) === 15, 'Got ' . count( $after ) );
arp_test_assert( 'first kept is #6', false !== strpos( $after[0]['content'] ?? '', '#6' ) );
arp_test_assert( 'last kept is #20', false !== strpos( end( $after )['content'] ?? '', '#20' ) );
arp_test_assert( 're-prune deletes 0', Arvan_Reseller_Agent_Runner::prune_session( 3, $sid ) === 0 );

/* =====================================================================
 * TEST 5: clear_session
 * ===================================================================*/
echo "\n═══ TEST 5: clear_session ═══\n";

$cleared = Arvan_Reseller_Agent_Runner::clear_session( 3, $sid );
arp_test_assert( 'clear deleted 15', $cleared === 15, 'Got ' . $cleared );
arp_test_assert( 'session empty', count( Arvan_Reseller_Agent_Runner::load_session_history( 3, $sid ) ) === 0 );

/* =====================================================================
 * TEST 6: list_sessions
 * ===================================================================*/
echo "\n═══ TEST 6: list_sessions ═══\n";

Arvan_Reseller_Agent_Runner::save_message( 4, 'sess_a', 'user', 'A1' );
Arvan_Reseller_Agent_Runner::save_message( 4, 'sess_a', 'assistant', 'A2' );
Arvan_Reseller_Agent_Runner::save_message( 4, 'sess_b', 'user', 'B1' );

$sessions = Arvan_Reseller_Agent_Runner::list_sessions( 4 );
arp_test_assert( 'list_sessions has 2+ entries', count( $sessions ) >= 2, 'Got ' . count( $sessions ) );

foreach ( $sessions as $s ) {
    if ( 'sess_a' === $s['session_id'] ) {
        arp_test_assert( 'sess_a count=2', (int) $s['message_count'] === 2 );
        break;
    }
}

/* =====================================================================
 * TEST 7: Unique session IDs
 * ===================================================================*/
echo "\n═══ TEST 7: Session ID uniqueness ═══\n";

$ids = array();
for ( $i = 0; $i < 100; $i++ ) {
    $s2 = bin2hex( random_bytes( 16 ) );
    $ids[] = $s2;
    Arvan_Reseller_Agent_Runner::save_message( 99, $s2, 'user', "T{$i}" );
}

arp_test_assert( '100 unique IDs', count( array_unique( $ids ) ) === 100 );

$all_ok = true;
foreach ( $ids as $s ) {
    if ( count( Arvan_Reseller_Agent_Runner::load_session_history( 99, $s ) ) !== 1 ) { $all_ok = false; break; }
}
arp_test_assert( 'each session has 1 msg', $all_ok );

/* =====================================================================
 * TEST 7b: new_session_id() — public wrapper for the chat reset UI
 * ===================================================================*/
echo "\n═══ TEST 7b: new_session_id() ═══\n";

$n1 = Arvan_Reseller_Agent_Runner::new_session_id();
$n2 = Arvan_Reseller_Agent_Runner::new_session_id();
arp_test_assert( 'new_session_id is 32 hex chars', 32 === strlen( $n1 ) && ctype_xdigit( $n1 ), 'got=' . $n1 );
arp_test_assert( 'new_session_id is unique', $n1 !== $n2 );

/* =====================================================================
 * TEST 8: Tool Call JSON structure
 * ===================================================================*/
echo "\n═══ TEST 8: Tool Call JSON structure ═══\n";

$tc2 = array(
    array( 'id' => 'call_abc', 'type' => 'function', 'function' => array( 'name' => 'arvan_create_service', 'arguments' => '{"domain":"example.com"}' ) ),
    array( 'id' => 'call_def', 'type' => 'function', 'function' => array( 'name' => 'wallet_get_balance', 'arguments' => '{}' ) ),
);
Arvan_Reseller_Agent_Runner::save_message( 1, 'json_test', 'assistant', 'Actions.', $tc2 );

$loaded = Arvan_Reseller_Agent_Runner::load_session_history( 1, 'json_test' );
$ll = end( $loaded );

arp_test_assert( 'tool_calls is array', is_array( $ll['tool_calls'] ?? null ) );
arp_test_assert( '2 tool calls', count( $ll['tool_calls'] ?? array() ) === 2 );
arp_test_assert( 'first is arvan_create_service', 'arvan_create_service' === ( $ll['tool_calls'][0]['function']['name'] ?? '' ) );
arp_test_assert( 'domain preserved', 'example.com' === ( json_decode( $ll['tool_calls'][0]['function']['arguments'], true )['domain'] ?? '' ) );
arp_test_assert( 'IDs preserved', 'call_abc' === ( $ll['tool_calls'][0]['id'] ?? '' ) && 'call_def' === ( $ll['tool_calls'][1]['id'] ?? '' ) );

Arvan_Reseller_Agent_Runner::clear_session( 1, 'json_test' );

/* =====================================================================
 * TEST 9: unread_count / mark_seen (floating-icon badge)
 * ===================================================================*/
echo "\n═══ TEST 9: unread_count / mark_seen ═══\n";

$GLOBALS['__test_user_meta'] = array();

// No last_seen recorded → nothing can be unread.
arp_test_assert( 'no last_seen → 0', 0 === Arvan_Reseller_Agent_Runner::unread_count( 1, 'unread_test' ) );

// Seed TWO sessions, each with a user message + an assistant reply, so we can
// verify the unread count is summed across ALL of the user's sessions.
Arvan_Reseller_Agent_Runner::save_message( 1, 'unread_test', 'user', 'Hi' );
Arvan_Reseller_Agent_Runner::save_message( 1, 'unread_test', 'assistant', 'Hello!' );
Arvan_Reseller_Agent_Runner::save_message( 1, 'unread_test_2', 'user', 'Hi again' );
Arvan_Reseller_Agent_Runner::save_message( 1, 'unread_test_2', 'assistant', 'Hello again!' );

// Mark seen stores the timestamp.
Arvan_Reseller_Agent_Runner::mark_seen( 1 );
arp_test_assert( 'mark_seen stores last_seen', '' !== (string) get_user_meta( 1, 'arp_agent_last_seen', true ) );

// With last_seen set, the assistant replies count as unread (mock ignores
// the timestamp comparison, so ≥ 1).
arp_test_assert( 'assistant replies unread after last_seen', Arvan_Reseller_Agent_Runner::unread_count( 1, 'unread_test' ) >= 1 );

// The count is summed across ALL sessions — the session id is now ignored,
// so any session id (or none at all) returns the same grand total.
arp_test_assert( 'unread counts across sessions 1 + 2',
    Arvan_Reseller_Agent_Runner::unread_count( 1, 'unread_test' ) + Arvan_Reseller_Agent_Runner::unread_count( 1, 'unread_test_2' ) >= 2 );
arp_test_assert( 'unread counts all sessions with unknown session id',
    Arvan_Reseller_Agent_Runner::unread_count( 1, 'some_other_session' ) >= 2 );
arp_test_assert( 'unread counts all sessions with empty session id',
    Arvan_Reseller_Agent_Runner::unread_count( 1, '' ) >= 2 );

Arvan_Reseller_Agent_Runner::clear_session( 1, 'unread_test' );
Arvan_Reseller_Agent_Runner::clear_session( 1, 'unread_test_2' );
unset( $GLOBALS['__test_user_meta'] );

/* ── Summary ──────────────────────────────────────────────────────── */

echo "\n═══════════════════════════════════════════════════════════\n";
echo "  RESULTS: {$passed} passed, {$failed} failed\n";
echo "═══════════════════════════════════════════════════════════\n";

if ( $failed > 0 ) {
    echo "\n  Failed:\n";
    foreach ( $errors as $e ) echo "    • {$e}\n";
    echo "\n";
    exit( 1 );
}

echo "\n  ✅ All tests passed!\n\n";
exit( 0 );
