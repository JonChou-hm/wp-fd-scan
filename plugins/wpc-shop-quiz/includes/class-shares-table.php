<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Wpcsq_Shares_Table extends WP_List_Table {

	public function __construct() {
		parent::__construct( [
			'singular' => 'shared_page',
			'plural'   => 'shared_pages',
			'ajax'     => false,
		] );
	}

	public function get_columns() {
		return [
			'cb'          => '<input type="checkbox" />',
			'share_key'   => __( 'Share Key', 'wpc-shop-quiz' ),
			'quiz_id'     => __( 'Quiz', 'wpc-shop-quiz' ),
			'product_ids' => __( 'Products', 'wpc-shop-quiz' ),
			'user_id'     => __( 'User', 'wpc-shop-quiz' ),
			'ip_address'  => __( 'IP Address', 'wpc-shop-quiz' ),
			'created_at'  => __( 'Created At', 'wpc-shop-quiz' ),
		];
	}

	public function get_sortable_columns() {
		return [
			'created_at' => [ 'created_at', true ],
			'quiz_id'    => [ 'quiz_id', false ],
		];
	}

	public function get_bulk_actions() {
		return [
			'delete' => __( 'Delete', 'wpc-shop-quiz' ),
		];
	}

	public function prepare_items() {
		global $wpdb;
		$table = esc_sql( Wpcsq_Helper::table( 'shares' ) );

		$per_page     = 20;
		$current_page = $this->get_pagenum();
		$offset       = ( $current_page - 1 ) * $per_page;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$orderby = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ?? '' ) ) : 'created_at';
		$order   = esc_sql( isset( $_GET['order'] ) && strtolower( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) === 'asc' ? 'ASC' : 'DESC' );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$allowed_order_by = [ 'created_at', 'quiz_id' ];
		if ( ! in_array( $orderby, $allowed_order_by, true ) ) {
			$orderby = 'created_at';
		}
		$orderby = sanitize_sql_orderby( $orderby );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table queries with escaped table and order parameters.
		$total_items = $wpdb->get_var( "SELECT COUNT(id) FROM $table" );

		$this->items = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM $table ORDER BY $orderby $order LIMIT %d OFFSET %d",
			$per_page,
			$offset
		) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$this->set_pagination_args( [
			'total_items' => $total_items,
			'per_page'    => $per_page,
			'total_pages' => ceil( $total_items / $per_page ),
		] );

		$this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns() ];
	}

	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'created_at':
				return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $item->created_at ) );
			default:
				return esc_html( $item->$column_name );
		}
	}

	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="share[]" value="%s" />',
			absint( $item->id )
		);
	}

	public function column_share_key( $item ) {
		$url = Wpcsq_Share::instance()->get_share_url( $item->share_key );

		$actions = [
			'view'   => sprintf( '<a href="%s" target="_blank">%s</a>', esc_url( $url ), __( 'View', 'wpc-shop-quiz' ) ),
			'delete' => sprintf( '<a href="%s" onclick="return confirm(\'%s\');" class="submitdelete" style="color:#ef4444">%s</a>',
				wp_nonce_url( add_query_arg( [
					'action' => 'delete',
					'share'  => [ $item->id ]
				] ), 'bulk-' . $this->_args['plural'] ),
				esc_js( __( 'Are you sure you want to delete this shared page?', 'wpc-shop-quiz' ) ),
				__( 'Delete', 'wpc-shop-quiz' )
			),
		];

		return sprintf( '<strong><a href="%1$s" target="_blank">%2$s</a></strong>%3$s', esc_url( $url ), esc_html( $item->share_key ), $this->row_actions( $actions ) );
	}

	public function column_quiz_id( $item ) {
		if ( ! $item->quiz_id ) {
			return '-';
		}

		$title    = get_the_title( $item->quiz_id );
		$edit_url = admin_url( 'admin.php?page=wpclever-wpcsq&tab=edit&id=' . $item->quiz_id );

		return sprintf( '<a href="%s">%s</a>', esc_url( $edit_url ), esc_html( $title ?: '#' . $item->quiz_id ) );
	}

	public function column_product_ids( $item ) {
		$ids = array_map( 'absint', explode( ',', $item->product_ids ) );
		$ids = array_filter( $ids );

		if ( empty( $ids ) ) {
			return '-';
		}

		$html = [];
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$html[] = sprintf( '<a href="%s" target="_blank">%s</a>', esc_url( get_edit_post_link( $id ) ), esc_html( $product->get_name() ) );
			}
		}

		return implode( ', ', $html );
	}

	public function column_user_id( $item ) {
		if ( $item->user_id ) {
			$user = get_userdata( $item->user_id );
			if ( $user ) {
				return sprintf( '<a href="%s">%s</a>', esc_url( get_edit_user_link( $user->ID ) ), esc_html( $user->display_name ) );
			}

			return esc_html__( 'Deleted User', 'wpc-shop-quiz' ) . ' (#' . $item->user_id . ')';
		}

		$label = esc_html__( 'Guest', 'wpc-shop-quiz' );

		if ( ! empty( $item->email ) ) {
			$label .= ' <span class="wpcsq-guest-email">(' . esc_html( $item->email ) . ')</span>';
		}

		return $label;
	}

	public function column_ip_address( $item ) {
		return $item->ip_address ? esc_html( $item->ip_address ) : '-';
	}
}
