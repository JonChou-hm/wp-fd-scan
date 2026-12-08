<?php
/**
 * School Kit helpers: colours, dates, avatars and breadcrumbs.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Convert a hex colour to an RGB triplet.
 *
 * @param string $hex Hex colour.
 * @return int[]
 */
function academica_school_kit_hex_to_rgb( $hex ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
		return array( 10, 87, 148 );
	}
	return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
}

/**
 * Lighten (positive) or darken (negative) a hex colour.
 *
 * @param string $hex    Hex colour.
 * @param float  $amount -1..1.
 * @return string
 */
function academica_school_kit_shade( $hex, $amount ) {
	$rgb = academica_school_kit_hex_to_rgb( $hex );
	foreach ( $rgb as $i => $channel ) {
		if ( $amount < 0 ) {
			$channel = $channel * ( 1 + $amount );
		} else {
			$channel = $channel + ( 255 - $channel ) * $amount;
		}
		$rgb[ $i ] = max( 0, min( 255, (int) round( $channel ) ) );
	}
	return sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
}

/**
 * Current local date-time in MySQL format, used to split upcoming/past events.
 *
 * @return string
 */
function academica_school_kit_now() {
	return current_time( 'mysql' );
}

/**
 * Initials for a person's name, e.g. "Dr. Maria Lopez" => "ML".
 *
 * @param string $name Full name.
 * @return string
 */
function academica_school_kit_initials( $name ) {
	$name   = trim( preg_replace( '/\b(dr|mr|mrs|ms|miss|prof|rev)\.?\s+/i', '', wp_strip_all_tags( (string) $name ) ) );
	$parts  = preg_split( '/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY );
	$result = '';
	if ( ! empty( $parts ) ) {
		$first  = reset( $parts );
		$last   = count( $parts ) > 1 ? end( $parts ) : '';
		$substr = function_exists( 'mb_substr' ) ? 'mb_substr' : 'substr';
		$result = $substr( $first, 0, 1 ) . ( $last ? $substr( $last, 0, 1 ) : '' );
	}
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $result ) : strtoupper( $result );
}

/**
 * Photo or initials avatar for a staff member.
 *
 * @param int    $post_id Staff post ID.
 * @param string $size    Image size.
 * @return string HTML.
 */
function academica_school_kit_staff_avatar( $post_id, $size = 'medium' ) {
	if ( has_post_thumbnail( $post_id ) ) {
		return get_the_post_thumbnail(
			$post_id,
			$size,
			array(
				'class'   => 'ask-avatar ask-avatar--photo',
				'alt'     => get_the_title( $post_id ),
				'loading' => 'lazy',
			)
		);
	}

	$name = get_the_title( $post_id );
	$hue  = absint( crc32( $name ) ) % 360;

	return sprintf(
		'<span class="ask-avatar ask-avatar--initials" style="--ask-avatar-hue:%1$d" aria-hidden="true">%2$s</span>',
		(int) $hue,
		esc_html( academica_school_kit_initials( $name ) )
	);
}

/**
 * Simple, CPT-aware breadcrumbs for School Kit views.
 */
function academica_school_kit_breadcrumbs() {
	// The Academica theme has its own (accessible, CPT-aware) breadcrumbs: use them.
	if ( function_exists( 'academica_get_breadcrumbs' ) && function_exists( 'academica_breadcrumbs' ) ) {
		academica_breadcrumbs();
		return;
	}

	$sep   = ' <span aria-hidden="true">&rsaquo;</span> ';
	$items = array( '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Home', 'academica-companion' ) . '</a>' );

	if ( is_singular( array( 'academica_event', 'academica_person' ) ) ) {
		$type = get_post_type_object( get_post_type() );
		$link = get_post_type_archive_link( get_post_type() );
		if ( $type && $link ) {
			$items[] = '<a href="' . esc_url( $link ) . '">' . esc_html( $type->labels->name ) . '</a>';
		}
		$items[] = '<span class="current" aria-current="page">' . esc_html( get_the_title() ) . '</span>';
	} elseif ( is_tax( array( 'academica_event_category', 'academica_department' ) ) ) {
		$term = get_queried_object();
		$tax  = get_taxonomy( $term->taxonomy );
		$type = get_post_type_object( $tax->object_type[0] );
		$link = get_post_type_archive_link( $tax->object_type[0] );
		if ( $type && $link ) {
			$items[] = '<a href="' . esc_url( $link ) . '">' . esc_html( $type->labels->name ) . '</a>';
		}
		$items[] = '<span class="current">' . esc_html( $term->name ) . '</span>';
	} elseif ( is_post_type_archive() ) {
		$items[] = '<span class="current">' . esc_html( post_type_archive_title( '', false ) ) . '</span>';
	}

	echo '<nav id="crumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'academica-companion' ) . '"><p>' . implode( $sep, $items ) . '</p></nav>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- items escaped above.
}

/**
 * Small inline SVG icon (decorative, hidden from assistive technology).
 * Replaces the Dashicons webfont on the front end.
 *
 * @param string $name calendar-alt|clock|location|email-alt|phone|download.
 * @return string
 */
function academica_school_kit_icon( $name ) {
	$paths = array(
		'calendar-alt' => '<rect x="3.5" y="5" width="17" height="15.5"/><path d="M3.5 9.5h17M8 3v4M16 3v4"/>',
		'clock'        => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
		'location'     => '<path d="M12 21s-6.5-6.2-6.5-11a6.5 6.5 0 0 1 13 0c0 4.8-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
		'email-alt'    => '<rect x="3" y="5.5" width="18" height="13"/><path d="m3.5 6.5 8.5 7 8.5-7"/>',
		'phone'        => '<path d="M6.6 3.5h3l1.5 4-2.2 1.4a11 11 0 0 0 6.2 6.2l1.4-2.2 4 1.5v3a1.6 1.6 0 0 1-1.7 1.6A16.5 16.5 0 0 1 5 5.2 1.6 1.6 0 0 1 6.6 3.5z"/>',
		'download'     => '<path d="M12 3.5v11M7.5 10l4.5 4.5 4.5-4.5M4 19.5h16"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return '<svg class="ask-icon ask-icon--' . esc_attr( $name ) . '" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * Meta arguments for one entry of the event or person field filters.
 *
 * An entry is either a sanitize callback (registered as a string) or an
 * array of register_post_meta() arguments: `type` (string, boolean, integer
 * or number), `sanitize_callback` and `default`. Without a sanitize
 * callback, the type decides it.
 *
 * @param callable|array $field Sanitize callback or meta arguments.
 * @return array { type: string, sanitize_callback: callable, default?: mixed }
 */
function academica_school_kit_meta_field_args( $field ) {
	if ( is_callable( $field ) ) {
		return array(
			'type'              => 'string',
			'sanitize_callback' => $field,
		);
	}

	$sanitizers = array(
		'string'  => 'sanitize_text_field',
		'boolean' => 'rest_sanitize_boolean',
		'integer' => 'academica_school_kit_sanitize_integer',
		'number'  => 'academica_school_kit_sanitize_number',
	);

	$field = is_array( $field ) ? $field : array();
	$type  = isset( $field['type'] ) && isset( $sanitizers[ $field['type'] ] ) ? $field['type'] : 'string';
	$args  = array(
		'type'              => $type,
		'sanitize_callback' => isset( $field['sanitize_callback'] ) && is_callable( $field['sanitize_callback'] ) ? $field['sanitize_callback'] : $sanitizers[ $type ],
	);
	if ( array_key_exists( 'default', $field ) ) {
		$args['default'] = $field['default'];
	}

	return $args;
}

/**
 * Sanitize an integer meta value.
 *
 * A plain function rather than intval(): sanitize_meta() passes four
 * arguments, and PHP's own functions reject extra ones.
 *
 * @param mixed $value Raw value.
 * @return int
 */
function academica_school_kit_sanitize_integer( $value ) {
	return is_scalar( $value ) ? (int) $value : 0;
}

/**
 * Sanitize a number meta value.
 *
 * @param mixed $value Raw value.
 * @return float
 */
function academica_school_kit_sanitize_number( $value ) {
	return is_scalar( $value ) ? (float) $value : 0.0;
}
