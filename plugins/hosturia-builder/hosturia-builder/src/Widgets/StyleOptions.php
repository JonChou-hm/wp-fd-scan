<?php
/**
 * Option lists shared by many widgets.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Widgets;

use Hosturia\Builder\Core\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps style choices in one place so every widget offers the same scale.
 * Option keys are the Tailwind value inserted into the control's class pattern.
 */
final class StyleOptions {

	/**
	 * Font sizes for "text-{value}".
	 *
	 * @return array<string, string>
	 */
	public static function font_sizes(): array {
		return array(
			'xs'   => 'XS',
			'sm'   => 'S',
			'base' => 'M',
			'lg'   => 'L',
			'xl'   => 'XL',
			'2xl'  => '2XL',
			'3xl'  => '3XL',
			'4xl'  => '4XL',
			'5xl'  => '5XL',
			'6xl'  => '6XL',
			'7xl'  => '7XL',
		);
	}

	/**
	 * Font weights for "font-{value}".
	 *
	 * @return array<string, string>
	 */
	public static function font_weights(): array {
		return array(
			'light'     => __( 'Light', 'hosturia-builder' ),
			'normal'    => __( 'Normal', 'hosturia-builder' ),
			'medium'    => __( 'Medium', 'hosturia-builder' ),
			'semibold'  => __( 'Semi bold', 'hosturia-builder' ),
			'bold'      => __( 'Bold', 'hosturia-builder' ),
			'extrabold' => __( 'Extra bold', 'hosturia-builder' ),
		);
	}

	/**
	 * Text alignment for "text-{value}" (logical, so it flips in RTL).
	 *
	 * @return array<string, string>
	 */
	public static function text_align(): array {
		return array(
			'start'   => __( 'Start', 'hosturia-builder' ),
			'center'  => __( 'Center', 'hosturia-builder' ),
			'end'     => __( 'End', 'hosturia-builder' ),
			'justify' => __( 'Justify', 'hosturia-builder' ),
		);
	}

	/**
	 * Line heights for "leading-{value}".
	 *
	 * @return array<string, string>
	 */
	public static function line_heights(): array {
		return array(
			'none'    => __( 'None', 'hosturia-builder' ),
			'tight'   => __( 'Tight', 'hosturia-builder' ),
			'snug'    => __( 'Snug', 'hosturia-builder' ),
			'normal'  => __( 'Normal', 'hosturia-builder' ),
			'relaxed' => __( 'Relaxed', 'hosturia-builder' ),
			'loose'   => __( 'Loose', 'hosturia-builder' ),
		);
	}

	/**
	 * Border radius for "rounded-{value}".
	 *
	 * @return array<string, string>
	 */
	public static function radius(): array {
		return array(
			'none' => __( 'None', 'hosturia-builder' ),
			'sm'   => 'S',
			'md'   => 'M',
			'lg'   => 'L',
			'xl'   => 'XL',
			'2xl'  => '2XL',
			'3xl'  => '3XL',
			'full' => __( 'Full', 'hosturia-builder' ),
		);
	}

	/**
	 * Shadows for "shadow-{value}".
	 *
	 * @return array<string, string>
	 */
	public static function shadows(): array {
		return array(
			'none' => __( 'None', 'hosturia-builder' ),
			'sm'   => 'S',
			'md'   => 'M',
			'lg'   => 'L',
			'xl'   => 'XL',
			'2xl'  => '2XL',
		);
	}

	/**
	 * The spacing scale as options (for gap and padding selects).
	 *
	 * @return array<string, string>
	 */
	public static function spacing(): array {
		$scale = (array) Config::get( 'spacing' );

		return array_combine( $scale, $scale );
	}
}
