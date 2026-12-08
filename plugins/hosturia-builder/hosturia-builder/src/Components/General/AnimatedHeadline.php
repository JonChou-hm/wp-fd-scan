<?php
/**
 * Animated headline widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A heading with rotating words (fade, slide or typing) or with one word
 * highlighted by a hand-drawn shape (underline, circle, strike, marker).
 * Screen readers read the whole sentence; nothing moves with reduced motion.
 */
final class AnimatedHeadline extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'animated-headline';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Animated headline', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'type';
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
		return array( 'headline', 'heading', 'animated', 'typing', 'rotating', 'highlight' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-headline', 'tw:m-0', 'tw:text-4xl', 'tw:font-bold', 'tw:leading-tight', 'tw:md:text-5xl' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'headline';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'text', __( 'Text', 'hosturia-builder' ) )
			->control(
				'mode',
				'select',
				__( 'Style', 'hosturia-builder' ),
				array(
					'default' => 'rotate',
					'options' => array(
						'rotate'    => __( 'Rotating words', 'hosturia-builder' ),
						'highlight' => __( 'Highlighted word', 'hosturia-builder' ),
					),
				)
			)
			->control( 'before', 'text', __( 'Text before', 'hosturia-builder' ), array( 'default' => __( 'We build websites that are', 'hosturia-builder' ) ) )
			->control(
				'words',
				'repeater',
				__( 'Rotating words', 'hosturia-builder' ),
				array(
					'max_items' => 6,
					'fields'    => array(
						array(
							'id'    => 'text',
							'type'  => 'text',
							'label' => __( 'Word', 'hosturia-builder' ),
						),
					),
					'default'   => array(
						array( 'text' => __( 'fast', 'hosturia-builder' ) ),
						array( 'text' => __( 'secure', 'hosturia-builder' ) ),
						array( 'text' => __( 'beautiful', 'hosturia-builder' ) ),
					),
				)
			)
			->control( 'highlight', 'text', __( 'Highlighted word', 'hosturia-builder' ), array( 'default' => __( 'fast', 'hosturia-builder' ) ) )
			->control( 'after', 'text', __( 'Text after', 'hosturia-builder' ) )
			->control(
				'tag',
				'select',
				__( 'HTML tag', 'hosturia-builder' ),
				array(
					'default' => 'h2',
					'options' => array(
						'h1' => 'H1',
						'h2' => 'H2',
						'h3' => 'H3',
						'p'  => 'p',
					),
				)
			)
			->section( 'animation', __( 'Animation', 'hosturia-builder' ) )
			->control(
				'effect',
				'select',
				__( 'Word change', 'hosturia-builder' ),
				array(
					'default' => 'slide',
					'options' => array(
						'fade'   => __( 'Fade', 'hosturia-builder' ),
						'slide'  => __( 'Slide up', 'hosturia-builder' ),
						'typing' => __( 'Typing', 'hosturia-builder' ),
					),
				)
			)
			->control(
				'interval',
				'select',
				__( 'Time per word', 'hosturia-builder' ),
				array(
					'default' => '2500',
					'options' => array(
						'1500' => __( 'Short', 'hosturia-builder' ),
						'2500' => __( 'Normal', 'hosturia-builder' ),
						'4000' => __( 'Long', 'hosturia-builder' ),
					),
				)
			)
			->control(
				'shape',
				'select',
				__( 'Highlight shape', 'hosturia-builder' ),
				array(
					'default' => 'underline',
					'options' => array(
						'underline' => __( 'Underline', 'hosturia-builder' ),
						'circle'    => __( 'Circle', 'hosturia-builder' ),
						'strike'    => __( 'Strike through', 'hosturia-builder' ),
						'marker'    => __( 'Marker', 'hosturia-builder' ),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'typography', __( 'Typography', 'hosturia-builder' ) )
			->control(
				'color',
				'color',
				__( 'Text color', 'hosturia-builder' ),
				array(
					'default' => 'text',
					'classes' => 'text-{value}',
				)
			)
			->control( 'typography', 'typography', __( 'Typography', 'hosturia-builder' ), array( 'responsive' => true ) )
			->control(
				'word_color',
				'color',
				__( 'Word color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'text-{value}',
					'target'  => 'word',
				)
			)
			->control(
				'mark_color',
				'color',
				__( 'Shape color', 'hosturia-builder' ),
				array(
					'default' => 'accent',
					'classes' => 'text-{value}',
					'target'  => 'mark',
				)
			)
			->control(
				'align',
				'select',
				__( 'Alignment', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => 'start' ),
					'options'    => array(
						'start'  => __( 'Start', 'hosturia-builder' ),
						'center' => __( 'Center', 'hosturia-builder' ),
						'end'    => __( 'End', 'hosturia-builder' ),
					),
					'classes'    => 'text-{value}',
					'responsive' => true,
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$paths = '<path data-path="underline" pathLength="1" d="M5 52 Q 55 40 100 50 T 195 46"/>'
			. '<path data-path="circle" pathLength="1" d="M104 6 C 34 4 4 20 6 33 C 8 50 62 57 112 55 C 170 53 197 41 194 26 C 191 11 150 3 86 9"/>'
			. '<path data-path="strike" pathLength="1" d="M4 33 Q 100 27 196 32"/>'
			. '<path data-path="marker" pathLength="1" d="M2 40 L 198 40"/>';

		return '<{{ tag }} {{@attrs}} data-hb-headline data-mode="{{ mode | attr }}" data-effect="{{ effect | attr }}" data-shape="{{ shape | attr }}" data-interval="{{ interval | attr }}">'
			. '{{#if before}}{{ before }} {{/if}}'
			. '<span class="tw:sr-only" data-sr>{{#each words}}{{ text }} {{/each}}</span>'
			. '<span data-words aria-hidden="true" class="{{@class:word}}">{{#each words}}<span>{{ text }}</span>{{/each}}</span>'
			. '<span data-highlight class="{{@class:word}}">{{ highlight }}<svg viewBox="0 0 200 60" preserveAspectRatio="none" aria-hidden="true" focusable="false" class="{{@class:mark}}">' . $paths . '</svg></span>'
			. '{{#if after}} {{ after }}{{/if}}'
			. '</{{ tag }}>';
	}
}
