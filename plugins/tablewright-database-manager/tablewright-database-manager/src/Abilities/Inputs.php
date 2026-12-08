<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Abilities;

defined( 'ABSPATH' ) || exit;

/**
 * Strict input checks for the abilities. Unknown keys, wrong types and out-of-range numbers are all refused,
 * so a model that guesses at arguments gets "invalid_input" instead of a partial answer.
 */
final class Inputs {
	public const NAMES = array( 'get-summary', 'list-groups', 'get-group', 'get-growth', 'list-trash', 'start-scan' );

	/** @return array<string,mixed>|null The cleaned input with defaults filled in, or null when it is not acceptable. */
	public static function normalize( string $ability, mixed $input ): ?array {
		if ( null === $input ) {
			$input = array();
		}
		if ( ! is_array( $input ) || ! in_array( $ability, self::NAMES, true ) ) {
			return null;
		}
		return match ( $ability ) {
			'get-summary', 'list-trash' => array() === $input ? array() : null,
			'list-groups' => self::listGroups( $input ),
			'get-group'   => self::getGroup( $input ),
			'get-growth'  => self::growth( $input ),
			'start-scan'  => self::startScan( $input ),
		};
	}

	/** @param array<mixed> $in @return array<string,mixed>|null */
	private static function listGroups( array $in ): ?array {
		if ( array_diff( array_keys( $in ), array( 'kind', 'offset', 'limit' ) ) ) {
			return null;
		}
		$kind   = $in['kind'] ?? 'options';
		$offset = $in['offset'] ?? 0;
		$limit  = $in['limit'] ?? 25;
		if ( ! in_array( $kind, array( 'options', 'tables' ), true ) || ! self::int( $offset, 0, 500 ) || ! self::int( $limit, 1, 50 ) ) {
			return null;
		}
		return array(
			'kind'   => $kind,
			'offset' => $offset,
			'limit'  => $limit,
		);
	}

	/** @param array<mixed> $in @return array<string,mixed>|null */
	private static function getGroup( array $in ): ?array {
		if ( array_diff( array_keys( $in ), array( 'kind', 'prefix' ) ) || ! isset( $in['kind'], $in['prefix'] ) ) {
			return null;
		}
		if ( ! in_array( $in['kind'], array( 'options', 'tables' ), true ) || ! is_string( $in['prefix'] ) || '' === $in['prefix'] || strlen( $in['prefix'] ) > 191 || preg_match( '/[\x00-\x1f\x7f]/', $in['prefix'] ) ) {
			return null;
		}
		return array(
			'kind'   => $in['kind'],
			'prefix' => $in['prefix'],
		);
	}

	/** @param array<mixed> $in @return array<string,mixed>|null */
	private static function growth( array $in ): ?array {
		if ( array_diff( array_keys( $in ), array( 'days' ) ) || ! self::int( $in['days'] ?? 30, 1, 90 ) ) {
			return null;
		}
		return array( 'days' => $in['days'] ?? 30 );
	}

	/** @param array<mixed> $in @return array<string,mixed>|null */
	private static function startScan( array $in ): ?array {
		if ( array_diff( array_keys( $in ), array( 'resume' ) ) || ! is_bool( $in['resume'] ?? false ) ) {
			return null;
		}
		return array( 'resume' => $in['resume'] ?? false );
	}

	private static function int( mixed $v, int $min, int $max ): bool {
		return is_int( $v ) && $v >= $min && $v <= $max;
	}

	/** JSON Schemas that match normalize(). Kept here so the two can not drift apart unnoticed. @return array<string,array<string,mixed>> */
	public static function schemas(): array {
		$object = static fn( array $props, array $required = array() ): array => array(
			'type'                 => 'object',
			'properties'           => $props,
			'required'             => $required,
			'additionalProperties' => false,
			// Core validates "no input" as null. The default makes an input-less call valid.
			'default'              => array(),
		);
		$kind   = array(
			'type' => 'string',
			'enum' => array( 'options', 'tables' ),
		);
		return array(
			'get-summary' => $object( array() ),
			'list-groups' => $object(
				array(
					'kind'   => $kind,
					'offset' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'maximum' => 500,
					),
					'limit'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
					),
				)
			),
			'get-group'   => $object(
				array(
					'kind'   => $kind,
					'prefix' => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 191,
					),
				),
				array( 'kind', 'prefix' )
			),
			'get-growth'  => $object(
				array(
					'days' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 90,
					),
				)
			),
			'list-trash'  => $object( array() ),
			'start-scan'  => $object( array( 'resume' => array( 'type' => 'boolean' ) ) ),
		);
	}
}
