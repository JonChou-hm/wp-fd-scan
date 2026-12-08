<?php
/**
 * Shortcodes other SEO plugins left in posts, so switching never prints raw [tags] on a page.
 *
 * Each is registered only while its plugin is gone (nothing else owns the tag).
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Leftover shortcodes.
 */
class AriSEO_Legacy {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 99 );
	}

	/**
	 * Register the tags no active plugin owns.
	 */
	public static function register() {
		$tags = array(
			'rank_math_contact_info'   => array( __CLASS__, 'contact_info' ),
			'wpseo_address'            => array( __CLASS__, 'contact_info' ),
			// Rank Math's per-post schema boxes and score badge: AriSEO has no data for them.
			'rank_math_rich_snippet'   => array( __CLASS__, 'nothing' ),
			'rank_math_review_snippet' => array( __CLASS__, 'nothing' ),
			'rank_math_seo_score'      => array( __CLASS__, 'nothing' ),
		);
		foreach ( $tags as $tag => $callback ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, $callback );
			}
		}
	}

	/**
	 * Empty output.
	 *
	 * @return string
	 */
	public static function nothing() {
		return '';
	}

	/**
	 * Business contact details from the Business tab.
	 *
	 * @param array|string $atts Attributes: show (comma list of name, address, phone, email, hours).
	 * @return string
	 */
	public static function contact_info( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'show'  => 'all',
				'class' => '',
			),
			$atts
		);
		$all  = array( 'name', 'address', 'phone', 'email', 'hours' );
		$show = 'all' === $atts['show'] ? $all : array_intersect( array_map( 'trim', explode( ',', strtolower( (string) $atts['show'] ) ) ), $all );
		// Rank Math's names for the same parts.
		if ( 'all' !== $atts['show'] ) {
			$alias = array(
				'person_phone' => 'phone',
				'organization_description' => '',
			);
			foreach ( explode( ',', strtolower( (string) $atts['show'] ) ) as $part ) {
				$part = trim( $part );
				if ( ! empty( $alias[ $part ] ) ) {
					$show[] = $alias[ $part ];
				}
			}
		}

		$parts = array();
		if ( in_array( 'name', $show, true ) ) {
			$name = trim( (string) AriSEO_Options::get( 'org_name' ) );
			$name = '' !== $name ? $name : AriSEO_Vars::site_name();
			if ( '' !== $name ) {
				$parts[] = '<p class="ariseo-contact__name"><strong>' . esc_html( $name ) . '</strong></p>';
			}
		}
		if ( in_array( 'address', $show, true ) ) {
			$lines = array_filter(
				array(
					trim( (string) AriSEO_Options::get( 'local_street' ) ),
					trim( trim( (string) AriSEO_Options::get( 'local_postcode' ) ) . ' ' . trim( (string) AriSEO_Options::get( 'local_city' ) ) ),
					trim( (string) AriSEO_Options::get( 'local_region' ) ),
				)
			);
			if ( $lines ) {
				$parts[] = '<address class="ariseo-contact__address">' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</address>';
			}
		}
		if ( in_array( 'phone', $show, true ) ) {
			$phone = trim( (string) AriSEO_Options::get( 'local_phone' ) );
			if ( '' !== $phone ) {
				$parts[] = '<p class="ariseo-contact__phone"><a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a></p>';
			}
		}
		if ( in_array( 'email', $show, true ) ) {
			$email = sanitize_email( (string) AriSEO_Options::get( 'local_email' ) );
			if ( '' !== $email ) {
				$parts[] = '<p class="ariseo-contact__email"><a href="mailto:' . esc_attr( antispambot( $email ) ) . '">' . esc_html( antispambot( $email ) ) . '</a></p>';
			}
		}
		if ( in_array( 'hours', $show, true ) ) {
			$rows = self::hours_rows( (string) AriSEO_Options::get( 'local_hours' ) );
			if ( $rows ) {
				$html = '<table class="ariseo-contact__hours"><tbody>';
				foreach ( $rows as $row ) {
					$html .= '<tr><th scope="row">' . esc_html( $row['days'] ) . '</th><td>' . esc_html( $row['time'] ) . '</td></tr>';
				}
				$parts[] = $html . '</tbody></table>';
			}
		}
		if ( ! $parts ) {
			return '';
		}
		$class = trim( 'ariseo-contact ' . sanitize_html_class( (string) $atts['class'] ) );
		return '<div class="' . esc_attr( $class ) . '">' . implode( '', $parts ) . '</div>';
	}

	/**
	 * Opening hours as readable rows in the site language.
	 *
	 * @param string $text Hours as saved (Mo-Fr 08:00-16:00 per line).
	 * @return array<int,array{days:string,time:string}>
	 */
	public static function hours_rows( $text ) {
		global $wp_locale;
		$index = array(
			'Monday'    => 1,
			'Tuesday'   => 2,
			'Wednesday' => 3,
			'Thursday'  => 4,
			'Friday'    => 5,
			'Saturday'  => 6,
			'Sunday'    => 0,
		);
		$name  = function ( $day ) use ( $wp_locale, $index ) {
			return $wp_locale ? $wp_locale->get_weekday( $index[ $day ] ) : $day;
		};
		$rows  = array();
		foreach ( AriSEO_Schema::opening_hours( $text ) as $spec ) {
			$days = $spec['dayOfWeek'];
			$nums = array_map(
				function ( $d ) use ( $index ) {
					return 0 === $index[ $d ] ? 7 : $index[ $d ];
				},
				$days
			);
			$run  = count( $days ) > 2 && max( $nums ) - min( $nums ) === count( $nums ) - 1;
			$rows[] = array(
				/* translators: 1: first day, 2: last day, as in "Monday – Friday" */
				'days' => $run ? sprintf( __( '%1$s – %2$s', 'ariseo' ), $name( $days[0] ), $name( end( $days ) ) ) : implode( ', ', array_map( $name, $days ) ),
				'time' => $spec['opens'] . '–' . $spec['closes'],
			);
		}
		return $rows;
	}
}
