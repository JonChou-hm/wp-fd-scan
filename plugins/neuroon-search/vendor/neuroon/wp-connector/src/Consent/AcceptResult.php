<?php

namespace Neuroon\Connector\Consent;

defined( 'ABSPATH' ) || exit;

final class AcceptResult {
	public const ACCEPTED          = 'accepted';
	public const PENDING           = 'pending';
	public const REFUSED           = 'refused';
	public const REVOKED_MEANWHILE = 'revoked_meanwhile';
	public const NOT_CONNECTED     = 'not_connected';

	private $status;
	private $reason;

	private function __construct( string $status, string $reason ) {
		$this->status = $status;
		$this->reason = $reason;
	}

	public static function accepted(): self {
		return new self( self::ACCEPTED, '' );
	}

	public static function pending( string $reason ): self {
		return new self( self::PENDING, $reason );
	}

	public static function refused( string $reason ): self {
		return new self( self::REFUSED, $reason );
	}

	public static function revoked_meanwhile(): self {
		return new self( self::REVOKED_MEANWHILE, '' );
	}

	public static function not_connected(): self {
		return new self( self::NOT_CONNECTED, '' );
	}

	public function status(): string {
		return $this->status;
	}

	public function reason(): string {
		return $this->reason;
	}
}
