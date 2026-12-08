<?php
/**
 * Activation tasks.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the wholesale customer role on activation.
 */
final class Activation {

	const ROLE = 'wholesale_customer';

	/**
	 * Runs on activation.
	 *
	 * @return void
	 */
	public static function activate(): void {
		if ( null === get_role( self::ROLE ) ) {
			add_role( self::ROLE, __( 'Wholesale customer', 'palletry-wholesale-order-rules' ), array( 'read' => true ) );
		}
	}
}
