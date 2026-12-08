<?php
/**
 * Final result of the cache-rule cascade.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

/**
 * Immutable cache or bypass decision for one request.
 */
final class CacheDecision {

	/**
	 * Create a fully resolved decision.
	 *
	 * @param string                    $action      Cache or bypass action.
	 * @param string|null               $rule_id     Winning rule UUID, if any.
	 * @param array<string, mixed>|null $profile     Canonical cache profile.
	 * @param int|null                  $server_ttl  Resolved server TTL.
	 * @param int|null                  $browser_ttl Resolved browser TTL.
	 */
	private function __construct(
		public readonly string $action,
		public readonly ?string $rule_id,
		public readonly ?array $profile,
		public readonly ?int $server_ttl,
		public readonly ?int $browser_ttl
	) {
	}

	/**
	 * Create the safe decision used when no valid rule wins.
	 */
	public static function default_bypass(): self {
		return new self( Rule::ACTION_BYPASS, null, null, null, null );
	}

	/**
	 * Resolve a decision from the winning canonical rule.
	 *
	 * Corrupt action or profile state falls back to the default bypass.
	 *
	 * @param Rule $rule Winning rule.
	 */
	public static function from_rule( Rule $rule ): self {
		if ( Rule::ACTION_BYPASS === $rule->action ) {
			return new self( Rule::ACTION_BYPASS, $rule->id, null, null, null );
		}

		if ( Rule::ACTION_CACHE !== $rule->action || null === $rule->profile ) {
			return self::default_bypass();
		}

		$profile_type = $rule->profile['type'] ?? null;
		$server_ttl   = array_key_exists( 'server_ttl', $rule->profile )
			? $rule->profile['server_ttl']
			: false;
		$browser_ttl  = $rule->profile['browser_ttl'] ?? false;
		if (
			! is_string( $profile_type )
			|| ! in_array( $profile_type, array( 'lite', 'aggressive', 'custom' ), true )
			|| ! ( is_int( $server_ttl ) || null === $server_ttl )
			|| ! is_int( $browser_ttl )
			|| 0 > $browser_ttl
			|| ( is_int( $server_ttl ) && ( 1 > $server_ttl || $browser_ttl > $server_ttl ) )
			|| ( is_int( $server_ttl ) && 31536000 < $server_ttl )
			|| ( null === $server_ttl && 31536000 < $browser_ttl )
			|| ( 'lite' === $profile_type && ( 3600 !== $server_ttl || 0 !== $browser_ttl ) )
			|| (
				'aggressive' === $profile_type
				&& ( 86400 !== $server_ttl || 300 !== $browser_ttl )
			)
		) {
			return self::default_bypass();
		}

		return new self(
			Rule::ACTION_CACHE,
			$rule->id,
			$rule->profile,
			$server_ttl,
			$browser_ttl
		);
	}
}
