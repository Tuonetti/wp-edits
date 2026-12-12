<?php
/**
 * Site health: what every check provides.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth;

/**
 * A check reads facts that Runner gathered and never gathers its own, so it is
 * cheap to run and easy to test.
 */
interface Check {

	/**
	 * Check id, e.g. "php_memory".
	 */
	public function id(): string;

	/**
	 * What is checked, for people, e.g. "PHP memory limit".
	 */
	public function title(): string;

	/**
	 * Whether its facts come from requests to the site (Probe), so it runs only from the daily event.
	 */
	public function network(): bool;

	/**
	 * @param array<string, mixed> $env Facts from Runner::env(), plus "net" from Probe::collect().
	 */
	public function run( array $env ): Result;
}
