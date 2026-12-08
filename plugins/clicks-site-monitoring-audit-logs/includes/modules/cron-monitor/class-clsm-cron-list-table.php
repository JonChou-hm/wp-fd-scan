<?php
/**
 * Cron execution log table.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Cron_Monitor
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class CLSM_Cron_List_Table
 *
 * Displays cron execution logs in the WordPress admin panel.
 */
class CLSM_Cron_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'cron_log',
				'plural'   => 'cron_logs',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Get columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'hook_name'      => esc_html__( 'Hook Name', 'clicks-site-monitoring-audit-logs' ),
			'status'         => esc_html__( 'Status', 'clicks-site-monitoring-audit-logs' ),
			'scheduled_time' => esc_html__( 'Scheduled Time', 'clicks-site-monitoring-audit-logs' ),
			'executed_time'  => esc_html__( 'Executed Time', 'clicks-site-monitoring-audit-logs' ),
			'duration'       => esc_html__( 'Duration', 'clicks-site-monitoring-audit-logs' ),
			'error_message'  => esc_html__( 'Details / Errors', 'clicks-site-monitoring-audit-logs' ),
		);
	}

	/**
	 * Get sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'hook_name'      => array( 'hook_name', false ),
			'status'         => array( 'status', false ),
			'scheduled_time' => array( 'scheduled_time', false ),
			'executed_time'  => array( 'executed_time', false ),
			'duration'       => array( 'duration_ms', false ),
		);
	}

	/**
	 * Prepare table items.
	 */
	public function prepare_items() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_cron_log';

		// Set column headers
		$columns               = $this->get_columns();
		$hidden                = array();
		$sortable              = $this->get_sortable_columns();
		$this->_column_headers = array( $columns, $hidden, $sortable );

		// Pagination settings
		$per_page = 20;
		$current_page = $this->get_pagenum();

		// Handle search and filtering
		$where = array( '1=1' );
		$params = array();

		// Search
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['s'] ) ) {
			$where[] = 'hook_name LIKE %s';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$params[] = '%' . $wpdb->esc_like( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) . '%';
		}

		// Status filter
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['status_filter'] ) ) {
			$where[] = 'status = %s';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$params[] = sanitize_key( wp_unslash( $_REQUEST['status_filter'] ) );
		}

		$where_sql = implode( ' AND ', $where );

		// Sorting
		$orderby = 'executed_time';
		$order   = 'DESC';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['orderby'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$orderby = sanitize_key( wp_unslash( $_REQUEST['orderby'] ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['order'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$clsm_order_input = sanitize_key( wp_unslash( $_REQUEST['order'] ) );
			$order = ( strtoupper( $clsm_order_input ) === 'ASC' ) ? 'ASC' : 'DESC';
		}

		// Get total items
		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$total_items = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM " . esc_sql( $table_name ) . " WHERE " . $where_sql, $params ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$total_items = $wpdb->get_var( "SELECT COUNT(id) FROM " . esc_sql( $table_name ) );
		}

		// Offset
		$offset = ( $current_page - 1 ) * $per_page;

		// Fetch items
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$this->items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM " . esc_sql( $table_name ) . " WHERE " . $where_sql . " ORDER BY " . esc_sql( $orderby ) . " " . esc_sql( $order ) . " LIMIT %d OFFSET %d", $per_page, $offset ), ARRAY_A );

		// Configure pagination
		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_items / $per_page ),
			)
		);
	}

	/**
	 * Render columns.
	 */
	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'hook_name':
				return '<code>' . esc_html( $item['hook_name'] ) . '</code>';
			case 'status':
				$status = $item['status'];
				$class = 'clsm-status-' . esc_attr( $status );
				return sprintf( '<span class="clsm-status-pill %s">%s</span>', $class, esc_html( ucfirst( $status ) ) );
			case 'scheduled_time':
				return esc_html( $item['scheduled_time'] );
			case 'executed_time':
				return $item['executed_time'] ? esc_html( $item['executed_time'] ) : '—';
			case 'duration':
				return $item['duration_ms'] !== null ? esc_html( $item['duration_ms'] ) . ' ms' : '—';
			case 'error_message':
				return $item['error_message'] ? '<span class="clsm-error-msg">' . esc_html( $item['error_message'] ) . '</span>' : '—';
			default:
				return esc_html( wp_json_encode( $item ) );
		}
	}

	/**
	 * Extra controls.
	 */
	protected function extra_tablenav( $which ) {
		if ( $which === 'top' ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$current_status = ! empty( $_REQUEST['status_filter'] ) ? sanitize_key( wp_unslash( $_REQUEST['status_filter'] ) ) : '';
			?>
			<div class="alignleft actions">
				<select name="status_filter" id="status_filter">
					<option value=""><?php esc_html_e( 'All Statuses', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="success" <?php selected( $current_status, 'success' ); ?>><?php esc_html_e( 'Success', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="failed" <?php selected( $current_status, 'failed' ); ?>><?php esc_html_e( 'Failed', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="missed" <?php selected( $current_status, 'missed' ); ?>><?php esc_html_e( 'Missed', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="pending" <?php selected( $current_status, 'pending' ); ?>><?php esc_html_e( 'Pending', 'clicks-site-monitoring-audit-logs' ); ?></option>
				</select>
				<?php submit_button( esc_html__( 'Filter', 'clicks-site-monitoring-audit-logs' ), 'button', 'filter_action', false ); ?>
			</div>
			<?php
		}
	}
}




