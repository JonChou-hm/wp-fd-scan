<?php
/**
 * Universal Rule Engine
 *
 * @package B2BKit\Rules
 */

namespace B2BKit\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rule_Engine {

	/**
	 * @var Condition_Evaluator
	 */
	private $evaluator;

	/**
	 * @var Action_Applier
	 */
	private $applier;

	public function __construct() {
		$this->evaluator = new Condition_Evaluator();
		$this->applier   = new Action_Applier();
	}

	/**
	 * Evaluate rules for a given context.
	 *
	 * @param string  $rule_type The type of rules to fetch (e.g., 'pricing', 'visibility').
	 * @param Context $context   The execution context.
	 * @return array The applied actions resulting from the rules.
	 */
	public function evaluate( $rule_type, Context $context ) {
		$rules = $this->get_active_rules( $rule_type );
		$applied_actions = array();

		foreach ( $rules as $rule ) {
			if ( $this->evaluator->evaluate( $rule, $context ) ) {
				$actions = $this->applier->apply( $rule, $context );
				$applied_actions = array_merge( $applied_actions, $actions );
				
				// Future: handle rule 'stop further rules' flag if necessary.
				// break;
			}
		}

		return $applied_actions;
	}

	/**
	 * Fetch active rules of a given type ordered by priority.
	 *
	 * @param string $type Rule type.
	 * @return array Array of rule objects.
	 */
	private function get_active_rules( $type ) {
		// MOCK: In Phase 5, return a mocked rule until the database schema is fully wired.
		if ( 'pricing' === $type && is_user_logged_in() ) {
			return array(
				(object) array(
					'id'       => 999,
					'type'     => 'pricing',
					'priority' => 10,
					'status'   => 'active',
				)
			);
		}
		
		return array();
	}
}
