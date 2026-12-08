<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles gift card email delivery and scheduled sending.
 */
class Wpcgc_Delivery_Engine {

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		add_action( 'wpcgc_process_scheduled_deliveries', [ __CLASS__, 'process_scheduled' ] );
		add_action( 'wpcgc_deliver_card', [ __CLASS__, 'deliver' ], 10, 1 );

		// Register WC_Email class
		add_filter( 'woocommerce_email_classes', [ __CLASS__, 'register_email_class' ] );
	}

	/**
	 * Register gift card delivery email with WooCommerce.
	 *
	 * @param array $emails Existing email classes.
	 *
	 * @return array
	 */
	public static function register_email_class( $emails ) {
		require_once WPCGC_DIR . 'includes/class-wpcgc-email-gift-card.php';
		require_once WPCGC_DIR . 'includes/class-wpcgc-email-reminder.php';

		$emails['Wpcgc_Email_Gift_Card'] = new Wpcgc_Email_Gift_Card();
		$emails['Wpcgc_Email_Reminder']  = new Wpcgc_Email_Reminder();

		return $emails;
	}

	/**
	 * Send the gift card email to the recipient via WooCommerce email system.
	 *
	 * @param int $card_id Card ID.
	 *
	 * @return bool
	 */
	public static function deliver( $card_id ) {
		$card = Wpcgc_Card_Manager::get( $card_id );

		if ( ! $card || empty( $card->recipient_email ) ) {
			return false;
		}

		// Ensure WC mailer and all registered email classes are initialized
		WC()->mailer();

		// Fire the action that triggers WC_Email::trigger()
		do_action( 'wpcgc_send_card_email', $card_id );

		// Check if delivery was marked by the email class
		$updated_card = Wpcgc_Card_Manager::get( $card_id );

		return ! empty( $updated_card->delivered_at );
	}

	/**
	 * Process scheduled deliveries (cron).
	 */
	public static function process_scheduled() {
		global $wpdb;

		$table = Wpcgc_Install::cards_table();
		$now   = current_time( 'mysql', true );

		// Find cards that need delivery
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$cards = $wpdb->get_results( $wpdb->prepare(
			"SELECT id FROM {$table} WHERE delivery_date IS NOT NULL AND delivery_date <= %s AND delivered_at IS NULL AND status = 'active' LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$now
		) );

		foreach ( $cards as $card ) {
			self::deliver( $card->id );
		}
	}

	/**
	 * Render email HTML from template.
	 *
	 * @param object $card Card object.
	 *
	 * @return string
	 */
	public static function render_email( $card ) {
		$code        = Wpcgc_Card_Manager::format_code( $card->code );
		$settings    = get_option( 'wpcgc_settings', [] );
		$brand_color = $settings['brand_color'] ?? '#6366f1';
		$logo_url    = $settings['logo_url'] ?? '';
		$shop_name   = get_bloginfo( 'name' );
		$balance     = wc_price( $card->current_balance, [ 'currency' => $card->currency ] );

		// QR code as inline base64 image (no external image dependency in emails)
		$qr_data = site_url( '?wpcgc_redeem=' . rawurlencode( $card->code ) );
		$qr_url  = self::get_qr_base64( $qr_data, $card->id );

		ob_start();

		// Allow theme/plugin template override
		$template_path = locate_template( 'wpc-egift-cards/emails/default.php' );

		if ( $template_path ) {
			include $template_path;
		} else {
			include WPCGC_DIR . 'templates/emails/default.php';
		}

		$html = ob_get_clean();

		return apply_filters( 'wpcgc_email_template', $html, $card->id );
	}

	/**
	 * Resend a gift card email.
	 *
	 * @param int    $card_id Card ID.
	 * @param string $to_email Optional override email.
	 *
	 * @return bool
	 */
	public static function resend( $card_id, $to_email = '' ) {
		if ( ! empty( $to_email ) ) {
			Wpcgc_Card_Manager::update( $card_id, [
				'recipient_email' => sanitize_email( $to_email ),
			] );
		}

		$result = self::deliver( $card_id );

		if ( $result ) {
			do_action( 'wpcgc_card_resent', $card_id );
		}

		return $result;
	}

	/**
	 * Generate a QR code as a base64 data URI using bwipjs-api.
	 * Cached in a transient for 30 days.
	 *
	 * @param string $text    Text to encode in the QR code.
	 * @param int    $card_id Card ID for cache key uniqueness.
	 *
	 * @return string Base64 data URI or empty string on failure.
	 */
	public static function get_qr_base64( $text, $card_id ) {
		$transient_key = 'wpcgc_qr_' . md5( $text . $card_id );
		$cached        = get_transient( $transient_key );

		if ( false !== $cached ) {
			return $cached;
		}

		$api_url  = 'https://bwipjs-api.metafloor.com/?bcid=qrcode&text=' . rawurlencode( $text ) . '&scale=6';
		$response = wp_remote_get( $api_url, [ 'timeout' => 15 ] );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			wc_get_logger()->error( 'QR generation failed for card #' . $card_id . ': ' . ( is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $response ) ), [ 'source' => 'wpcgc' ] );

			return '';
		}

		$image_data   = wp_remote_retrieve_body( $response );
		$content_type = wp_remote_retrieve_header( $response, 'content-type' ) ?: 'image/png';
		$base64       = 'data:' . $content_type . ';base64,' . base64_encode( $image_data );

		set_transient( $transient_key, $base64, MONTH_IN_SECONDS );

		return $base64;
	}

	/**
	 * Adjust a hex color brightness.
	 *
	 * @param string $hex    Hex color (e.g. '#6366f1').
	 * @param int    $amount Positive to lighten, negative to darken.
	 *
	 * @return string Adjusted hex color.
	 */
	public static function adjust_color( $hex, $amount ) {
		$hex = ltrim( $hex, '#' );

		if ( strlen( $hex ) === 3 ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		$r = max( 0, min( 255, hexdec( substr( $hex, 0, 2 ) ) + $amount ) );
		$g = max( 0, min( 255, hexdec( substr( $hex, 2, 2 ) ) + $amount ) );
		$b = max( 0, min( 255, hexdec( substr( $hex, 4, 2 ) ) + $amount ) );

		return sprintf( '#%02x%02x%02x', $r, $g, $b );
	}
}
