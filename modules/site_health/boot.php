<?php
/**
 * Site health.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\SiteHealth\Presenter;
use Tuonetti\WPEdits\Modules\SiteHealth\Runner;

return static function ( array $settings ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- every boot closure takes settings.
	add_action( Runner::EVENT, array( Runner::class, 'run_all' ) );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a signed token, verified in facts_request().
	if ( isset( $_GET[ Runner::FACTS_ARG ] ) ) {
		add_action( 'init', array( Runner::class, 'facts_request' ), 0 );
	}
	if ( is_admin() || wp_doing_cron() ) {
		Runner::schedule();
	}
	add_filter( 'site_status_tests', array( Presenter::class, 'site_status_tests' ) );
	add_filter( 'wpe_tuo_dashboard_health', array( Presenter::class, 'dashboard' ) );
	add_action( 'admin_post_' . Presenter::ACTION, array( Presenter::class, 'check_now_request' ) );
};
