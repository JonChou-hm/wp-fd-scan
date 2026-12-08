<?php
/**
 * Authoritative Rule Limit Service for Automations.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Automation;

use Revenuza\RevenueAutomation\Core\EntitlementManager;

defined( 'ABSPATH' ) || exit;

/**
 * Class AutomationRuleLimitService
 */
class AutomationRuleLimitService {

	/**
	 * Repository instance.
	 *
	 * @var AutomationRepository
	 */
	private AutomationRepository $repository;

	/**
	 * Constructor.
	 *
	 * @param AutomationRepository|null $repository Repository.
	 */
	public function __construct( ?AutomationRepository $repository = null ) {
		$this->repository = $repository ?? new AutomationRepository();
	}

	/**
	 * Check if an automation rule can be activated.
	 *
	 * @param int|null $rule_id_being_edited Rule ID if editing existing rule.
	 * @return bool
	 */
	public function can_activate_rule( ?int $rule_id_being_edited = null ): bool {
		$limit = EntitlementManager::limit( 'automation_rules' );

		if ( null === $limit ) {
			return true;
		}

		if ( $rule_id_being_edited && $rule_id_being_edited > 0 ) {
			$rule = $this->repository->find( $rule_id_being_edited );
			if ( $rule && 'active' === ( $rule['status'] ?? 'draft' ) ) {
				return true;
			}
		}

		$active_count = $this->get_active_rule_count();

		return $active_count < $limit;
	}

	/**
	 * Get active rules count.
	 *
	 * @return int
	 */
	public function get_active_rule_count(): int {
		return $this->repository->count( array( 'status' => 'active' ) );
	}

	/**
	 * Get max active rules limit.
	 *
	 * @return int|null Integer limit or null for unlimited.
	 */
	public function get_max_rules(): ?int {
		return EntitlementManager::limit( 'automation_rules' );
	}
}
