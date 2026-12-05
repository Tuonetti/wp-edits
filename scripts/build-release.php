<?php
/**
 * Build the release files for one version.
 *
 * Usage: php scripts/build-release.php v1.2.3
 *
 * Run `composer install --no-dev` first. Writes to build/:
 *   wp-edits-by-tuonetti.zip   the plugin, ready to install
 *   wp-edits-by-tuonetti.json  update metadata that sites read
 *   SHA256SUMS                 checksums of both
 *   release-notes.md           this version's changelog section
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

const SLUG      = 'wp-edits-by-tuonetti';
const REPO_URL  = 'https://github.com/Tuonetti/wp-edits';
const MAIN_FILE = 'wp-edits-by-tuonetti.php';

/** Files and folders that go into the plugin, nothing else. */
const INCLUDE_PATHS = array(
	'wp-edits-by-tuonetti.php',
	'uninstall.php',
	'includes',
	'features',
	'vendor',
	'LICENSE',
	'README.md',
	'CHANGELOG.md',
);

/** Paths inside vendor/ that are never shipped. */
const VENDOR_EXCLUDE_PATTERNS = array(
	'#/\.git(/|$)#',
	'#/\.github(/|$)#',
	'#/tests?(/|$)#',
	'#/examples(/|$)#',
	'#/build(/|$)#',
	'#/phpunit\.xml(\.dist)?$#',
	'#/phpcs\.xml(\.dist)?$#',
	'#/\.editorconfig$#',
	'#/\.gitattributes$#',
	'#/\.gitignore$#',
	'#/svg-scanner\.php$#',
);

function fail( string $message ): void {
	fwrite( STDERR, "build-release: {$message}\n" );
	exit( 1 );
}

$root = dirname( __DIR__ );
chdir( $root );

$tag = $argv[1] ?? '';
if ( ! preg_match( '/^v(\d+\.\d+\.\d+)$/', $tag, $m ) ) {
	fail( 'give the tag, like v1.2.3' );
}
$version = $m[1];

// The tag, the plugin header and the version constant must agree.
$main = (string) file_get_contents( MAIN_FILE );
if ( ! preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', $main, $hv ) || $hv[1] !== $version ) {
	fail( 'the Version: header in ' . MAIN_FILE . " is not {$version}" );
}
if ( ! preg_match( "/define\(\s*'WPE_TUO_VERSION',\s*'([^']+)'/", $main, $cv ) || $cv[1] !== $version ) {
	fail( "WPE_TUO_VERSION is not {$version}" );
}
$header = function ( string $name ) use ( $main ): string {
	return preg_match( '/^\s*\*\s*' . preg_quote( $name, '/' ) . ':\s*(.+)$/m', $main, $hm ) ? trim( $hm[1] ) : '';
};

// This version's changelog section.
$changelog = (string) file_get_contents( 'CHANGELOG.md' );
if ( ! preg_match( '/^## \[?' . preg_quote( $version, '/' ) . '\]?[^\n]*\n(.*?)(?=^## |\z)/ms', $changelog, $cm ) ) {
	fail( "CHANGELOG.md has no section for {$version}" );
}
$notes = trim( $cm[1] );

if ( ! is_file( 'vendor/autoload.php' ) ) {
	fail( 'vendor/ is missing: run composer install --no-dev first' );
}

// Fresh build folder.
$build = $root . '/build';
if ( is_dir( $build ) ) {
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $build, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
	}
	rmdir( $build );
}
mkdir( $build, 0755, true );

// Collect the files.
$files = array();
foreach ( INCLUDE_PATHS as $path ) {
	if ( is_file( $path ) ) {
		$files[] = $path;
		continue;
	}
	if ( ! is_dir( $path ) ) {
		fail( "missing {$path}" );
	}
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $f ) {
		if ( $f->isLink() ) {
			fail( 'symbolic link in the package: ' . $f->getPathname() );
		}
		if ( ! $f->isFile() ) {
			continue;
		}
		$rel = str_replace( DIRECTORY_SEPARATOR, '/', $f->getPathname() );
		if ( 0 === strpos( $rel, 'vendor/' ) ) {
			foreach ( VENDOR_EXCLUDE_PATTERNS as $pattern ) {
				if ( preg_match( $pattern, $rel ) ) {
					continue 2;
				}
			}
		}
		$files[] = $rel;
	}
}
sort( $files );

// The zip: one top folder named after the plugin, so updates replace it in place.
$zip_path = $build . '/' . SLUG . '.zip';
$zip      = new ZipArchive();
if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
	fail( 'cannot create the zip' );
}
foreach ( $files as $rel ) {
	$zip->addFile( $rel, SLUG . '/' . $rel );
}
$zip->close();

// Changelog as simple HTML for the "View details" window in wp-admin.
// Wrapped lines are joined first: a list item or paragraph runs until a
// blank line, a heading or the next item.
$blocks = array();
foreach ( preg_split( '/\R/', $notes ) as $line ) {
	$line = trim( $line );
	if ( '' === $line ) {
		$blocks[] = null;
		continue;
	}
	if ( preg_match( '/^#{3,}\s*(.*)$/', $line, $hm ) ) {
		$blocks[] = array( 'h', $hm[1] );
		$blocks[] = null;
		continue;
	}
	if ( preg_match( '/^[-*]\s+(.*)$/', $line, $lm ) ) {
		$blocks[] = array( 'li', $lm[1] );
		continue;
	}
	$last = count( $blocks ) - 1;
	if ( $last >= 0 && is_array( $blocks[ $last ] ) && 'h' !== $blocks[ $last ][0] ) {
		$blocks[ $last ][1] .= ' ' . $line;
	} else {
		$blocks[] = array( 'p', $line );
	}
}
$inline = function ( string $text ): string {
	$text = htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	$text = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text );
	return (string) preg_replace( '/`(.+?)`/', '<code>$1</code>', $text );
};
$html    = '';
$in_list = false;
foreach ( $blocks as $block ) {
	if ( null === $block ) {
		continue;
	}
	if ( 'li' === $block[0] ) {
		if ( ! $in_list ) {
			$html   .= '<ul>';
			$in_list = true;
		}
		$html .= '<li>' . $inline( $block[1] ) . '</li>';
		continue;
	}
	if ( $in_list ) {
		$html   .= '</ul>';
		$in_list = false;
	}
	$html .= 'h' === $block[0] ? '<h4>' . $inline( $block[1] ) . '</h4>' : '<p>' . $inline( $block[1] ) . '</p>';
}
if ( $in_list ) {
	$html .= '</ul>';
}

$metadata = array(
	'name'            => $header( 'Plugin Name' ),
	'slug'            => SLUG,
	'version'         => $version,
	'download_url'    => REPO_URL . "/releases/download/v{$version}/" . SLUG . '.zip',
	'homepage'        => REPO_URL,
	'requires'        => $header( 'Requires at least' ),
	'requires_php'    => $header( 'Requires PHP' ),
	'last_updated'    => gmdate( 'Y-m-d H:i:s' ),
	'author'          => $header( 'Author' ),
	'author_homepage' => $header( 'Author URI' ),
	'sections'        => array(
		'description' => '<p>' . htmlspecialchars( $header( 'Description' ), ENT_QUOTES, 'UTF-8' ) . '</p>',
		'changelog'   => '<h4>' . $version . '</h4>' . $html,
	),
);
$tested = $header( 'Tested up to' );
if ( '' !== $tested ) {
	$metadata['tested'] = $tested;
}
file_put_contents( $build . '/' . SLUG . '.json', json_encode( $metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );

file_put_contents( $build . '/release-notes.md', $notes . "\n" );

$sums = '';
foreach ( array( SLUG . '.zip', SLUG . '.json' ) as $name ) {
	$sums .= hash_file( 'sha256', $build . '/' . $name ) . '  ' . $name . "\n";
}
file_put_contents( $build . '/SHA256SUMS', $sums );

printf( "Built %s %s: %d files\n", SLUG, $version, count( $files ) );
echo $sums;
