<?php
/**
 * Settings storage, defaults and sanitizing.
 *
 * @package Magna_Website_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes the single settings option.
 */
class Magna_WSC_Settings {

	const OPTION   = 'magna_wsc_settings';
	const MAX_FAQS = 20;

	/**
	 * Default settings. Text defaults are translated at read time.
	 *
	 * @return array
	 */
	public static function defaults() {
		$week = array();
		for ( $day = 0; $day <= 6; $day++ ) {
			$week[ $day ] = array(
				'on'    => ( $day >= 1 && $day <= 5 ) ? 1 : 0,
				'open'  => '09:00',
				'close' => '17:00',
			);
		}
		return array(
			'enabled'             => 1,
			'business_name'       => get_bloginfo( 'name' ),
			'title'               => __( 'Chat with us', 'magna-website-chat' ),
			'greeting'            => __( 'Hi there! How can we help today? Pick a quick answer below or type your question.', 'magna-website-chat' ),
			'reply_time'          => __( 'We usually reply in a few minutes.', 'magna-website-chat' ),
			'away_message'        => __( 'We are away right now. Leave your message and email address and we will get back to you as soon as we are open.', 'magna-website-chat' ),
			'thanks_message'      => __( 'Thanks! Your message is in. A real person will reply here, and by email if you left one.', 'magna-website-chat' ),
			'phone'               => '',
			'public_email'        => '',
			'accent'              => '#1f4fd8',
			'position'            => 'right',
			'show_mobile'         => 1,
			'use_hours'           => 1,
			'hours'               => $week,
			'offline_mode'        => 'message',
			'contact_mode'        => 'optional',
			'ask_phone'           => 0,
			'faqs'                => array(
				array(
					'q' => __( 'What are your hours?', 'magna-website-chat' ),
					'a' => '{hours}',
					'k' => __( 'hours, open, close, time', 'magna-website-chat' ),
				),
			),
			'notify'              => 1,
			'notify_email'        => get_option( 'admin_email' ),
			'email_replies'       => 1,
			'consent_note'        => __( 'We only use your details to answer your message.', 'magna-website-chat' ),
			'hide_paths'          => '',
			'retention_days'      => 0,
			'delete_on_uninstall' => 0,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function value( $key ) {
		$all = self::get();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Cleans a HH:MM time.
	 *
	 * @param mixed  $raw      Raw value.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	public static function clean_time( $raw, $fallback ) {
		$raw = trim( (string) $raw );
		if ( preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $raw, $m ) ) {
			return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
		}
		if ( '24:00' === $raw ) {
			return '24:00';
		}
		return $fallback;
	}

	/**
	 * Cleans the quick answers list.
	 *
	 * @param mixed $rows Raw rows.
	 * @return array
	 */
	public static function clean_faqs( $rows ) {
		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$q = isset( $row['q'] ) ? mb_substr( sanitize_text_field( $row['q'] ), 0, 80 ) : '';
			$a = isset( $row['a'] ) ? mb_substr( sanitize_textarea_field( $row['a'] ), 0, 1000 ) : '';
			$k = isset( $row['k'] ) ? mb_substr( sanitize_text_field( $row['k'] ), 0, 200 ) : '';
			if ( '' === $q || '' === $a ) {
				continue;
			}
			$out[] = array(
				'q' => $q,
				'a' => $a,
				'k' => $k,
			);
			if ( count( $out ) >= self::MAX_FAQS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Sanitize callback for register_setting().
	 *
	 * @param mixed $input Raw form input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$out      = array();

		foreach ( array( 'business_name', 'title', 'reply_time', 'phone' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? mb_substr( sanitize_text_field( $input[ $key ] ), 0, 120 ) : $defaults[ $key ];
		}
		foreach ( array( 'greeting', 'away_message', 'thanks_message', 'consent_note' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? mb_substr( sanitize_textarea_field( $input[ $key ] ), 0, 500 ) : $defaults[ $key ];
		}
		if ( '' === $out['title'] ) {
			$out['title'] = $defaults['title'];
		}
		if ( '' === $out['greeting'] ) {
			$out['greeting'] = $defaults['greeting'];
		}

		foreach ( array( 'enabled', 'show_mobile', 'use_hours', 'ask_phone', 'notify', 'email_replies', 'delete_on_uninstall' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$email               = isset( $input['public_email'] ) ? sanitize_email( $input['public_email'] ) : '';
		$out['public_email'] = is_email( $email ) ? $email : '';
		$email               = isset( $input['notify_email'] ) ? sanitize_email( $input['notify_email'] ) : '';
		$out['notify_email'] = is_email( $email ) ? $email : get_option( 'admin_email' );

		$accent        = isset( $input['accent'] ) ? sanitize_hex_color( $input['accent'] ) : '';
		$out['accent'] = $accent ? $accent : $defaults['accent'];

		$out['position']     = ( isset( $input['position'] ) && 'left' === $input['position'] ) ? 'left' : 'right';
		$out['offline_mode'] = ( isset( $input['offline_mode'] ) && 'hide' === $input['offline_mode'] ) ? 'hide' : 'message';
		$out['contact_mode'] = ( isset( $input['contact_mode'] ) && 'before' === $input['contact_mode'] ) ? 'before' : 'optional';

		$out['hours'] = array();
		for ( $day = 0; $day <= 6; $day++ ) {
			$row                  = ( isset( $input['hours'][ $day ] ) && is_array( $input['hours'][ $day ] ) ) ? $input['hours'][ $day ] : array();
			$out['hours'][ $day ] = array(
				'on'    => empty( $row['on'] ) ? 0 : 1,
				'open'  => self::clean_time( isset( $row['open'] ) ? $row['open'] : '', '09:00' ),
				'close' => self::clean_time( isset( $row['close'] ) ? $row['close'] : '', '17:00' ),
			);
		}

		$out['faqs'] = self::clean_faqs( isset( $input['faqs'] ) ? $input['faqs'] : array() );

		$paths = isset( $input['hide_paths'] ) ? explode( "\n", sanitize_textarea_field( $input['hide_paths'] ) ) : array();
		$clean = array();
		foreach ( $paths as $path ) {
			$path = trim( $path );
			if ( '' !== $path && '/' === $path[0] ) {
				$clean[] = mb_substr( $path, 0, 200 );
			}
		}
		$out['hide_paths'] = implode( "\n", array_slice( array_unique( $clean ), 0, 50 ) );

		$days                  = isset( $input['retention_days'] ) ? absint( $input['retention_days'] ) : 0;
		$out['retention_days'] = min( 3650, $days );

		return $out;
	}
}
