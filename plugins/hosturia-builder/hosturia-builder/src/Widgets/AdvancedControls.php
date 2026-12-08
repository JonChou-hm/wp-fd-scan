<?php
/**
 * The Advanced tab shared by every widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Adds spacing, size, background, border, shadow, position, motion effects,
 * responsive visibility, CSS id and classes to any widget.
 * Ids start with "_" so they never clash with a widget's own settings.
 */
final class AdvancedControls {

	/**
	 * Arguments of a responsive length control.
	 *
	 * @param string $classes Class pattern.
	 * @return array<string, mixed>
	 */
	private static function length( string $classes ): array {
		return array(
			'classes'    => $classes,
			'responsive' => true,
		);
	}

	/**
	 * Register the Advanced tab.
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	public static function register( ControlsBuilder $c ): void {
		$c->tab( 'advanced' )
			->section( 'layout', __( 'Layout', 'hosturia-builder' ) )
			->control(
				'_margin',
				'spacing',
				__( 'Margin', 'hosturia-builder' ),
				array(
					'property'   => 'm',
					'responsive' => true,
				)
			)
			->control(
				'_padding',
				'spacing',
				__( 'Padding', 'hosturia-builder' ),
				array(
					'property'   => 'p',
					'responsive' => true,
				)
			);

		$c->section( 'size', __( 'Size', 'hosturia-builder' ) )
			->control( '_width', 'length', __( 'Width', 'hosturia-builder' ), self::length( 'w-[{value}]' ) )
			->control( '_max_width', 'length', __( 'Max width', 'hosturia-builder' ), self::length( 'max-w-[{value}]' ) )
			->control( '_min_height', 'length', __( 'Min height', 'hosturia-builder' ), self::length( 'min-h-[{value}]' ) );

		$c->section( 'background', __( 'Background', 'hosturia-builder' ) )
			->control( '_background', 'background', __( 'Background', 'hosturia-builder' ), array( 'hover' => true ) );

		$c->section( 'border', __( 'Border', 'hosturia-builder' ) )
			->control(
				'_border',
				'border',
				__( 'Border', 'hosturia-builder' ),
				array(
					'responsive' => true,
					'hover'      => true,
				)
			)
			->control( '_shadow', 'shadow', __( 'Box shadow', 'hosturia-builder' ), array( 'hover' => true ) );

		$c->section( 'position', __( 'Position', 'hosturia-builder' ) )
			->control(
				'_position',
				'select',
				__( 'Position', 'hosturia-builder' ),
				array(
					'options'    => array(
						'relative' => __( 'Relative', 'hosturia-builder' ),
						'absolute' => __( 'Absolute', 'hosturia-builder' ),
						'fixed'    => __( 'Fixed', 'hosturia-builder' ),
						'sticky'   => __( 'Sticky', 'hosturia-builder' ),
					),
					'classes'    => '{value}',
					'responsive' => true,
				)
			)
			->control( '_top', 'length', __( 'Top', 'hosturia-builder' ), self::length( 'top-[{value}]' ) )
			->control( '_start', 'length', __( 'Start', 'hosturia-builder' ), self::length( 'start-[{value}]' ) )
			->control( '_end', 'length', __( 'End', 'hosturia-builder' ), self::length( 'end-[{value}]' ) )
			->control( '_bottom', 'length', __( 'Bottom', 'hosturia-builder' ), self::length( 'bottom-[{value}]' ) )
			->control(
				'_z',
				'select',
				__( 'Stack order (z-index)', 'hosturia-builder' ),
				array(
					'options' => array_combine( array( '0', '10', '20', '30', '40', '50' ), array( '0', '10', '20', '30', '40', '50' ) ),
					'classes' => 'z-{value}',
				)
			);

		$c->section( 'motion', __( 'Motion effects', 'hosturia-builder' ) )
			->control(
				'_animation',
				'select',
				__( 'Entrance animation', 'hosturia-builder' ),
				array(
					'options' => array(
						'fade'        => __( 'Fade in', 'hosturia-builder' ),
						'fade-up'     => __( 'Fade in up', 'hosturia-builder' ),
						'fade-down'   => __( 'Fade in down', 'hosturia-builder' ),
						'slide-start' => __( 'Slide in from the start', 'hosturia-builder' ),
						'slide-end'   => __( 'Slide in from the end', 'hosturia-builder' ),
						'zoom-in'     => __( 'Zoom in', 'hosturia-builder' ),
					),
					'classes' => 'hb-anim-{value}',
				)
			)
			->control(
				'_animation_speed',
				'select',
				__( 'Animation length', 'hosturia-builder' ),
				array(
					'options'   => array(
						'fast'   => __( 'Fast', 'hosturia-builder' ),
						'normal' => __( 'Normal', 'hosturia-builder' ),
						'slow'   => __( 'Slow', 'hosturia-builder' ),
					),
					'class_map' => array(
						'fast'   => '[--hb-range:entry_0%_entry_30%]',
						'normal' => '[--hb-range:entry_0%_entry_60%]',
						'slow'   => '[--hb-range:entry_0%_cover_50%]',
					),
				)
			)
			->control(
				'_transition',
				'select',
				__( 'Hover transition', 'hosturia-builder' ),
				array(
					'options'   => array(
						'fast'   => __( 'Fast', 'hosturia-builder' ),
						'normal' => __( 'Normal', 'hosturia-builder' ),
						'slow'   => __( 'Slow', 'hosturia-builder' ),
					),
					'class_map' => array(
						'fast'   => 'transition-all duration-150',
						'normal' => 'transition-all duration-300',
						'slow'   => 'transition-all duration-700',
					),
				)
			);

		$c->section( 'visibility', __( 'Responsive visibility', 'hosturia-builder' ) )
			// Important (!): a page loads several designs' CSS in turn, and another design's
			// display utility (flex, grid) must never show an element hidden on this device.
			->control( '_hide_desktop', 'toggle', __( 'Hide on desktop', 'hosturia-builder' ), array( 'classes' => 'lg:hidden!' ) )
			->control( '_hide_tablet', 'toggle', __( 'Hide on tablet', 'hosturia-builder' ), array( 'classes' => 'md:max-lg:hidden!' ) )
			->control( '_hide_mobile', 'toggle', __( 'Hide on mobile', 'hosturia-builder' ), array( 'classes' => 'max-md:hidden!' ) );

		// Checked when the page is shown (Renderer::visible), not with CSS.
		$c->section( 'conditions', __( 'Display conditions', 'hosturia-builder' ) )
			->control(
				'_condition',
				'select',
				__( 'Show this element', 'hosturia-builder' ),
				array(
					'default' => '',
					'options' => array(
						''           => __( 'Always', 'hosturia-builder' ),
						'has_value'  => __( 'Only if the field below has a value', 'hosturia-builder' ),
						'empty'      => __( 'Only if the field below is empty', 'hosturia-builder' ),
						'logged_in'  => __( 'Only to logged-in visitors', 'hosturia-builder' ),
						'logged_out' => __( 'Only to logged-out visitors', 'hosturia-builder' ),
					),
				)
			)
			->control(
				'_condition_value',
				'text',
				__( 'Field to check', 'hosturia-builder' ),
				array(
					'dynamic' => true,
					'help'    => __( 'Use the dynamic tag button to choose the field, for example a custom field.', 'hosturia-builder' ),
				)
			);

		$c->section( 'attributes', __( 'Attributes', 'hosturia-builder' ) )
			->control( '_css_id', 'css_id', __( 'CSS ID', 'hosturia-builder' ) )
			->control(
				'_tw_classes',
				'classes',
				__( 'Tailwind classes', 'hosturia-builder' ),
				array(
					'prefix'      => true,
					'placeholder' => 'rounded-xl shadow-lg md:p-8',
					'help'        => __( 'Only the built-in utility classes apply on your site, with screen size, hover and dark variants. Other classes are ignored.', 'hosturia-builder' ),
				)
			)
			->control(
				'_css_classes',
				'classes',
				__( 'CSS classes', 'hosturia-builder' ),
				array(
					'prefix'      => false,
					'placeholder' => 'my-class',
				)
			);
	}
}
