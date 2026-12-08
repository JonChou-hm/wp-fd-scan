<?php

namespace Neuroon\Connector\Transport;

use Neuroon\Connector\Support\Text;

defined( 'ABSPATH' ) || exit;

final class Policy {
	private const DELAYS      = array( 300, 900, 3600, 14400, 43200 );
	private const REASON_SIZE = 120;

	public static function classify( Response $response ): Outcome {
		$status = $response->status();
		$code   = $response->code();
		if ( $response->transport_error() ) {
			return new Outcome( Outcome::RETRY, 'transport_error' );
		}
		if ( $status >= 200 && $status < 300 ) {
			return new Outcome( Outcome::SENT, '', null, $status );
		}
		if ( 429 === $status || $status >= 500 ) {
			return new Outcome( Outcome::RETRY, 'http_' . $status, $code, $status );
		}
		if ( 401 === $status || 404 === $status ) {
			return new Outcome( Outcome::STOP_CHANNEL, 'http_' . $status, $code, $status );
		}
		if ( 403 === $status ) {
			return self::forbidden( $response );
		}
		if ( 400 === $status && 'validation.failed' === $code ) {
			return new Outcome( Outcome::FAILED, self::clip( $response->message() ), $code, $status );
		}
		return self::unknown( $status, $code );
	}

	public static function retry_delay( int $failed_attempts ): ?int {
		$index = max( 1, $failed_attempts ) - 1;
		return self::DELAYS[ $index ] ?? null;
	}

	private static function forbidden( Response $response ): Outcome {
		$code = $response->code();
		switch ( $code ) {
			case 'shop.mismatch':
			case 'origin.mismatch':
				return new Outcome( Outcome::STOP_CHANNEL, $code, $code, 403 );
			case 'capability.required':
				return new Outcome( Outcome::HOLD_CAPABILITY, $code, $code, 403 );
			case 'merchant_consent.required':
				return new Outcome( Outcome::HOLD_CONSENT, $code, $code, 403 );
			case null:
				return new Outcome( Outcome::STOP_CHANNEL, 'http_403', null, 403 );
			default:
				return self::unknown( 403, $code );
		}
	}

	private static function unknown( int $status, ?string $code ): Outcome {
		$reason = null !== $code ? 'unknown_code:' . $code : 'http_' . $status;
		return new Outcome( Outcome::HOLD_UNKNOWN, self::clip( $reason ), $code, $status );
	}

	private static function clip( string $text ): string {
		return Text::clip( $text, self::REASON_SIZE );
	}
}
