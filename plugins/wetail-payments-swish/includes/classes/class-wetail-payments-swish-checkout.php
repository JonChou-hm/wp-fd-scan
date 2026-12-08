<?php
/**
 * Checkout logic
 *
 * @package Wetail\Swish
 */

namespace Wetail\Payments\Swish;

defined( __NAMESPACE__ . '\PATH' ) || die();

if ( class_exists( __NAMESPACE__ . '\Wetail_Payments_Swish_Checkout' ) ) {
	return;
}

/**
 * Checkout class for handling Swish payment integration with WooCommerce.
 *
 * @package Wetail\Swish
 */
final class Wetail_Payments_Swish_Checkout {

	/**
	 * Initializes the Swish payment gateway functionality by attaching necessary hooks and filters.
	 *
	 * This method performs the following tasks:
	 * - Hooks into the WooCommerce checkout process to handle validations and processes during checkout.
	 * - Enqueues required scripts and styles for the frontend.
	 * - Adds a custom Swish payment icon to the WooCommerce payment gateway section.
	 * - Registers a custom endpoint for handling Swish-related requests.
	 * - Handles redirection logic for the registered Swish endpoint.
	 * - Sets up AJAX handlers for processing Swish payment-related actions for authenticated and guest users.
	 *
	 * @return void Registers hooks, filters, and AJAX endpoints to enable Swish functionality in WooCommerce.
	 */
	public static function init(): void {
		add_filter( 'wetail_checkout_style_whitelist', array( __CLASS__, 'add_swish_style' ) );;
		add_action( 'woocommerce_after_checkout_validation', array(
			__CLASS__,
			'woocommerce_after_checkout_validation'
		), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'scripts' ) );
		add_filter( 'woocommerce_gateway_icon', array( __CLASS__, 'add_swish_icon' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'register_swish_endpoint' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_swish_endpoint' ) );
		add_action( 'wp_ajax_nopriv_wetail_swish_payment_page', array( __CLASS__, 'handle_ajax_payment_page' ) );
		add_action( 'wp_ajax_wetail_swish_payment_page', array( __CLASS__, 'handle_ajax_payment_page' ) );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'woocommerce_checkout_process_handler' ), 10, 1 );
		add_action('woocommerce_init', array(__CLASS__, 'woocommerce_init_handler'));
		add_filter( 'pre_option_woocommerce_force_ssl_checkout', function (...$args) {
			return 'yes';
		} );
		add_filter( 'woocommerce_force_ssl_checkout', function (...$args) {
			return true;
		} );
	}

	public static function add_swish_style( $stylesheets ) {
		$stylesheets[] = SLUG;

		return $stylesheets;
	}

	public static function woocommerce_checkout_process_handler() {
		if (\WC_Blocks_Utils::has_block_in_page( wc_get_page_id('checkout'), 'woocommerce/checkout' )) {
			return;
		}

		if ( WC()->session->get( 'chosen_payment_method' ) === 'wetail_swish' ) {
			if ( empty( $_POST[ 'wetail_swish_phone' ] ) ) {
				Wetail_Payments_Swish_Utils::maybe_wc_add_notice( __( 'Please enter your phone number used for Swish.', 'wetail-payments-swish' ), 'error' );
			}
		}
	}

	/**
	 * Handles the AJAX request for processing and validating payment on the payment page.
	 *
	 * This method handles several aspects of the payment process:
	 * - Reads and sanitizes request parameters (order ID, order key, and nonce) from the incoming AJAX request.
	 * - Verifies the validity of the incoming nonce to ensure the request's authenticity.
	 * - Validates the existence of the specified order and checks the match between the order key and database.
	 * - Ensures that the current logged-in user, if applicable, owns the order being accessed.
	 * - Identifies the payment method associated with the specified order and validates its type.
	 * - Confirms whether the order needs further payment processing.
	 * - Marks the order as completed if the payment has been verified as successful.
	 * - Returns appropriate JSON responses based on the outcome of each step in the process, including error messages or redirections.
	 *
	 * @return void Outputs a JSON response with success or error messages, optionally including a redirect URL, and terminates further execution.
	 */
	public static function handle_ajax_payment_page() {

		// Read and sanitize request parameters from $_POST.
		$order_id  = isset( $_POST[ 'orderId' ] ) ? absint( $_POST[ 'orderId' ] ) : 0;
		$order_key = isset( $_POST[ 'orderKey' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'orderKey' ] ) ) : '';
		$nonce     = isset( $_POST[ 'nonce' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';

		// Verify nonce.
		if ( ! wp_verify_nonce( $nonce, Wetail_Payments_Swish_Utils::prefix( 'swish-payment-nonce-' . $order_id ) ) ) {
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			wp_send_json_error( array( 'message' => __( 'Invalid request. Nonce verification failed.', 'wetail-payments-swish' ) ), 400 );
			exit;
		}

		// Validate order ID.
		if ( ! $order_id ) {
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			wp_send_json_error( array( 'message' => __( 'Invalid order ID.', 'wetail-payments-swish' ) ), 400 );
			exit;
		}

		// Fetch the order using the provided order ID.
		$order = wc_get_order( $order_id );

		if ( ! $order || $order->get_order_key() !== $order_key ) {
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			wp_send_json_error( array( 'message' => __( 'Order not found or order key mismatch.', 'wetail-payments-swish' ) ), 404 );
			exit;
		}

		// Ensure the current logged-in user owns the order, if applicable.
		if ( is_user_logged_in() && $order->get_customer_id() !== get_current_user_id() ) {
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			wp_send_json_error( array( 'message' => __( 'Access denied. This order does not belong to you.', 'wetail-payments-swish' ) ), 403 );
			exit;
		}

		$payment_instance = wc_get_payment_gateway_by_order( $order );
		if ( ! $payment_instance ) {
			Wetail_Payments_Swish::log( 'Payment method not found', \WC_Log_Levels::ERROR );
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			wp_send_json_error( array( 'message' => __( 'Payment method not found.', 'wetail-payments-swish' ) ), 404 );
			exit;
		}

		if ( ! is_a( $payment_instance, WC_Wetail_Payments_Swish_Gateway::class ) ) {
			Wetail_Payments_Swish::log( 'Unexpected payment method class: ' . get_class( $payment_instance ), \WC_Log_Levels::ERROR );
			wp_send_json_error(
				array(
					'message' => sprintf(
					/* translators: %s: payment instance class name */
						__(
							'Unexpected payment method class: %s',
							// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
							'wetail-payments-swish'
						),
						get_class( $payment_instance )
					),
				),
				404
			);
			exit;
		}

		if ( ! $order->needs_payment() ) {
			if($order->is_paid()){
				wp_send_json_error(
					array(
						// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
						'message'  => __( 'Order already paid.', 'wetail-payments-swish' ),
						'redirect' => $order->get_checkout_order_received_url(),
					),
					200
				);
			} else {
				Wetail_Payments_Swish_Utils::maybe_wc_add_notice( __( 'Order payment failed. Please try again.', 'wetail-payments-swish' ), 'error' );
				wp_send_json_error(
					array(
						'message'  => __( 'Order payment failed.', 'wetail-payments-swish' ),
						'redirect' => $order->get_checkout_order_received_url(),
					)
				);
			}
			exit;
		}

		$is_complete = $payment_instance->is_payment_completed( $order );

		if ( $is_complete ) {
			Wetail_Payments_Swish::debug( 'payment complete ' . $order->get_id() );
			$method = wc_get_payment_gateway_by_order( $order );
			if ( is_a( $method, WC_Wetail_Payments_Swish_Gateway::class ) ) {
				$payment_request_body = $method->get_payment_request( $order );
				$payment_reference    = $payment_request_body[ 'paymentReference' ];
				Wetail_Payments_Swish::debug( $method->get_payment_request( $order ) );
				$order->payment_complete( $payment_reference );
				Wetail_Payments_Swish::debug( 'Saving payment reference as transaction id: ' . $payment_reference );
			} else {
				Wetail_Payments_Swish::log( 'Unexpected payment method class, this should not happen: ' . get_class( $method ) . ' but makring order as paid anyway', \WC_Log_Levels::ERROR );
				$order->payment_complete( $order->get_meta( Wetail_Payments_Swish_Utils::prefix( 'payment_request_uuid' ) ) );
			}
			wp_send_json_success(
				array(
					// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
					'message'  => __( 'Payment completed.', 'wetail-payments-swish' ),
					'redirect' => $order->get_checkout_order_received_url(),
				),
				200
			);
			exit;
		} else {
			$status = $payment_instance->get_payment_request_status( $order );
			Wetail_Payments_Swish::log( 'payment not complete ' . $order->get_id() . ', status: ' . $status );
			switch ( $status ) {
				//status property is not documented btw
				case 'WAITING':
				case 'CREATED':
					//Note: still not paid, we have to wait for more
					break;
				case 'CANCELLED':
					Wetail_Payments_Swish_Utils::maybe_wc_add_notice( __( 'Payment was cancelled.', 'wetail-payments-swish' ), 'error' );
					$order->update_status( 'cancelled', 'Payment was cancelled.' );
					$order->save();
					wp_send_json_success(
						array(
							// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
							'message'  => __( 'Payment was cancelled.', 'wetail-payments-swish' ),
							'redirect' => wc_get_cart_url(),
						),
						200
					);
					break;
				case 'DECLINED':
					$order->update_status( 'cancelled', 'Payment was declined.' );
					$order->save();
					Wetail_Payments_Swish_Utils::maybe_wc_add_notice( __( 'Payment was declined.', 'wetail-payments-swish' ), 'error' );
					wp_send_json_success(
						array(
							// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
							'message'  => __( 'Payment was declined.', 'wetail-payments-swish' ),
							'redirect' => wc_get_cart_url(),
						),
						200
					);
					break;
				case 'ERROR':
					$order->update_status( 'failed', 'Error occurred during payment.' );
					$order->save();
					Wetail_Payments_Swish_Utils::maybe_wc_add_notice( __( 'Error occurred during payment, please try again.', 'wetail-payments-swish' ), 'error' );
					wp_send_json_success(
						array(
							// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
							'message'  => __( 'Error occurred during payment, please try again.', 'wetail-payments-swish' ),
							'redirect' => wc_get_cart_url(),
						),
						200
					);
					break;
				default:
					Wetail_Payments_Swish::log( 'Unexpected status: ' . $status );
			}
		}

		wp_send_json_success(
			array(
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'message'  => __( 'Still polling', 'wetail-payments-swish' ),
				'redirect' => false,
			),
			200
		);
		exit;
	}

	/**
	 * Handles the Swish payment endpoint for rendering the payment page.
	 *
	 * This method performs several key tasks:
	 * - Prevents the page from being cached by defining the DONOTCACHEPAGE constant.
	 * - Checks whether the current request matches the expected payment page endpoint.
	 * - Validates the presence and correctness of the `order_id` parameter in the request.
	 * - Retrieves the order corresponding to the specified `order_id` and ensures its existence.
	 * - Verifies that the order is associated with the current logged-in user, if applicable.
	 * - Identifies the payment method associated with the order and ensures it is the expected Swish payment gateway.
	 * - Includes the appropriate template file for rendering the Swish payment page.
	 * - Logs relevant events during the process and appropriately terminates execution with error messages if any condition fails.
	 *
	 * @return void Outputs the Swish payment page or terminates execution with an error response.
	 */
	public static function handle_swish_endpoint() {
		global $wp;
		if ( Wetail_Payments_Swish_Utils::get_payment_page_endpoint() !== $wp->request ) {
			//this is not our page, nothing to do.
			return;
		}
		if ( ! defined( '\DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		$order_id = isset( $_GET[ 'order_id' ] ) ? absint( $_GET[ 'order_id' ] ) : 0;
		$nonce    = isset( $_GET[ 'nonce' ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'nonce' ] ) ) : '';

		// Verify nonce.
		if ( ! wp_verify_nonce( $nonce, Wetail_Payments_Swish_Utils::prefix( 'swish-payment-nonce-' . $order_id ) ) ) {
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			wp_send_json_error( array( 'message' => __( 'Invalid request. Nonce verification failed.', 'wetail-payments-swish' ) ), 400 );
			exit;
		}
		if ( ! $order_id ) {
			Wetail_Payments_Swish::log( 'Invalid order ID', \WC_Log_Levels::ERROR );
			wp_die( 'Invalid order ID. Please try again.', 'Error', array( 'response' => 400 ) );
		}
		// Get the order.
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			Wetail_Payments_Swish::log( 'Order not found. ' . $order_id, \WC_Log_Levels::ERROR );
			wp_die( __( 'Order not found. Please try again.', 'wetail-payments-swish' ), 'Error', array( 'response' => 404 ) );
		}
		// Verify order belongs to current user if logged in.
		if ( is_user_logged_in() && $order->get_customer_id() !== get_current_user_id() ) {
			Wetail_Payments_Swish::log( 'Access denied', \WC_Log_Levels::ERROR );
			wp_die( __( 'Access denied. You\'re not allowed to access this page.', 'wetail-payments-swish' ), 'Error', array( 'response' => 403 ) );
		}
		Wetail_Payments_Swish::debug( 'render payment page for order id ' . $order_id );

		/**
		 * Payment gateway instance
		 *
		 * @var $payment_method_instance WC_Wetail_Payments_Swish_Gateway
		 */
		$payment_method_instance = wc_get_payment_gateway_by_order( $order );

		if ( ! $payment_method_instance ) {
			Wetail_Payments_Swish::log( 'Payment method not found', \WC_Log_Levels::ERROR );
			wp_die( __( 'Payment method not found. Please try again.', 'wetail-payments-swish' ), 'Error', array( 'response' => 404 ) );
		}

		if ( ! is_a( $payment_method_instance, WC_Wetail_Payments_Swish_Gateway::class ) ) {
			Wetail_Payments_Swish::log( 'Unexpected payment method class: ' . get_class( $payment_method_instance ), \WC_Log_Levels::ERROR );
			wp_die( __( 'Something went wrong. Please try again.', 'wetail-payments-swish' ), 'Error', array( 'response' => 404 ) );
		}

		$token       = $order->get_meta( Wetail_Payments_Swish_Utils::prefix( 'payment_token' ) );
		$current_url = ( isset( $_SERVER[ 'HTTPS' ] ) && $_SERVER[ 'HTTPS' ] === 'on' ? 'https' : 'http' ) . '://' . $_SERVER[ 'HTTP_HOST' ] . $_SERVER[ 'REQUEST_URI' ];
		$current_url .= ( ( false !== strpos( $current_url, '?' ) ) ? '&' : '?' ) . 'back_from_swish=1';

		$swish_url = self::create_swish_url( $token, $current_url );
		Wetail_Payments_Swish::debug( 'swish url: ' . $swish_url );

		//QR code generation logic remains kept but commented if we will need it someday.
		/**
		$qr_code_instance = \Endroid\QrCode\QrCode::create( 'D' . $token )->setSize( QR_CODE_SIZE );
		$writer           = new \Endroid\QrCode\Writer\PngWriter();
		$qr_png           = $writer->write( $qr_code_instance );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$qr_base64   = base64_encode( $qr_png->getString() );
		$qr_data_uri = 'data:' . $qr_png->getMimeType() . ';base64,' . $qr_base64;
		*/

		$is_back_from_swish = isset( $_GET[ 'back_from_swish' ] ) ? true : false;

		include PATH . '/includes/templates/swish-payment-page.php';
		exit;
	}

	/**
	 * Registers the custom Swish payment URL endpoint in WordPress.
	 *
	 * This method performs the following operations:
	 * - Retrieves the endpoint name for the Swish payment page using utility functions.
	 * - Adds the custom rewrite endpoint to WordPress at the root level for proper routing.
	 * - Ensures that rewrite rules are updated upon the plugin's activation to include the new endpoint.
	 * - Sets an option in the WordPress database to prevent redundant flushing of rewrite rules on subsequent executions.
	 *
	 * @return void This method outputs no return value but may trigger a rewrite rules flush and update a WordPress option.
	 */
	public static function register_swish_endpoint() {
		$endpoint = Wetail_Payments_Swish_Utils::get_payment_page_endpoint();
		add_rewrite_endpoint( $endpoint, EP_ROOT );
		// Flush rewrite rules only on plugin activation.
		if ( ! get_option( 'wetail_swish_flush_rewrite_' . $endpoint ) ) {
			flush_rewrite_rules( false );
			update_option( 'wetail_swish_flush_rewrite_' . $endpoint, true );
		}
	}

	/**
	 * Enqueues necessary scripts and styles for the checkout page.
	 *
	 * This method is responsible for:
	 * - Enqueuing a JavaScript file with dependencies, ensuring it is*/
	public static function scripts(): void {
		$js_dependencies = array( 'jquery' );

		// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter
		wp_enqueue_script( SLUG, URL . '/assets/js/checkout.min.js', $js_dependencies, VERSION . '-' . filemtime( PATH . '/assets/js/checkout.min.js' ) );
		wp_localize_script(
			SLUG,
			'WetailSwishCheckoutData',
			array(
				'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
				'paymentPageAction' => 'wetail_swish_payment_page',
				'debug'             => defined( '\WP_DEBUG' ) && \WP_DEBUG,
				'i18n'              => array(
					'swish_phone_placeholder_text' => __('Swish number', 'wetail-payments-swish')
				)
			)
		);

		wp_enqueue_style( SLUG, URL . '/assets/css/checkout.min.css', array(), VERSION . '-' . filemtime( PATH . '/assets/css/checkout.min.css' ) );
	}

	/**
	 * Validates the checkout form data after submission in WooCommerce.
	 *
	 * This method performs custom validations, particularly for Swish payments:
	 * - Checks if Swish is the selected payment method.
	 * - Validates the presence of a billing phone number when Swish is chosen as the payment method.
	 * - Sanitizes and removes spaces from the phone number.
	 * - Ensures the phone number follows valid Swedish phone number formats.
	 * - Adds errors to the WooCommerce error object if validations fail, providing appropriate error messages.
	 *
	 * @param array $posted_data An array of posted checkout form data.
	 * @param \WP_Error $errors The error object used to collect validation errors during the checkout process.
	 *
	 * @return void Errors and messages are added to the provided $errors object if validation fails.
	 */
	public static function woocommerce_after_checkout_validation( $posted_data, $errors ): void {
		// Check if Swish is the selected payment method.
		$chosen_payment_method = WC()->session->get( 'chosen_payment_method' );

		if ( 'wetail_swish' === $chosen_payment_method ) {
			$phone = filter_input( INPUT_POST, 'wetail_swish_phone', FILTER_SANITIZE_STRING );
			if ( ! $phone ) {
				$errors->add( 400, __( 'Phone number is required for Swish payment.', 'wetail-payments-swish' ) );

				return;
			}
			Wetail_Payments_Swish::debug( 'phone: ' . '[PHONE_MASKED-'.hash('sha256', $phone).']' );
			$phone = preg_replace( '/\s+/', '', trim( $phone ) ); // Remove spaces.

			// Ensure the phone number is not empty.
			if ( empty( $phone ) ) {
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				$errors->add( 400, __( 'Phone number is required for Swish payment.', 'wetail-payments-swish' ) );
			}

			if ( ! self::is_swedish_phone_valid( $phone ) ) {
				$errors->add(
					400,
					// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
					__( 'Please provide a valid Swedish phone number. Accepted formats: +46701234567 or 0701234567.', 'wetail-payments-swish' ),
					array( 'id' => 'wetail_swish_phone' )
				);
			}
		}
	}

	/**
	 * Validates if the provided phone number is a valid Swedish phone number.
	 *
	 * This function checks if the input phone number matches the standard formats
	 * for Swedish phone numbers, supporting both international (+46) and local (07)
	 * patterns.
	 *
	 * @param string $phone The phone number to validate.
	 *
	 * @return bool Returns true if the phone number is a valid Swedish phone number; otherwise, false.
	 */
	public static function is_swedish_phone_valid( $phone ): bool {
		$international_pattern = '/^\+46[1-9]\d{1,2}\d{6}$/';
		$local_pattern         = '/^07\d{1,2}\d{6}$/';

		return $phone && ( preg_match( $international_pattern, $phone ) || preg_match( $local_pattern, $phone ) );
	}

	/**
	 * Adds a Swish payment icon to the payment gateway.
	 *
	 * This method appends a Swish payment logo to the specified gateway's icon
	 * if the gateway ID matches the Swish gateway identifier.
	 *
	 * @param string $icon The current HTML markup of the gateway icon.
	 * @param string $gateway_id The ID of the payment gateway to check.
	 *
	 * @return string The updated HTML markup of the gateway icon with the Swish icon included,
	 *                or the original icon if the gateway ID does not match.
	 */
	public static function add_swish_icon( $icon, $gateway_id ): string {
		if ( 'wetail_swish' === $gateway_id ) {
			$icon_url = URL . '/assets/images/swish/swish-payment-logo.svg';

			return '<span class="swish-payment-logo__wrapper"><img class="swish-payment-logo" src="' . esc_url( $icon_url ) . '" alt="Swish"/></span>';
		}

		return $icon;
	}

	/**
	 * Creates a Swish payment request URL using the provided token and callback URL.
	 *
	 * This method constructs a Swish payment link that contains a token for payment identification
	 * and a callback URL to handle the response after the payment is processed.
	 *
	 * @param string $token The unique token identifying the payment request.
	 * @param string $callback_url The URL to be called back after the payment process, which will be URL-encoded.
	 *
	 * @return string The fully constructed Swish payment request URL.
	 */
	private static function create_swish_url( $token, $callback_url ) {
		$callback_url = rawurlencode( $callback_url );

		if ( $token ) {
			return 'swish://paymentrequest?token=' . $token . '&callbackurl=' . $callback_url . '#returnfromswish';
		} else {
			return 'swish://';
//			return 'swish://paymentrequest?callbackurl=' . $callback_url . '#returnfromswish';
		}
	}

	/**
	 * Retrieves and caches a QR code image as a base64-encoded string for a given token.
	 *
	 * This method interacts with the Swish API to fetch a QR code corresponding to the given token.
	 * The QR code is cached for a limited time to optimize performance.
	 *
	 * @param string $token The unique identifier for which the QR code is to be generated.
	 *
	 * @return string|null Returns the base64-encoded QR code string if the request is successful, or null on failure.
	 */
	private static function get_qr_for_token( $token ) {
		throw new \Exception( 'Not implemented' );
		//endpoint not working
		if ( $stored = get_transient( 'swish_qr_code_' . $token ) ) {
			return $stored;
		}

		// Make a request to the Swish API to retrieve a QR code for the provided token.
		$base_url     = 'https://mpc.getswish.net/qrg-swish';
		$query_params = http_build_query(
			array(
				'token'       => $token,
				'format'      => 'png',
				'size'        => QR_CODE_SIZE,
				'border'      => QR_CODE_BORDER_SIZE,
				'transparent' => false,
			)
		);

		$request_url = $base_url . '?' . $query_params;

		$response = wp_remote_get(
			$request_url,
			array(
				'headers' => array(
					'Accept' => 'application/json', // Ensure proper headers if needed.
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			Wetail_Payments_Swish::debug( 'Error fetching QR code from Swish API: ' . $response->get_error_message() );

			return null;
		}

		// Check for a valid response code.
		$response_code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $response_code ) {
			Wetail_Payments_Swish::debug( 'Unexpected response code: ' . $response_code );

			return null;
		}

		$image_data = wp_remote_retrieve_body( $response );
		if ( $image_data ) {
			$image_data_base64 = base64_encode( $image_data );
			set_transient( 'swish_qr_code_' . $token, $image_data_base64, 4 * MINUTE_IN_SECONDS ); // Cache for 4 minutes

			return $image_data_base64;
		}

		return null;
	}

	public static function woocommerce_init_handler() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			Wetail_Payments_Swish::debug( '"woocommerce_register_additional_checkout_field" function not found' );
			return;
		}
		/**
		 * Register swedish phone number for blocks checkout
		 */
		woocommerce_register_additional_checkout_field( array(
			'id'            => 'namespace/wetail_swish_phone',
			'label'         => __('Swish number', 'wetail-payments-swish'),
			'optionalLabel' => __('Swish number', 'wetail-payments-swish'),
			'location'      => 'contact',
			'type'          => 'text',
			'required' => [
				"type" => "object",
				"properties" => [
					"checkout" => [
						"properties" => [
							"payment_method" => [
								"const" => 'wetail_swish'
							]
						]
					]
				]
			],
			'attributes'    => array(
				'title'            => __('Used for swish payments', 'wetail-payments-swish'),
				'data-description' => __('Used for swish payments', 'wetail-payments-swish')
			)
		) );
	}
}
