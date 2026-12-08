<?php

namespace Neuroon\Connector\Connect;

defined( 'ABSPATH' ) || exit;

final class Secrets {
	public static function random(): string {
		return self::base64url( random_bytes( 32 ) );
	}

	public static function challenge_of( string $verifier ): string {
		return self::base64url( hash( 'sha256', $verifier, true ) );
	}

	private static function base64url( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}
}
