<?php
/** Admin interface for Payment Recovery & Monitor for WooCommerce.
 *
 * @package Payment_Recovery_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens and request handlers for the plugin.
 */
class PRMW_Admin {
	/** Register admin hooks. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_payincident_scan', array( __CLASS__, 'handle_scan' ) );
		add_action( 'admin_post_payincident_refresh_incidents', array( __CLASS__, 'handle_refresh_incidents' ) );
		add_action( 'wp_ajax_payincident_scan', array( __CLASS__, 'ajax_scan' ) );
		add_action( 'wp_ajax_payincident_timeline', array( __CLASS__, 'ajax_timeline' ) );
		add_action( 'wp_ajax_payincident_readiness', array( __CLASS__, 'ajax_readiness' ) );
		add_action( 'wp_ajax_payincident_test_email', array( __CLASS__, 'ajax_test_email' ) );
		add_action( 'wp_ajax_payincident_import_stripe_events', array( __CLASS__, 'ajax_import_stripe_events' ) );
		add_action( 'admin_post_payincident_verify_stripe', array( __CLASS__, 'verify_stripe_payment' ) );
		add_action( 'wp_ajax_payincident_verify_stripe', array( __CLASS__, 'ajax_verify_stripe_payment' ) );
		add_action( 'admin_post_payincident_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_payincident_export', array( __CLASS__, 'export_csv' ) );
	}

	/** Register the product menu and direct Settings link. */
	public static function menu() {
		add_menu_page( __( 'Payment Recovery & Monitor', 'payment-recovery-monitor-for-woocommerce' ), __( 'Payment Recovery', 'payment-recovery-monitor-for-woocommerce' ), 'manage_woocommerce', 'payment-recovery-monitor-for-woocommerce', array( __CLASS__, 'overview_page' ), 'dashicons-shield-alt', 56 ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability for store managers and administrators.
		add_submenu_page( 'payment-recovery-monitor-for-woocommerce', __( 'Overview', 'payment-recovery-monitor-for-woocommerce' ), __( 'Overview', 'payment-recovery-monitor-for-woocommerce' ), 'manage_woocommerce', 'payment-recovery-monitor-for-woocommerce', array( __CLASS__, 'overview_page' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability for store managers and administrators.
		add_submenu_page( 'payment-recovery-monitor-for-woocommerce', __( 'Payment Activity', 'payment-recovery-monitor-for-woocommerce' ), __( 'Payment Activity', 'payment-recovery-monitor-for-woocommerce' ), 'manage_woocommerce', 'prmw-activity', array( __CLASS__, 'activity_page' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability for store managers and administrators.
		add_submenu_page( 'payment-recovery-monitor-for-woocommerce', __( 'Webhook Events', 'payment-recovery-monitor-for-woocommerce' ), __( 'Webhook Events', 'payment-recovery-monitor-for-woocommerce' ), 'manage_woocommerce', 'prmw-webhooks', array( __CLASS__, 'webhooks_page' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability for store managers and administrators.
		add_submenu_page( 'payment-recovery-monitor-for-woocommerce', __( 'Incidents', 'payment-recovery-monitor-for-woocommerce' ), __( 'Incidents', 'payment-recovery-monitor-for-woocommerce' ), 'manage_woocommerce', 'prmw-incidents', array( __CLASS__, 'incidents_page' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability for store managers and administrators.
		add_submenu_page( 'payment-recovery-monitor-for-woocommerce', __( 'Settings', 'payment-recovery-monitor-for-woocommerce' ), __( 'Settings', 'payment-recovery-monitor-for-woocommerce' ), 'manage_woocommerce', 'prmw-settings', array( __CLASS__, 'settings_page' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability for store managers and administrators.
	}

	/** Load plugin styles only on plugin screens.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'payment-recovery-monitor-for-woocommerce' ) && false === strpos( $hook, 'prmw-' ) ) {
			return;
		}
		wp_enqueue_style( 'prmw-admin', PRMW_URL . 'admin/css/admin.css', array(), PRMW_VERSION );
		wp_enqueue_script( 'prmw-admin', PRMW_URL . 'admin/js/admin.js', array(), PRMW_VERSION, true );
		wp_localize_script(
			'prmw-admin',
			'PRMWAdmin',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'payincident_admin_ajax' ),
				'scanError'      => __( 'The scan could not be completed. Please try again.', 'payment-recovery-monitor-for-woocommerce' ),
				'timelineError'  => __( 'The timeline could not be loaded. Please try again.', 'payment-recovery-monitor-for-woocommerce' ),
				'readinessError' => __( 'The checkout readiness check could not be completed.', 'payment-recovery-monitor-for-woocommerce' ),
				'emailError'     => __( 'The test email could not be sent.', 'payment-recovery-monitor-for-woocommerce' ),
			)
		);
	}

	/** Handle a manual scan. */
	public static function handle_scan() {
		self::guard();
		check_admin_referer( 'payincident_scan' );
		$count = PRMW_Monitor::scan_orders();
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => 'payment-recovery-monitor-for-woocommerce',
					'scan'  => 'complete',
					'count' => absint( $count ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** Refresh incident snapshots only after an intentional, nonce-verified administrator request. */
	public static function handle_refresh_incidents() {
		self::guard();
		check_admin_referer( 'payincident_refresh_incidents' );
		self::refresh_incident_snapshots();
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => 'prmw-incidents',
					'refreshed' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** Run the order scan through the WordPress AJAX API. */
	public static function ajax_scan() {
		self::guard();
		check_ajax_referer( 'payincident_admin_ajax', 'nonce' );
		$scan  = PRMW_Monitor::scan_orders_detailed();
		$count = absint( $scan['reviewed'] );
		ob_start();
		self::recent_incidents( 6 );
		$recent_html = ob_get_clean();
		global $wpdb;
		$table = PRMW_Storage::incidents_table();
		$stats = array(
			'open'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resolved = 0', $table ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'pending' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE resolved = 0 AND status = 'pending'", $table ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'failed'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE resolved = 0 AND status = 'failed'", $table ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'on-hold' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE resolved = 0 AND status = 'on-hold'", $table ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		);
		wp_send_json_success(
			array(
				'count'          => absint( $count ),
				'checked'        => absint( $scan['checked'] ),
				'reviewed'       => absint( $scan['reviewed'] ),
				'belowThreshold' => absint( $scan['below_threshold'] ),
				'stats'          => $stats,
				'recentHtml'     => $recent_html,
				'lastScan'       => wp_date( 'M j, Y g:i a' ),
			)
		);
	}

	/** Load an order timeline through the WordPress AJAX API. */
	public static function ajax_timeline() {
		self::guard();
		check_ajax_referer( 'payincident_admin_ajax', 'nonce' );
		$order_id = isset( $_POST['order_id'] ) && is_scalar( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		if ( ! $order_id || ! wc_get_order( $order_id ) ) {
			wp_send_json_error( array( 'message' => __( 'The requested order could not be found.', 'payment-recovery-monitor-for-woocommerce' ) ), 404 );
		}
		ob_start();
		self::render_timeline( $order_id );
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}


	/** Verify a Stripe PaymentIntent through AJAX without reloading the admin page. */
	public static function ajax_verify_stripe_payment() {
		self::guard();
		check_ajax_referer( 'payincident_admin_ajax', 'nonce' );
		$order_id = isset( $_POST['order_id'] ) && is_scalar( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'The requested order could not be found.', 'payment-recovery-monitor-for-woocommerce' ) ), 404 );
		}

		$manual_intent = isset( $_POST['payment_intent'] ) ? sanitize_text_field( wp_unslash( $_POST['payment_intent'] ) ) : '';
		if ( '' !== $manual_intent ) {
			if ( ! preg_match( '/^pi_[A-Za-z0-9]+$/', $manual_intent ) ) {
				wp_send_json_error( array( 'message' => __( 'Enter a valid Stripe PaymentIntent ID beginning with pi_.', 'payment-recovery-monitor-for-woocommerce' ) ), 400 );
			}
			$order->update_meta_data( '_payincident_stripe_payment_intent_override', $manual_intent );
			$order->save();
		}

		$result = self::request_stripe_payment_intent( $order );
		$order->update_meta_data( '_payincident_stripe_verification', $result );
		$order->save();
		$message = self::get_stripe_verification_event_message( $result );
		// Each manual provider check is an auditable action, even when the result matches the previous check.
		PRMW_Storage::add_event( $order_id, 'stripe_verification', '', isset( $result['status'] ) ? $result['status'] : 'unavailable', $message );
		wp_send_json_success(
			array(
				'message' => $message,
				'success' => ! empty( $result['success'] ),
				'result'  => $result,
			)
		);
	}

	/** Verify an order's Stripe PaymentIntent using locally configured API credentials (legacy form fallback). */
	public static function verify_stripe_payment() {
		self::guard();
		$order_id = isset( $_POST['order_id'] ) && is_scalar( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		check_admin_referer( 'payincident_verify_stripe_' . $order_id );
		$order = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order ) {
			wp_die( esc_html__( 'The requested order could not be found.', 'payment-recovery-monitor-for-woocommerce' ) );
		}

		$result = self::request_stripe_payment_intent( $order );
		$order->update_meta_data( '_payincident_stripe_verification', $result );
		$order->save();
		$message = self::get_stripe_verification_event_message( $result );
		PRMW_Storage::add_event( $order_id, 'stripe_verification', '', isset( $result['status'] ) ? $result['status'] : 'unavailable', $message );
		$redirect = add_query_arg(
			array(
				'page'            => 'prmw-incidents',
				'view'            => 'all',
				'order_id'        => $order_id,
				'stripe_verified' => ! empty( $result['success'] ) ? '1' : '0',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	/** Build a concise audit message for one manual Stripe verification attempt.
	 *
	 * @param array $result Stripe verification result.
	 * @return string Audit message.
	 */
	private static function get_stripe_verification_event_message( $result ) {
		if ( empty( $result['success'] ) ) {
			$error = isset( $result['message'] ) ? sanitize_text_field( $result['message'] ) : __( 'Unknown error.', 'payment-recovery-monitor-for-woocommerce' );
			return sprintf(
			/* translators: the error returned by the Stripe verification request. */
				__( 'Manual Stripe verification unavailable: %s', 'payment-recovery-monitor-for-woocommerce' ),
				$error
			);
		}

		$parts = array(
			sprintf(
			/* translators: the resulting Stripe payment status. */
				__( 'Manual Stripe verification completed. Status: %s.', 'payment-recovery-monitor-for-woocommerce' ),
				isset( $result['status'] ) ? sanitize_text_field( $result['status'] ) : 'unknown'
			),
		);
		if ( ! empty( $result['payment_intent'] ) ) {
			$parts[] = sprintf(
			/* translators: the Stripe PaymentIntent identifier. */
				__( 'PaymentIntent: %s.', 'payment-recovery-monitor-for-woocommerce' ),
				sanitize_text_field( $result['payment_intent'] )
			);
		}
		if ( isset( $result['amount'], $result['currency'] ) ) {
			$exponent = self::get_stripe_currency_exponent( strtoupper( sanitize_text_field( $result['currency'] ) ) );
			$amount   = absint( $result['amount'] ) / pow( 10, $exponent );
			$parts[]  = sprintf(
			/* translators: the formatted payment amount and currency code. */
				__( 'Stripe amount: %1$s %2$s.', 'payment-recovery-monitor-for-woocommerce' ),
				number_format_i18n( $amount, $exponent ),
				strtoupper( sanitize_text_field( $result['currency'] ) )
			);
		}
		if ( ! empty( $result['latest_charge'] ) ) {
			$parts[] = sprintf(
			/* translators: the Stripe charge identifier. */
				__( 'Latest charge: %s.', 'payment-recovery-monitor-for-woocommerce' ),
				sanitize_text_field( $result['latest_charge'] )
			);
		}
		return implode( ' ', $parts );
	}

	/** Retrieve a PaymentIntent without changing the order or initiating a payment.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return array Stripe verification result.
	 */
	private static function request_stripe_payment_intent( $order ) {
		$payment_intent = (string) $order->get_meta( '_payincident_stripe_payment_intent_override', true );
		if ( 0 !== strpos( $payment_intent, 'pi_' ) ) {
			$payment_intent = (string) $order->get_transaction_id();
		}
		if ( 0 !== strpos( $payment_intent, 'pi_' ) ) {
			$intent_meta_keys = array( '_stripe_intent_id', '_stripe_payment_intent', '_stripe_payment_intent_id' );
			foreach ( $intent_meta_keys as $intent_meta_key ) {
				$meta_intent = (string) $order->get_meta( $intent_meta_key, true );
				if ( 0 === strpos( $meta_intent, 'pi_' ) ) {
					$payment_intent = $meta_intent;
					break;
				}
			}
		}
		// Some gateway failure paths record the PaymentIntent only in the order note.
		if ( 0 !== strpos( $payment_intent, 'pi_' ) && function_exists( 'wc_get_order_notes' ) ) {
			$order_notes = wc_get_order_notes(
				array(
					'order_id' => $order->get_id(),
					'limit'    => 100,
				)
			);
			foreach ( $order_notes as $order_note ) {
				if ( ! empty( $order_note->content ) && preg_match( '/\bpi_[A-Za-z0-9]+\b/', $order_note->content, $matches ) ) {
					$payment_intent = $matches[0];
					break;
				}
			}
		}
		$checkout_session = (string) $order->get_meta( '_stripe_checkout_session_id', true );
		if ( 0 !== strpos( $checkout_session, 'cs_' ) ) {
			$checkout_session = '';
		}
		if ( 0 !== strpos( $payment_intent, 'pi_' ) ) {
			$payment_intent = '';
		}

		$settings = get_option( 'woocommerce_stripe_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$test_mode  = isset( $settings['testmode'] ) && in_array( (string) $settings['testmode'], array( 'yes', '1', 'true' ), true );
		$key_names  = $test_mode ? array( 'test_secret_key' ) : array( 'secret_key' );
		$secret_key = '';
		foreach ( $key_names as $key_name ) {
			if ( ! empty( $settings[ $key_name ] ) && is_string( $settings[ $key_name ] ) ) {
				$secret_key = trim( $settings[ $key_name ] );
				break;
			}
		}
		if ( '' === $secret_key ) {
			return array(
				'success'    => false,
				'message'    => __( 'A standard Stripe API secret key was not found in the WooCommerce Stripe settings. This gateway may use the newer account-connection flow; this release does not yet exchange its connection token for API access. No credentials were changed.', 'payment-recovery-monitor-for-woocommerce' ),
				'checked_at' => gmdate( 'c' ),
				'mode'       => $test_mode ? 'test' : 'live',
			);
		}
		if ( ( $test_mode && 0 !== strpos( $secret_key, 'sk_test_' ) ) || ( ! $test_mode && 0 !== strpos( $secret_key, 'sk_live_' ) ) ) {
			return array(
				'success'    => false,
				'message'    => __( 'The configured Stripe secret key does not match the gateway test/live mode. Verification was stopped.', 'payment-recovery-monitor-for-woocommerce' ),
				'checked_at' => gmdate( 'c' ),
				'mode'       => $test_mode ? 'test' : 'live',
			);
		}

		// Some WooCommerce Stripe checkout flows save a Checkout Session ID rather than a PaymentIntent ID.
		// Retrieve that existing session and expand its PaymentIntent; never search by amount or customer.
		if ( '' === $payment_intent && '' !== $checkout_session ) {
			$session_response = wp_remote_get(
				'https://api.stripe.com/v1/checkout/sessions/' . rawurlencode( $checkout_session ) . '?expand%5B%5D=payment_intent',
				array(
					'timeout'     => 20,
					'redirection' => 0,
					'headers'     => array( 'Authorization' => 'Bearer ' . $secret_key ),
				)
			);
			if ( is_wp_error( $session_response ) ) {
				return array(
					'success'          => false,
					'message'          => sanitize_text_field( $session_response->get_error_message() ),
					'checked_at'       => gmdate( 'c' ),
					'mode'             => $test_mode ? 'test' : 'live',
					'checkout_session' => $checkout_session,
				);
			}
			$session_code = (int) wp_remote_retrieve_response_code( $session_response );
			$session_body = json_decode( wp_remote_retrieve_body( $session_response ), true );
			if ( 200 !== $session_code || ! is_array( $session_body ) || empty( $session_body['id'] ) || $checkout_session !== $session_body['id'] ) {
				$session_error = is_array( $session_body ) && ! empty( $session_body['error']['message'] ) ? sanitize_text_field( $session_body['error']['message'] ) : __( 'Stripe did not return the expected Checkout Session.', 'payment-recovery-monitor-for-woocommerce' );
				return array(
					'success'          => false,
					'message'          => $session_error,
					'checked_at'       => gmdate( 'c' ),
					'mode'             => $test_mode ? 'test' : 'live',
					'checkout_session' => $checkout_session,
					'http_code'        => $session_code,
				);
			}
			$session_mode = isset( $session_body['livemode'] ) ? (bool) $session_body['livemode'] : null;
			if ( null !== $session_mode && $session_mode === $test_mode ) {
				return array(
					'success'          => false,
					'message'          => __( 'The Checkout Session test/live mode does not match the configured WooCommerce Stripe gateway mode. Verification was stopped.', 'payment-recovery-monitor-for-woocommerce' ),
					'checked_at'       => gmdate( 'c' ),
					'mode'             => $test_mode ? 'test' : 'live',
					'checkout_session' => $checkout_session,
				);
			}
			$session_order_id = '';
			if ( ! empty( $session_body['metadata']['order_id'] ) ) {
				$session_order_id = (string) $session_body['metadata']['order_id'];
			} elseif ( ! empty( $session_body['client_reference_id'] ) ) {
				$session_order_id = (string) $session_body['client_reference_id'];
			}
			if ( '' !== $session_order_id && (string) $order->get_id() !== $session_order_id ) {
				return array(
					'success'          => false,
					'message'          => __( 'The Stripe Checkout Session references a different WooCommerce order. Verification was stopped to prevent a mismatched association.', 'payment-recovery-monitor-for-woocommerce' ),
					'checked_at'       => gmdate( 'c' ),
					'mode'             => $test_mode ? 'test' : 'live',
					'checkout_session' => $checkout_session,
				);
			}
			if ( ! empty( $session_body['payment_intent'] ) ) {
				$payment_intent = is_array( $session_body['payment_intent'] ) && ! empty( $session_body['payment_intent']['id'] ) ? sanitize_text_field( $session_body['payment_intent']['id'] ) : ( is_string( $session_body['payment_intent'] ) ? sanitize_text_field( $session_body['payment_intent'] ) : '' );
			}
			if ( 0 !== strpos( $payment_intent, 'pi_' ) ) {
				return array(
					'success'          => false,
					'message'          => __( 'Stripe returned this Checkout Session, but it does not currently contain a PaymentIntent. The session may not have created a payment.', 'payment-recovery-monitor-for-woocommerce' ),
					'checked_at'       => gmdate( 'c' ),
					'mode'             => $test_mode ? 'test' : 'live',
					'checkout_session' => $checkout_session,
					'session_status'   => isset( $session_body['status'] ) ? sanitize_key( $session_body['status'] ) : '',
					'payment_status'   => isset( $session_body['payment_status'] ) ? sanitize_key( $session_body['payment_status'] ) : '',
				);
			}
		}
		if ( '' === $payment_intent ) {
			return array(
				'success'    => false,
				'message'    => __( 'No Stripe PaymentIntent or Checkout Session reference was found in this WooCommerce order. No payment lookup was attempted.', 'payment-recovery-monitor-for-woocommerce' ),
				'checked_at' => gmdate( 'c' ),
				'mode'       => $test_mode ? 'test' : 'live',
			);
		}

		$response = wp_remote_get(
			'https://api.stripe.com/v1/payment_intents/' . rawurlencode( $payment_intent ),
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => array( 'Authorization' => 'Bearer ' . $secret_key ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'success'        => false,
				'message'        => sanitize_text_field( $response->get_error_message() ),
				'checked_at'     => gmdate( 'c' ),
				'mode'           => $test_mode ? 'test' : 'live',
				'payment_intent' => $payment_intent,
			);
		}
		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$body      = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $http_code || ! is_array( $body ) || empty( $body['id'] ) ) {
			$error_message = isset( $body['error']['message'] ) ? sanitize_text_field( $body['error']['message'] ) : __( 'Stripe returned an unexpected response.', 'payment-recovery-monitor-for-woocommerce' );
			return array(
				'success'        => false,
				'message'        => $error_message,
				'http_code'      => $http_code,
				'checked_at'     => gmdate( 'c' ),
				'mode'           => $test_mode ? 'test' : 'live',
				'payment_intent' => $payment_intent,
			);
		}
		$latest_charge = '';
		if ( ! empty( $body['latest_charge'] ) ) {
			$latest_charge = is_array( $body['latest_charge'] ) && isset( $body['latest_charge']['id'] ) ? sanitize_text_field( $body['latest_charge']['id'] ) : sanitize_text_field( $body['latest_charge'] );
		}
		$last_error = isset( $body['last_payment_error'] ) && is_array( $body['last_payment_error'] ) ? $body['last_payment_error'] : array();
		return array(
			'success'          => true,
			'payment_intent'   => sanitize_text_field( $body['id'] ),
			'checkout_session' => $checkout_session,
			'status'           => isset( $body['status'] ) ? sanitize_key( $body['status'] ) : 'unknown',
			'amount'           => isset( $body['amount'] ) ? absint( $body['amount'] ) : 0,
			'amount_received'  => isset( $body['amount_received'] ) ? absint( $body['amount_received'] ) : null,
			'currency'         => isset( $body['currency'] ) ? sanitize_key( $body['currency'] ) : '',
			'latest_charge'    => $latest_charge,
			'failure_code'     => isset( $last_error['code'] ) ? sanitize_key( $last_error['code'] ) : '',
			'decline_code'     => isset( $last_error['decline_code'] ) ? sanitize_key( $last_error['decline_code'] ) : '',
			'failure_message'  => isset( $last_error['message'] ) ? sanitize_text_field( $last_error['message'] ) : '',
			'mode'             => $test_mode ? 'test' : 'live',
			'checked_at'       => gmdate( 'c' ),
		);
	}

	/** Run a safe, read-only checkout readiness check via AJAX. */
	public static function ajax_readiness() {
		self::guard();
		check_ajax_referer( 'payincident_admin_ajax', 'nonce' );
		wp_send_json_success( self::get_readiness_report() );
	}

	/** Build local checkout and payment gateway diagnostics without exposing credentials. */
	private static function get_readiness_report() {
		$checks   = array();
		$checkout = function_exists( 'wc_get_page_id' ) ? absint( wc_get_page_id( 'checkout' ) ) : 0;
		$page     = $checkout ? get_post( $checkout ) : null;
		$checks[] = array(
			'label'  => __( 'Checkout page', 'payment-recovery-monitor-for-woocommerce' ),
			'status' => ( $page && 'publish' === $page->post_status ) ? 'good' : 'warning',
			'detail' => ( $page && 'publish' === $page->post_status ) ? sprintf(
			/* translators: the title of the published checkout page. */
				__( 'Published: %s', 'payment-recovery-monitor-for-woocommerce' ),
				get_the_title( $page )
			) : __( 'A published WooCommerce checkout page was not found. Review WooCommerce → Settings → Advanced.', 'payment-recovery-monitor-for-woocommerce' ),
		);
		$is_local = self::is_local_development_site();
		$checks[] = array(
			'label'  => __( 'HTTPS / SSL', 'payment-recovery-monitor-for-woocommerce' ),
			'status' => is_ssl() ? 'good' : ( $is_local ? 'neutral' : 'warning' ),
			'detail' => is_ssl() ? __( 'The current site request is using HTTPS.', 'payment-recovery-monitor-for-woocommerce' ) : ( $is_local ? __( 'Local development detected. HTTP is acceptable for localhost testing; use HTTPS before accepting live customer payments.', 'payment-recovery-monitor-for-woocommerce' ) : __( 'The current site request is not using HTTPS. Enable HTTPS before accepting live customer payments.', 'payment-recovery-monitor-for-woocommerce' ) ),
		);

		$gateways = array();
		if ( function_exists( 'WC' ) && WC() && WC()->payment_gateways() ) {
			$gateway_manager = WC()->payment_gateways();
			$all_gateways    = $gateway_manager->payment_gateways();
			foreach ( $all_gateways as $gateway ) {
				if ( isset( $gateway->enabled ) && 'yes' === $gateway->enabled ) {
					$gateways[] = sanitize_text_field( $gateway->get_title() );
				}
			}
		}
		$checks[] = array(
			'label'  => __( 'Payment gateways', 'payment-recovery-monitor-for-woocommerce' ),
			'status' => ! empty( $gateways ) ? 'good' : 'critical',
			'detail' => ! empty( $gateways ) ? sprintf(
			/* translators: the comma-separated names of enabled payment gateways. */
				__( 'Enabled gateways: %s', 'payment-recovery-monitor-for-woocommerce' ),
				implode( ', ', $gateways )
			) : __( 'No enabled payment gateways were found. Enable and configure a gateway in WooCommerce → Settings → Payments.', 'payment-recovery-monitor-for-woocommerce' ),
		);

		$stripe_settings = get_option( 'woocommerce_stripe_settings', array() );
		if ( ! is_array( $stripe_settings ) ) {
			$stripe_settings = array();
		}
		$upe_settings = get_option( 'woocommerce_stripe_upe_settings', array() );
		if ( ! is_array( $upe_settings ) ) {
			$upe_settings = array();
		}
		$stripe_active = class_exists( 'WC_Stripe' ) || class_exists( 'WC_Stripe_UPE_Payment_Gateway' ) || ! empty( $stripe_settings ) || ! empty( $upe_settings );
		if ( $stripe_active ) {
			$settings   = array_merge( $stripe_settings, $upe_settings );
			$test_mode  = isset( $settings['testmode'] ) && in_array( (string) $settings['testmode'], array( 'yes', '1', 'true' ), true );
			$mode_label = $test_mode ? __( 'Test mode', 'payment-recovery-monitor-for-woocommerce' ) : __( 'Live mode', 'payment-recovery-monitor-for-woocommerce' );
			$enabled    = isset( $settings['enabled'] ) ? ( 'yes' === (string) $settings['enabled'] ) : null;
			$checks[]   = array(
				'label'  => __( 'Stripe gateway status', 'payment-recovery-monitor-for-woocommerce' ),
				'status' => true === $enabled ? 'good' : ( false === $enabled ? 'warning' : 'neutral' ),
				'detail' => true === $enabled ? __( 'Stripe is marked enabled in its standard WooCommerce settings. This does not test a live checkout.', 'payment-recovery-monitor-for-woocommerce' ) : ( false === $enabled ? __( 'Stripe is marked disabled in its standard WooCommerce settings. Enable it in WooCommerce → Settings → Payments if you intend to accept Stripe payments.', 'payment-recovery-monitor-for-woocommerce' ) : __( 'Stripe-related settings or gateway code were detected, but a standard enabled flag was not available. Check the gateway connection screen.', 'payment-recovery-monitor-for-woocommerce' ) ),
			);
			$checks[]   = array(
				'label'  => __( 'Stripe payment mode', 'payment-recovery-monitor-for-woocommerce' ),
				'status' => 'good',
				'detail' => sprintf(
				/* translators: the selected Stripe mode label. */
					__( '%s is selected in the locally stored WooCommerce Stripe settings. Confirm this matches the mode you intend to use.', 'payment-recovery-monitor-for-woocommerce' ),
					$mode_label
				),
			);

			$public_key = self::get_stripe_setting_value( $settings, $test_mode ? array( 'test_publishable_key', 'test_publishable_key_id' ) : array( 'publishable_key', 'publishable_key_id' ) );
			$secret_key = self::get_stripe_setting_value( $settings, $test_mode ? array( 'test_secret_key' ) : array( 'secret_key' ) );
			$account    = self::has_stripe_setting( $settings, array( 'test_account_id', 'account_id', 'stripe_account_id' ) );
			if ( '' !== $public_key && '' !== $secret_key ) {
				$expected_public = $test_mode ? 'pk_test_' : 'pk_live_';
				$expected_secret = $test_mode ? 'sk_test_' : 'sk_live_';
				$prefixes_match  = 0 === strpos( $public_key, $expected_public ) && 0 === strpos( $secret_key, $expected_secret );
				$checks[]        = array(
					'label'  => __( 'Stripe API credential mode', 'payment-recovery-monitor-for-woocommerce' ),
					'status' => $prefixes_match ? 'good' : 'critical',
					'detail' => $prefixes_match ? __( 'Publishable and secret key prefixes match the selected test/live mode. Key values are never displayed.', 'payment-recovery-monitor-for-woocommerce' ) : __( 'At least one standard Stripe key prefix does not match the selected test/live mode. Correct the gateway settings before processing payments. Key values are never displayed.', 'payment-recovery-monitor-for-woocommerce' ),
				);
			} elseif ( $account ) {
				$checks[] = array(
					'label'  => __( 'Stripe API credentials', 'payment-recovery-monitor-for-woocommerce' ),
					'status' => 'neutral',
					'detail' => __( 'A connected-account identifier is present, but standard API key fields are not both available. This connection-based credential flow cannot be validated by this local check.', 'payment-recovery-monitor-for-woocommerce' ),
				);
			} else {
				$checks[] = array(
					'label'  => __( 'Stripe API credentials', 'payment-recovery-monitor-for-woocommerce' ),
					'status' => 'warning',
					'detail' => __( 'A complete standard publishable/secret key pair was not detected in the expected mode-specific settings. Check the Stripe gateway connection screen; no key values are displayed.', 'payment-recovery-monitor-for-woocommerce' ),
				);
			}

			$webhook  = self::has_stripe_setting( $settings, array( 'webhook_secret', 'test_webhook_secret', 'webhook_signing_secret' ) );
			$checks[] = array(
				'label'  => __( 'Stripe webhook signing secret', 'payment-recovery-monitor-for-woocommerce' ),
				'status' => $webhook ? 'good' : 'warning',
				'detail' => $webhook ? __( 'A webhook signing secret is saved in the local gateway settings. The remote endpoint registration and event delivery cannot be confirmed from this check.', 'payment-recovery-monitor-for-woocommerce' ) : __( 'No webhook signing secret was detected in the standard local settings. Review the Stripe gateway webhook instructions. This check cannot inspect the Stripe Dashboard.', 'payment-recovery-monitor-for-woocommerce' ),
			);
		} else {
			$checks[] = array(
				'label'  => __( 'WooCommerce Stripe', 'payment-recovery-monitor-for-woocommerce' ),
				'status' => 'neutral',
				'detail' => __( 'The official WooCommerce Stripe gateway was not detected. Other enabled gateways can still be checked for local availability.', 'payment-recovery-monitor-for-woocommerce' ),
			);
		}

		return array(
			'checks' => $checks,
			/* translators: %s: local WooCommerce Stripe webhook endpoint URL. */
			'note'   => sprintf(
			/* translators: the local webhook forwarding URL and Stripe CLI command details. */
				__( 'Local checks only: this test does not contact Stripe or prove remote webhook delivery. For XAMPP/local testing, install Stripe CLI and run: stripe listen --forward-to %s . Copy the whsec_ value printed by Stripe CLI into the WooCommerce Stripe webhook signing secret field. Keep the CLI listener running while testing.', 'payment-recovery-monitor-for-woocommerce' ),
				esc_url_raw( add_query_arg( 'wc-api', 'wc_stripe', home_url( '/' ) ) )
			),
			'ranAt'  => wp_date( 'M j, Y g:i a' ),
		);
	}


	/** Detect common local development hostnames without treating them as production SSL failures. */
	private static function is_local_development_site() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$host = strtolower( (string) $host );
		return in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) || (bool) preg_match( '/\.(test|local|localhost)$/', $host );
	}

	/** Return a locally stored Stripe setting for internal prefix checks only. Never render this value.
	 *
	 * @param array $settings WooCommerce Stripe settings.
	 * @param array $keys Candidate setting keys.
	 * @return string Matching setting value, or an empty string.
	 */
	private static function get_stripe_setting_value( $settings, $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) && '' !== trim( $settings[ $key ] ) ) {
				return trim( $settings[ $key ] );
			}
		}
		return '';
	}

	/** Check supported WooCommerce Stripe option keys without returning or displaying their values.
	 *
	 * @param array $settings WooCommerce Stripe settings.
	 * @param array $keys Candidate setting keys.
	 * @return bool Whether a non-empty setting exists.
	 */
	private static function has_stripe_setting( $settings, $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) && '' !== trim( $settings[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/** Send a test email through the WordPress AJAX API. */
	public static function ajax_test_email() {
		self::guard();
		check_ajax_referer( 'payincident_admin_ajax', 'nonce' );
		$recipient = isset( $_POST['recipient'] ) && is_string( $_POST['recipient'] ) ? sanitize_email( wp_unslash( $_POST['recipient'] ) ) : '';
		if ( ! is_email( $recipient ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid email address before sending a test message.', 'payment-recovery-monitor-for-woocommerce' ) ), 400 );
		}
		$result = PRMW_Notifications::send_test_email( $recipient );
		if ( empty( $result['success'] ) ) {
			$error = isset( $result['error'] ) ? sanitize_text_field( $result['error'] ) : __( 'Unknown mail error.', 'payment-recovery-monitor-for-woocommerce' );
			wp_send_json_error(
				array(
					'message' => sprintf(
					/* translators: the mail error message. */
						__( 'Email send failed: %s', 'payment-recovery-monitor-for-woocommerce' ),
						$error
					),
				),
				500
			);
		}
		wp_send_json_success( array( 'message' => __( 'WordPress accepted the test email for sending. Check the recipient inbox and spam folder; delivery depends on your mail configuration.', 'payment-recovery-monitor-for-woocommerce' ) ) );
	}

	/** Save monitoring settings. */
	public static function save_settings() {
		self::guard();
		check_admin_referer( 'payincident_save_settings' );
		$minutes         = isset( $_POST['stuck_minutes'] ) && is_scalar( $_POST['stuck_minutes'] ) ? absint( wp_unslash( $_POST['stuck_minutes'] ) ) : 60;
		$days            = isset( $_POST['retention_days'] ) && is_scalar( $_POST['retention_days'] ) ? absint( wp_unslash( $_POST['retention_days'] ) ) : 90;
		$email_alerts    = isset( $_POST['email_alerts'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['email_alerts'] ) ) ? 1 : 0;
		$email_recipient = isset( $_POST['email_recipient'] ) && is_string( $_POST['email_recipient'] ) ? sanitize_email( wp_unslash( $_POST['email_recipient'] ) ) : sanitize_email( get_option( 'admin_email' ) );
		$minutes         = min( 10080, max( 5, $minutes ) );
		$days            = min( 365, max( 7, $days ) );
		if ( ! is_email( $email_recipient ) ) {
			$email_recipient = sanitize_email( get_option( 'admin_email' ) );
			$email_alerts    = 0;
		}
		update_option(
			'payincident_settings',
			array(
				'stuck_minutes'   => $minutes,
				'retention_days'  => $days,
				'email_alerts'    => $email_alerts,
				'email_recipient' => $email_recipient,
			)
		);
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => 'prmw-settings',
					'saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** Export all incident records as CSV. */
	public static function export_csv() {
		self::guard();
		check_admin_referer( 'payincident_export' );
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT order_id, status, gateway_title, amount, currency, severity, summary, first_seen, last_seen, resolved FROM %i ORDER BY resolved ASC, last_seen DESC LIMIT 5000', PRMW_Storage::incidents_table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=payment-recovery-report-' . gmdate( 'Y-m-d' ) . '.csv' );
		$output = fopen( 'php://output', 'w' );
		fputcsv( $output, array( 'Order ID', 'Status', 'Gateway', 'Amount', 'Currency', 'Severity', 'Summary', 'First Seen UTC', 'Last Seen UTC', 'Resolved' ) );
		foreach ( $rows as $row ) {
			// Prevent spreadsheet formula injection in text fields from order or gateway data.
			foreach ( array( 'status', 'gateway_title', 'currency', 'severity', 'summary', 'first_seen', 'last_seen' ) as $text_key ) {
				if ( isset( $row[ $text_key ] ) && is_string( $row[ $text_key ] ) && preg_match( '/^[\t\r\n ]*[=+\-@]/', $row[ $text_key ] ) ) {
					$row[ $text_key ] = "'" . $row[ $text_key ];
				}
			}
			fputcsv( $output, $row );
		}
		// Do not close php://output; PHP manages this stream.
		exit;
	}

	/** Shared page header with visible navigation to settings.
	 *
	 * @param string $eyebrow Short section label.
	 * @param string $title Page title.
	 * @param string $description Page description.
	 * @param string $actions Optional pre-rendered action markup.
	 */
	private static function page_header( $eyebrow, $title, $description, $actions = '' ) {
		?>
		<div class="prmw-header">
			<div class="prmw-heading-copy"><span class="prmw-eyebrow"><?php echo esc_html( $eyebrow ); ?></span><h1><?php echo esc_html( $title ); ?></h1><p><?php echo esc_html( $description ); ?></p></div>
			<div class="prmw-header-actions"><?php echo $actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is assembled here from escaped URLs and translated strings. ?><a class="button prmw-settings-link" href="<?php echo esc_url( admin_url( 'admin.php?page=prmw-settings' ) ); ?>"><span class="dashicons dashicons-admin-generic"></span><?php esc_html_e( 'Settings', 'payment-recovery-monitor-for-woocommerce' ); ?></a></div>
		</div>
		<?php
	}

	/** Overview page. */
	public static function overview_page() {
		self::guard();
		global $wpdb;
		$table       = PRMW_Storage::incidents_table();
		$total       = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resolved = 0', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$pending     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE resolved = 0 AND status = 'pending'", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$failed      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE resolved = 0 AND status = 'failed'", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$hold        = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE resolved = 0 AND status = 'on-hold'", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$last        = absint( get_option( 'payincident_last_scan', 0 ) );
		$scan_action = '<form class="prmw-scan-form" method="post" action="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '"><button type="submit" class="button button-primary prmw-primary prmw-scan-button"><span class="dashicons dashicons-update" aria-hidden="true"></span><span class="prmw-button-label">' . esc_html__( 'Run order scan', 'payment-recovery-monitor-for-woocommerce' ) . '</span></button></form>';
		?>
		<div class="wrap prmw-wrap">
			<?php self::page_header( __( 'PAYMENT OPERATIONS', 'payment-recovery-monitor-for-woocommerce' ), __( 'Payment overview', 'payment-recovery-monitor-for-woocommerce' ), __( 'Monitor payment issues, review order history and decide what needs attention.', 'payment-recovery-monitor-for-woocommerce' ), $scan_action ); ?>
			<div class="prmw-ajax-notice" role="status" aria-live="polite" hidden></div>
			<div class="prmw-stats">
				<?php self::stat_card( __( 'Open incidents', 'payment-recovery-monitor-for-woocommerce' ), $total, __( 'Orders currently needing review', 'payment-recovery-monitor-for-woocommerce' ), 'purple', 'open' ); ?>
				<?php self::stat_card( __( 'Pending', 'payment-recovery-monitor-for-woocommerce' ), $pending, __( 'Awaiting payment confirmation', 'payment-recovery-monitor-for-woocommerce' ), 'blue', 'pending' ); ?>
				<?php self::stat_card( __( 'Failed', 'payment-recovery-monitor-for-woocommerce' ), $failed, __( 'Payment or processing failed', 'payment-recovery-monitor-for-woocommerce' ), 'red', 'failed' ); ?>
				<?php self::stat_card( __( 'On hold', 'payment-recovery-monitor-for-woocommerce' ), $hold, __( 'Orders waiting for review', 'payment-recovery-monitor-for-woocommerce' ), 'amber', 'on-hold' ); ?>
			</div>
			<div class="prmw-grid">
				<section class="prmw-panel"><div class="prmw-panel-head"><div><h2><?php esc_html_e( 'Needs attention', 'payment-recovery-monitor-for-woocommerce' ); ?></h2><p><?php esc_html_e( 'The latest unresolved payment-related orders.', 'payment-recovery-monitor-for-woocommerce' ); ?></p></div><a href="<?php echo esc_url( admin_url( 'admin.php?page=prmw-incidents&view=open' ) ); ?>"><?php esc_html_e( 'View open incidents', 'payment-recovery-monitor-for-woocommerce' ); ?> <span aria-hidden="true">→</span></a></div><div id="prmw-recent-incidents"><?php self::recent_incidents( 6 ); ?></div></section>
				<aside class="prmw-panel prmw-side"><h2><?php esc_html_e( 'Monitoring status', 'payment-recovery-monitor-for-woocommerce' ); ?></h2><div class="prmw-health"><span class="prmw-health-dot"></span><div><strong><?php esc_html_e( 'Local monitoring active', 'payment-recovery-monitor-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'WooCommerce order status events are being recorded.', 'payment-recovery-monitor-for-woocommerce' ); ?></small></div></div><div class="prmw-meta"><span><?php esc_html_e( 'Last manual / scheduled scan', 'payment-recovery-monitor-for-woocommerce' ); ?></span><strong id="prmw-last-scan"><?php echo $last ? esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $last ), 'M j, Y g:i a' ) ) : esc_html__( 'Not run yet', 'payment-recovery-monitor-for-woocommerce' ); ?></strong></div><div class="prmw-note"><strong><?php esc_html_e( 'Current integration scope', 'payment-recovery-monitor-for-woocommerce' ); ?></strong><p><?php esc_html_e( 'WooCommerce order events are monitored locally. Stripe verification can retrieve an existing PaymentIntent when a compatible Stripe API key and order reference are available; this does not prove webhook delivery.', 'payment-recovery-monitor-for-woocommerce' ); ?></p></div><a class="prmw-text-link" href="<?php echo esc_url( admin_url( 'admin.php?page=prmw-settings' ) ); ?>"><?php esc_html_e( 'Configure monitoring settings', 'payment-recovery-monitor-for-woocommerce' ); ?> →</a></aside>
			</div>
			<p class="prmw-footer"><?php esc_html_e( 'Payment Recovery & Monitor for WooCommerce · Free edition', 'payment-recovery-monitor-for-woocommerce' ); ?></p>
		</div>
		<?php
	}

	/** Render a dashboard statistic card.
	 *
	 * @param string           $label Statistic label.
	 * @param int|float|string $value Statistic value.
	 * @param string           $description Supporting description.
	 * @param string           $tone Visual style modifier.
	 * @param string           $key Optional data attribute key.
	 */
	private static function stat_card( $label, $value, $description, $tone, $key = '' ) {
		?>
		<div class="prmw-stat"><span class="prmw-stat-icon <?php echo esc_attr( $tone ); ?>"><span class="dashicons dashicons-chart-line"></span></span><div><span class="prmw-stat-label"><?php echo esc_html( $label ); ?></span><strong<?php echo $key ? ' data-prmw-stat="' . esc_attr( $key ) . '"' : ''; ?>><?php echo esc_html( number_format_i18n( $value ) ); ?></strong><small><?php echo esc_html( $description ); ?></small></div></div>
		<?php
	}

	/** Render recent open incidents.
	 *
	 * @param int $limit Maximum number of incidents to display.
	 */
	private static function recent_incidents( $limit ) {
		global $wpdb;
		$table = PRMW_Storage::incidents_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE resolved = 0 ORDER BY last_seen DESC LIMIT %d', $table, absint( $limit ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( empty( $rows ) ) {
			echo '<div class="prmw-empty"><span class="dashicons dashicons-yes-alt"></span><strong>' . esc_html__( 'No open incidents found', 'payment-recovery-monitor-for-woocommerce' ) . '</strong><p>' . esc_html__( 'Your current incident queue is clear. Run a scan to check older orders.', 'payment-recovery-monitor-for-woocommerce' ) . '</p></div>';
			return;
		}
		echo '<div class="prmw-list">';
		foreach ( $rows as $row ) {
			$order     = wc_get_order( $row->order_id );
			$order_url = $order ? $order->get_edit_order_url() : admin_url( 'admin.php?page=prmw-incidents&order_id=' . absint( $row->order_id ) );
			?>
			<div class="prmw-list-row"><div class="prmw-order-mark">#<?php echo esc_html( $row->order_id ); ?></div><div class="prmw-list-main"><a href="<?php echo esc_url( $order_url ); ?>"><strong>
			<?php
			echo esc_html(
				sprintf(
				/* translators: the WooCommerce order number. */
					__( 'Order #%d', 'payment-recovery-monitor-for-woocommerce' ),
					$row->order_id
				)
			);
			?>
			</strong></a><span><?php echo esc_html( $row->gateway_title ? $row->gateway_title : __( 'Unknown gateway', 'payment-recovery-monitor-for-woocommerce' ) ); ?> · <?php echo esc_html( $row->summary ); ?></span></div><span class="prmw-status status-<?php echo esc_attr( sanitize_html_class( $row->status ) ); ?>"><?php echo esc_html( wc_get_order_status_name( 'wc-' . $row->status ) ); ?></span></div>
			<?php
		}
		echo '</div>';
	}

	/** Reconcile saved incident snapshots with current WooCommerce order state. */
	private static function refresh_incident_snapshots() {
		global $wpdb;
		$table = PRMW_Storage::incidents_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT order_id FROM %i ORDER BY last_seen DESC LIMIT 500', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $row ) {
			$order = wc_get_order( $row->order_id );
			if ( ! $order ) {
				continue;
			}
			$status = $order->get_status();
			if ( in_array( $status, array( 'pending', 'on-hold', 'failed' ), true ) ) {
				PRMW_Storage::upsert_incident( $order, PRMW_Monitor::get_status_summary( $status ), 'warning' );
			} else {
				PRMW_Storage::resolve_incident( $order->get_id(), $order );
			}
		}
	}

	/** Incidents page with Open, Resolved and All filters. */
	public static function incidents_page() {
		self::guard();
		global $wpdb;
		$table = PRMW_Storage::incidents_table();
		// This is a read-only filter. State-changing reconciliation is handled separately by a nonce-protected POST action.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter; sanitized against a strict allowlist.
		$view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'open';
		if ( ! in_array( $view, array( 'open', 'resolved', 'all' ), true ) ) {
			$view = 'open';
		}
		if ( 'open' === $view ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE resolved = 0 ORDER BY resolved ASC, last_seen DESC LIMIT 500', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} elseif ( 'resolved' === $view ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE resolved = 1 ORDER BY resolved ASC, last_seen DESC LIMIT 500', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY resolved ASC, last_seen DESC LIMIT 500', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$counts = array(
			'open'     => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resolved = 0', $table ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'resolved' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resolved = 1', $table ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'all'      => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		);
		?>
		<div class="wrap prmw-wrap">
			<?php
			$incident_actions  = '<a class="button prmw-export" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=payincident_export' ), 'payincident_export' ) ) . '"><span class="dashicons dashicons-download"></span>' . esc_html__( 'Export CSV', 'payment-recovery-monitor-for-woocommerce' ) . '</a>';
			$incident_actions .= '<form class="prmw-refresh-incidents-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			$incident_actions .= '<input type="hidden" name="action" value="payincident_refresh_incidents">';
			$incident_actions .= wp_nonce_field( 'payincident_refresh_incidents', '_wpnonce', true, false );
			$incident_actions .= '<button type="submit" class="button"><span class="dashicons dashicons-update" aria-hidden="true"></span>' . esc_html__( 'Refresh incidents', 'payment-recovery-monitor-for-woocommerce' ) . '</button></form>';
			self::page_header( __( 'INVESTIGATION', 'payment-recovery-monitor-for-woocommerce' ), __( 'Payment incidents', 'payment-recovery-monitor-for-woocommerce' ), __( 'Investigate unresolved payment issues and review previously resolved cases.', 'payment-recovery-monitor-for-woocommerce' ), $incident_actions );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only redirect flag; it does not trigger an action.
			if ( isset( $_GET['refreshed'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['refreshed'] ) ) ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Incident records refreshed.', 'payment-recovery-monitor-for-woocommerce' ) . '</p></div>';
			}
			?>
			<div id="prmw-timeline-container" aria-live="polite"></div>
			<nav class="prmw-tabs" aria-label="<?php esc_attr_e( 'Incident filters', 'payment-recovery-monitor-for-woocommerce' ); ?>">
				<?php
				foreach ( array(
					'open'     => __( 'Open', 'payment-recovery-monitor-for-woocommerce' ),
					'resolved' => __( 'Resolved', 'payment-recovery-monitor-for-woocommerce' ),
					'all'      => __( 'All incidents', 'payment-recovery-monitor-for-woocommerce' ),
				) as $key => $label ) :
					?>
													<a class="<?php echo $view === $key ? 'is-active' : ''; ?>" href="
													<?php
													echo esc_url(
														add_query_arg(
															array(
																'page' => 'prmw-incidents',
																'view' => $key,
															),
															admin_url( 'admin.php' )
														)
													);
													?>
													"><?php echo esc_html( $label ); ?><span><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></span></a><?php endforeach; ?>
			</nav>
			<div class="prmw-panel prmw-table-panel"><div class="prmw-table-scroll"><table class="widefat prmw-table"><thead><tr><th><?php esc_html_e( 'Order', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Status', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Gateway', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Total', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Finding', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Last seen (UTC)', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'State', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Timeline', 'payment-recovery-monitor-for-woocommerce' ); ?></th></tr></thead><tbody>
			<?php
			if ( empty( $rows ) ) :
				?>
				<tr><td colspan="8"><div class="prmw-empty"><strong><?php esc_html_e( 'Nothing to show here yet', 'payment-recovery-monitor-for-woocommerce' ); ?></strong><p><?php esc_html_e( 'Try another filter or run an order scan from the overview.', 'payment-recovery-monitor-for-woocommerce' ); ?></p></div></td></tr>
				<?php
else :
	foreach ( $rows as $row ) :
		$order = wc_get_order( $row->order_id );
		?>
		<tr><td>
		<?php
		if ( $order ) :
			?>
					<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><strong>#<?php echo esc_html( $row->order_id ); ?></strong></a>
					<?php
else :
	?>
	#<?php echo esc_html( $row->order_id ); ?><?php endif; ?></td><td><span class="prmw-status status-<?php echo esc_attr( sanitize_html_class( $row->status ) ); ?>"><?php echo esc_html( wc_get_order_status_name( 'wc-' . $row->status ) ); ?></span></td><td><?php echo esc_html( $row->gateway_title ? $row->gateway_title : '—' ); ?></td><td><?php echo wp_kses_post( wc_price( (float) $row->amount, array( 'currency' => $row->currency ) ) ); ?></td><td class="prmw-finding"><?php echo esc_html( $row->summary ); ?></td><td><?php echo esc_html( $row->last_seen ); ?></td><td><span class="prmw-state <?php echo $row->resolved ? 'is-resolved' : 'is-open'; ?>"><?php echo $row->resolved ? esc_html__( 'Resolved', 'payment-recovery-monitor-for-woocommerce' ) : esc_html__( 'Open', 'payment-recovery-monitor-for-woocommerce' ); ?></span></td><td><a class="prmw-timeline-link" data-order-id="<?php echo esc_attr( absint( $row->order_id ) ); ?>" href="
		<?php
		echo esc_url(
			add_query_arg(
				array(
					'page'     => 'prmw-incidents',
					'view'     => $view,
					'order_id' => absint( $row->order_id ),
				),
				admin_url( 'admin.php' )
			)
		);
		?>
"><?php esc_html_e( 'View timeline', 'payment-recovery-monitor-for-woocommerce' ); ?></a></td></tr>
		<?php
endforeach;
endif;
?>
			</tbody></table></div></div>
			<p class="prmw-footer"><?php esc_html_e( 'Order scanning reviews up to 100 older pending, on-hold and failed orders per run. This version does not change order status or initiate payments.', 'payment-recovery-monitor-for-woocommerce' ); ?></p>
		</div>
		<?php
	}

	/** Build conservative, evidence-based guidance from a retrieved Stripe PaymentIntent.
	 *
	 * @param array    $verification Stripe verification evidence.
	 * @param WC_Order $order WooCommerce order.
	 * @return array Diagnostic findings.
	 */
	private static function get_payment_diagnosis( $verification, $order ) {
		if ( empty( $verification['success'] ) || empty( $verification['status'] ) ) {
			return array();
		}

		$status          = sanitize_key( $verification['status'] );
		$failure_code    = isset( $verification['failure_code'] ) ? sanitize_key( $verification['failure_code'] ) : '';
		$decline_code    = isset( $verification['decline_code'] ) ? sanitize_key( $verification['decline_code'] ) : '';
		$order_status    = $order instanceof WC_Order ? sanitize_key( $order->get_status() ) : '';
		$amount_evidence = '';
		$diagnosis       = array(
			'level'    => 'info',
			'problem'  => __( 'Stripe returned a provider status that needs review.', 'payment-recovery-monitor-for-woocommerce' ),
			'evidence' => sprintf(
			/* translators: the Stripe PaymentIntent status. */
				__( 'PaymentIntent status: %s.', 'payment-recovery-monitor-for-woocommerce' ),
				$status
			),
			'action'   => __( 'Review the payment in Stripe and compare it with the WooCommerce order before taking action.', 'payment-recovery-monitor-for-woocommerce' ),
			'safety'   => __( 'No payment retry or order-status change has been performed.', 'payment-recovery-monitor-for-woocommerce' ),
		);

		// Compare provider amount and currency with the WooCommerce order before offering recovery guidance.
		if ( $order instanceof WC_Order && isset( $verification['amount'], $verification['currency'] ) && '' !== $verification['currency'] ) {
			$stripe_currency = strtoupper( sanitize_key( $verification['currency'] ) );
			$order_currency  = strtoupper( $order->get_currency() );
			$exponent        = self::get_stripe_currency_exponent( $stripe_currency );
			$stripe_minor    = absint( $verification['amount'] );
			if ( 'succeeded' === $status && isset( $verification['amount_received'] ) && null !== $verification['amount_received'] ) {
				$stripe_minor = absint( $verification['amount_received'] );
			}
			$multiplier       = pow( 10, $exponent );
			$expected_minor   = (int) round( (float) $order->get_total() * $multiplier );
			$amount_matches   = ( $stripe_minor === $expected_minor );
			$currency_matches = ( $stripe_currency === $order_currency );
			$stripe_amount    = number_format_i18n( $stripe_minor / $multiplier, $exponent );
			$order_amount     = number_format_i18n( (float) $order->get_total(), wc_get_price_decimals() );
			$comparison       = sprintf(
			/* translators: the Stripe and WooCommerce amounts and currency codes. */
				__( 'Stripe: %1$s %2$s. WooCommerce order: %3$s %4$s.', 'payment-recovery-monitor-for-woocommerce' ),
				$stripe_amount,
				$stripe_currency,
				$order_amount,
				$order_currency
			);

			if ( ! $currency_matches || ! $amount_matches ) {
				$diagnosis['level']    = 'critical';
				$diagnosis['problem']  = ! $currency_matches
					? __( 'The Stripe payment currency does not match the WooCommerce order currency.', 'payment-recovery-monitor-for-woocommerce' )
					: __( 'The Stripe payment amount does not match the WooCommerce order total.', 'payment-recovery-monitor-for-woocommerce' );
				$diagnosis['evidence'] = $comparison;
				$diagnosis['action']   = __( 'Do not mark the order as paid, refund, or ask the customer to pay again yet. Compare the Stripe PaymentIntent with the order, check currency-conversion or checkout settings, and resolve the mismatch first.', 'payment-recovery-monitor-for-woocommerce' );
				return $diagnosis;
			}
			$amount_evidence = sprintf(
			/* translators: the amount and currency comparison details. */
				__( 'The provider amount and currency match the WooCommerce order (%s).', 'payment-recovery-monitor-for-woocommerce' ),
				$comparison
			);
		}

		if ( 'card_declined' === $failure_code || in_array( $decline_code, array( 'generic_decline', 'do_not_honor' ), true ) ) {
			$diagnosis['level']    = 'warning';
			$diagnosis['problem']  = __( 'The card issuer declined this payment.', 'payment-recovery-monitor-for-woocommerce' );
			$diagnosis['evidence'] = sprintf(
			/* translators: the Stripe failure code and decline code. */
				__( 'Stripe status: %1$s. Failure code: %2$s. Decline code: %3$s. Provider message: %4$s', 'payment-recovery-monitor-for-woocommerce' ),
				$status,
				$failure_code ? $failure_code : '—',
				$decline_code ? $decline_code : '—',
				isset( $verification['failure_message'] ) ? sanitize_text_field( $verification['failure_message'] ) : '—'
			);
			$diagnosis['action'] = __( 'Ask the customer to try another payment method or contact their card issuer. Do not repeatedly retry the same declined card.', 'payment-recovery-monitor-for-woocommerce' );
		} elseif ( 'insufficient_funds' === $decline_code ) {
			$diagnosis['level']    = 'warning';
			$diagnosis['problem']  = __( 'The issuer reported insufficient funds.', 'payment-recovery-monitor-for-woocommerce' );
			$diagnosis['evidence'] = sprintf(
			/* translators: the dynamic value or values shown in this message. */
				__( 'Stripe status: %1$s. Decline code: %2$s.', 'payment-recovery-monitor-for-woocommerce' ),
				$status,
				$decline_code
			);
			$diagnosis['action'] = __( 'Ask the customer to use another payment method or contact their card issuer.', 'payment-recovery-monitor-for-woocommerce' );
		} elseif ( 'expired_card' === $decline_code ) {
			$diagnosis['level']    = 'warning';
			$diagnosis['problem']  = __( 'The card has expired.', 'payment-recovery-monitor-for-woocommerce' );
			$diagnosis['evidence'] = sprintf(
			/* translators: the dynamic value or values shown in this message. */
				__( 'Stripe status: %1$s. Decline code: %2$s.', 'payment-recovery-monitor-for-woocommerce' ),
				$status,
				$decline_code
			);
			$diagnosis['action'] = __( 'Ask the customer to update their card details or use another payment method.', 'payment-recovery-monitor-for-woocommerce' );
		} elseif ( 'incorrect_cvc' === $decline_code ) {
			$diagnosis['level']    = 'warning';
			$diagnosis['problem']  = __( 'The card security code was not accepted.', 'payment-recovery-monitor-for-woocommerce' );
			$diagnosis['evidence'] = sprintf(
			/* translators: the dynamic value or values shown in this message. */
				__( 'Stripe status: %1$s. Decline code: %2$s.', 'payment-recovery-monitor-for-woocommerce' ),
				$status,
				$decline_code
			);
			$diagnosis['action'] = __( 'Ask the customer to check their card details or use another payment method.', 'payment-recovery-monitor-for-woocommerce' );
		} elseif ( 'requires_action' === $status ) {
			$diagnosis['level']   = 'warning';
			$diagnosis['problem'] = __( 'The payment requires additional customer authentication.', 'payment-recovery-monitor-for-woocommerce' );
			$diagnosis['action']  = __( 'Ask the customer to return to checkout and complete the authentication step. Do not create a second charge.', 'payment-recovery-monitor-for-woocommerce' );
		} elseif ( in_array( $status, array( 'requires_payment_method', 'requires_source' ), true ) ) {
			$diagnosis['level']   = 'warning';
			$diagnosis['problem'] = __( 'Stripe is waiting for a usable payment method.', 'payment-recovery-monitor-for-woocommerce' );
			$diagnosis['action']  = __( 'Ask the customer to try another payment method. Review the latest Stripe error before inviting another attempt.', 'payment-recovery-monitor-for-woocommerce' );
		} elseif ( 'requires_capture' === $status ) {
			$diagnosis['level']   = 'warning';
			$diagnosis['problem'] = __( 'The payment is authorized and awaiting capture.', 'payment-recovery-monitor-for-woocommerce' );
			$diagnosis['action']  = __( 'Review the order and capture settings in the payment gateway. This plugin will not capture the payment automatically.', 'payment-recovery-monitor-for-woocommerce' );
		} elseif ( 'processing' === $status ) {
			$diagnosis['level']   = 'warning';
			$diagnosis['problem'] = __( 'Stripe is still processing the payment.', 'payment-recovery-monitor-for-woocommerce' );
			$diagnosis['action']  = __( 'Wait for the provider result and check the order again. Do not ask the customer to pay again while the result is pending.', 'payment-recovery-monitor-for-woocommerce' );
		} elseif ( 'succeeded' === $status ) {
			if ( in_array( $order_status, array( 'failed', 'pending', 'on-hold', 'cancelled' ), true ) ) {
				$diagnosis['level']    = 'critical';
				$diagnosis['problem']  = __( 'Stripe reports a successful payment, but the WooCommerce order is not in a paid-processing state.', 'payment-recovery-monitor-for-woocommerce' );
				$diagnosis['evidence'] = sprintf(
				/* translators: the WooCommerce order status. */
					__( 'Stripe status: succeeded. WooCommerce status: %s.', 'payment-recovery-monitor-for-woocommerce' ),
					$order_status
				);
				$diagnosis['action'] = __( 'Verify the amount, currency and order reference, then investigate the gateway webhook/order update before manually changing the order.', 'payment-recovery-monitor-for-woocommerce' );
			} else {
				$diagnosis['level']    = 'success';
				$diagnosis['problem']  = __( 'Stripe confirms that the payment succeeded.', 'payment-recovery-monitor-for-woocommerce' );
				$diagnosis['evidence'] = sprintf(
				/* translators: the WooCommerce order status. */
					__( 'Stripe status: succeeded. WooCommerce status: %s.', 'payment-recovery-monitor-for-woocommerce' ),
					$order_status
				);
				$diagnosis['action'] = __( 'No payment recovery action is needed. Continue normal order fulfilment after checking the order details.', 'payment-recovery-monitor-for-woocommerce' );
			}
		} elseif ( 'canceled' === $status ) {
			$diagnosis['level']   = 'warning';
			$diagnosis['problem'] = __( 'The Stripe PaymentIntent is canceled.', 'payment-recovery-monitor-for-woocommerce' );
			$diagnosis['action']  = __( 'Review the order and cancellation reason. A new payment attempt should only be made through the normal customer checkout flow.', 'payment-recovery-monitor-for-woocommerce' );
		}

		if ( '' !== $amount_evidence ) {
			$diagnosis['evidence'] .= ' ' . $amount_evidence;
		}

		return $diagnosis;
	}

	/** Return Stripe's minor-unit exponent for non-standard currency precision.
	 * ISK and UGX remain two-decimal in Stripe's API for backward compatibility.
	 *
	 * @param string $currency Three-letter currency code.
	 * @return int Number of minor-unit decimal places.
	 */
	private static function get_stripe_currency_exponent( $currency ) {
		$zero_decimal  = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );
		$three_decimal = array( 'BHD', 'JOD', 'KWD', 'OMR', 'TND' );
		if ( in_array( $currency, $zero_decimal, true ) ) {
			return 0;
		}
		if ( in_array( $currency, $three_decimal, true ) ) {
			return 3;
		}
		return 2;
	}

	/** Render the recorded local event timeline.
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	private static function render_timeline( $order_id ) {
		global $wpdb;
		$events       = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY created_at DESC, id DESC LIMIT 100', PRMW_Storage::events_table(), absint( $order_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$order        = wc_get_order( $order_id );
		$verification = $order ? $order->get_meta( '_payincident_stripe_verification', true ) : array();
		$email_state  = $order ? $order->get_meta( '_payincident_email_alert_state', true ) : array();
		if ( ! is_array( $verification ) ) {
			$verification = array();
		}
		if ( ! is_array( $email_state ) ) {
			$email_state = array();
		}
		$diagnosis = self::get_payment_diagnosis( $verification, $order );

		// Read Stripe-related order metadata through the WooCommerce CRUD API (HPOS compatible).
		$stripe_order_meta = array();
		if ( $order ) {
			foreach ( $order->get_meta_data() as $meta_object ) {
				$meta_data            = $meta_object->get_data();
				$meta_key             = isset( $meta_data['key'] ) ? (string) $meta_data['key'] : '';
				$meta_value           = isset( $meta_data['value'] ) ? $meta_data['value'] : '';
				$is_stripe_key        = false !== stripos( $meta_key, 'stripe' );
				$is_payment_reference = is_string( $meta_value ) && preg_match( '/^(pi|ch)_[A-Za-z0-9]+$/', $meta_value );
				if ( ! $is_stripe_key && ! $is_payment_reference ) {
					continue;
				}
				// Never display credential-like metadata values in the admin diagnostic panel.
				if ( preg_match( '/secret|token|password|signature|webhook.*key/i', $meta_key ) ) {
					$display_value = __( '[redacted]', 'payment-recovery-monitor-for-woocommerce' );
				} elseif ( is_scalar( $meta_value ) || null === $meta_value ) {
					$display_value = (string) $meta_value;
				} else {
					$display_value = wp_json_encode( $meta_value );
				}
				if ( strlen( $display_value ) > 1000 ) {
					$display_value = substr( $display_value, 0, 1000 ) . '…';
				}
				$stripe_order_meta[] = array(
					'key'   => $meta_key,
					'value' => $display_value,
				);
			}
		}
		?>
		<section class="prmw-panel prmw-timeline-panel"><div class="prmw-panel-head"><div><h2>
		<?php
		echo esc_html(
			sprintf(
			/* translators: the WooCommerce order number. */
				__( 'Order #%d timeline', 'payment-recovery-monitor-for-woocommerce' ),
				$order_id
			)
		);
		?>
		</h2><p><?php esc_html_e( 'Local WooCommerce events are shown below. Stripe verification contacts the Stripe API when compatible credentials are available; it does not verify webhook delivery.', 'payment-recovery-monitor-for-woocommerce' ); ?></p></div><button type="button" class="button prmw-close-timeline"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><?php esc_html_e( 'Close timeline', 'payment-recovery-monitor-for-woocommerce' ); ?></button></div>
		<div class="prmw-stripe-verification"><h3><?php esc_html_e( 'Stripe payment verification', 'payment-recovery-monitor-for-woocommerce' ); ?></h3>
		<?php if ( ! empty( $verification ) ) : ?>
			<p><strong><?php echo ! empty( $verification['success'] ) ? esc_html__( 'Provider response retrieved', 'payment-recovery-monitor-for-woocommerce' ) : esc_html__( 'Verification unavailable', 'payment-recovery-monitor-for-woocommerce' ); ?></strong></p>
			<?php if ( ! empty( $verification['success'] ) ) : ?>
				<p>
				<?php
				echo esc_html(
					sprintf(
					/* translators: the Stripe payment status and API mode. */
						__( 'Stripe status: %1$s | Mode: %2$s', 'payment-recovery-monitor-for-woocommerce' ),
						isset( $verification['status'] ) ? $verification['status'] : 'unknown',
						isset( $verification['mode'] ) ? $verification['mode'] : 'unknown'
					)
				);
				?>
				</p>
				<p>
				<?php
				echo esc_html(
					sprintf(
					/* translators: the Stripe PaymentIntent identifier. */
						__( 'PaymentIntent: %s', 'payment-recovery-monitor-for-woocommerce' ),
						isset( $verification['payment_intent'] ) ? $verification['payment_intent'] : ''
					)
				);
				?>
				</p>
				<?php
				if ( isset( $verification['amount'], $verification['currency'] ) ) :
					$display_minor    = ( 'succeeded' === $verification['status'] && isset( $verification['amount_received'] ) && null !== $verification['amount_received'] ) ? absint( $verification['amount_received'] ) : absint( $verification['amount'] );
					$display_exponent = self::get_stripe_currency_exponent( strtoupper( $verification['currency'] ) );
					?>
					<p>
					<?php
					echo esc_html(
						sprintf(
						/* translators: the formatted payment amount and currency code. */
							__( 'Stripe amount: %1$s %2$s', 'payment-recovery-monitor-for-woocommerce' ),
							number_format_i18n( $display_minor / pow( 10, $display_exponent ), $display_exponent ),
							strtoupper( $verification['currency'] )
						)
					);
					?>
				</p><?php endif; ?>
				<?php
				if ( ! empty( $verification['latest_charge'] ) ) :
					?>
					<p>
					<?php
					echo esc_html(
						sprintf(
						/* translators: the Stripe charge identifier. */
							__( 'Latest charge: %s', 'payment-recovery-monitor-for-woocommerce' ),
							$verification['latest_charge']
						)
					);
					?>
				</p><?php endif; ?>
				<?php
				if ( ! empty( $verification['failure_code'] ) || ! empty( $verification['decline_code'] ) ) :
					?>
					<p>
					<?php
					echo esc_html(
						sprintf(
						/* translators: the Stripe failure code and decline code. */
							__( 'Failure code: %1$s | Decline code: %2$s', 'payment-recovery-monitor-for-woocommerce' ),
							isset( $verification['failure_code'] ) ? $verification['failure_code'] : '',
							isset( $verification['decline_code'] ) ? $verification['decline_code'] : ''
						)
					);
					?>
				</p><?php endif; ?>
				<?php
				if ( ! empty( $verification['failure_message'] ) ) :
					?>
					<p><?php echo esc_html( $verification['failure_message'] ); ?></p><?php endif; ?>
				<?php
			else :
				?>
				<p><?php echo esc_html( isset( $verification['message'] ) ? $verification['message'] : __( 'No provider response was available.', 'payment-recovery-monitor-for-woocommerce' ) ); ?></p><?php endif; ?>
			<small>
			<?php
			echo esc_html(
				sprintf(
				/* translators: the date and time of the last verification. */
					__( 'Last checked: %s', 'payment-recovery-monitor-for-woocommerce' ),
					isset( $verification['checked_at'] ) ? $verification['checked_at'] : ''
				)
			);
			?>
			</small>
			<?php
		else :
			?>
			<p><?php esc_html_e( 'No Stripe API verification has been run for this order.', 'payment-recovery-monitor-for-woocommerce' ); ?></p><?php endif; ?>
		<div class="prmw-email-alert-status">
			<h3><?php esc_html_e( 'Administrator email alert status', 'payment-recovery-monitor-for-woocommerce' ); ?></h3>
			<?php
			$email_status   = isset( $email_state['status'] ) ? sanitize_key( $email_state['status'] ) : '';
			$email_attempts = isset( $email_state['attempts'] ) ? absint( $email_state['attempts'] ) : 0;
			$last_attempt   = isset( $email_state['last_attempt'] ) ? absint( $email_state['last_attempt'] ) : 0;
			$sent_at        = isset( $email_state['sent_at'] ) ? absint( $email_state['sent_at'] ) : 0;
			if ( 'sent' === $email_status ) :
				?>
				<p><strong><?php esc_html_e( 'Accepted by WordPress for sending', 'payment-recovery-monitor-for-woocommerce' ); ?></strong></p>
				<p>
				<?php
				echo esc_html(
					sprintf(
					/* translators: the number of email attempts and the last accepted date. */
						__( 'Email attempts: %1$d of 3. Last accepted: %2$s.', 'payment-recovery-monitor-for-woocommerce' ),
						$email_attempts,
						$sent_at ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $sent_at ) : __( 'Not recorded', 'payment-recovery-monitor-for-woocommerce' )
					)
				);
				?>
				</p>
			<?php elseif ( 'disabled' === $email_status ) : ?>
				<p><strong><?php esc_html_e( 'Email alerts were disabled when this incident was first detected.', 'payment-recovery-monitor-for-woocommerce' ); ?></strong></p>
			<?php elseif ( 'pending' === $email_status && $email_attempts >= 3 ) : ?>
				<p><strong><?php esc_html_e( 'Email sending failed; the automatic retry limit has been reached.', 'payment-recovery-monitor-for-woocommerce' ); ?></strong></p>
				<p>
				<?php
				echo esc_html(
					sprintf(
					/* translators: the number of email attempts. */
						__( 'Attempts: %d of 3.', 'payment-recovery-monitor-for-woocommerce' ),
						$email_attempts
					)
				);
				?>
				</p>
			<?php elseif ( 'pending' === $email_status ) : ?>
				<p><strong><?php esc_html_e( 'Email is pending another attempt.', 'payment-recovery-monitor-for-woocommerce' ); ?></strong></p>
				<p>
				<?php
				echo esc_html(
					sprintf(
					/* translators: the number of attempts and the last attempt date. */
						__( 'Attempts made: %1$d of 3. Last attempt: %2$s.', 'payment-recovery-monitor-for-woocommerce' ),
						$email_attempts,
						$last_attempt ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last_attempt ) : __( 'Not yet attempted', 'payment-recovery-monitor-for-woocommerce' )
					)
				);
				?>
				</p>
			<?php else : ?>
				<p><strong><?php esc_html_e( 'No email alert record exists for this incident.', 'payment-recovery-monitor-for-woocommerce' ); ?></strong></p>
				<p><?php esc_html_e( 'This usually means the incident was recorded before email-alert tracking was enabled, or it was not created as a new incident cycle. Existing incidents are not emailed retroactively.', 'payment-recovery-monitor-for-woocommerce' ); ?></p>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Email alerts are sent for newly detected or reactivated incidents, not when you manually verify a payment with Stripe. “Accepted by WordPress” does not guarantee inbox delivery; check your mail provider or SMTP logs if the message is missing.', 'payment-recovery-monitor-for-woocommerce' ); ?></p>
		</div>
		<?php if ( ! empty( $diagnosis ) ) : ?>
			<div class="prmw-diagnosis is-<?php echo esc_attr( $diagnosis['level'] ); ?>" aria-live="polite">
				<h4><?php esc_html_e( 'Payment diagnosis', 'payment-recovery-monitor-for-woocommerce' ); ?></h4>
				<p><strong><?php echo esc_html( $diagnosis['problem'] ); ?></strong></p>
				<p><strong><?php esc_html_e( 'Evidence:', 'payment-recovery-monitor-for-woocommerce' ); ?></strong> <?php echo esc_html( $diagnosis['evidence'] ); ?></p>
				<p><strong><?php esc_html_e( 'Recommended action:', 'payment-recovery-monitor-for-woocommerce' ); ?></strong> <?php echo esc_html( $diagnosis['action'] ); ?></p>
				<p class="prmw-diagnosis-safety"><?php echo esc_html( $diagnosis['safety'] ); ?></p>
			</div>
		<?php endif; ?>
		<form class="prmw-stripe-verify-form" data-order-id="<?php echo esc_attr( $order_id ); ?>"><button type="submit" class="button button-secondary"><span class="prmw-verify-label"><?php esc_html_e( 'Verify with Stripe', 'payment-recovery-monitor-for-woocommerce' ); ?></span></button><p class="prmw-verification-feedback" role="status" aria-live="polite"></p></form>
		<p class="description"><?php esc_html_e( 'Read-only: retrieves the saved Stripe Checkout Session when needed, then retrieves its existing PaymentIntent. It does not create, capture, refund or retry a payment, and it does not change the WooCommerce order status.', 'payment-recovery-monitor-for-woocommerce' ); ?></p></div>
		<details class="prmw-panel prmw-order-diagnostics"><summary><strong><?php esc_html_e( 'Stripe order data (diagnostics)', 'payment-recovery-monitor-for-woocommerce' ); ?></strong></summary>
		<p class="description"><?php esc_html_e( 'These values are read directly from this WooCommerce order using the WooCommerce order API. Credential-like values are hidden. The verifier can use a saved Stripe PaymentIntent ID or retrieve one from a saved Checkout Session ID.', 'payment-recovery-monitor-for-woocommerce' ); ?></p>
		<table class="widefat striped"><tbody>
		<tr><th><?php esc_html_e( 'WooCommerce transaction ID', 'payment-recovery-monitor-for-woocommerce' ); ?></th><td><code><?php echo esc_html( $order ? $order->get_transaction_id() : '' ); ?></code>
		<?php
		if ( ! $order || '' === $order->get_transaction_id() ) :
			?>
			—<?php endif; ?></td></tr>
		<?php
		if ( ! empty( $stripe_order_meta ) ) :
			foreach ( $stripe_order_meta as $meta_row ) :
				?>
			<tr><th><code><?php echo esc_html( $meta_row['key'] ); ?></code></th><td><code><?php echo esc_html( $meta_row['value'] ); ?></code></td></tr>
				<?php
endforeach; else :
	?>
	<tr><td colspan="2"><?php esc_html_e( 'No Stripe-related order metadata or PaymentIntent/Charge reference was found on this order.', 'payment-recovery-monitor-for-woocommerce' ); ?></td></tr><?php endif; ?>
		</tbody></table></details>
		<?php
		if ( empty( $events ) ) :
			?>
			<p><?php esc_html_e( 'No timeline events have been recorded for this order yet.', 'payment-recovery-monitor-for-woocommerce' ); ?></p>
			<?php
else :
	?>
			<div class="prmw-timeline">
			<?php
			foreach ( $events as $event ) :
				?>
	<div class="prmw-timeline-event"><span class="prmw-timeline-dot"></span><div><strong><?php echo esc_html( ucwords( str_replace( '_', ' ', $event->event_type ) ) ); ?></strong><p><?php echo esc_html( $event->message ); ?></p><small><?php echo esc_html( $event->created_at ); ?> UTC</small></div></div><?php endforeach; ?></div><?php endif; ?></section>
		<?php
	}

	/** Show recent WooCommerce payment activity, including successful orders. */
	public static function activity_page() {
		self::guard();
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status filter; capability is checked and the value is validated against an allowlist.
		$status_filter  = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$valid_statuses = array( 'all', 'pending', 'processing', 'on-hold', 'completed', 'failed', 'cancelled', 'refunded' );
		if ( ! in_array( $status_filter, $valid_statuses, true ) ) {
			$status_filter = 'all';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination parameter; capability is checked and the value is cast to a positive integer.
		$page_number = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$statuses    = 'all' === $status_filter ? array_values(
			array_map(
				static function ( $status ) {
					return substr( $status, 3 );
				},
				array_keys( wc_get_order_statuses() )
			)
		) : array( $status_filter );
		$result      = wc_get_orders(
			array(
				'type'     => 'shop_order',
				'status'   => $statuses,
				'limit'    => 25,
				'page'     => $page_number,
				'paginate' => true,
				'orderby'  => 'date',
				'order'    => 'DESC',
				'return'   => 'objects',
			)
		);
		$orders      = is_object( $result ) && isset( $result->orders ) ? $result->orders : array();
		$total_pages = is_object( $result ) && isset( $result->max_num_pages ) ? absint( $result->max_num_pages ) : 1;
		?>
		<div class="wrap prmw-wrap">
			<?php self::page_header( __( 'PAYMENT OPERATIONS', 'payment-recovery-monitor-for-woocommerce' ), __( 'Payment activity', 'payment-recovery-monitor-for-woocommerce' ), __( 'A unified view of recent WooCommerce orders, including successful payments and orders that may need attention.', 'payment-recovery-monitor-for-woocommerce' ) ); ?>
			<div id="prmw-timeline-container" aria-live="polite">
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only order selector; capability is checked and the value is cast to an integer.
			if ( isset( $_GET['order_id'] ) && is_scalar( $_GET['order_id'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only order selector; the value is converted to an integer.
				$activity_order_id = absint( wp_unslash( $_GET['order_id'] ) );
				if ( $activity_order_id && wc_get_order( $activity_order_id ) ) {
					self::render_timeline( $activity_order_id ); }
			}
			?>
			</div>
			<nav class="prmw-tabs" aria-label="<?php esc_attr_e( 'Payment status filters', 'payment-recovery-monitor-for-woocommerce' ); ?>">
				<?php
				foreach ( array(
					'all'        => __( 'All', 'payment-recovery-monitor-for-woocommerce' ),
					'processing' => __( 'Processing', 'payment-recovery-monitor-for-woocommerce' ),
					'completed'  => __( 'Completed', 'payment-recovery-monitor-for-woocommerce' ),
					'failed'     => __( 'Failed', 'payment-recovery-monitor-for-woocommerce' ),
					'pending'    => __( 'Pending', 'payment-recovery-monitor-for-woocommerce' ),
					'on-hold'    => __( 'On hold', 'payment-recovery-monitor-for-woocommerce' ),
				) as $key => $label ) :
					?>
					<a class="<?php echo $status_filter === $key ? 'is-active' : ''; ?>" href="
					<?php
					echo esc_url(
						add_query_arg(
							array(
								'page'   => 'prmw-activity',
								'status' => $key,
							),
							admin_url( 'admin.php' )
						)
					);
					?>
								"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="prmw-panel prmw-table-panel"><div class="prmw-table-scroll"><table class="widefat prmw-table prmw-activity-table">
				<thead><tr><th><?php esc_html_e( 'Order', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Date', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Order status', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Gateway', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Total', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Payment reference', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Stripe verification', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Details', 'payment-recovery-monitor-for-woocommerce' ); ?></th></tr></thead><tbody>
				<?php
				if ( empty( $orders ) ) :
					?>
					<tr><td colspan="8"><div class="prmw-empty"><strong><?php esc_html_e( 'No orders found', 'payment-recovery-monitor-for-woocommerce' ); ?></strong><p><?php esc_html_e( 'Try another status filter. New orders will appear here automatically.', 'payment-recovery-monitor-for-woocommerce' ); ?></p></div></td></tr>
					<?php
				else :
					foreach ( $orders as $order ) :
						$order_status   = $order->get_status();
						$transaction_id = (string) $order->get_transaction_id();
						$payment_intent = '';
						foreach ( array( '_stripe_intent_id', '_stripe_payment_intent', '_stripe_payment_intent_id' ) as $intent_key ) {
							$intent_value = (string) $order->get_meta( $intent_key, true );
							if ( 0 === strpos( $intent_value, 'pi_' ) ) {
								$payment_intent = $intent_value;
								break; }
						}
						if ( '' === $payment_intent && 0 === strpos( $transaction_id, 'pi_' ) ) {
							$payment_intent = $transaction_id; }
						$verification = $order->get_meta( '_payincident_stripe_verification', true );
						if ( '' === $payment_intent && is_array( $verification ) && ! empty( $verification['payment_intent'] ) ) {
							$payment_intent = sanitize_text_field( $verification['payment_intent'] ); }
						$charge_id = ( 0 === strpos( $transaction_id, 'ch_' ) ) ? $transaction_id : (string) $order->get_meta( '_stripe_charge_id', true );
						if ( '' === $charge_id && is_array( $verification ) && ! empty( $verification['latest_charge'] ) ) {
							$charge_id = sanitize_text_field( $verification['latest_charge'] ); }
						$provider_status = is_array( $verification ) && ! empty( $verification['success'] ) && ! empty( $verification['status'] ) ? sanitize_text_field( $verification['status'] ) : '';
						$date_created    = $order->get_date_created();
						?>
					<tr>
						<td><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><strong>#<?php echo esc_html( $order->get_order_number() ); ?></strong></a></td>
						<td><?php echo $date_created ? esc_html( wc_format_datetime( $date_created ) ) : '—'; ?></td>
						<td><span class="prmw-status status-<?php echo esc_attr( sanitize_html_class( $order_status ) ); ?>"><?php echo esc_html( wc_get_order_status_name( 'wc-' . $order_status ) ); ?></span></td>
						<td><?php echo esc_html( $order->get_payment_method_title() ? $order->get_payment_method_title() : '—' ); ?></td>
						<td><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></td>
						<td class="prmw-reference">
						<?php
						if ( $payment_intent ) :
							?>
							<span><?php echo esc_html( $payment_intent ); ?></span><?php endif; ?>
							<?php
							if ( $charge_id ) :
								?>
							<span><?php echo esc_html( $charge_id ); ?></span><?php endif; ?>
							<?php
							if ( ! $payment_intent && ! $charge_id ) :
								?>
	—<?php endif; ?></td>
						<td><?php echo $provider_status ? '<span class="prmw-status status-' . esc_attr( sanitize_html_class( $provider_status ) ) . '">' . esc_html( $provider_status ) . '</span>' : ( is_array( $verification ) && ! empty( $verification['message'] ) ? esc_html__( 'Unavailable', 'payment-recovery-monitor-for-woocommerce' ) : esc_html__( 'Not checked', 'payment-recovery-monitor-for-woocommerce' ) ); ?></td>
						<td><a class="prmw-timeline-link" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>" href="
						<?php
						echo esc_url(
							add_query_arg(
								array(
									'page'     => 'prmw-activity',
									'order_id' => $order->get_id(),
								),
								admin_url( 'admin.php' )
							)
						);
						?>
																			"><?php esc_html_e( 'View details', 'payment-recovery-monitor-for-woocommerce' ); ?></a></td>
					</tr>
									<?php
				endforeach;
endif;
				?>
				</tbody></table></div></div>
			<?php
			if ( $total_pages > 1 ) :
				?>
				<div class="tablenav"><div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg(
								array(
									'page'   => 'prmw-activity',
									'status' => $status_filter,
									'paged'  => '%#%',
								),
								admin_url( 'admin.php' )
							),
							'format'  => '',
							'current' => $page_number,
							'total'   => $total_pages,
						)
					)
				);
				?>
				</div></div><?php endif; ?>
			<p class="prmw-footer"><?php esc_html_e( 'Payment Activity lists WooCommerce orders; Stripe references and verification results are shown only when the gateway has saved them or a verification has been run. This screen does not initiate, retry, capture or refund payments.', 'payment-recovery-monitor-for-woocommerce' ); ?></p>
		</div>
		<?php
	}

	/** Import one read-only batch of recent Stripe events using the configured gateway key. */
	public static function ajax_import_stripe_events() {
		self::guard();
		check_ajax_referer( 'payincident_admin_ajax', 'nonce' );

		$settings  = get_option( 'woocommerce_stripe_settings', array() );
		$settings  = is_array( $settings ) ? $settings : array();
		$test_mode = isset( $settings['testmode'] ) && in_array( (string) $settings['testmode'], array( 'yes', '1', 'true' ), true );
		$key_name  = $test_mode ? 'test_secret_key' : 'secret_key';
		$secret    = isset( $settings[ $key_name ] ) && is_string( $settings[ $key_name ] ) ? trim( $settings[ $key_name ] ) : '';
		$expected  = $test_mode ? 'sk_test_' : 'sk_live_';
		if ( '' === $secret || 0 !== strpos( $secret, $expected ) ) {
			wp_send_json_error( array( 'message' => __( 'A matching standard Stripe secret key was not found for the selected test/live mode. No events were imported.', 'payment-recovery-monitor-for-woocommerce' ) ), 400 );
		}

		$cursor = isset( $_POST['starting_after'] ) && is_string( $_POST['starting_after'] ) ? sanitize_text_field( wp_unslash( $_POST['starting_after'] ) ) : '';
		if ( '' !== $cursor && 0 !== strpos( $cursor, 'evt_' ) ) {
			wp_send_json_error( array( 'message' => __( 'The Stripe pagination cursor was invalid. Start the import again.', 'payment-recovery-monitor-for-woocommerce' ) ), 400 );
		}

		$types = array( 'payment_intent.payment_failed', 'payment_intent.succeeded', 'charge.failed', 'charge.succeeded' );
		$query = array(
			'limit'        => 100,
			'created[gte]' => time() - ( 30 * DAY_IN_SECONDS ),
			'types'        => $types,
		);
		if ( '' !== $cursor ) {
			$query['starting_after'] = $cursor;
		}
		$url      = 'https://api.stripe.com/v1/events?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => array( 'Authorization' => 'Bearer ' . $secret ),
			)
		);
		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => __( 'Stripe could not be reached for this batch. Your previous batches are saved; retry this batch when the connection is available.', 'payment-recovery-monitor-for-woocommerce' ) ), 502 );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $body ) || ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
			$error_message = isset( $body['error']['message'] ) ? sanitize_text_field( $body['error']['message'] ) : __( 'Stripe returned an invalid response for this batch. Check the gateway API key and Stripe account permissions.', 'payment-recovery-monitor-for-woocommerce' );
			wp_send_json_error( array( 'message' => $error_message ), 502 );
		}

		$imported = 0;
		$skipped  = 0;
		$events   = $body['data'];
		foreach ( $events as $event ) {
			if ( PRMW_Storage::import_stripe_event( $event ) ) {
				++$imported;
			} else {
				++$skipped;
			}
		}

		$has_more    = ! empty( $body['has_more'] );
		$next_cursor = '';
		if ( $has_more && ! empty( $events ) ) {
			$last_event  = end( $events );
			$next_cursor = isset( $last_event['id'] ) ? sanitize_text_field( $last_event['id'] ) : '';
		}
		if ( $has_more && ( '' === $next_cursor || $next_cursor === $cursor ) ) {
			wp_send_json_error( array( 'message' => __( 'Stripe indicated that more events exist but did not provide an advancing pagination cursor. The saved batches are safe; start the import again to continue.', 'payment-recovery-monitor-for-woocommerce' ) ), 502 );
		}

		wp_send_json_success(
			array(
				'batch_count' => count( $events ),
				'imported'    => $imported,
				'skipped'     => $skipped,
				'has_more'    => $has_more,
				'next_cursor' => $next_cursor,
			)
		);
	}

	/** Display Stripe events captured from the official WooCommerce Stripe Gateway. */
	public static function webhooks_page() {
		self::guard();
		global $wpdb;
		$table  = PRMW_Storage::webhooks_table();
		$events = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY received_at DESC, id DESC LIMIT 100', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$total  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		?>
		<div class="wrap prmw-wrap">
			<?php self::page_header( __( 'PAYMENT EVENT MONITORING', 'payment-recovery-monitor-for-woocommerce' ), __( 'Webhook Events', 'payment-recovery-monitor-for-woocommerce' ), __( 'A local history of Stripe webhook events after the official WooCommerce Stripe integration processes them.', 'payment-recovery-monitor-for-woocommerce' ) ); ?>
			<div class="prmw-panel">
				<p><?php esc_html_e( 'Events are captured through documented WooCommerce Stripe Gateway actions. A processed status means the gateway reached its post-processing hook; it does not independently prove every downstream business operation succeeded. Failed entries are recorded when the gateway exposes its webhook payment-processing error hook.', 'payment-recovery-monitor-for-woocommerce' ); ?></p>
				<p><?php esc_html_e( 'Import matching events from the last 30 days using the currently selected Stripe test/live API key. The import runs in sequential AJAX batches of up to 100 events and follows Stripe pagination until all matching events are retrieved. Imported events are marked Historical; this does not mean this site received or processed their webhooks.', 'payment-recovery-monitor-for-woocommerce' ); ?></p>
				<div class="prmw-webhook-import-form"><button type="button" class="button prmw-primary prmw-import-webhooks-button"><?php esc_html_e( 'Import recent Stripe events', 'payment-recovery-monitor-for-woocommerce' ); ?></button><div class="prmw-import-progress" id="prmw-import-progress" role="status" aria-live="polite" hidden><progress></progress><span class="prmw-import-progress-text"></span></div></div>
				<p><strong><?php echo esc_html( number_format_i18n( $total ) ); ?></strong> <?php esc_html_e( 'event records', 'payment-recovery-monitor-for-woocommerce' ); ?> · <?php esc_html_e( 'Showing the latest 100', 'payment-recovery-monitor-for-woocommerce' ); ?></p>
				<div class="prmw-table-wrap"><table class="widefat striped prmw-webhook-table"><thead><tr><th><?php esc_html_e( 'Event', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Event ID', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Order', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Stripe object', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Mode', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Processing', 'payment-recovery-monitor-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Received (UTC)', 'payment-recovery-monitor-for-woocommerce' ); ?></th></tr></thead><tbody>
				<?php
				if ( empty( $events ) ) :
					?>
					<tr><td colspan="7"><?php esc_html_e( 'No Stripe webhook events have been captured yet. New events will appear after the official WooCommerce Stripe integration processes them.', 'payment-recovery-monitor-for-woocommerce' ); ?></td></tr>
					<?php
else :
	foreach ( $events as $event ) :
		?>
				<tr><td><?php echo esc_html( $event->event_type ); ?></td><td><code><?php echo esc_html( $event->event_id ); ?></code></td><td>
				<?php
				if ( $event->order_id && wc_get_order( $event->order_id ) ) :
					$linked_order = wc_get_order( $event->order_id );
					?>
					<a href="<?php echo esc_url( $linked_order->get_edit_order_url() ); ?>">#<?php echo esc_html( $linked_order->get_order_number() ); ?></a>
					<?php
else :
	?>
				—<?php endif; ?></td><td><code><?php echo esc_html( $event->object_id ? $event->object_id : '—' ); ?></code></td><td><?php echo $event->livemode ? esc_html__( 'Live', 'payment-recovery-monitor-for-woocommerce' ) : esc_html__( 'Test', 'payment-recovery-monitor-for-woocommerce' ); ?></td><td><span class="prmw-status status-<?php echo esc_attr( sanitize_html_class( $event->processing_status ) ); ?>"><?php echo esc_html( 'historical' === $event->processing_status ? __( 'Historical', 'payment-recovery-monitor-for-woocommerce' ) : ucfirst( $event->processing_status ) ); ?></span>
				<?php
				if ( $event->error_message ) :
					?>
	<p><?php echo esc_html( $event->error_message ); ?></p><?php endif; ?></td><td><?php echo esc_html( $event->received_at ); ?></td></tr>
		<?php
				endforeach;
endif;
?>
</tbody></table></div>
			</div>
			<p class="prmw-footer"><?php esc_html_e( 'This screen does not register a webhook endpoint, change Stripe settings, resend events or replace the Stripe Dashboard delivery log. Historical import is read-only, retrieves matching Stripe events from the last 30 days in sequential AJAX batches of up to 100, and follows Stripe pagination. It does not resend webhooks or reproduce gateway processing.', 'payment-recovery-monitor-for-woocommerce' ); ?></p>
		</div>
		<?php
	}

	/** Settings page. */
	public static function settings_page() {
		self::guard();
		$settings        = get_option( 'payincident_settings', array() );
		$minutes         = isset( $settings['stuck_minutes'] ) ? absint( $settings['stuck_minutes'] ) : 60;
		$days            = isset( $settings['retention_days'] ) ? absint( $settings['retention_days'] ) : 90;
		$email_alerts    = ! empty( $settings['email_alerts'] );
		$email_recipient = isset( $settings['email_recipient'] ) && is_email( $settings['email_recipient'] ) ? $settings['email_recipient'] : get_option( 'admin_email' );
		?>
		<div class="wrap prmw-wrap">
			<?php self::page_header( __( 'PREFERENCES', 'payment-recovery-monitor-for-woocommerce' ), __( 'Settings', 'payment-recovery-monitor-for-woocommerce' ), __( 'Configure how the plugin identifies older orders that may need investigation.', 'payment-recovery-monitor-for-woocommerce' ) ); ?>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success notice flag; capability is checked and the value is compared to a fixed literal.
			if ( isset( $_GET['saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['saved'] ) ) ) :
				?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved successfully.', 'payment-recovery-monitor-for-woocommerce' ); ?></p></div><?php endif; ?>
			<div class="prmw-settings-layout">
				<form class="prmw-panel prmw-settings" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'payincident_save_settings' ); ?><input type="hidden" name="action" value="payincident_save_settings">
					<div class="prmw-settings-title"><span class="dashicons dashicons-admin-tools"></span><div><h2><?php esc_html_e( 'Order monitoring', 'payment-recovery-monitor-for-woocommerce' ); ?></h2><p><?php esc_html_e( 'These preferences affect the local monitoring scan only. They do not change WooCommerce payment behaviour.', 'payment-recovery-monitor-for-woocommerce' ); ?></p></div></div>
					<div class="prmw-field"><label for="stuck_minutes"><strong><?php esc_html_e( 'Flag orders older than', 'payment-recovery-monitor-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Pending, on-hold and failed orders older than this threshold can be added to the review queue.', 'payment-recovery-monitor-for-woocommerce' ); ?></span></label><div class="prmw-field-control"><input type="number" min="5" max="10080" id="stuck_minutes" name="stuck_minutes" value="<?php echo esc_attr( $minutes ); ?>" required><span><?php esc_html_e( 'minutes', 'payment-recovery-monitor-for-woocommerce' ); ?></span></div></div>
					<div class="prmw-field"><label for="retention_days"><strong><?php esc_html_e( 'Incident history setting', 'payment-recovery-monitor-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Configured retention preference. Automatic deletion is not enabled in this release; incident history is preserved.', 'payment-recovery-monitor-for-woocommerce' ); ?></span></label><div class="prmw-field-control"><input type="number" min="7" max="365" id="retention_days" name="retention_days" value="<?php echo esc_attr( $days ); ?>" required><span><?php esc_html_e( 'days', 'payment-recovery-monitor-for-woocommerce' ); ?></span></div></div>
					<div class="prmw-field prmw-email-toggle-field"><label for="email_alerts"><strong><?php esc_html_e( 'Administrator email alerts', 'payment-recovery-monitor-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Send one email for each newly detected incident. Repeated scans do not resend successful alerts. Failed sends are retried up to three times, at least 15 minutes apart. Existing incidents are not emailed when alerts are first enabled.', 'payment-recovery-monitor-for-woocommerce' ); ?></span></label><div class="prmw-field-control"><label class="prmw-checkbox-label"><input type="checkbox" id="email_alerts" name="email_alerts" value="1" <?php checked( $email_alerts ); ?>> <span><?php esc_html_e( 'Enable alerts', 'payment-recovery-monitor-for-woocommerce' ); ?></span></label></div></div>
					<div class="prmw-field"><label for="email_recipient"><strong><?php esc_html_e( 'Alert recipient email', 'payment-recovery-monitor-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Payment incident alerts will be sent to this address. Defaults to the WordPress administration email.', 'payment-recovery-monitor-for-woocommerce' ); ?></span></label><div class="prmw-field-control prmw-email-control"><input type="email" id="email_recipient" name="email_recipient" value="<?php echo esc_attr( $email_recipient ); ?>" class="regular-text" autocomplete="email"><button type="button" class="button prmw-test-email-button"><?php esc_html_e( 'Send test email', 'payment-recovery-monitor-for-woocommerce' ); ?></button><span class="prmw-test-email-feedback" aria-live="polite"></span></div></div>
					<div class="prmw-settings-footer"><button type="submit" class="button button-primary prmw-primary"><?php esc_html_e( 'Save settings', 'payment-recovery-monitor-for-woocommerce' ); ?></button><span><?php esc_html_e( 'New incidents only. Failed email attempts are retried up to three times during later scans.', 'payment-recovery-monitor-for-woocommerce' ); ?></span></div>
				</form>
				<aside class="prmw-panel prmw-settings-aside"><span class="dashicons dashicons-info-outline"></span><h3><?php esc_html_e( 'What this version monitors', 'payment-recovery-monitor-for-woocommerce' ); ?></h3><p><?php esc_html_e( 'WooCommerce order statuses, payment method labels and locally recorded status events.', 'payment-recovery-monitor-for-woocommerce' ); ?></p><h3><?php esc_html_e( 'Not included yet', 'payment-recovery-monitor-for-woocommerce' ); ?></h3><p><?php esc_html_e( 'Stripe PaymentIntent verification is available when a compatible standard API secret key is stored in the official Stripe gateway settings. Stripe webhook event history is available on the Webhook Events screen when the official Stripe gateway exposes its documented processing hooks. This is not a replacement for Stripe’s delivery dashboard or a guarantee of downstream processing. Administrator alerts are optional and use the WordPress mail system.', 'payment-recovery-monitor-for-woocommerce' ); ?></p></aside>
			</div>
		<section class="prmw-panel prmw-readiness-panel">
			<div class="prmw-panel-head"><div><h2><?php esc_html_e( 'Checkout readiness test', 'payment-recovery-monitor-for-woocommerce' ); ?></h2><p><?php esc_html_e( 'Run a read-only check of your checkout page, HTTPS and locally configured payment gateways.', 'payment-recovery-monitor-for-woocommerce' ); ?></p></div><button type="button" class="button prmw-readiness-button"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span><span class="prmw-button-label"><?php esc_html_e( 'Run readiness test', 'payment-recovery-monitor-for-woocommerce' ); ?></span></button></div>
			<div id="prmw-readiness-results" aria-live="polite"><p class="description"><?php esc_html_e( 'Run the test to see the current local checkout configuration checks.', 'payment-recovery-monitor-for-woocommerce' ); ?></p></div>
		</section>
		</div>
		<?php
	}

	/** Stop requests from users without WooCommerce management permissions. */
	private static function guard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability for store managers and administrators.
			wp_die( esc_html__( 'You are not allowed to access this page.', 'payment-recovery-monitor-for-woocommerce' ) );
		}
	}
}
