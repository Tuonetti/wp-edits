<?php
/**
 * Fail when a tree holds words or secrets that must never be published.
 *
 * Usage: php scripts/scan-banned.php <dir> [--extra=<file>] [--skip=<relative path>]...
 *
 * Looks for tool names that do not belong in the published plugin and for
 * the shapes of common tokens and private keys. --extra adds one regular
 * expression per line from a private file (# starts a comment). Prints
 * "<file>:<line> <rule>" for each hit, never the text it found, and exits 1
 * when there is any.
 *
 * The names are stored ROT13-encoded, so this file never contains the words
 * it hunts for.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

const NAMES_ROT13 = 'pynhqr|naguebcvp|pungtcg|bcranv|pbcvybg|pbqrk|trzvav|pb-nhguberq-ol';

const TOKEN_RULES = array(
	'token: GitHub fine-grained' => '/github_pat_[A-Za-z0-9_]{20,}/',
	'token: GitHub'              => '/gh[pousr]_[A-Za-z0-9]{30,}/',
	'token: AWS access key'      => '/AKIA[0-9A-Z]{16}/',
	'token: Slack'               => '/xox[abpr]-/',
	'private key'                => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
);

function usage( string $message ): void {
	fwrite( STDERR, "scan-banned: {$message}\nUsage: php scripts/scan-banned.php <dir> [--extra=<file>] [--skip=<relative path>]...\n" );
	exit( 2 );
}

$dir   = '';
$extra = '';
$skips = array( '.git' );
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( str_starts_with( $arg, '--extra=' ) ) {
		$extra = substr( $arg, 8 );
	} elseif ( str_starts_with( $arg, '--skip=' ) ) {
		$skips[] = trim( str_replace( '\\', '/', substr( $arg, 7 ) ), '/' );
	} elseif ( '' === $dir && ! str_starts_with( $arg, '--' ) ) {
		$dir = $arg;
	} else {
		usage( "unknown argument {$arg}" );
	}
}
if ( '' === $dir || ! is_dir( $dir ) ) {
	usage( 'give a folder to scan' );
}

// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_str_rot13 -- keeps the names out of the published tree, see above.
$rules = array( 'name' => '/' . str_rot13( NAMES_ROT13 ) . '/i' ) + TOKEN_RULES;

if ( '' !== $extra ) {
	if ( ! is_file( $extra ) ) {
		fwrite( STDERR, "scan-banned: no extra pattern file at {$extra}, scanning without it\n" );
	} else {
		foreach ( (array) file( $extra, FILE_IGNORE_NEW_LINES ) as $n => $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || str_starts_with( $line, '#' ) ) {
				continue;
			}
			$pattern = '~' . str_replace( '~', '\\~', $line ) . '~i';
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern is reported by line below.
			if ( false === @preg_match( $pattern, '' ) ) {
				usage( 'invalid pattern on line ' . ( $n + 1 ) . ' of the extra file' );
			}
			$rules[ 'extra line ' . ( $n + 1 ) ] = $pattern;
		}
	}
}

$root  = rtrim( str_replace( '\\', '/', $dir ), '/' );
$hits  = 0;
$files = 0;
$it    = new RecursiveIteratorIterator(
	new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		static function ( SplFileInfo $f ) use ( $root, $skips ): bool {
			$rel = ltrim( substr( str_replace( '\\', '/', $f->getPathname() ), strlen( $root ) ), '/' );
			foreach ( $skips as $skip ) {
				if ( $rel === $skip || str_starts_with( $rel, $skip . '/' ) ) {
					return false;
				}
			}
			return true;
		}
	)
);
foreach ( $it as $f ) {
	if ( ! $f->isFile() ) {
		continue;
	}
	++$files;
	$rel   = ltrim( substr( str_replace( '\\', '/', $f->getPathname() ), strlen( $root ) ), '/' );
	$lines = preg_split( '/\r\n|\n|\r/', (string) file_get_contents( $f->getPathname() ) );
	foreach ( (array) $lines as $i => $line ) {
		foreach ( $rules as $rule => $pattern ) {
			if ( 1 === preg_match( $pattern, (string) $line ) ) {
				printf( "%s:%d %s\n", $rel, $i + 1, $rule );
				++$hits;
			}
		}
	}
}

if ( $hits > 0 ) {
	fwrite( STDERR, "scan-banned: {$hits} hit(s) in {$files} files\n" );
	exit( 1 );
}
printf( "scan-banned: %d files clean\n", $files );
