<?php
/**
 * Finds the rules that apply to a customer.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Application;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Domain\Rule;

/**
 * Loads rules once per request and keeps the enabled ones for the customer's roles.
 */
final class RuleResolver {

	/**
	 * Repository.
	 *
	 * @var RuleRepository
	 */
	private $repository;

	/**
	 * Stored rules, loaded once per request.
	 *
	 * @var Rule[]|null
	 */
	private $rules;

	/**
	 * Constructor.
	 *
	 * @param RuleRepository $repository Repository.
	 */
	public function __construct( RuleRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Enabled rules for any of the given roles.
	 *
	 * @param string[] $roles Customer roles.
	 * @return Rule[]
	 */
	public function for_roles( array $roles ): array {
		if ( array() === $roles ) {
			return array();
		}

		if ( null === $this->rules ) {
			$this->rules = $this->repository->all();
		}

		return array_values(
			array_filter(
				$this->rules,
				static function ( Rule $rule ) use ( $roles ) {
					return $rule->is_enabled() && $rule->applies_to_any_role( $roles );
				}
			)
		);
	}
}
