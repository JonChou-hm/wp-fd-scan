<?php
/**
 * Wraps a unit's controlled ad markup with presentation (label, alignment,
 * spacing and device-visibility classes). Device visibility is handled with
 * CSS classes so it stays compatible with full-page caching.
 *
 * @package TruceLabelAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TLAds_Render {

	/**
	 * Render a unit wrapped for display (used for in-page placements).
	 *
	 * @param array $u       Unit.
	 * @param array $context Optional. 'force' => true to ignore enabled flag.
	 * @return string
	 */
	public static function render( array $u, array $context = array() ) {
		if ( empty( $u['enabled'] ) && empty( $context['force'] ) ) {
			return '';
		}

		$inner = TLAds_Networks::render_inner( $u );
		if ( '' === $inner ) {
			return '';
		}

		$classes = array( 'tlads-unit', 'tlads-align-' . $u['align'] );
		if ( empty( $u['show_desktop'] ) ) {
			$classes[] = 'tlads-hide-desktop';
		}
		if ( empty( $u['show_tablet'] ) ) {
			$classes[] = 'tlads-hide-tablet';
		}
		if ( empty( $u['show_mobile'] ) ) {
			$classes[] = 'tlads-hide-mobile';
		}

		$margin = (int) $u['margin'];
		$style  = 'margin-top:' . $margin . 'px;margin-bottom:' . $margin . 'px;';

		$label_text = '' !== $u['label'] ? $u['label'] : (string) TLAds_Settings::global_get( 'default_label', '' );
		$label      = '';
		if ( '' !== $label_text ) {
			$label = '<span class="tlads-label">' . esc_html( $label_text ) . '</span>';
		}

		$html = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" style="' . esc_attr( $style ) . '" data-tlads="' . (int) $u['id'] . '">'
			. $label
			. '<div class="tlads-ad">' . $inner . '</div>'
			. '</div>';

		/**
		 * Filter the rendered ad unit markup.
		 *
		 * @param string $html The wrapper + ad markup.
		 * @param array  $u    The unit.
		 */
		return apply_filters( 'tlads_render_unit', $html, $u );
	}

	/**
	 * Render raw markup for head placements (e.g. AdSense Auto Ads). No wrapper.
	 *
	 * @param array $u Unit.
	 * @return string
	 */
	public static function render_raw( array $u ) {
		if ( empty( $u['enabled'] ) ) {
			return '';
		}
		return TLAds_Networks::render_inner( $u );
	}
}
