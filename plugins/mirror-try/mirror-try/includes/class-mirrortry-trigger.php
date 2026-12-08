<?php
/**
 * The Try on button's markup: a span the widget fills in, carrying the product's data.
 *
 * @package MirrorTry
 */

defined( 'ABSPATH' ) || exit;

final class Mirrortry_Trigger {

	/**
	 * @param array $p product (string id), image (url), name, size ('md' on product pages, 'sm' on grids),
	 *                 variants (entries or null), selected (entry id or null), and optionally images (the product's
	 *                 photo urls, main first: the platform picks the clearest one of the garment).
	 */
	public static function html( array $p ) {
		$attrs = array(
			'data-mirrortry-trigger' => '',
			'data-mirrortry-wc'      => '1',
			'data-mirrortry-product' => (string) $p['product'],
			'data-mirrortry-image'   => (string) $p['image'],
			'data-mirrortry-name'    => (string) $p['name'],
			'data-mirrortry-size'    => 'md' === $p['size'] ? 'md' : 'sm',
		);
		if ( ! empty( $p['images'] ) && is_array( $p['images'] ) && count( $p['images'] ) > 1 ) {
			$attrs['data-mirrortry-images'] = implode( ' ', array_map( 'strval', array_slice( $p['images'], 0, 6 ) ) );
		}
		if ( is_array( $p['variants'] ) ) {
			$attrs['data-mirrortry-variants'] = wp_json_encode( $p['variants'] );
		}
		if ( null !== $p['selected'] ) {
			$attrs['data-mirrortry-selected'] = (string) $p['selected'];
		}
		$html = '<span class="mirrortry-trigger"';
		foreach ( $attrs as $k => $v ) {
			$html .= '' === $v && 'data-mirrortry-trigger' === $k ? ' ' . $k : ' ' . $k . '="' . esc_attr( $v ) . '"';
		}
		return $html . '></span>';
	}
}
