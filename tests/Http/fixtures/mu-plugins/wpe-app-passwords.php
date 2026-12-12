<?php
/**
 * Test site only (never shipped): application passwords work without HTTPS.
 */

add_filter( 'wp_is_application_passwords_available', '__return_true' );
