<?php
/**
 * Users list extras.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\UsersExtras\LastLogin;

return static function ( array $settings ): void {
	unset( $settings );
	add_action( 'wp_login', array( LastLogin::class, 'record' ), 10, 2 );
	if ( ! is_admin() ) {
		return;
	}
	add_filter( 'manage_users_columns', array( LastLogin::class, 'columns' ) );
	add_filter( 'manage_users_sortable_columns', array( LastLogin::class, 'sortable' ) );
	add_filter( 'manage_users_custom_column', array( LastLogin::class, 'cell' ), 10, 3 );
	add_filter( 'users_list_table_query_args', array( LastLogin::class, 'query_args' ) );
	add_action( 'pre_user_query', array( LastLogin::class, 'sort_sql' ) );
	add_filter( 'views_users', array( LastLogin::class, 'views' ) );
};
