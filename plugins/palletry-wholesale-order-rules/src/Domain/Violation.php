<?php
/**
 * A broken minimum.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable description of one unmet minimum, turned into a customer message elsewhere.
 */
final class Violation {

	const MIN_QUANTITY = 'min_quantity';
	const MIN_AMOUNT   = 'min_amount';

	/**
	 * Violation code.
	 *
	 * @var string
	 */
	private $code;

	/**
	 * Rule that was broken.
	 *
	 * @var Rule
	 */
	private $rule;

	/**
	 * Required value (quantity or amount).
	 *
	 * @var float
	 */
	private $required;

	/**
	 * Current value in the cart.
	 *
	 * @var float
	 */
	private $current;

	/**
	 * Constructor.
	 *
	 * @param string $code     Violation code.
	 * @param Rule   $rule     Rule.
	 * @param float  $required Required value.
	 * @param float  $current  Current value.
	 */
	public function __construct( string $code, Rule $rule, float $required, float $current ) {
		$this->code     = $code;
		$this->rule     = $rule;
		$this->required = $required;
		$this->current  = $current;
	}

	/**
	 * Violation code.
	 *
	 * @return string
	 */
	public function code(): string {
		return $this->code;
	}

	/**
	 * Rule.
	 *
	 * @return Rule
	 */
	public function rule(): Rule {
		return $this->rule;
	}

	/**
	 * Required value.
	 *
	 * @return float
	 */
	public function required(): float {
		return $this->required;
	}

	/**
	 * Current value.
	 *
	 * @return float
	 */
	public function current(): float {
		return $this->current;
	}
}
