<?php
/**
 * Turns an exported logo into an SVG that is safe to print inline and to use as a data URI:
 * class fills from the <style> block become fill attributes, and the XML prologue, comments,
 * <style>, id, style, class, xml:space, enable-background, version, x, y and xlink go.
 *
 *   php scripts/clean-svg.php <in.svg> <out.svg>
 *
 * Refuses files with scripts, event handlers, links or foreign elements.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

if ( 3 !== count( $argv ) ) {
	fwrite( STDERR, "usage: php scripts/clean-svg.php <in.svg> <out.svg>\n" );
	exit( 2 );
}
[ , $in, $out ] = $argv;

/**
 * Stop with a message.
 *
 * @param string $message Why.
 */
function wpe_tuo_svg_fail( string $message ): void {
	fwrite( STDERR, "clean-svg: {$message}\n" );
	exit( 1 );
}

$source = file_get_contents( $in );
if ( false === $source ) {
	wpe_tuo_svg_fail( "cannot read {$in}" );
}
$doc = new DOMDocument();
if ( ! $doc->loadXML( $source, LIBXML_NONET | LIBXML_NOBLANKS ) ) {
	wpe_tuo_svg_fail( "{$in} is not well-formed XML" );
}
$svg = $doc->documentElement;
if ( null === $svg || 'svg' !== $svg->localName ) {
	wpe_tuo_svg_fail( "{$in} is not an SVG" );
}

$fills = array();
foreach ( iterator_to_array( $doc->getElementsByTagName( 'style' ) ) as $style ) {
	preg_match_all( '/\.([a-zA-Z0-9_-]+)\s*\{\s*fill\s*:\s*(#[0-9a-fA-F]{3,6})\s*;?\s*\}/', $style->textContent, $m, PREG_SET_ORDER );
	foreach ( $m as $rule ) {
		$fills[ $rule[1] ] = strtoupper( $rule[2] );
	}
	$style->parentNode->removeChild( $style );
}

$xpath = new DOMXPath( $doc );
foreach ( iterator_to_array( $xpath->query( '//comment()' ) ) as $xml_comment ) {
	$xml_comment->parentNode->removeChild( $xml_comment );
}

$allowed = array( 'svg', 'g', 'path', 'polygon', 'polyline', 'rect', 'circle', 'ellipse', 'line' );
$drop    = array( 'id', 'style', 'class', 'version', 'x', 'y', 'enable-background', 'space' );
foreach ( iterator_to_array( $xpath->query( '//*' ) ) as $node ) {
	if ( ! in_array( $node->localName, $allowed, true ) ) {
		wpe_tuo_svg_fail( "element <{$node->localName}> is not allowed" );
	}
	$class = $node->getAttribute( 'class' );
	if ( '' !== $class ) {
		if ( ! isset( $fills[ $class ] ) ) {
			wpe_tuo_svg_fail( "no fill for class {$class}" );
		}
		$node->setAttribute( 'fill', $fills[ $class ] );
	}
	foreach ( iterator_to_array( $node->attributes ) as $attribute ) {
		$name = strtolower( $attribute->localName );
		if ( str_starts_with( $name, 'on' ) || 'href' === $name ) {
			wpe_tuo_svg_fail( "attribute {$attribute->nodeName} is not allowed" );
		}
		if ( in_array( $name, $drop, true ) ) {
			$node->removeAttributeNode( $attribute );
		}
	}
}
$svg->removeAttributeNS( 'http://www.w3.org/1999/xlink', 'xlink' );

$text = (string) $doc->saveXML( $svg );
$text = str_replace( ' xmlns:xlink="http://www.w3.org/1999/xlink"', '', $text );
$text = preg_replace( '/\s+/', ' ', $text );
$text = str_replace( array( '> <', ' />' ), array( '><', '/>' ), $text );
$text = str_replace( '"/>', '" />', $text ); // The form wp_kses() prints, so the inline logo passes through it unchanged.
foreach ( array( '<script', 'href=', '<style', 'class=', 'style=' ) as $bad ) {
	if ( str_contains( $text, $bad ) ) {
		wpe_tuo_svg_fail( "output still contains {$bad}" );
	}
}
file_put_contents( $out, trim( $text ) . "\n" );
echo "Wrote {$out}\n";
