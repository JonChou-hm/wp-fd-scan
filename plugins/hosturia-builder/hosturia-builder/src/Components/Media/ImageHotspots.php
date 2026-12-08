<?php
/**
 * Image hotspots widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Media;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * A picture with numbered dots; each dot opens a small card (native popover:
 * no JavaScript, Esc and outside clicks close it). Dot positions are
 * percentages of the picture, which does not mirror in right-to-left pages.
 */
final class ImageHotspots extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'image-hotspots';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Image hotspots', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'map-pin';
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
		return array( 'hotspots', 'points', 'tooltip', 'image', 'product tour' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-hotspots' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'image', __( 'Picture', 'hosturia-builder' ) )
			->control( 'image', 'image', __( 'Picture', 'hosturia-builder' ) )
			->section( 'spots', __( 'Hotspots', 'hosturia-builder' ) )
			->control(
				'spots',
				'repeater',
				__( 'Hotspots', 'hosturia-builder' ),
				array(
					'max_items' => 20,
					'fields'    => array(
						array(
							'id'      => 'x',
							'type'    => 'number',
							'label'   => __( 'From the left (%)', 'hosturia-builder' ),
							'default' => 50,
							'min'     => 0,
							'max'     => 100,
						),
						array(
							'id'      => 'y',
							'type'    => 'number',
							'label'   => __( 'From the top (%)', 'hosturia-builder' ),
							'default' => 50,
							'min'     => 0,
							'max'     => 100,
						),
						array(
							'id'    => 'title',
							'type'  => 'text',
							'label' => __( 'Title', 'hosturia-builder' ),
						),
						array(
							'id'    => 'text',
							'type'  => 'textarea',
							'label' => __( 'Text', 'hosturia-builder' ),
						),
					),
					'default'   => array(
						array(
							'x'     => 30,
							'y'     => 40,
							'title' => __( 'First detail', 'hosturia-builder' ),
							'text'  => __( 'Explain what is special here.', 'hosturia-builder' ),
						),
						array(
							'x'     => 68,
							'y'     => 62,
							'title' => __( 'Second detail', 'hosturia-builder' ),
							'text'  => __( 'Point visitors to the part that matters.', 'hosturia-builder' ),
						),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'spot_color',
				'color',
				__( 'Dot color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'css_var' => '--hb-spot',
				)
			)
			->control(
				'radius',
				'select',
				__( 'Corner radius', 'hosturia-builder' ),
				array(
					'default' => 'xl',
					'options' => StyleOptions::radius(),
					'classes' => 'rounded-{value}',
					'target'  => 'media',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}><div class="tw:overflow-hidden {{@class:media}}">{{ image | image:large }}</div>'
			. '{{#each spots}}<button type="button" data-spot popovertarget="hbs-{{ _node }}-{{ @index }}" style="left: {{ x | attr }}%; top: {{ y | attr }}%; anchor-name: --hbs-{{ _node }}-{{ @index }}" aria-label="{{ title | attr }}"><span aria-hidden="true">+</span></button>'
			. '<div id="hbs-{{ _node }}-{{ @index }}" popover style="position-anchor: --hbs-{{ _node }}-{{ @index }}"><strong>{{ title }}</strong>{{#if text}}<p>{{ text }}</p>{{/if}}</div>{{/each}}'
			. '</div>';
	}
}
