<?php

namespace Neuroon\Connector\Capture;

defined( 'ABSPATH' ) || exit;

final class EnrollResult {
	private $enrollment_id;
	private $reason;

	private function __construct( string $enrollment_id, string $reason ) {
		$this->enrollment_id = $enrollment_id;
		$this->reason        = $reason;
	}

	public static function accepted( string $enrollment_id ): self {
		return new self( $enrollment_id, '' );
	}

	public static function refused( string $enrollment_id, string $reason ): self {
		return new self( $enrollment_id, $reason );
	}

	public function is_accepted(): bool {
		return '' === $this->reason;
	}

	public function reason(): string {
		return $this->reason;
	}

	public function enrollment_id(): string {
		return $this->enrollment_id;
	}
}
