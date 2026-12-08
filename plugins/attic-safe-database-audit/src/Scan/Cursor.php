<?php
namespace Attic\Scan;

defined( 'ABSPATH' ) || exit;

final class Cursor implements \JsonSerializable {

	public int $last_id;
	public bool $done;
	private array $stats;

	public function __construct( int $last_id = 0, bool $done = false, array $stats = [] ) {
		$this->last_id = $last_id;
		$this->done    = $done;
		$this->stats   = $stats;
	}

	/**
	 * @param mixed $default Returned when the stat is missing.
	 * @return mixed
	 */
	public function stat( string $key, $default = null ) {
		return $this->stats[ $key ] ?? $default;
	}

	public function stats(): array {
		return $this->stats;
	}

	public function mark_done(): self {
		$clone       = clone $this;
		$clone->done = true;
		return $clone;
	}

	public function jsonSerialize(): array {
		return [
			'last_id' => $this->last_id,
			'done'    => $this->done,
			'stats'   => $this->stats,
		];
	}

	public static function from_array( ?array $data ): self {
		if ( ! $data ) {
			return new self();
		}
		return new self(
			(int) ( $data['last_id'] ?? 0 ),
			(bool) ( $data['done'] ?? false ),
			is_array( $data['stats'] ?? null ) ? $data['stats'] : []
		);
	}
}
