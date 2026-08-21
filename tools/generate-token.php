<?php
/**
 * ====================================================================
 *  Arvan Reseller — Token Hash Generator
 * ====================================================================
 *
 *  Standalone CLI tool for hashing access tokens and managing the
 *  tokens.hash file used by the Arvan Reseller Plugin.
 *
 *  Usage:
 *    php tools/generate-token.php <token>                # Hash & append to tokens.hash
 *    php tools/generate-token.php --init                 # Create initial tokens.hash
 *    php tools/generate-token.php --verify <token>       # Verify a token against tokens.hash
 *    php tools/generate-token.php --list                 # List stored hashes (truncated)
 *    php tools/generate-token.php --help                 # Show this help message
 *
 *  Examples:
 *    php tools/generate-token.php arvan_my_secret_token
 *    php tools/generate-token.php arvan_demo_2026
 *    php tools/generate-token.php --init
 *    php tools/generate-token.php --verify arvan_test_123
 *
 * ====================================================================
 */

/* ─── Configuration ────────────────────────────────────────────── */

// Resolve paths relative to this script.
$script_dir  = __DIR__;
$plugin_dir  = dirname( $script_dir );
$tokens_file = $plugin_dir . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'tokens.hash';

/* ─── Color helpers (ANSI) ────────────────────────────────────── */

define( 'C_RESET',  "\033[0m"  );
define( 'C_GREEN',  "\033[32m" );
define( 'C_RED',    "\033[31m" );
define( 'C_YELLOW', "\033[33m" );
define( 'C_CYAN',   "\033[36m" );
define( 'C_BOLD',   "\033[1m"  );
define( 'C_DIM',    "\033[2m"  );

function out( string $msg, string $color = '' ): void {
    $prefix = '' !== $color ? $color : '';
    $suffix = '' !== $color ? C_RESET : '';
    echo "{$prefix}{$msg}{$suffix}\n";
}

function out_bold( string $msg ): void {
    out( $msg, C_BOLD );
}

function out_success( string $msg ): void {
    out( "  ✔ {$msg}", C_GREEN );
}

function out_error( string $msg ): void {
    out( "  ✘ {$msg}", C_RED );
}

function out_info( string $msg ): void {
    out( "  ℹ {$msg}", C_CYAN );
}

function out_warn( string $msg ): void {
    out( "  ⚠ {$msg}", C_YELLOW );
}

/* ─── Core functions ──────────────────────────────────────────── */

/**
 * Hash a plain-text token using bcrypt and return the hash string.
 *
 * @param string $token  The plain-text access token.
 * @return string        The bcrypt hash.
 */
function arp_hash_token( string $token ): string {
    $hash = password_hash( $token, PASSWORD_BCRYPT, array( 'cost' => 10 ) );
    if ( false === $hash ) {
        out_error( 'Failed to generate hash. Is PASSWORD_BCRYPT available?' );
        exit( 1 );
    }
    return $hash;
}

/**
 * Append a hash to the tokens.hash file.
 *
 * @param string $hash  The bcrypt hash to append.
 * @return bool         True on success.
 */
function arp_append_hash( string $hash ): bool {
    global $tokens_file;

    // Create the file if it does not exist.
    if ( ! file_exists( $tokens_file ) ) {
        $dir = dirname( $tokens_file );
        if ( ! is_dir( $dir ) ) {
            mkdir( $dir, 0755, true );
        }
    }

    $result = file_put_contents(
        $tokens_file,
        $hash . "\n",
        FILE_APPEND | LOCK_EX
    );

    return false !== $result;
}

/**
 * Read all hashes from the tokens.hash file.
 *
 * @return array<int, string>
 */
function arp_read_hashes(): array {
    global $tokens_file;

    if ( ! file_exists( $tokens_file ) ) {
        return array();
    }

    $content = file_get_contents( $tokens_file );
    if ( false === $content ) {
        return array();
    }

    $lines = array_filter( array_map( 'trim', explode( "\n", $content ) ) );
    return array_values( $lines );
}

/**
 * Verify a plain-text token against all stored hashes.
 *
 * @param string $token  The plain-text access token.
 * @return bool          True if it matches any hash.
 */
function arp_verify_token( string $token ): bool {
    $hashes = arp_read_hashes();
    foreach ( $hashes as $hash ) {
        if ( password_verify( $token, $hash ) ) {
            return true;
        }
    }
    return false;
}

/* ─── Commands ────────────────────────────────────────────────── */

/**
 * --help  Show usage information.
 */
function arp_cmd_help(): void {
    out_bold( '' );
    out_bold( '╔══════════════════════════════════════════════════════════════╗' );
    out_bold( '║       Arvan Reseller — Token Hash Generator (v1.0)         ║' );
    out_bold( '╚══════════════════════════════════════════════════════════════╝' );
    out_bold( '' );
    out( 'DESCRIPTION:', C_CYAN );
    out( '  Hash access tokens with bcrypt and manage the tokens.hash' );
    out( '  file used by the Arvan Reseller Plugin.' );
    out_bold( '' );
    out( 'USAGE:', C_CYAN );
    out( '  php tools/generate-token.php <token>              Hash & append' );
    out( '  php tools/generate-token.php --init               Create initial file' );
    out( '  php tools/generate-token.php --verify <token>     Verify a token' );
    out( '  php tools/generate-token.php --list               List stored hashes' );
    out( '  php tools/generate-token.php --help               Show this help' );
    out_bold( '' );
    out( 'EXAMPLES:', C_CYAN );
    out( '  php tools/generate-token.php arvan_my_secret_token' );
    out( '  php tools/generate-token.php arvan_demo_2026' );
    out( '  php tools/generate-token.php --verify arvan_test_123' );
    out_bold( '' );
    out( 'NOTES:', C_CYAN );
    out( '  - Each token is hashed with PASSWORD_BCRYPT (cost 10).' );
    out( '  - Hashes are appended to:' );
    out( '      includes/tokens.hash', C_DIM );
    out( '  - One hash per line, no extra formatting.' );
    out_bold( '' );
}

/**
 * --init  Create initial tokens.hash with pre-generated demo hashes.
 */
function arp_cmd_init(): void {
    global $tokens_file;

    out_bold( '' );
    out_bold( '► Initializing tokens.hash with demo tokens…' );
    out_bold( '' );

    // Demo tokens to pre-generate.
    $demo_tokens = array(
        'arvan_test_123',
        'arvan_demo_2026',
        'arp_sample_token_alpha_2026',
        'arp_sample_token_beta_2026',
        'arp_reseller_license_xyz789',
    );

    // Build file content.
    $lines = array();
    foreach ( $demo_tokens as $token ) {
        $hash = arp_hash_token( $token );
        $lines[] = $hash;
        out_info( "  Token:  {$token}" );
        out_info( "  Hash:   {$hash}" );
        out( '' );
    }

    // Write the file (overwrite).
    $dir = dirname( $tokens_file );
    if ( ! is_dir( $dir ) ) {
        mkdir( $dir, 0755, true );
    }

    $content = implode( "\n", $lines ) . "\n";
    $result  = file_put_contents( $tokens_file, $content, LOCK_EX );

    if ( false === $result ) {
        out_error( "Failed to write: {$tokens_file}" );
        exit( 1 );
    }

    out_success( "Created {$tokens_file}" );
    out_success( count( $demo_tokens ) . " demo tokens hashed and stored." );
    out_bold( '' );
    out( '  You can now verify any demo token with:', C_DIM );
    out( '    php tools/generate-token.php --verify arvan_test_123', C_DIM );
    out_bold( '' );
}

/**
 * <token>  Hash a token and append to tokens.hash.
 *
 * @param string $token  The plain-text token.
 */
function arp_cmd_hash( string $token ): void {
    global $tokens_file;

    out_bold( '' );
    out_bold( "► Hashing token…" );
    out( '' );
    out_info( "  Input:    {$token}" );

    $hash = arp_hash_token( $token );
    out_info( "  Bcrypt:   {$hash}" );

    // Check for duplicates.
    $existing = arp_read_hashes();
    if ( in_array( $hash, $existing, true ) ) {
        out_warn( '  This exact hash already exists in tokens.hash.' );
    }

    if ( arp_append_hash( $hash ) ) {
        out_success( "Appended to {$tokens_file}" );
        out_info( '  Total hashes: ' . ( count( $existing ) + 1 ) );
    } else {
        out_error( "Failed to append to {$tokens_file}" );
        exit( 1 );
    }

    out_bold( '' );
}

/**
 * --verify <token>  Verify a token against stored hashes.
 *
 * @param string $token  The plain-text token.
 */
function arp_cmd_verify( string $token ): void {
    out_bold( '' );
    out_bold( "► Verifying token…" );
    out( '' );
    out_info( "  Input:  {$token}" );

    $hashes = arp_read_hashes();
    out_info( "  Hashes: " . count( $hashes ) . " stored" );

    if ( arp_verify_token( $token ) ) {
        out_success( 'Token is VALID ✔' );
    } else {
        out_error( 'Token is INVALID or not found ✘' );
        exit( 1 );
    }

    out_bold( '' );
}

/**
 * --list  List stored hashes (truncated for safety).
 */
function arp_cmd_list(): void {
    global $tokens_file;

    out_bold( '' );
    out_bold( '► Stored hashes in tokens.hash:' );
    out( '' );

    $hashes = arp_read_hashes();

    if ( empty( $hashes ) ) {
        out_warn( '  No hashes found.' );
        if ( ! file_exists( $tokens_file ) ) {
            out_info( "  File does not exist: {$tokens_file}" );
            out_info( '  Run --init to create it with demo tokens.' );
        }
    } else {
        out_info( '  Total: ' . count( $hashes ) . ' hash(es)' );
        out( '' );
        foreach ( $hashes as $i => $hash ) {
            $num  = $i + 1;
            $show = substr( $hash, 0, 20 ) . '…';
            out( "  [{$num}] {$show}" );
        }
    }

    out_bold( '' );
    out( '  Note: Plain-text tokens cannot be recovered from hashes.', C_DIM );
    out_bold( '' );
}

/* ─── Main entry point ────────────────────────────────────────── */

// Detect if running from CLI.
$is_cli = defined( 'STDOUT' ) && is_resource( STDOUT );

// Parse arguments.
$args = array_slice( $argv, 1 );

if ( empty( $args ) || in_array( $args[0], array( '--help', '-h', '?' ), true ) ) {
    arp_cmd_help();
    exit( 0 );
}

if ( '--init' === $args[0] ) {
    arp_cmd_init();
    exit( 0 );
}

if ( '--list' === $args[0] ) {
    arp_cmd_list();
    exit( 0 );
}

if ( '--verify' === $args[0] ) {
    if ( ! isset( $args[1] ) || '' === trim( $args[1] ) ) {
        out_error( 'Please provide a token to verify.' );
        out( '  Usage: php tools/generate-token.php --verify <token>' );
        exit( 1 );
    }
    arp_cmd_verify( trim( $args[1] ) );
    exit( 0 );
}

// Default: hash the token argument and append.
$token = trim( $args[0] );
if ( '' === $token ) {
    out_error( 'Token cannot be empty.' );
    out( '  Usage: php tools/generate-token.php <token>' );
    exit( 1 );
}

// Security check: warn if running in a web context.
if ( ! $is_cli && 'cli' !== php_sapi_name() ) {
    out_warn( '' );
    out_warn( 'WARNING: This script is being run outside CLI context.' );
    out_warn( 'It is recommended to run this script from the command line only.' );
    out_warn( '' );
}

arp_cmd_hash( $token );
exit( 0 );
