<?php
/**
 * Translation check, part of `composer checks`.
 *
 *   php scripts/check-i18n.php
 *
 * Extracts every string from the plugin again (WP-CLI i18n make-pot, in a
 * temporary folder) and fails when:
 *   - the extractor warns (for example a placeholder without a translators: comment),
 *   - languages/wpe-tuo.pot holds a different set of strings,
 *   - a string is missing from languages/wpe-tuo-fi.po or has no translation,
 *   - wpe-tuo-fi.po holds a string the plugin no longer has,
 *   - wpe-tuo-fi.mo or wpe-tuo-fi.l10n.php do not match wpe-tuo-fi.po.
 *
 * Needs WP-CLI: tests/tmp/wp-cli.phar (from tests/bin/install-wp.sh) or the
 * path in WPE_TUO_WP_CLI.
 *
 * @package Tuonetti\WPEdits
 */

declare(strict_types=1);

const I18N_DOMAIN  = 'wpe-tuo';
const I18N_EXCLUDE = 'dev,tests,lib,vendor,scripts,build';

/**
 * Reads a .po or .pot file.
 *
 * @param string $path File path.
 * @return array<string, list<string>> Key (context EOT msgid) => translations, one per plural form.
 */
function wpe_tuo_read_po( string $path ): array {
	$entries = array();
	$current = array();
	$field   = '';
	$flush   = static function () use ( &$entries, &$current ): void {
		if ( isset( $current['msgid'] ) && '' !== $current['msgid'] ) {
			$key   = isset( $current['msgctxt'] ) ? $current['msgctxt'] . "\4" . $current['msgid'] : $current['msgid'];
			$forms = array();
			foreach ( $current as $name => $value ) {
				if ( 'msgstr' === $name || str_starts_with( $name, 'msgstr[' ) ) {
					$forms[] = $value;
				}
			}
			$entries[ $key ] = $forms;
		}
		$current = array();
	};
	$lines   = file( $path, FILE_IGNORE_NEW_LINES );
	if ( false === $lines ) {
		fwrite( STDERR, "check-i18n: cannot read $path\n" );
		exit( 2 );
	}
	foreach ( $lines as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			$flush();
			continue;
		}
		if ( str_starts_with( $line, '#' ) ) {
			continue;
		}
		if ( preg_match( '/^(msgctxt|msgid_plural|msgid|msgstr(?:\[\d+\])?)\s+"(.*)"$/', $line, $m ) ) {
			$field             = $m[1];
			$current[ $field ] = stripcslashes( $m[2] );
		} elseif ( preg_match( '/^"(.*)"$/', $line, $m ) && '' !== $field ) {
			$current[ $field ] .= stripcslashes( $m[1] );
		}
	}
	$flush();
	return $entries;
}

/**
 * Reads a .mo file.
 *
 * @param string $path File path.
 * @return array<string, list<string>> Same shape as wpe_tuo_read_po().
 */
function wpe_tuo_read_mo( string $path ): array {
	$data = (string) file_get_contents( $path );
	$head = unpack( 'V1magic', $data );
	$le   = is_array( $head ) && 0x950412de === $head['magic'];
	$fmt  = $le ? 'V' : 'N';
	$info = unpack( "{$fmt}1magic/{$fmt}1revision/{$fmt}1count/{$fmt}1originals/{$fmt}1translations", $data );
	if ( ! is_array( $info ) ) {
		return array();
	}
	$out = array();
	for ( $i = 0; $i < $info['count']; $i++ ) {
		$orig = unpack( "{$fmt}2", $data, $info['originals'] + 8 * $i );
		$tran = unpack( "{$fmt}2", $data, $info['translations'] + 8 * $i );
		if ( ! is_array( $orig ) || ! is_array( $tran ) ) {
			return array();
		}
		$key = substr( $data, $orig[2], $orig[1] );
		if ( '' === $key ) {
			continue;
		}
		$key         = explode( "\0", $key )[0];
		$out[ $key ] = explode( "\0", substr( $data, $tran[2], $tran[1] ) );
	}
	return $out;
}

$root   = dirname( __DIR__ );
$wp_cli = getenv( 'WPE_TUO_WP_CLI' ) ? (string) getenv( 'WPE_TUO_WP_CLI' ) : "$root/tests/tmp/wp-cli.phar";
if ( ! is_file( $wp_cli ) ) {
	fwrite( STDERR, "check-i18n: WP-CLI not found at $wp_cli. Run: bash tests/bin/install-wp.sh\n" );
	exit( 2 );
}

$tmp = sys_get_temp_dir() . '/wpe-tuo-i18n-' . bin2hex( random_bytes( 6 ) );
mkdir( $tmp, 0700 );
$pot     = "$tmp/" . I18N_DOMAIN . '.pot';
$command = sprintf(
	'%s %s --allow-root i18n make-pot %s %s --exclude=%s --slug=wp-edits-by-tuonetti --domain=%s 2>&1',
	escapeshellarg( PHP_BINARY ),
	escapeshellarg( $wp_cli ),
	escapeshellarg( $root ),
	escapeshellarg( $pot ),
	escapeshellarg( I18N_EXCLUDE ),
	escapeshellarg( I18N_DOMAIN )
);
exec( $command, $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- check script, run by hand or in CI.

$problems = array();
if ( 0 !== $status || ! is_file( $pot ) ) {
	$problems[] = "make-pot failed:\n  " . implode( "\n  ", $output );
} else {
	foreach ( $output as $line ) {
		if ( str_starts_with( $line, 'Warning:' ) ) {
			$problems[] = $line;
		}
	}
	$fresh    = wpe_tuo_read_po( $pot );
	$shipped  = wpe_tuo_read_po( "$root/languages/" . I18N_DOMAIN . '.pot' );
	$finnish  = wpe_tuo_read_po( "$root/languages/" . I18N_DOMAIN . '-fi.po' );
	$show     = static fn( string $key ): string => str_replace( "\4", ' | ', $key );
	$stale    = array_merge( array_diff_key( $fresh, $shipped ), array_diff_key( $shipped, $fresh ) );
	$missing  = array_diff_key( $fresh, $finnish );
	$obsolete = array_diff_key( $finnish, $fresh );
	if ( array() !== $stale ) {
		$problems[] = 'languages/' . I18N_DOMAIN . '.pot is out of date (' . count( $stale ) . ' strings differ): run make-pot again.';
	}
	foreach ( array_keys( $missing ) as $key ) {
		$problems[] = 'Missing from wpe-tuo-fi.po: ' . $show( $key );
	}
	foreach ( array_keys( $obsolete ) as $key ) {
		$problems[] = 'In wpe-tuo-fi.po but no longer in the plugin: ' . $show( $key );
	}
	foreach ( array_intersect_key( $finnish, $fresh ) as $key => $forms ) {
		if ( array() === $forms || in_array( '', $forms, true ) ) {
			$problems[] = 'Not translated in wpe-tuo-fi.po: ' . $show( $key );
		}
	}

	$mo  = wpe_tuo_read_mo( "$root/languages/" . I18N_DOMAIN . '-fi.mo' );
	$php = is_file( "$root/languages/" . I18N_DOMAIN . '-fi.l10n.php' ) ? include "$root/languages/" . I18N_DOMAIN . '-fi.l10n.php' : array();
	$l10 = array();
	foreach ( (array) ( $php['messages'] ?? array() ) as $key => $value ) {
		$l10[ (string) $key ] = explode( "\0", (string) $value );
	}
	if ( $mo != $finnish ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- order of keys does not matter.
		$problems[] = 'wpe-tuo-fi.mo does not match wpe-tuo-fi.po: run wp i18n make-mo languages/wpe-tuo-fi.po languages';
	}
	if ( $l10 != $finnish ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- order of keys does not matter.
		$problems[] = 'wpe-tuo-fi.l10n.php does not match wpe-tuo-fi.po: run wp i18n make-php languages/wpe-tuo-fi.po languages';
	}
}

array_map( 'unlink', glob( "$tmp/*" ) ? glob( "$tmp/*" ) : array() );
rmdir( $tmp );

if ( array() !== $problems ) {
	fwrite( STDERR, "check-i18n:\n  " . implode( "\n  ", $problems ) . "\n" );
	exit( 1 );
}
echo 'OK: ' . count( $fresh ) . " strings, all translated in Finnish\n";
