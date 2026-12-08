<?php
/**
 * Image box widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\CommonControls;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * Image, title and description in one card. The image is lazy loaded with
 * srcset, and keeps its aspect ratio so the layout never shifts.
 */
final class ImageBox extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'image-box';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Image box', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'image';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'general';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'card', 'picture', 'feature' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:flex', 'tw:flex-col', 'tw:gap-4' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Content', 'hosturia-builder' ) )
			->control( 'image', 'image', __( 'Image', 'hosturia-builder' ) )
			->control(
				'title',
				'text',
				__( 'Title', 'hosturia-builder' ),
				array(
					'default' => __( 'Image box title', 'hosturia-builder' ),
					'inline'  => true,
				)
			)
			->control(
				'description',
				'textarea',
				__( 'Description', 'hosturia-builder' ),
				array( 'default' => __( 'A short description of this card.', 'hosturia-builder' ) )
			)
			->control( 'link', 'link', __( 'Link', 'hosturia-builder' ) );
		CommonControls::title_tag( $c );

		$c->tab( 'style' )
			->section( 'image_style', __( 'Image', 'hosturia-builder' ) )
			->control(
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
					'target'  => 'media',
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
		$c->section( 'text_style', __( 'Text', 'hosturia-builder' ) );
		CommonControls::alignment( $c );
		CommonControls::text( $c, 'title', __( 'Title', 'hosturia-builder' ) );
		CommonControls::text( $c, 'description', __( 'Description', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{#if image.url}}<div class="tw:overflow-hidden {{@class:media}}">{{ image | image:medium_large }}</div>{{/if}}'
					. '<div class="tw:flex tw:flex-col tw:gap-2"><{{ title_tag }} class="tw:m-0 tw:text-xl tw:font-semibold {{@class:title}}">'
					. '{{#if link.url}}<a class="tw:text-inherit tw:no-underline" href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ title }}</a>{{else}}{{ title }}{{/if}}</{{ title_tag }}>'
					. '{{#if description}}<p class="tw:m-0 tw:leading-relaxed {{@class:description}}">{{ description }}</p>{{/if}}</div></div>';
	}
}
