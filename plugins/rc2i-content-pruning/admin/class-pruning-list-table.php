<?php
// Empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
}

/**
 * Content Pruning List Table
 *
 * Displays pages without traffic (impressions = 0)
 * and pages with impressions but no clicks (clicks = 0)
 * to help identify content candidates for pruning.
 *
 * @since 1.0.9
 */
class Outbound_Links_Manager_Pruning_List_Table extends WP_List_Table {

	public function __construct() {
		parent::__construct( array(
			'singular' => 'page',
			'plural'   => 'pages',
			'ajax'     => false
		) );
	}

	public function prepare_items() {
		$columns = $this->get_columns();
		$hidden = array();
		$sortable = $this->get_sortable_columns();

		$data = $this->table_data();
		usort( $data, array( &$this, 'sort_data' ) );

		$allowed_per_page = array( 20, 50, 100 );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = isset( $_GET['per_page'] ) ? intval( $_GET['per_page'] ) : 20;
		if ( ! in_array( $per_page, $allowed_per_page, true ) ) {
			$per_page = 20;
		}
		$current_page = $this->get_pagenum();
		$total_items = count( $data );

		$this->set_pagination_args( array(
			'total_items' => $total_items,
			'per_page'    => $per_page
		) );

		$this->items = array_slice( $data, ( ( $current_page - 1 ) * $per_page ), $per_page );
		$this->_column_headers = array( $columns, $hidden, $sortable );
	}

	public function get_columns() {
		return array(
			'url'            => __( 'URL', 'rc2i-content-pruning' ),
			'publish_date'   => __( 'Publish date', 'rc2i-content-pruning' ),
			'impressions'    => __( 'Impressions', 'rc2i-content-pruning' ),
			'clicks'         => __( 'Clicks', 'rc2i-content-pruning' ),
			'incoming_links' => __( 'Incoming', 'rc2i-content-pruning' ),
			'internal_links' => __( 'Outgoing', 'rc2i-content-pruning' ),
			'outbound_links' => __( 'Outbound', 'rc2i-content-pruning' ),
			'last_updated'   => __( 'Last updated', 'rc2i-content-pruning' ),
			'actions'        => __( 'Actions', 'rc2i-content-pruning' )
		);
	}

	public function get_sortable_columns() {
		return array(
			'url'            => array( 'url', false ),
			'publish_date'   => array( 'publish_date', false ),
			'impressions'    => array( 'impressions', false ),
			'clicks'         => array( 'clicks', false ),
			'incoming_links' => array( 'incoming_links', false ),
			'internal_links' => array( 'internal_links', false ),
			'outbound_links' => array( 'outbound_links', false ),
			'last_updated'   => array( 'last_updated', false )
		);
	}

	protected function extra_tablenav( $which ) {
		if ( $which !== 'top' ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter_internal = isset( $_GET['filter_internal'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_internal'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter_outbound = isset( $_GET['filter_outbound'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_outbound'] ) ) : '';
		?>
		<div class="alignleft actions">
			<select name="filter_internal">
				<option value=""><?php echo esc_html__( 'Internal links: All', 'rc2i-content-pruning' ); ?></option>
				<option value="with" <?php selected( $filter_internal, 'with' ); ?>><?php echo esc_html__( 'With internal links', 'rc2i-content-pruning' ); ?></option>
				<option value="without" <?php selected( $filter_internal, 'without' ); ?>><?php echo esc_html__( 'Without internal links', 'rc2i-content-pruning' ); ?></option>
			</select>

			<select name="filter_outbound">
				<option value=""><?php echo esc_html__( 'Outbound links: All', 'rc2i-content-pruning' ); ?></option>
				<option value="with" <?php selected( $filter_outbound, 'with' ); ?>><?php echo esc_html__( 'With outbound links', 'rc2i-content-pruning' ); ?></option>
				<option value="without" <?php selected( $filter_outbound, 'without' ); ?>><?php echo esc_html__( 'Without outbound links', 'rc2i-content-pruning' ); ?></option>
			</select>

			<?php submit_button( __( 'Filter', 'rc2i-content-pruning' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	private function table_data() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'contpr_page_traffic';
		$posts_table = $wpdb->prefix . 'posts';
		$internal_stats_table = $wpdb->prefix . 'contpr_internal_links_stats';
		$details_table = $wpdb->prefix . 'contpr_internal_links_details';
		$outbound_table = $wpdb->prefix . 'contpr_outbound_links';

		$allowed_orderby = array( 'url', 'last_updated', 'publish_date', 'impressions', 'clicks', 'incoming_links', 'internal_links', 'outbound_links' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$orderby_raw = ! empty( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : '';
		$orderby_input = ( ! empty( $orderby_raw ) && in_array( $orderby_raw, $allowed_orderby, true ) )
			? $orderby_raw
			: 'publish_date';

		$orderby_map = array(
			'publish_date'   => 'p.post_date',
			'impressions'    => 't.impressions',
			'clicks'         => 't.clicks',
			'incoming_links' => 'incoming_links_count',
			'internal_links' => 'internal_links_count',
			'outbound_links' => 'outbound_links_count',
		);
		$orderby = isset( $orderby_map[ $orderby_input ] ) ? $orderby_map[ $orderby_input ] : "t.$orderby_input";

		$allowed_order = array( 'ASC', 'DESC' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_input = ! empty( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : '';
		$order = ( ! empty( $order_input ) && in_array( strtoupper( $order_input ), $allowed_order, true ) )
			? strtoupper( $order_input )
			: 'ASC';

		// Filter for pages without traffic OR with impressions but no clicks
		$where_clauses = array(
			"(t.impressions = 0 OR (t.impressions > 0 AND t.clicks = 0))",
			"t.url NOT LIKE '%/wp-content/uploads/%'"
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['s'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$search = '%' . $wpdb->esc_like( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) . '%';
			$where_clauses[] = $wpdb->prepare( "t.url LIKE %s", $search );
		}

		$where_sql = ' WHERE ' . implode( ' AND ', $where_clauses );

		$sql = "SELECT t.*, p.post_date AS publish_date, p.post_title,
					COALESCE(inc_count.incoming_count, 0) AS incoming_links_count,
					COALESCE(ils.internal_links_count, 0) AS internal_links_count,
					COALESCE(ol_count.outbound_count, 0) AS outbound_links_count
				FROM $table_name AS t
				LEFT JOIN $posts_table AS p ON t.post_id = p.ID
				LEFT JOIN (
					SELECT target_post_id, COUNT(*) AS incoming_count
					FROM $details_table
					WHERE target_post_id IS NOT NULL AND target_post_id > 0
					GROUP BY target_post_id
				) AS inc_count ON t.post_id = inc_count.target_post_id
				LEFT JOIN $internal_stats_table AS ils ON t.post_id = ils.post_id
				LEFT JOIN (
					SELECT post_id, COUNT(*) AS outbound_count
					FROM $outbound_table
					GROUP BY post_id
				) AS ol_count ON t.post_id = ol_count.post_id
				{$where_sql}
				ORDER BY $orderby $order";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$results = $wpdb->get_results( $sql, ARRAY_A );

		// PHP filters for JOIN columns
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter_internal = isset( $_GET['filter_internal'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_internal'] ) ) : '';
		if ( $filter_internal === 'with' ) {
			$results = array_filter( $results, function( $row ) {
				return intval( $row['internal_links_count'] ) > 0;
			} );
		} elseif ( $filter_internal === 'without' ) {
			$results = array_filter( $results, function( $row ) {
				return intval( $row['internal_links_count'] ) === 0;
			} );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter_outbound = isset( $_GET['filter_outbound'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_outbound'] ) ) : '';
		if ( $filter_outbound === 'with' ) {
			$results = array_filter( $results, function( $row ) {
				return intval( $row['outbound_links_count'] ) > 0;
			} );
		} elseif ( $filter_outbound === 'without' ) {
			$results = array_filter( $results, function( $row ) {
				return intval( $row['outbound_links_count'] ) === 0;
			} );
		}

		return array_values( $results );
	}

	private function sort_data( $a, $b ) {
		$allowed_orderby = array( 'url', 'last_updated', 'publish_date', 'impressions', 'clicks', 'incoming_links', 'internal_links', 'outbound_links' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$orderby_input = ! empty( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : '';
		$orderby = ( ! empty( $orderby_input ) && in_array( $orderby_input, $allowed_orderby, true ) )
			? $orderby_input
			: 'publish_date';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_input = ! empty( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : '';
		$order = ( ! empty( $order_input ) && in_array( strtolower( $order_input ), array( 'asc', 'desc' ), true ) )
			? strtolower( $order_input )
			: 'asc';

		$key_map = array(
			'publish_date'   => 'publish_date',
			'impressions'    => 'impressions',
			'clicks'         => 'clicks',
			'incoming_links' => 'incoming_links_count',
			'internal_links' => 'internal_links_count',
			'outbound_links' => 'outbound_links_count',
		);
		$data_key = isset( $key_map[ $orderby ] ) ? $key_map[ $orderby ] : $orderby;

		$val_a = isset( $a[$data_key] ) ? $a[$data_key] : '';
		$val_b = isset( $b[$data_key] ) ? $b[$data_key] : '';

		if ( in_array( $orderby, array( 'impressions', 'clicks', 'incoming_links', 'internal_links', 'outbound_links' ) ) ) {
			$result = intval( $val_a ) - intval( $val_b );
		} else {
			$result = strnatcmp( $val_a, $val_b );
		}

		return ( $order === 'asc' ) ? $result : -$result;
	}

	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'url':
				$url = $item['url'];
				if ( strpos( $url, 'http' ) !== 0 ) {
					$url = home_url( $url );
				}
				return '<a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( $item['url'] ) . '</a>';
			case 'publish_date':
				if ( ! empty( $item['publish_date'] ) && $item['publish_date'] != '0000-00-00 00:00:00' ) {
					return esc_html( date_i18n( get_option( 'date_format' ), strtotime( $item['publish_date'] ) ) );
				}
				return '<span class="olm-text-muted">—</span>';
			case 'impressions':
				$count = intval( $item['impressions'] );
				if ( $count === 0 ) {
					return '<span style="color:#d63638;font-weight:bold;">0</span>';
				}
				return '<span style="color:#dba617;font-weight:bold;">' . number_format_i18n( $count ) . '</span>';
			case 'clicks':
				$count = intval( $item['clicks'] );
				if ( $count === 0 ) {
					return '<span style="color:#d63638;font-weight:bold;">0</span>';
				}
				return '<span style="font-weight:bold;">' . number_format_i18n( $count ) . '</span>';
			case 'incoming_links':
				$count = intval( $item['incoming_links_count'] );
				$post_title = isset( $item['post_title'] ) ? $item['post_title'] : '';
				if ( $count > 0 ) {
					return '<button type="button" class="button button-small olm-view-incoming-links" data-post-id="' . esc_attr( $item['post_id'] ) . '" data-post-title="' . esc_attr( $post_title ) . '">'
						. '<span class="dashicons dashicons-visibility olm-dashicon-inline"></span>'
						. $count . ' ' . esc_html__( 'link(s)', 'rc2i-content-pruning' )
						. '</button>';
				}
				return '<span class="olm-orphan-label">' . esc_html__( '0 (orphan)', 'rc2i-content-pruning' ) . '</span>';
			case 'internal_links':
				$count = intval( $item['internal_links_count'] );
				$post_title = isset( $item['post_title'] ) ? $item['post_title'] : '';
				if ( $count > 0 ) {
					return '<button type="button" class="button button-small olm-view-links" data-post-id="' . esc_attr( $item['post_id'] ) . '" data-post-title="' . esc_attr( $post_title ) . '">'
						. '<span class="dashicons dashicons-visibility olm-dashicon-inline"></span>'
						. $count . ' ' . esc_html__( 'link(s)', 'rc2i-content-pruning' )
						. '</button>';
				}
				return '<span class="olm-count-zero">0</span>';
			case 'outbound_links':
				$count = intval( $item['outbound_links_count'] );
				if ( $count > 0 ) {
					return '<span class="olm-traffic-count-outbound">' . number_format_i18n( $count ) . '</span>';
				}
				return '<span class="olm-count-zero">0</span>';
			case 'last_updated':
				if ( $item['last_updated'] && $item['last_updated'] != '0000-00-00 00:00:00' ) {
					return esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $item['last_updated'] ) ) );
				}
				return '<span class="olm-text-muted">' . esc_html__( 'Never', 'rc2i-content-pruning' ) . '</span>';
			case 'actions':
				return '<button class="button button-small olm-delete-traffic olm-btn-danger" data-id="' . esc_attr( $item['id'] ) . '">'
					. '<span class="dashicons dashicons-trash olm-trash-icon"></span> ' . esc_html__( 'Delete', 'rc2i-content-pruning' )
					. '</button>';
			default:
				return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
		}
	}
}
