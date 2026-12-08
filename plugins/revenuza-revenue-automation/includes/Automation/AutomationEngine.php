<?php
/**
 * Master automation engine orchestrator.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Automation;

use Revenuza\RevenueAutomation\Support\Logger;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class AutomationEngine
 */
class AutomationEngine {

	/**
	 * Automation repository.
	 *
	 * @var AutomationRepository
	 */
	private AutomationRepository $repository;

	/**
	 * Condition manager.
	 *
	 * @var ConditionManager
	 */
	private ConditionManager $conditions;

	/**
	 * Action manager.
	 *
	 * @var ActionManager
	 */
	private ActionManager $actions;

	/**
	 * Trigger manager.
	 *
	 * @var TriggerManager
	 */
	private TriggerManager $triggers;

	/**
	 * Constructor.
	 *
	 * @param AutomationRepository|null $repository Repository.
	 * @param ConditionManager|null     $conditions Conditions manager.
	 * @param ActionManager|null        $actions    Actions manager.
	 * @param TriggerManager|null       $triggers   Triggers manager.
	 */
	public function __construct(
		?AutomationRepository $repository = null,
		?ConditionManager $conditions = null,
		?ActionManager $actions = null,
		?TriggerManager $triggers = null
	) {
		$this->repository = $repository ?? new AutomationRepository();
		$this->conditions = $conditions ?? new ConditionManager();
		$this->actions    = $actions ?? new ActionManager( null, null, $this->repository );
		$this->triggers   = $triggers ?? new TriggerManager( $this );
	}

	/**
	 * Initialize automation engine by registering hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		$this->triggers->register_hooks();

		add_action( 'revenuza_execute_automation_action', array( $this, 'handle_async_action' ), 10, 2 );
	}

	/**
	 * Handle a triggered event by matching active automations and evaluating conditions.
	 *
	 * @param string                             $trigger_type Trigger identifier.
	 * @param WC_Order|array<string, mixed>|null $context      Context object.
	 * @return int Number of automations executed or scheduled.
	 */
	public function handle_trigger( string $trigger_type, $context ): int {
		$automations = $this->repository->find_active_by_trigger( $trigger_type );

		if ( empty( $automations ) ) {
			return 0;
		}

		$rule_limit = \Revenuza\RevenueAutomation\Core\EntitlementManager::limit( 'automation_rules' );
		if ( null !== $rule_limit && $rule_limit > 0 && count( $automations ) > $rule_limit ) {
			$automations = array_slice( $automations, 0, $rule_limit );
		}

		$executed = 0;


		foreach ( $automations as $automation ) {
			$cond_list = is_array( $automation['conditions'] ?? null ) ? $automation['conditions'] : array();

			// Evaluate rule conditions.
			if ( ! $this->conditions->evaluate( $cond_list, $context ) ) {
				Logger::log(
					'debug',
					'Automation rule conditions evaluated to false.',
					array(
						'automation_id' => $automation['id'],
						'trigger'       => $trigger_type,
					)
				);
				continue;
			}

			// Execute actions immediately.
			$res = $this->actions->execute_actions( $automation, $context );
			if ( $res ) {
				++$executed;
			}
		}

		return $executed;
	}

	/**
	 * Handle Action Scheduler async action execution.
	 *
	 * @param int $automation_id Automation ID.
	 * @param int $order_id      Order ID.
	 * @return void
	 */
	public function handle_async_action( int $automation_id, int $order_id ): void {
		$automation = $this->repository->find( $automation_id );
		if ( ! $automation || 'active' !== ( $automation['status'] ?? '' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$cond_list = is_array( $automation['conditions'] ?? null ) ? $automation['conditions'] : array();
		if ( $this->conditions->evaluate( $cond_list, $order ) ) {
			$this->actions->execute_actions( $automation, $order );
		}
	}

	/**
	 * Get repository instance.
	 *
	 * @return AutomationRepository
	 */
	public function get_repository(): AutomationRepository {
		return $this->repository;
	}

	/**
	 * Get condition manager.
	 *
	 * @return ConditionManager
	 */
	public function get_conditions(): ConditionManager {
		return $this->conditions;
	}

	/**
	 * Get action manager.
	 *
	 * @return ActionManager
	 */
	public function get_actions(): ActionManager {
		return $this->actions;
	}

	/**
	 * Get trigger manager.
	 *
	 * @return TriggerManager
	 */
	public function get_triggers(): TriggerManager {
		return $this->triggers;
	}
}
