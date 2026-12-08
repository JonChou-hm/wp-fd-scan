<?php
/**
 * Tax Exemptions
 *
 * @package B2BKit\Finance
 */

namespace B2BKit\Finance;

use B2BKit\Rules\Context;
use B2BKit\Rules\Rule_Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tax_Exemptions {

	/**
	 * @var Rule_Engine
	 */
	private $rule_engine;

	public function __construct() {
		$this->rule_engine = new Rule_Engine();
	}

	public function init() {
		// Hook into WooCommerce to conditionally set user as VAT exempt based on rules
		add_filter( 'woocommerce_customer_is_vat_exempt', array( $this, 'maybe_exempt_tax' ), 99 );
	}

	public function maybe_exempt_tax( $exempt ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return $exempt;
		}

		$context = Context::from_globals();
		$actions = $this->rule_engine->evaluate( 'tax', $context );

		foreach ( $actions as $action ) {
			if ( 'tax_exemption' === $action['type'] ) {
				return true;
			}
		}

		return $exempt;
	}
}
