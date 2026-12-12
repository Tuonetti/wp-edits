<?php
/**
 * Boots the ticked modules, and only those.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * For each ticked module id found in the module index, requires that module's
 * boot file (which returns a closure) and calls it with the module's settings.
 * Ids from the database are only ever looked up in the index, never used to
 * build a path.
 */
final class Loader {

	/** @var array<string, true> Unknown ids already logged in this request. */
	private static array $logged = array();

	/** @var array{modules: array<string, bool>, settings: array<string, array<string, mixed>>} */
	private array $options;

	/** @var list<string> */
	private array $disabled;

	/**
	 * @param array<mixed>                         $options    The stored option (any shape).
	 * @param string                               $wp_version The site's WordPress version.
	 * @param array<string, array<string, mixed>>  $index      Module index, normally ModuleIndex::MODULES.
	 * @param string                               $disable    Kill switch: comma-separated ids, or "all".
	 */
	public function __construct(
		array $options,
		private string $wp_version,
		private array $index,
		string $disable = ''
	) {
		$this->options  = Options::normalise( $options );
		$this->disabled = array_values( array_filter( array_map( 'trim', explode( ',', strtolower( $disable ) ) ) ) );
	}

	/**
	 * Boot every ticked module that may run here.
	 *
	 * @return list<string> Ids booted, in stored order.
	 */
	public function load(): array {
		if ( in_array( 'all', $this->disabled, true ) ) {
			return array();
		}
		$booted = array();
		foreach ( array_keys( $this->options['modules'] ) as $id ) {
			if ( in_array( $id, $this->disabled, true ) ) {
				continue;
			}
			$entry = $this->index[ $id ] ?? null;
			if ( null === $entry ) {
				$this->log_unknown( $id );
				continue;
			}
			if ( version_compare( $this->wp_version, (string) $entry['min_wp'], '<' ) ) {
				continue;
			}
			$settings = Options::merge( (array) $entry['defaults'], $this->options['settings'][ $id ] ?? array() );
			if ( $this->boot_one( $id, $settings ) ) {
				$booted[] = $id;
			}
		}
		return $booted;
	}

	/**
	 * Boot one module from the index with the given settings.
	 *
	 * @param string               $id       Module id (must be in the index).
	 * @param array<string, mixed> $settings Settings, already merged with defaults.
	 */
	public function boot_one( string $id, array $settings ): bool {
		$entry = $this->index[ $id ] ?? null;
		if ( null === $entry ) {
			return false;
		}
		$boot = require WPE_TUO_DIR . $entry['boot'];
		if ( ! is_callable( $boot ) ) {
			return false;
		}
		$boot( $settings );
		return true;
	}

	/**
	 * Log an id that is not in the index, once per request.
	 *
	 * @param string $id Stored id.
	 */
	private function log_unknown( string $id ): void {
		$key = sanitize_key( $id );
		if ( isset( self::$logged[ $key ] ) ) {
			return;
		}
		self::$logged[ $key ] = true;
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- one line per request for a stored id this version does not know.
		error_log( 'WP-Edits: unknown module id ignored: ' . $key );
	}
}
