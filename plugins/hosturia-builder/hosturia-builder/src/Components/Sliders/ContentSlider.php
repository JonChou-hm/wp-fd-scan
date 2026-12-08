<?php
/**
 * Content slider widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Sliders;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\SliderParts;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * Cards (picture, title, text, link) in a slider, several per view, with an
 * optional centered card and a peek at the next ones.
 */
final class ContentSlider extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'content-slider';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Content slider', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'gallery-horizontal';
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
		return array( 'slider', 'carousel', 'cards', 'posts', 'services' );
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
			->section( 'cards', __( 'Cards', 'hosturia-builder' ) )
			->control(
				'cards',
				'repeater',
				__( 'Cards', 'hosturia-builder' ),
				array(
					'max_items' => 20,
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
							'id'    => 'button_text',
							'type'  => 'text',
							'label' => __( 'Link text', 'hosturia-builder' ),
						),
						array(
							'id'    => 'link',
							'type'  => 'link',
							'label' => __( 'Link', 'hosturia-builder' ),
						),
					),
					'default'   => array(
						array(
							'title'       => __( 'First card', 'hosturia-builder' ),
							'text'        => __( 'A short description of this card.', 'hosturia-builder' ),
							'button_text' => __( 'Read more', 'hosturia-builder' ),
							'link'        => array( 'url' => '#' ),
						),
						array(
							'title'       => __( 'Second card', 'hosturia-builder' ),
							'text'        => __( 'A short description of this card.', 'hosturia-builder' ),
							'button_text' => __( 'Read more', 'hosturia-builder' ),
							'link'        => array( 'url' => '#' ),
						),
						array(
							'title'       => __( 'Third card', 'hosturia-builder' ),
							'text'        => __( 'A short description of this card.', 'hosturia-builder' ),
							'button_text' => __( 'Read more', 'hosturia-builder' ),
							'link'        => array( 'url' => '#' ),
						),
						array(
							'title'       => __( 'Fourth card', 'hosturia-builder' ),
							'text'        => __( 'A short description of this card.', 'hosturia-builder' ),
							'button_text' => __( 'Read more', 'hosturia-builder' ),
							'link'        => array( 'url' => '#' ),
						),
					),
				)
			);
		SliderParts::behavior( $c, array( 'dots' => true ) );

		$c->tab( 'style' )->section( 'layout', __( 'Layout', 'hosturia-builder' ) );
		SliderParts::layout( $c );
		SliderParts::peek( $c );

		$c->section( 'card', __( 'Card', 'hosturia-builder' ) )
			->control(
				'card_color',
				'color',
				__( 'Card background', 'hosturia-builder' ),
				array(
					'default' => 'surface',
					'classes' => 'bg-{value}',
					'target'  => 'card',
				)
			)
			->control(
				'card_radius',
				'select',
				__( 'Corner radius', 'hosturia-builder' ),
				array(
					'default' => '2xl',
					'options' => StyleOptions::radius(),
					'classes' => 'rounded-{value}',
					'target'  => 'card',
				)
			)
			->control(
				'ratio',
				'select',
				__( 'Picture shape', 'hosturia-builder' ),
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
				'title_color',
				'color',
				__( 'Title color', 'hosturia-builder' ),
				array(
					'default' => 'text',
					'classes' => 'text-{value}',
					'target'  => 'title',
				)
			)
			->control(
				'text_color',
				'color',
				__( 'Text color', 'hosturia-builder' ),
				array(
					'default' => 'muted',
					'classes' => 'text-{value}',
					'target'  => 'text',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$card = '{{#each cards}}<article class="tw:flex tw:flex-col tw:overflow-hidden {{@class:card}}">'
			. '{{#if image.url}}<div class="tw:overflow-hidden {{@class:media}}">{{ image | image:large }}</div>{{/if}}'
			. '<div class="tw:flex tw:flex-1 tw:flex-col tw:gap-2 tw:p-6">'
			. '<h3 class="tw:m-0 tw:text-xl tw:font-semibold {{@class:title}}">{{ title }}</h3>'
			. '{{#if text}}<p class="tw:m-0 {{@class:text}}">{{ text }}</p>{{/if}}'
			. '{{#if button_text}}<a class="tw:mt-auto tw:pt-2 tw:font-semibold tw:text-primary tw:no-underline" href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ button_text }} <span aria-hidden="true" class="tw:inline-block tw:rtl:-scale-x-100">→</span></a>{{/if}}'
			. '</div></article>{{/each}}';

		return SliderParts::markup( $card, __( 'Cards', 'hosturia-builder' ), 'tw:py-2' );
	}
}
