<?php
/**
 * Front-end shortcodes: [cheyytec_opening_hours] and [cheyytec_open_now].
 *
 * @package CheyytecBusinessHoursOpenNow
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cheyytec_BHO_Shortcode
 */
class Cheyytec_BHO_Shortcode {

	/**
	 * Hook registration into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_shortcode( 'cheyytec_opening_hours', array( __CLASS__, 'render_table' ) );
		add_shortcode( 'cheyytec_open_now', array( __CLASS__, 'render_badge' ) );
	}

	/**
	 * Register the front-end stylesheet.
	 */
	public static function register_assets() {
		wp_register_style( 'bho', CHEYYTEC_BHO_URL . 'assets/css/cheyytec-bho.css', array(), CHEYYTEC_BHO_VERSION );
	}

	/**
	 * Current weekday number (1-7, Monday-Sunday) in the site timezone.
	 *
	 * @return int
	 */
	private static function today_number() {
		return (int) current_datetime()->format( 'N' );
	}

	/**
	 * Format a stored HH:MM value using the site's time format.
	 *
	 * @param string $hm Time as HH:MM.
	 * @return string Localised time, or empty string when invalid.
	 */
	private static function format_time( $hm ) {
		if ( ! preg_match( '/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $hm, $m ) ) {
			return '';
		}
		$dt = current_datetime()->setTime( (int) $m[1], (int) $m[2] );
		return wp_date( get_option( 'time_format' ), $dt->getTimestamp() );
	}

	/**
	 * Decide whether the business is open at the current moment.
	 *
	 * @param array $atts Optional shortcode attributes (e.g. location).
	 * @return bool
	 */
	public static function is_cheyytec_open_now( $atts = array() ) {
		/**
		 * Filters the weekly schedule used for the open/closed decision.
		 *
		 * @param array $hours Weekly schedule.
		 * @param array $atts  Shortcode attributes.
		 */
		$hours = apply_filters( 'cheyytec_bho_schedule', Cheyytec_BHO_Settings::get_hours(), $atts );
		$today = self::today_number();
		$row   = isset( $hours[ $today ] ) ? $hours[ $today ] : array();

		if ( ! empty( $row['closed'] ) || empty( $row['open'] ) || empty( $row['close'] ) ) {
			$open = false;
		} else {
			$now = current_datetime()->format( 'H:i' );

			// Simple same-day window; closing time must be later than opening time.
			$open = ( $row['open'] <= $now && $now < $row['close'] );
		}

		/**
		 * Filters the final open/closed state (e.g. holiday overrides).
		 *
		 * @param bool  $open Whether the business is open now.
		 * @param array $atts Shortcode attributes.
		 */
		return (bool) apply_filters( 'cheyytec_bho_is_open', $open, $atts );
	}

	/**
	 * Render the weekly schedule table.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML markup.
	 */
	public static function render_table( $atts ) {
		$atts = shortcode_atts(
			array(
				'location' => '',
			),
			$atts,
			'cheyytec_opening_hours'
		);

		wp_enqueue_style( 'bho' );

		/** This filter is documented in includes/class-cheyytec-bho-shortcode.php */
		$hours = apply_filters( 'cheyytec_bho_schedule', Cheyytec_BHO_Settings::get_hours(), $atts );
		$days  = Cheyytec_BHO_Settings::days();
		$today = self::today_number();

		ob_start();
		echo '<table class="cheyytec-bho-hours">';
		echo '<tbody>';
		foreach ( $days as $num => $label ) {
			$row       = $hours[ $num ];
			$row_class = ( $num === $today ) ? 'cheyytec-bho-row cheyytec-bho-today' : 'cheyytec-bho-row';

			if ( ! empty( $row['closed'] ) || '' === self::format_time( $row['open'] ) || '' === self::format_time( $row['close'] ) ) {
				$value = '<span class="cheyytec-bho-closed-label">' . esc_html__( 'Closed', 'cheyytec-business-hours-open-now' ) . '</span>';
			} else {
				$value = esc_html( self::format_time( $row['open'] ) . ' – ' . self::format_time( $row['close'] ) );
			}

			echo '<tr class="' . esc_attr( $row_class ) . '">';
			echo '<th scope="row" class="cheyytec-bho-day">' . esc_html( $label ) . '</th>';
			echo '<td class="cheyytec-bho-time">' . wp_kses_post( $value ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody>';
		echo '</table>';

		return ob_get_clean();
	}

	/**
	 * Render the live "Open now / Closed" badge.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML markup.
	 */
	public static function render_badge( $atts ) {
		$atts = shortcode_atts(
			array(
				'open_text'   => __( 'Open now', 'cheyytec-business-hours-open-now' ),
				'closed_text' => __( 'Closed', 'cheyytec-business-hours-open-now' ),
				'location'    => '',
			),
			$atts,
			'cheyytec_open_now'
		);

		wp_enqueue_style( 'bho' );

		$open  = self::is_cheyytec_open_now( $atts );
		$class = $open ? 'cheyytec-bho-badge cheyytec-bho-badge-open' : 'cheyytec-bho-badge cheyytec-bho-badge-closed';
		$label = $open ? $atts['open_text'] : $atts['closed_text'];

		return '<span class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
	}
}
