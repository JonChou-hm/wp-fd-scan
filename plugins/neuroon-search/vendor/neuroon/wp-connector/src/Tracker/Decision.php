<?php

namespace Neuroon\Connector\Tracker;

defined( 'ABSPATH' ) || exit;

final class Decision {
	public const NOT_CONNECTED     = 'not_connected';
	public const SWITCH_OFF        = 'switch_off';
	public const SHOP_CHANGED      = 'shop_changed';
	public const MIN_VERSION       = 'min_version';
	public const CAPABILITY_DENIED = 'capability_denied';
	public const NOT_DECLARED      = 'not_declared';
	public const CHANNEL_STOPPED   = 'channel_stopped';
	public const BACKLOG           = 'backlog';

	private $reason;

	private function __construct( string $reason ) {
		$this->reason = $reason;
	}

	public static function allow(): self {
		return new self( '' );
	}

	public static function deny( string $reason ): self {
		return new self( $reason );
	}

	public function allowed(): bool {
		return '' === $this->reason;
	}

	public function reason(): string {
		return $this->reason;
	}
}
