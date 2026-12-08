<?php
/** Administrator email notifications for newly detected payment incidents.
 *
 * @package Payment_Recovery_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends administrator notifications for payment incidents.
 */
class PRMW_Notifications {
	/** Last wp_mail_failed error captured during a send operation.
	 *
	 * @var string
	 */
	private static $last_mail_error = '';

	/** Send one alert when a new incident cycle is created.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @param string   $summary Incident summary.
	 * @return array Notification result.
	 */
	public static function send_new_incident( WC_Order $order, $summary ) {
		$settings = get_option( 'payincident_settings', array() );
		if ( empty( $settings['email_alerts'] ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Administrator email alerts are disabled.', 'payment-recovery-monitor-for-woocommerce' ),
			);
		}

		$recipient = isset( $settings['email_recipient'] ) && is_string( $settings['email_recipient'] ) ? sanitize_email( $settings['email_recipient'] ) : sanitize_email( get_option( 'admin_email' ) );
		$recipient = apply_filters( 'payincident_notification_recipient', $recipient, $order );
		$recipient = is_string( $recipient ) ? sanitize_email( $recipient ) : '';
		if ( ! is_email( $recipient ) ) {
			return array(
				'success' => false,
				'error'   => __( 'The alert recipient email address is invalid.', 'payment-recovery-monitor-for-woocommerce' ),
			);
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$order_id  = $order->get_id();
		$subject   = sprintf(
			/* translators: 1: site name, 2: order number. */
			__( '[%1$s] New payment incident for order #%2$s', 'payment-recovery-monitor-for-woocommerce' ),
			$site_name,
			$order->get_order_number()
		);

		$lines   = array();
		$lines[] = sprintf(
		/* translators: the site name. */
			__( 'A new payment incident was detected on %s.', 'payment-recovery-monitor-for-woocommerce' ),
			$site_name
		);
		$lines[] = '';
		$lines[] = sprintf(
		/* translators: the WooCommerce order number. */
			__( 'Order: #%s', 'payment-recovery-monitor-for-woocommerce' ),
			$order->get_order_number()
		);
		$lines[] = sprintf(
		/* translators: the WooCommerce order status. */
			__( 'Order status: %s', 'payment-recovery-monitor-for-woocommerce' ),
			wc_get_order_status_name( $order->get_status() )
		);
		$lines[] = sprintf(
		/* translators: the payment gateway title. */
			__( 'Gateway: %s', 'payment-recovery-monitor-for-woocommerce' ),
			$order->get_payment_method_title() ? $order->get_payment_method_title() : __( 'Not specified', 'payment-recovery-monitor-for-woocommerce' )
		);
		$formatted_total = wc_price( (float) $order->get_total(), array( 'currency' => $order->get_currency() ) );
		// wc_price() HTML-encodes currency symbols (for example, &#36;). Decode after
		// stripping markup so the plain-text email contains the actual currency symbol.
		$plain_total = html_entity_decode( wp_strip_all_tags( $formatted_total ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$lines[]     = sprintf(
		/* translators: the formatted order total. */
			__( 'Total: %s', 'payment-recovery-monitor-for-woocommerce' ),
			$plain_total
		);
		$lines[] = sprintf(
		/* translators: the payment incident finding. */
			__( 'Finding: %s', 'payment-recovery-monitor-for-woocommerce' ),
			sanitize_text_field( $summary )
		);

		$verification = $order->get_meta( '_payincident_stripe_verification', true );
		if ( is_array( $verification ) && ! empty( $verification['success'] ) ) {
			foreach ( array(
				'status'       => 'Stripe status',
				'failure_code' => 'Stripe failure code',
				'decline_code' => 'Stripe decline code',
			) as $key => $label ) {
				if ( ! empty( $verification[ $key ] ) ) {
					$value   = 'status' === $key ? sanitize_text_field( $verification[ $key ] ) : sanitize_key( $verification[ $key ] );
					$lines[] = sprintf( '%s: %s', $label, $value );
				}
			}
		}

		$edit_url = method_exists( $order, 'get_edit_order_url' ) ? $order->get_edit_order_url() : admin_url( 'post.php?post=' . absint( $order_id ) . '&action=edit' );
		$lines[]  = '';
		$lines[]  = sprintf(
		/* translators: the order edit URL. */
			__( 'Review order: %s', 'payment-recovery-monitor-for-woocommerce' ),
			esc_url_raw( $edit_url )
		);
		$lines[] = '';
		$lines[] = __( 'This notification does not retry a payment or change the WooCommerce order status.', 'payment-recovery-monitor-for-woocommerce' );

		return self::send( $recipient, $subject, implode( "\n", $lines ) );
	}

	/** Send a user-requested test message to a validated recipient.
	 *
	 * @param string $recipient Validated recipient email address.
	 * @return array Email send result.
	 */
	public static function send_test_email( $recipient ) {
		$recipient = is_string( $recipient ) ? sanitize_email( $recipient ) : '';
		if ( ! is_email( $recipient ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Enter a valid email address.', 'payment-recovery-monitor-for-woocommerce' ),
			);
		}
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject   = sprintf(
		/* translators: the site name. */
			__( '[%s] Payment Recovery & Monitor test email', 'payment-recovery-monitor-for-woocommerce' ),
			$site_name
		);
		$message = sprintf(
		/* translators: the site name. */
			__( 'This is a test email from Payment Recovery & Monitor for WooCommerce on %s. WordPress accepted this message for sending; actual delivery depends on your site mail configuration.', 'payment-recovery-monitor-for-woocommerce' ),
			$site_name
		);
		return self::send( $recipient, $subject, $message );
	}

	/** Send mail while capturing the WordPress mail failure reason when available.
	 *
	 * @param string $recipient Recipient email address.
	 * @param string $subject Email subject.
	 * @param string $message Plain-text email message.
	 * @return array Email send result.
	 */
	private static function send( $recipient, $subject, $message ) {
		self::$last_mail_error = '';
		$failure_callback      = static function ( $error ) {
			if ( is_wp_error( $error ) ) {
				self::$last_mail_error = sanitize_text_field( $error->get_error_message() );
			}
		};
		add_action( 'wp_mail_failed', $failure_callback, 10, 1 );
		$sent = wp_mail( $recipient, sanitize_text_field( $subject ), $message, array( 'Content-Type: text/plain; charset=UTF-8' ) );
		remove_action( 'wp_mail_failed', $failure_callback, 10 );

		if ( $sent ) {
			return array(
				'success' => true,
				'error'   => '',
			);
		}
		$error = self::$last_mail_error;
		if ( '' === $error ) {
			$error = __( 'wp_mail() returned false and WordPress did not provide a detailed mail error. Check the SMTP plugin log and hosting mail configuration.', 'payment-recovery-monitor-for-woocommerce' );
		}
		return array(
			'success' => false,
			'error'   => $error,
		);
	}
}
