<?php
/**
 * Content template types: Single, Archive, Search results, Loop item, 404.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the content template types (single posts, archives, search
 * results, loop items, the 404 page) in the template type registry.
 */
final class DynamicTemplateTypes {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'hosturia_builder/template_types/register', array( $this, 'add_types' ) );
	}

	/**
	 * Add the types. Each one only competes on matching requests; the
	 * display conditions then choose between templates of that type.
	 *
	 * @param TemplateTypeRegistry $types Registry.
	 */
	public function add_types( TemplateTypeRegistry $types ): void {
		$content = TemplateType::LOCATION_CONTENT;

		$types->add( new TemplateType( 'single', __( 'Single', 'hosturia-builder' ), $content, 'div', static fn( QueryContext $c ): bool => (bool) $c->get( 'singular' ), 'single' ) );
		$types->add( new TemplateType( 'archive', __( 'Archive', 'hosturia-builder' ), $content, 'div', static fn( QueryContext $c ): bool => (bool) $c->get( 'archive' ) && ! $c->get( 'search' ), 'archive' ) );
		$types->add( new TemplateType( 'search', __( 'Search results', 'hosturia-builder' ), $content, 'div', static fn( QueryContext $c ): bool => (bool) $c->get( 'search' ), 'search' ) );
		// Loop items are drawn by Loop Grid widgets, never placed by conditions;
		// they are edited in the content area of a real post (preview "single").
		$types->add( new TemplateType( 'loop_item', __( 'Loop item', 'hosturia-builder' ), $content, 'div', static fn(): bool => false, 'single', conditional: false ) );
		$types->add( new TemplateType( 'not_found', __( '404 page', 'hosturia-builder' ), $content, 'div', static fn( QueryContext $c ): bool => (bool) $c->get( 'not_found' ), 'not_found' ) );
	}
}
