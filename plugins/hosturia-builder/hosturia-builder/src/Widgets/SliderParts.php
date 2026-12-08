<?php
/**
 * Shared parts of the slider widgets.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * One slider for every slider widget (Carousel, Image carousel, Hero slider,
 * Content slider, Testimonial slider): a native scroll-snap track that works
 * without JavaScript, plus arrows, dots, autoplay, loop and fade added by
 * assets/src/frontend/slider.js (about 2 KB, only on pages with a slider).
 * Settings travel in data- attributes; the controls stay hidden until the
 * script runs, so a page without it still swipes normally.
 */
final class SliderParts {

	// Script that adds arrows, dots and autoplay.
	public const SCRIPT = 'slider';

	/**
	 * The "Slider" section of the Content tab: arrows, dots, autoplay, loop.
	 *
	 * @param ControlsBuilder      $c        Controls builder (on the content tab).
	 * @param array<string, mixed> $defaults Defaults to change (arrows, dots, autoplay, interval, loop).
	 */
	public static function behavior( ControlsBuilder $c, array $defaults = array() ): void {
		$defaults += array(
			'arrows'   => true,
			'dots'     => false,
			'autoplay' => false,
			'interval' => '5000',
			'loop'     => false,
		);

		$c->section( 'slider', __( 'Slider', 'hosturia-builder' ) )
			->control( 'arrows', 'toggle', __( 'Arrows', 'hosturia-builder' ), array( 'default' => $defaults['arrows'] ) )
			->control( 'dots', 'toggle', __( 'Dots', 'hosturia-builder' ), array( 'default' => $defaults['dots'] ) )
			->control( 'autoplay', 'toggle', __( 'Play automatically', 'hosturia-builder' ), array( 'default' => $defaults['autoplay'] ) )
			->control(
				'interval',
				'select',
				__( 'Time per slide', 'hosturia-builder' ),
				array(
					'default' => $defaults['interval'],
					'options' => array(
						'3000'  => __( '3 seconds', 'hosturia-builder' ),
						'5000'  => __( '5 seconds', 'hosturia-builder' ),
						'7000'  => __( '7 seconds', 'hosturia-builder' ),
						'10000' => __( '10 seconds', 'hosturia-builder' ),
					),
				)
			)
			->control( 'loop', 'toggle', __( 'Loop (back to the first slide)', 'hosturia-builder' ), array( 'default' => $defaults['loop'] ) );
	}

	/**
	 * Slides per view and gap (Style tab, "Layout" section already open).
	 *
	 * @param ControlsBuilder       $c        Controls builder.
	 * @param array<string, string> $per_view Default slides per view (desktop, tablet, mobile).
	 */
	public static function layout( ControlsBuilder $c, array $per_view = array(
		'desktop' => '3',
		'tablet'  => '2',
		'mobile'  => '1',
	) ): void {
		$c->control(
			'per_view',
			'select',
			__( 'Slides per view', 'hosturia-builder' ),
			array(
				'default'    => $per_view,
				'options'    => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
				'css_var'    => '--hb-per-view',
				'responsive' => true,
			)
		)
			->control(
				'gap',
				'select',
				__( 'Gap', 'hosturia-builder' ),
				array(
					'default' => '1rem',
					'options' => array(
						'0'      => '0',
						'0.5rem' => 'S',
						'1rem'   => 'M',
						'2rem'   => 'L',
					),
					'css_var' => '--hb-gap',
				)
			);
	}

	/**
	 * Center the active slide and show part of the next ones (Style tab).
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	public static function peek( ControlsBuilder $c ): void {
		$c->control( 'center', 'toggle', __( 'Center the current slide', 'hosturia-builder' ) )
			->control(
				'peek',
				'select',
				__( 'Show part of the next slides', 'hosturia-builder' ),
				array(
					'default' => '0',
					'options' => array(
						'0'   => __( 'No', 'hosturia-builder' ),
						'6%'  => __( 'A little', 'hosturia-builder' ),
						'12%' => __( 'More', 'hosturia-builder' ),
					),
					'css_var' => '--hb-peek',
				)
			);
	}

	/**
	 * The slider markup around the slides.
	 *
	 * @param string $slides Template of the slides (each one direct child of the track).
	 * @param string $label  Accessible name of the slider (already translated).
	 * @param string $track  Extra classes of the track.
	 */
	public static function markup( string $slides, string $label, string $track = '' ): string {
		return '<div {{@attrs}} data-hb-slider data-autoplay="{{ autoplay | attr }}" data-interval="{{ interval | attr }}" data-loop="{{ loop | attr }}" data-effect="{{ effect | attr }}" data-center="{{ center | attr }}"'
			. ' role="region" aria-roledescription="' . esc_attr__( 'carousel', 'hosturia-builder' ) . '" aria-label="' . esc_attr( $label ) . '">'
			. '<div class="tw:hb-carousel ' . esc_attr( $track ) . ' {{@class:track}}" data-hb-track tabindex="0">' . $slides . '</div>'
			. '{{#if arrows}}<button type="button" class="tw:hb-slider-arrow" data-hb-prev hidden aria-label="' . esc_attr__( 'Previous slide', 'hosturia-builder' ) . '"><span aria-hidden="true">‹</span></button>'
			. '<button type="button" class="tw:hb-slider-arrow" data-hb-next hidden aria-label="' . esc_attr__( 'Next slide', 'hosturia-builder' ) . '"><span aria-hidden="true">›</span></button>{{/if}}'
			/* translators: %d: slide number. */
			. '{{#if dots}}<div class="tw:hb-slider-dots" data-hb-dots data-label="' . esc_attr__( 'Go to slide %d', 'hosturia-builder' ) . '" hidden></div>{{/if}}'
			. '{{#if autoplay}}<button type="button" class="tw:hb-slider-play" data-hb-play hidden data-pause="' . esc_attr__( 'Pause the slider', 'hosturia-builder' ) . '" data-play="' . esc_attr__( 'Play the slider', 'hosturia-builder' ) . '" aria-label="' . esc_attr__( 'Pause the slider', 'hosturia-builder' ) . '"><span aria-hidden="true"></span></button>{{/if}}'
			. '</div>';
	}
}
