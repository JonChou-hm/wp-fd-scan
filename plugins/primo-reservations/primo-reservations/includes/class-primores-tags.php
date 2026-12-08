<?php
defined( 'ABSPATH' ) || exit;

/**
 * The tag list hosts pick from (VIP, Birthday, Allergy…), editable in Primo Reservations Pro (Tags screen).
 * Stored in the primores_tags option as [ [ 'name' => 'VIP', 'color' => 'gold' ], … ] in display order.
 */
class Primores_Tags {

	const OPTION = 'primores_tags';
	const MAX    = 60;

	/** Highlight colours a tag can use on the host stand, dashboard and guest pages. */
	public static function colors() {
		return array(
			''      => __( 'Standard (green)', 'primo-reservations' ),
			'gold'  => __( 'Gold (VIPs, regulars)', 'primo-reservations' ),
			'red'   => __( 'Red (allergies, warnings)', 'primo-reservations' ),
			'blue'  => __( 'Blue (seating, accessibility)', 'primo-reservations' ),
			'gray'  => __( 'Gray (quiet)', 'primo-reservations' ),
		);
	}

	/** Tags in display order. */
	public static function all() {
		$saved = get_option( self::OPTION, null );
		if ( ! is_array( $saved ) ) {
			$saved = array();
			foreach ( Primores_DB::TAGS as $name ) {
				$saved[] = array( 'name' => $name, 'color' => 'VIP' === $name ? 'gold' : ( 'Allergy' === $name ? 'red' : '' ) );
			}
		}
		$out = array();
		foreach ( $saved as $t ) {
			if ( ! empty( $t['name'] ) ) {
				$out[] = array( 'name' => (string) $t['name'], 'color' => isset( self::colors()[ $t['color'] ?? '' ] ) ? (string) $t['color'] : '' );
			}
		}
		return $out;
	}

	/** Just the names, in order. */
	public static function names() {
		return wp_list_pluck( self::all(), 'name' );
	}

	/** name => colour key. */
	public static function color_map() {
		$map = array();
		foreach ( self::all() as $t ) {
			$map[ $t['name'] ] = $t['color'];
		}
		return $map;
	}

	/** Keep only tags that exist in the list (exact names). */
	public static function filter( $tags ) {
		$tags = array_map( 'sanitize_text_field', (array) $tags );
		return array_values( array_unique( array_intersect( $tags, self::names() ) ) );
	}

	/** Find a tag by name, ignoring case. Returns the stored name or ''. */
	public static function find( $name ) {
		$k = strtolower( trim( (string) $name ) );
		foreach ( self::names() as $n ) {
			if ( strtolower( $n ) === $k ) {
				return $n;
			}
		}
		return '';
	}

	/** Tidy a tag name: plain text, no commas (tags are stored comma-separated), 40 characters max. */
	public static function clean_name( $name ) {
		$name = trim( preg_replace( '/\s+/', ' ', str_replace( ',', ' ', sanitize_text_field( (string) $name ) ) ) );
		return mb_substr( $name, 0, 40 );
	}
}
