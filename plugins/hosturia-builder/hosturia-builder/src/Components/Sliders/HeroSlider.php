<?php
/**
 * Hero slider widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Sliders;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\SliderParts;

defined( 'ABSPATH' ) || exit;

/**
 * Full-width slides with a background picture, an overlay, a title, a text
 * and two buttons. Slide or fade, autoplay with a pause button.
 */
final class HeroSlider extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'hero-slider';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Hero slider', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'gallery-horizontal-end';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'sliders';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'slider', 'hero', 'banner', 'slideshow', 'header' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-slider', 'tw:hb-on-photo', 'tw:overflow-hidden' );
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
			->section( 'slides', __( 'Slides', 'hosturia-builder' ) )
			->control(
				'slides',
				'repeater',
				__( 'Slides', 'hosturia-builder' ),
				array(
					'max_items' => 10,
					'fields'    => array(
						array(
							'id'    => 'image',
							'type'  => 'image',
							'label' => __( 'Background picture', 'hosturia-builder' ),
						),
						array(
							'id'    => 'eyebrow',
							'type'  => 'text',
							'label' => __( 'Small text above the title', 'hosturia-builder' ),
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
							'id'    => 'button_text',
							'type'  => 'text',
							'label' => __( 'Button text', 'hosturia-builder' ),
						),
						array(
							'id'    => 'link',
							'type'  => 'link',
							'label' => __( 'Button link', 'hosturia-builder' ),
						),
						array(
							'id'    => 'button2_text',
							'type'  => 'text',
							'label' => __( 'Second button text', 'hosturia-builder' ),
						),
						array(
							'id'    => 'link2',
							'type'  => 'link',
							'label' => __( 'Second button link', 'hosturia-builder' ),
						),
					),
					'default'   => array(
						array(
							'eyebrow'      => __( 'Welcome', 'hosturia-builder' ),
							'title'        => __( 'A bold first impression', 'hosturia-builder' ),
							'text'         => __( 'Tell visitors what you offer in one clear sentence.', 'hosturia-builder' ),
							'button_text'  => __( 'Get started', 'hosturia-builder' ),
							'link'         => array( 'url' => '#' ),
							'button2_text' => __( 'Learn more', 'hosturia-builder' ),
							'link2'        => array( 'url' => '#' ),
						),
						array(
							'eyebrow'     => __( 'New', 'hosturia-builder' ),
							'title'       => __( 'Every slide tells a story', 'hosturia-builder' ),
							'text'        => __( 'Add a picture, a short text and a button to each slide.', 'hosturia-builder' ),
							'button_text' => __( 'See more', 'hosturia-builder' ),
							'link'        => array( 'url' => '#' ),
						),
					),
				)
			)
			->control(
				'title_tag',
				'select',
				__( 'Title tag', 'hosturia-builder' ),
				array(
					'default' => 'h2',
					'options' => array(
						'h1' => 'H1',
						'h2' => 'H2',
						'h3' => 'H3',
					),
				)
			);
		SliderParts::behavior(
			$c,
			array(
				'dots'     => true,
				'autoplay' => true,
				'loop'     => true,
			)
		);
		$c->control(
			'effect',
			'select',
			__( 'Change of slide', 'hosturia-builder' ),
			array(
				'default' => 'fade',
				'options' => array(
					'fade'  => __( 'Fade', 'hosturia-builder' ),
					'slide' => __( 'Slide', 'hosturia-builder' ),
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
					'default'    => array( 'desktop' => '70vh' ),
					'options'    => array(
						'28rem' => __( 'Medium', 'hosturia-builder' ),
						'60vh'  => __( '60% of the screen', 'hosturia-builder' ),
						'70vh'  => __( '70% of the screen', 'hosturia-builder' ),
						'100vh' => __( 'Full screen', 'hosturia-builder' ),
					),
					'classes'    => 'min-h-[{value}]',
					'target'     => 'slide',
					'responsive' => true,
				)
			)
			->control(
				'align',
				'select',
				__( 'Content alignment', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => 'center' ),
					'options'    => array(
						'start'  => __( 'Start', 'hosturia-builder' ),
						'center' => __( 'Center', 'hosturia-builder' ),
						'end'    => __( 'End', 'hosturia-builder' ),
					),
					'class_map'  => array(
						'start'  => 'text-start items-start',
						'center' => 'text-center items-center',
						'end'    => 'text-end items-end',
					),
					'target'     => 'content',
					'responsive' => true,
				)
			)
			->section( 'colors', __( 'Colors', 'hosturia-builder' ) )
			->control(
				'text_color',
				'color',
				__( 'Text color', 'hosturia-builder' ),
				array(
					'default' => 'background',
					'classes' => 'text-{value}',
					'target'  => 'content',
				)
			)
			->control(
				'overlay_color',
				'color',
				__( 'Overlay color', 'hosturia-builder' ),
				array(
					'default' => 'text',
					'classes' => 'bg-{value}',
					'target'  => 'overlay',
				)
			)
			->control(
				'overlay_opacity',
				'select',
				__( 'Overlay strength', 'hosturia-builder' ),
				array(
					'default' => '50',
					'options' => array(
						'0'  => __( 'None', 'hosturia-builder' ),
						'30' => __( 'Light', 'hosturia-builder' ),
						'50' => __( 'Medium', 'hosturia-builder' ),
						'70' => __( 'Strong', 'hosturia-builder' ),
					),
					'classes' => 'opacity-{value}',
					'target'  => 'overlay',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$slide = '{{#each slides}}<div class="tw:relative tw:grid tw:overflow-hidden {{@class:slide}}">'
			. '{{#if image.url}}<div class="tw:absolute tw:inset-0" aria-hidden="true">{{ image | image:full }}</div>{{/if}}'
			. '<div class="tw:absolute tw:inset-0 {{@class:overlay}}" aria-hidden="true"></div>'
			. '<div class="tw:relative tw:mx-auto tw:flex tw:w-full tw:max-w-5xl tw:flex-col tw:justify-center tw:gap-4 tw:px-6 tw:py-20 {{@class:content}}">'
			. '{{#if eyebrow}}<p class="tw:m-0 tw:text-sm tw:font-semibold tw:uppercase tw:tracking-wider tw:opacity-90">{{ eyebrow }}</p>{{/if}}'
			. '<{{ title_tag }} class="tw:m-0 tw:text-4xl tw:font-bold tw:leading-tight tw:md:text-6xl">{{ title }}</{{ title_tag }}>'
			. '{{#if text}}<p class="tw:m-0 tw:max-w-2xl tw:text-lg tw:opacity-90">{{ text }}</p>{{/if}}'
			. '<div class="tw:mt-2 tw:flex tw:flex-wrap tw:gap-3">'
			. '{{#if button_text}}<a class="tw:inline-flex tw:rounded-lg tw:bg-primary tw:px-6 tw:py-3 tw:font-semibold tw:text-background tw:no-underline" href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ button_text }}</a>{{/if}}'
			. '{{#if button2_text}}<a class="tw:inline-flex tw:rounded-lg tw:border-2 tw:border-current tw:px-6 tw:py-3 tw:font-semibold tw:text-inherit tw:no-underline" href="{{ link2.url | url }}"{{#if link2.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ button2_text }}</a>{{/if}}'
			. '</div></div></div>{{/each}}';

		return SliderParts::markup( $slide, __( 'Slides', 'hosturia-builder' ), 'tw:[--hb-per-view:1] tw:[--hb-gap:0px]' );
	}
}
