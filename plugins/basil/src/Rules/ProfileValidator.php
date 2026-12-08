<?php
/**
 * Cache profile validation.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

/**
 * Normalizes named and custom HTML cache profiles.
 */
final class ProfileValidator {

	private const MAX_TTL = 31536000;

	/**
	 * Normalize a cache profile.
	 *
	 * @param mixed  $input Untrusted profile value.
	 * @param string $path  Parent field path.
	 * @return array{type: string, server_ttl: int|null, browser_ttl: int}
	 * @throws RuleValidationException When the profile is invalid.
	 */
	public function validate( mixed $input, string $path = 'profile' ): array {
		if ( is_string( $input ) ) {
			$input = array( 'type' => strtolower( trim( $input ) ) );
		}

		if ( ! is_array( $input ) || ! isset( $input['type'] ) || ! is_string( $input['type'] ) ) {
			$this->fail( $path, 'must define a profile type' );
		}

		$type = strtolower( trim( $input['type'] ) );

		if ( 'lite' === $type ) {
			return $this->validate_named( $input, $path, 'lite', 3600, 0 );
		}

		if ( 'aggressive' === $type ) {
			return $this->validate_named( $input, $path, 'aggressive', 86400, 300 );
		}

		if ( 'custom' !== $type ) {
			$this->fail(
				$path . '.type',
				'must be lite, aggressive, or custom'
			);
		}

		$this->assert_keys( $input, array( 'type', 'server_ttl', 'browser_ttl' ), $path );
		if ( ! array_key_exists( 'server_ttl', $input ) ) {
			$this->fail(
				$path . '.server_ttl',
				'is required for a custom profile'
			);
		}

		$server_ttl = $input['server_ttl'];

		if ( is_string( $server_ttl ) && 'never' === strtolower( trim( $server_ttl ) ) ) {
			$server_ttl = null;
		} elseif ( null !== $server_ttl ) {
			$server_ttl = $this->normalize_integer(
				$server_ttl,
				$path . '.server_ttl',
				1,
				self::MAX_TTL
			);
		}

		$browser_limit = $server_ttl ?? self::MAX_TTL;
		$browser_ttl   = $this->normalize_integer(
			$input['browser_ttl'] ?? null,
			$path . '.browser_ttl',
			0,
			$browser_limit
		);

		return array(
			'type'        => 'custom',
			'server_ttl'  => $server_ttl,
			'browser_ttl' => $browser_ttl,
		);
	}

	/**
	 * Validate a named profile and its optional canonical TTL fields.
	 *
	 * @param array<mixed> $input       Profile input.
	 * @param string       $path        Parent field path.
	 * @param string       $type        Canonical profile type.
	 * @param int          $server_ttl  Fixed server TTL.
	 * @param int          $browser_ttl Fixed browser TTL.
	 * @return array{type: string, server_ttl: int, browser_ttl: int}
	 * @throws RuleValidationException When a fixed TTL is overridden.
	 */
	private function validate_named(
		array $input,
		string $path,
		string $type,
		int $server_ttl,
		int $browser_ttl
	): array {
		$this->assert_keys( $input, array( 'type', 'server_ttl', 'browser_ttl' ), $path );

		if ( array_key_exists( 'server_ttl', $input ) && $server_ttl !== $input['server_ttl'] ) {
			$this->fail(
				$path . '.server_ttl',
				'cannot override a named profile'
			);
		}

		if ( array_key_exists( 'browser_ttl', $input ) && $browser_ttl !== $input['browser_ttl'] ) {
			$this->fail(
				$path . '.browser_ttl',
				'cannot override a named profile'
			);
		}

		return array(
			'type'        => $type,
			'server_ttl'  => $server_ttl,
			'browser_ttl' => $browser_ttl,
		);
	}

	/**
	 * Reject unexpected array keys.
	 *
	 * @param array<mixed> $input   Input array.
	 * @param string[]     $allowed Allowed keys.
	 * @param string       $path    Parent field path.
	 * @throws RuleValidationException When an unknown field is present.
	 */
	private function assert_keys( array $input, array $allowed, string $path ): void {
		$unknown = array_diff( array_keys( $input ), $allowed );

		if ( array() !== $unknown ) {
			$this->fail( $path, 'contains unknown fields' );
		}
	}

	/**
	 * Normalize a bounded integer.
	 *
	 * @param mixed  $input Untrusted value.
	 * @param string $path  Field path.
	 * @param int    $min   Inclusive lower bound.
	 * @param int    $max   Inclusive upper bound.
	 * @throws RuleValidationException When the value is outside the bounds.
	 */
	private function normalize_integer( mixed $input, string $path, int $min, int $max ): int {
		if ( is_string( $input ) ) {
			$input = trim( $input );
		}

		$value = filter_var(
			$input,
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => $min,
					'max_range' => $max,
				),
			)
		);

		if ( false === $value ) {
			$this->fail(
				$path,
				"must be an integer from {$min} through {$max}"
			);
		}

		return $value;
	}

	/**
	 * Stop validation with non-rendered field context.
	 *
	 * @param string $path   Field path.
	 * @param string $reason Developer-facing reason.
	 * @throws RuleValidationException Always.
	 */
	private function fail( string $path, string $reason ): never {
		$failure = RuleValidationException::for_field( $path, $reason );

		throw $failure;
	}
}
