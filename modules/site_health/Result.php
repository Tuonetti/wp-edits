<?php
/**
 * Site health: one check's outcome.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth;

/**
 * What a check found, kept as plain text so it can be stored, printed in WP-CLI
 * and escaped wherever it is shown.
 */
final class Result {

	public const STATUSES = array( 'good', 'recommended', 'critical', 'unknown' );

	/** Checks whose problems usually need a better host, not a setting the client can change. */
	public const HOST_LEVEL = array( 'php_eol', 'php_memory', 'php_time', 'db_version', 'ttfb' );

	public readonly string $status;
	public readonly bool $host_level;

	/**
	 * @param string $id          Check id.
	 * @param string $status      One of STATUSES; anything else is unknown.
	 * @param string $label       One line saying what was found.
	 * @param string $description Details.
	 * @param string $actions     What to do, written for the host (Advice).
	 */
	public function __construct(
		public readonly string $id,
		string $status,
		public readonly string $label,
		public readonly string $description = '',
		public readonly string $actions = ''
	) {
		$this->status     = in_array( $status, self::STATUSES, true ) ? $status : 'unknown';
		$this->host_level = in_array( $id, self::HOST_LEVEL, true );
	}

	/**
	 * A copy with the advice filled in.
	 *
	 * @param string $actions What to do.
	 */
	public function with_actions( string $actions ): self {
		return new self( $this->id, $this->status, $this->label, $this->description, $actions );
	}

	/**
	 * Whether this needs attention: critical or recommended.
	 */
	public function is_problem(): bool {
		return 'critical' === $this->status || 'recommended' === $this->status;
	}

	/**
	 * @return array{id: string, status: string, label: string, description: string, actions: string, host_level: bool}
	 */
	public function to_array(): array {
		return array(
			'id'          => $this->id,
			'status'      => $this->status,
			'label'       => $this->label,
			'description' => $this->description,
			'actions'     => $this->actions,
			'host_level'  => $this->host_level,
		);
	}

	/**
	 * Rebuild a stored result; null when the data is not one.
	 *
	 * @param mixed $data Stored array.
	 */
	public static function from_array( mixed $data ): ?self {
		if ( ! is_array( $data ) || ! isset( $data['id'], $data['status'], $data['label'] ) || ! is_string( $data['id'] ) || ! is_string( $data['status'] ) || ! is_string( $data['label'] ) ) {
			return null;
		}
		return new self(
			$data['id'],
			$data['status'],
			$data['label'],
			is_string( $data['description'] ?? null ) ? $data['description'] : '',
			is_string( $data['actions'] ?? null ) ? $data['actions'] : ''
		);
	}
}
