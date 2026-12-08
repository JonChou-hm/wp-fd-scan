<?php
/**
 * Image carousel widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Media;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\SliderParts;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * Images in a swipeable row (CSS scroll snapping), with the shared slider's
 * arrows, dots and autoplay (SliderParts). No layout shift.
 */
final class ImageCarousel extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'image-carousel';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Image carousel', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'film';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'media';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'slider', 'carousel', 'images', 'slideshow' );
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
		$c->tab( 'content' )
			->section( 'images', __( 'Images', 'hosturia-builder' ) )
			->control( 'images', 'gallery', __( 'Images', 'hosturia-builder' ) );
		SliderParts::behavior( $c );

		$c->tab( 'style' )->section( 'layout', __( 'Layout', 'hosturia-builder' ) );
		SliderParts::layout( $c );
		SliderParts::peek( $c );
		$c->control(
			'ratio',
			'select',
			__( 'Aspect ratio', 'hosturia-builder' ),
			array(
				'default' => 'video',
				'options' => array(
					'square' => '1:1',
					'video'  => '16:9',
					'[4/3]'  => '4:3',
					'[3/4]'  => '3:4',
				),
				'classes' => 'aspect-{value}',
				'target'  => 'item',
			)
		)
			->control(
				'radius',
				'select',
				__( 'Corner radius', 'hosturia-builder' ),
				array(
					'default' => 'lg',
					'options' => StyleOptions::radius(),
					'classes' => 'rounded-{value}',
					'target'  => 'item',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return SliderParts::markup( '{{#each images}}<div class="tw:overflow-hidden {{@class:item}}">{{ this | image:large }}</div>{{/each}}', __( 'Images', 'hosturia-builder' ) );
	}
}
