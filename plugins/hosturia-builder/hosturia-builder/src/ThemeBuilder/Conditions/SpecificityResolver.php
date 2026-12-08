<?php
/**
 * Picks one template when several match.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder\Conditions;

use Hosturia\Builder\ThemeBuilder\QueryContext;

defined( 'ABSPATH' ) || exit;

/**
 * Deterministic order:
 *   1. highest specificity (see ConditionRegistry),
 *   2. then highest priority (0–100, set in the Theme Builder),
 *   3. then most recently changed,
 *   4. then lowest id.
 * Exclusions were already applied by ConditionEngine. Page overrides beat
 * all of this and are handled by TemplateResolver.
 */
final class SpecificityResolver {

	/**
	 * Constructor.
	 *
	 * @param ConditionEngine $engine Engine.
	 */
	public function __construct( private readonly ConditionEngine $engine ) {}

	/**
	 * Choose a template among rule rows of many templates.
	 *
	 * @param array<int, array<string, mixed>> $rows    Rule rows (any templates of one type).
	 * @param QueryContext                     $context Request.
	 * @return array{id: int, specificity: int, priority: int}|null
	 */
	public function resolve( array $rows, QueryContext $context ): ?array {
		$by_template = array();
		foreach ( $rows as $row ) {
			$by_template[ (int) $row['template_id'] ][] = $row;
		}

		$candidates = array();
		foreach ( $by_template as $id => $rules ) {
			$specificity = $this->engine->evaluate( $rules, $context );
			if ( null !== $specificity ) {
				$candidates[] = array(
					'id'          => $id,
					'specificity' => $specificity,
					'priority'    => (int) $rules[0]['priority'],
					'updated_at'  => (string) $rules[0]['updated_at'],
				);
			}
		}

		if ( array() === $candidates ) {
			return null;
		}

		usort(
			$candidates,
			static fn( array $a, array $b ): int => array( $b['specificity'], $b['priority'], $b['updated_at'], $a['id'] ) <=> array( $a['specificity'], $a['priority'], $a['updated_at'], $b['id'] )
		);

		$winner = $candidates[0];
		unset( $winner['updated_at'] );

		return $winner;
	}

	/**
	 * Every template whose conditions match (for types that allow several
	 * per page, such as popups), highest priority first.
	 *
	 * @param array<int, array<string, mixed>> $rows    Rule rows.
	 * @param QueryContext                     $context Request context.
	 * @return int[] Template ids.
	 */
	public function matching( array $rows, QueryContext $context ): array {
		$by_template = array();
		foreach ( $rows as $row ) {
			$by_template[ (int) $row['template_id'] ][] = $row;
		}

		$matches = array();
		foreach ( $by_template as $id => $rules ) {
			if ( null !== $this->engine->evaluate( $rules, $context ) ) {
				$matches[ $id ] = (int) $rules[0]['priority'];
			}
		}
		arsort( $matches );

		return array_keys( $matches );
	}
}
