<?php

namespace Neuroon\Connector\Transport;

use Neuroon\Connector\State\ExpiresOpenFacts;
use Neuroon\Connector\Tracker\FactDefinition;

defined( 'ABSPATH' ) || exit;

final class KindRules {
	public const CAPTURE_MAX_AGE = 172800;

	private const KEY_PREFIX = array(
		'capture.enrollment' => 'enrollment',
	);

	private const RULES = array(
		'base'    => array(
			'holds_become_failed' => false,
			'max_age_seconds'     => 0,
		),
		'gem'     => array(
			'holds_become_failed' => false,
			'max_age_seconds'     => 0,
		),
		'capture' => array(
			'holds_become_failed' => true,
			'max_age_seconds'     => self::CAPTURE_MAX_AGE,
		),
	);

	public static function holds_become_failed( string $kind ): bool {
		return self::rule( $kind )['holds_become_failed'];
	}

	public static function expire_open( FactDefinition $fact, \DateTimeImmutable $now ): void {
		$seconds = self::max_age_seconds( $fact->kind() );
		$states  = $fact->states();
		if ( $seconds > 0 && $states instanceof ExpiresOpenFacts ) {
			$states->expire_open( $now->modify( '-' . $seconds . ' seconds' ) );
		}
	}

	public static function max_age_seconds( string $kind ): int {
		return self::rule( $kind )['max_age_seconds'];
	}

	public static function kinds(): array {
		return array_keys( self::RULES );
	}

	public static function idempotency_key( string $type, string $ref ): string {
		return ( isset( self::KEY_PREFIX[ $type ] ) ? self::KEY_PREFIX[ $type ] : $type ) . ':' . $ref;
	}

	private static function rule( string $kind ): array {
		if ( ! isset( self::RULES[ $kind ] ) ) {
			throw new \InvalidArgumentException( 'unknown fact kind ' . esc_html( $kind ) );
		}
		return self::RULES[ $kind ];
	}
}
