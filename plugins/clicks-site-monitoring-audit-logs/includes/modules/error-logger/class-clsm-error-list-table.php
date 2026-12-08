<?php
/**
 * PHP Error log table.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Error_Logger
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class CLSM_Error_List_Table
 *
 * Displays error logs in the WordPress admin panel.
 */
class CLSM_Error_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'error_log',
				'plural'   => 'error_logs',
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
			'level'            => esc_html__( 'Severity', 'clicks-site-monitoring-audit-logs' ),
			'source_component' => esc_html__( 'Component', 'clicks-site-monitoring-audit-logs' ),
			'message'          => esc_html__( 'Error Message', 'clicks-site-monitoring-audit-logs' ),
			'file_line'        => esc_html__( 'Location', 'clicks-site-monitoring-audit-logs' ),
			'occurrence_count' => esc_html__( 'Count', 'clicks-site-monitoring-audit-logs' ),
			'last_seen'        => esc_html__( 'Last Seen', 'clicks-site-monitoring-audit-logs' ),
		);
	}

	/**
	 * Get sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'level'            => array( 'level', false ),
			'source_component' => array( 'source_component', false ),
			'occurrence_count' => array( 'occurrence_count', false ),
			'last_seen'        => array( 'last_seen', false ),
		);
	}

	/**
	 * Prepare table items.
	 */
	public function prepare_items() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_error_log';

		// Set column headers
		$columns               = $this->get_columns();
		$hidden                = array();
		$sortable              = $this->get_sortable_columns();
		$this->_column_headers = array( $columns, $hidden, $sortable );

		// Pagination settings
		$per_page = 20;
		$current_page = $this->get_pagenum();

		// Handle filtering
		$where = array( '1=1' );
		$params = array();

		// Search message or file
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['s'] ) ) {
			$where[] = '(message LIKE %s OR file LIKE %s)';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$search = '%' . $wpdb->esc_like( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) . '%';
			$params[] = $search;
			$params[] = $search;
		}

		// Level filter
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['level_filter'] ) ) {
			$where[] = 'level = %s';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$params[] = sanitize_key( wp_unslash( $_REQUEST['level_filter'] ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['component_filter'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$comp = sanitize_text_field( wp_unslash( $_REQUEST['component_filter'] ) );
			if ( $comp === 'core' ) {
				$where[] = "source_component = 'core'";
			} elseif ( $comp === 'plugins' ) {
				$where[] = "source_component LIKE 'plugin:%'";
			} elseif ( $comp === 'themes' ) {
				$where[] = "source_component LIKE 'theme:%'";
			} elseif ( $comp === 'unknown' ) {
				$where[] = "source_component = 'unknown'";
			}
		}

		$where_sql = implode( ' AND ', $where );

		// Sorting
		$orderby = 'last_seen';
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
			case 'level':
				$level = $item['level'];
				$class = 'clsm-level-' . esc_attr( $level );
				return sprintf( '<span class="clsm-status-pill %s">%s</span>', $class, esc_html( ucfirst( $level ) ) );
			case 'source_component':
				$comp = $item['source_component'];
				if ( strpos( $comp, 'plugin:' ) === 0 ) {
					return sprintf( '<span class="dashicons dashicons-admin-plugins clsm-icon-subtle"></span> %s', esc_html( str_replace( 'plugin:', '', $comp ) ) );
				} elseif ( strpos( $comp, 'theme:' ) === 0 ) {
					return sprintf( '<span class="dashicons dashicons-admin-appearance clsm-icon-subtle"></span> %s', esc_html( str_replace( 'theme:', '', $comp ) ) );
				} elseif ( $comp === 'core' ) {
					return '<span class="dashicons dashicons-wordpress-alt clsm-icon-subtle"></span> Core';
				} else {
					return '<span class="dashicons dashicons-editor-help clsm-icon-subtle"></span> Other';
				}
			case 'message':
				$message = esc_html( $item['message'] );
				if ( ! empty( $item['stack_trace'] ) ) {
					// Add toggle button for stack trace. We escape and put the trace in a hidden div.
					// Script/Style tags are avoided. We use inline CSS display toggles in standard JS.
					$message .= sprintf(
						'<br/><a href="#" class="clsm-toggle-trace" data-id="%d">%s</a><div id="clsm-trace-%d" class="clsm-stack-trace" style="display:none;"><pre>%s</pre></div>',
						$item['id'],
						esc_html__( 'Toggle Stack Trace', 'clicks-site-monitoring-audit-logs' ),
						$item['id'],
						esc_html( $item['stack_trace'] )
					);
				}
				return $message;
			case 'file_line':
				$abspath = wp_normalize_path( ABSPATH );
				$relative_file = str_replace( $abspath, '', wp_normalize_path( $item['file'] ) );
				return sprintf(
					'<code title="%s">%s</code><br/>%s %d',
					esc_attr( $item['file'] ),
					esc_html( $relative_file ),
					esc_html__( 'line', 'clicks-site-monitoring-audit-logs' ),
					absint( $item['line'] )
				);
			case 'occurrence_count':
				return '<strong>' . absint( $item['occurrence_count'] ) . '</strong>';
			case 'last_seen':
				return esc_html( $item['last_seen'] );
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
			$current_level = ! empty( $_REQUEST['level_filter'] ) ? sanitize_key( wp_unslash( $_REQUEST['level_filter'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$current_component = ! empty( $_REQUEST['component_filter'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['component_filter'] ) ) : '';
			?>
			<div class="alignleft actions">
				<select name="level_filter" id="level_filter">
					<option value=""><?php esc_html_e( 'All Severities', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="fatal" <?php selected( $current_level, 'fatal' ); ?>><?php esc_html_e( 'Fatal Errors', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="exception" <?php selected( $current_level, 'exception' ); ?>><?php esc_html_e( 'Exceptions', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="warning" <?php selected( $current_level, 'warning' ); ?>><?php esc_html_e( 'Warnings', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="notice" <?php selected( $current_level, 'notice' ); ?>><?php esc_html_e( 'Notices', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="deprecated" <?php selected( $current_level, 'deprecated' ); ?>><?php esc_html_e( 'Deprecated', 'clicks-site-monitoring-audit-logs' ); ?></option>
				</select>
				
				<select name="component_filter" id="component_filter">
					<option value=""><?php esc_html_e( 'All Components', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="core" <?php selected( $current_component, 'core' ); ?>><?php esc_html_e( 'Core', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="plugins" <?php selected( $current_component, 'plugins' ); ?>><?php esc_html_e( 'Plugins', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="themes" <?php selected( $current_component, 'themes' ); ?>><?php esc_html_e( 'Themes', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="unknown" <?php selected( $current_component, 'unknown' ); ?>><?php esc_html_e( 'Other', 'clicks-site-monitoring-audit-logs' ); ?></option>
				</select>
				<?php submit_button( esc_html__( 'Filter', 'clicks-site-monitoring-audit-logs' ), 'button', 'filter_action', false ); ?>
			</div>
			<?php
		}
	}
}




