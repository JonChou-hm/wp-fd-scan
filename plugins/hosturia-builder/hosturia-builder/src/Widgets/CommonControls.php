<?php
/**
 * Style controls shared by many widgets.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the same alignment, text and icon controls to any widget, so every
 * widget offers them with the same labels and output.
 */
final class CommonControls {

	/**
	 * Responsive text alignment of the root (or a target).
	 *
	 * @param ControlsBuilder $c       Builder (inside a section).
	 * @param string          $initial Desktop default.
	 * @param string          $target  Inner element, or '' for the root.
	 */
	public static function alignment( ControlsBuilder $c, string $initial = 'start', string $target = '' ): void {
		$c->control(
			'align',
			'select',
			__( 'Alignment', 'hosturia-builder' ),
			array(
				'default'    => array( 'desktop' => $initial ),
				'options'    => array(
					'start'  => __( 'Start', 'hosturia-builder' ),
					'center' => __( 'Center', 'hosturia-builder' ),
					'end'    => __( 'End', 'hosturia-builder' ),
				),
				'classes'    => 'text-{value}',
				'responsive' => true,
			) + ( '' === $target ? array() : array( 'target' => $target ) )
		);
	}

	/**
	 * Color plus typography for one text part (title, description, price, ...).
	 *
	 * @param ControlsBuilder $c       Builder (inside a section).
	 * @param string          $part    Part id, also the target name.
	 * @param string          $label   Part label.
	 * @param string          $initial Default color token, or ''.
	 */
	public static function text( ControlsBuilder $c, string $part, string $label, string $initial = '' ): void {
		$c->control(
			$part . '_color',
			'color',
			/* translators: %s: part of a widget, for example "Title". */
			sprintf( __( '%s color', 'hosturia-builder' ), $label ),
			array(
				'default' => '' === $initial ? null : $initial,
				'classes' => 'text-{value}',
				'target'  => $part,
			)
		)->control(
			$part . '_typography',
			'typography',
			/* translators: %s: part of a widget, for example "Title". */
			sprintf( __( '%s typography', 'hosturia-builder' ), $label ),
			array(
				'responsive' => true,
				'target'     => $part,
			)
		);
	}

	/**
	 * Icon size and color (with hover).
	 *
	 * @param ControlsBuilder $c       Builder (inside a section).
	 * @param string          $size    Default size key.
	 * @param string          $color   Default color token.
	 * @param string          $target  Target name of the icon element.
	 */
	public static function icon( ControlsBuilder $c, string $size = 'lg', string $color = 'primary', string $target = 'icon' ): void {
		$c->control(
			'icon_size',
			'select',
			__( 'Icon size', 'hosturia-builder' ),
			array(
				'default'    => array( 'desktop' => $size ),
				'options'    => self::icon_sizes(),
				'class_map'  => array(
					'sm'  => 'text-xl',
					'md'  => 'text-3xl',
					'lg'  => 'text-5xl',
					'xl'  => 'text-6xl',
					'2xl' => 'text-8xl',
				),
				'responsive' => true,
				'target'     => $target,
			)
		)->control(
			'icon_color',
			'color',
			__( 'Icon color', 'hosturia-builder' ),
			array(
				'default' => $color,
				'classes' => 'text-{value}',
				'target'  => $target,
				'hover'   => true,
			)
		);
	}

	/**
	 * Icon size labels.
	 *
	 * @return array<string, string>
	 */
	public static function icon_sizes(): array {
		return array(
			'sm'  => 'S',
			'md'  => 'M',
			'lg'  => 'L',
			'xl'  => 'XL',
			'2xl' => 'XXL',
		);
	}

	/**
	 * Title tag choice (h2-h6, p, div) for SEO-correct heading order.
	 *
	 * @param ControlsBuilder $c       Builder (inside a section).
	 * @param string          $initial Default tag.
	 */
	public static function title_tag( ControlsBuilder $c, string $initial = 'h3' ): void {
		$c->control(
			'title_tag',
			'select',
			__( 'Title HTML tag', 'hosturia-builder' ),
			array(
				'default' => $initial,
				'options' => array(
					'h2'  => 'H2',
					'h3'  => 'H3',
					'h4'  => 'H4',
					'h5'  => 'H5',
					'h6'  => 'H6',
					'p'   => 'p',
					'div' => 'div',
				),
			)
		);
	}
}
