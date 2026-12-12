<?php
/**
 * Speculative loading, through WordPress's own filters (6.8+).
 *
 * @package WP_Edits_By_Tuonetti
 */

return static function ( array $settings ): void {
	$mode = (string) ( $settings['mode'] ?? 'prerender_moderate' );
	if ( 'off' === $mode ) {
		add_filter( 'wp_speculation_rules_configuration', '__return_null' );
	} elseif ( 'prerender_moderate' === $mode ) {
		add_filter(
			'wp_speculation_rules_configuration',
			// Only where WordPress itself would speculate: never for logged-in users.
			static fn( $config ) => null === $config ? null : array(
				'mode'      => 'prerender',
				'eagerness' => 'moderate',
			)
		);
	}

	$exclude = array_values( array_filter( (array) ( $settings['exclude'] ?? array() ), 'is_string' ) );
	if ( array() !== $exclude ) {
		add_filter(
			'wp_speculation_rules_href_exclude_paths',
			static fn( $paths ) => array_merge( (array) $paths, $exclude )
		);
	}
};
