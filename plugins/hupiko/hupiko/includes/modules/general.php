<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_General {

	public static function init() {
		if ( hupiko_on( 'hupiko_general_login_email_label' ) ) {

			add_action( 'login_init', array( __CLASS__, 'hook_login_label' ) );
		}

		$reply_to = sanitize_email( get_option( 'hupiko_general_reply_to', '' ) );
		if ( $reply_to && is_email( $reply_to ) ) {
			add_filter( 'woocommerce_email_headers', array( __CLASS__, 'reply_to_header' ), 10, 3 );
		}

		if ( hupiko_on( 'hupiko_general_mail_template' ) ) {

			add_filter( 'wp_mail', array( __CLASS__, 'wrap_mail_in_wc_template' ), 999 );
		}

		add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_general_brand_color', array( __CLASS__, 'sanitize_brand_color' ), 10, 3 );
	}

	public static function sanitize_brand_color( $value, $option, $raw_value ) {
		$color = sanitize_hex_color( trim( (string) $raw_value ) );
		return $color ? $color : '#66cc00';
	}

	public static function hook_login_label() {
		add_filter( 'gettext', array( __CLASS__, 'login_label' ), 20, 3 );
	}

	public static function login_label( $translated_text, $text, $domain ) {
		if ( 'default' !== $domain || ( 'Username or Email Address' !== $text && 'Username' !== $text ) ) {
			return $translated_text;
		}

		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no state change.
		if ( in_array( $action, array( 'register', 'lostpassword', 'resetpass', 'rp' ), true ) ) {
			return $translated_text;
		}
		return __( 'E-Mail', 'hupiko' );
	}

	public static function reply_to_header( $headers, $email_id = '', $order = null ) {

		if ( in_array( (string) $email_id, array( 'new_order', 'cancelled_order', 'failed_order' ), true ) ) {
			return $headers;
		}
		$reply_to = sanitize_email( get_option( 'hupiko_general_reply_to', '' ) );
		$headers  = preg_replace( '/Reply-To:.*\r?\n/i', '', (string) $headers );
		$headers .= "Reply-To: {$reply_to}\r\n";
		return $headers;
	}

	public static function wrap_mail_in_wc_template( $args ) {
		if ( ! function_exists( 'WC' ) || ! is_array( $args ) ) {
			return $args;
		}
		$message = isset( $args['message'] ) ? (string) $args['message'] : '';
		if ( '' === trim( $message ) ) {
			return $args;
		}

		if ( preg_match( '/id="(template_header|template_container|wrapper)"|class="wc-content"|<!doctype|<html[\s>]/i', $message ) ) {
			return $args;
		}

		$headers = isset( $args['headers'] ) ? $args['headers'] : array();
		if ( is_string( $headers ) ) {
			$headers = preg_split( '/\r\n|\r|\n/', $headers );
		}
		$headers = array_values( array_filter( array_map( 'trim', (array) $headers ) ) );

		$has_html_content_type = false;
		foreach ( $headers as $header ) {
			if ( 0 === stripos( $header, 'Content-Type:' ) ) {
				if ( false === stripos( $header, 'text/html' ) ) {
					return $args;
				}
				$has_html_content_type = true;
			}
		}

		$declared_html = $has_html_content_type;
		if ( ! $declared_html ) {
			$declared_html = ( false !== stripos( (string) apply_filters( 'wp_mail_content_type', 'text/plain' ), 'text/html' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- reads the core wp_mail_content_type filter.
		}
		$is_html_body = $declared_html && (bool) preg_match(
			'/<(p|br|div|table|tr|td|th|h[1-6]|ul|ol|li|blockquote|span|a|img|strong|em|b|i|u|hr)(\s[^>]*)?\/?>/i',
			$message
		);

		if ( $is_html_body ) {

			$preserved = array();
			$message   = preg_replace_callback(
				'#<(pre|code)\b[^>]*>.*?</\1>#is',
				function ( $m ) use ( &$preserved ) {
					$preserved[] = $m[0];
					return '%%HUPIKO_PRE_' . ( count( $preserved ) - 1 ) . '%%';
				},
				$message
			);
			$message = str_replace( array( "\r\n", "\r", "\n" ), ' ', $message );
			$message = str_replace( array( '<p><br></p>', '<p>&nbsp;</p>' ), '', $message );
			if ( $preserved ) {
				$message = preg_replace_callback(
					'#%%HUPIKO_PRE_(\d+)%%#',
					function ( $m ) use ( $preserved ) {
						return isset( $preserved[ (int) $m[1] ] ) ? $preserved[ (int) $m[1] ] : '';
					},
					$message
				);
			}
		} else {

			$message = preg_replace( '#<(https?://[^>\s]+)>#', '$1', $message );
			$message = esc_html( $message );

			$entity_tokens = array(
				'&quot;' => "\x01",
				'&#039;' => "\x02",
				'&lt;'   => "\x03",
				'&gt;'   => "\x04",
			);
			$message = strtr( $message, $entity_tokens );
			$message = make_clickable( $message );
			$message = strtr( $message, array_flip( $entity_tokens ) );
			$message = nl2br( $message );
		}

		$heading  = isset( $args['subject'] ) && '' !== trim( (string) $args['subject'] ) ? (string) $args['subject'] : __( 'Notification', 'hupiko' );
		$stripped = trim( (string) preg_replace( '/^\[[^\]]*\]\s*/', '', $heading ) );
		if ( '' !== $stripped ) {
			$heading = $stripped;
		}

		static $mailer = null, $styler = null;
		if ( null === $mailer ) {
			$mailer = WC()->mailer();
			$emails = $mailer->get_emails();
			$styler = isset( $emails['WC_Email_Customer_Note'] ) ? $emails['WC_Email_Customer_Note'] : current( $emails );
		}

		$wrapped         = $mailer->wrap_message( $heading, $message );
		$args['message'] = $styler ? $styler->style_inline( $wrapped ) : $wrapped;

		if ( ! $has_html_content_type ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		}
		$args['headers'] = $headers;

		return $args;
	}

	public static function settings_fields() {
		if ( 'general' !== Hupiko_Settings::current_section() ) {
			return array();
		}

		return array(
			array(
				'title' => __( 'General', 'hupiko' ),
				'type'  => 'title',
				'id'    => 'hupiko_general_section',
			),
			array(
				'title'    => __( 'Brand color', 'hupiko' ),
				'desc'     => __( 'The accent color Hupiko uses on the storefront (buttons, cards, focus rings).', 'hupiko' ),
				'hupiko_more' => __( 'The accent color Hupiko uses on the storefront: return timeline, address and coupon cards, form focus rings and buttons. Default is the Hupiko green (#66cc00). Pick your own brand color and every Hupiko highlight follows it (the hover tone is derived automatically).', 'hupiko' ),
				'desc_tip' => false,
				'id'       => 'hupiko_general_brand_color',
				'type'     => 'text',
				'default'  => '#66cc00',
				'css'      => 'width:120px;',
				'class'    => 'hupiko-color-field',
				'custom_attributes' => array( 'data-default-color' => '#66cc00' ),
			),
			array(
				'title'   => __( 'Corner style', 'hupiko' ),
				'desc'    => __( 'How rounded the corners of Hupiko\'s storefront cards, buttons and badges are.', 'hupiko' ),
				'hupiko_more' => __( 'How rounded the Hupiko storefront components are (deal cards, coupon cards, buttons, badges). Pick what matches your theme: "Square" for sharp-edged themes, "Rounded" is the default soft look, "Fully rounded" gives pill-shaped buttons and extra round cards.', 'hupiko' ),
				'id'      => 'hupiko_general_corner_style',
				'type'    => 'select',
				'default' => 'rounded',
				'options' => array(
					'sharp'   => __( 'Square', 'hupiko' ),
					'rounded' => __( 'Rounded', 'hupiko' ),
					'pill'    => __( 'Fully rounded', 'hupiko' ),
				),
			),
			array(
				'title'   => __( 'Login form username label', 'hupiko' ),
				'desc'     => __( 'Change to "E-Mail"', 'hupiko' ),
				'desc_tip' => __( 'The "Username or Email Address" label on the login form is shown as "E-Mail".', 'hupiko' ),
				'id'      => 'hupiko_general_login_email_label',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'    => __( 'Email Reply-To address', 'hupiko' ),
				'desc'     => __( 'The address replies to WooCommerce emails will go to.', 'hupiko' ),
				'hupiko_more' => __( 'E.g. if the customer replies to an order email, the reply lands at this address. New order notifications sent to the admin are not touched: replying to them always writes to the customer. If left empty, it is not changed.', 'hupiko' ),
				'id'       => 'hupiko_general_reply_to',
				'type'     => 'email',
				'default'  => '',
				'css'      => 'min-width:300px;',
				'desc_tip' => false,
			),
			array(
				'title'    => __( 'WooCommerce template for site emails', 'hupiko' ),
				'desc'     => __( 'Send all site emails with the store template', 'hupiko' ),
				'desc_tip' => __( 'Non-WooCommerce emails are also sent with the store\'s email template.', 'hupiko' ),
				'hupiko_more' => __( 'Non-WooCommerce emails such as comment notifications, password resets and form plugins are also sent wrapped in the store\'s email template (color and heading settings come from WooCommerce > Settings > Emails). Emails that carry their own design are left untouched.', 'hupiko' ),
				'id'       => 'hupiko_general_mail_template',
				'type'     => 'checkbox',
				'default'  => 'no',
			),

			Hupiko_Change_Log::settings_field(),
			array(
				'title'    => __( 'Remove data on uninstall', 'hupiko' ),
				'desc'     => __( 'Clean up all Hupiko data when the plugin is deleted', 'hupiko' ),
				'desc_tip' => __( 'All Hupiko settings are removed when the plugin is deleted; data on orders is kept.', 'hupiko' ),
				'hupiko_more' => __( 'When enabled, all Hupiko settings and data calculated for products are removed when the plugin is <strong>deleted</strong> from WordPress (not when deactivated). Data stored on orders is kept in all cases. Removed: settings, scheduled tasks and data calculated for products (discount rate, sales counters). When disabled, no data is touched and you continue where you left off after reinstalling. Data on orders (agreement evidence, shipment tracking, neighborhood, tax number) is never deleted, as legal proof.', 'hupiko' ),
				'id'       => 'hupiko_general_remove_data_on_uninstall',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_general_section',
			),
		);
	}
}
