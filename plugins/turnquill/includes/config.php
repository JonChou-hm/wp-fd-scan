<?php
/**
 * Reading and sanitising book configuration and site-wide settings.
 *
 * @package Turnquill
 */

declare( strict_types=1 );

namespace Turnquill;

defined( 'ABSPATH' ) || exit;

const LAYOUTS = array( 'auto', 'spread', 'single' );
const THEMES  = array( 'dark', 'light', 'auto' );

/**
 * Site-wide defaults: the white-label branding and the look every book starts with.
 *
 * @return array{brand_name:string,brand_logo_id:int,brand_url:string,accent:string,theme:string,height:string,count_views:bool}
 */
function get_site_settings(): array {
	return sanitize_settings( get_option( OPTION, array() ) );
}

/**
 * Returns the settings with every key present and safe to store or print.
 *
 * @param mixed $input Raw option value or submitted form data.
 * @return array{brand_name:string,brand_logo_id:int,brand_url:string,accent:string,theme:string,height:string,count_views:bool}
 */
function sanitize_settings( $input ): array {
	$input = is_array( $input ) ? $input : array();
	$theme = (string) ( $input['theme'] ?? 'dark' );

	return array(
		'brand_name'    => sanitize_text_field( (string) ( $input['brand_name'] ?? '' ) ),
		'brand_logo_id' => absint( $input['brand_logo_id'] ?? 0 ),
		'brand_url'     => esc_url_raw( (string) ( $input['brand_url'] ?? '' ), array( 'http', 'https' ) ),
		'accent'        => (string) sanitize_hex_color( (string) ( $input['accent'] ?? '' ) ),
		'theme'         => in_array( $theme, THEMES, true ) ? $theme : 'dark',
		'height'        => sanitize_height( (string) ( $input['height'] ?? '' ) ),
		'count_views'   => ! empty( $input['count_views'] ),
	);
}

/**
 * One book's configuration, with every key present.
 *
 * @return array{source:string,pdf_id:int,image_ids:int[],hotspots:array,layout:string,theme:string,accent:string,height:string,brand_name:string,brand_url:string,brand_logo_id:int,rtl:bool,turn_sound:bool,download:bool,share:bool,show_title:bool}
 */
function get_book_config( int $post_id ): array {
	return sanitize_book_config( get_post_meta( $post_id, META_KEY, true ) );
}

/**
 * Returns a book's configuration with every key present and safe to store or print.
 *
 * @param mixed $input Raw meta value or submitted form data.
 * @return array{source:string,pdf_id:int,image_ids:int[],hotspots:array,layout:string,theme:string,accent:string,height:string,brand_name:string,brand_url:string,brand_logo_id:int,rtl:bool,turn_sound:bool,download:bool,share:bool,show_title:bool}
 */
function sanitize_book_config( $input ): array {
	$input  = is_array( $input ) ? $input : array();
	$layout = (string) ( $input['layout'] ?? 'auto' );
	$theme  = (string) ( $input['theme'] ?? '' );
	$images = $input['image_ids'] ?? array();
	if ( is_string( $images ) ) {
		$images = explode( ',', $images );
	}

	return array(
		'source'        => 'images' === ( $input['source'] ?? '' ) ? 'images' : 'pdf',
		'pdf_id'        => absint( $input['pdf_id'] ?? 0 ),
		'image_ids'     => array_values( array_filter( array_map( 'absint', (array) $images ) ) ),
		'hotspots'      => sanitize_hotspots( $input['hotspots'] ?? array() ),
		'layout'        => in_array( $layout, LAYOUTS, true ) ? $layout : 'auto',
		// An empty theme, accent, height or brand field means "use the site-wide setting".
		'theme'         => in_array( $theme, THEMES, true ) ? $theme : '',
		'accent'        => (string) sanitize_hex_color( (string) ( $input['accent'] ?? '' ) ),
		'height'        => sanitize_height( (string) ( $input['height'] ?? '' ) ),
		'brand_name'    => sanitize_text_field( (string) ( $input['brand_name'] ?? '' ) ),
		'brand_url'     => esc_url_raw( (string) ( $input['brand_url'] ?? '' ), array( 'http', 'https' ) ),
		'brand_logo_id' => absint( $input['brand_logo_id'] ?? 0 ),
		'rtl'           => ! empty( $input['rtl'] ),
		'turn_sound'    => ! empty( $input['turn_sound'] ),
		'download'      => ! empty( $input['download'] ),
		// Sharing and the title bar are on unless explicitly switched off.
		'share'         => ! isset( $input['share'] ) || ! empty( $input['share'] ),
		'show_title'    => ! isset( $input['show_title'] ) || ! empty( $input['show_title'] ),
	);
}

/**
 * Accepts a CSS length such as "640px" or "80vh"; a bare number is treated as pixels.
 */
function sanitize_height( string $value ): string {
	$value = strtolower( trim( $value ) );
	if ( preg_match( '/^\d+(\.\d+)?$/', $value ) ) {
		return $value . 'px';
	}
	return preg_match( '/^\d+(\.\d+)?(px|vh|svh|dvh|rem|em)$/', $value ) ? $value : '';
}

/**
 * Clickable regions on image pages, keyed by zero-based page index.
 *
 * Each region has a "rect" of [x, y, width, height] as fractions of the page,
 * and one of "url" (an external link), "video" (a video file to play in place)
 * or "page" (a zero-based page to jump to).
 *
 * @param mixed $input Decoded array or a JSON string.
 * @return array<int,array<int,array<string,mixed>>>
 */
function sanitize_hotspots( $input ): array {
	if ( is_string( $input ) ) {
		$input = json_decode( $input, true );
	}
	$out = array();
	foreach ( array_slice( (array) $input, 0, 2000, true ) as $page => $links ) {
		if ( ! is_numeric( $page ) || (int) $page < 0 || (int) $page > 1999 ) {
			continue;
		}
		foreach ( array_slice( (array) $links, 0, 100 ) as $link ) {
			if ( ! is_array( $link ) || ! is_array( $link['rect'] ?? null ) || 4 !== count( $link['rect'] ) ) {
				continue;
			}
			$rect = array_values( $link['rect'] );
			foreach ( $rect as $number ) {
				if ( ! is_numeric( $number ) || $number < 0 || $number > 1 ) {
					continue 2;
				}
			}
			$item  = array( 'rect' => array_map( 'floatval', $rect ) );
			$video = esc_url_raw( (string) ( $link['video'] ?? '' ), array( 'http', 'https' ) );
			$url   = esc_url_raw( (string) ( $link['url'] ?? '' ), array( 'http', 'https', 'mailto', 'tel' ) );
			if ( '' !== $video ) {
				$item['video'] = $video;
			} elseif ( '' !== $url ) {
				$item['url'] = $url;
			} elseif ( isset( $link['page'] ) && is_numeric( $link['page'] ) && $link['page'] >= 0 ) {
				$item['page'] = (int) $link['page'];
			} else {
				continue;
			}
			$name = sanitize_text_field( (string) ( $link['name'] ?? '' ) );
			if ( '' !== $name ) {
				$item['name'] = $name;
			}
			$out[ (int) $page ][] = $item;
		}
	}
	return $out;
}
