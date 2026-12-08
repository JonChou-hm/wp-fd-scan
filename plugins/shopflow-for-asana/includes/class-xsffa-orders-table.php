<?php
/**
 * Orders Table
 *
 * @package shopflow-for-asana
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// WP_List_Table is not loaded automatically so we need to load it in our application.
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class XSFFA_Orders_Table
 * Displays WooCommerce Orders with Pagination, Search, and Sync Status.
 */
class XSFFA_Orders_Table extends WP_List_Table {

	/**
	 * Prepare the items for the table to process
	 */
	public function prepare_items() {
		$columns  = $this->get_columns();
		$hidden   = $this->get_hidden_columns();
		$sortable = $this->get_sortable_columns();

		// Fetch WooCommerce orders.
		$data = $this->get_woocommerce_orders();

		// Apply Sorting.
		usort( $data, array( $this, 'sort_data' ) );

		// Pagination.
		$per_page     = 10;
		$current_page = $this->get_pagenum();
		$total_items  = count( $data );

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
			)
		);

		// Slice data for pagination.
		$data = array_slice( $data, ( ( $current_page - 1 ) * $per_page ), $per_page );

		$this->_column_headers = array( $columns, $hidden, $sortable );
		$this->items           = $data;
	}

	/**
	 * Search box.
	 *
	 * @param  string $text     Text to display.
	 * @param  string $input_id Input ID.
	 * @return void
	 */
	public function search_box( $text, $input_id ) {
		if ( ! isset( $_REQUEST['s'] ) && ! $this->has_items() ) { // phpcs:disable WordPress.Security.NonceVerification.Recommended
			return;
		}
		$input_id = $input_id . '-search-input';
		?>
		<p class="search-box">
			<label class="screen-reader-text" for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $text ); ?>:</label>
			<input type="search" id="<?php echo esc_attr( $input_id ); ?>" name="s" value="<?php _admin_search_query(); ?>" />
			<?php submit_button( $text, 'button', '', false, array( 'id' => 'search-submit' ) ); ?>
		</p>
		<?php
	}

	/**
	 * Retrieve WooCommerce orders.
	 *
	 * @return Array
	 */
	private function get_woocommerce_orders() {
		if ( ! class_exists( 'WC_Order_Query' ) || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		// Search query if available.
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';

		// Query WooCommerce orders.
		$args = array(
			'limit'  => -1, // Retrieve all orders.
			'return' => 'objects', // Return WC_Order objects.
		);

		$orders = wc_get_orders( $args );
		$data   = array();

		foreach ( $orders as $order ) {
			// Extract order data.
			$order_data = xsffa_extract_order_data( $order );

			// Apply Search Filtering: Check if search term matches Order ID or Customer Name.
			if ( ! empty( $search ) ) {
				if ( stripos( (string) $order_data['order_id'], $search ) === false &&
					stripos( wp_strip_all_tags( $order_data['customer_name'] ), $search ) === false ) {
					continue; // Skip orders that do not match the search.
				}
			}

			// Add the extracted data to the final array.
			$data[] = $order_data;
		}

		return $data;
	}

	/**
	 * Override the parent columns method. Defines the columns to use in your listing table
	 *
	 * @return Array
	 */
	public function get_columns() {
		$columns = array(
			'order_id'      => 'Order ID',
			'customer_name' => 'Customer Name',
			'total'         => 'Total',
			'order_date'    => 'Order Date',
			'status'        => 'Status',
			'actions'       => 'Actions',
		);

		return $columns;
	}

	/**
	 * Define which columns are hidden
	 *
	 * @return Array
	 */
	public function get_hidden_columns() {
		return array();
	}

	/**
	 * Define the sortable columns
	 *
	 * @return Array
	 */
	public function get_sortable_columns() {
		return array(
			'order_id'   => array( 'order_id', false ),
			'order_date' => array( 'order_date', false ),
		);
	}

	/**
	 * Define what data to show on each column of the table
	 *
	 * @param  Array  $item         Data.
	 * @param  String $column_name  Current column name.
	 *
	 * @return Mixed
	 */
	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'actions':
				return $this->get_action_buttons( $item );
			default:
				return isset( $item[ $column_name ] ) ? $item[ $column_name ] : 'N/A';
		}
	}

	/**
	 * Get action buttons
	 *
	 * @param mixed $order The order object.
	 * @return string
	 */
	private function get_action_buttons( $order ) {
		// Edit Order Button.
		$edit_url       = esc_url( admin_url( 'post.php?post=' . $order['order_id'] . '&action=edit' ) );
		$action_buttons = '<a href="' . $edit_url . '" class="button tips edit" title="Edit Order">Edit</a> ';

		if ( ! empty( $order['asana_task_id'] ) ) {
			$asana_url       = 'https://app.asana.com/0/' . esc_attr( xsffa_core()->settings->options['project_id'] ) . '/' . esc_attr( $order['asana_task_id'] );
			$action_buttons .= '<a href="' . esc_url( $asana_url ) . '" class="button tips view-asana" target="_blank" rel="noopener noreferrer" title="View in Asana">View</a> ';
		}

		// Sync & Resync Buttons (only for non-refunds).
		if ( ! $order['is_refund'] ) {
			if ( empty( $order['asana_task_id'] ) ) {
				// Show Sync Button if order is not yet synced.
				$action_buttons .= '<button class="button button-primary tips sync-order" data-order-id="' . esc_attr( $order['order_id'] ) . '" title="Sync to Asana">Sync</button> ';
			} else {
				// Show Resync Button if order is already synced.
				$action_buttons .= '<button class="button button-secondary tips resync-order" data-order-id="' . esc_attr( $order['order_id'] ) . '" title="Resync with Asana">Resync</button>';
			}
		}

		return $action_buttons;
	}

	/**
	 * Allows you to sort the data by the variables set in the $_GET
	 *
	 * @param mixed $first The first item to compare.
	 * @param mixed $second The second item to compare.
	 *
	 * @return int
	 */
	private function sort_data( $first, $second ) {
		// Set defaults.
		$_order_by = ! empty( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'order_id';
		$_order    = ! empty( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'desc';

		// Numeric Sorting for Order ID.
		if ( 'order_id' === $_order_by ) {
			$result = (int) $first[ $_order_by ] - (int) $second[ $_order_by ];
		} elseif ( 'order_date' === $_order_by ) {
			$result = strtotime( $first[ $_order_by ] ) - strtotime( $second[ $_order_by ] );
		} else {
			$result = strcmp( $first[ $_order_by ], $second[ $_order_by ] );
		}

		return ( 'asc' === $_order ) ? $result : -$result;
	}
}