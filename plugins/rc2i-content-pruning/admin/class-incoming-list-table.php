<?php
// Empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
}

class Outbound_Links_Manager_Incoming_List_Table extends WP_List_Table {

	/**
	 * Prepare the items for the table to process
	 */
	public function prepare_items() {
		$columns = $this->get_columns();
		$hidden = $this->get_hidden_columns();
		$sortable = $this->get_sortable_columns();

		$data = $this->table_data();
		usort( $data, array( &$this, 'sort_data' ) );

		// Pagination
		$allowed_per_page = array( 20, 50, 100 );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- per_page is a display preference.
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

	/**
	 * Retrieve column headers
	 */
	public function get_columns() {
		$columns = array(
			'post_title'           => __( 'Page title', 'rc2i-content-pruning' ),
			'post_url'             => __( 'URL', 'rc2i-content-pruning' ),
			'post_date'            => __( 'Publish date', 'rc2i-content-pruning' ),
			'type'                 => __( 'Type', 'rc2i-content-pruning' ),
			'incoming_links_count' => __( 'Incoming links', 'rc2i-content-pruning' ),
			'keywords'             => __( 'GSC Keywords', 'rc2i-content-pruning' ),
		);
		return $columns;
	}

	/**
	 * Hidden columns
	 */
	public function get_hidden_columns() {
		return array();
	}

	/**
	 * Sortable columns
	 */
	public function get_sortable_columns() {
		return array(
			'post_title'           => array( 'post_title', false ),
			'post_date'            => array( 'post_date', false ),
			'incoming_links_count' => array( 'incoming_links_count', false ),
		);
	}

	/**
	 * Display filter dropdowns above the table
	 */
	protected function extra_tablenav( $which ) {
		if ( $which !== 'top' ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filter_incoming is a display preference.
		$filter_incoming = isset( $_REQUEST['filter_incoming'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['filter_incoming'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filter_type is a display preference.
		$filter_type = isset( $_REQUEST['filter_type'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['filter_type'] ) ) : '';
		$public_types = get_post_types( array( 'public' => true ), 'objects' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filter_url is a display preference.
		$filter_url = isset( $_REQUEST['filter_url'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['filter_url'] ) ) : '';
		?>
		<div class="alignleft actions">
			<select name="filter_incoming">
				<option value=""><?php echo esc_html__( 'Incoming: All', 'rc2i-content-pruning' ); ?></option>
				<option value="with" <?php selected( $filter_incoming, 'with' ); ?>><?php echo esc_html__( 'With incoming links (> 0)', 'rc2i-content-pruning' ); ?></option>
				<option value="without" <?php selected( $filter_incoming, 'without' ); ?>><?php echo esc_html__( 'Without incoming links (= 0)', 'rc2i-content-pruning' ); ?></option>
			</select>
			<select name="filter_type">
				<option value=""><?php echo esc_html__( 'All types', 'rc2i-content-pruning' ); ?></option>
				<?php foreach ( $public_types as $pt ) : if ( $pt->name === 'attachment' ) continue; ?>
					<option value="<?php echo esc_attr( $pt->name ); ?>" <?php selected( $filter_type, $pt->name ); ?>><?php echo esc_html( $pt->labels->singular_name ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="text" name="filter_url" value="<?php echo esc_attr( $filter_url ); ?>" placeholder="<?php echo esc_attr__( '/example/', 'rc2i-content-pruning' ); ?>" style="width: 180px; vertical-align: middle;" />
			<?php submit_button( __( 'Filter', 'rc2i-content-pruning' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	/**
	 * Get the table data
	 */
	private function table_data() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'contpr_internal_links_stats';
		$posts_table = $wpdb->prefix . 'posts';
		$details_table = $wpdb->prefix . 'contpr_internal_links_details';

		// Whitelist des colonnes autorisées pour le tri
		$allowed_orderby = array( 'post_title', 'post_date', 'incoming_links_count' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- orderby is a display preference.
		$orderby_input = ! empty( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : '';
		$orderby = ( ! empty( $orderby_input ) && in_array( $orderby_input, $allowed_orderby, true ) )
			? sanitize_sql_orderby( $orderby_input )
			: 'incoming_links_count';

		$allowed_order = array( 'ASC', 'DESC' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- order is a display preference.
		$order_input = ! empty( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : '';
		$order = ( ! empty( $order_input ) && in_array( strtoupper( $order_input ), $allowed_order, true ) )
			? strtoupper( $order_input )
			: 'ASC';

		$where_clauses = array(
			"p.post_type != 'attachment'"
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- search is a display preference.
		if ( ! empty( $_REQUEST['s'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$search = '%' . $wpdb->esc_like( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) . '%';
			$where_clauses[] = $wpdb->prepare( "(p.post_title LIKE %s OR p.post_name LIKE %s)", $search, $search );
		}

		// Filtre par type de contenu
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filter_type is a display preference.
		$filter_type = isset( $_REQUEST['filter_type'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['filter_type'] ) ) : '';
		if ( ! empty( $filter_type ) ) {
			$public_types = get_post_types( array( 'public' => true ), 'names' );
			if ( in_array( $filter_type, $public_types, true ) ) {
				$where_clauses[] = $wpdb->prepare( "p.post_type = %s", $filter_type );
			}
		}

		$where_sql = ' WHERE ' . implode( ' AND ', $where_clauses );

		$sql = "SELECT s.post_id, s.post_type, p.post_title, p.post_date, p.post_type as p_type,
					COALESCE(incoming.incoming_count, 0) AS incoming_links_count
				FROM $table_name s
				LEFT JOIN $posts_table p ON s.post_id = p.ID
				LEFT JOIN (
					SELECT target_post_id, COUNT(*) AS incoming_count
					FROM $details_table
					WHERE target_post_id IS NOT NULL AND target_post_id > 0
					GROUP BY target_post_id
				) AS incoming ON s.post_id = incoming.target_post_id
				{$where_sql}
				ORDER BY $orderby $order";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table names from $wpdb->prefix, orderby/order whitelisted, where_sql already prepared.
		$results = $wpdb->get_results( $sql, ARRAY_A );

		// Filtre liens entrants (PHP-level car colonne calculée)
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filter_incoming is a display preference.
		$filter_incoming = isset( $_REQUEST['filter_incoming'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['filter_incoming'] ) ) : '';
		if ( $filter_incoming === 'with' ) {
			$results = array_filter( $results, function( $row ) {
				return intval( $row['incoming_links_count'] ) > 0;
			});
			$results = array_values( $results );
		} elseif ( $filter_incoming === 'without' ) {
			$results = array_filter( $results, function( $row ) {
				return intval( $row['incoming_links_count'] ) === 0;
			});
			$results = array_values( $results );
		}

		// Filtre par URL (PHP-level car nécessite get_permalink)
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filter_url is a display preference.
		$filter_url = isset( $_REQUEST['filter_url'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['filter_url'] ) ) : '';
		if ( ! empty( $filter_url ) ) {
			$filter_url_lower = strtolower( $filter_url );
			$results = array_filter( $results, function( $row ) use ( $filter_url_lower ) {
				$permalink = strtolower( get_permalink( $row['post_id'] ) );
				return strpos( $permalink, $filter_url_lower ) !== false;
			});
			$results = array_values( $results );
		}

		// Exclure les chemins configurés dans les réglages
		$excluded_paths_text = get_option( 'contpr_excluded_paths', '' );
		if ( ! empty( trim( $excluded_paths_text ) ) ) {
			$excluded_paths = array_filter( array_map( 'trim', explode( "\n", $excluded_paths_text ) ) );
			if ( ! empty( $excluded_paths ) ) {
				$results = array_filter( $results, function( $row ) use ( $excluded_paths ) {
					$permalink = strtolower( get_permalink( $row['post_id'] ) );
					foreach ( $excluded_paths as $path ) {
						if ( strpos( $permalink, strtolower( $path ) ) !== false ) {
							return false;
						}
					}
					return true;
				});
				$results = array_values( $results );
			}
		}

		return $results;
	}

	/**
	 * Sort data
	 */
	private function sort_data( $a, $b ) {
		$allowed_orderby = array( 'post_title', 'post_date', 'incoming_links_count' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$orderby_input = ! empty( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : '';
		$orderby = ( ! empty( $orderby_input ) && in_array( $orderby_input, $allowed_orderby, true ) )
			? $orderby_input
			: 'incoming_links_count';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_input = ! empty( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : '';
		$order = ( ! empty( $order_input ) && in_array( strtolower( $order_input ), array( 'asc', 'desc' ), true ) )
			? strtolower( $order_input )
			: 'asc';

		$val_a = isset( $a[$orderby] ) ? $a[$orderby] : '';
		$val_b = isset( $b[$orderby] ) ? $b[$orderby] : '';

		if ( $orderby === 'incoming_links_count' ) {
			$result = intval( $val_a ) - intval( $val_b );
		} else {
			$result = strnatcmp( $val_a, $val_b );
		}

		return ( $order === 'asc' ) ? $result : -$result;
	}

	/**
	 * Render columns
	 */
	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'post_title':
				$edit_link = get_edit_post_link( $item['post_id'] );
				if ( $edit_link ) {
					return '<a href="' . esc_url( $edit_link ) . '">' . esc_html( $item['post_title'] ) . '</a>';
				}
				return esc_html( $item['post_title'] );
			case 'post_url':
				$post_url = get_permalink( $item['post_id'] );
				return '<a href="' . esc_url( $post_url ) . '" target="_blank">' . esc_html( $post_url ) . '</a>';
			case 'post_date':
				return esc_html( date_i18n( get_option( 'date_format' ), strtotime( $item['post_date'] ) ) );
			case 'type':
				return esc_html( $item['p_type'] );
			case 'incoming_links_count':
				$count = intval( $item['incoming_links_count'] );
				if ( $count > 0 ) {
					return '<button type="button" class="button button-small olm-view-incoming-links" data-post-id="' . esc_attr( $item['post_id'] ) . '" data-post-title="' . esc_attr( $item['post_title'] ) . '">' .
					       '<span class="dashicons dashicons-visibility" class="olm-dashicon-inline"></span>' .
					       $count . ' ' . esc_html__( 'link(s)', 'rc2i-content-pruning' ) .
					       '</button>';
				}
				return '<span class="olm-orphan-label">' . esc_html__( '0 (orphan)', 'rc2i-content-pruning' ) . '</span>';
			case 'keywords':
				return '<button type="button" class="button button-small olm-toggle-keywords" data-post-id="' . esc_attr( $item['post_id'] ) . '" data-post-title="' . esc_attr( $item['post_title'] ) . '">' .
				       '<span class="dashicons dashicons-search" class="olm-dashicon-inline"></span>' .
				       esc_html__( 'View keywords', 'rc2i-content-pruning' ) .
				       '</button>';
			default:
				return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
		}
	}
}
