<?php
/**
 * Callbacks handler
 *
 * @package Wetail\Swish
 */

namespace Wetail\Payments\Swish;

defined( __NAMESPACE__ . '\PATH' ) || die();

if ( class_exists( __NAMESPACE__ . '\Wetail_Payments_Swish_Callbacks' ) ) {
	return;
}

/**
 * A final class for handling REST API callbacks related to Swish payments.
 * It includes methods for registering API routes, processing callback responses,
 * and managing permissions for the API endpoints.
 */
final class Wetail_Payments_Swish_Callbacks {

	private const ALLOWED_REMOTES = array(
		'89.46.83.171/32',
		'89.46.83.0/24',
		'103.57.74.0/24',
		'77.81.6.112/32',
	);

	private const PRODUCTION_CALLBACK_FQDN = 'egress.api.getswish.se';

	/**
	 * Instance
	 *
	 * @var self Instance
	 */
	private static $instance;

	/**
	 * Returns the singleton instance of the class.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers callbacks
	 *
	 * @return void
	 */
	private function __construct() {
		$this->register_callbacks();
	}

	/**
	 * Registers the necessary callbacks for the REST API.
	 *
	 * @return void
	 */
	public function register_callbacks() {
		add_action(
			'rest_api_init',
			function () {
				register_rest_route(
					'wetail-payments-swish/v1',
					'/callback-order',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'handle_order_callback' ),
						'permission_callback' => array( $this, 'order_permission_callback' ),
					)
				);
				register_rest_route(
					'wetail-payments-swish/v1',
					'/callback-refund',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'handle_refund_callback' ),
						'permission_callback' => array( $this, 'refund_permission_callback' ),
					)
				);
			}
		);
	}

	/**
	 * Retrieves the callback URL for the Swish integration.
	 *
	 * @return string|null The callback URL or null if unavailable.
	 */
	public static function get_callback_url($type='order') {
		return home_url( '/wp-json/wetail-payments-swish/v1/callback-'.$type );
	}

	/**
	 * Processes the callback response from the payment gateway and updates the order accordingly.
	 *
	 * @param array $data The callback response data including status, payment reference, and error details.
	 *
	 * @return array An associative array containing:
	 *               - 'success' (bool): Indicates if the operation was successful.
	 *               - 'order' (\WC_Order): The updated order object.
	 *               - 'order_note' (string): The note added to the order during processing.
	 *               - 'error_code' (string|null): Error code if applicable.
	 *               - 'error_message' (string|null): Error message if applicable.
	 */
	public static function process_order_callback_response( $data ) {
		$status                  = $data[ 'status' ];
		$payment_request_id      = $data[ 'id' ];
		$order                   = Wetail_Payments_Swish_Utils::get_order_by_payment_id( $data[ 'id' ] );

		if ( ! $order ) {
			Wetail_Payments_Swish::log( 'Order not found for payment request id: ' . $payment_request_id, \WC_Log_Levels::WARNING );

			return array();
		}

		$error_code              = $data[ 'errorCode' ] ?? false;
		if ( $error_code ) {
			$error_code = Wetail_Payments_Swish_Utils::sanitize_error_code_for_note( $error_code );
		}
		$error_message           = $data[ 'errorMessage' ];
		$explained_error_message = Wetail_Payments_Swish_Utils::explain_error_code( $error_code );
		$payment_reference       = $data[ 'paymentReference' ];
		$should_provide_details  = false;
		$order_note              = '';
		$success                 = false;
		switch ( $status ) {
			case 'PAID':
				$success = true;
				$order->payment_complete( $payment_reference );
				$order_note = sprintf( __( 'Swish payment completed with payment request id: %s, payment reference: %s', 'wetail-payments-swish' ), Wetail_Payments_Swish_Utils::sanitize_string_for_order_note($payment_request_id), Wetail_Payments_Swish_Utils::sanitize_string_for_order_note($payment_reference) );
				wc_create_order_note( $order->get_id(), $order_note );
				break;
			case 'DECLINED':
				$order_note = sprintf( __( 'Swish payment declined with payment request id: %s', 'wetail-payments-swish' ), Wetail_Payments_Swish_Utils::sanitize_string_for_order_note($payment_request_id) );
				if ( $error_code ) {
					$order_note .= ' - ' .  $error_code . ': ' . $explained_error_message;
				}
				$order->update_status( 'failed', $order_note );
				$order->save();
				break;
			case 'ERROR':
				$order_note = sprintf( __( 'Swish payment error with payment request id: %s', 'wetail-payments-swish' ), Wetail_Payments_Swish_Utils::sanitize_string_for_order_note($payment_request_id) );
				if ( $error_code ) {
					$order_note .= ' - ' . $error_code . ': ' . $explained_error_message;
				}
				$order->update_status( 'failed', $order_note );
				$order->save();
				break;
			case 'CANCELLED':
				$order_note = sprintf( __( 'Swish payment cancelled with payment request id: %s', 'wetail-payments-swish' ), Wetail_Payments_Swish_Utils::sanitize_string_for_order_note($payment_request_id) );
				if ( $error_code ) {
					$order_note .= ' - ' . $error_code . ': ' . $explained_error_message;
				}
				$order->update_status( 'cancelled', $order_note );
				$order->save();
				break;
			default:
				Wetail_Payments_Swish::log( 'Swish callback received with unknown status: ' . $status, \WC_Log_Levels::WARNING );
		}
        Wetail_Payments_Swish::log( $order_note, \WC_Log_Levels::INFO );
		if ( $should_provide_details ) {
			$order->add_order_note( 'Swish payment error with payment request id: ' . Wetail_Payments_Swish_Utils::sanitize_string_for_order_note( $payment_request_id ) . ' - ' . Wetail_Payments_Swish_Utils::sanitize_string_for_order_note( $error_code ) . ': ' . Wetail_Payments_Swish_Utils::sanitize_string_for_order_note( $error_message ) );
            Wetail_Payments_Swish::log( 'Swish callback received with error: ' . $error_code . ': ' . $error_message, \WC_Log_Levels::WARNING );
		}
		$order->add_meta_data( Wetail_Payments_Swish_Utils::prefix( 'payment_reference' ), $payment_reference );
		$order->save_meta_data();

		return array(
			'success'       => $success,
			'order'         => $order,
			'order_note'    => $order_note,
			'error_code'    => $error_code,
			'error_message' => $error_message,
		);
	}

	/**
	 * Handles permission callback for a given request.
	 *
	 * @param \WP_REST_Request $request The REST request containing JSON parameters.
	 *
	 * @return bool Returns true if the order associated with the payment reference exists, otherwise false.
	 */
	public function order_permission_callback( $request ) {
		if ( ! $this->is_remote_host_allowed( $request ) ) {
			Wetail_Payments_Swish::log( 'Callback from unauthorized remote host', \WC_Log_Levels::WARNING );

			return false;
		}
		$data              = $request->get_json_params();
		$payment_reference = $data[ 'paymentReference' ];
		$id                = $data[ 'id' ];

		$callback_identifier_header = $request->get_header( 'callbackidentifier' );
		if ( ! $callback_identifier_header ) {
			Wetail_Payments_Swish::log( 'Callback identifier header not found', \WC_Log_Levels::WARNING );

			return false;
		}
		$callback_identifier = is_array( $callback_identifier_header ) ? array_values( $callback_identifier_header )[ 0 ] : $callback_identifier_header;

		Wetail_Payments_Swish::log( 'Received order callback' );
		Wetail_Payments_Swish::log( array(
			'id'                  => $id,
			'callback_identifier' => $callback_identifier,
			'payment_reference'   => $payment_reference,
		), \WC_Log_Levels::DEBUG );

		$order = Wetail_Payments_Swish_Utils::get_order_by_payment_id( $id );

		if ( ! $order ) {
			Wetail_Payments_Swish::log( 'Order not found', \WC_Log_Levels::WARNING );

			return false;
		}

		$identifier_check = $order->get_meta( Wetail_Payments_Swish_Utils::prefix( 'callback_identifier' ) ) === $callback_identifier;
		if ( ! $identifier_check ) {
			Wetail_Payments_Swish::log(
				array(
					'Callback identifier from order' => $order->get_meta( Wetail_Payments_Swish_Utils::prefix( 'callback_identifier' ) ),
					'Received callback identifier'   => $callback_identifier,
				),
				\WC_Log_Levels::DEBUG
			);

			return false;
		}
		$additional_checks_pass = false;

		if ( $identifier_check ) {
			$payeePaymentReference = $data[ 'payeePaymentReference' ] ?? null;
			$amount                = $data[ 'amount' ] ?? null;

			if ( ! $payeePaymentReference || ! $amount ) {
				Wetail_Payments_Swish::log( 'Missing required parameters', \WC_Log_Levels::WARNING );
				Wetail_Payments_Swish::log( array(
					'payeePaymentReference' => $payeePaymentReference,
					'amount'                => $amount,
				), \WC_Log_Levels::DEBUG );

				return false;
			} else {
				$ids_match              = ( $order->get_id() === (int) $payeePaymentReference );
				$expected_amount        = wc_format_decimal( (string) $order->get_total(), 2 );
				$received_amount        = wc_format_decimal( (string) $amount, 2 );
				$amounts_match          = ( $expected_amount === $received_amount );
				$additional_checks_pass = $ids_match && $amounts_match;
			}

			if ( ! $additional_checks_pass ) {
				Wetail_Payments_Swish::log( 'Additional checks failed', \WC_Log_Levels::WARNING );
				Wetail_Payments_Swish::log( array(
					'expected order id'          => $order->get_id(),
					'received payment reference' => $payeePaymentReference,
					'expected amount'            => $order->get_total(),
					'received amount'            => $amount,
				), \WC_Log_Levels::DEBUG );

				return false;
			}
		}

		Wetail_Payments_Swish::log( 'Order permission callback passed', \WC_Log_Levels::DEBUG );

		return true;
	}

	/**
	 * Handles the refund permission callback by processing the request data
	 * and determining if a refund exists for the given Swish refund ID.
	 *
	 * @param \WP_REST_Request $request The request object containing the JSON parameters.
	 *
	 * @return bool True if the refund exists, false otherwise.
	 */
	public function refund_permission_callback( $request ) {
		if ( ! $this->is_remote_host_allowed( $request ) ) {
			Wetail_Payments_Swish::log( 'Callback from unauthorized remote host', \WC_Log_Levels::WARNING );

			return false;
		}
		$data                     = $request->get_json_params();
		$id                       = $data[ 'id' ] ?? null;
		$amount                   = $data[ 'amount' ] ?? null;
		$originalPaymentReference = $data[ 'originalPaymentReference' ] ?? null;
		if (
			is_null( $id ) ||
			is_null( $amount ) ||
			is_null( $originalPaymentReference )
		) {
			Wetail_Payments_Swish::log( 'Refund callback missing required fields', \WC_Log_Levels::WARNING );

			return false;
		}

		Wetail_Payments_Swish::log( 'Received refund callback' );
		Wetail_Payments_Swish::log( array(
			'id'                       => $id,
			'originalPaymentReference' => $originalPaymentReference,
		), \WC_Log_Levels::DEBUG );

		$refund = Wetail_Payments_Swish_Utils::get_refund_by_swish_refund_id( $id );

		if ( ! $refund ) {
			Wetail_Payments_Swish::log( 'Refund not found', \WC_Log_Levels::WARNING );

			return false;
		}

		$additional_checks_pass = false;
		$order                  = wc_get_order( $refund->get_parent_id() );
		if ( ! $order ) {
			Wetail_Payments_Swish::log( 'Parent order not found', \WC_Log_Levels::WARNING );

			return false;
		}
		$expected_refund_amount     = wc_format_decimal( (string) abs( $refund->get_total() ), 2 );
		$received_refund_amount     = wc_format_decimal( (string) $amount, 2 );
		$expected_payment_reference = $order->get_meta( Wetail_Payments_Swish_Utils::prefix( 'payment_reference' ) );

		$additional_checks_pass =
			$expected_refund_amount === $received_refund_amount
			&&
			$expected_payment_reference == $originalPaymentReference;

		if ( ! $additional_checks_pass ) {
			Wetail_Payments_Swish::log( 'Additional checks failed', \WC_Log_Levels::WARNING );
			Wetail_Payments_Swish::log( array(
				'expected refund amount'     => $expected_refund_amount,
				'received refund amount'     => $amount,
				'expected payment reference' => $expected_payment_reference,
				'received payment reference' => $originalPaymentReference,
			), \WC_Log_Levels::DEBUG );

			return false;
		}

		Wetail_Payments_Swish::log( 'Refund permission callback passed', \WC_Log_Levels::DEBUG );

		return true;
	}

	/**
	 *
	 * @param \WP_REST_Request $request The callback request containing refund-related information.
	 */
	public function handle_refund_callback( $request ) {
		Wetail_Payments_Swish_Refund_Processor::process_refund_status( $request->get_json_params() );

		return new \WP_REST_Response(
			array( 'message' => 'Callback processed successfully.' ),
			200
		);
	}

	/**
	 * Handles the Swish callback by processing incoming data and responding with a success message.
	 *
	 * @param \WP_REST_Request $request The incoming REST request containing callback data.
	 *
	 * @return \WP_REST_Response The response indicating the callback was successfully processed.
	 */
	public function handle_order_callback( \WP_REST_Request $request ) {
		Wetail_Payments_Swish::log( 'Swish callback received', \WC_Log_Levels::INFO );
		// Process the incoming data.
		$data = $request->get_json_params();

		$results = self::process_order_callback_response( $data );

        Wetail_Payments_Swish::debug( $results );

		// Respond with a success message.
		return new \WP_REST_Response(
			array( 'message' => 'Callback processed successfully.' ),
			200
		);
	}

	/**
	 * Validates whether the request originates from an allowed remote host.
	 *
	 * @param \WP_REST_Request $request The request object to be validated.
	 *
	 * @return bool True if the remote host is allowed, false otherwise.
	 */
	private function is_remote_host_allowed( \WP_REST_Request $request ) {
		$ip = $this->get_request_ip( $request );
		if ( ! $ip ) {
			return false;
		}

		if (
			! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 )
			&&
			! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 )
		) {
			return false;
		}

		$allowed_ips = $this->get_production_swish_callback_ips();
		if ( ! empty( $allowed_ips ) && in_array( $ip, $allowed_ips, true ) ) {
			return true;
		}

		foreach ( self::ALLOWED_REMOTES as $cidr ) {
			if ( $this->ip_in_cidr( $ip, $cidr ) ) {
				return true;
			}
		}

		return false;

	}

	/**
	 * Retrieves the client's IP address from the request headers or server variables.
	 * The method checks common HTTP headers that may contain the client's IP, such as
	 * 'X-Forwarded-For', 'X-Real-IP', and 'CF-Connecting-IP', along with the REMOTE_ADDR server variable.
	 *
	 * @param \WP_REST_Request $request The request object containing the headers.
	 *
	 * @return string|null The client's IP address if found and valid, or null if no IP address can be determined.
	 */
	private function get_request_ip( \WP_REST_Request $request ) {
		$wc_ip = \WC_Geolocation::get_ip_address();
		if ( $wc_ip && filter_var( $wc_ip, FILTER_VALIDATE_IP ) ) {
			return $wc_ip;
		}

		$candidates = array(
			$request->get_header( 'x-forwarded-for' ),
			$request->get_header( 'x-real-ip' ),
			$request->get_header( 'cf-connecting-ip' ),
			isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : null,
		);

		foreach ( $candidates as $raw ) {
			if ( empty( $raw ) ) {
				continue;
			}
			// Headers may be arrays depending on environment.
			if ( is_array( $raw ) ) {
				$raw = reset( $raw );
			}
			// X-Forwarded-For can be a list: take the first IP.
			$first = trim( explode( ',', (string) $raw )[0] );
			if ( filter_var( $first, FILTER_VALIDATE_IP ) ) {
				return $first;
			}
		}

		return null;
	}

	/**
	 * Determines if a given IP address is within a specified CIDR range.
	 *
	 * @param string $ip The IP address to check.
	 * @param string $cidr The CIDR range to check against. If a single IP is provided
	 *                     instead of a CIDR range, it will be treated as a /32 range.
	 *
	 * @return bool True if the IP address is within the CIDR range, false otherwise.
	 */
	private function ip_in_cidr( $ip, $cidr ) {
		// Treat a single IP as /32
		if ( strpos( $cidr, '/' ) === false ) {
			$cidr .= '/32';
		}

		list( $subnet, $maskBits ) = explode( '/', $cidr, 2 );

		// Only handle IPv4 ranges here
		if ( ! filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return false;
		}

		$ipLong     = ip2long( $ip );
		$subnetLong = ip2long( $subnet );

		if ( $ipLong === false || $subnetLong === false ) {
			return false;
		}

		$maskBits = (int) $maskBits;
		if ( $maskBits < 0 ) {
			$maskBits = 0;
		}
		if ( $maskBits > 32 ) {
			$maskBits = 32;
		}

		$mask = $maskBits === 0 ? 0 : ( ~ ( ( 1 << ( 32 - $maskBits ) ) - 1 ) ) & 0xFFFFFFFF;

		return ( $ipLong & $mask ) === ( $subnetLong & $mask );
	}


	/**
	 * Retrieves a list of IP addresses associated with the Swish callback domain and caches them.
	 * The method fetches both IPv4 and IPv6 addresses if available, and caches the results
	 * to minimize DNS lookups. If the DNS lookup is not supported, the fallback gets the IPv4 addresses using `gethostbynamel`.
	 *
	 * @return string[] An array of unique IP addresses (both IPv4 and IPv6) retrieved from the Swish callback domain.
	 */
	private function get_production_swish_callback_ips() {
		$cache_key = 'wetail_swish_fqdn_ips';
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$ips = array();
		$ttl = null;

		if ( function_exists( 'dns_get_record' ) ) {
			Wetail_Payments_Swish::log( 'Using dns_get_record for Swish callback IPs', \WC_Log_Levels::DEBUG);
			$arecs = @dns_get_record( self::PRODUCTION_CALLBACK_FQDN, DNS_A );
			if ( is_array( $arecs ) ) {
				foreach ( $arecs as $rec ) {
					if ( ! empty( $rec[ 'ip' ] ) && filter_var( $rec[ 'ip' ], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
						$ips[] = $rec[ 'ip' ];
						if ( isset( $rec[ 'ttl' ] ) && is_int( $rec[ 'ttl' ] ) ) {
							$ttl = is_null( $ttl ) ? $rec[ 'ttl' ] : min( $ttl, $rec[ 'ttl' ] );
						}
					}
				}
			}

			$aaaarecs = @dns_get_record( self::PRODUCTION_CALLBACK_FQDN, DNS_AAAA );
			if ( is_array( $aaaarecs ) ) {
				foreach ( $aaaarecs as $rec ) {
					if ( ! empty( $rec[ 'ipv6' ] ) && filter_var( $rec[ 'ipv6' ], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
						$ips[] = $rec[ 'ipv6' ];
						if ( isset( $rec[ 'ttl' ] ) && is_int( $rec[ 'ttl' ] ) ) {
							$ttl = is_null( $ttl ) ? $rec[ 'ttl' ] : min( $ttl, $rec[ 'ttl' ] );
						}
					}
				}
			}
		} elseif ( function_exists( 'gethostbynamel' ) ) {
			Wetail_Payments_Swish::log( 'Using gethostbynamel for Swish callback IPs', \WC_Log_Levels::DEBUG );
			$ipv4 = @gethostbynamel( self::PRODUCTION_CALLBACK_FQDN );
			if ( is_array( $ipv4 ) ) {
				foreach ( $ipv4 as $addr ) {
					if ( filter_var( $addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
						$ips[] = $addr;
					}
				}
			}
		} else {
			Wetail_Payments_Swish::log( 'DNS lookup not supported, falling back to intermediary', \WC_Log_Levels::WARNING );;
			$url    = SWISH_API_BASEURL_PRODUCTION . '/internal/swish_production_callback_sources';

			$result = wp_remote_get(
				$url,
				array(
					'method'      => 'GET',
					'sslverify'   => true,
					'curl_ssl_version' => CURL_SSLVERSION_TLSv1_2,
				)
			);
			if ( is_wp_error( $result ) ) {
				Wetail_Payments_Swish::log( 'Error retrieving swish IPs: ' . $result->get_error_message(), \WC_Log_Levels::ERROR );
			} else {
				$code = wp_remote_retrieve_response_code( $result );
				if ( 200 === $code ) {
					$body = wp_remote_retrieve_body( $result );
					$body = json_decode( $body, true );
					$ips  = $body[ 'addresses' ] ?? [];
					$ttl  = intval( $body[ 'ttl' ] ?? 300 );
				} else {
					Wetail_Payments_Swish::log( 'Error retrieving swish IPs: ' . wp_remote_retrieve_response_message( $result ), \WC_Log_Levels::ERROR );
				}
			}
		}
		$ips    = array_values( array_unique( $ips ) );
		$expiry = ( is_int( $ttl ) && $ttl > 0 ) ? $ttl : 300;
		set_transient( $cache_key, $ips, $expiry );

		Wetail_Payments_Swish::log( 'Swish callback IPs retrieved', \WC_Log_Levels::DEBUG );
		Wetail_Payments_Swish::log( $ips, \WC_Log_Levels::DEBUG );
		Wetail_Payments_Swish::log( 'Swish callback IPs cached for ' . $expiry . ' seconds', \WC_Log_Levels::DEBUG );

		return $ips;
	}
}
