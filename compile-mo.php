<?php
/**
 * PO-to-MO Compiler for Arvan Reseller Plugin.
 *
 * Usage: php compile-mo.php
 *
 * Produces a standard GNU gettext .mo file:
 *   - Header:    28 bytes (7 × uint32 LE)
 *   - ID table:  n × (length:uint32, offset:uint32)
 *   - Str table: n × (length:uint32, offset:uint32)
 *   - Original strings (null-terminated)
 *   - Translated strings (null-terminated)
 *
 * Table entries store LENGTH first, OFFSET second — exactly what the
 * WordPress MO reader (pomo) expects. PO escape sequences (\n, \t, \", \\, octal)
 * are decoded for both msgid and msgstr so keys match runtime strings.
 */

$po_file = __DIR__ . '/languages/arvan-reseller-plugin-fa_IR.po';
$mo_file = __DIR__ . '/languages/arvan-reseller-plugin-fa_IR.mo';

$po = file_get_contents( $po_file );
if ( false === $po ) {
    fwrite( STDERR, "Error: cannot read {$po_file}\n" );
    exit( 1 );
}
$lines = explode( "\n", $po );

/* ── PO escape decoding (gettext quoting rules) ────────────────── */
function arp_mo_decode( string $raw ): string {
    $out = '';
    $len = strlen( $raw );
    for ( $i = 0; $i < $len; $i++ ) {
        if ( '\\' === $raw[ $i ] && $i + 1 < $len ) {
            $next = $raw[ $i + 1 ];
            switch ( $next ) {
                case 'n':  $out .= "\n"; $i++; break;
                case 't':  $out .= "\t"; $i++; break;
                case 'r':  $out .= "\r"; $i++; break;
                case '\\': $out .= '\\'; $i++; break;
                case '"':  $out .= '"';  $i++; break;
                default:
                    if ( ctype_digit( $next ) ) {
                        $oct = '';
                        for ( $j = $i + 1; $j < min( $i + 4, $len ) && ctype_digit( $raw[ $j ] ); $j++ ) {
                            $oct .= $raw[ $j ];
                        }
                        $out .= chr( octdec( $oct ) );
                        $i = $j - 1;
                    } else {
                        $out .= $raw[ $i ]; // Keep unknown escapes as-is.
                    }
            }
        } else {
            $out .= $raw[ $i ];
        }
    }
    return $out;
}

/* ── Parse PO entries ──────────────────────────────────────────── */
$entries      = array();
$state        = 'none';
$msgid        = '';
$msgstr       = '';
$plural_trans = array();

for ( $i = 0, $count = count( $lines ); $i < $count; $i++ ) {
    $line = rtrim( $lines[ $i ] );
    if ( '' === $line || '#' === $line[0] ) {
        continue;
    }

    if ( 0 === strpos( $line, 'msgid ' ) ) {
        if ( 'msgstr' === $state && '' !== $msgid && '' !== $msgstr ) {
            $entries[ $msgid ] = $msgstr;
        } elseif ( 'plural_trans' === $state && '' !== $msgid && ! empty( $plural_trans ) ) {
            ksort( $plural_trans );
            $entries[ $msgid ] = reset( $plural_trans );
        }
        $state        = 'msgid';
        // "msgid " + opening quote, strip trailing quote; escapes decoded later.
        $msgid        = substr( $line, 7, -1 );
        $msgstr       = '';
        $plural_trans = array();
        continue;
    }

    if ( 0 === strpos( $line, 'msgid_plural ' ) ) {
        $state = 'plural';
        continue;
    }

    if ( 0 === strpos( $line, 'msgstr ' ) ) {
        // "msgstr " + opening quote, strip trailing quote; escapes decoded later.
        $msgstr = substr( $line, 8, -1 );
        $state  = 'msgstr';
        if ( '' !== $msgid && '' !== $msgstr ) {
            $entries[ $msgid ] = $msgstr;
        }
        continue;
    }

    if ( preg_match( '/^msgstr\[(\d+)\]\s+/', $line, $m ) ) {
        $idx = (int) $m[1];
        preg_match( '/"(.*)"$/', $line, $v );
        $plural_trans[ $idx ] = $v[1] ?? '';
        $state                = 'plural_trans';
        continue;
    }

    // Continuation line: "..." appended to the current value.
    if ( strlen( $line ) > 1 && '"' === $line[0] ) {
        $val = substr( $line, 1, -1 );
        if ( 'msgid' === $state ) {
            $msgid .= $val;
        } elseif ( 'msgstr' === $state ) {
            $msgstr .= $val;
        } elseif ( 'plural_trans' === $state && ! empty( $plural_trans ) ) {
            $last = max( array_keys( $plural_trans ) );
            $plural_trans[ $last ] .= $val;
        }
    }
}

// Flush the last entry.
if ( 'msgstr' === $state && '' !== $msgid && '' !== $msgstr ) {
    $entries[ $msgid ] = $msgstr;
} elseif ( 'plural_trans' === $state && '' !== $msgid && ! empty( $plural_trans ) ) {
    ksort( $plural_trans );
    $entries[ $msgid ] = reset( $plural_trans );
}

unset( $entries[''] ); // skip header entry

// Decode escapes for both keys and values.
$decoded = array();
foreach ( $entries as $id => $str ) {
    $decoded[ arp_mo_decode( $id ) ] = arp_mo_decode( $str );
}
$entries = $decoded;
$n       = count( $entries );
echo "Parsed {$n} translation entries.\n";

/* ── Build MO binary (GNU/WordPress-compatible) ────────────────── */
$keys   = array_keys( $entries );
$values = array_values( $entries );

// String data blocks.
$orig_data  = '';
$trans_data = '';
for ( $i = 0; $i < $n; $i++ ) {
    $orig_data  .= $keys[ $i ] . "\0";
    $trans_data .= $values[ $i ] . "\0";
}

// Absolute offsets.
$header_size      = 28;
$table_size       = $n * 8;
$orig_table_off   = $header_size;
$trans_table_off  = $orig_table_off + $table_size;
$orig_data_off    = $trans_table_off + $table_size;
$trans_data_off   = $orig_data_off + strlen( $orig_data );

// Header.
$bin = pack( 'VVVVVVV',
    0x950412de,      // magic
    0,               // revision
    $n,              // nstrings
    $orig_table_off,
    $trans_table_off,
    0,               // hash table size (unused)
    0                // hash table offset (unused)
);

// Original string table: (length, offset) — GNU gettext field order,
// which is what WordPress's MO reader (pomo) expects.
$offset = $orig_data_off;
for ( $i = 0; $i < $n; $i++ ) {
    $bin .= pack( 'VV', strlen( $keys[ $i ] ), $offset );
    $offset += strlen( $keys[ $i ] ) + 1; // +1 null terminator
}

// Translated string table: (length, offset).
$offset = $trans_data_off;
for ( $i = 0; $i < $n; $i++ ) {
    $bin .= pack( 'VV', strlen( $values[ $i ] ), $offset );
    $offset += strlen( $values[ $i ] ) + 1;
}

// String data.
$bin .= $orig_data;
$bin .= $trans_data;

file_put_contents( $mo_file, $bin );
echo 'Written ' . strlen( $bin ) . " bytes to {$mo_file}\n";

/* ── Verify ────────────────────────────────────────────────────── */
$f     = fopen( $mo_file, 'rb' );
$hdr   = unpack( 'V7', fread( $f, 28 ) );
echo 'Verify: magic=0x' . dechex( $hdr[1] ) . ' strings=' . $hdr[3] . "\n";

// Read back the full string tables using (length, offset) order.
$orig_pairs = array();
fseek( $f, $hdr[4] );
for ( $i = 0; $i < $n; $i++ ) {
    $pair = unpack( 'V2', fread( $f, 8 ) );
    $orig_pairs[ $i ] = array( 'length' => $pair[1], 'offset' => $pair[2] );
}
$trans_pairs = array();
fseek( $f, $hdr[5] );
for ( $i = 0; $i < $n; $i++ ) {
    $pair = unpack( 'V2', fread( $f, 8 ) );
    $trans_pairs[ $i ] = array( 'length' => $pair[1], 'offset' => $pair[2] );
}

echo "  First 3 translations:\n";
for ( $i = 0; $i < min( 3, $n ); $i++ ) {
    fseek( $f, $trans_pairs[ $i ]['offset'] );
    $trans = fread( $f, $trans_pairs[ $i ]['length'] );
    echo "  Trans[{$i}]: {$trans}\n";
}

// Specifically check strings the user previously reported as broken.
$search = array(
    'Arvan Reseller:',
    'Please enter a valid Access Token to activate reseller features.',
    'Billing Settings',
);
foreach ( $search as $needle ) {
    for ( $i = 0; $i < $n; $i++ ) {
        fseek( $f, $orig_pairs[ $i ]['offset'] );
        $orig = fread( $f, $orig_pairs[ $i ]['length'] );
        if ( $orig === $needle ) {
            fseek( $f, $trans_pairs[ $i ]['offset'] );
            $trans = fread( $f, $trans_pairs[ $i ]['length'] );
            echo "FOUND: '{$needle}' => '{$trans}'\n";
            break;
        }
    }
}

fclose( $f );
