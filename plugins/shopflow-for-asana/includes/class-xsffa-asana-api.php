<?php
/**
 * ShopFlow Asana API Integration.
 *
 * @package shopflow-for-asana
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class XSFFA_Asana_Api
 *
 * Handles syncing WooCommerce orders to Asana when status changes.
 */
class XSFFA_Asana_Api {
	/**
	 * Asana order meta-key.
	 *
	 * @var string
	 */
	public const ASANA_ORDER_META_KEY = '_xsffa_asana_task_id';

	/**
	 * Previous (incorrectly prefixed, copy-pasted from another plugin) meta
	 * key. Kept read-only for backwards compatibility with orders synced
	 * before this was fixed; never written to new orders.
	 *
	 * @var string
	 */
	public const LEGACY_ASANA_ORDER_META_KEY = '_xclickpw_asana_task_id';

	/**
	 * Order statuses to sync.
	 *
	 * @var array
	 */
	public const ORDER_STATUSES = array( 'processing', 'completed', 'on-hold', 'pending' );

	/**
	 * Maximum number of orders to sync in a single request.
	 */
	public const MAX_ORDERS_PER_REQUEST = 5;

	/**
	 * API Base URL
	 *
	 * @var string
	 */
	private string $asana_api_url = 'https://app.asana.com/api/1.0';

	/**
	 * Asana API token.
	 *
	 * @var string
	 */
	private string $asana_api_token;

	/**
	 * Asana project ID.
	 *
	 * @var string
	 */
	private string $asana_project_id;

	/**
	 * Asana workspace ID.
	 *
	 * @var string
	 */
	private string $asana_workspace_id;

	/**
	 * Human-readable reason the most recent Asana API request failed, if any.
	 *
	 * @var string
	 */
	private string $last_error = '';

	/**
	 * Gets the Asana task ID an order was synced with, checking the current
	 * meta key first and falling back to the legacy key for orders synced
	 * before it was renamed.
	 *
	 * @param WC_Order $order WooCommerce Order object.
	 * @return string Asana task ID, or an empty string if never synced.
	 */
	public static function get_synced_task_id( $order ): string {
		$task_id = $order->get_meta( self::ASANA_ORDER_META_KEY, true );

		if ( ! $task_id ) {
			$task_id = $order->get_meta( self::LEGACY_ASANA_ORDER_META_KEY, true );
		}

		return $task_id;
	}

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'init_options' ) );
		add_action( 'woocommerce_thankyou', array( $this, 'sync_order' ) );
	}

	/**
	 * Initialize options.
	 */
	public function init_options(): void {
		$this->asana_api_token    = xsffa_core()->settings->options['access_token'] ?? '';
		$this->asana_project_id   = xsffa_core()->settings->options['project_id'] ?? '';
		$this->asana_workspace_id = xsffa_core()->settings->options['workspace_id'] ?? '';
	}

	/**
	 * Sync all WooCommerce orders to Asana in bulk.
	 *
	 * @param int $offset The offset for the current batch.
	 * @return array An array containing the remaining orders count.
	 */
	public function sync_all_orders( int $offset = 0 ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array(
				'processed' => 0,
				'remaining' => 0,
			);
		}

		// Get orders without Asana task ID meta.
		$orders = wc_get_orders(
			array(
				'limit'      => self::MAX_ORDERS_PER_REQUEST,
				'offset'     => $offset,
				'status'     => self::ORDER_STATUSES,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'     => self::ASANA_ORDER_META_KEY,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => self::LEGACY_ASANA_ORDER_META_KEY,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		// Process orders in the current batch.
		foreach ( $orders as $order ) {
			if ( xsffa_is_order_refund( $order ) ) {
				continue; // Skip refunds.
			}
			$this->sync_order( $order->get_id() );
		}

		// Calculate remaining orders.
		$remaining_orders = $this->get_remaining_orders_count_for_sync( $offset + self::MAX_ORDERS_PER_REQUEST );

		return array(
			'processed' => count( $orders ),
			'remaining' => $remaining_orders,
		);
	}

	/**
	 * Get the count of remaining orders to sync.
	 *
	 * @param int $offset The offset for the next batch.
	 * @return int The number of remaining orders.
	 */
	private function get_remaining_orders_count_for_sync( int $offset ): int {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}

		$remaining_orders = wc_get_orders(
			array(
				'limit'      => -1,
				'offset'     => $offset,
				'status'     => self::ORDER_STATUSES,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'     => self::ASANA_ORDER_META_KEY,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => self::LEGACY_ASANA_ORDER_META_KEY,
						'compare' => 'NOT EXISTS',
					),
				),
				'return'     => 'ids',
			)
		);

		return count( $remaining_orders );
	}

	/**
	 * Resync all WooCommerce orders to Asana in bulk.
	 *
	 * @param int $offset The offset for the current batch.
	 * @return array An array containing the remaining orders count.
	 */
	public function resync_all_orders( int $offset = 0 ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array(
				'processed' => 0,
				'remaining' => 0,
			);
		}

		// Get orders with an Asana task ID meta (current or legacy key).
		$orders = wc_get_orders(
			array(
				'limit'      => self::MAX_ORDERS_PER_REQUEST,
				'offset'     => $offset,
				'status'     => self::ORDER_STATUSES,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array(
						'key'     => self::ASANA_ORDER_META_KEY,
						'compare' => 'EXISTS',
					),
					array(
						'key'     => self::LEGACY_ASANA_ORDER_META_KEY,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		// Process orders in the current batch.
		foreach ( $orders as $order ) {
			if ( xsffa_is_order_refund( $order ) ) {
				continue; // Skip refunds.
			}
			$this->resync_order( $order->get_id() );
		}

		// Calculate remaining orders.
		$remaining_orders = $this->get_remaining_orders_count_for_resync( $offset + self::MAX_ORDERS_PER_REQUEST );

		return array(
			'processed' => count( $orders ),
			'remaining' => $remaining_orders,
		);
	}

	/**
	 * Get the count of remaining orders to resync.
	 *
	 * @param int $offset The offset for the next batch.
	 * @return int The number of remaining orders.
	 */
	private function get_remaining_orders_count_for_resync( int $offset ): int {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}

		$remaining_orders = wc_get_orders(
			array(
				'limit'      => -1,
				'offset'     => $offset,
				'status'     => self::ORDER_STATUSES,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array(
						'key'     => self::ASANA_ORDER_META_KEY,
						'compare' => 'EXISTS',
					),
					array(
						'key'     => self::LEGACY_ASANA_ORDER_META_KEY,
						'compare' => 'EXISTS',
					),
				),
				'return'     => 'ids',
			)
		);

		return count( $remaining_orders );
	}

	/**
	 * Sync WooCommerce Order to Asana when status changes to "processing".
	 *
	 * @param int $order_id WooCommerce Order ID.
	 */
	public function sync_order( int $order_id ) {
		$this->last_error = '';

		if ( ! $order_id ) {
			$this->last_error = 'Invalid order ID.';
			return null;
		}

		if ( ! function_exists( 'wc_get_order' ) ) {
			$this->last_error = 'WooCommerce is not active.';
			return null;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			$this->last_error = 'Order not found.';
			return null;
		}

		// Prevent duplicate sync (check if already synced).
		if ( self::get_synced_task_id( $order ) ) {
			$this->last_error = 'Order is already synced to Asana.';
			return null;
		}

		// Prepare order data for Asana.
		$task_data = $this->prepare_task_data( $order );

		// Send data to Asana.
		$response = $this->send_asana_request( 'tasks', $task_data, 'POST' );

		if ( $response && isset( $response['data']['gid'] ) ) {
			$this->update_order_meta( $order, $response['data']['gid'] );
		}

		return $response['data']['gid'] ?? null;
	}

	/**
	 * Update order meta with Asana task ID and add order note.
	 *
	 * @param WC_Order $order WooCommerce Order object.
	 * @param string   $asana_task_id Asana Task ID.
	 */
	private function update_order_meta( $order, string $asana_task_id ): void {
		$asana_task_link = "https://app.asana.com/0/{$this->asana_project_id}/{$asana_task_id}";

		// Store Asana task ID in order meta.
		$order->update_meta_data( self::ASANA_ORDER_META_KEY, $asana_task_id );
		// Clean up the legacy key so this order is fully migrated.
		$order->delete_meta_data( self::LEGACY_ASANA_ORDER_META_KEY );

		// Add order note with Asana task link.
		$order->add_order_note( "✅ Order synced to Asana. Task Link: <a href='{$asana_task_link}' target='_blank'>{$asana_task_link}</a>" );

		// Save the order to store the note.
		$order->save();
	}

	/**
	 * Format order details for Asana task notes (Asana-Compatible).
	 *
	 * @param WC_Order $order WooCommerce Order object.
	 * @return string Order details formatted as plain text (compatible with Asana).
	 */
	private function format_order_notes( $order ): string {
		// Get settings to check if customer info and product prices should be sent.
		$send_customer_info = xsffa_core()->settings->options['send_customer_info'] ?? true;
		$send_product_price = xsffa_core()->settings->options['send_product_price'] ?? true;

		// Get order details.
		$order_id    = $order->get_id();
		$total_price = number_format( $order->get_total(), 2 ) . ' ' . $order->get_currency();
		$order_date  = $order->get_date_created()->date( 'Y-m-d H:i:s' );
		$order_url   = admin_url( "post.php?post={$order_id}&action=edit" ); // WooCommerce order edit URL.

		// Start order details.
		$order_details  = "🛒 ORDER DETAILS\n";
		$order_details .= str_repeat( '-', 60 ) . "\n";
		$order_details .= "Order ID: #{$order_id}\n";
		$order_details .= "Order Date: {$order_date}\n";
		$order_details .= "Order URL: {$order_url}\n"; // Add order link.
		$order_details .= str_repeat( '-', 60 ) . "\n\n";

		// Customer Info (If enabled).
		if ( $send_customer_info ) {
			$customer_name  = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
			$customer_email = $order->get_billing_email();
			if ( $order->get_billing_phone() ) {
				$customer_phone = $order->get_billing_phone();
			} else {
				$customer_phone = 'N/A';
			}
			$billing_address = $order->get_billing_address_1() . ', ' . $order->get_billing_city() . ', ' . $order->get_billing_state() . ', ' . $order->get_billing_country();

			$order_details .= "👤 CUSTOMER DETAILS\n";
			$order_details .= str_repeat( '-', 60 ) . "\n";
			$order_details .= "Name: {$customer_name}\n";
			$order_details .= "Email: {$customer_email}\n";
			$order_details .= "Phone: {$customer_phone}\n";
			$order_details .= "Billing Address: {$billing_address}\n";
			$order_details .= str_repeat( '-', 60 ) . "\n\n";
		}

		// Products List.
		$order_details .= "📦 PRODUCTS ORDERED\n";
		$order_details .= str_repeat( '-', 60 ) . "\n";

		foreach ( $order->get_items() as $item ) {
			$product_name  = $item->get_name();
			$quantity      = $item->get_quantity();
			$product_price = number_format( $item->get_total(), 2 ) . ' ' . $order->get_currency();

			if ( $send_product_price ) {
				$order_details .= "- {$product_name} (Qty: {$quantity}) - {$product_price}\n";
			} else {
				$order_details .= "- {$product_name} (Qty: {$quantity})\n";
			}
		}

		$order_details .= str_repeat( '-', 60 ) . "\n\n";

		// Order Summary (Only show total if product prices are enabled).
		if ( $send_product_price ) {
			$order_details .= "💰 TOTAL PRICE: {$total_price}\n";
			$order_details .= str_repeat( '-', 60 ) . "\n";
		}

		return $order_details;
	}

	/**
	 * Send request to Asana API.
	 *
	 * @param string $endpoint API endpoint (e.g., 'tasks'), or a full URL (e.g. a pagination `next_page.uri`).
	 * @param array  $data Data to send in the request.
	 * @param string $method HTTP method (GET, POST, PUT, etc.).
	 * @return array|bool Response from Asana API or false on failure.
	 */
	private function send_asana_request( string $endpoint, array $data = array(), string $method = 'GET' ) {
		$url = ( 0 === strpos( $endpoint, 'http' ) ) ? $endpoint : "{$this->asana_api_url}/{$endpoint}";

		$args = array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->asana_api_token,
				'Content-Type'  => 'application/json',
			),
			'method'  => strtoupper( $method ),
		);

		if ( in_array( $method, array( 'POST', 'PUT' ), true ) ) {
			$args['body'] = wp_json_encode( $data );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			$this->last_error = $response->get_error_message();
			return false;
		}

		$status = wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status < 200 || $status >= 300 ) {
			$this->last_error = $body['errors'][0]['message'] ?? "Asana API returned HTTP {$status}.";
			return false;
		}

		$this->last_error = '';

		return $body;
	}

	/**
	 * Gets the reason the most recent Asana API request failed.
	 *
	 * @return string Human-readable error message, or an empty string if the last request succeeded.
	 */
	public function get_last_error(): string {
		return $this->last_error;
	}

	/**
	 * Maximum number of pages to follow for a single paginated list request.
	 * At 100 items per page, this covers up to 5,000 results — a safety
	 * cap so a runaway `next_page` chain can't loop indefinitely.
	 */
	private const MAX_PAGES = 50;

	/**
	 * Fetches every page of a paginated Asana "list" endpoint (workspaces,
	 * projects, users), following `next_page.uri` until exhausted.
	 *
	 * @param string $endpoint API endpoint, e.g. 'projects?workspace=123'.
	 * @return array Combined `data` items from every page, or an empty array on failure.
	 */
	private function fetch_all_pages( string $endpoint ): array {
		$separator = ( false === strpos( $endpoint, '?' ) ) ? '?' : '&';
		$url       = $endpoint . $separator . 'limit=100';

		$items = array();

		for ( $page = 0; $url && $page < self::MAX_PAGES; $page++ ) {
			$response = $this->send_asana_request( $url );

			if ( ! $response ) {
				break;
			}

			$items = array_merge( $items, $response['data'] ?? array() );
			$url   = $response['next_page']['uri'] ?? null;
		}

		return $items;
	}

	/**
	 * Retrieves workspaces from Asana API.
	 *
	 * @return array List of workspaces or an empty array on failure.
	 */
	public function retrieve_workspaces(): array {
		$data = $this->fetch_all_pages( 'workspaces' );

		$result = array();
		foreach ( $data as $workspace ) {
			$result[ $workspace['gid'] ] = $workspace['name'];
		}

		return $result;
	}

	/**
	 * Retrieves projects from Asana API.
	 *
	 * @param string|null $workspace_id Workspace to look up projects for. Defaults to the saved workspace setting.
	 * @return array List of projects or an empty array on failure.
	 */
	public function retrieve_projects( ?string $workspace_id = null ): array {
		$workspace_id = $workspace_id ?? $this->asana_workspace_id;

		if ( empty( $workspace_id ) ) {
			$this->last_error = 'Select a workspace first.';
			return array();
		}

		$data = $this->fetch_all_pages( 'projects?workspace=' . rawurlencode( $workspace_id ) );

		$result = array();
		foreach ( $data as $project ) {
			$result[ $project['gid'] ] = $project['name'];
		}

		return $result;
	}

	/**
	 * Resync order to Asana.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 */
	public function resync_order( int $order_id ) {
		$this->last_error = '';

		if ( ! function_exists( 'wc_get_order' ) ) {
			$this->last_error = 'WooCommerce is not active.';
			return null;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			$this->last_error = 'Order not found.';
			return null;
		}

		// Get current asana_task_id.
		$asana_task_id = self::get_synced_task_id( $order );

		// Update Asana task if it exists.
		if ( $asana_task_id ) {
			// Check if task exists in Asana.
			$response = $this->send_asana_request( 'tasks/' . $asana_task_id );
			if ( $response && isset( $response['data']['gid'] ) ) {
				// Prepare order data for Asana.
				$task_data = $this->prepare_task_data( $order, 'update' );

				$response = $this->send_asana_request( 'tasks/' . $asana_task_id, $task_data, 'PUT' );

				if ( $response && isset( $response['data']['gid'] ) ) {
					$this->update_order_meta( $order, $response['data']['gid'] );
				}
			} else {
				// If task doesn't exist, create a new one.
				$task_data = array(
					'data' => array(
						'name'     => 'New Order: #' . $order->get_id(),
						'notes'    => $this->format_order_notes( $order ),
						'projects' => array( (string) $this->asana_project_id ),
					),
				);

				$response = $this->send_asana_request( 'tasks', $task_data, 'POST' );
				if ( $response && isset( $response['data']['gid'] ) ) {
					$this->update_order_meta( $order, $response['data']['gid'] );
				}
			}

			return $response['data']['gid'] ?? null;
		}

		$this->last_error = 'Order has not been synced to Asana yet; nothing to resync.';
		return null;
	}

	/**
	 * Retrieves users (assignees) from Asana API.
	 *
	 * @param string|null $workspace_id Workspace to look up users for. Defaults to the saved workspace setting.
	 * @return array List of users or an empty array on failure.
	 */
	public function retrieve_assignees( ?string $workspace_id = null ): array {
		$workspace_id = $workspace_id ?? $this->asana_workspace_id;

		if ( empty( $workspace_id ) ) {
			$this->last_error = 'Select a workspace first.';
			return array();
		}

		$data = $this->fetch_all_pages( 'users?workspace=' . rawurlencode( $workspace_id ) );

		$result = array();
		foreach ( $data as $user ) {
			$result[ $user['gid'] ] = $user['name']; // Store ID as key, Name as value.
		}

		return $result;
	}

	/**
	 * Prepares task data for Asana API.
	 *
	 * @param WC_Order $order Order object.
	 * @param string   $type Create or update.
	 *
	 * @return array Task data.
	 */
	private function prepare_task_data( $order, $type = 'create' ): array {
		$task_data = array(
			'data' => array(
				'name'  => 'New Order: #' . $order->get_id(),
				'notes' => $this->format_order_notes( $order ),
			),
		);

		if ( 'create' === $type ) {
			$task_data['data']['projects'] = array( (string) $this->asana_project_id );
		}

		// Get due date offset from settings.
		$due_date_offset = xsffa_core()->settings->options['asana_due_date_offset'] ?? '';

		// Set due date if offset is set.
		if ( ! empty( $due_date_offset ) ) {
			$task_data['data']['due_on'] = $order->get_date_created()->modify( '+' . $due_date_offset . ' days' )->format( 'Y-m-d' );
		}

		// Get assignee from settings.
		$assignee_id = xsffa_core()->settings->options['assignee_id'] ?? '';

		// Assign task if an assignee is selected.
		if ( ! empty( $assignee_id ) ) {
			$task_data['data']['assignee'] = $assignee_id;
		}

		return $task_data;
	}
}
