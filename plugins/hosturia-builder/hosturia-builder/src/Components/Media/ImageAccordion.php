<?php
/**
 * Image accordion widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Media;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Picture panels side by side; the one under the pointer or keyboard focus
 * widens and shows its text and link. CSS only; stacked on phones.
 */
final class ImageAccordion extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'image-accordion';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Image accordion', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'columns-4';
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
		return array( 'accordion', 'image', 'panels', 'gallery', 'expand' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-img-accordion' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'panels', __( 'Panels', 'hosturia-builder' ) )
			->control(
				'panels',
				'repeater',
				__( 'Panels', 'hosturia-builder' ),
				array(
					'max_items' => 8,
					'fields'    => array(
						array(
							'id'    => 'image',
							'type'  => 'image',
							'label' => __( 'Picture', 'hosturia-builder' ),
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
						array(
							'id'    => 'link',
							'type'  => 'link',
							'label' => __( 'Link', 'hosturia-builder' ),
						),
					),
					'default'   => array(
						array(
							'title' => __( 'Mountains', 'hosturia-builder' ),
							'text'  => __( 'Fresh air and wide views.', 'hosturia-builder' ),
						),
						array(
							'title' => __( 'Sea', 'hosturia-builder' ),
							'text'  => __( 'Warm water and calm beaches.', 'hosturia-builder' ),
						),
						array(
							'title' => __( 'City', 'hosturia-builder' ),
							'text'  => __( 'Food, music and history.', 'hosturia-builder' ),
						),
						array(
							'title' => __( 'Desert', 'hosturia-builder' ),
							'text'  => __( 'Golden dunes under the stars.', 'hosturia-builder' ),
						),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'layout', __( 'Layout', 'hosturia-builder' ) )
			->control(
				'height',
				'select',
				__( 'Height', 'hosturia-builder' ),
				array(
					'default' => '26rem',
					'options' => array(
						'20rem' => 'S',
						'26rem' => 'M',
						'34rem' => 'L',
					),
					'css_var' => '--hb-height',
				)
			)
			->control(
				'gap',
				'select',
				__( 'Gap', 'hosturia-builder' ),
				array(
					'default' => '0.75rem',
					'options' => array(
						'0'       => '0',
						'0.75rem' => 'M',
						'1.5rem'  => 'L',
					),
					'css_var' => '--hb-gap',
				)
			)
			->control(
				'radius',
				'select',
				__( 'Corner radius', 'hosturia-builder' ),
				array(
					'default' => '1rem',
					'options' => array(
						'0'      => __( 'None', 'hosturia-builder' ),
						'0.5rem' => 'S',
						'1rem'   => 'M',
						'2rem'   => 'L',
					),
					'css_var' => '--hb-radius',
				)
			)
			->control(
				'panel_color',
				'color',
				__( 'Panel color (without a picture)', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'bg-{value}',
					'target'  => 'panel',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$inside = '{{#if image.url}}<div data-media aria-hidden="true">{{ image | image:large }}</div>{{/if}}'
			. '<div data-content><strong class="tw:text-xl">{{ title }}</strong>{{#if text}}<div data-more><p class="tw:m-0 tw:opacity-90">{{ text }}</p></div>{{/if}}</div>';

		// A panel with a link is a link; without one it is a focusable box (keyboard users can open it too).
		return '<div {{@attrs}}>{{#each panels}}{{#if link.url}}<a class="{{@class:panel}}" href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener"{{/if}}>' . $inside . '</a>'
			. '{{else}}<div class="{{@class:panel}}" tabindex="0">' . $inside . '</div>{{/if}}{{/each}}</div>';
	}
}
