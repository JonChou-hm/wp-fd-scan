<?php
/**
 * Carousel widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Layout;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\SliderParts;

defined( 'ABSPATH' ) || exit;

/**
 * A container whose children become slides: drop any widgets (testimonials,
 * cards, images) inside. CSS scroll snapping; arrows, dots and autoplay come
 * from the shared slider (SliderParts).
 */
final class Carousel extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'carousel';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Carousel', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'move';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'layout';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'slider', 'carousel', 'slides', 'testimonials' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-slider' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return SliderParts::SCRIPT;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		SliderParts::behavior( $c->tab( 'content' ) );

		$c->tab( 'style' )->section( 'layout', __( 'Layout', 'hosturia-builder' ) );
		SliderParts::layout( $c );
		SliderParts::peek( $c );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return SliderParts::markup( '{{@children}}', __( 'Slides', 'hosturia-builder' ), 'tw:py-2' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_container(): bool {
		return true;
	}
}
