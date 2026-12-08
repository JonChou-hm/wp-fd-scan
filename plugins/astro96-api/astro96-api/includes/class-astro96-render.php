<?php
/**
 * HTML for every widget, from the API's data. Everything is escaped here; the REST routes return this
 * same HTML to the forms' script, so there is one renderer and one place to check.
 *
 * @package Astro96_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renderers. Each returns an HTML string.
 */
class Astro96_Render {

	/**
	 * "06:20" from "2026-10-13T06:20:25"; with the date when it is not `$day`.
	 *
	 * @param string $iso Local ISO date-time.
	 * @param string $day The page's date (Y-m-d).
	 * @return string
	 */
	public static function time( $iso, $day = '' ) {
		if ( ! is_string( $iso ) || ! preg_match( '/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/', $iso, $m ) ) {
			return '';
		}
		if ( '' !== $day && $m[1] !== $day ) {
			return $m[2] . ' (' . mysql2date( get_option( 'date_format' ), $m[1] ) . ')';
		}
		return $m[2];
	}

	/**
	 * "00°59′42″" from the API's "00-59-42".
	 *
	 * @param mixed $dms Degrees-minutes-seconds text.
	 * @return string
	 */
	public static function dms( $dms ) {
		if ( is_string( $dms ) && preg_match( '/^(\d{1,3})-(\d{2})-(\d{2})$/', $dms, $m ) ) {
			return $m[1] . '°' . $m[2] . '′' . $m[3] . '″';
		}
		return is_scalar( $dms ) ? (string) $dms : '';
	}

	/**
	 * First window of a list of {start, end} windows as "06:20 – 07:47".
	 *
	 * @param mixed  $windows List of windows.
	 * @param string $day     The page's date.
	 * @return string
	 */
	private static function span( $windows, $day ) {
		if ( ! is_array( $windows ) ) {
			return '';
		}
		$parts = array();
		foreach ( $windows as $w ) {
			if ( is_array( $w ) && isset( $w['start'], $w['end'] ) ) {
				$parts[] = self::time( $w['start'], $day ) . ' – ' . self::time( $w['end'], $day );
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * A message box.
	 *
	 * @param WP_Error|string $error Error or message.
	 * @return string
	 */
	public static function error( $error ) {
		$text = is_wp_error( $error ) ? $error->get_error_message() : (string) $error;
		return '<div class="astro96-notice" role="alert">' . esc_html( $text ) . '</div>';
	}

	/**
	 * Two-column table rows from [label => value] (empty values skipped).
	 *
	 * @param array $rows Rows.
	 * @return string
	 */
	private static function rows( array $rows ) {
		$html = '';
		foreach ( $rows as $label => $value ) {
			if ( '' === $value || null === $value ) {
				continue;
			}
			$html .= '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		return $html;
	}

	/**
	 * Daily panchang.
	 *
	 * @param array  $d     The API's data.
	 * @param string $place Place name for the heading.
	 * @return string
	 */
	public static function panchang( array $d, $place ) {
		$day   = isset( $d['date'] ) ? (string) $d['date'] : '';
		$limbs = isset( $d['limbs'] ) && is_array( $d['limbs'] ) ? $d['limbs'] : array();
		$sm    = isset( $d['sun_moon'] ) && is_array( $d['sun_moon'] ) ? $d['sun_moon'] : array();
		$cal   = isset( $d['calendar'] ) && is_array( $d['calendar'] ) ? $d['calendar'] : array();
		$bad   = isset( $d['inauspicious'] ) && is_array( $d['inauspicious'] ) ? $d['inauspicious'] : array();
		$good  = isset( $d['auspicious'] ) && is_array( $d['auspicious'] ) ? $d['auspicious'] : array();

		$limb = static function ( $key ) use ( $limbs, $day ) {
			if ( empty( $limbs[ $key ]['name'] ) ) {
				return '';
			}
			$out = $limbs[ $key ]['name'];
			if ( ! empty( $limbs[ $key ]['paksha'] ) ) {
				$out = $limbs[ $key ]['paksha'] . ' ' . $out;
			}
			if ( ! empty( $limbs[ $key ]['ends_at'] ) ) {
				/* translators: %s: a time */
				$out .= ' ' . sprintf( __( 'until %s', 'astro96-api' ), self::time( $limbs[ $key ]['ends_at'], $day ) );
			}
			return $out;
		};
		$karanas = array();
		if ( isset( $limbs['karanas'] ) && is_array( $limbs['karanas'] ) ) {
			foreach ( $limbs['karanas'] as $k ) {
				if ( ! empty( $k['name'] ) ) {
					/* translators: 1: karana name, 2: a time */
					$karanas[] = sprintf( __( '%1$s until %2$s', 'astro96-api' ), $k['name'], self::time( isset( $k['ends_at'] ) ? $k['ends_at'] : '', $day ) );
				}
			}
		}

		$title = $day ? mysql2date( get_option( 'date_format' ), $day ) : '';
		$html  = '<div class="astro96 astro96-panchang">';
		/* translators: 1: date, 2: place */
		$html .= '<h3 class="astro96-title">' . esc_html( sprintf( __( 'Panchang for %1$s, %2$s', 'astro96-api' ), $title, $place ) ) . '</h3>';
		$html .= '<table class="astro96-table"><tbody>';
		$html .= self::rows(
			array(
				__( 'Vara', 'astro96-api' )      => isset( $d['vara'] ) ? $d['vara'] : '',
				__( 'Tithi', 'astro96-api' )     => $limb( 'tithi' ),
				__( 'Nakshatra', 'astro96-api' ) => $limb( 'nakshatra' ),
				__( 'Yoga', 'astro96-api' )      => $limb( 'yoga' ),
				__( 'Karana', 'astro96-api' )    => implode( ', ', $karanas ),
				__( 'Sunrise', 'astro96-api' )   => isset( $sm['sunrise'] ) ? self::time( $sm['sunrise'], $day ) : '',
				__( 'Sunset', 'astro96-api' )    => isset( $sm['sunset'] ) ? self::time( $sm['sunset'], $day ) : '',
				__( 'Moonrise', 'astro96-api' )  => isset( $sm['moonrise'] ) ? self::time( $sm['moonrise'], $day ) : '',
				__( 'Moon sign', 'astro96-api' ) => isset( $sm['moon_sign'] ) ? $sm['moon_sign'] : '',
				__( 'Month', 'astro96-api' )     => isset( $cal['month_amanta'] ) ? $cal['month_amanta'] . ' (' . __( 'amanta', 'astro96-api' ) . '), ' . ( isset( $cal['month_purnimanta'] ) ? $cal['month_purnimanta'] : '' ) . ' (' . __( 'purnimanta', 'astro96-api' ) . ')' : '',
				__( 'Samvat', 'astro96-api' )    => trim( ( isset( $cal['vikram_samvat'] ) ? __( 'Vikram', 'astro96-api' ) . ' ' . $cal['vikram_samvat'] : '' ) . ( isset( $cal['shaka_samvat'] ) ? ', ' . __( 'Shaka', 'astro96-api' ) . ' ' . $cal['shaka_samvat'] : '' ), ', ' ),
			)
		);
		$html .= '</tbody></table>';

		$html .= '<div class="astro96-columns"><div><h4>' . esc_html__( 'Avoid', 'astro96-api' ) . '</h4><table class="astro96-table"><tbody>';
		$html .= self::rows(
			array(
				__( 'Rahu Kaal', 'astro96-api' )   => self::span( isset( $bad['rahu_kaal'] ) ? $bad['rahu_kaal'] : null, $day ),
				__( 'Yamaganda', 'astro96-api' )   => self::span( isset( $bad['yamaganda'] ) ? $bad['yamaganda'] : null, $day ),
				__( 'Gulika Kaal', 'astro96-api' ) => self::span( isset( $bad['gulika_kaal'] ) ? $bad['gulika_kaal'] : null, $day ),
				__( 'Dur Muhurtam', 'astro96-api' ) => self::span( isset( $bad['dur_muhurtam'] ) ? $bad['dur_muhurtam'] : null, $day ),
			)
		);
		$html .= '</tbody></table></div><div><h4>' . esc_html__( 'Auspicious', 'astro96-api' ) . '</h4><table class="astro96-table"><tbody>';
		$html .= self::rows(
			array(
				__( 'Brahma Muhurta', 'astro96-api' ) => self::span( isset( $good['brahma_muhurta'] ) ? $good['brahma_muhurta'] : null, $day ),
				__( 'Abhijit', 'astro96-api' )        => self::span( isset( $good['abhijit'] ) ? $good['abhijit'] : null, $day ),
				__( 'Vijaya', 'astro96-api' )         => self::span( isset( $good['vijaya'] ) ? $good['vijaya'] : null, $day ),
				__( 'Godhuli', 'astro96-api' )        => self::span( isset( $good['godhuli'] ) ? $good['godhuli'] : null, $day ),
			)
		);
		$html .= '</tbody></table></div></div>';
		return $html . self::credit() . '</div>';
	}

	/**
	 * Sign horoscope.
	 *
	 * @param array  $d      The API's data.
	 * @param string $period daily | weekly | monthly | yearly.
	 * @return string
	 */
	public static function horoscope( array $d, $period ) {
		$s = isset( $d['signs'][0] ) && is_array( $d['signs'][0] ) ? $d['signs'][0] : null;
		if ( null === $s ) {
			return self::error( __( 'No horoscope was returned.', 'astro96-api' ) );
		}
		$labels = array(
			'daily'   => __( 'Today', 'astro96-api' ),
			'weekly'  => __( 'This week', 'astro96-api' ),
			'monthly' => __( 'This month', 'astro96-api' ),
			'yearly'  => __( 'This year', 'astro96-api' ),
		);
		$html  = '<div class="astro96 astro96-horoscope">';
		$html .= '<h3 class="astro96-title">' . esc_html( ( isset( $s['sign'] ) ? $s['sign'] : '' ) . ': ' . ( isset( $labels[ $period ] ) ? $labels[ $period ] : '' ) ) . '</h3>';
		if ( ! empty( $s['summary'] ) ) {
			$html .= self::paragraphs( $s['summary'] );
		}
		if ( ! empty( $s['sections'] ) && is_array( $s['sections'] ) ) {
			foreach ( $s['sections'] as $name => $text ) {
				if ( is_string( $text ) && '' !== $text ) {
					$html .= '<h4>' . esc_html( ucwords( str_replace( '_', ' ', (string) $name ) ) ) . '</h4>' . self::paragraphs( $text );
				}
			}
		}
		if ( ! empty( $s['ratings'] ) && is_array( $s['ratings'] ) ) {
			$html .= '<ul class="astro96-ratings">';
			foreach ( $s['ratings'] as $area => $stars ) {
				$n     = max( 0, min( 5, (int) $stars ) );
				$html .= '<li><span>' . esc_html( ucwords( str_replace( '_', ' ', (string) $area ) ) ) . '</span> <span class="astro96-stars" aria-label="' . esc_attr( sprintf( /* translators: %d: 0 to 5 */ __( '%d out of 5', 'astro96-api' ), $n ) ) . '">' . esc_html( str_repeat( '★', $n ) . str_repeat( '☆', 5 - $n ) ) . '</span></li>';
			}
			$html .= '</ul>';
		}
		$extra = array(
			__( 'Lucky number', 'astro96-api' ) => isset( $s['lucky_number'] ) ? (string) $s['lucky_number'] : '',
			__( 'Lucky colour', 'astro96-api' ) => isset( $s['lucky_color'] ) ? (string) $s['lucky_color'] : '',
			__( 'Remedy', 'astro96-api' )       => isset( $s['remedy'] ) ? (string) $s['remedy'] : '',
		);
		$rows = self::rows( $extra );
		if ( '' !== $rows ) {
			$html .= '<table class="astro96-table"><tbody>' . $rows . '</tbody></table>';
		}
		return $html . self::credit() . '</div>';
	}

	/**
	 * Kundli: chart image and planet table.
	 *
	 * @param array      $planets planet-positions data.
	 * @param array|null $images  chart-image-styles data, or null when it failed.
	 * @param string     $name    The person's name (may be empty).
	 * @return string
	 */
	public static function kundli( array $planets, $images, $name ) {
		$html = '<div class="astro96-result">';
		if ( '' !== $name ) {
			/* translators: %s: a person's name */
			$html .= '<h3 class="astro96-title">' . esc_html( sprintf( __( 'Kundli of %s', 'astro96-api' ), $name ) ) . '</h3>';
		}
		$asc = isset( $planets['ascendant'] ) && is_array( $planets['ascendant'] ) ? $planets['ascendant'] : array();
		if ( $asc ) {
			$html .= '<p class="astro96-lead">' . esc_html(
				sprintf(
					/* translators: 1: sign, 2: degrees, 3: nakshatra, 4: pada */
					__( 'Ascendant (Lagna): %1$s %2$s, %3$s pada %4$s', 'astro96-api' ),
					isset( $asc['sign'] ) ? $asc['sign'] : '',
					isset( $asc['degree_dms'] ) ? self::dms( $asc['degree_dms'] ) : '',
					isset( $asc['nakshatra'] ) ? $asc['nakshatra'] : '',
					isset( $asc['pada'] ) ? $asc['pada'] : ''
				)
			) . '</p>';
		}
		if ( is_array( $images ) && ! empty( $images['images'] ) ) {
			$html .= '<div class="astro96-charts">';
			foreach ( $images['images'] as $img ) {
				if ( empty( $img['svg'] ) || ! is_string( $img['svg'] ) ) {
					continue;
				}
				$label = 'D9' === ( isset( $img['chart'] ) ? $img['chart'] : '' ) ? __( 'Navamsa (D9)', 'astro96-api' ) : __( 'Birth chart (D1)', 'astro96-api' );
				// As an image, never inline markup: the SVG cannot run anything on the page.
				$html .= '<figure><img alt="' . esc_attr( $label ) . '" src="data:image/svg+xml;base64,' . esc_attr( base64_encode( $img['svg'] ) ) . '" /><figcaption>' . esc_html( $label ) . '</figcaption></figure>'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			}
			$html .= '</div>';
		}
		if ( ! empty( $planets['planets'] ) && is_array( $planets['planets'] ) ) {
			$html .= '<div class="astro96-scroll"><table class="astro96-table astro96-planets"><thead><tr>';
			foreach ( array( __( 'Planet', 'astro96-api' ), __( 'Sign', 'astro96-api' ), __( 'Degree', 'astro96-api' ), __( 'Nakshatra', 'astro96-api' ), __( 'Pada', 'astro96-api' ), __( 'House', 'astro96-api' ) ) as $h ) {
				$html .= '<th scope="col">' . esc_html( $h ) . '</th>';
			}
			$html .= '</tr></thead><tbody>';
			foreach ( $planets['planets'] as $p ) {
				$name_cell = ( isset( $p['name'] ) ? $p['name'] : '' ) . ( ! empty( $p['retrograde'] ) ? ' (R)' : '' );
				$html     .= '<tr><th scope="row">' . esc_html( $name_cell ) . '</th><td>' . esc_html( isset( $p['sign'] ) ? $p['sign'] : '' ) . '</td><td class="astro96-nowrap">' . esc_html( isset( $p['degree_dms'] ) ? self::dms( $p['degree_dms'] ) : '' ) . '</td><td>' . esc_html( isset( $p['nakshatra'] ) ? $p['nakshatra'] : '' ) . '</td><td>' . esc_html( isset( $p['pada'] ) ? (string) $p['pada'] : '' ) . '</td><td>' . esc_html( isset( $p['house'] ) ? (string) $p['house'] : '' ) . '</td></tr>';
			}
			$html .= '</tbody></table></div><p class="astro96-small">' . esc_html__( '(R) = retrograde. Sidereal positions, Lahiri ayanamsha, whole-sign houses.', 'astro96-api' ) . '</p>';
		}
		return $html . self::credit() . '</div>';
	}

	/**
	 * Western natal chart: the Big Three and the wheel.
	 *
	 * @param array      $three report-big-three data.
	 * @param array|null $wheel western-natal-wheel data.
	 * @param string     $name  Optional name.
	 * @return string
	 */
	public static function western( array $three, $wheel, $name ) {
		$html = '<div class="astro96-result">';
		if ( '' !== $name ) {
			/* translators: %s: a person's name */
			$html .= '<h3 class="astro96-title">' . esc_html( sprintf( __( 'Birth chart of %s', 'astro96-api' ), $name ) ) . '</h3>';
		}
		if ( ! empty( $three['headline'] ) ) {
			$html .= '<p class="astro96-lead">' . esc_html( $three['headline'] ) . '</p>';
		}
		if ( is_array( $wheel ) && ! empty( $wheel['images'][0]['svg'] ) && is_string( $wheel['images'][0]['svg'] ) ) {
			// As an image, never inline markup: the SVG cannot run anything on the page.
			$html .= '<div class="astro96-charts"><figure><img alt="' . esc_attr__( 'Natal chart wheel', 'astro96-api' ) . '" src="data:image/svg+xml;base64,' . esc_attr( base64_encode( $wheel['images'][0]['svg'] ) ) . '" /><figcaption>' . esc_html__( 'Natal chart', 'astro96-api' ) . '</figcaption></figure></div>'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		$rows = array();
		foreach ( array( 'sun' => __( 'Sun', 'astro96-api' ), 'moon' => __( 'Moon', 'astro96-api' ), 'rising' => __( 'Rising sign', 'astro96-api' ) ) as $key => $label ) {
			$part   = isset( $three[ $key ] ) && is_array( $three[ $key ] ) ? $three[ $key ] : array();
			$text   = trim( ( isset( $part['sign_reading'] ) ? $part['sign_reading'] . ' ' : '' ) . ( isset( $part['house_reading'] ) ? $part['house_reading'] : '' ) . ( isset( $part['reading'] ) ? $part['reading'] : '' ) );
			$rows[ $label . ( isset( $part['sign'] ) ? ': ' . $part['sign'] : '' ) ] = $text;
		}
		$html .= '<table class="astro96-table"><tbody>' . self::rows( $rows ) . '</tbody></table><p class="astro96-small">' . esc_html__( 'Tropical zodiac.', 'astro96-api' ) . '</p>';
		return $html . self::credit() . '</div>';
	}

	/**
	 * Numerology.
	 *
	 * @param array  $d    numerology-bundle data.
	 * @param string $name The name used.
	 * @return string
	 */
	public static function numerology( array $d, $name ) {
		$html = '<div class="astro96-result">';
		/* translators: %s: a person's name */
		$html .= '<h3 class="astro96-title">' . esc_html( sprintf( __( 'Numerology of %s', 'astro96-api' ), $name ) ) . '</h3>';
		$rows  = array();
		$names = array(
			'radical_number' => __( 'Radical (birth day) number', 'astro96-api' ),
			'destiny_number' => __( 'Destiny number', 'astro96-api' ),
			'name_number'    => __( 'Name number', 'astro96-api' ),
			'kua_number'     => __( 'Kua number', 'astro96-api' ),
		);
		foreach ( $names as $key => $label ) {
			$n = isset( $d[ $key ] ) && is_array( $d[ $key ] ) ? $d[ $key ] : array();
			if ( ! isset( $n['number'] ) ) {
				continue;
			}
			if ( isset( $n['ruling_planet'] ) ) {
				/* translators: %s: planet */
				$detail = sprintf( __( 'ruled by %s', 'astro96-api' ), $n['ruling_planet'] );
			} else {
				$detail = isset( $n['direction'] ) ? $n['direction'] . ( isset( $n['element'] ) ? ', ' . $n['element'] : '' ) : '';
			}
			$rows[ $label ] = $n['number'] . ( $detail ? ' (' . $detail . ')' : '' ) . ( isset( $n['calculation'] ) ? '. ' . $n['calculation'] : '' );
		}
		$k     = isset( $d['key_details'] ) && is_array( $d['key_details'] ) ? $d['key_details'] : array();
		$lists = array(
			'friendly_numbers'     => __( 'Friendly numbers', 'astro96-api' ),
			'unfavourable_numbers' => __( 'Numbers to avoid', 'astro96-api' ),
			'favourable_signs'     => __( 'Favourable signs', 'astro96-api' ),
		);
		foreach ( $lists as $key => $label ) {
			if ( ! empty( $k[ $key ] ) && is_array( $k[ $key ] ) ) {
				$rows[ $label ] = implode( ', ', array_map( 'strval', $k[ $key ] ) );
			}
		}
		return $html . '<table class="astro96-table"><tbody>' . self::rows( $rows ) . '</tbody></table>' . self::credit() . '</div>';
	}

	/**
	 * Kundli matching.
	 *
	 * @param array $d ayu-milan data.
	 * @return string
	 */
	public static function match( array $d ) {
		$a    = isset( $d['ashtakoot'] ) && is_array( $d['ashtakoot'] ) ? $d['ashtakoot'] : array();
		$html = '<div class="astro96-result">';
		if ( isset( $a['total'], $a['maximum'] ) ) {
			/* translators: 1: points, 2: maximum points */
			$html .= '<p class="astro96-score">' . esc_html( sprintf( __( '%1$s of %2$s gunas', 'astro96-api' ), $a['total'], $a['maximum'] ) ) . '</p>';
		}
		$who = static function ( $side ) use ( $d ) {
			$p = isset( $d[ $side ] ) && is_array( $d[ $side ] ) ? $d[ $side ] : array();
			return trim( ( isset( $p['moon_sign'] ) ? $p['moon_sign'] : '' ) . ', ' . ( isset( $p['nakshatra'] ) ? $p['nakshatra'] : '' ) . ( isset( $p['pada'] ) ? ' ' . __( 'pada', 'astro96-api' ) . ' ' . $p['pada'] : '' ), ', ' );
		};
		$html .= '<table class="astro96-table"><tbody>' . self::rows(
			array(
				__( 'Groom: Moon sign, nakshatra', 'astro96-api' ) => $who( 'groom' ),
				__( 'Bride: Moon sign, nakshatra', 'astro96-api' ) => $who( 'bride' ),
			)
		) . '</tbody></table>';
		if ( ! empty( $a['kootas'] ) && is_array( $a['kootas'] ) ) {
			$html .= '<div class="astro96-scroll"><table class="astro96-table"><thead><tr><th scope="col">' . esc_html__( 'Koota', 'astro96-api' ) . '</th><th scope="col">' . esc_html__( 'Score', 'astro96-api' ) . '</th><th scope="col">' . esc_html__( 'Notes', 'astro96-api' ) . '</th></tr></thead><tbody>';
			foreach ( $a['kootas'] as $k ) {
				$html .= '<tr><th scope="row">' . esc_html( isset( $k['name'] ) ? $k['name'] : '' ) . '</th><td>' . esc_html( ( isset( $k['score'] ) ? $k['score'] : '' ) . ' / ' . ( isset( $k['maximum'] ) ? $k['maximum'] : '' ) ) . '</td><td>' . esc_html( isset( $k['explanation'] ) ? $k['explanation'] : '' ) . '</td></tr>';
			}
			$html .= '</tbody></table></div>';
		}
		if ( ! empty( $d['manglik']['summary'] ) ) {
			$html .= '<h4>' . esc_html__( 'Manglik', 'astro96-api' ) . '</h4>' . self::paragraphs( $d['manglik']['summary'] );
		}
		return $html . self::credit() . '</div>';
	}

	/**
	 * Text with blank-line paragraphs.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function paragraphs( $text ) {
		$out = '';
		foreach ( preg_split( '/\n\s*\n/', (string) $text ) as $p ) {
			$p = trim( $p );
			if ( '' !== $p ) {
				$out .= '<p>' . esc_html( $p ) . '</p>';
			}
		}
		return $out;
	}

	/**
	 * The small credit line. A site may remove it with the `astro96_show_credit` filter.
	 *
	 * @return string
	 */
	private static function credit() {
		if ( ! apply_filters( 'astro96_show_credit', true ) ) {
			return '';
		}
		return '<p class="astro96-credit">' . esc_html__( 'Calculated by', 'astro96-api' ) . ' <a href="https://96astroapi.com" rel="noopener" target="_blank">96Astro API</a></p>';
	}
}
