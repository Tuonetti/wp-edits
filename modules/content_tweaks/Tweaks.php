<?php
/**
 * Content tweaks: shortcodes, the read-more link and the checks behind the card.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\ContentTweaks;

use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Overlaps;

/**
 * Helpers for boot.php.
 */
final class Tweaks {

	/** Shortcodes this module offers. */
	public const SHORTCODES = array( 'year', 'site_name', 'copyright' );

	/** @var list<string> Shortcodes left to another plugin in this request. */
	private static array $skipped = array();

	/**
	 * Register the shortcodes no other plugin has taken.
	 *
	 * @param int $from First year for [copyright]; 0 for the current year only.
	 */
	public static function shortcodes( int $from ): void {
		$callbacks     = array(
			'year'      => static function () {
				return (string) wp_date( 'Y' );
			},
			'site_name' => static function () {
				return esc_html( (string) get_bloginfo( 'name' ) );
			},
			'copyright' => static function () use ( $from ) {
				return self::copyright( $from, time() );
			},
		);
		self::$skipped = array();
		foreach ( $callbacks as $tag => $callback ) {
			if ( shortcode_exists( $tag ) ) {
				self::$skipped[] = $tag;
				continue;
			}
			add_shortcode( $tag, $callback );
		}
	}

	/**
	 * "© 2019–2026 Site name", or "© 2026 Site name" without an earlier first year.
	 *
	 * @param int $from First year; 0, the current year or a later one shows the current year only.
	 * @param int $now  Unix time to take the year from.
	 */
	public static function copyright( int $from, int $now ): string {
		$year  = (int) wp_date( 'Y', $now );
		$years = $from > 0 && $from < $year ? $from . '–' . $year : (string) $year;
		return trim( '© ' . $years . ' ' . esc_html( (string) get_bloginfo( 'name' ) ) );
	}

	/**
	 * The link after an automatic excerpt.
	 *
	 * @param string $text Link text.
	 */
	public static function more_link( string $text ): string {
		$url = get_permalink();
		if ( ! is_string( $url ) ) {
			return ' &hellip;';
		}
		return sprintf( ' &hellip; <a class="more-link" href="%1$s">%2$s</a>', esc_url( $url ), esc_html( $text ) );
	}

	/**
	 * Editor settings without the Openverse media tab.
	 *
	 * @param mixed $settings Editor settings.
	 * @return mixed
	 */
	public static function no_openverse( $settings ) {
		if ( is_array( $settings ) ) {
			$settings['enableOpenverseMediaCategory'] = false;
		}
		return $settings;
	}

	/**
	 * Whether SEOPress already sends attachment pages elsewhere.
	 */
	public static function seopress_redirects(): bool {
		if ( ! isset( Overlaps::active( 'seo' )['wp-seopress/seopress.php'] ) ) {
			return false;
		}
		$options = get_option( 'seopress_advanced_option_name' );
		return is_array( $options ) && ( ! empty( $options['seopress_advanced_advanced_attachments'] ) || ! empty( $options['seopress_advanced_advanced_attachments_file'] ) );
	}

	/**
	 * Lines for the module card.
	 *
	 * @return list<string>
	 */
	public static function info(): array {
		$settings = Options::settings( 'content_tweaks' );
		$lines    = array();
		if ( ! empty( $settings['no_attachment_pages'] ) && self::seopress_redirects() ) {
			$lines[] = __( 'SEOPress already sends attachment pages elsewhere, so they are left to it.', 'wpe-tuo' );
		}
		if ( array() !== self::$skipped ) {
			/* translators: %s: shortcode names. */
			$lines[] = sprintf( __( 'Left to another plugin that has them already: %s.', 'wpe-tuo' ), '[' . implode( '], [', self::$skipped ) . ']' );
		}
		return $lines;
	}
}
