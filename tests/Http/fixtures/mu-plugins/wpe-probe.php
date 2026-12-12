<?php
/**
 * Test site only (never shipped): with the request header "X-WPE-Probe: 1",
 * appends what the plugin cost this request: its files, its hook callbacks
 * and its enqueued assets.
 */

if ( empty( $_SERVER['HTTP_X_WPE_PROBE'] ) ) {
	return;
}

add_action(
	'shutdown',
	static function (): void {
		$dir = realpath( WP_PLUGIN_DIR . '/wp-edits-by-tuonetti' );
		if ( false === $dir ) {
			return;
		}
		$dir .= '/';
		$rel  = static function ( string $file ) use ( $dir ): ?string {
			$real = realpath( $file );
			if ( false === $real || ! str_starts_with( $real, $dir ) ) {
				return null;
			}
			$r = substr( $real, strlen( $dir ) );
			// The test site itself lives under tests/tmp/ of the plugin folder.
			return str_starts_with( $r, 'tests/' ) ? null : $r;
		};

		$files = array();
		foreach ( get_included_files() as $file ) {
			$r = $rel( $file );
			if ( null !== $r ) {
				$files[] = $r;
			}
		}

		$hooks = array();
		foreach ( $GLOBALS['wp_filter'] as $hook => $wp_hook ) {
			foreach ( $wp_hook->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$fn = $callback['function'];
					try {
						if ( is_string( $fn ) && str_contains( $fn, '::' ) ) {
							$fn = explode( '::', $fn, 2 );
						}
						if ( is_array( $fn ) ) {
							$ref  = new ReflectionMethod( $fn[0], $fn[1] );
							$name = $ref->getDeclaringClass()->getName() . '::' . $ref->getName();
						} elseif ( $fn instanceof Closure || is_string( $fn ) ) {
							$ref  = new ReflectionFunction( $fn );
							$name = $fn instanceof Closure ? 'closure@' . ( $rel( (string) $ref->getFileName() ) ?? '' ) . ':' . $ref->getStartLine() : $fn;
						} else {
							continue;
						}
					} catch ( ReflectionException $e ) {
						continue;
					}
					if ( null !== $rel( (string) $ref->getFileName() ) ) {
						$hooks[] = $hook . ':' . $name;
					}
				}
			}
		}

		$assets = array();
		$url    = content_url( '/plugins/wp-edits-by-tuonetti/' );
		foreach ( array( wp_styles(), wp_scripts() ) as $deps ) {
			foreach ( array_merge( $deps->queue, $deps->done ) as $handle ) {
				$src = isset( $deps->registered[ $handle ] ) ? (string) $deps->registered[ $handle ]->src : '';
				if ( '' !== $src && str_starts_with( $src, $url ) ) {
					$assets[] = $src;
				}
			}
		}

		$files  = array_values( array_unique( $files ) );
		$hooks  = array_values( array_unique( $hooks ) );
		$assets = array_values( array_unique( $assets ) );
		sort( $files );
		sort( $hooks );
		sort( $assets );
		echo '<!--wpe-probe:' . wp_json_encode( compact( 'files', 'hooks', 'assets' ) ) . '-->';
	},
	PHP_INT_MAX
);
