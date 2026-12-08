<?php
/**
 * Base class for widgets.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Widgets;

use Hosturia\Builder\Contracts\WidgetInterface;
use Hosturia\Builder\Rendering\HtmlAttributes;
use Hosturia\Builder\Rendering\RenderContext;

defined( 'ABSPATH' ) || exit;

/**
 * Extend this to create a widget. Implement get_name(), get_title(),
 * register_controls() and get_template(); override render() only when the
 * widget needs PHP logic (queries, attachments, APIs).
 *
 * The template runs in PHP on the front end and in JavaScript in the editor.
 */
abstract class AbstractWidget implements WidgetInterface {

	/**
	 * Built controls (cached).
	 *
	 * @var ControlsBuilder|null
	 */
	private ?ControlsBuilder $built = null;

	/**
	 * Translated title shown in the widget panel.
	 */
	abstract public function get_title(): string;

	/**
	 * Add the widget's content and style controls.
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	abstract protected function register_controls( ControlsBuilder $c ): void;

	/**
	 * Template source. Must have one root element that prints {{@attrs}}.
	 */
	abstract public function get_template(): string;

	/**
	 * Icon name used by the editor.
	 */
	public function get_icon(): string {
		return 'square';
	}

	/**
	 * Panel category: layout, basic, media.
	 */
	public function get_category(): string {
		return 'basic';
	}

	/**
	 * Extra search keywords.
	 *
	 * @return string[]
	 */
	public function get_keywords(): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return '';
	}

	/**
	 * Name of the live data the editor adds to this widget's template data
	 * (see assets/src/editor/core/data-sources.js), or ''. On the front end
	 * prepare_data() adds the same data.
	 */
	public function get_data_source(): string {
		return '';
	}

	/**
	 * Other builder documents this widget shows (for example the loop item
	 * template of a post grid). Their CSS is loaded together with the page.
	 *
	 * @param array<string, mixed> $settings Node settings.
	 * @return int[] Post ids.
	 */
	public function get_dependencies( array $settings ): array {
		return array();
	}

	/**
	 * Whether the widget shows live content (posts, the current query). Pages
	 * with such widgets are never stored in the HTML cache.
	 */
	public function is_dynamic(): bool {
		return false;
	}

	/**
	 * Whether this use of the widget (its settings) needs a fresh render on
	 * every request. Defaults to is_dynamic().
	 *
	 * @param array<string, mixed> $settings Node settings.
	 */
	public function is_dynamic_for( array $settings ): bool {
		return $this->is_dynamic();
	}

	/**
	 * Template data with live data added, for the editor preview (runs inside
	 * a PreviewScope, so it sees the previewed post or archive).
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	public function preview_data( array $data ): array {
		return $this->prepare_data( $data );
	}

	/**
	 * Add computed data before the template is rendered (front end).
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		return $data;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_container(): bool {
		return false;
	}

	/**
	 * Classes always added to the root element (for example "tw:inline-flex").
	 *
	 * @return string[]
	 */
	public function get_base_classes(): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	final public function get_controls(): array {
		return $this->builder()->controls();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed>  $data       Settings.
	 * @param array<string, string> $attributes Root attributes.
	 * @param string                $children   Child HTML.
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Inner element classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		$slots = array(
			'attrs'    => HtmlAttributes::build( $attributes ),
			'children' => $children,
		);
		foreach ( $targets as $name => $classes ) {
			$slots[ 'class:' . $name ] = esc_attr( $classes );
		}

		return $context->engine()->render( $this->get_template(), $this->prepare_data( $data ), $slots );
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_array(): array {
		return array(
			'name'        => $this->get_name(),
			'title'       => $this->get_title(),
			'icon'        => $this->get_icon(),
			'category'    => $this->get_category(),
			'keywords'    => $this->get_keywords(),
			'isContainer' => $this->is_container(),
			'dataSource'  => $this->get_data_source(),
			'baseClasses' => $this->get_base_classes(),
			'template'    => $this->get_template(),
			'sections'    => $this->builder()->sections(),
			'controls'    => array_values( $this->builder()->controls() ),
		);
	}

	/**
	 * Build the controls once: the widget's own, then the shared Advanced tab.
	 */
	private function builder(): ControlsBuilder {
		if ( null === $this->built ) {
			$this->built = new ControlsBuilder();
			$this->register_controls( $this->built );
			AdvancedControls::register( $this->built );
		}

		return $this->built;
	}
}
