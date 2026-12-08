<?php
/**
 * Centralized Entitlement Manager Facade.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class EntitlementManager
 */
final class EntitlementManager {

	/**
	 * Cached entitlement provider instance.
	 *
	 * @var EntitlementProviderInterface|null
	 */
	private static ?EntitlementProviderInterface $provider = null;

	/**
	 * Reset cached provider instance (useful for testing or dynamic plan switches).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$provider = null;
	}

	/**
	 * Get the active entitlement provider instance.
	 *
	 * @return EntitlementProviderInterface
	 */
	public static function get_provider(): EntitlementProviderInterface {
		if ( null === self::$provider ) {
			$default_provider = new FreeEntitlementProvider();

			/**
			 * Filter active entitlement provider.
			 * Allows extensions to register a custom entitlement provider.
			 *
			 * @param EntitlementProviderInterface $default_provider Default Free provider instance.
			 */
			$filtered_provider = apply_filters( 'revenuza_entitlement_provider', $default_provider );

			if ( $filtered_provider instanceof EntitlementProviderInterface ) {
				self::$provider = $filtered_provider;
			} else {
				self::$provider = $default_provider;
			}
		}

		return self::$provider;
	}

	/**
	 * Check whether a feature capability is allowed.
	 *
	 * @param string $feature Feature identifier.
	 * @return bool
	 */
	public static function can( string $feature ): bool {
		return self::get_provider()->can( $feature );
	}

	/**
	 * Get resource limit.
	 *
	 * @param string $limit_key Limit key (e.g. 'automation_rules', 'recovery_steps').
	 * @return int|null Integer limit or null if unlimited.
	 */
	public static function limit( string $limit_key ): ?int {
		return self::get_provider()->limit( $limit_key );
	}

	/**
	 * Get the current plan identifier.
	 *
	 * @return string
	 */
	public static function get_plan_name(): string {
		return self::get_provider()->get_plan_name();
	}
}
