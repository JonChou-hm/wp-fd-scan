<?php
/**
 * Gallery widget.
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
 * An image grid. With the lightbox on, clicking a photo opens it full size
 * using the Popover API (Esc or a click closes it), with no JavaScript.
 */
final class Gallery extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'gallery';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Gallery', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'layout-grid';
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
		return array( 'images', 'photos', 'grid', 'lightbox' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:grid' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'images', __( 'Images', 'hosturia-builder' ) )
			->control( 'images', 'gallery', __( 'Images', 'hosturia-builder' ) )
			->control( 'lightbox', 'toggle', __( 'Open in a lightbox', 'hosturia-builder' ), array( 'default' => true ) );

		$c->tab( 'style' )
			->section( 'layout', __( 'Layout', 'hosturia-builder' ) )
			->control(
				'columns',
				'select',
				__( 'Columns', 'hosturia-builder' ),
				array(
					'default'    => array(
						'desktop' => '3',
						'mobile'  => '2',
					),
					'options'    => array(
						'1' => '1',
						'2' => '2',
						'3' => '3',
						'4' => '4',
						'5' => '5',
						'6' => '6',
					),
					'classes'    => 'grid-cols-{value}',
					'responsive' => true,
				)
			)
			->control(
				'gap',
				'select',
				__( 'Gap', 'hosturia-builder' ),
				array(
					'default' => '4',
					'options' => StyleOptions::spacing(),
					'classes' => 'gap-{value}',
				)
			)
			->control(
				'ratio',
				'select',
				__( 'Aspect ratio', 'hosturia-builder' ),
				array(
					'default' => 'square',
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
		return '<div {{@attrs}}>{{#each images}}{{#if lightbox}}<button type="button" class="tw:block tw:w-full tw:cursor-zoom-in tw:overflow-hidden tw:border-0 tw:p-0 {{@class:item}}" popovertarget="hb-lb-{{ _node | attr }}-{{ @index | attr }}" aria-label="' . esc_attr__( 'Open image', 'hosturia-builder' ) . '">{{ this | image:medium_large }}</button>'
					. '<div popover id="hb-lb-{{ _node | attr }}-{{ @index | attr }}" class="tw:hb-lightbox"><button type="button" class="tw:absolute tw:top-4 tw:end-4 tw:border-0 tw:bg-transparent tw:text-3xl tw:text-white tw:cursor-pointer" popovertarget="hb-lb-{{ _node | attr }}-{{ @index | attr }}" popovertargetaction="hide"><span aria-hidden="true">&#10005;</span><span class="tw:sr-only">' . esc_html__( 'Close', 'hosturia-builder' ) . '</span></button>{{ this | image:full }}</div>'
					. '{{else}}<div class="tw:overflow-hidden {{@class:item}}">{{ this | image:medium_large }}</div>{{/if}}{{/each}}</div>';
	}
}
