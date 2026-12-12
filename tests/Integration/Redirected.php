<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests;

/**
 * Thrown instead of redirecting, so a handler that ends in exit can be tested.
 */
final class Redirected extends \Exception {

	public function __construct( public readonly string $location ) {
		parent::__construct( 'Redirect to ' . $location );
	}
}
