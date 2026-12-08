<?php
/**
 * Evaluates the conditions of one template.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder\Conditions;

use Hosturia\Builder\Contracts\ConditionInterface;
use Hosturia\Builder\ThemeBuilder\QueryContext;

defined( 'ABSPATH' ) || exit;

/**
 * Rules of a template:
 * - Location includes: at least one must match ("show on ...").
 * - Excludes (location or visitor): if any matches, the template is out. Exclusion always wins.
 * - Visitor includes: rules of the same kind are OR-ed, different kinds are AND-ed
 *   (role is editor OR author, AND language is ar).
 *
 * The result is the template's specificity for this request, or null.
 */
final class ConditionEngine {

	public const VISITOR_BONUS = 5;

	/**
	 * Constructor.
	 *
	 * @param ConditionRegistry $conditions Conditions.
	 */
	public function __construct( private readonly ConditionRegistry $conditions ) {}

	/**
	 * Specificity of a template for the request, or null when it does not apply.
	 *
	 * @param array<int, array<string, mixed>> $rules   Rule rows of one template.
	 * @param QueryContext                     $context Request.
	 */
	public function evaluate( array $rules, QueryContext $context ): ?int {
		$best           = null;
		$visitor_groups = array();

		foreach ( $rules as $rule ) {
			$condition = $this->conditions->get( (string) $rule['context'] );
			if ( null === $condition ) {
				continue;
			}

			$matches = $condition->matches( $context, (string) $rule['subject'], (int) $rule['object_id'] );

			if ( 'exclude' === $rule['rule'] ) {
				if ( $matches ) {
					return null;
				}
				continue;
			}

			if ( ConditionInterface::GROUP_VISITOR === $condition->group() ) {
				$visitor_groups[ $condition->id() ] = ( $visitor_groups[ $condition->id() ] ?? false ) || $matches;
				continue;
			}

			if ( $matches ) {
				$best = max( $best ?? 0, $condition->specificity( (int) $rule['object_id'] ) );
			}
		}//end foreach

		if ( null === $best || in_array( false, $visitor_groups, true ) ) {
			return null;
		}

		return $best + ( array() === $visitor_groups ? 0 : self::VISITOR_BONUS );
	}
}
