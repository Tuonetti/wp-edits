<?php
/**
 * Build lib/ from the Composer packages the plugin ships.
 *
 * Usage: php scripts/build-lib.php   (after composer install)
 *
 * The plugin never loads vendor/autoload.php: another plugin may bundle the
 * same libraries at other versions. Instead:
 *   lib/plugin-update-checker/  a copy of the update checker (it is already
 *                               versioned by namespace, v6)
 *   lib/svg-sanitize/           the SVG sanitiser, rewritten under the
 *                               namespace Tuonetti\WPEdits\Lib\enshrined\svgSanitize
 *                               and loaded by the plugin's own autoloader
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

const OLD_NS = 'enshrined\\svgSanitize';
const NEW_NS = 'Tuonetti\\WPEdits\\Lib\\enshrined\\svgSanitize';

/** Paths inside the update checker that are never shipped. */
const PUC_SKIP = '#(^|/)(\.git[^/]*|\.github|build|examples|tests?|phpcs\.xml(\.dist)?|phpunit\.xml(\.dist)?|composer\.(json|lock)|\.editorconfig)(/|$)#';

function fail( string $message ): void {
	fwrite( STDERR, "build-lib: {$message}\n" );
	exit( 1 );
}

function remove_tree( string $dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		$f->isDir() && ! $f->isLink() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
	}
	rmdir( $dir );
}

function put( string $path, string $contents ): void {
	if ( ! is_dir( dirname( $path ) ) ) {
		mkdir( dirname( $path ), 0755, true );
	}
	if ( false === file_put_contents( $path, $contents ) ) {
		fail( "cannot write {$path}" );
	}
}

/**
 * Rewrite every name under the sanitiser's namespace to the prefixed one.
 *
 * @param string $code PHP source.
 */
function prefix_namespace( string $code ): string {
	$out = '';
	foreach ( PhpToken::tokenize( $code ) as $token ) {
		$text = $token->text;
		if ( $token->is( array( T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED ) ) ) {
			$lead = str_starts_with( $text, '\\' ) ? '\\' : '';
			$name = ltrim( $text, '\\' );
			if ( OLD_NS === $name || str_starts_with( $name, OLD_NS . '\\' ) ) {
				$text = $lead . NEW_NS . substr( $name, strlen( OLD_NS ) );
			}
		} elseif ( $token->is( array( T_COMMENT, T_DOC_COMMENT ) ) ) {
			$text = str_replace( '\\' . OLD_NS, '\\' . NEW_NS, $text );
		} elseif ( $token->is( T_CONSTANT_ENCAPSED_STRING ) && str_contains( $text, OLD_NS ) ) {
			fail( 'class name in a string, rewrite it by hand: ' . $text );
		}
		$out .= $text;
	}
	return $out;
}

$root   = dirname( __DIR__ );
$puc    = $root . '/vendor/yahnis-elsts/plugin-update-checker';
$svg    = $root . '/vendor/enshrined/svg-sanitize';
$lib    = $root . '/lib';
$copied = 0;

if ( ! is_file( $puc . '/plugin-update-checker.php' ) || ! is_file( $svg . '/src/Sanitizer.php' ) ) {
	fail( 'vendor/ is missing the libraries: run composer install first' );
}

remove_tree( $lib );

// The update checker, as it is.
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $puc, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$rel = substr( str_replace( DIRECTORY_SEPARATOR, '/', $f->getPathname() ), strlen( $puc ) + 1 );
	if ( $f->isLink() ) {
		fail( "symbolic link in the update checker: {$rel}" );
	}
	if ( ! $f->isFile() || preg_match( PUC_SKIP, $rel ) ) {
		continue;
	}
	put( "{$lib}/plugin-update-checker/{$rel}", (string) file_get_contents( $f->getPathname() ) );
	++$copied;
}

// The sanitiser, prefixed. The command-line scanner is not needed.
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $svg . '/src', FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$rel = substr( str_replace( DIRECTORY_SEPARATOR, '/', $f->getPathname() ), strlen( $svg . '/src' ) + 1 );
	if ( $f->isLink() ) {
		fail( "symbolic link in the sanitiser: {$rel}" );
	}
	if ( ! $f->isFile() || 'svg-scanner.php' === $rel || ! str_ends_with( $rel, '.php' ) ) {
		continue;
	}
	put( "{$lib}/svg-sanitize/{$rel}", prefix_namespace( (string) file_get_contents( $f->getPathname() ) ) );
	++$copied;
}
put( "{$lib}/svg-sanitize/LICENSE", (string) file_get_contents( $svg . '/LICENSE' ) );

printf( "build-lib: %d files in lib/\n", $copied + 1 );
