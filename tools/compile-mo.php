#!/usr/bin/env php
<?php
/**
 * Compile .po translation file to .mo binary format.
 * Usage: php tools/compile-mo.php [input.po] [output.mo]
 */
$plugin_dir = dirname( __DIR__ );
$input  = $argv[1] ?? $plugin_dir . '/languages/arvan-reseller-plugin-fa_IR.po';
$output = $argv[2] ?? $plugin_dir . '/languages/arvan-reseller-plugin-fa_IR.mo';

if ( ! file_exists( $input ) ) { echo "Error: {$input} not found\n"; exit( 1 ); }
echo "Compiling: {$input} → {$output}\n";

function po_decode( string $raw ): string {
    $raw = trim( $raw, '"' );
    $out = '';
    $len = strlen( $raw );
    for ( $i = 0; $i < $len; $i++ ) {
        if ( '\\' === $raw[ $i ] && $i + 1 < $len ) {
            switch ( $raw[ $i + 1 ] ) {
                case 'n':  $out .= "\n"; $i++; break;
                case 't':  $out .= "\t"; $i++; break;
                case '\\': $out .= '\\'; $i++; break;
                case '"':  $out .= '"';  $i++; break;
                default:
                    if ( ctype_digit( $raw[ $i + 1 ] ) ) {
                        $oct = '';
                        for ( $j = $i + 1; $j < min( $i + 4, $len ) && ctype_digit( $raw[ $j ] ); $j++ ) $oct .= $raw[ $j ];
                        $out .= chr( octdec( $oct ) );
                        $i = $j - 1;
                    } else { $out .= $raw[ $i ]; }
            }
        } else { $out .= $raw[ $i ]; }
    }
    return $out;
}

// Pass 1: Split into blocks.
$raw_blocks = array();
$block = array();
foreach ( file( $input, FILE_IGNORE_NEW_LINES ) as $line ) {
    $t = trim( $line );
    if ( '' === $t ) { if ( ! empty( $block ) ) { $raw_blocks[] = $block; $block = array(); } }
    else { $block[] = $t; }
}
if ( ! empty( $block ) ) { $raw_blocks[] = $block; }

// Pass 2: Parse blocks.
$entries = array();
foreach ( $raw_blocks as $blk ) {
    $msgid = $msgstr = '';
    $phase = 'none';
    foreach ( $blk as $line ) {
        if ( '#' === $line[0] ) continue;
        if ( 0 === strpos( $line, 'msgid ' ) ) { $phase = 'msgid'; $msgid = substr( $line, 6 ); }
        elseif ( 0 === strpos( $line, 'msgstr ' ) ) { $phase = 'msgstr'; $msgstr = substr( $line, 7 ); }
        elseif ( 0 === strpos( $line, 'msgid_plural' ) ) { $phase = 'skip'; }
        elseif ( preg_match( '/^msgstr\[\d+\]\s/', $line ) ) { $phase = 'msgstr'; $msgstr = substr( $line, strpos( $line, ' ' ) + 1 ); }
        elseif ( '"' === $line[0] && 'skip' !== $phase ) {
            if ( 'msgid' === $phase ) $msgid .= $line;
            elseif ( 'msgstr' === $phase ) $msgstr .= $line;
        }
    }
    $id = po_decode( $msgid ); $str = po_decode( $msgstr );
    if ( '' !== $id && '' !== $str ) $entries[ $id ] = $str;
}
unset( $entries[''] );
echo "Parsed " . count( $entries ) . " translation entries.\n";

// Build .mo binary with ABSOLUTE file offsets.
$n = count( $entries );
$header_size = 28;
$id_tab_size = $n * 8;   // Offset table for original strings
$st_tab_size = $n * 8;   // Offset table for translated strings

$id_tab_start = $header_size;
$st_tab_start = $header_size + $id_tab_size;
$id_data_start = $st_tab_start + $st_tab_size;

// Build string data and compute absolute offsets.
$ids = ''; $strs = '';
$id_offsets = array(); // [absolute_offset, length]
$st_offsets = array();

foreach ( $entries as $id => $str ) {
    $id_offsets[] = array( $id_data_start + strlen( $ids ), strlen( $id ) );
    $ids .= $id . "\0";
}
$st_data_start = $id_data_start + strlen( $ids );
foreach ( $entries as $id => $str ) {
    $st_offsets[] = array( $st_data_start + strlen( $strs ), strlen( $str ) );
    $strs .= $str . "\0";
}

// Header.
$mo = pack( 'VVVVVVV', 0x950412de, 0, $n, $id_tab_start, $st_tab_start, 0, 0 );

// Original string offset table (absolute offsets).
for ( $i = 0; $i < $n; $i++ ) {
    $mo .= pack( 'VV', $id_offsets[$i][0], $id_offsets[$i][1] );
}

// Translated string offset table (absolute offsets).
for ( $i = 0; $i < $n; $i++ ) {
    $mo .= pack( 'VV', $st_offsets[$i][0], $st_offsets[$i][1] );
}

// String data.
$mo .= $ids . $strs;

file_put_contents( $output, $mo );
echo "Written: {$output} (" . strlen( $mo ) . " bytes) — {$n} entries\n";
exit( 0 );
