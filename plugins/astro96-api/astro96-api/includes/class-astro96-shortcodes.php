<?php
/**
 * Shortcodes: [astro96_panchang], [astro96_horoscope], [astro96_kundli], [astro96_match].
 *
 * @package Astro96_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode handlers (also the blocks' render callbacks).
 */
class Astro96_Shortcodes {

	const SIGNS = array( 'aries', 'taurus', 'gemini', 'cancer', 'leo', 'virgo', 'libra', 'scorpio', 'sagittarius', 'capricorn', 'aquarius', 'pisces' );

	/** Hooks. */
	public static function init() {
		add_shortcode( 'astro96_panchang', array( __CLASS__, 'panchang' ) );
		add_shortcode( 'astro96_horoscope', array( __CLASS__, 'horoscope' ) );
		add_shortcode( 'astro96_kundli', array( __CLASS__, 'kundli' ) );
		add_shortcode( 'astro96_match', array( __CLASS__, 'match' ) );
		add_shortcode( 'astro96_western', array( __CLASS__, 'western' ) );
		add_shortcode( 'astro96_numerology', array( __CLASS__, 'numerology' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/** Register (not enqueue) the assets; a widget enqueues them when it is on the page. */
	public static function register_assets() {
		wp_register_style( 'astro96', ASTRO96_URL . 'assets/astro96.css', array(), ASTRO96_VERSION );
		wp_register_script( 'astro96', ASTRO96_URL . 'assets/astro96.js', array(), ASTRO96_VERSION, true );
		wp_localize_script(
			'astro96',
			'astro96',
			array(
				'rest' => esc_url_raw( rest_url( Astro96_Rest::NS ) ),
				'i18n' => array(
					'working'  => __( 'Calculating…', 'astro96-api' ),
					'noPlace'  => __( 'No match. Try the nearest city.', 'astro96-api' ),
					'failed'   => __( 'Something went wrong. Please try again.', 'astro96-api' ),
					'choose'   => __( 'Choose a place from the list.', 'astro96-api' ),
				),
			)
		);
	}

	/**
	 * Enqueue the style (and the script for forms).
	 *
	 * @param bool $script Also the forms' script.
	 */
	private static function assets( $script = false ) {
		if ( ! wp_style_is( 'astro96', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'astro96' );
		if ( $script ) {
			wp_enqueue_script( 'astro96' );
		}
	}

	/**
	 * The place a widget uses: its attributes, or the default from the settings.
	 *
	 * @param array $a Attributes.
	 * @return array{name:string,lat:float,lon:float,tz:string}
	 */
	private static function place( $a ) {
		$tz = ! empty( $a['tz'] ) && in_array( $a['tz'], timezone_identifiers_list(), true ) ? $a['tz'] : Astro96_Settings::get( 'timezone' );
		$ok = isset( $a['lat'], $a['lon'] ) && is_numeric( $a['lat'] ) && is_numeric( $a['lon'] );
		return array(
			'name' => ! empty( $a['place'] ) ? sanitize_text_field( $a['place'] ) : Astro96_Settings::get( 'place_name' ),
			'lat'  => $ok ? max( -90, min( 90, (float) $a['lat'] ) ) : (float) Astro96_Settings::get( 'latitude' ),
			'lon'  => $ok ? max( -180, min( 180, (float) $a['lon'] ) ) : (float) Astro96_Settings::get( 'longitude' ),
			'tz'   => $tz,
		);
	}

	/**
	 * Today's date at a place.
	 *
	 * @param string $tz IANA zone.
	 * @return string
	 */
	private static function today( $tz ) {
		return ( new DateTimeImmutable( 'now', new DateTimeZone( $tz ) ) )->format( 'Y-m-d' );
	}

	/**
	 * [astro96_panchang date="" place="" lat="" lon="" tz=""]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function panchang( $atts ) {
		self::assets();
		$a     = shortcode_atts( array( 'date' => '', 'place' => '', 'lat' => '', 'lon' => '', 'tz' => '' ), (array) $atts, 'astro96_panchang' );
		$place = self::place( $a );
		$date  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $a['date'] ) ? $a['date'] : self::today( $place['tz'] );
		$data  = Astro96_Client::call(
			'panchang',
			'daily-panchang',
			array(
				'date'      => $date,
				'timezone'  => $place['tz'],
				'latitude'  => round( $place['lat'], 4 ),
				'longitude' => round( $place['lon'], 4 ),
			),
			(int) Astro96_Settings::get( 'cache_hours' ) * HOUR_IN_SECONDS
		);
		return is_wp_error( $data ) ? Astro96_Render::error( $data ) : Astro96_Render::panchang( $data, $place['name'] );
	}

	/**
	 * [astro96_horoscope sign="aries" period="daily"]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function horoscope( $atts ) {
		self::assets();
		$a      = shortcode_atts( array( 'sign' => 'aries', 'period' => 'daily' ), (array) $atts, 'astro96_horoscope' );
		$sign   = in_array( strtolower( $a['sign'] ), self::SIGNS, true ) ? strtolower( $a['sign'] ) : 'aries';
		$period = in_array( $a['period'], array( 'daily', 'weekly', 'monthly', 'yearly' ), true ) ? $a['period'] : 'daily';
		$place  = self::place( array() );
		$data   = Astro96_Client::call(
			'predictions',
			'sign-horoscope-' . $period,
			array(
				'date'      => self::today( $place['tz'] ),
				'timezone'  => $place['tz'],
				'latitude'  => round( $place['lat'], 4 ),
				'longitude' => round( $place['lon'], 4 ),
				'sign'      => $sign,
			),
			(int) Astro96_Settings::get( 'cache_hours' ) * HOUR_IN_SECONDS
		);
		return is_wp_error( $data ) ? Astro96_Render::error( $data ) : Astro96_Render::horoscope( $data, $period );
	}

	/**
	 * Date, time and place fields for one birth.
	 *
	 * @param string $prefix Field name prefix ("", "groom_", "bride_").
	 * @param string $legend Fieldset legend.
	 * @return string
	 */
	private static function birth_fields( $prefix, $legend ) {
		$id   = wp_unique_id( 'astro96-' );
		$html = '<fieldset class="astro96-birth" data-prefix="' . esc_attr( $prefix ) . '"><legend>' . esc_html( $legend ) . '</legend>';
		$html .= '<p><label for="' . esc_attr( $id ) . '-d">' . esc_html__( 'Date of birth', 'astro96-api' ) . '</label><input id="' . esc_attr( $id ) . '-d" type="date" name="' . esc_attr( $prefix ) . 'date" required min="1800-01-01" max="2100-12-31" /></p>';
		$html .= '<p><label for="' . esc_attr( $id ) . '-t">' . esc_html__( 'Time of birth', 'astro96-api' ) . '</label><input id="' . esc_attr( $id ) . '-t" type="time" name="' . esc_attr( $prefix ) . 'time" required /></p>';
		$html .= '<p class="astro96-place"><label for="' . esc_attr( $id ) . '-p">' . esc_html__( 'Place of birth', 'astro96-api' ) . '</label><input id="' . esc_attr( $id ) . '-p" type="text" autocomplete="off" required placeholder="' . esc_attr__( 'Start typing a city', 'astro96-api' ) . '" aria-autocomplete="list" aria-controls="' . esc_attr( $id ) . '-l" /><ul id="' . esc_attr( $id ) . '-l" class="astro96-suggest" role="listbox" hidden></ul>';
		$html .= '<input type="hidden" name="' . esc_attr( $prefix ) . 'lat" /><input type="hidden" name="' . esc_attr( $prefix ) . 'lon" /><input type="hidden" name="' . esc_attr( $prefix ) . 'tz" /></p>';
		return $html . '</fieldset>';
	}

	/**
	 * [astro96_kundli style="north|south|east"]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function kundli( $atts ) {
		self::assets( true );
		$a     = shortcode_atts( array( 'style' => '' ), (array) $atts, 'astro96_kundli' );
		$style = in_array( $a['style'], array( 'north', 'south', 'east' ), true ) ? $a['style'] : Astro96_Settings::get( 'chart_style' );
		$id    = wp_unique_id( 'astro96-n-' );
		$html  = '<div class="astro96 astro96-kundli"><form class="astro96-form" data-action="kundli" data-style="' . esc_attr( $style ) . '" novalidate>';
		$html .= '<p><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Name (optional)', 'astro96-api' ) . '</label><input id="' . esc_attr( $id ) . '" type="text" name="name" maxlength="80" autocomplete="name" /></p>';
		$html .= self::birth_fields( '', __( 'Birth details', 'astro96-api' ) );
		$html .= '<p><button type="submit" class="astro96-button">' . esc_html__( 'Show kundli', 'astro96-api' ) . '</button></p></form>';
		return $html . '<div class="astro96-output" aria-live="polite"></div></div>';
	}

	/**
	 * A one-person birth form posting to an action, with a name field.
	 *
	 * @param string $action   REST action.
	 * @param string $css      Wrapper class.
	 * @param string $button   Button text.
	 * @param bool   $required Whether the name is required.
	 * @return string
	 */
	private static function person_form( $action, $css, $button, $required ) {
		self::assets( true );
		$id    = wp_unique_id( 'astro96-n-' );
		$label = $required ? __( 'Full name', 'astro96-api' ) : __( 'Name (optional)', 'astro96-api' );
		$html  = '<div class="astro96 ' . esc_attr( $css ) . '"><form class="astro96-form" data-action="' . esc_attr( $action ) . '" novalidate>';
		$html .= '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input id="' . esc_attr( $id ) . '" type="text" name="name" maxlength="80" autocomplete="name"' . ( $required ? ' required' : '' ) . ' /></p>';
		$html .= self::birth_fields( '', __( 'Birth details', 'astro96-api' ) );
		$html .= '<p><button type="submit" class="astro96-button">' . esc_html( $button ) . '</button></p></form>';
		return $html . '<div class="astro96-output" aria-live="polite"></div></div>';
	}

	/**
	 * [astro96_western]: a Western natal wheel with the Big Three.
	 *
	 * @return string
	 */
	public static function western() {
		return self::person_form( 'western', 'astro96-western', __( 'Show birth chart', 'astro96-api' ), false );
	}

	/**
	 * [astro96_numerology]: radical, destiny, name and Kua numbers.
	 *
	 * @return string
	 */
	public static function numerology() {
		return self::person_form( 'numerology', 'astro96-numerology', __( 'Show numerology', 'astro96-api' ), true );
	}

	/**
	 * [astro96_match]
	 *
	 * @return string
	 */
	public static function match() {
		self::assets( true );
		$html  = '<div class="astro96 astro96-match"><form class="astro96-form" data-action="match" novalidate><div class="astro96-columns">';
		$html .= self::birth_fields( 'groom_', __( 'Groom', 'astro96-api' ) );
		$html .= self::birth_fields( 'bride_', __( 'Bride', 'astro96-api' ) );
		$html .= '</div><p><button type="submit" class="astro96-button">' . esc_html__( 'Match kundlis', 'astro96-api' ) . '</button></p></form>';
		return $html . '<div class="astro96-output" aria-live="polite"></div></div>';
	}
}
