<?php
/**
 * Testimonial slider widget.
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
 * Customer quotes with stars, photo, name and role, one large quote per view
 * or several cards.
 */
final class TestimonialSlider extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'testimonial-slider';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Testimonial slider', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'message-square-quote';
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
		return array( 'testimonials', 'reviews', 'quotes', 'slider', 'carousel' );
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
			->section( 'quotes', __( 'Testimonials', 'hosturia-builder' ) )
			->control(
				'quotes',
				'repeater',
				__( 'Testimonials', 'hosturia-builder' ),
				array(
					'max_items' => 20,
					'fields'    => array(
						array(
							'id'    => 'content',
							'type'  => 'textarea',
							'label' => __( 'Quote', 'hosturia-builder' ),
						),
						array(
							'id'      => 'stars',
							'type'    => 'toggle',
							'label'   => __( 'Show five stars', 'hosturia-builder' ),
							'default' => true,
						),
						array(
							'id'    => 'image',
							'type'  => 'image',
							'label' => __( 'Photo', 'hosturia-builder' ),
						),
						array(
							'id'    => 'name',
							'type'  => 'text',
							'label' => __( 'Name', 'hosturia-builder' ),
						),
						array(
							'id'    => 'role',
							'type'  => 'text',
							'label' => __( 'Role or company', 'hosturia-builder' ),
						),
					),
					'default'   => array(
						array(
							'content' => __( 'Working with this team was the best decision we made this year.', 'hosturia-builder' ),
							'stars'   => true,
							'name'    => __( 'Sara Ahmed', 'hosturia-builder' ),
							'role'    => __( 'Founder, Studio Nour', 'hosturia-builder' ),
						),
						array(
							'content' => __( 'Clear, fast and friendly. Everything was ready on time.', 'hosturia-builder' ),
							'stars'   => true,
							'name'    => __( 'Omar Khalid', 'hosturia-builder' ),
							'role'    => __( 'Manager, Atlas Trading', 'hosturia-builder' ),
						),
						array(
							'content' => __( 'They answered every question within minutes.', 'hosturia-builder' ),
							'stars'   => true,
							'name'    => __( 'Lina Haddad', 'hosturia-builder' ),
							'role'    => __( 'Owner, Bloom Shop', 'hosturia-builder' ),
						),
					),
				)
			);
		SliderParts::behavior(
			$c,
			array(
				'dots'     => true,
				'autoplay' => true,
				'interval' => '7000',
				'loop'     => true,
			)
		);

		$c->tab( 'style' )->section( 'layout', __( 'Layout', 'hosturia-builder' ) );
		SliderParts::layout(
			$c,
			array(
				'desktop' => '1',
				'tablet'  => '1',
				'mobile'  => '1',
			)
		);
		$c->control(
			'align',
			'select',
			__( 'Alignment', 'hosturia-builder' ),
			array(
				'default'   => 'center',
				'options'   => array(
					'start'  => __( 'Start', 'hosturia-builder' ),
					'center' => __( 'Center', 'hosturia-builder' ),
				),
				'class_map' => array(
					'start'  => 'text-start items-start',
					'center' => 'text-center items-center',
				),
				'target'    => 'card',
			)
		)
			->section( 'card', __( 'Card', 'hosturia-builder' ) )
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
				'quote_color',
				'color',
				__( 'Quote color', 'hosturia-builder' ),
				array(
					'default' => 'text',
					'classes' => 'text-{value}',
					'target'  => 'quote',
				)
			)
			->control(
				'role_color',
				'color',
				__( 'Role color', 'hosturia-builder' ),
				array(
					'default' => 'muted',
					'classes' => 'text-{value}',
					'target'  => 'role',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$quote = '{{#each quotes}}<figure class="tw:m-0 tw:flex tw:flex-col tw:gap-5 tw:rounded-2xl tw:p-8 tw:md:p-10 {{@class:card}}">'
			. '{{#if stars}}<span class="tw:hb-stars tw:text-xl tw:leading-none" aria-hidden="true">★★★★★</span>{{/if}}'
			. '<blockquote class="tw:m-0 tw:text-xl tw:leading-relaxed {{@class:quote}}"><p class="tw:m-0">{{ content }}</p></blockquote>'
			. '<figcaption class="tw:inline-flex tw:items-center tw:gap-3">{{#if image.url}}<span class="tw:block tw:size-12 tw:shrink-0 tw:overflow-hidden tw:rounded-full">{{ image | image:thumbnail }}</span>{{/if}}'
			. '<span class="tw:flex tw:flex-col tw:text-start"><span class="tw:font-semibold">{{ name }}</span>{{#if role}}<span class="tw:text-sm {{@class:role}}">{{ role }}</span>{{/if}}</span></figcaption>'
			. '</figure>{{/each}}';

		return SliderParts::markup( $quote, __( 'Testimonials', 'hosturia-builder' ), 'tw:py-2' );
	}
}
