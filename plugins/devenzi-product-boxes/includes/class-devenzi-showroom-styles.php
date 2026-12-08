<?php
/**
 * Saved button styles and looks, shared by all comparisons of the site.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Styles {

	const OPTION = 'devenzi_showroom_styles';
	const KINDS  = array( 'buttons', 'looks' );
	const MAX    = 24;

	/**
	 * Theme and custom palette colours, hex only, without near-white, at most 8.
	 *
	 * @return array [ [ 'name' => …, 'color' => '#rrggbb' ], … ]
	 */
	public static function theme_colours() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return array();
		}
		$palette = wp_get_global_settings( array( 'color', 'palette' ) );
		$out     = array();
		foreach ( array( 'theme', 'custom' ) as $origin ) {
			foreach ( isset( $palette[ $origin ] ) && is_array( $palette[ $origin ] ) ? $palette[ $origin ] : array() as $c ) {
				$hex = isset( $c['color'] ) ? strtolower( trim( (string) $c['color'] ) ) : '';
				if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $hex, $m ) ) {
					$hex = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
				}
				if ( ! preg_match( '/^#[0-9a-f]{6}$/', $hex ) || isset( $out[ $hex ] ) ) {
					continue;
				}
				list( $r, $g, $b ) = array_map( 'hexdec', str_split( substr( $hex, 1 ), 2 ) );
				if ( ( 0.2126 * $r + 0.7152 * $g + 0.0722 * $b ) / 255 > 0.92 ) {
					continue;
				}
				$out[ $hex ] = array(
					'name'  => sanitize_text_field( isset( $c['name'] ) ? (string) $c['name'] : $hex ),
					'color' => $hex,
				);
			}
		}
		return array_slice( array_values( $out ), 0, 8 );
	}

	public static function get() {
		$raw = get_option( self::OPTION, array() );
		$out = array();
		foreach ( self::KINDS as $kind ) {
			$out[ $kind ] = array();
			foreach ( isset( $raw[ $kind ] ) && is_array( $raw[ $kind ] ) ? $raw[ $kind ] : array() as $item ) {
				$clean = self::sanitize_item( $kind, $item );
				if ( $clean ) {
					$out[ $kind ][] = $clean;
				}
			}
		}
		return $out;
	}

	private static function sanitize_item( $kind, $item ) {
		if ( ! is_array( $item ) || empty( $item['id'] ) ) {
			return null;
		}
		$base = array(
			'id'   => preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $item['id'] ) ),
			'name' => sanitize_text_field( isset( $item['name'] ) ? $item['name'] : '' ),
		);
		if ( 'buttons' === $kind ) {
			$style = Devenzi_Showroom_Store::sanitize_button( isset( $item['style'] ) ? $item['style'] : array() );
			unset( $style['label'], $style['presetLabel'] );
			return $base + array( 'style' => $style );
		}
		$layout = Devenzi_Showroom_Store::sanitize_layout(
			array(
				'format'  => isset( $item['format'] ) ? $item['format'] : 'table',
				'style'   => isset( $item['style'] ) ? $item['style'] : array(),
				'options' => isset( $item['options'] ) ? $item['options'] : array(),
			)
		);
		// Content and compliance settings (disclosure, price date) stay with each comparison.
		unset( $layout['style']['button']['label'], $layout['style']['button']['presetLabel'], $layout['options']['disclosure'], $layout['options']['priceStamp'], $layout['options']['shopSource'], $layout['options']['shopCats'] );
		return $base + array(
			'format'  => $layout['format'],
			'style'   => $layout['style'],
			'options' => $layout['options'],
		);
	}

	/** Adds a style; $at restores a deleted one to its old position. */
	public static function add( $kind, $name, $data, $at = null ) {
		$all  = self::get();
		$item = self::sanitize_item( $kind, array_merge( is_array( $data ) ? $data : array(), array( 'id' => wp_generate_uuid4(), 'name' => $name ) ) );
		if ( ! $item ) {
			return new WP_Error( 'devenzi_showroom_style', __( 'This style could not be saved.', 'devenzi-product-boxes' ), array( 'status' => 400 ) );
		}
		if ( count( $all[ $kind ] ) >= self::MAX ) {
			return new WP_Error( 'devenzi_showroom_style', __( 'You can keep up to 24 styles of each kind. Delete one first.', 'devenzi-product-boxes' ), array( 'status' => 400 ) );
		}
		$at = null === $at ? count( $all[ $kind ] ) : max( 0, min( (int) $at, count( $all[ $kind ] ) ) );
		array_splice( $all[ $kind ], $at, 0, array( $item ) );
		update_option( self::OPTION, $all, false );
		return $item;
	}

	public static function remove( $kind, $id ) {
		$all          = self::get();
		$all[ $kind ] = array_values(
			array_filter(
				$all[ $kind ],
				static function ( $item ) use ( $id ) {
					return $item['id'] !== $id;
				}
			)
		);
		update_option( self::OPTION, $all, false );
		return $all;
	}

	/* REST API */

	public static function register_rest() {
		$can = array( 'Devenzi_Showroom_Rest', 'can_edit' );
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/styles',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => 'POST',
					'callback'            => static function ( WP_REST_Request $req ) {
						$kind = (string) $req->get_param( 'kind' );
						if ( ! in_array( $kind, self::KINDS, true ) ) {
							return new WP_Error( 'devenzi_showroom_style', 'Unknown kind.', array( 'status' => 400 ) );
						}
						$at = $req->get_param( 'at' );
						return self::add( $kind, (string) $req->get_param( 'name' ), $req->get_param( 'data' ), is_numeric( $at ) ? (int) $at : null );
					},
					'permission_callback' => array( 'Devenzi_Showroom_Rest', 'can_manage_library' ),
				),
			)
		);
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/styles/(?P<kind>buttons|looks)/(?P<id>[a-z0-9-]+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => static function ( WP_REST_Request $req ) {
					return self::remove( $req['kind'], $req['id'] );
				},
				'permission_callback' => array( 'Devenzi_Showroom_Rest', 'can_manage_library' ),
			)
		);
	}
}
