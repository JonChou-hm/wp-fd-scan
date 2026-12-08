<?php
/**
 * A widget built from a definition array (a widget.json file).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Wraps a definition already checked by DefinitionValidator. Behaves exactly
 * like a PHP widget: same controls builder, same Advanced tab, same renderer.
 */
final class DefinitionWidget extends AbstractWidget {

	public const SOURCE_FILE = 'file';

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $definition Validated definition.
	 * @param string               $source     One of the SOURCE_* constants.
	 */
	public function __construct(
		private readonly array $definition,
		private readonly string $source
	) {}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return (string) $this->definition['name'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return (string) $this->definition['title'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return (string) $this->definition['icon'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return (string) $this->definition['category'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return (array) $this->definition['keywords'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_container(): bool {
		return (bool) $this->definition['isContainer'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return (array) $this->definition['baseClasses'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return (string) $this->definition['template'];
	}

	/**
	 * Where the widget comes from (file or creator).
	 */
	public function get_source(): string {
		return $this->source;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_array(): array {
		return parent::to_array() + array( 'source' => $this->source );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		foreach ( (array) $this->definition['sections'] as $section ) {
			$c->tab( (string) $section['tab'] )->section( (string) $section['id'], (string) $section['label'] );

			foreach ( (array) $this->definition['controls'] as $control ) {
				if ( $control['section'] !== $section['id'] ) {
					continue;
				}
				$args = array_diff_key( $control, array_flip( array( 'id', 'type', 'label', 'section' ) ) );
				$c->control( (string) $control['id'], (string) $control['type'], (string) $control['label'], $args );
			}
		}
	}
}
