<?php
/**
 * Misc utils
 *
 * @package Wetail\Swish
 */

namespace Wetail\Payments\Swish;

defined( __NAMESPACE__ . '\PATH' ) || die();

if ( class_exists( __NAMESPACE__ . '\Wetail_Payments_Swish_Utils' ) ) {
	return;
}

/**
 * Utility class providing helper methods for various operations such as
 * order retrieval, string manipulation, phone number normalization, etc.
 *
 * @package Wetail\Swish
 */
final class Wetail_Payments_Swish_Utils {

	const PREFIX = '__wetail_swish_';

	/**
	 * Provides a human-readable explanation for a given error code.
	 *
	 * This method translates a specified error code to its corresponding
	 * description. If the `$localize` parameter is set to `true`, the descriptions
	 * will be localized using the translation methods. When the `$localize` parameter
	 * is `false`, a predefined non-localized description is returned. If the error
	 * code is not found, the method returns the error code itself as a fallback.
	 *
	 * The error code descriptions are derived from a predefined mapping of codes
	 * to messages that describe the nature of specific errors.
	 *
	 * @param string $code The error code to explain.
	 * @param bool $localize Optional. Whether to localize the error descriptions.
	 *                        Defaults to `false`.
	 *
	 * @return string The human-readable or localized description of the error code.
	 *                If the code is not recognized, the original error code will
	 *                be returned.
	 */
	public static function explain_error_code( $code, $localize = false ) {
		$code_to_description_mapping = array(
			'PA01'     => 'Parameter is not correct. Please contact support. Error code: PA01',
			'FF08'     => 'payeePaymentReference is invalid. Please contact support. Error code: FF08',
			'RP03'     => 'Callback URL is missing or does not use HTTPS. Please contact support. Error code: RP03',
			'BE18'     => 'Payer alias is invalid. Error code: BE18',
			'RP01'     => 'Missing Merchant Swish Number. Error code: RP01',
			'PA02'     => 'Amount value is missing or not a valid number. Error code: PA02',
			'AM06'     => 'Amount value is too low. Error code: AM06',
			'AM02'     => 'Amount value is too large. Error code: AM02',
			'AM03'     => 'Invalid or missing Currency. Error code: AM03',
			'RP02'     => 'Internal integration error. Please contact support. Error code: RP02',
			'RP06'     => 'Another active PaymentRequest already exists for this payerAlias. Error code: RP06',
			'ACMT03'   => 'Invalid swish customer number. Please double check. Error code: ACMT03',
			'ACMT01'   => 'Counterpart is not activated. Error code: ACMT01',
			'ACMT07'   => 'Payee not Enrolled. Error code: ACMT07',
			'ACMT17'   => 'Invalid swish customer number. Please double check. Error code: ACMT17',
			'VR01'     => 'Does not meet age limit. Error code: VR01',
			'VR02'     => 'SSN does not match enrolled customer. Error code: VR02',
			'RF07'     => 'Transaction declined. Check the payment with your Bank. Error code: RF07',
			'BANKIDCL' => 'Payer cancelled BankId signing. Error code: BANKIDCL',
			'FF10'     => 'Bank system processing error. Error code: FF10',
			'TM01'     => 'Swish timed out before the payment was started. Error code: TM01',
			'RF02'     => 'Original Payment not found or original payment is more than 13 months old. Error code: RF02',
			'DS24'     => 'Swish timed out waiting for an answer from the banks after payment was started. Error code: DS24',
		);

		static $code_to_description_mapping_l10n = null;

		if ( $localize ) {
			if ( is_null( $code_to_description_mapping_l10n ) ) {
				$code_to_description_mapping_l10n = [
					'PA01'     => __( 'Parameter is not correct. Please contact support. Error code: PA01', 'wetail-payments-swish' ),
					'FF08'     => __( 'payeePaymentReference is invalid. Please contact support. Error code: FF08', 'wetail-payments-swish' ),
					'RP03'     => __( 'Callback URL is missing or does not use HTTPS. Please contact support. Error code: RP03', 'wetail-payments-swish' ),
					'BE18'     => __( 'Payer alias is invalid. Error code: BE18', 'wetail-payments-swish' ),
					'RP01'     => __( 'Missing Merchant Swish Number. Error code: RP01', 'wetail-payments-swish' ),
					'PA02'     => __( 'Amount value is missing or not a valid number. Error code: PA02', 'wetail-payments-swish' ),
					'AM06'     => __( 'Amount value is too low. Error code: AM06', 'wetail-payments-swish' ),
					'AM02'     => __( 'Amount value is too large. Error code: AM02', 'wetail-payments-swish' ),
					'AM03'     => __( 'Invalid or missing Currency. Error code: AM03', 'wetail-payments-swish' ),
					'RP02'     => __( 'Internal integration error. Please contact support. Error code: RP02', 'wetail-payments-swish' ),
					'RP06'     => __( 'Another active PaymentRequest already exists for this payerAlias. Error code: RP06', 'wetail-payments-swish' ),
					'ACMT03'   => __( 'Invalid swish customer number. Please double check. Error code: ACMT03', 'wetail-payments-swish' ),
					'ACMT01'   => __( 'Counterpart is not activated. Error code: ACMT01', 'wetail-payments-swish' ),
					'ACMT07'   => __( 'Payee not Enrolled. Error code: ACMT07', 'wetail-payments-swish' ),
					'ACMT17'   => __( 'Invalid swish customer number. Please double check. Error code: ACMT17', 'wetail-payments-swish' ),
					'VR01'     => __( 'Does not meet age limit. Error code: VR01', 'wetail-payments-swish' ),
					'VR02'     => __( 'SSN does not match enrolled customer. Error code: VR02', 'wetail-payments-swish' ),
					'RF07'     => __( 'Transaction declined. Check the payment with your Bank. Error code: RF07', 'wetail-payments-swish' ),
					'BANKIDCL' => __( 'Payer cancelled BankId signing. Error code: BANKIDCL', 'wetail-payments-swish' ),
					'FF10'     => __( 'Bank system processing error. Error code: FF10', 'wetail-payments-swish' ),
					'TM01'     => __( 'Swish timed out before the payment was started. Error code: TM01', 'wetail-payments-swish' ),
					'RF02'     => __( 'Original Payment not found or original payment is more than 13 months old. Error code: RF02', 'wetail-payments-swish' ),
					'DS24'     => __( 'Swish timed out waiting for an answer from the banks after payment was started. Error code: DS24', 'wetail-payments-swish' ),
				];
			}

			return $code_to_description_mapping_l10n[ $code ] ?? $code_to_description_mapping[ $code ] ?? $code;
		} else {
			return $code_to_description_mapping[ $code ] ?? $code;
		}
	}


	/**
	 * Concatenates the given string with a predefined prefix.
	 *
	 * This method appends the provided string to a constant or predefined prefix value.
	 *
	 * @param string $str The string to be concatenated with the prefix.
	 *
	 * @return string The concatenated result of the prefix and the given string.
	 */
	public static function prefix( $str ) {
		return self::PREFIX . $str;
	}

	/**
	 * Retrieves an order based on the provided payment reference ID.
	 *
	 * @param string $payment_id The payment reference ID to search for.
	 *
	 * @return \WC_Order|null Returns the order object if found, or null if no matching order is found.
	 */
	public static function get_order_by_payment_id( $payment_id ) {
		$orders = wc_get_orders(
			array(
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_key'   => self::prefix( 'payment_request_uuid' ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_value' => $payment_id,
			)
		);

		if ( count( $orders ) > 1 ) {
			Wetail_Payments_Swish::log( "Warning: Multiple orders found with the same Swish payment id: $payment_id", \WC_Log_Levels::WARNING );
		}

		return $orders[0] ?? null;
	}


	/**
	 * Retrieves the endpoint for the payment page.
	 *
	 * This method returns the default endpoint for the payment page, which is 'wetail-payments-swish'.
	 * If a constant `\WETAIL_SWISH_PAYMENT_PAGE_ENDPOINT_OVERRIDE` is defined, its value
	 * will override the default endpoint.
	 *
	 * A filter, `wetail_swish_payment_page_endpoint`, is applied to allow further modification
	 * of the endpoint before it is returned.
	 *
	 * @return string The payment page endpoint.
	 */
	public static function get_payment_page_endpoint() {
		$endpoint = 'wetail-payments-swish';
		if ( defined( '\WETAIL_SWISH_PAYMENT_PAGE_ENDPOINT_OVERRIDE' ) ) {
			$endpoint = \WETAIL_SWISH_PAYMENT_PAGE_ENDPOINT_OVERRIDE;
		}

		return apply_filters( 'wetail_swish_payment_page_endpoint', $endpoint );
	}

	/**
	 * Normalizes a phone number for use with Swish by removing spaces, dashes, and parentheses,
	 * and converting it to the required format.
	 *
	 * @param string|null $phone_str The phone number to normalize. It can be null or an empty string.
	 *
	 * @return string|null The normalized phone number with the Swedish country code '46' if applicable,
	 *                     or null if the input phone number is empty or null.
	 */
	public static function normalize_phone_number_for_swish( $phone_str ) {

		if ( empty( $phone_str ) ) {
			return null;
		}

		$normalized_phone = preg_replace( '/[\s\-\(\)]/', '', $phone_str );

		if ( substr( $normalized_phone, 0, 1 ) === '+' ) {
			return str_replace( '+', '', $normalized_phone );
		}

		if ( substr( $normalized_phone, 0, 1 ) === '0' ) {
			// Remove the leading zero.
			$normalized_phone = substr( $normalized_phone, 1 );
		}
		if ( 0 === strpos( $normalized_phone, '46' ) ) {
			return $normalized_phone;
		}

		return '46' . $normalized_phone;
	}


	/**
	 * Extracts the headers from a given HTTP response, if available.
	 *
	 * @param mixed $response The HTTP response object to extract headers from. This can be a response object or an error.
	 *
	 * @return array An array of headers if the extraction is successful. Returns an empty array in case of an error or exception.
	 */
	public static function extract_response_headers( $response ) {
		if ( is_wp_error( $response ) ) {
			return array();
		}
		try {

			$headers = $response['headers'];

			return $headers->getAll();
		} catch ( \Throwable $t ) {
			Wetail_Payments_Swish::log( $t->getMessage(), \WC_Log_Levels::ERROR );

			return array();
		}
	}

	/**
	 * Masks a portion of a given string.
	 *
	 * This method replaces approximately 75% of the string's characters with asterisks ('*'),
	 * starting from the beginning of the string. The remaining characters in the string
	 * are left unaltered. If the input string is null or empty, it will be returned as is.
	 *
	 * @param string $str The input string to be masked.
	 *
	 * @return string The masked string with a portion replaced by asterisks.
	 */
	public static function mask( $str ) {

		// Ensure the string is not null or empty.
		if ( empty( $str ) ) {
			return $str;
		}

		// Calculate the number of characters to mask.
		$length      = strlen( $str );
		$mask_length = (int) ceil( $length * 0.75 );

		// Create the masked string.
		$masked = str_repeat( '*', $mask_length ) . substr( $str, $mask_length );

		return $masked;
	}

	public static function get_endpoints() {
		return array(
			'msc'   => SWISH_API_BASEURL_STAGE,
			'stage' => SWISH_API_BASEURL_STAGE,
			'production'  => SWISH_API_BASEURL_PRODUCTION,
		);
	}

    /**
     * Retrieves a refund order based on the provided Swish refund ID.
     *
     * @param string $id The Swish refund ID to search for.
     *
     * @return \WC_Order_Refund|null Returns the refund order object if found, or null if no matching order is found.
     */
    public static function get_refund_by_swish_refund_id( $id ) {
        $args = array(
            'type'       => 'shop_order_refund',
            'limit'      => - 1,
            'meta_key'   => self::prefix( 'refund_uuid' ),
            'meta_value' => $id,
            'return'     => 'objects'
        );

        // Get the refunds
        $refunds = wc_get_orders( $args );
        if ( count( $refunds ) > 1 ) {
            Wetail_Payments_Swish::log( "Warning: Multiple refunds found with the same Swish refund ID: $id", \WC_Log_Levels::WARNING );
        }

        return $refunds[ 0 ] ?? null;
    }

	/**
	 * Adds a WooCommerce notice if the request is not from a block-based checkout.
	 *
	 * @param string $message The message to display in the notice.
	 * @param string $notice_type The type of notice to add. Default is 'success'.
	 * @param array $data Additional data to include with the notice. Default is an empty array.
	 *
	 * @return bool Returns false if the request is from a block-based checkout, and true if the notice was added.
	 */
	public static function maybe_wc_add_notice( $message, $notice_type = 'success', $data = array() ) {
		if ( self::is_blocks_checkout_request() ) {
			Wetail_Payments_Swish::log( "Notice not added: $message", \WC_Log_Levels::DEBUG );
			return false;
		}
		wc_add_notice( $message, $notice_type, $data );

		return true;
	}

	/**
	 * Determines whether the current request is related to the WooCommerce Blocks Checkout API.
	 *
	 * @return bool Returns true if the request is a Blocks Checkout request, otherwise false.
	 */
	public static function is_blocks_checkout_request() {
		$uri        = $_SERVER[ 'REQUEST_URI' ] ?? '';
		$rest_route = isset( $_GET[ 'rest_route' ] ) ? (string) $_GET[ 'rest_route' ] : '';
		if (
			strpos( $uri, '/wp-json/wc/store/' ) !== false ||
			strpos( $rest_route, '/wc/store/' ) === 0 ||
			isset( $_SERVER[ 'HTTP_X_WC_STORE_API' ] )
		) {
			return true;
		}

		return false;
	}


	/**
	 * Initializes WP-CLI commands for the Wetail Payments Swish plugin if WP-CLI is defined and available.
	 *
	 * This method registers a custom WP-CLI command `wetail-payments-swish-get-payment-request` to retrieve
	 * the payment request for a specific WooCommerce order. The command requires appropriate permissions
	 * and the order ID to function correctly.
	 *
	 * @return void
	 */
	public static function maybe_init_wp_cli_commands() {
		if ( defined( '\WP_CLI' ) && \WP_CLI ) {
			\WP_CLI::add_command( 'wetail-payments-swish-get-payment-request',
				/**
				 * Retrieves and processes the payment request for a specified WooCommerce order.
				 *
				 * Retrieve payment request object by given order id
				 *
				 * Arguments: --order_id=WOOCOMMERCE_ORDER_ID
				 *
				 * @param array $args Positional arguments passed to the command.
				 * @param array $assoc_args Associative arguments passed to the command.
				 *                          Expected keys:
				 *                          - 'order_id' (required): The ID of the WooCommerce order to process.
				 *
				 * @return bool True if the payment request is successfully retrieved and output, false on failure.
				 */
				function ( $args, $assoc_args ) {
					if ( ! current_user_can( 'manage_woocommerce' ) ) {
						\WP_CLI::error( 'You do not have permission to access this command' );

						return false;
					}

					$order_id = $assoc_args[ 'order_id' ] ?? false;

					if ( ! $order_id ) {
						\WP_CLI::error( 'Missing order_id' );

						return false;
					}
					$order = wc_get_order( $order_id );
					if ( ! $order ) {
						\WP_CLI::error( 'Order not found' );

						return false;
					}

					\WP_CLI::log( 'Getting payment request for order: ' . $order->get_id() );


					$payment_gateway_instance = new WC_Wetail_Payments_Swish_Gateway();

					$response = $payment_gateway_instance->get_payment_request( $order );
					\WP_CLI::print_value( $response );

					return true;
				} );
		}
	}

	/**
	 * Sanitizes a string for use in an order note by removing unwanted characters, truncating if necessary, and ensuring it is safe for output.
	 *
	 * @param mixed $string The string to sanitize. Will be cast to a string if not already one.
	 *
	 * @return string The sanitized string, stripped of HTML tags, with a maximum length of 512 characters. If truncated, ellipsis (...) will be appended.
	 */
	public static function sanitize_string_for_order_note( $string ) {
		$sanitized = sanitize_textarea_field( (string) $string );
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $sanitized, 'UTF-8' ) : strlen( $sanitized );
		if ( $len > 512 ) {
			$truncated = function_exists( 'mb_substr' ) ? mb_substr( $sanitized, 0, 512, 'UTF-8' ) : substr( $sanitized, 0, 512 );

			return $truncated . '...';
		}

		return strip_tags( $sanitized );
	}

	/**
	 * Sanitizes an error code for use in a note or log entry by removing illegal characters and trimming its length.
	 *
	 * @param mixed $code The error code to sanitize. Will be cast to a string if not already one.
	 *
	 * @return string The sanitized error code, with a maximum length of 64 characters and only allowed characters retained.
	 */
	public static function sanitize_error_code_for_note( $code ) {
		$code = (string) $code;
		$code = preg_replace( '/[^A-Za-z0-9._\- ]/', '', $code );

		return trim( function_exists( 'mb_substr' ) ? mb_substr( $code, 0, 64, 'UTF-8' ) : substr( $code, 0, 64 ) );
	}

	/**
	 * Checks if DNS resolution functionality is available in the current PHP environment.
	 *
	 * Determines availability by checking for the existence of specific DNS-related functions.
	 *
	 * @return bool True if either dns_get_record or gethostbynamel functions are available, false otherwise.
	 */
	public static function check_if_dns_resolution_available(){
		return function_exists('dns_get_record') || function_exists('gethostbynamel');
	}
}
