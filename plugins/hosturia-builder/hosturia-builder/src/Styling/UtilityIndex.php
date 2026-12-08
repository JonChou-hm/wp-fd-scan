<?php
/**
 * The generated utility index.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Styling;

defined( 'ABSPATH' ) || exit;

/**
 * Reads assets/build/utility-index.php (made by tools/build-utility-index.mjs
 * from the plugin's own code and Tailwind CSS): the CSS rule of every class
 * the plugin can print, value patterns for the colors and sizes users pick,
 * the variants, and the classes each widget prints. Loaded only when CSS is
 * generated (saving), never on a normal page view.
 */
final class UtilityIndex {

	/**
	 * The index.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $data = null;

	/**
	 * Constructor.
	 *
	 * @param string $file Index file.
	 */
	public function __construct( private readonly string $file ) {}

	/**
	 * Index version: changes whenever any generated CSS could change.
	 */
	public function version(): string {
		return (string) ( $this->data()['version'] ?? '' );
	}

	/**
	 * Class prefix ("tw").
	 */
	public function prefix(): string {
		return (string) ( $this->data()['prefix'] ?? 'tw' );
	}

	/**
	 * A bare utility: [ rank, template with {S} ] or null.
	 *
	 * @param string $utility Utility without prefix or variant.
	 * @return array{0: float|int, 1: string}|null
	 */
	public function utility( string $utility ): ?array {
		$entry = $this->data()['utilities'][ $utility ] ?? null;

		return is_array( $entry ) ? $entry : null;
	}

	/**
	 * A class written in the plugin's code with its own variants: [ rank, css ] or null.
	 *
	 * @param string $class_name Full class.
	 * @return array{0: float|int, 1: string}|null
	 */
	public function literal( string $class_name ): ?array {
		$entry = $this->data()['literals'][ $class_name ] ?? null;

		return is_array( $entry ) ? $entry : null;
	}

	/**
	 * Value families: re, css (template with {S} and {1}..), rank, space.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function families(): array {
		return (array) ( $this->data()['families'] ?? array() );
	}

	/**
	 * Variants: name => { offset, forms: [ { wrap: string[], suffix } ] }.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function variants(): array {
		return (array) ( $this->data()['variants'] ?? array() );
	}

	/**
	 * Classes a widget's own code can print.
	 *
	 * @param string $widget Widget name.
	 * @return string[]
	 */
	public function widget_classes( string $widget ): array {
		return (array) ( $this->data()['widgets'][ $widget ] ?? array() );
	}

	/**
	 * Load the index once, with what add-ons add.
	 *
	 * @return array<string, mixed>
	 */
	private function data(): array {
		if ( null !== $this->data ) {
			return $this->data;
		}

		$data = is_readable( $this->file ) ? include $this->file : array();
		$data = is_array( $data ) ? $data : array();

		/**
		 * Extra indexes from add-ons, in the same format and built from the
		 * same Tailwind setup (their "version" must match this one; others are
		 * ignored). Their utilities, literals and widget lists are added.
		 *
		 * @param array<int, array<string, mixed>> $indexes Extra indexes.
		 */
		foreach ( (array) apply_filters( 'hosturia_builder/styling/indexes', array() ) as $extra ) {
			if ( ! is_array( $extra ) || ( $extra['base'] ?? '' ) !== ( $data['version'] ?? '' ) ) {
				continue;
			}
			foreach ( array( 'utilities', 'literals', 'widgets' ) as $key ) {
				$data[ $key ] = (array) ( $data[ $key ] ?? array() ) + (array) ( $extra[ $key ] ?? array() );
			}
		}

		$this->data = $data;

		return $this->data;
	}
}
