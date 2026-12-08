<?php
/**
 * Prints the template chosen for a theme location.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder;

use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Rendering\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Used by theme adapters. Returns null when the builder has nothing for the
 * location, so the theme prints its own header or footer.
 */
final class LocationRenderer {

	/**
	 * Rendered HTML per location (a location may be printed by more than one hook).
	 *
	 * @var array<string, string>
	 */
	private array $cache = array();

	/**
	 * Constructor.
	 *
	 * @param TemplateResolver     $resolver  Resolver.
	 * @param TemplateTypeRegistry $types     Template types.
	 * @param DocumentRepository   $documents Documents.
	 * @param \Closure             $renderer  Factory returning the Renderer.
	 */
	public function __construct(
		private readonly TemplateResolver $resolver,
		private readonly TemplateTypeRegistry $types,
		private readonly DocumentRepository $documents,
		private readonly \Closure $renderer
	) {}

	/**
	 * HTML of every template of a location that allows several (popups),
	 * keyed by template id.
	 *
	 * @param string $location Location.
	 * @return array<int, string>
	 */
	public function html_each( string $location ): array {
		$type = $this->types->locations()[ $location ] ?? null;
		$html = array();

		foreach ( null === $type ? array() : $this->resolver->selected_all( $location ) as $id ) {
			$record = $this->documents->find( $id );
			if ( null !== $record ) {
				$html[ $id ] = ( $this->renderer )()->render_document( $record->document, $record->post_id, $type->tag, 'hb hb-location hb-location--' . $location );
			}
		}

		return $html;
	}

	/**
	 * HTML of a location's template, '' when hidden, null when none applies.
	 *
	 * @param string $location Location.
	 */
	public function html( string $location ): ?string {
		if ( isset( $this->cache[ $location ] ) ) {
			return $this->cache[ $location ];
		}

		$selected = $this->resolver->selected( $location );
		$type     = $this->types->locations()[ $location ] ?? null;

		if ( null === $selected || null === $type ) {
			return null;
		}

		if ( TemplateResolver::NONE === $selected ) {
			$this->cache[ $location ] = '';
			return '';
		}

		$classes = 'hb hb-location hb-location--' . $location;

		if ( TemplateResolver::CANVAS === $selected ) {
			$this->cache[ $location ] = '<' . tag_escape( $type->tag ) . ' class="' . esc_attr( $classes ) . '" data-hb-canvas></' . tag_escape( $type->tag ) . '>';
			return $this->cache[ $location ];
		}

		$record = $this->documents->find( (int) $selected );
		if ( null === $record ) {
			return null;
		}

		$this->cache[ $location ] = ( $this->renderer )()->render_document( $record->document, $record->post_id, $type->tag, $classes );

		return $this->cache[ $location ];
	}
}
