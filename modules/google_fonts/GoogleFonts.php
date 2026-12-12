<?php
/**
 * Removes Google Fonts stylesheets and records who added them.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\GoogleFonts;

/**
 * WordPress keeps no record of who enqueued a style, so the owner is
 * guessed from the handle: a handle that starts with an active plugin's or
 * the theme's folder name belongs to it.
 */
final class GoogleFonts {

	/** Option holding what was seen: {time, handles: handle => owner}. Not autoloaded. */
	public const OPTION = 'wpe_tuo_gfonts_seen';

	/** Hosts that serve Google Fonts. */
	private const HOSTS = array( 'fonts.googleapis.com', 'fonts.gstatic.com' );

	/** @var array<string, string> Handles removed in this request => owner. */
	private static array $removed = array();

	/**
	 * Dequeue every queued style served from Google Fonts.
	 */
	public static function dequeue(): void {
		$styles = wp_styles();
		$found  = array();
		foreach ( $styles->queue as $handle ) {
			$src = isset( $styles->registered[ $handle ] ) ? $styles->registered[ $handle ]->src : '';
			if ( is_string( $src ) && self::is_google( $src ) ) {
				wp_dequeue_style( $handle );
				$found[ $handle ] = self::owner( $handle );
			}
		}
		if ( array() === $found ) {
			return;
		}
		self::$removed = array_merge( self::$removed, $found );
		self::remember( self::$removed );
	}

	/**
	 * @param mixed  $urls          Resource hints.
	 * @param string $relation_type Hint type.
	 * @return mixed
	 */
	public static function hints( mixed $urls, string $relation_type = '' ): mixed {
		if ( ! is_array( $urls ) || ! in_array( $relation_type, array( 'preconnect', 'dns-prefetch', 'preload' ), true ) ) {
			return $urls;
		}
		return array_values(
			array_filter(
				$urls,
				static function ( $hint ): bool {
					$href = is_array( $hint ) ? ( $hint['href'] ?? '' ) : $hint;
					return ! ( is_string( $href ) && self::is_google( $href ) );
				}
			)
		);
	}

	/**
	 * What the settings card lists: each removed stylesheet and its likely owner.
	 *
	 * @return list<string>
	 */
	public static function info(): array {
		$seen = get_option( self::OPTION );
		if ( ! is_array( $seen ) || empty( $seen['handles'] ) || ! is_array( $seen['handles'] ) ) {
			return array( __( 'No Google Fonts seen yet. The list fills in after visitors open the site.', 'wpe-tuo' ) );
		}
		$lines = array();
		foreach ( $seen['handles'] as $handle => $owner ) {
			/* translators: 1: stylesheet handle, 2: plugin or theme name. */
			$lines[] = sprintf( __( '%1$s, added by %2$s', 'wpe-tuo' ), (string) $handle, self::owner_name( (string) $owner ) );
		}
		return $lines;
	}

	/**
	 * Whether a URL points at Google Fonts.
	 *
	 * @param string $url URL, possibly protocol-relative.
	 */
	private static function is_google( string $url ): bool {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) && in_array( strtolower( $host ), self::HOSTS, true );
	}

	/**
	 * "plugin:<folder>", "theme:<folder>" or "" when unknown.
	 *
	 * @param string $handle Style handle.
	 */
	private static function owner( string $handle ): string {
		$handle  = strtolower( $handle );
		$best    = '';
		$length  = 0;
		$folders = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( is_string( $file ) && str_contains( $file, '/' ) ) {
				$folders[ 'plugin:' . strtolower( dirname( $file ) ) ] = strtolower( dirname( $file ) );
			}
		}
		$folders[ 'theme:' . get_stylesheet() ] = strtolower( get_stylesheet() );
		$folders[ 'theme:' . get_template() ]   = strtolower( get_template() );
		foreach ( $folders as $owner => $folder ) {
			$match = $handle === $folder || str_starts_with( $handle, $folder . '-' ) || str_starts_with( $handle, $folder . '_' );
			if ( $match && strlen( $folder ) > $length ) {
				$best   = $owner;
				$length = strlen( $folder );
			}
		}
		return $best;
	}

	/**
	 * A readable name for an owner.
	 *
	 * @param string $owner "plugin:<folder>", "theme:<folder>" or "".
	 */
	private static function owner_name( string $owner ): string {
		if ( str_starts_with( $owner, 'plugin:' ) ) {
			$folder = substr( $owner, 7 );
			// The settings page runs in wp-admin, where get_plugins() is loaded.
			foreach ( function_exists( 'get_plugins' ) ? get_plugins() : array() as $file => $data ) {
				if ( dirname( $file ) === $folder && ! empty( $data['Name'] ) ) {
					return (string) $data['Name'];
				}
			}
			/* translators: %s: plugin folder name. */
			return sprintf( __( 'the plugin in %s', 'wpe-tuo' ), $folder );
		}
		if ( str_starts_with( $owner, 'theme:' ) ) {
			$theme = wp_get_theme( substr( $owner, 6 ) );
			/* translators: %s: theme name. */
			return sprintf( __( 'the theme %s', 'wpe-tuo' ), $theme->exists() ? $theme->get( 'Name' ) : substr( $owner, 6 ) );
		}
		return __( 'an unknown plugin or theme', 'wpe-tuo' );
	}

	/**
	 * Store what was seen, at most once a day.
	 *
	 * @param array<string, string> $handles Handle => owner.
	 */
	private static function remember( array $handles ): void {
		$seen = get_option( self::OPTION );
		if ( is_array( $seen ) && isset( $seen['time'] ) && (int) $seen['time'] > time() - DAY_IN_SECONDS ) {
			return;
		}
		update_option(
			self::OPTION,
			array(
				'time'    => time(),
				'handles' => $handles,
			),
			false
		);
	}
}
