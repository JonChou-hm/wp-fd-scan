<?php
/**
 * User activity audit log table.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Activity_Audit
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class CLSM_Activity_List_Table
 *
 * Displays activity logs in the WordPress admin panel.
 */
class CLSM_Activity_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'activity_log',
				'plural'   => 'activity_logs',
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
			'event_type'  => esc_html__( 'Event Type', 'clicks-site-monitoring-audit-logs' ),
			'actor'       => esc_html__( 'Actor', 'clicks-site-monitoring-audit-logs' ),
			'description' => esc_html__( 'Description', 'clicks-site-monitoring-audit-logs' ),
			'ip_address'  => esc_html__( 'IP Address', 'clicks-site-monitoring-audit-logs' ),
			'created_at'  => esc_html__( 'Time', 'clicks-site-monitoring-audit-logs' ),
		);
	}

	/**
	 * Get sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'event_type' => array( 'event_type', false ),
			'ip_address' => array( 'ip_address', false ),
			'created_at' => array( 'created_at', false ),
		);
	}

	/**
	 * Prepare table items.
	 */
	public function prepare_items() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_activity_log';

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

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['s'] ) ) {
			$where[] = '(description LIKE %s OR ip_address LIKE %s)';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$search = '%' . $wpdb->esc_like( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) . '%';
			$params[] = $search;
			$params[] = $search;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['group_filter'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$group = sanitize_key( wp_unslash( $_REQUEST['group_filter'] ) );
			if ( $group === 'logins' ) {
				$where[] = "event_type IN ('login_success', 'login_failed', 'suspicious_login')";
			} elseif ( $group === 'accounts' ) {
				$where[] = "event_type IN ('role_changed', 'user_registered', 'password_reset')";
			} elseif ( $group === 'extensions' ) {
				$where[] = "event_type IN ('plugin_activated', 'plugin_deactivated', 'plugin_updated', 'theme_switched', 'theme_updated', 'core_updated')";
			} elseif ( $group === 'switching' ) {
				$where[] = "event_type IN ('user_switch', 'user_switch_back')";
			}
		}

		$where_sql = implode( ' AND ', $where );

		// Sorting
		$orderby = 'created_at';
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
			case 'event_type':
				$type = $item['event_type'];
				$class = 'clsm-event-' . esc_attr( $type );
				// Clean display name
				$display = str_replace( array( '_', '-' ), ' ', $type );
				return sprintf( '<span class="clsm-status-pill %s">%s</span>', $class, esc_html( ucwords( $display ) ) );
			case 'actor':
				if ( ! empty( $item['user_id'] ) ) {
					$user = get_userdata( $item['user_id'] );
					if ( $user ) {
						return sprintf(
							'<strong>%s</strong><br/><span class="clsm-sub-meta">ID: %d</span>',
							esc_html( $user->user_login ),
							absint( $user->ID )
						);
					}
				}
				return esc_html__( 'System / Anonymous', 'clicks-site-monitoring-audit-logs' );
			case 'description':
				$desc = esc_html( $item['description'] );
				// If User Switching occurred, show who was switched
				if ( ( $item['event_type'] === 'user_switch' || $item['event_type'] === 'user_switch_back' ) && ! empty( $item['target_user_id'] ) ) {
					$target = get_userdata( $item['target_user_id'] );
					if ( $target ) {
						$desc .= sprintf( ' <span class="clsm-sub-meta">(Target: %s)</span>', esc_html( $target->user_login ) );
					}
				}
				return $desc;
			case 'ip_address':
				$ua = ! empty( $item['user_agent'] ) ? esc_attr( $item['user_agent'] ) : '';
				return sprintf(
					'<code title="%s">%s</code>',
					$ua,
					esc_html( $item['ip_address'] ? $item['ip_address'] : '—' )
				);
			case 'created_at':
				return esc_html( $item['created_at'] );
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
			$current_group = ! empty( $_REQUEST['group_filter'] ) ? sanitize_key( wp_unslash( $_REQUEST['group_filter'] ) ) : '';
			?>
			<div class="alignleft actions">
				<select name="group_filter" id="group_filter">
					<option value=""><?php esc_html_e( 'All Activities', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="logins" <?php selected( $current_group, 'logins' ); ?>><?php esc_html_e( 'Logins & Failures', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="accounts" <?php selected( $current_group, 'accounts' ); ?>><?php esc_html_e( 'Account Modifications', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="extensions" <?php selected( $current_group, 'extensions' ); ?>><?php esc_html_e( 'Plugin/Theme/Core', 'clicks-site-monitoring-audit-logs' ); ?></option>
					<option value="switching" <?php selected( $current_group, 'switching' ); ?>><?php esc_html_e( 'User Switching', 'clicks-site-monitoring-audit-logs' ); ?></option>
				</select>
				<?php submit_button( esc_html__( 'Filter', 'clicks-site-monitoring-audit-logs' ), 'button', 'filter_action', false ); ?>
			</div>
			<?php
		}
	}
}




