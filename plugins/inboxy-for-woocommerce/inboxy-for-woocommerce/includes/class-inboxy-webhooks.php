<?php
/**
 * Inboxy Webhooks Manager
 *
 * Handles WooCommerce webhook registration and management
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates, deletes and inspects the WooCommerce webhooks this plugin owns —
 * identified by the "Inboxy - " name prefix — that deliver order, product
 * and customer events to the Inboxy API.
 */
class Inboxy_Webhooks {

	/**
	 * Webhook name prefix for identification
	 */
	const WEBHOOK_PREFIX = 'Inboxy - ';

	/**
	 * Topic => human-readable label for every webhook this plugin manages.
	 *
	 * @var array<string, string>
	 */
	private $webhook_topics = array(
		'order.created'    => 'Order Created',
		'order.updated'    => 'Order Updated',
		'order.deleted'    => 'Order Deleted',
		'product.created'  => 'Product Created',
		'product.updated'  => 'Product Updated',
		'product.deleted'  => 'Product Deleted',
		'customer.created' => 'Customer Created',
		'customer.updated' => 'Customer Updated',
	);

	/** Register guards for checkout changes, WooCommerce REST updates and queued deliveries. */
	public static function init() {
		add_filter( 'woocommerce_webhook_should_deliver', array( __CLASS__, 'allow_delivery' ), 10, 2 );
		add_filter( 'pre_http_request', array( __CLASS__, 'guard_queued_delivery' ), 1, 2 );
		// WC_Webhook inherits WC_Data's "data" object type.
		add_action( 'woocommerce_before_data_object_save', array( __CLASS__, 'guard_webhook_status' ) );
	}

	/**
	 * Check the merchant's choice for a WooCommerce event.
	 *
	 * @param string $topic WooCommerce resource and event, e.g. order.updated.
	 * @return bool Whether this category may leave the store.
	 */
	public static function topic_enabled( $topic ) {
		$resource = explode( '.', $topic, 2 )[0];
		return in_array( $resource, array( 'order', 'product', 'customer' ), true )
			&& Inboxy_Consent::is_enabled( 'sync_' . $resource . 's' );
	}

	/**
	 * Stored IDs cover renamed hooks. The name and service endpoint identify orphaned or freshly created hooks.
	 *
	 * @param WC_Webhook $webhook WooCommerce webhook.
	 * @return bool Whether the webhook belongs to this connector.
	 */
	public static function is_owned( $webhook ) {
		return ( 0 === strpos( $webhook->get_name(), self::WEBHOOK_PREFIX )
			&& '/api/v1/woocommerce/webhook' === wp_parse_url( $webhook->get_delivery_url(), PHP_URL_PATH ) )
			|| in_array( (int) $webhook->get_id(), array_map( 'intval', (array) Inboxy_Options::get( 'inboxy2_webhook_ids', array() ) ), true );
	}

	/**
	 * Apply the local choice even when Inboxy re-registers the webhook using WooCommerce's REST API.
	 *
	 * @param WC_Data $candidate Object that WooCommerce is about to save.
	 */
	public static function guard_webhook_status( $candidate ) {
		if ( $candidate instanceof WC_Webhook && 'active' === $candidate->get_status() && self::is_owned( $candidate ) && ! self::topic_enabled( $candidate->get_topic() ) ) {
			$candidate->set_status( 'paused' );
		}
	}

	/**
	 * Prevent WooCommerce from queuing work for an opted-out category.
	 *
	 * @param bool       $allow Original delivery decision.
	 * @param WC_Webhook $webhook Webhook about to be scheduled.
	 * @return bool Delivery decision.
	 */
	public static function allow_delivery( $allow, $webhook ) {
		return $allow && ( ! self::is_owned( $webhook ) || self::topic_enabled( $webhook->get_topic() ) );
	}

	/**
	 * A previously queued job calls WC_Webhook::deliver() directly, bypassing the status and queue filter.
	 *
	 * @param mixed $response WordPress HTTP short-circuit response.
	 * @param array $args HTTP request arguments.
	 * @return mixed Original response, or a local refusal with no outbound request.
	 */
	public static function guard_queued_delivery( $response, $args ) {
		$id = is_array( $args['headers'] ) ? ( $args['headers']['X-WC-Webhook-ID'] ?? 0 ) : 0;
		if ( $id ) {
			$webhook = wc_get_webhook( $id );
			if ( $webhook && self::is_owned( $webhook ) && ( ! self::topic_enabled( $webhook->get_topic() ) || ! Inboxy_Options::get( 'inboxy2_connected' ) ) ) {
				return new WP_Error( 'inboxy_sharing_disabled', __( 'Sharing this record with Inboxy is disabled.', 'inboxy-for-woocommerce' ) );
			}
		}
		return $response;
	}

	/**
	 * Drop old jobs before disabling the plugin or sharing again. WC's async
	 * callback does not check the persisted webhook status.
	 *
	 * @param int[] $paused Owned webhook IDs that must no longer send.
	 */
	public static function cancel_pending( $paused ) {
		if ( ! $paused || ! function_exists( 'as_get_scheduled_actions' ) ) {
			return;
		}
		$offset = 0;
		do {
			$actions    = as_get_scheduled_actions(
				array(
					'hook'     => 'woocommerce_deliver_webhook_async',
					'group'    => 'woocommerce-webhooks',
					'status'   => 'pending',
					'orderby'  => 'action_id',
					'order'    => 'ASC',
					'per_page' => 100,
					'offset'   => $offset,
				)
			);
			$batch_size = count( $actions );
			foreach ( $actions as $action ) {
				$args = $action->get_args();
				if ( in_array( (int) ( $args['webhook_id'] ?? 0 ), $paused, true )
					&& as_unschedule_action( 'woocommerce_deliver_webhook_async', $args, 'woocommerce-webhooks' ) ) {
					continue;
				}
				++$offset;
			}
		} while ( 100 === $batch_size );
	}

	/**
	 * Register all required webhooks.
	 *
	 * @param string $delivery_url URL Inboxy gave us to POST webhook payloads to.
	 * @param string $secret       Shared HMAC secret WooCommerce signs each payload with, so Inboxy can verify it.
	 * @return array|WP_Error The list of created webhook IDs, or a WP_Error (with every created webhook rolled back) if any topic failed to register.
	 */
	public function register_all( $delivery_url, $secret ) {
		if ( ! class_exists( 'WC_Webhook' ) ) {
			return new WP_Error(
				'inboxy_webhook_class_missing',
				__( 'WooCommerce webhook class not found. Please make sure WooCommerce is properly installed.', 'inboxy-for-woocommerce' )
			);
		}

		// First, delete any existing Inboxy webhooks.
		$this->delete_all();

		$created_webhooks = array();
		$errors           = array();

		foreach ( $this->webhook_topics as $topic => $label ) {
			$result = $this->create_webhook( $topic, $label, $delivery_url, $secret );

			if ( is_wp_error( $result ) ) {
				$errors[] = sprintf( '%s: %s', $topic, $result->get_error_message() );
			} else {
				$created_webhooks[] = $result;
			}
		}

		// If any webhooks failed, roll back and return error.
		if ( ! empty( $errors ) ) {
			// Delete any webhooks that were created.
			foreach ( $created_webhooks as $webhook_id ) {
				$this->delete_webhook( $webhook_id );
			}

			return new WP_Error(
				'inboxy_webhook_creation_failed',
				__( 'Failed to create webhooks: ', 'inboxy-for-woocommerce' ) . implode( ', ', $errors )
			);
		}

		// Store webhook IDs for later reference.
		Inboxy_Options::set( 'inboxy2_webhook_ids', $created_webhooks );

		return $created_webhooks;
	}

	/**
	 * Create a single webhook.
	 *
	 * @param string $topic         WooCommerce webhook topic, e.g. 'order.created'.
	 * @param string $label         Human-readable label appended to self::WEBHOOK_PREFIX for the webhook's name.
	 * @param string $delivery_url  URL Inboxy gave us to POST this webhook's payloads to.
	 * @param string $secret        Shared HMAC secret WooCommerce signs the payload with.
	 * @return int|WP_Error The new webhook's ID, or a WP_Error if WooCommerce failed to save it.
	 */
	private function create_webhook( $topic, $label, $delivery_url, $secret ) {
		$webhook = new WC_Webhook();

		$webhook->set_name( self::WEBHOOK_PREFIX . $label );
		$webhook->set_topic( $topic );
		$webhook->set_delivery_url( $delivery_url );
		$webhook->set_secret( $secret );
		$webhook->set_status( self::topic_enabled( $topic ) ? 'active' : 'paused' );
		$webhook->set_user_id( get_current_user_id() );
		$webhook->set_api_version( 'wp_api_v3' );

		try {
			$webhook_id = $webhook->save();

			if ( ! $webhook_id ) {
				return new WP_Error(
					'inboxy_webhook_save_failed',
					sprintf(
						/* translators: %s: WooCommerce webhook topic, for example order.created. */
						__( 'Failed to save webhook for topic: %s', 'inboxy-for-woocommerce' ),
						$topic
					)
				);
			}

			return $webhook_id;

		} catch ( Exception $e ) {
			return new WP_Error(
				'inboxy_webhook_exception',
				$e->getMessage()
			);
		}
	}

	/**
	 * Delete all Inboxy webhooks
	 */
	public function delete_all() {
		// Delete by stored IDs.
		$webhook_ids = Inboxy_Options::get( 'inboxy2_webhook_ids', array() );

		foreach ( $webhook_ids as $webhook_id ) {
			$this->delete_webhook( $webhook_id );
		}

		// Also find and delete by name prefix (in case of orphaned webhooks).
		$this->delete_by_prefix();

		Inboxy_Options::delete( 'inboxy2_webhook_ids' );
	}

	/**
	 * Delete a single webhook by ID.
	 *
	 * @param int|string $webhook_id WooCommerce webhook post ID; falsy values (0, '', null) are treated as nothing-to-delete.
	 */
	private function delete_webhook( $webhook_id ) {
		if ( ! $webhook_id ) {
			return;
		}

		try {
			$webhook = wc_get_webhook( $webhook_id );

			if ( $webhook ) {
				$webhook->delete( true );
			}
		} catch ( Exception $e ) {
			Inboxy_Log::debug( 'Failed to delete webhook ' . $webhook_id . ': ' . $e->getMessage() );
		}
	}

	/**
	 * Delete webhooks by name prefix.
	 */
	private function delete_by_prefix() {
		global $wpdb;

		// Get all webhook IDs with our prefix.
		$table_name = $wpdb->prefix . 'wc_webhooks';

		// Check if table exists.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
			return;
		}

		$webhook_ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT webhook_id FROM %i WHERE name LIKE %s',
				$table_name,
				self::WEBHOOK_PREFIX . '%'
			)
		);

		foreach ( $webhook_ids as $webhook_id ) {
			$this->delete_webhook( $webhook_id );
		}
	}

	/**
	 * Get list of registered Inboxy webhooks.
	 *
	 * @return array List of associative arrays (webhook_id, name, topic, status, delivery_url, date_created, date_modified), newest first; empty if the webhooks table does not exist or nothing matches.
	 */
	public function get_all() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'wc_webhooks';

		// Check if table exists.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
			return array();
		}

		$webhooks = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT webhook_id, name, topic, status, delivery_url, date_created, date_modified
             FROM %i
             WHERE name LIKE %s
             ORDER BY date_created DESC',
				$table_name,
				self::WEBHOOK_PREFIX . '%'
			),
			ARRAY_A
		);

		return $webhooks ? $webhooks : array();
	}

	/**
	 * Check if all required webhooks are registered.
	 *
	 * @return bool True if every topic in $this->webhook_topics has a matching registered webhook.
	 */
	public function are_all_registered() {
		$registered        = $this->get_all();
		$registered_topics = wp_list_pluck( $registered, 'topic' );

		foreach ( array_keys( $this->webhook_topics ) as $required_topic ) {
			if ( ! in_array( $required_topic, $registered_topics, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get webhook status summary
	 */
	public function get_status_summary() {
		$webhooks = $this->get_all();
		$summary  = array(
			'total'    => count( $webhooks ),
			'active'   => 0,
			'disabled' => 0,
			'paused'   => 0,
			'topics'   => array(),
		);

		foreach ( $webhooks as $webhook ) {
			$summary['topics'][ $webhook['topic'] ] = $webhook['status'];

			switch ( $webhook['status'] ) {
				case 'active':
					++$summary['active'];
					break;
				case 'disabled':
					++$summary['disabled'];
					break;
				case 'paused':
					++$summary['paused'];
					break;
			}
		}

		return $summary;
	}

	/**
	 * Verify webhook delivery URL is accessible.
	 *
	 * @param string $url URL to HEAD-check, normally the Inboxy delivery URL used by all registered webhooks.
	 * @return bool True if the URL answered with a status WooCommerce would accept from a webhook endpoint.
	 */
	public function verify_delivery_url( $url ) {
		$response = wp_remote_head(
			$url,
			array(
				'timeout'   => 10,
				'sslverify' => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		// Accept 200, 401, 405 (some servers don't allow HEAD).
		$status = wp_remote_retrieve_response_code( $response );
		return in_array( $status, array( 200, 401, 405 ), true );
	}

	/**
	 * Get required webhook topics
	 */
	public function get_required_topics() {
		return $this->webhook_topics;
	}
}
