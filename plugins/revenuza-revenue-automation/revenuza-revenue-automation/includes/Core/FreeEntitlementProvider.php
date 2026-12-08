<?php
/**
 * Free Core Entitlement Provider.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class FreeEntitlementProvider
 */
class FreeEntitlementProvider implements EntitlementProviderInterface {

	/**
	 * Map of capabilities for Free version.
	 *
	 * @var array<string, bool>
	 */
	private array $capabilities = array(
		'order_notifications'    => true,
		'basic_cart_recovery'    => true,
		'basic_cod_verification' => true,
		'basic_payment_recovery' => true,
		'basic_automation'       => true,
		'basic_analytics'        => true,
		'privacy_integration'         => true,
		'multi_step_recovery'         => true,
		'multi_step_payment_recovery' => true,
		'advanced_conditions'         => true,
		'campaigns'                   => false,
		'customer_segmentation'       => false,
		'advanced_analytics'          => false,
		'multiple_numbers'            => false,
		'coupon_recovery'             => false,
		'advanced_order_notifications' => false,
		'custom_status_notifications' => false,
	);

	/**
	 * Map of resource limits for Free version. Null indicates unlimited.
	 *
	 * @var array<string, int|null>
	 */
	private array $limits = array(
		'automation_rules'  => null,
		'recovery_steps'    => null,
		'analytics_history' => null,
	);

	/**
	 * Check capability.
	 *
	 * @param string $feature Feature identifier.
	 * @return bool
	 */
	public function can( string $feature ): bool {
		return $this->capabilities[ $feature ] ?? false;
	}

	/**
	 * Get limit.
	 *
	 * @param string $limit_key Limit identifier.
	 * @return int|null Integer limit, or null if unlimited.
	 */
	public function limit( string $limit_key ): ?int {
		return array_key_exists( $limit_key, $this->limits ) ? $this->limits[ $limit_key ] : null;
	}

	/**
	 * Get plan name.
	 *
	 * @return string
	 */
	public function get_plan_name(): string {
		return 'free';
	}
}
