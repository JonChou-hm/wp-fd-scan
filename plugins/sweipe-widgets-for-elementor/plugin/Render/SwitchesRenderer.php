<?php
/**
 * Switches renderer.
 *
 * Markup moved out of SwitchesWidget::render(). One difference in the contract: the
 * widget's markup embeds its instance id (the aria-labelledby pair for a group label,
 * and the localStorage key the front-end script uses when `remember` is on), so the
 * caller passes it — Elementor passes `$this->get_id()`, a block passes its client id.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Class SwitchesRenderer
 */
class SwitchesRenderer {

	/**
	 * Render the switch list.
	 *
	 * @param array<string,mixed>  $settings Widget settings or block attributes.
	 * @param array<string,string> $styles   Slot => inline declarations.
	 * @param string               $id       Instance id for the label pair / storage key.
	 * @return string
	 */
	public static function render( array $settings, array $styles = array(), string $id = '' ): string {
		$rows = is_array( $settings['switches'] ?? null ) ? $settings['switches'] : array();

		if ( empty( $rows ) ) {
			return '';
		}

		$remember = 'yes' === (string) ( $settings['remember'] ?? 'yes' );
		$store    = trim( (string) ( $settings['storage_key'] ?? '' ) );
		if ( '' === $store ) {
			$store = 'sweipe-switches-' . $id;
		}

		$group  = trim( (string) ( $settings['group_label'] ?? '' ) );
		$uid    = 'sweipe-switches-' . $id;
		$labels = '' !== $group ? ' aria-labelledby="' . esc_attr( $uid . '-label' ) . '"' : '';

		// The whole open tag goes through kses as before — a tag given to kses without its
		// closing `>` is not parsed as a tag at all and comes back as escaped text. The
		// inline tokens are spliced in after that, because kses drops a style attribute.
		$root = wp_kses_post(
			'<div data-sweipe-widget="switches" class="sweipe-switches"'
			. ( $remember ? ' data-switches-remember="' . esc_attr( $store ) . '"' : '' )
			. $labels
			. '>'
		);

		$root_style = (string) ( $styles[''] ?? '' );
		if ( '' !== $root_style && str_ends_with( $root, '>' ) ) {
			$root = substr( $root, 0, -1 ) . ' style="' . esc_attr( $root_style ) . '">';
		}

		$html = $root;

		if ( '' !== $group ) {
			$html .= '<p class="sweipe-switches__label" id="' . esc_attr( $uid . '-label' ) . '">' . esc_html( $group ) . '</p>';
		}

		$html .= '<div class="sweipe-switches__list" role="group">';

		foreach ( $rows as $row ) {
			$label = trim( (string) ( $row['switch_label'] ?? '' ) );
			if ( '' === $label ) {
				continue;
			}

			$meta     = trim( (string) ( $row['switch_meta'] ?? '' ) );
			$on       = 'yes' === (string) ( $row['switch_on'] ?? '' );
			$disabled = 'yes' === (string) ( $row['switch_disabled'] ?? '' );
			$key      = trim( (string) ( $row['switch_key'] ?? '' ) );
			if ( '' === $key ) {
				$key = $label;
			}

			$html .= '<button type="button" class="sweipe-switch' . ( $disabled ? ' is-disabled' : '' ) . '" role="switch" aria-checked="' . ( $on ? 'true' : 'false' ) . '" data-switch-key="' . esc_attr( $key ) . '"' . ( $disabled ? ' disabled aria-disabled="true"' : '' ) . '>';

			$html .= '<span class="sweipe-switch__text">';
			$html .= '<span class="sweipe-switch__label">' . esc_html( $label ) . '</span>';
			if ( '' !== $meta ) {
				$html .= '<span class="sweipe-switch__meta">' . esc_html( $meta ) . '</span>';
			}
			$html .= '</span>';

			$html .= '<span class="sweipe-switch__track" aria-hidden="true"><span class="sweipe-switch__knob"></span></span>';
			$html .= '</button>';
		}

		return $html . '</div></div>';
	}

	/**
	 * Inline custom properties for the block path.
	 *
	 * The property names are the ones switches.css reads. `row_padding` is a dimensions
	 * control feeding a two-value shorthand: TOP is the block step, RIGHT the inline one,
	 * which is how the default (`10px 14px`) is shaped.
	 *
	 * @param array<string,mixed> $settings Widget settings or block attributes.
	 * @return array<string,string> Slot => declarations.
	 */
	public static function inline_styles( array $settings ): array {
		$padding = is_array( $settings['row_padding'] ?? null ) ? $settings['row_padding'] : array();
		$pad     = trim( StyleHelper::length( $padding['top'] ?? null ) . ' ' . StyleHelper::length( $padding['right'] ?? null ) );

		$declarations = StyleHelper::declarations(
			array(
				'--sweipe-switch-gap'         => StyleHelper::length( $settings['row_gap'] ?? null ),
				'--sweipe-switch-track-w'     => StyleHelper::length( $settings['track_width'] ?? null ),
				'--sweipe-switch-track-h'     => StyleHelper::length( $settings['track_height'] ?? null ),
				'--sweipe-switch-row-pad'     => $pad,
				'--sweipe-switch-row-radius'  => StyleHelper::length( $settings['row_radius'] ?? null ),
				'--sweipe-switch-track-off'   => StyleHelper::color( $settings['track_off'] ?? '' ),
				'--sweipe-switch-track-on'    => StyleHelper::color( $settings['track_on'] ?? '' ),
				'--sweipe-switch-knob'        => StyleHelper::color( $settings['knob_color'] ?? '' ),
				'--sweipe-switch-row-bg'      => StyleHelper::color( $settings['row_background'] ?? '' ),
				'--sweipe-switch-color'       => StyleHelper::color( $settings['row_color'] ?? '' ),
				'--sweipe-switch-meta-color'  => StyleHelper::color( $settings['meta_color'] ?? '' ),
			)
		);

		return '' === $declarations ? array() : array( '' => $declarations );
	}
}
