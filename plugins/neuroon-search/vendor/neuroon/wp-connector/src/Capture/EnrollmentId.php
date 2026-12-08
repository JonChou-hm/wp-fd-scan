<?php

namespace Neuroon\Connector\Capture;

defined( 'ABSPATH' ) || exit;

final class EnrollmentId {
	public const PATTERN        = '/^[A-Za-z0-9._:-]{1,100}$/D';
	public const ATTEMPT_LENGTH = 22;
	public const PURPOSE        = 'nrn-enroll-email';

	public static function for_order( string $order_id ): string {
		$id = 'checkout-' . $order_id;
		if ( 1 !== preg_match( self::PATTERN, $id ) ) {
			throw new \InvalidArgumentException( 'the order id does not fit an enrollment id' );
		}
		return $id;
	}

	public static function for_form( string $attempt, string $email, string $key ): string {
		if ( ! self::is_attempt( $attempt ) ) {
			$attempt = self::random_attempt();
		}
		return 'form-' . $attempt . '-' . self::email_suffix( $email, $key );
	}

	public static function email_suffix( string $email, string $key ): string {
		return substr( hash_hmac( 'sha256', strtolower( trim( $email ) ), $key ), 0, 10 );
	}

	public static function key_from_salt( string $salt ): string {
		return hash_hmac( 'sha256', self::PURPOSE, $salt );
	}

	public static function is_attempt( string $attempt ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9]{' . self::ATTEMPT_LENGTH . '}$/D', $attempt );
	}

	public static function random_attempt(): string {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
		$out      = '';
		for ( $i = 0; $i < self::ATTEMPT_LENGTH; $i++ ) {
			$out .= $alphabet[ random_int( 0, 61 ) ];
		}
		return $out;
	}
}
