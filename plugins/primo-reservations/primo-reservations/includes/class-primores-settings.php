<?php
defined( 'ABSPATH' ) || exit;

class Primores_Settings {

	public static function defaults() {
		$dinner = array( array( 'start' => '17:00', 'end' => '21:00' ) );
		return array(
			'restaurant_name'  => get_bloginfo( 'name' ),
			'notify_email'     => get_option( 'admin_email' ),
			'phone'            => '',
			// 0 = Sunday … 6 = Saturday. Each day: list of service periods (start = first seating, end = last seating).
			'hours'            => array(
				0 => $dinner, 1 => array(), 2 => $dinner, 3 => $dinner,
				4 => $dinner, 5 => array( array( 'start' => '17:00', 'end' => '21:30' ) ),
				6 => array( array( 'start' => '17:00', 'end' => '21:30' ) ),
			),
			'interval'         => 15,
			'duration_small'   => 90,   // parties 1–2
			'duration_medium'  => 105,  // parties 3–4
			'duration_large'   => 120,  // parties 5+
			'max_party_online' => 8,
			'max_covers_slot'  => 0,    // 0 = no pacing limit
			'window_days'      => 60,
			'min_notice'       => 60,   // minutes
			'guest_emails'     => 1,
			'staff_emails'     => 1,
			'booking_message'  => '',
			'optin_enabled'    => 1,
			'optin_label'      => '',  // Blank = "Email me news and special offers from {restaurant}".
			'colors'           => array(),
			'app_icon'         => 0,    // Attachment ID for the iPad Home Screen icon. 0 = use the Site Icon.
		);
	}

	public static function all() {
		$saved = get_option( 'primores_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/** Booking-form colours editable in Settings: key => [group, label, CSS variable]. */
	public static function color_fields() {
		return array(
			'accent'           => array( 'General', __( 'Accent (links, highlights, date badges)', 'primo-reservations' ), '--hlb-accent' ),
			'text'             => array( 'General', __( 'Text', 'primo-reservations' ), '--hlb-ink' ),
			'bg'               => array( 'General', __( 'Form background', 'primo-reservations' ), '--hlb-bg' ),
			'btn_bg'           => array( 'Buttons', __( 'Background', 'primo-reservations' ), '--hlb-btn-bg' ),
			'btn_color'        => array( 'Buttons', __( 'Text', 'primo-reservations' ), '--hlb-btn-color' ),
			'btn_bg_hover'     => array( 'Buttons', __( 'Background on hover', 'primo-reservations' ), '--hlb-btn-bg-hover' ),
			'btn_color_hover'  => array( 'Buttons', __( 'Text on hover', 'primo-reservations' ), '--hlb-btn-color-hover' ),
			'btn_bg_active'    => array( 'Buttons', __( 'Background when pressed (active)', 'primo-reservations' ), '--hlb-btn-bg-active' ),
			'btn_color_active' => array( 'Buttons', __( 'Text when pressed (active)', 'primo-reservations' ), '--hlb-btn-color-active' ),
			'slot_bg'          => array( 'Time buttons', __( 'Background', 'primo-reservations' ), '--hlb-slot-bg' ),
			'slot_color'       => array( 'Time buttons', __( 'Text', 'primo-reservations' ), '--hlb-slot-color' ),
			'slot_border'      => array( 'Time buttons', __( 'Border', 'primo-reservations' ), '--hlb-slot-border' ),
			'slot_bg_hover'    => array( 'Time buttons', __( 'Background on hover', 'primo-reservations' ), '--hlb-slot-bg-hover' ),
			'slot_color_hover' => array( 'Time buttons', __( 'Text on hover', 'primo-reservations' ), '--hlb-slot-color-hover' ),
			'slot_bg_on'       => array( 'Time buttons', __( 'Background when selected / pressed (active)', 'primo-reservations' ), '--hlb-slot-bg-on' ),
			'slot_color_on'    => array( 'Time buttons', __( 'Text when selected / pressed (active)', 'primo-reservations' ), '--hlb-slot-color-on' ),
		) + (array) apply_filters( 'primores_color_fields', array() );
	}

	/** CSS for the colours saved in Settings (Elementor widget settings still win, being more specific). */
	public static function colors_css() {
		$c    = (array) self::get( 'colors' );
		$vars = '';
		foreach ( self::color_fields() as $k => $f ) {
			if ( ! empty( $c[ $k ] ) && sanitize_hex_color( $c[ $k ] ) ) {
				$vars .= $f[2] . ':' . $c[ $k ] . ';';
			}
		}
		return $vars ? '.hlb-wrap,.hlb-manage{' . $vars . '}' : '';
	}

	/**
	 * Turn "a@x.com, b@y.com; c@z.com" (commas, semicolons, spaces or new lines) into a list of valid, unique addresses (max 10).
	 * Pass $invalid to collect anything that isn't an email address.
	 */
	public static function split_emails( $raw, &$invalid = null ) {
		$invalid = array();
		$out     = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
			$email = sanitize_email( $part );
			if ( $email && is_email( $email ) ) {
				if ( ! isset( $out[ strtolower( $email ) ] ) ) {
					$out[ strtolower( $email ) ] = $email;
				}
			} else {
				$invalid[] = sanitize_text_field( $part );
			}
		}
		return array_slice( array_values( $out ), 0, 10 );
	}

	/** Staff notification addresses from Settings, as a list. */
	public static function notify_emails() {
		return self::split_emails( self::get( 'notify_email' ) );
	}

	/** Wording for the marketing checkbox. */
	public static function optin_label() {
		$l = trim( (string) self::get( 'optin_label' ) );
		/* translators: %s: restaurant name */
		return $l ? $l : sprintf( __( 'Email me news and special offers from %s', 'primo-reservations' ), self::get( 'restaurant_name' ) );
	}

	public static function duration_for( $party ) {
		$s = self::all();
		if ( $party <= 2 ) {
			return (int) $s['duration_small'];
		}
		if ( $party <= 4 ) {
			return (int) $s['duration_medium'];
		}
		return (int) $s['duration_large'];
	}

	/** Validate a HH:MM string, returning it or ''. */
	public static function clean_time( $t ) {
		$t = trim( (string) $t );
		if ( preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)(:\d\d)?$/', $t, $m ) ) {
			return sprintf( '%02d:%02d', $m[1], $m[2] );
		}
		return '';
	}

	public static function clean_date( $d ) {
		$d = trim( (string) $d );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
			$parts = explode( '-', $d );
			if ( checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ) {
				return $d;
			}
		}
		return '';
	}

	public static function sanitize( $input ) {
		$d   = self::defaults();
		$out = array();
		$out['restaurant_name']  = sanitize_text_field( $input['restaurant_name'] ?? $d['restaurant_name'] );
		$out['notify_email']     = implode( ', ', self::split_emails( $input['notify_email'] ?? '' ) );
		$out['phone']            = sanitize_text_field( $input['phone'] ?? '' );
		$out['booking_message']  = sanitize_textarea_field( $input['booking_message'] ?? '' );
		$out['interval']         = in_array( (int) ( $input['interval'] ?? 15 ), array( 10, 15, 20, 30 ), true ) ? (int) $input['interval'] : 15;
		foreach ( array( 'duration_small', 'duration_medium', 'duration_large' ) as $k ) {
			$out[ $k ] = max( 15, min( 600, (int) ( $input[ $k ] ?? $d[ $k ] ) ) );
		}
		$out['max_party_online'] = max( 1, min( 100, (int) ( $input['max_party_online'] ?? 8 ) ) );
		$out['max_covers_slot']  = max( 0, min( 1000, (int) ( $input['max_covers_slot'] ?? 0 ) ) );
		$out['window_days']      = max( 1, min( 365, (int) ( $input['window_days'] ?? 60 ) ) );
		$out['min_notice']       = max( 0, min( 10080, (int) ( $input['min_notice'] ?? 60 ) ) );
		$out['guest_emails']     = empty( $input['guest_emails'] ) ? 0 : 1;
		$out['staff_emails']     = empty( $input['staff_emails'] ) ? 0 : 1;
		$out['optin_enabled']    = empty( $input['optin_enabled'] ) ? 0 : 1;
		$out['optin_label']      = mb_substr( sanitize_text_field( $input['optin_label'] ?? '' ), 0, 200 );
		$icon                    = absint( $input['app_icon'] ?? 0 );
		$out['app_icon']         = $icon && wp_attachment_is_image( $icon ) ? $icon : 0;
		$out['colors']           = array();
		foreach ( array_keys( self::color_fields() ) as $k ) {
			$v = sanitize_hex_color( trim( (string) ( $input['colors'][ $k ] ?? '' ) ) );
			if ( $v ) {
				$out['colors'][ $k ] = $v;
			}
		}

		$out['hours'] = array();
		for ( $day = 0; $day <= 6; $day++ ) {
			$out['hours'][ $day ] = array();
			$periods = $input['hours'][ $day ] ?? array();
			if ( ! is_array( $periods ) ) {
				continue;
			}
			foreach ( $periods as $p ) {
				$start = self::clean_time( $p['start'] ?? '' );
				$end   = self::clean_time( $p['end'] ?? '' );
				if ( $start && $end && $end >= $start ) {
					$out['hours'][ $day ][] = array( 'start' => $start, 'end' => $end );
				}
			}
		}
		return $out;
	}
}
