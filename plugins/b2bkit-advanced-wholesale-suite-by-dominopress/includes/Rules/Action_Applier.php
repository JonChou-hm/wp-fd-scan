<?php
/**
 * Action Applier
 *
 * @package B2BKit\Rules
 */

namespace B2BKit\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Action_Applier {

	/**
	 * Apply the actions of a matched rule.
	 *
	 * @param object  $rule    The rule database record.
	 * @param Context $context The current context.
	 * @return array Array of applied actions.
	 */
	public function apply( $rule, Context $context ) {
		$actions = $this->get_actions( $rule->id );
		$applied = array();

		foreach ( $actions as $action ) {
			// Instead of executing the action immediately (e.g. changing price globally),
			// we return the action data so the calling subsystem (like Pricing Engine)
			// can apply it to the specific product or cart item.
			$applied[] = array(
				'rule_id' => $rule->id,
				'type'    => $action->type,
				'value'   => $action->value,
			);
		}

		return $applied;
	}

	private function get_actions( $rule_id ) {
		// MOCK: Return a 20% discount action for the mocked rule
		return array(
			(object) array(
				'type'  => 'percentage_discount',
				'value' => '20',
			)
		);
	}
}
