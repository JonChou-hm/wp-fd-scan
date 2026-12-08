<?php
/**
 * Registry of display conditions.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder\Conditions;

use Hosturia\Builder\Contracts\ConditionInterface;
use Hosturia\Builder\ThemeBuilder\QueryContext;

defined( 'ABSPATH' ) || exit;

/**
 * Core conditions plus anything added with the register action:
 *
 * Example: add_action( 'hosturia_builder/conditions/register', fn( $conditions ) => $conditions->add( $my_condition ) );
 *
 * Specificity scale (higher wins, see SpecificityResolver):
 *   100 one exact page/post/product page · 80 child of / page template
 *    60 term, author or "in term" · 40 post type or one kind of archive
 *    20 all singular / all archives · 10 entire website · +5 any visitor rule
 */
final class ConditionRegistry {

	/**
	 * Conditions keyed by id.
	 *
	 * @var array<string, ConditionInterface>|null
	 */
	private ?array $conditions = null;

	/**
	 * Add a condition.
	 *
	 * @param ConditionInterface $condition Condition.
	 */
	public function add( ConditionInterface $condition ): void {
		if ( 1 === preg_match( '/^[a-z][a-z0-9_]{1,31}$/', $condition->id() ) ) {
			$this->conditions[ $condition->id() ] = $condition;
		}
	}

	/**
	 * Get a condition.
	 *
	 * @param string $id Id.
	 */
	public function get( string $id ): ?ConditionInterface {
		return $this->all()[ $id ] ?? null;
	}

	/**
	 * All conditions.
	 *
	 * @return array<string, ConditionInterface>
	 */
	public function all(): array {
		if ( null === $this->conditions ) {
			$this->conditions = array();
			$this->register_core();

			/**
			 * Register more display conditions.
			 *
			 * @param ConditionRegistry $registry The registry.
			 */
			do_action( 'hosturia_builder/conditions/register', $this );
		}

		return $this->conditions;
	}

	/**
	 * Descriptions for the dashboard.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function to_array(): array {
		return array_values( array_map( static fn( ConditionInterface $c ): array => $c->to_array(), $this->all() ) );
	}

	/**
	 * The built-in conditions.
	 */
	private function register_core(): void {
		$location = ConditionInterface::GROUP_LOCATION;
		$visitor  = ConditionInterface::GROUP_VISITOR;

		$rules = array(
			array( 'site', $location, __( 'Entire website', 'hosturia-builder' ), 10, static fn(): bool => true ),
			array( 'front_page', $location, __( 'Front page', 'hosturia-builder' ), 100, static fn( QueryContext $c ): bool => (bool) $c->get( 'front_page' ) ),
			array( 'blog_page', $location, __( 'Blog (posts) page', 'hosturia-builder' ), 100, static fn( QueryContext $c ): bool => (bool) $c->get( 'blog_page' ) ),
			array( 'singular', $location, __( 'All single pages and posts', 'hosturia-builder' ), 20, static fn( QueryContext $c ): bool => (bool) $c->get( 'singular' ) ),
			array( 'singular_post_type', $location, __( 'All of a content type', 'hosturia-builder' ), 40, static fn( QueryContext $c, string $s ): bool => $c->get( 'singular' ) && $c->get( 'post_type' ) === $s, 'post_type' ),
			array( 'singular_id', $location, __( 'A specific page or post', 'hosturia-builder' ), 100, static fn( QueryContext $c, string $s, int $o ): bool => $c->get( 'singular' ) && $o > 0 && (int) $c->get( 'post_id' ) === $o, 'post_type', 'post' ),
			array( 'singular_child_of', $location, __( 'Child pages of', 'hosturia-builder' ), 80, static fn( QueryContext $c, string $s, int $o ): bool => $c->get( 'singular' ) && in_array( $o, (array) $c->get( 'ancestors' ), true ), '', 'page' ),
			array( 'singular_page_template', $location, __( 'Pages using a page template', 'hosturia-builder' ), 80, static fn( QueryContext $c, string $s ): bool => $c->get( 'singular' ) && $c->get( 'page_template' ) === $s, 'page_template' ),
			array( 'singular_in_term', $location, __( 'Posts in a category or term', 'hosturia-builder' ), 60, static fn( QueryContext $c, string $s, int $o ): bool => $c->get( 'singular' ) && $o > 0 && $c->post_has_term( $s, $o ), 'taxonomy', 'term' ),
			array( 'singular_author', $location, __( 'Posts by an author', 'hosturia-builder' ), 60, static fn( QueryContext $c, string $s, int $o ): bool => $c->get( 'singular' ) && $o > 0 && (int) $c->get( 'author_id' ) === $o, '', 'user' ),
			array( 'archive', $location, __( 'All archives', 'hosturia-builder' ), 20, static fn( QueryContext $c ): bool => (bool) $c->get( 'archive' ) ),
			array( 'archive_post_type', $location, __( 'Archive of a content type', 'hosturia-builder' ), 40, static fn( QueryContext $c, string $s ): bool => $c->get( 'archive' ) && $c->get( 'archive_type' ) === $s, 'post_type' ),
			array( 'archive_taxonomy', $location, __( 'Category or term archive', 'hosturia-builder' ), 40, static fn( QueryContext $c, string $s, int $o ): bool => $c->get( 'taxonomy' ) === $s && ( 0 === $o || (int) $c->get( 'term_id' ) === $o ), 'taxonomy', 'term', 20 ),
			array( 'archive_author', $location, __( 'Author archive', 'hosturia-builder' ), 40, static fn( QueryContext $c, string $s, int $o ): bool => $c->get( 'author_archive' ) && ( 0 === $o || (int) $c->get( 'author_id' ) === $o ), '', 'user', 20 ),
			array( 'archive_date', $location, __( 'Date archive', 'hosturia-builder' ), 40, static fn( QueryContext $c ): bool => (bool) $c->get( 'date' ) ),
			array( 'search', $location, __( 'Search results', 'hosturia-builder' ), 40, static fn( QueryContext $c ): bool => (bool) $c->get( 'search' ) ),
			array( 'not_found', $location, __( '404 page', 'hosturia-builder' ), 40, static fn( QueryContext $c ): bool => (bool) $c->get( 'not_found' ) ),
			array( 'visitor_logged', $visitor, __( 'Visitor is logged in or out', 'hosturia-builder' ), 0, static fn( QueryContext $c, string $s ): bool => ( 'in' === $s ) === (bool) $c->get( 'logged_in' ), 'logged' ),
			array( 'visitor_role', $visitor, __( 'Visitor has a role', 'hosturia-builder' ), 0, static fn( QueryContext $c, string $s ): bool => in_array( $s, (array) $c->get( 'roles' ), true ), 'role' ),
		);

		if ( function_exists( 'pll_current_language' ) || defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$rules[] = array( 'visitor_language', $visitor, __( 'Language', 'hosturia-builder' ), 0, static fn( QueryContext $c, string $s ): bool => $c->get( 'language' ) === $s, 'language' );
		}

		if ( class_exists( 'WooCommerce' ) ) {
			$woo     = static fn( string $page ): \Closure => static fn( QueryContext $c ): bool => ! empty( ( (array) $c->get( 'woo' ) )[ $page ] );
			$rules[] = array( 'woo_any', $location, __( 'All WooCommerce pages', 'hosturia-builder' ), 40, $woo( 'any' ) );
			$rules[] = array( 'woo_shop', $location, __( 'Shop page', 'hosturia-builder' ), 100, $woo( 'shop' ) );
			$rules[] = array( 'woo_cart', $location, __( 'Cart page', 'hosturia-builder' ), 100, $woo( 'cart' ) );
			$rules[] = array( 'woo_checkout', $location, __( 'Checkout page', 'hosturia-builder' ), 100, $woo( 'checkout' ) );
			$rules[] = array( 'woo_account', $location, __( 'My account page', 'hosturia-builder' ), 100, $woo( 'account' ) );
		}

		foreach ( $rules as $rule ) {
			$this->add( new Condition( ...$rule ) );
		}
	}
}
