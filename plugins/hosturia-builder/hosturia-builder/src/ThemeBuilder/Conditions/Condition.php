<?php
/**
 * A display condition defined by data and a matcher.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder\Conditions;

use Hosturia\Builder\Contracts\ConditionInterface;
use Hosturia\Builder\ThemeBuilder\QueryContext;

defined( 'ABSPATH' ) || exit;

/**
 * Most conditions are one line of logic, so one class covers them all.
 * Complex add-on conditions can implement ConditionInterface directly.
 */
final class Condition implements ConditionInterface {

	/**
	 * Constructor.
	 *
	 * @param string   $id           Unique id.
	 * @param string   $group        location|visitor.
	 * @param string   $label        Translated label.
	 * @param int      $specificity  Score when matched (see SpecificityResolver).
	 * @param \Closure $matcher      fn( QueryContext, string $subject, int $object_id ): bool.
	 * @param string   $subject      Kind of subject the user picks: '', post_type, taxonomy, role, language, logged, page_template.
	 * @param string   $object_kind  Kind of object the user picks: '', post, term, user.
	 * @param int      $object_bonus Extra specificity when a specific object is chosen.
	 */
	public function __construct(
		private readonly string $id,
		private readonly string $group,
		private readonly string $label,
		private readonly int $specificity,
		private readonly \Closure $matcher,
		private readonly string $subject = '',
		private readonly string $object_kind = '',
		private readonly int $object_bonus = 0
	) {}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return $this->group;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $object_id Selected object.
	 */
	public function specificity( int $object_id ): int {
		return $this->specificity + ( $object_id > 0 ? $this->object_bonus : 0 );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param QueryContext $context   Request.
	 * @param string       $subject   Subject.
	 * @param int          $object_id Object id.
	 */
	public function matches( QueryContext $context, string $subject, int $object_id ): bool {
		return (bool) ( $this->matcher )( $context, $subject, $object_id );
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_array(): array {
		return array(
			'id'      => $this->id,
			'group'   => $this->group,
			'label'   => $this->label,
			'subject' => $this->subject,
			'object'  => $this->object_kind,
		);
	}
}
