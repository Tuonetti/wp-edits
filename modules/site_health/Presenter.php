<?php
/**
 * Site health: what each person sees.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Brand;
use Tuonetti\WPEdits\Options;

/**
 * Those who manage WP-Edits get the checks on Tools > Site Health and the summary
 * in the Tuonetti dashboard box. Everyone else gets one calm line. Administrators
 * also get the offer to move to Tuonetti's hosting when the host holds the site
 * back and the "Hosted by Tuonetti" switch says another host runs it; while the
 * switch is not set, nobody gets the offer.
 */
final class Presenter {

	public const ACTION = 'wpe_tuo_health_check';

	/** Request cache for the facts, so one Site Health screen gathers them once. */
	private const CACHE_GROUP = 'wpe_tuo_health';

	/**
	 * Add Tuonetti's checks as direct tests, for managers only. Network checks show the stored result.
	 *
	 * @param mixed $tests Core's tests.
	 * @return mixed
	 */
	public static function site_status_tests( mixed $tests ): mixed {
		if ( ! is_array( $tests ) || ! Access::can_manage() ) {
			return $tests;
		}
		foreach ( Runner::checks() as $check ) {
			$tests['direct'][ 'wpe_tuo_' . $check->id() ] = array(
				'label' => $check->title(),
				'test'  => static fn(): array => self::core_result( $check, self::result_for( $check ) ),
			);
		}
		return $tests;
	}

	/**
	 * The health part of the Tuonetti dashboard box.
	 *
	 * @param mixed $html What other code put there.
	 */
	public static function dashboard( mixed $html ): string {
		$html    = is_string( $html ) ? $html : '';
		$stored  = Runner::stored();
		$results = Runner::stored_results();
		$out     = '';
		if ( Access::can_manage() ) {
			$out .= self::summary( $stored['checked_at'], $results );
		} else {
			$out .= '<p>' . esc_html__( 'Tuonetti monitors this site\'s hosting.', 'wpe-tuo' ) . '</p>';
		}
		if ( self::offer_allowed() && self::host_issue( $results ) ) {
			$out .= '<p>' . sprintf(
				/* translators: %s: email link. */
				esc_html__( 'This site\'s hosting is holding it back. Tuonetti\'s hosting can fix that: %s', 'wpe-tuo' ),
				'<a href="' . esc_url( 'mailto:' . Brand::SUPPORT_EMAIL ) . '">' . esc_html( Brand::SUPPORT_EMAIL ) . '</a>'
			) . '</p>';
		}
		return $html . $out;
	}

	/**
	 * "Check now": schedule a full run and go back to the dashboard.
	 */
	public static function check_now_request(): void {
		if ( ! Access::can_manage() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wpe-tuo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		Runner::check_now();
		wp_safe_redirect( add_query_arg( 'wpe_tuo_health', 'scheduled', admin_url( 'index.php' ) ) . '#wpe_tuo_dashboard' );
		exit;
	}

	/**
	 * Only those who manage WP-Edits may change "Hosted by Tuonetti".
	 *
	 * @param array<string, mixed> $settings Settings to store.
	 * @param int                  $actor    User ID; 0 means WP-CLI.
	 * @param bool                 $on       Whether the module will be on.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function normalize( array $settings, int $actor = 0, bool $on = true ): array|\WP_Error { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the catalogue passes all three.
		$new = (string) ( $settings['hosted_by_tuonetti'] ?? 'unknown' );
		if ( self::hosting() !== $new && $actor > 0 && ! Access::can_manage( $actor ) ) {
			return new \WP_Error( 'wpe_tuo_hosted_managers_only', __( 'Only those who manage WP-Edits can change "Hosted by Tuonetti".', 'wpe-tuo' ) );
		}
		$settings['hosted_by_tuonetti'] = $new;
		return $settings;
	}

	/**
	 * Settings page line: when the hosting was last checked and what was found.
	 *
	 * @return list<string>
	 */
	public static function info(): array {
		$stored = Runner::stored();
		if ( 0 === $stored['checked_at'] ) {
			return array( __( 'Not checked yet.', 'wpe-tuo' ) );
		}
		$counts = array(
			'critical'    => 0,
			'recommended' => 0,
		);
		foreach ( Runner::stored_results() as $result ) {
			if ( isset( $counts[ $result->status ] ) ) {
				++$counts[ $result->status ];
			}
		}
		return array(
			sprintf(
				/* translators: 1: time ago, e.g. "3 hours", 2: number of critical items, 3: number of items to improve. */
				__( 'Last checked %1$s ago: %2$d critical, %3$d to improve.', 'wpe-tuo' ),
				human_time_diff( $stored['checked_at'] ),
				$counts['critical'],
				$counts['recommended']
			),
		);
	}

	/**
	 * Managers' summary: status line, top three problems, links.
	 *
	 * @param int                   $checked_at Last full run, 0 for never.
	 * @param array<string, Result> $results    Stored results.
	 */
	private static function summary( int $checked_at, array $results ): string {
		$out = '';
		if ( 0 === $checked_at ) {
			$out .= '<p><strong>' . esc_html__( 'Hosting: not checked yet', 'wpe-tuo' ) . '</strong></p>';
		} else {
			$problems = array_filter( $results, static fn( Result $result ): bool => $result->is_problem() );
			usort( $problems, static fn( Result $a, Result $b ): int => ( 'critical' === $b->status ) <=> ( 'critical' === $a->status ) );
			$out .= '<p><strong>' . ( array() === $problems ? esc_html__( 'Hosting: good', 'wpe-tuo' ) : esc_html__( 'Hosting: needs attention', 'wpe-tuo' ) ) . '</strong></p>';
			if ( array() !== $problems ) {
				$out .= '<ul>';
				foreach ( array_slice( $problems, 0, 3 ) as $result ) {
					$out .= '<li>' . esc_html( $result->label ) . '</li>';
				}
				$out .= '</ul>';
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses a message.
		if ( isset( $_GET['wpe_tuo_health'] ) && 'scheduled' === $_GET['wpe_tuo_health'] ) {
			$out .= '<p>' . esc_html__( 'Check started. The results appear here within a few minutes.', 'wpe-tuo' ) . '</p>';
		}
		$out .= '<p><a href="' . esc_url( admin_url( 'site-health.php' ) ) . '">' . esc_html__( 'Details in Tools > Site Health', 'wpe-tuo' ) . '</a>'
			. ' | <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION ) ) . '">' . esc_html__( 'Check now', 'wpe-tuo' ) . '</a></p>';
		return $out;
	}

	/**
	 * One check's result for the Site Health screen.
	 *
	 * @param Check $check Check.
	 */
	private static function result_for( Check $check ): Result {
		if ( $check->network() ) {
			return Runner::stored_results()[ $check->id() ] ?? $check->run( self::env() );
		}
		return Runner::run_check( $check, self::env() );
	}

	/**
	 * Facts, gathered once per request.
	 *
	 * @return array<string, mixed>
	 */
	private static function env(): array {
		wp_cache_add_non_persistent_groups( array( self::CACHE_GROUP ) );
		$env = wp_cache_get( 'env', self::CACHE_GROUP );
		if ( ! is_array( $env ) ) {
			$env = Runner::env();
			wp_cache_set( 'env', $env, self::CACHE_GROUP );
		}
		return $env;
	}

	/**
	 * Core's result format. Core knows only good, recommended and critical, so
	 * unknown is listed with the passed tests, marked "Not checked", in grey.
	 *
	 * @param Check  $check  Check.
	 * @param Result $result Result.
	 * @return array<string, mixed>
	 */
	private static function core_result( Check $check, Result $result ): array {
		$unknown = 'unknown' === $result->status;
		return array(
			/* translators: %s: what is checked, e.g. "PHP memory limit". */
			'label'       => $unknown ? sprintf( __( 'Not checked: %s', 'wpe-tuo' ), $check->title() ) : $result->label,
			'status'      => $result->is_problem() ? $result->status : 'good',
			'badge'       => array(
				'label' => str_starts_with( $check->id(), 'exposure_' ) || 'certificate' === $check->id() ? __( 'Security', 'wpe-tuo' ) : __( 'Hosting', 'wpe-tuo' ),
				'color' => $unknown ? 'gray' : 'blue',
			),
			'description' => '' === $result->description ? '' : '<p>' . esc_html( $result->description ) . '</p>',
			'actions'     => '' === $result->actions ? '' : '<p>' . esc_html( $result->actions ) . '</p>',
			'test'        => 'wpe_tuo_' . $check->id(),
		);
	}

	/**
	 * Whether a problem needs a better host rather than a setting the client can change.
	 *
	 * @param array<string, Result> $results Results.
	 */
	private static function host_issue( array $results ): bool {
		foreach ( $results as $result ) {
			if ( $result->host_level && $result->is_problem() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The "Hosted by Tuonetti" switch: unknown, yes or no.
	 */
	private static function hosting(): string {
		return (string) ( Options::settings( 'site_health' )['hosted_by_tuonetti'] ?? 'unknown' );
	}

	/**
	 * The offer goes only to administrators, and only once the switch says another host runs the site.
	 */
	private static function offer_allowed(): bool {
		return 'no' === self::hosting() && current_user_can( 'manage_options' );
	}
}
