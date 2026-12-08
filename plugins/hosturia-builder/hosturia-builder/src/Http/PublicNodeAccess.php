<?php
/**
 * Access rules for the public routes that act on one element of a document.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Http;

defined( 'ABSPATH' ) || exit;

use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Contracts\ConditionInterface;
use Hosturia\Builder\Core\Plugin;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\Dynamic\TagResolver;
use Hosturia\Builder\Rendering\DisplayConditions;
use Hosturia\Builder\ThemeBuilder\Conditions\ConditionRegistry;
use Hosturia\Builder\ThemeBuilder\QueryContext;

/**
 * The form route and the Load more route serve visitors without a login.
 * They may only reach an element the visitor could see on the page:
 * - every element from the top of the document down to it passes its
 *   display condition (logged in / logged out / field has a value / empty);
 * - in a Theme Builder template, the template is active and its visitor
 *   conditions (logged in, role, language) match this visitor.
 * Field rules read the document's own post, as on its page.
 */
final class PublicNodeAccess {

	/**
	 * Constructor.
	 *
	 * @param \Closure      $registry   Returns the ComponentRegistry.
	 * @param \Closure      $templates  Returns the TemplateRepository.
	 * @param \Closure      $conditions Returns the ConditionRegistry.
	 * @param \Closure|null $dynamic    Returns the TagResolver (null: no dynamic tags).
	 */
	public function __construct(
		private readonly \Closure $registry,
		private readonly \Closure $templates,
		private readonly \Closure $conditions,
		private readonly ?\Closure $dynamic = null
	) {}

	/**
	 * Build it from the plugin's services.
	 */
	public static function create(): self {
		$c = Plugin::container();

		return new self(
			static fn(): ComponentRegistry => $c->get( ComponentRegistry::class ),
			static fn(): TemplateRepository => $c->get( TemplateRepository::class ),
			static fn(): ConditionRegistry => $c->get( ConditionRegistry::class ),
			static fn(): TagResolver => $c->get( TagResolver::class )
		);
	}

	/**
	 * The elements from the top of a document down to the one with this id.
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodes.
	 * @param string                           $id    Element id.
	 * @return array<int, array<string, mixed>>|null The path (last item = the element), or null.
	 */
	public static function path( array $nodes, string $id ): ?array {
		foreach ( $nodes as $node ) {
			if ( ( $node['id'] ?? '' ) === $id ) {
				return array( $node );
			}
			$below = self::path( (array) ( $node['children'] ?? array() ), $id );
			if ( null !== $below ) {
				array_unshift( $below, $node );
				return $below;
			}
		}

		return null;
	}

	/**
	 * Whether this visitor may use the element at the end of the path.
	 *
	 * @param int                              $post_id Document post id.
	 * @param array<int, array<string, mixed>> $path    Path from path().
	 */
	public function allows( int $post_id, array $path ): bool {
		if ( array() === $path || ! $this->template_allows( $post_id ) ) {
			return false;
		}

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Field rules read the document's post; restored below.
		$saved           = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = get_post( $post_id );
		try {
			foreach ( $path as $node ) {
				$widget = ( $this->registry )()->get( (string) ( $node['type'] ?? '' ) );
				if ( null === $widget || ! DisplayConditions::allows( $widget, (array) ( $node['settings'] ?? array() ), $this->dynamic ) ) {
					return false;
				}
			}
		} finally {
			$GLOBALS['post'] = $saved;
		}
		// phpcs:enable

		return true;
	}

	/**
	 * Whether the answer depends on who asks (display or visitor conditions),
	 * so responses must not be cached publicly.
	 *
	 * @param int                              $post_id Document post id.
	 * @param array<int, array<string, mixed>> $path    Path from path().
	 */
	public function personal( int $post_id, array $path ): bool {
		foreach ( $path as $node ) {
			if ( DisplayConditions::has_rule( (array) ( $node['settings'] ?? array() ) ) ) {
				return true;
			}
		}

		return array() !== $this->visitor_rules( $post_id );
	}

	/**
	 * Pages always pass; a template must be active and match the visitor
	 * conditions (an exclusion that matches always wins, as in the resolver).
	 *
	 * @param int $post_id Document post id.
	 */
	private function template_allows( int $post_id ): bool {
		$settings = ( $this->templates )()->settings( $post_id );
		if ( null === $settings ) {
			return true;
		}
		if ( empty( $settings['active'] ) ) {
			return false;
		}

		$context = QueryContext::from_wp();
		$groups  = array();
		foreach ( $this->visitor_rules( $post_id ) as list( $rule, $condition ) ) {
			$matches = $condition->matches( $context, (string) ( $rule['subject'] ?? '' ), (int) ( $rule['object_id'] ?? 0 ) );
			if ( 'exclude' === ( $rule['rule'] ?? '' ) ) {
				if ( $matches ) {
					return false;
				}
				continue;
			}
			$groups[ $condition->id() ] = ( $groups[ $condition->id() ] ?? false ) || $matches;
		}

		return ! in_array( false, $groups, true );
	}

	/**
	 * The visitor rules of a template (none for pages).
	 *
	 * @param int $post_id Document post id.
	 * @return array<int, array{0: array<string, mixed>, 1: ConditionInterface}>
	 */
	private function visitor_rules( int $post_id ): array {
		$settings = ( $this->templates )()->settings( $post_id );
		$rules    = array();
		foreach ( (array) ( $settings['conditions'] ?? array() ) as $rule ) {
			$condition = ( $this->conditions )()->get( (string) ( $rule['condition'] ?? '' ) );
			if ( null !== $condition && ConditionInterface::GROUP_VISITOR === $condition->group() ) {
				$rules[] = array( (array) $rule, $condition );
			}
		}

		return $rules;
	}
}
