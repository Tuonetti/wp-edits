<?php
/**
 * Stand-ins for plugins that replace wp_mail(), read by Mailer::support() through reflection.
 * They are never called.
 *
 * @package WP_Edits_By_Tuonetti
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO, WordPress.NamingConventions.PrefixAllGlobals

/**
 * Copies core's checks, pre_wp_mail included.
 */
function wpe_tuo_fixture_mail_with_pre( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$atts = apply_filters( 'wp_mail', compact( 'to', 'subject', 'message', 'headers', 'attachments' ) );
	$pre  = apply_filters( 'pre_wp_mail', null, $atts );
	return null !== $pre ? $pre : true;
}

/**
 * An older copy: the wp_mail filter, but no pre_wp_mail.
 */
function wpe_tuo_fixture_mail_filter_only( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$atts = apply_filters( 'wp_mail', compact( 'to', 'subject', 'message', 'headers', 'attachments' ) );
	return is_array( $atts );
}

/**
 * Sends straight away, with no filters at all.
 */
function wpe_tuo_fixture_mail_bare( $to, $subject, $message, $headers = '', $attachments = array() ) {
	return '' !== $to;
}

/**
 * A thin wrapper, as FluentSMTP's wp_mail() is: the filters run in the function it calls.
 */
function wpe_tuo_fixture_mail_wrapper( $to, $subject, $message, $headers = '', $attachments = array() ) {
	return wpe_tuo_fixture_mail_with_pre( $to, $subject, $message, $headers, $attachments );
}

/**
 * A wrapper around a mailer with no filters.
 */
function wpe_tuo_fixture_mail_wrapper_bare( $to, $subject, $message, $headers = '', $attachments = array() ) {
	return wpe_tuo_fixture_mail_bare( $to, $subject, $message, $headers, $attachments );
}
