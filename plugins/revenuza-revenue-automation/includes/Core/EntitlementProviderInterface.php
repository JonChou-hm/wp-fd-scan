<?php
/**
 * Interface for Feature Entitlement Providers.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Interface EntitlementProviderInterface
 */
interface EntitlementProviderInterface {

	/**
	 * Check whether a feature capability is available under the current entitlement plan.
	 *
	 * @param string $feature Feature identifier (e.g., 'multi_step_recovery', 'campaigns').
	 * @return bool True if allowed, false otherwise.
	 */
	public function can( string $feature ): bool;

	/**
	 * Get numerical limit for a feature or resource.
	 *
	 * @param string $limit_key Limit identifier (e.g., 'automation_rules', 'recovery_steps').
	 * @return int|null Returns integer limit value, or null if unlimited.
	 */
	public function limit( string $limit_key ): ?int;

	/**
	 * Get the human-readable plan name.
	 *
	 * @return string
	 */
	public function get_plan_name(): string;
}
