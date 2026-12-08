<?php
/**
 * The current customer's roles.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Infrastructure;

defined( 'ABSPATH' ) || exit;

/**
 * Reads roles of the logged-in user. Guests have no roles, so no rules apply to them.
 */
final class CustomerRoles {

	/**
	 * Roles of the current user.
	 *
	 * @return string[]
	 */
	public function current(): array {
		$roles = array();

		if ( is_user_logged_in() ) {
			$roles = (array) wp_get_current_user()->roles;
		}

		/**
		 * Filters the roles used to pick wholesale rules for the current customer.
		 *
		 * @param string[] $roles Role slugs.
		 */
		return array_values( array_map( 'strval', (array) apply_filters( 'wsor_customer_roles', $roles ) ) );
	}
}
