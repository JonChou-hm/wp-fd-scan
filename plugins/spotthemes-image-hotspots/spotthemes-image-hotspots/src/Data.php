<?php
/**
 * Hotspot data: defaults, features and strict sanitising.
 * Positions are stored in percent of the image so dots stay correct at any size.
 *
 * @package SpotThemes\Hotspots
 */

namespace SpotThemes\Hotspots;

defined( 'ABSPATH' ) || exit;

final class Data {

	const META = '_spotthemes_hs_data';

	/**
	 * Styles on this site. This plugin has the light style; add-ons may add theirs through the filter.
	 *
	 * @return array{themes:string[]}
	 */
	public static function features() {
		$f   = apply_filters( 'spotthemes_hs_features', array( 'themes' => array( 'light' ) ) );
		$thm = isset( $f['themes'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $f['themes'] ) ) ) : array();
		return array( 'themes' => $thm ? $thm : array( 'light' ) );
	}

	public static function defaults() {
		return apply_filters(
			'spotthemes_hs_defaults',
			array(
				'v'        => 1,
				'image_id' => 0,
				'theme'    => 'light',
				'spots'    => array(),
			)
		);
	}

	public static function get( $post_id ) {
		$raw = get_post_meta( (int) $post_id, self::META, true );
		$arr = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		if ( ! is_array( $arr ) ) {
			return self::defaults();
		}
		$d = array_merge( self::defaults(), $arr );
		if ( ! is_array( $d['spots'] ) ) {
			$d['spots'] = array();
		}
		$dot        = array(
			'x'     => 0,
			'y'     => 0,
			'title' => '',
			'html'  => '',
			'url'   => '',
		);
		$d['spots'] = array_values(
			array_map(
				static function ( $s ) use ( $dot ) {
					return array_merge( $dot, $s );
				},
				array_filter( $d['spots'], 'is_array' )
			)
		);
		if ( ! is_string( $d['theme'] ) ) {
			$d['theme'] = 'light';
		}
		return $d;
	}

	public static function save( $post_id, array $data ) {
		$clean = self::clean( $data );
		// A new picture must be one this user may see (not an attachment of someone else's draft or private post).
		$old = (int) self::get( $post_id )['image_id'];
		if ( $clean['image_id'] && $clean['image_id'] !== $old && ! current_user_can( 'read_post', $clean['image_id'] ) ) {
			$clean['image_id'] = $old;
		}
		update_post_meta( (int) $post_id, self::META, wp_slash( wp_json_encode( $clean ) ) );
		return $clean;
	}

	public static function clean( array $in ) {
		$f = self::features();
		$d = self::defaults();

		$img = isset( $in['image_id'] ) ? absint( $in['image_id'] ) : 0;
		$d['image_id'] = $img && wp_attachment_is_image( $img ) ? $img : 0;

		$theme      = isset( $in['theme'] ) ? sanitize_key( $in['theme'] ) : 'light';
		$d['theme'] = in_array( $theme, $f['themes'], true ) ? $theme : 'light';

		if ( isset( $in['spots'] ) && is_array( $in['spots'] ) ) {
			foreach ( $in['spots'] as $s ) {
				if ( ! is_array( $s ) || ! isset( $s['x'], $s['y'] ) || ! is_numeric( $s['x'] ) || ! is_numeric( $s['y'] ) ) {
					continue;
				}
				$row = array(
					'x'     => round( max( 0, min( 100, (float) $s['x'] ) ), 2 ),
					'y'     => round( max( 0, min( 100, (float) $s['y'] ) ), 2 ),
					'title' => isset( $s['title'] ) && is_scalar( $s['title'] ) ? sanitize_text_field( (string) $s['title'] ) : '',
					'html'  => isset( $s['html'] ) && is_scalar( $s['html'] ) ? wp_kses_post( (string) $s['html'] ) : '',
					'url'   => isset( $s['url'] ) && is_scalar( $s['url'] ) ? esc_url_raw( (string) $s['url'] ) : '',
				);
				// Add-ons may keep fields of their own on a dot; they clean them here.
				$d['spots'][] = apply_filters( 'spotthemes_hs_clean_spot', $row, $s );
				if ( count( $d['spots'] ) >= 200 ) {
					break; // Sanity cap for page weight, not a plan limit.
				}
			}
		}
		return apply_filters( 'spotthemes_hs_clean', $d, $in );
	}
}
