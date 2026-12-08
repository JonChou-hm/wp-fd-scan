<?php
/**
 * Registry of template types.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * The builder registers Header and Footer here; Single, Archive and the other types are added with the register action.
 *
 * Example: add_action( 'hosturia_builder/template_types/register', fn( $types ) => $types->add( new TemplateType( 'single', __( 'Single', 'x' ) ) ) );
 */
final class TemplateTypeRegistry {

	/**
	 * Types keyed by id.
	 *
	 * @var array<string, TemplateType>|null
	 */
	private ?array $types = null;

	/**
	 * Add a type.
	 *
	 * @param TemplateType $type Type.
	 */
	public function add( TemplateType $type ): void {
		if ( 1 === preg_match( '/^[a-z][a-z0-9_]{1,31}$/', $type->id ) ) {
			$this->types[ $type->id ] = $type;
		}
	}

	/**
	 * Get a type.
	 *
	 * @param string $id Type id.
	 */
	public function get( string $id ): ?TemplateType {
		return $this->all()[ $id ] ?? null;
	}

	/**
	 * All types.
	 *
	 * @return array<string, TemplateType>
	 */
	public function all(): array {
		if ( null === $this->types ) {
			$this->types = array();
			$this->add( new TemplateType( 'header', __( 'Header', 'hosturia-builder' ), 'header', 'header' ) );
			$this->add( new TemplateType( 'footer', __( 'Footer', 'hosturia-builder' ), 'footer', 'footer' ) );

			/**
			 * Register more template types.
			 *
			 * @param TemplateTypeRegistry $registry The registry.
			 */
			do_action( 'hosturia_builder/template_types/register', $this );
		}

		return $this->types;
	}

	/**
	 * The first type of each location, keyed by location (header, footer, content).
	 * Used where one representative is enough (wrapper tag, location list).
	 *
	 * @return array<string, TemplateType>
	 */
	public function locations(): array {
		$locations = array();
		foreach ( $this->by_location() as $location => $types ) {
			$locations[ $location ] = $types[0];
		}

		return $locations;
	}

	/**
	 * All types of each location. Content has several (single, archive, ...).
	 *
	 * @return array<string, TemplateType[]>
	 */
	public function by_location(): array {
		$grouped = array();
		foreach ( $this->all() as $type ) {
			if ( '' !== $type->location ) {
				$grouped[ $type->location ][] = $type;
			}
		}

		return $grouped;
	}

	/**
	 * Locations a page can override in its sidebar box (header and footer;
	 * never the content, which is the page itself).
	 *
	 * @return array<string, TemplateType>
	 */
	public function overridable_locations(): array {
		// Not content, and not locations with several templates per page (popups).
		return array_filter( $this->locations(), static fn( TemplateType $type ): bool => ! $type->is_content() && ! $type->multiple );
	}
}
