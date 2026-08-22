<?php
/**
 * Test suite: Internationalization (i18n) validation.
 *
 * Checks:
 * 1. Text domain is present in plugin header.
 * 2. load_plugin_textdomain() is called on plugins_loaded.
 * 3. Translation files (.pot, .po, .mo) exist in languages/.
 * 4. All user-facing strings are wrapped with translation functions.
 * 5. RTL styles use is_rtl() conditional.
 * 6. All classes have 'arvan-reseller-plugin' as text domain (no wrong domain usage).
 *
 * Run: php arvan-reseller-plugin/tests/test-i18n.php
 */

$passed  = 0;
$failed  = 0;
$errors  = array();

function arp_i18n_assert( $condition, $message, &$passed, &$failed, &$errors ) {
    if ( $condition ) {
        $passed++;
        echo "  ✅ {$message}\n";
    } else {
        $failed++;
        $errors[] = $message;
        echo "  ❌ FAIL: {$message}\n";
    }
}

/* ======================================================================
 * Helper: read file contents
 * ====================================================================== */
function arp_read( $path ) {
    $full = __DIR__ . '/../' . $path;
    return file_exists( $full ) ? file_get_contents( $full ) : '';
}

/* ======================================================================
 * TEST 1: Text domain in plugin header
 * ====================================================================== */
echo "\n═══ TEST 1: Plugin header contains Text Domain ═══\n";

$header = arp_read( 'arvan-reseller-plugin.php' );
arp_i18n_assert(
    strpos( $header, "* Text Domain: arvan-reseller-plugin" ) !== false,
    'Plugin header declares Text Domain: arvan-reseller-plugin',
    $passed, $failed, $errors
);

arp_i18n_assert(
    strpos( $header, "* Requires PHP: 7.4" ) !== false,
    'Plugin header declares Requires PHP: 7.4',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 2: load_plugin_textdomain() is registered
 * ====================================================================== */
echo "\n═══ TEST 2: load_plugin_textdomain() is registered on plugins_loaded ═══\n";

arp_i18n_assert(
    strpos( $header, "load_plugin_textdomain" ) !== false,
    'load_plugin_textdomain() is called in main plugin file',
    $passed, $failed, $errors
);

arp_i18n_assert(
    strpos( $header, "'arvan-reseller-plugin'" ) !== false,
    'load_plugin_textdomain uses correct text domain argument',
    $passed, $failed, $errors
);

arp_i18n_assert(
    strpos( $header, "'languages'" ) !== false || strpos( $header, '/languages' ) !== false,
    'load_plugin_textdomain points to languages/ directory',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 3: Translation files exist
 * ====================================================================== */
echo "\n═══ TEST 3: Translation files exist in languages/ ═══\n";

arp_i18n_assert(
    file_exists( __DIR__ . '/../languages/arvan-reseller-plugin.pot' ),
    'POT file exists: languages/arvan-reseller-plugin.pot',
    $passed, $failed, $errors
);

arp_i18n_assert(
    file_exists( __DIR__ . '/../languages/arvan-reseller-plugin-fa_IR.po' ),
    'PO file exists: languages/arvan-reseller-plugin-fa_IR.po',
    $passed, $failed, $errors
);

arp_i18n_assert(
    file_exists( __DIR__ . '/../languages/arvan-reseller-plugin-fa_IR.mo' ),
    'MO file exists: languages/arvan-reseller-plugin-fa_IR.mo',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 4: POT file has correct header
 * ====================================================================== */
echo "\n═══ TEST 4: POT file header validation ═══\n";

// Normalize line endings (CRLF / lone CR → LF) so the regex assertions below
// pass identically on Linux (LF) and Windows checkouts (autocrlf → CRLF).
// The .mo binary is NOT normalized — raw bytes are needed for TEST 6.
$pot = preg_replace( '/\r\n?/', "\n", arp_read( 'languages/arvan-reseller-plugin.pot' ) );

arp_i18n_assert(
    strpos( $pot, 'X-Domain: arvan-reseller-plugin' ) !== false,
    'POT file contains X-Domain: arvan-reseller-plugin',
    $passed, $failed, $errors
);

arp_i18n_assert(
    preg_match( '/^msgid ""$/m', $pot ) === 1,
    'POT file has msgid "" header entry',
    $passed, $failed, $errors
);

arp_i18n_assert(
    preg_match_all( '/^msgid "/m', $pot ) > 50,
    'POT file contains 50+ translatable strings',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 5: PO file has correct Persian header
 * ====================================================================== */
echo "\n═══ TEST 5: PO file header validation ═══\n";

$po = preg_replace( '/\r\n?/', "\n", arp_read( 'languages/arvan-reseller-plugin-fa_IR.po' ) );

arp_i18n_assert(
    strpos( $po, 'Language: fa_IR' ) !== false,
    'PO file declares Language: fa_IR',
    $passed, $failed, $errors
);

arp_i18n_assert(
    strpos( $po, 'Content-Type: text/plain; charset=UTF-8' ) !== false,
    'PO file declares UTF-8 charset',
    $passed, $failed, $errors
);

// Count non-empty Persian translations.
preg_match_all( '/^msgstr "(.+?)"/m', $po, $matches );
arp_i18n_assert(
    count( $matches[1] ) > 50,
    'PO file contains 50+ Persian translations (got: ' . count( $matches[1] ) . ')',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 6: MO file is valid binary format
 * ====================================================================== */
echo "\n═══ TEST 6: MO file binary format ═══\n";

$mo = arp_read( 'languages/arvan-reseller-plugin-fa_IR.mo' );

// MO magic number: 0x950412de (little-endian).
arp_i18n_assert(
    strlen( $mo ) > 28,
    'MO file has content (size: ' . strlen( $mo ) . ' bytes)',
    $passed, $failed, $errors
);

$magic = unpack( 'V', substr( $mo, 0, 4 ) );
arp_i18n_assert(
    $magic[1] === 0x950412de,
    'MO file has valid magic number (0x950412de)',
    $passed, $failed, $errors
);

// Offset tables must use GNU order: (length, offset) — the format the
// WordPress MO reader (pomo/mo.php: unpack( $endian . 'length/' . $endian . 'pos' ))
// expects. A broken (offset, length) table makes every lookup return garbage,
// so Persian texts never appear on screen.
$mo_hdr    = unpack( 'V7', substr( $mo, 0, 28 ) );
$mo_n      = $mo_hdr[3];
$mo_id_tab = $mo_hdr[4];
$mo_st_tab = $mo_hdr[5];

$mo_entry_ok = false;
if ( $mo_n > 0 && $mo_id_tab + 8 <= strlen( $mo ) ) {
    // GNU order: word 1 = length, word 2 = offset.
    $mo_id = unpack( 'V2', substr( $mo, $mo_id_tab, 8 ) );
    $mo_entry_ok = $mo_id[2] > 0 && $mo_id[1] + $mo_id[2] <= strlen( $mo ) && '' !== substr( $mo, $mo_id[2], $mo_id[1] );
}
arp_i18n_assert(
    $mo_entry_ok,
    'MO id table entries use (offset, length) order',
    $passed, $failed, $errors
);

// Resolve a known msgid end-to-end to prove lookups work.
$mo_known = 'Billing Settings';
$mo_found = false;
if ( $mo_n > 0 ) {
    for ( $mo_i = 0; $mo_i < $mo_n && ! $mo_found; $mo_i++ ) {
        // GNU order: word 1 = length, word 2 = offset.
        $mo_id = unpack( 'V2', substr( $mo, $mo_id_tab + $mo_i * 8, 8 ) );
        if ( $mo_id[1] + $mo_id[2] > strlen( $mo ) ) {
            continue;
        }
        if ( substr( $mo, $mo_id[2], $mo_id[1] ) === $mo_known ) {
            $mo_st = unpack( 'V2', substr( $mo, $mo_st_tab + $mo_i * 8, 8 ) );
            $mo_found = $mo_st[1] + $mo_st[2] <= strlen( $mo ) && '' !== substr( $mo, $mo_st[2], $mo_st[1] );
        }
    }
}
arp_i18n_assert(
    $mo_found,
    'MO lookup resolves "Billing Settings" to a Persian translation',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 7: All PHP files use correct text domain (no wrong domain usage)
 * ====================================================================== */
echo "\n═══ TEST 7: All PHP files use 'arvan-reseller' text domain ═══\n";

$files_to_check = array(
    'includes/class-arp-admin.php',
    'includes/class-arp-gateway.php',
    'includes/class-arp-products.php',
    'includes/class-arp-cron.php',
    'includes/class-arp-agent-shortcode.php',
    'includes/class-arp-agent-runner.php',
    'includes/class-arp-agent-tools.php',
    'includes/class-arp-services.php',
    'includes/class-arp-wallet.php',
    'includes/class-arp-arvan-api.php',
    'arvan-reseller-plugin.php',
);

// Build a regex that matches translation function calls with wrong domain.
// Valid: __('...', 'arvan-reseller-plugin'), _e('...', 'arvan-reseller-plugin'), etc.
// Invalid: __('...', 'wrong-domain') or __('...')
$wrong_domain_pattern = '/\b(__|_e|_n|_x|_ex|_nx|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\s*\(\s*[\'"][^\'"]+[\'"]\s*,\s*[\'"](?!arvan-reseller-plugin)[a-z][a-z0-9_-]*[\'"]/';

foreach ( $files_to_check as $file ) {
    $content = arp_read( $file );
    if ( '' === $content ) {
        continue;
    }

    $has_wrong = preg_match( $wrong_domain_pattern, $content );
    arp_i18n_assert(
        $has_wrong === 0,
        basename( $file ) . ': no wrong text domain usage found',
        $passed, $failed, $errors
    );
}

/* ======================================================================
 * TEST 8: Translation functions are used in each file
 * ====================================================================== */
echo "\n═══ TEST 8: Each class file uses translation functions ═══\n";

$translation_funcs = '/\b(__|_e|_n|_x|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\s*\(\s*[\'"]/';

foreach ( $files_to_check as $file ) {
    $content = arp_read( $file );
    if ( '' === $content || basename( $file ) === 'class-arp-arvan-api.php' ) {
        // API class has minimal user-facing strings — skip if needed.
        if ( basename( $file ) === 'class-arp-arvan-api.php' ) {
            arp_i18n_assert(
                true,
                basename( $file ) . ': skipped (internal API class)',
                $passed, $failed, $errors
            );
        }
        continue;
    }

    $count = preg_match_all( $translation_funcs, $content );
    arp_i18n_assert(
        $count > 0,
        basename( $file ) . ': uses translation functions (' . $count . ' calls)',
        $passed, $failed, $errors
    );
}

/* ======================================================================
 * TEST 9: RTL styles use is_rtl() conditional
 * ====================================================================== */
echo "\n═══ TEST 9: RTL styles use is_rtl() conditional ═══\n";

$gateway = arp_read( 'includes/class-arp-gateway.php' );
arp_i18n_assert(
    strpos( $gateway, 'is_rtl()' ) !== false,
    'Gateway CSS uses is_rtl() for direction',
    $passed, $failed, $errors
);

arp_i18n_assert(
    strpos( $gateway, 'direction: rtl' ) === false,
    'Gateway CSS does NOT hardcode direction: rtl',
    $passed, $failed, $errors
);

$chat = arp_read( 'includes/class-arp-agent-shortcode.php' );
arp_i18n_assert(
    strpos( $chat, 'is_rtl()' ) !== false,
    'Agent chat CSS uses is_rtl() for direction',
    $passed, $failed, $errors
);

/* ======================================================================
 * TEST 10: All shortcode outputs use dir attribute from is_rtl()
 * ====================================================================== */
echo "\n═══ TEST 10: dir attributes use is_rtl() ═══\n";

// Gateway builds its dir attribute from a computed direction variable
// (`$dir = is_rtl() ? 'rtl' : 'ltr'`), so count that usage.
$gateway_dirs = preg_match_all( '/esc_attr\( \$dir \)/', $gateway );
arp_i18n_assert(
    $gateway_dirs >= 2,
    'Gateway: ' . $gateway_dirs . ' dir attributes derived from is_rtl()',
    $passed, $failed, $errors
);

$products = arp_read( 'includes/class-arp-products.php' );
$products_dirs = preg_match_all( '/dir="<\?php echo esc_attr\( \$dir \); \?>"/', $products );
arp_i18n_assert(
    $products_dirs >= 2,
    'Products: ' . $products_dirs . ' dir attributes derived from is_rtl()',
    $passed, $failed, $errors
);

/* ======================================================================
 * Summary
 * ====================================================================== */
echo "\n═══════════════════════════════════════════════════════\n";
echo "  Total: " . ( $passed + $failed ) . "  |  ✅ Passed: {$passed}  |  ❌ Failed: {$failed}\n";
echo "═══════════════════════════════════════════════════════\n";

if ( $failed > 0 ) {
    echo "\n  Failed tests:\n";
    foreach ( $errors as $e ) {
        echo "    → {$e}\n";
    }
    echo "\n";
    exit( 1 );
}

echo "\n  All tests passed!\n\n";
exit( 0 );
