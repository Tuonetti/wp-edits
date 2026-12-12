<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\UsersExtras\LastLogin;
use Tuonetti\WPEdits\Tests\TestCase;

final class UsersExtrasTest extends TestCase {

	private const ID = 'users_extras';

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'users' );
		$this->set_modules( array( self::ID ) );
		$this->boot( self::ID );
	}

	public function tear_down(): void {
		unset( $_GET[ LastLogin::VIEW ] );
		parent::tear_down();
	}

	/**
	 * Users the list table would show with these arguments.
	 *
	 * @param array<string, mixed> $args List table arguments.
	 * @return list<int>
	 */
	private function listed( array $args = array() ): array {
		$args = apply_filters( 'users_list_table_query_args', $args + array( 'fields' => 'ID' ) );
		return array_map( 'intval', ( new \WP_User_Query( $args ) )->get_results() );
	}

	/** @return array{0: int, 1: int, 2: int} Recent, old and never-signed-in users. */
	private function three_users(): array {
		$recent = self::factory()->user->create();
		$old    = self::factory()->user->create();
		$never  = self::factory()->user->create();
		update_user_meta( $recent, LastLogin::META, wp_date( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ) );
		update_user_meta( $old, LastLogin::META, wp_date( 'Y-m-d', time() - 200 * DAY_IN_SECONDS ) );
		return array( $recent, $old, $never );
	}

	public function test_last_login_written_once_a_day(): void {
		$user   = self::factory()->user->create_and_get();
		$writes = 0;
		add_filter(
			'update_user_metadata',
			static function ( $check, $object_id, $key ) use ( &$writes ) {
				if ( LastLogin::META === $key ) {
					++$writes;
				}
				return $check;
			},
			10,
			3
		);
		do_action( 'wp_login', $user->user_login, $user );
		$this->assertSame( wp_date( 'Y-m-d' ), get_user_meta( $user->ID, LastLogin::META, true ) );
		$this->assertSame( 1, $writes );
		do_action( 'wp_login', $user->user_login, $user );
		$this->assertSame( 1, $writes, 'Same day: no write' );

		update_user_meta( $user->ID, LastLogin::META, '2020-01-01' );
		$writes = 0;
		do_action( 'wp_login', $user->user_login, $user );
		$this->assertSame( wp_date( 'Y-m-d' ), get_user_meta( $user->ID, LastLogin::META, true ) );
		$this->assertSame( 1, $writes );
	}

	public function test_columns_sortable(): void {
		$columns = apply_filters( 'manage_users_columns', array( 'username' => 'Username' ) );
		$this->assertArrayHasKey( 'wpe_tuo_last_login', $columns );
		$this->assertArrayHasKey( 'wpe_tuo_registered', $columns );
		$sortable = apply_filters( 'manage_users_sortable_columns', array() );
		$this->assertArrayHasKey( 'wpe_tuo_last_login', $sortable );
		$this->assertArrayHasKey( 'wpe_tuo_registered', $sortable );

		[ $recent, $old, $never ] = $this->three_users();
		update_option( 'date_format', 'Y-m-d' );
		$this->assertSame( get_user_meta( $recent, LastLogin::META, true ), apply_filters( 'manage_users_custom_column', '', 'wpe_tuo_last_login', $recent ) );
		$this->assertStringContainsString( 'Never', apply_filters( 'manage_users_custom_column', '', 'wpe_tuo_last_login', $never ) );
		$this->assertSame( 'kept', apply_filters( 'manage_users_custom_column', 'kept', 'other_column', $recent ), 'Other columns untouched' );

		$order = $this->listed(
			array(
				'orderby' => 'wpe_tuo_last_login',
				'order'   => 'desc',
				'include' => array( $recent, $old, $never ),
			)
		);
		$this->assertSame( array( $recent, $old ), array_slice( $order, 0, 2 ) );
		$this->assertContains( $never, $order, 'Users who never signed in stay in the list' );

		$by_registered = $this->listed(
			array(
				'orderby' => 'wpe_tuo_registered',
				'order'   => 'asc',
				'include' => array( $recent, $old, $never ),
			)
		);
		$this->assertCount( 3, $by_registered );
	}

	public function test_never_and_180_day_filters(): void {
		[ $recent, $old, $never ] = $this->three_users();
		$all                      = array( 'include' => array( $recent, $old, $never ) );

		$_GET[ LastLogin::VIEW ] = 'never';
		$this->assertSame( array( $never ), $this->listed( $all ) );
		$_GET[ LastLogin::VIEW ] = '180';
		$this->assertSame( array( $old ), $this->listed( $all ) );
		$_GET[ LastLogin::VIEW ] = 'bogus';
		$this->assertCount( 3, $this->listed( $all ) );
		unset( $_GET[ LastLogin::VIEW ] );

		$views = apply_filters( 'views_users', array( 'all' => 'All' ) );
		$this->assertArrayHasKey( 'wpe_tuo_never', $views );
		$this->assertArrayHasKey( 'wpe_tuo_180', $views );
		$this->assertStringContainsString( LastLogin::VIEW . '=never', $views['wpe_tuo_never'] );
	}
}
