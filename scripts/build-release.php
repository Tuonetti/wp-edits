<?php
/**
 * Build the release files for one version.
 *
 * Usage: php scripts/build-release.php v1.2.3 [--out=<dir>]
 *
 * Run `composer install` and `php scripts/build-lib.php` first. Writes to
 * build/ (or --out):
 *   wp-edits-by-tuonetti.zip   the plugin, ready to install
 *   wp-edits-by-tuonetti.json  update metadata that sites read
 *   SHA256SUMS                 checksums of both
 *   release-notes.md           this version's changelog section
 *
 * The staged plugin folder is scanned with scan-banned.php before it is
 * zipped; a hit stops the build.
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
	'src',
	'modules',
	'assets',
	'languages',
	'lib',
	'LICENSE',
	'README.md',
	'CHANGELOG.md',
);

/** Paths that may be missing while there is nothing in them yet. */
const OPTIONAL_PATHS = array( 'modules', 'languages' );

/** Libraries the plugin needs at run time, built by scripts/build-lib.php. */
const LIB_FILES = array(
	'lib/plugin-update-checker/plugin-update-checker.php',
	'lib/svg-sanitize/Sanitizer.php',
);

function fail( string $message ): void {
	fwrite( STDERR, "build-release: {$message}\n" );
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

$root = dirname( __DIR__ );
chdir( $root );

$release_tag = '';
$build       = $root . '/build';
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( str_starts_with( $arg, '--out=' ) ) {
		$build = rtrim( substr( $arg, 6 ), '/' );
	} elseif ( '' === $release_tag ) {
		$release_tag = $arg;
	} else {
		fail( "unknown argument {$arg}" );
	}
}
// A pre-release tag (v2.0.0-dev) builds a test package; only plain versions are published.
if ( '' === $build || ! preg_match( '/^v(\d+\.\d+\.\d+)(-[0-9A-Za-z.]+)?$/', $release_tag, $m ) ) {
	fail( 'give the tag, like v1.2.3' );
}
$version    = $m[1] . ( $m[2] ?? '' );
$prerelease = '' !== ( $m[2] ?? '' );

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
if ( preg_match( '/^## \[?' . preg_quote( $version, '/' ) . '\]?[^\n]*\n(.*?)(?=^## |\z)/ms', $changelog, $cm ) ) {
	$notes = trim( $cm[1] );
} elseif ( $prerelease ) {
	$notes = 'Development build.';
} else {
	fail( "CHANGELOG.md has no section for {$version}" );
}

foreach ( LIB_FILES as $lib_file ) {
	if ( ! is_file( $lib_file ) ) {
		fail( "{$lib_file} is missing: run php scripts/build-lib.php first" );
	}
}

// Fresh build folder.
remove_tree( $build );
mkdir( $build, 0755, true );

// Collect the files.
$files = array();
foreach ( INCLUDE_PATHS as $include_path ) {
	if ( is_file( $include_path ) ) {
		$files[] = $include_path;
		continue;
	}
	if ( ! is_dir( $include_path ) ) {
		if ( in_array( $include_path, OPTIONAL_PATHS, true ) ) {
			continue;
		}
		fail( "missing {$include_path}" );
	}
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $include_path, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $f ) {
		if ( $f->isLink() ) {
			fail( 'symbolic link in the package: ' . $f->getPathname() );
		}
		if ( ! $f->isFile() || '.gitkeep' === $f->getFilename() ) {
			continue;
		}
		$files[] = str_replace( DIRECTORY_SEPARATOR, '/', $f->getPathname() );
	}
}
sort( $files );

// Stage the plugin folder and scan it before anything is zipped.
$stage = $build . '/stage/' . SLUG;
foreach ( $files as $rel ) {
	if ( ! is_dir( dirname( "{$stage}/{$rel}" ) ) ) {
		mkdir( dirname( "{$stage}/{$rel}" ), 0755, true );
	}
	if ( ! copy( $rel, "{$stage}/{$rel}" ) ) {
		fail( "cannot copy {$rel}" );
	}
}
$scan = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/scan-banned.php' ) . ' ' . escapeshellarg( $stage );
if ( is_file( $root . '/dev/banned-extra.txt' ) ) {
	$scan .= ' --extra=' . escapeshellarg( $root . '/dev/banned-extra.txt' );
}
passthru( $scan, $scan_code ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_passthru -- build script, run by hand or in CI.
if ( 0 !== $scan_code ) {
	remove_tree( $build . '/stage' );
	fail( 'the package holds banned words or secrets, see above' );
}

// The zip: one top folder named after the plugin, so updates replace it in place.
$zip_path = $build . '/' . SLUG . '.zip';
$zip      = new ZipArchive();
if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
	fail( 'cannot create the zip' );
}
foreach ( $files as $rel ) {
	$zip->addFile( "{$stage}/{$rel}", SLUG . '/' . $rel );
}
$zip->close();
remove_tree( $build . '/stage' );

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
$inline  = function ( string $text ): string {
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
$tested   = $header( 'Tested up to' );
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
