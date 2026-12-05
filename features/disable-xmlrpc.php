<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Disable the XML-RPC interface.
 */
wpe_register_feature([
	'id'          => 'disable_xmlrpc',
	'title'       => 'Disable XML-RPC',
	'description' => 'Disables the XML-RPC API — a common brute-force and DDoS amplification vector. Does not affect the REST API.',
	'default'     => false,
	'callback'    => function( $settings ) {

		add_filter( 'xmlrpc_enabled', '__return_false' );

		// Remove X-Pingback header
		add_filter( 'wp_headers', function( $headers ) {
			unset( $headers['X-Pingback'] );
			return $headers;
		} );

		// Block direct requests to xmlrpc.php before WP processes them
		add_action( 'init', function() {
			if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
				status_header( 403 );
				header( 'Content-Type: text/plain; charset=UTF-8' );
				echo esc_html__( 'XML-RPC is disabled.', 'wpe-tuo' );
				exit;
			}
		} );
	},
]);
