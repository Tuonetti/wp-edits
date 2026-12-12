<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * One HTTP response from the test site.
 */
final class Response {

	/**
	 * @param int                         $status  Status code.
	 * @param array<string, list<string>> $headers Lower-case header name => values.
	 * @param string                      $body    Body.
	 */
	public function __construct(
		public readonly int $status,
		public readonly array $headers,
		public readonly string $body
	) {}

	public function header( string $name ): ?string {
		return $this->headers[ strtolower( $name ) ][0] ?? null;
	}
}
