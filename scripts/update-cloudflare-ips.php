<?php
/**
 * Rewrites src/data/cloudflare-ips.php from Cloudflare's published lists.
 * Run before each release.
 *
 *   php scripts/update-cloudflare-ips.php [--source-dir=<dir with ips-v4 and ips-v6>] [--out=<file>]
 *
 * Without --source-dir the lists are fetched from https://www.cloudflare.com/ips-v4 and /ips-v6.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

$source = '';
$out    = dirname( __DIR__ ) . '/src/data/cloudflare-ips.php';
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( str_starts_with( $arg, '--source-dir=' ) ) {
		$source = rtrim( substr( $arg, 13 ), '/' );
	} elseif ( str_starts_with( $arg, '--out=' ) ) {
		$out = substr( $arg, 6 );
	} else {
		fwrite( STDERR, "update-cloudflare-ips: unknown argument {$arg}\n" );
		exit( 2 );
	}
}

/**
 * Read one list, from a file or from Cloudflare.
 *
 * @param string $source Folder with ips-v4 and ips-v6, or '' to fetch.
 * @param string $name   ips-v4 or ips-v6.
 */
function wpe_tuo_cf_read( string $source, string $name ): string {
	if ( '' !== $source ) {
		$text = file_get_contents( "{$source}/{$name}" );
		return false === $text ? '' : $text;
	}
	$curl = curl_init( "https://www.cloudflare.com/{$name}" );
	curl_setopt_array(
		$curl,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 20,
			CURLOPT_FAILONERROR    => true,
		)
	);
	$text = curl_exec( $curl );
	return is_string( $text ) ? $text : '';
}

/**
 * Keep the list only if every line is a CIDR of the right family.
 *
 * @param string $text   The list.
 * @param int    $family 4 or 6.
 * @param int    $min    Fewest entries that look like the real list.
 * @return list<string>
 */
function wpe_tuo_cf_parse( string $text, int $family, int $min ): array {
	$out = array();
	foreach ( preg_split( '/\R/', trim( $text ) ) as $line ) {
		$parts = explode( '/', trim( $line ) );
		$flag  = 4 === $family ? FILTER_FLAG_IPV4 : FILTER_FLAG_IPV6;
		$bits  = 4 === $family ? 32 : 128;
		if ( 2 !== count( $parts ) || false === filter_var( $parts[0], FILTER_VALIDATE_IP, $flag ) || ! ctype_digit( $parts[1] ) || (int) $parts[1] > $bits ) {
			fwrite( STDERR, "update-cloudflare-ips: not an IPv{$family} range: {$line}\n" );
			exit( 1 );
		}
		$out[] = trim( $line );
	}
	if ( count( $out ) < $min ) {
		fwrite( STDERR, 'update-cloudflare-ips: only ' . count( $out ) . " IPv{$family} ranges, refusing\n" );
		exit( 1 );
	}
	return $out;
}

$v4 = wpe_tuo_cf_parse( wpe_tuo_cf_read( $source, 'ips-v4' ), 4, 5 );
$v6 = wpe_tuo_cf_parse( wpe_tuo_cf_read( $source, 'ips-v6' ), 6, 3 );

$code = "<?php\n/**\n * Cloudflare's published IP ranges, written by scripts/update-cloudflare-ips.php. Do not edit by hand.\n *\n * @package WP_Edits_By_Tuonetti\n */\n\nreturn array(\n"
	. "\t'v4' => array(\n" . implode( '', array_map( static fn( $r ) => "\t\t'{$r}',\n", $v4 ) ) . "\t),\n"
	. "\t'v6' => array(\n" . implode( '', array_map( static fn( $r ) => "\t\t'{$r}',\n", $v6 ) ) . "\t),\n);\n";
file_put_contents( $out, $code );
echo 'Wrote ' . $out . ' (' . count( $v4 ) . ' IPv4, ' . count( $v6 ) . " IPv6 ranges)\n";
