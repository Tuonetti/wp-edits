<?php
/**
 * Users list extras: last login date, columns, sorting and views.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\UsersExtras;

/**
 * Keeps one date per user, in the site's time zone, and shows it on the Users screen.
 */
final class LastLogin {

	/** User meta: last login date, Y-m-d. */
	public const META = 'wpe_tuo_last_login';

	/** Query argument for the views: never or 180. */
	public const VIEW = 'wpe_tuo_login';

	private const LAST = 'wpe_tuo_last_login';

	private const REGISTERED = 'wpe_tuo_registered';

	private const STALE_DAYS = 180;

	/** Query variable that marks the list table's query as sorted by last login. */
	private const SORT = 'wpe_tuo_sort_last_login';

	/**
	 * Note today's date, unless it is already noted.
	 *
	 * @param mixed $login User login.
	 * @param mixed $user  User.
	 */
	public static function record( $login, $user ): void {
		unset( $login );
		if ( ! $user instanceof \WP_User || $user->ID < 1 ) {
			return;
		}
		$today = (string) wp_date( 'Y-m-d' );
		if ( get_user_meta( $user->ID, self::META, true ) !== $today ) {
			update_user_meta( $user->ID, self::META, $today );
		}
	}

	/**
	 * @param mixed $columns Columns.
	 * @return mixed
	 */
	public static function columns( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}
		$columns[ self::LAST ]       = __( 'Last login', 'wpe-tuo' );
		$columns[ self::REGISTERED ] = __( 'Registered', 'wpe-tuo' );
		return $columns;
	}

	/**
	 * @param mixed $columns Sortable columns.
	 * @return mixed
	 */
	public static function sortable( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}
		$columns[ self::LAST ]       = array( self::LAST, true );
		$columns[ self::REGISTERED ] = array( self::REGISTERED, true );
		return $columns;
	}

	/**
	 * One cell of the two columns.
	 *
	 * @param mixed $output  Output so far.
	 * @param mixed $column  Column.
	 * @param mixed $user_id User.
	 * @return mixed
	 */
	public static function cell( $output, $column, $user_id ) {
		if ( self::LAST === $column ) {
			$date = get_user_meta( (int) $user_id, self::META, true );
			if ( ! is_string( $date ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $date ) ) {
				return '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Never', 'wpe-tuo' ) . '</span><span aria-hidden="true" class="description"> ' . esc_html__( 'Never', 'wpe-tuo' ) . '</span>';
			}
			return esc_html( (string) mysql2date( (string) get_option( 'date_format' ), $date . ' 00:00:00' ) );
		}
		if ( self::REGISTERED === $column ) {
			$user = get_userdata( (int) $user_id );
			return $user instanceof \WP_User ? esc_html( (string) mysql2date( (string) get_option( 'date_format' ), get_date_from_gmt( $user->user_registered ) ) ) : '';
		}
		return $output;
	}

	/**
	 * Sorting by the two columns, and the two views.
	 *
	 * @param mixed $args User query arguments of the list table.
	 * @return mixed
	 */
	public static function query_args( $args ) {
		if ( ! is_array( $args ) ) {
			return $args;
		}
		$orderby = $args['orderby'] ?? '';
		if ( self::LAST === $orderby ) {
			// Sorted in sort_sql(): a meta query would drop, or mis-sort, users who never signed in.
			$args['orderby']    = 'login';
			$args[ self::SORT ] = true;
		} elseif ( self::REGISTERED === $orderby ) {
			$args['orderby'] = 'registered';
		}

		$view = self::view();
		if ( 'never' === $view ) {
			$args['meta_query'] = self::with_clause(
				$args,
				array(
					array(
						'key'     => self::META,
						'compare' => 'NOT EXISTS',
					),
				)
			);
		} elseif ( '180' === $view ) {
			$args['meta_query'] = self::with_clause(
				$args,
				array(
					array(
						'key'     => self::META,
						'value'   => self::cutoff(),
						'compare' => '<',
						'type'    => 'DATE',
					),
				)
			);
		}
		return $args;
	}

	/**
	 * Sort by last login with a LEFT JOIN on that one key, so users who never signed in stay in
	 * the list (last when newest first).
	 *
	 * @param mixed $query The user query.
	 */
	public static function sort_sql( $query ): void {
		global $wpdb;
		if ( ! $query instanceof \WP_User_Query || empty( $query->query_vars[ self::SORT ] ) ) {
			return;
		}
		$order                = 'ASC' === strtoupper( (string) ( $query->query_vars['order'] ?? '' ) ) ? 'ASC' : 'DESC';
		$query->query_from   .= $wpdb->prepare( " LEFT JOIN {$wpdb->usermeta} AS wpe_tuo_ll ON ( wpe_tuo_ll.user_id = {$wpdb->users}.ID AND wpe_tuo_ll.meta_key = %s )", self::META );
		$query->query_orderby = "ORDER BY wpe_tuo_ll.meta_value {$order}, {$wpdb->users}.user_login ASC";
	}

	/**
	 * "Never signed in" and "Not for 180 days" above the list.
	 *
	 * @param mixed $views Views.
	 * @return mixed
	 */
	public static function views( $views ) {
		if ( ! is_array( $views ) ) {
			return $views;
		}
		$base = admin_url( 'users.php' );
		$view = self::view();
		$list = array(
			'never' => array(
				/* translators: %s: number of users. */
				__( 'Never signed in %s', 'wpe-tuo' ),
				array(
					'key'     => self::META,
					'compare' => 'NOT EXISTS',
				),
			),
			'180'   => array(
				/* translators: %s: number of users. */
				__( 'Not for 180 days %s', 'wpe-tuo' ),
				array(
					'key'     => self::META,
					'value'   => self::cutoff(),
					'compare' => '<',
					'type'    => 'DATE',
				),
			),
		);
		foreach ( $list as $key => $item ) {
			$count                      = ( new \WP_User_Query(
				array(
					'fields'      => 'ID',
					'number'      => 1,
					'count_total' => true,
					'meta_query'  => array( $item[1] ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only on the Users screen, one count each.
				)
			) )->get_total();
			$views[ 'wpe_tuo_' . $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s</a>',
				esc_url( add_query_arg( self::VIEW, $key, $base ) ),
				$view === $key ? ' class="current" aria-current="page"' : '',
				sprintf( esc_html( $item[0] ), '<span class="count">(' . (int) $count . ')</span>' )
			);
		}
		return $views;
	}

	/**
	 * Add clauses to whatever meta query the arguments already hold.
	 *
	 * @param array<mixed> $args    Query arguments.
	 * @param array<mixed> $clauses Clauses to add.
	 * @return array<mixed>
	 */
	private static function with_clause( array $args, array $clauses ): array {
		$existing = $args['meta_query'] ?? array();
		if ( ! is_array( $existing ) || array() === $existing ) {
			return $clauses;
		}
		return array(
			'relation' => 'AND',
			$existing,
			$clauses,
		);
	}

	/**
	 * The view asked for, or ''.
	 */
	private static function view(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, it changes nothing.
		$view = isset( $_GET[ self::VIEW ] ) && is_string( $_GET[ self::VIEW ] ) ? sanitize_key( wp_unslash( $_GET[ self::VIEW ] ) ) : '';
		return in_array( $view, array( 'never', '180' ), true ) ? $view : '';
	}

	/**
	 * The date 180 days ago, in the site's time zone.
	 */
	private static function cutoff(): string {
		return (string) wp_date( 'Y-m-d', time() - self::STALE_DAYS * DAY_IN_SECONDS );
	}
}
