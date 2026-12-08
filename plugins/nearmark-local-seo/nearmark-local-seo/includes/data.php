<?php
/**
 * Turns the plain-text settings (FAQ, hours, links) into structured data.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Non-empty trimmed lines of a textarea.
 *
 * @param string $text Text.
 * @return string[]
 */
function nearmark_lines( $text ) {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $l ) {
		$l = trim( $l );
		if ( '' !== $l ) {
			$out[] = $l;
		}
	}
	return $out;
}

/**
 * The business name, falling back to the site title.
 *
 * @return string
 */
function nearmark_name() {
	$n = trim( (string) nearmark_opt( 'name' ) );
	return '' !== $n ? $n : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
}

/**
 * FAQ as [[question, answer], …]. Blocks are separated by an empty line; the
 * first line of a block is the question.
 *
 * @return array
 */
function nearmark_faq() {
	$out    = array();
	$blocks = preg_split( '/\n\s*\n/', str_replace( array( "\r\n", "\r" ), "\n", (string) nearmark_opt( 'faq' ) ) );
	foreach ( $blocks as $b ) {
		$lines = nearmark_lines( $b );
		if ( count( $lines ) < 2 ) {
			continue;
		}
		$q = preg_replace( '/^(q|question)\s*[:.]\s*/i', '', array_shift( $lines ) );
		$a = preg_replace( '/^(a|answer)\s*[:.]\s*/i', '', implode( "\n", $lines ) );
		if ( '' !== $q && '' !== $a ) {
			$out[] = array( $q, $a );
		}
	}
	return $out;
}

/**
 * Social / listing links as a flat list.
 *
 * @return string[]
 */
function nearmark_profiles() {
	$out = array();
	foreach ( array( 'gbp', 'facebook', 'instagram', 'youtube', 'tiktok', 'x', 'linkedin', 'yelp' ) as $k ) {
		if ( nearmark_opt( $k ) ) {
			$out[] = nearmark_opt( $k );
		}
	}
	foreach ( nearmark_lines( nearmark_opt( 'other_links' ) ) as $l ) {
		$u = esc_url_raw( $l, array( 'http', 'https' ) );
		if ( $u ) {
			$out[] = $u;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Towns served.
 *
 * @return string[]
 */
function nearmark_areas() {
	return nearmark_lines( nearmark_opt( 'areas' ) );
}

/**
 * Town and state, e.g. "Southbury, CT".
 *
 * @return string
 */
function nearmark_town_line() {
	return implode( ', ', array_filter( array( nearmark_opt( 'city' ), nearmark_opt( 'region' ) ) ) );
}

/**
 * Full one-line address (street only when public).
 *
 * @return string
 */
function nearmark_address_line() {
	$street = nearmark_opt( 'hide_street' ) ? '' : nearmark_opt( 'street' );
	$town   = nearmark_town_line();
	if ( nearmark_opt( 'postcode' ) && $town ) {
		$town .= ' ' . nearmark_opt( 'postcode' );
	}
	return implode( ', ', array_filter( array( $street, $town ) ) );
}

/**
 * Opening hours → schema OpeningHoursSpecification list.
 * Accepts "Mon-Fri 9:00-17:00", "Sat 10am-2pm", "Mon, Wed 16:00-20:00".
 *
 * @param string|null $text Hours text (default: the business hours setting).
 * @return array
 */
function nearmark_hours( $text = null ) {
	$names = array(
		'mo' => 'Monday',
		'tu' => 'Tuesday',
		'we' => 'Wednesday',
		'th' => 'Thursday',
		'fr' => 'Friday',
		'sa' => 'Saturday',
		'su' => 'Sunday',
	);
	$keys  = array_keys( $names );
	$out   = array();
	foreach ( nearmark_lines( null === $text ? nearmark_opt( 'hours' ) : $text ) as $l ) {
		if ( ! preg_match( '/^([a-z ,\-–]+?)\s*:?\s+(\d{1,2}(?::\d{2})?\s*(?:am|pm)?)\s*(?:-|–|to)+\s*(\d{1,2}(?::\d{2})?\s*(?:am|pm)?)$/iu', $l, $m ) ) {
			continue;
		}
		$days = array();
		foreach ( preg_split( '/\s*,\s*/', strtolower( $m[1] ) ) as $part ) {
			$r = preg_split( '/\s*[-–]\s*/u', trim( $part ) );
			$a = array_search( substr( $r[0], 0, 2 ), $keys, true );
			$b = isset( $r[1] ) ? array_search( substr( $r[1], 0, 2 ), $keys, true ) : $a;
			if ( false === $a || false === $b ) {
				continue;
			}
			for ( $i = $a; ; $i = ( $i + 1 ) % 7 ) {
				$days[] = $names[ $keys[ $i ] ];
				if ( $i === $b ) {
					break;
				}
			}
		}
		$open  = nearmark_time24( $m[2] );
		$close = nearmark_time24( $m[3] );
		if ( $days && $open && $close ) {
			$out[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array_values( array_unique( $days ) ),
				'opens'     => $open,
				'closes'    => $close,
			);
		}
	}
	return $out;
}

/**
 * "5pm" / "17:00" / "9" → "17:00".
 *
 * @param string $t Time.
 * @return string
 */
function nearmark_time24( $t ) {
	if ( ! preg_match( '/^(\d{1,2})(?::(\d{2}))?\s*(am|pm)?$/i', trim( $t ), $m ) ) {
		return '';
	}
	$h = (int) $m[1];
	$i = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
	$p = isset( $m[3] ) ? strtolower( $m[3] ) : '';
	if ( 'pm' === $p && $h < 12 ) {
		$h += 12;
	} elseif ( 'am' === $p && 12 === $h ) {
		$h = 0;
	}
	if ( $h > 24 || $i > 59 ) {
		return '';
	}
	return sprintf( '%02d:%02d', $h, $i );
}

/**
 * Image URL for an attachment ID (or '').
 *
 * @param int    $id   Attachment ID.
 * @param string $size Image size.
 * @return string
 */
function nearmark_img( $id, $size = 'full' ) {
	$id = absint( $id );
	if ( ! $id ) {
		return '';
	}
	$src = wp_get_attachment_image_url( $id, $size );
	return $src ? $src : '';
}

/**
 * Name of an active SEO plugin that also writes titles/descriptions, or ''.
 *
 * @return string
 */
function nearmark_other_seo_plugin() {
	$known = array(
		'WPSEO_VERSION'             => 'Yoast SEO',
		'RANK_MATH_VERSION'         => 'Rank Math',
		'AIOSEO_VERSION'            => 'All in One SEO',
		'SEOPRESS_VERSION'          => 'SEOPress',
		'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
		'SQ_VERSION'                => 'Squirrly SEO',
	);
	foreach ( $known as $const => $name ) {
		if ( defined( $const ) ) {
			return $name;
		}
	}
	return '';
}

/**
 * Should this plugin print titles/descriptions/social tags?
 *
 * @return bool
 */
function nearmark_meta_enabled() {
	return nearmark_opt( 'meta_on' ) && ! nearmark_other_seo_plugin();
}

/**
 * One of a post's own SEO fields (title, desc, image, noindex).
 *
 * @param int    $post_id Post ID.
 * @param string $key     Field.
 * @return string
 */
function nearmark_post_meta( $post_id, $key ) {
	return (string) get_post_meta( $post_id, '_nearmark_' . $key, true );
}
