<?php
/**
 * Display condition contract.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Contracts;

use Hosturia\Builder\ThemeBuilder\QueryContext;

defined( 'ABSPATH' ) || exit;

/**
 * A rule such as "All pages" or "Posts in category X".
 * Register extra ones with the hosturia_builder/conditions/register action.
 */
interface ConditionInterface {

	public const GROUP_LOCATION = 'location';
	public const GROUP_VISITOR  = 'visitor';

	/**
	 * Unique id (max 32 chars, lowercase).
	 */
	public function id(): string;

	/**
	 * Group: location (where) or visitor (who).
	 */
	public function group(): string;

	/**
	 * How specific a match is (higher wins). Visitor conditions return 0.
	 *
	 * @param int $object_id Selected object (0 = any).
	 */
	public function specificity( int $object_id ): int;

	/**
	 * Whether the condition matches the request.
	 *
	 * @param QueryContext $context   Request.
	 * @param string       $subject   Subject (post type, taxonomy, role, ...).
	 * @param int          $object_id Object id (post, term, user) or 0.
	 */
	public function matches( QueryContext $context, string $subject, int $object_id ): bool;

	/**
	 * Description for the dashboard: id, group, label, subject (kind), object (kind).
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array;
}
