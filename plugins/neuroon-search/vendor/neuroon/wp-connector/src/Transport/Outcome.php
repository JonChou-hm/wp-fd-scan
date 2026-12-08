<?php

namespace Neuroon\Connector\Transport;

defined( 'ABSPATH' ) || exit;

final class Outcome {
	public const SENT            = 'sent';
	public const RETRY           = 'retry';
	public const FAILED          = 'failed';
	public const STOP_CHANNEL    = 'stop_channel';
	public const HOLD_CAPABILITY = 'hold_capability';
	public const HOLD_CONSENT    = 'hold_consent';
	public const HOLD_UNKNOWN    = 'hold_unknown';

	private $kind;
	private $reason;
	private $code;
	private $status;

	public function __construct( string $kind, string $reason = '', ?string $code = null, int $status = 0 ) {
		$this->kind   = $kind;
		$this->reason = $reason;
		$this->code   = $code;
		$this->status = $status;
	}

	public function kind(): string {
		return $this->kind;
	}

	public function reason(): string {
		return $this->reason;
	}

	public function code(): ?string {
		return $this->code;
	}

	public function status(): int {
		return $this->status;
	}
}
