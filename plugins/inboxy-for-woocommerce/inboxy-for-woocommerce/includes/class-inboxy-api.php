<?php
/**
 * Inboxy API Client
 *
 * Handles communication with Inboxy API
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST client for the store-facing Inboxy endpoints: saving/reading the
 * WooCommerce config, fetching webhook credentials, and testing/deleting
 * the connection.
 */
class Inboxy_API {

	/**
	 * Decrypted Inboxy API token sent as the bearer credential on every
	 * request, or null when the site has none configured.
	 *
	 * @var string|null
	 */
	private $api_token;

	/**
	 * Base URL of the Inboxy API, from the INBOXY_API_URL constant.
	 *
	 * @var string
	 */
	private $api_url;

	/**
	 * Constructor.
	 *
	 * @param string|null $api_token Inboxy API token to authenticate requests with; null leaves the client unauthenticated (only valid for endpoints that do not require it).
	 */
	public function __construct( $api_token = null ) {
		$this->api_token = $api_token;
		$this->api_url   = INBOXY_API_URL;
	}

	/**
	 * Make API request.
	 *
	 * @param string     $endpoint API path beginning with a slash, appended to $api_url.
	 * @param string     $method   HTTP method, e.g. 'GET', 'POST', 'PUT', 'PATCH' or 'DELETE'.
	 * @param array|null $body     Request payload to JSON-encode as the body; ignored for methods other than POST/PUT/PATCH.
	 * @return array|WP_Error Decoded JSON response body on success (2xx/3xx), or a WP_Error describing the transport or API failure.
	 */
	private function request( $endpoint, $method = 'GET', $body = null ) {
		$url = $this->api_url . $endpoint;

		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization'              => 'Bearer ' . $this->api_token,
				'Content-Type'               => 'application/json',
				'Accept'                     => 'application/json',
				'User-Agent'                 => 'Inboxy-WooCommerce-Plugin/' . INBOXY_WC_VERSION,
				// Informational on every call, so Inboxy's own logs can say
				// which plugin made a request. The version Inboxy shows is the
				// one the plugin reports (Inboxy_Version_Report).
				'X-Inboxy-Connector-Version' => INBOXY_WC_VERSION,
			),
		);

		if ( null !== $body && in_array( $method, array( 'POST', 'PUT', 'PATCH' ), true ) ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );
		$data        = json_decode( $body, true );

		if ( $status_code >= 400 ) {
			$error_message = self::envelope_error_text( $data );
			if ( null === $error_message ) {
				$error_message = isset( $data['message'] ) && is_string( $data['message'] )
					? $data['message']
					: ( isset( $data['error'] ) && is_string( $data['error'] ) ? $data['error'] : __( 'API request failed.', 'inboxy-for-woocommerce' ) );
			}

			// Handle specific error codes.
			if ( 401 === $status_code ) {
				$error_message = __( 'Invalid API token. Please check your token and try again.', 'inboxy-for-woocommerce' );
			} elseif ( 403 === $status_code ) {
				$error_message = __( 'Access denied. Your API token may not have the required permissions.', 'inboxy-for-woocommerce' );
			} elseif ( 404 === $status_code ) {
				$error_message = __( 'API endpoint not found. Please update the plugin.', 'inboxy-for-woocommerce' );
			} elseif ( $status_code >= 500 ) {
				$error_message = __( 'Inboxy server error. Please try again later.', 'inboxy-for-woocommerce' );
			}

			return new WP_Error(
				'inboxy_api_error',
				$error_message,
				array(
					'status_code' => $status_code,
					'response'    => $data,
				)
			);
		}

		return $data;
	}

	/**
	 * The readable reason inside Inboxy's error envelope, or null.
	 *
	 * STAB-WP-012: every error Inboxy returns to an API-token caller is
	 * `{ success: false, error: { code, message, details? } }`. Code that read
	 * `error` as a string got an array, so WordPress showed "[object Object]"
	 * (OTP setup, and the shopper-facing OTP send/verify messages) or passed an
	 * array where a message belongs. The provider's own reason, when a route
	 * gave one, is `details.reason`; otherwise `message`.
	 *
	 * @param mixed $data Decoded response body.
	 * @return string|null The reason to show, or null when the body is not an envelope.
	 */
	public static function envelope_error_text( $data ) {
		if ( ! is_array( $data ) || ! isset( $data['error'] ) || ! is_array( $data['error'] ) ) {
			return null;
		}
		$error   = $data['error'];
		$details = isset( $error['details'] ) && is_array( $error['details'] ) ? $error['details'] : array();
		if ( isset( $details['reason'] ) && is_string( $details['reason'] ) && '' !== $details['reason'] ) {
			return $details['reason'];
		}
		if ( isset( $error['message'] ) && is_string( $error['message'] ) && '' !== $error['message'] ) {
			return $error['message'];
		}
		return null;
	}

	/**
	 * Get webhook credentials from Inboxy.
	 *
	 * @return array|WP_Error Array with 'webhookUrl', 'webhookSecret' and 'requiredWebhooks' on success, or a WP_Error if the request failed or the response was malformed.
	 */
	public function get_webhook_credentials() {
		$response = $this->request( '/api/v1/woocommerce/webhook-credentials', 'GET' );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		// Validate response structure.
		if ( ! isset( $response['webhookUrl'] ) || ! isset( $response['webhookSecret'] ) ) {
			return new WP_Error(
				'inboxy_invalid_response',
				__( 'Invalid response from Inboxy API. Missing webhook credentials.', 'inboxy-for-woocommerce' )
			);
		}

		return array(
			'webhookUrl'       => $response['webhookUrl'],
			'webhookSecret'    => $response['webhookSecret'],
			'requiredWebhooks' => $response['requiredWebhooks'] ?? $this->get_default_webhooks(),
		);
	}

	/**
	 * Save WooCommerce configuration to Inboxy.
	 *
	 * @param array $config Store connection details — storeUrl, consumerKey, consumerSecret and the sync-flag overrides from Inboxy_Consent::api_flags(); merged over defaults before sending.
	 * @return true|WP_Error True once Inboxy confirms the store is reachable and CONNECTED; a WP_Error if a required field is missing, the request failed, or Inboxy could not reach the store's REST API.
	 */
	public function save_config( $config ) {
		// Validate required fields.
		$required_fields = array( 'storeUrl', 'consumerKey', 'consumerSecret' );

		foreach ( $required_fields as $field ) {
			if ( empty( $config[ $field ] ) ) {
				return new WP_Error(
					'inboxy_missing_field',
					sprintf(
						/* translators: %s: name of the field the Inboxy API response did not include. */
						__( 'Missing required field: %s', 'inboxy-for-woocommerce' ),
						$field
					)
				);
			}
		}

		// Set defaults.
		$config = wp_parse_args(
			$config,
			array(
				'syncProducts'    => false,
				'syncOrders'      => false,
				'syncCustomers'   => false,
				'autoSyncEnabled' => true,
				'syncIntervalMin' => 5,
			)
		);

		$response = $this->request( '/api/v1/woocommerce/config', 'POST', $config );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		// The API persists credentials and then calls back into this store.
		// HTTP 201 alone is not enough: a blocked REST API or bad key leaves
		// the config in ERROR and must not be presented as connected.
		$test_result  = isset( $response['testResult'] ) && is_array( $response['testResult'] )
			? $response['testResult']
			: array();
		$saved_config = isset( $response['data'] ) && is_array( $response['data'] )
			? $response['data']
			: array();

		if ( empty( $test_result['success'] ) || ( ( $saved_config['status'] ?? '' ) !== 'CONNECTED' ) ) {
			$message = $test_result['message'] ?? $test_result['error'] ?? __(
				'Inboxy saved the store but could not reach the WooCommerce REST API.',
				'inboxy-for-woocommerce'
			);
			return new WP_Error( 'inboxy_store_unreachable', $message, $response );
		}

		return true;
	}

	/**
	 * Send the merchant's Data Sharing choices to Inboxy (EC08-03).
	 *
	 * Flags only: the store's REST key and secret are sent once at connect and
	 * never kept here, so the full save_config() could not carry a later
	 * change. `storeUrl` lets Inboxy refuse a site its company has since
	 * replaced with another store.
	 *
	 * @param array $flags `syncProducts`/`syncOrders`/`syncCustomers` booleans, from Inboxy_Consent::api_flags().
	 * @return true|WP_Error True once Inboxy stored the flags; a WP_Error on transport/API failure.
	 */
	public function save_sharing( $flags ) {
		$body = array( 'storeUrl' => get_site_url() );
		foreach ( array( 'syncProducts', 'syncOrders', 'syncCustomers' ) as $key ) {
			if ( isset( $flags[ $key ] ) ) {
				$body[ $key ] = (bool) $flags[ $key ];
			}
		}

		$response = $this->request( '/api/v1/woocommerce/config/sharing', 'PATCH', $body );

		return is_wp_error( $response ) ? $response : true;
	}

	/**
	 * Delete WooCommerce configuration from Inboxy.
	 *
	 * @return true Always true — a failed remote delete is logged, not surfaced, so local cleanup (options, webhooks) still proceeds.
	 */
	public function delete_config() {
		$response = $this->request( '/api/v1/woocommerce/config', 'DELETE' );

		if ( is_wp_error( $response ) ) {
			// Log but don't fail - we still want to clean up locally.
			Inboxy_Log::debug( 'Failed to delete config from API: ' . $response->get_error_message() );
		}

		return true;
	}

	/**
	 * Test connection to Inboxy.
	 *
	 * @return array|WP_Error Raw decoded response from the Inboxy test endpoint, or a WP_Error on transport/API failure.
	 */
	public function test_connection() {
		$response = $this->request(
			'/api/v1/woocommerce/test',
			'POST',
			array(
				'storeUrl' => get_site_url(),
			)
		);

		return $response;
	}

	/**
	 * Read the company's order-confirmation configuration.
	 *
	 * STAB-WP-005. Requires the token to carry `order-confirmation:write`.
	 *
	 * @return array|WP_Error The decoded config, or a WP_Error.
	 */
	public function get_order_confirmation_config() {
		return $this->request( '/api/v1/order-confirmation/config', 'GET' );
	}

	/**
	 * Read the order-confirmation template statuses.
	 *
	 * @return array|WP_Error The decoded template listing, or a WP_Error.
	 */
	public function get_order_confirmation_templates() {
		return $this->request( '/api/v1/order-confirmation/config/templates', 'GET' );
	}

	/**
	 * Flip the two order-confirmation switches a plugin token may change.
	 *
	 * Only `enabled` and `autoSend` are sent, and the API refuses any other
	 * field from a plugin token — so this method sending more would be a 403,
	 * not a silent write. That is deliberate on both sides.
	 *
	 * @param bool $enabled   Whether order confirmation runs at all.
	 * @param bool $auto_send Whether it sends without a human pressing send.
	 * @return array|WP_Error The saved config, or a WP_Error.
	 */
	public function set_order_confirmation( $enabled, $auto_send ) {
		return $this->request(
			'/api/v1/order-confirmation/config',
			'PUT',
			array(
				'enabled'  => (bool) $enabled,
				'autoSend' => (bool) $auto_send,
			)
		);
	}

	/**
	 * Send one order-confirmation test message.
	 *
	 * The merchant's own number and the merchant's own message allowance, so
	 * this is never called except from an explicit click.
	 *
	 * @param string $phone Phone number in international format.
	 * @return array|WP_Error The API's own result, whose error text names the real blocker.
	 */
	public function send_order_confirmation_test( $phone ) {
		return $this->request(
			'/api/v1/order-confirmation/config/test-send',
			'POST',
			array( 'phone' => $phone )
		);
	}

	/**
	 * The store's WhatsApp messages as Inboxy sets them up (2026-10-19).
	 *
	 * Abandoned-cart reminders and order updates (with the review request) are
	 * set up on their own pages in Inboxy, the same way on every platform; the
	 * plugin no longer installs automations for them. This reads the store's
	 * real state from those pages, the page links for this store, and any older
	 * automation still sending the same message.
	 *
	 * @param string $site This site's host, so Inboxy picks this store when the company has several.
	 * @return array|WP_Error The setup, or a WP_Error.
	 */
	public function get_messages_setup( $site ) {
		return $this->request(
			'/api/v1/woocommerce/messages-setup?site=' . rawurlencode( (string) $site ),
			'GET'
		);
	}

	/**
	 * Pause an older automation that still sends one of those messages.
	 *
	 * Inboxy pauses it only when it is still a duplicate AND was installed from
	 * a recipe — a plugin token can never touch a workflow the merchant built by
	 * hand. The pause is recorded in Inboxy's activity log.
	 *
	 * @param string $kind        CART_REMINDERS or ORDER_UPDATES.
	 * @param string $workflow_id The automation to pause.
	 * @return array|WP_Error Inboxy's answer, or a WP_Error.
	 */
	public function pause_still_running( $kind, $workflow_id ) {
		return $this->request(
			'/api/v1/woocommerce/messages-setup/pause',
			'POST',
			array(
				'kind'       => (string) $kind,
				'workflowId' => (string) $workflow_id,
			)
		);
	}

	/**
	 * Fetch the storefront widget's id.
	 *
	 * STAB-WP-007. `GET /widget/embed-code` returns the whole snippet plus the
	 * widget token; the plugin only wants the token, because it builds the
	 * snippet itself from the documented loader contract. Pasting Inboxy's
	 * generated HTML into `wp_footer` would mean a change on our side silently
	 * rewriting markup on every merchant's storefront.
	 *
	 * @return string|WP_Error The widget token, or a WP_Error when the request failed or the company has no widget yet.
	 */
	public function get_widget_id() {
		$response = $this->request( '/api/v1/widget/embed-code', 'GET' );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['widgetToken'] ) || ! is_string( $response['widgetToken'] ) ) {
			return new WP_Error(
				'inboxy_no_widget',
				__( 'Your Inboxy account does not have a website chat widget yet. Create one in Inboxy, then refresh this page.', 'inboxy-for-woocommerce' )
			);
		}

		return $response['widgetToken'];
	}

	/**
	 * Product reviews on the storefront (REV, 2026-11-20): the store's public
	 * reviews key and whether the merchant switched «show on store» on in Inboxy.
	 * The key reads published reviews only; it is printed in the product page.
	 *
	 * @return array|WP_Error `{ enabled: bool, key: string|null }`, or a WP_Error.
	 */
	public function get_reviews_config() {
		return $this->request( '/api/v1/woocommerce/reviews-config', 'GET' );
	}

	/**
	 * Tell Inboxy which plugin, WordPress and WooCommerce versions this store
	 * runs (EC-06 / EC08-M1). See Inboxy_Version_Report for what is sent and when.
	 *
	 * @param array $payload `connectorVersion`, `wpVersion`, `wcVersion` and `storeUrl`, from Inboxy_Version_Report::payload().
	 * @return array|WP_Error The decoded answer, or a WP_Error (a 404 from an Inboxy that predates the route is one).
	 */
	public function report_connector_status( $payload ) {
		return $this->request( '/api/v1/woocommerce/connector-status', 'POST', $payload );
	}

	/**
	 * Get connection status from Inboxy
	 */
	public function get_status() {
		$response = $this->request( '/api/v1/woocommerce/config', 'GET' );

		if ( is_wp_error( $response ) ) {
			return array(
				'connected' => false,
				'error'     => $response->get_error_message(),
			);
		}

		$config = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : null;
		if ( ! $config ) {
			return array(
				'connected' => false,
				'error'     => __( 'Store is not configured.', 'inboxy-for-woocommerce' ),
			);
		}

		return array(
			'connected'      => ( $config['status'] ?? '' ) === 'CONNECTED',
			'error'          => $config['statusMessage'] ?? null,
			'lastSync'       => $config['lastSyncAt'] ?? null,
			'ordersCount'    => $config['ordersCount'] ?? 0,
			'productsCount'  => $config['productsCount'] ?? 0,
			'customersCount' => $config['customersCount'] ?? 0,
		);
	}

	/**
	 * Get default required webhooks
	 */
	private function get_default_webhooks() {
		return array(
			array(
				'topic' => 'order.created',
				'name'  => 'Inboxy - Order Created',
			),
			array(
				'topic' => 'order.updated',
				'name'  => 'Inboxy - Order Updated',
			),
			array(
				'topic' => 'order.deleted',
				'name'  => 'Inboxy - Order Deleted',
			),
			array(
				'topic' => 'product.created',
				'name'  => 'Inboxy - Product Created',
			),
			array(
				'topic' => 'product.updated',
				'name'  => 'Inboxy - Product Updated',
			),
			array(
				'topic' => 'product.deleted',
				'name'  => 'Inboxy - Product Deleted',
			),
			array(
				'topic' => 'customer.created',
				'name'  => 'Inboxy - Customer Created',
			),
			array(
				'topic' => 'customer.updated',
				'name'  => 'Inboxy - Customer Updated',
			),
		);
	}
}
