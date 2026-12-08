<?php
/**
 * Rule storage contract.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Application;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Domain\Rule;

/**
 * Loads and saves rules. The WordPress implementation uses an option.
 */
interface RuleRepository {

	/**
	 * All stored rules, in admin order.
	 *
	 * @return Rule[]
	 */
	public function all(): array;

	/**
	 * Replaces the stored rules.
	 *
	 * @param Rule[] $rules Rules.
	 * @return void
	 */
	public function save( array $rules ): void;
}
