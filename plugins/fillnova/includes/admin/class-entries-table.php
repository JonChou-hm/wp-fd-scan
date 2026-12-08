<?php
/**
 * Entries list table.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Fillnova_Entries_Table
 */
class Fillnova_Entries_Table extends WP_List_Table {

	/**
	 * Current form.
	 *
	 * @var int
	 */
	public $form_id = 0;

	/**
	 * Current form data.
	 *
	 * @var array|null
	 */
	protected $form = null;

	/**
	 * Preview columns.
	 *
	 * @var array
	 */
	protected $preview_fields = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'entry',
				'plural'   => 'entries',
				'ajax'     => false,
			)
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$this->form_id = isset( $_REQUEST['form_id'] ) ? absint( $_REQUEST['form_id'] ) : 0;
		// phpcs:enable
		if ( ! $this->form_id ) {
			$forms = Fillnova_Forms::all( array( 'posts_per_page' => 1 ) );
			if ( $forms ) {
				$this->form_id = $forms[0]->ID;
			}
		}
		$this->form = $this->form_id ? Fillnova_Forms::get( $this->form_id ) : null;
		if ( $this->form ) {
			foreach ( $this->form['fields'] as $f ) {
				if ( Fillnova_Fields::is_input( $f ) && ! in_array( $f['type'], array( 'hidden', 'consent', 'file', 'signature', 'repeater' ), true ) ) {
					$this->preview_fields[] = $f;
				}
				if ( count( $this->preview_fields ) >= 3 ) {
					break;
				}
			}
		}
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$cols = array(
			'cb'   => '<input type="checkbox" />',
			'star' => '<span class="dashicons dashicons-star-empty" title="' . esc_attr__( 'Starred', 'fillnova' ) . '"></span>',
			'id'   => __( 'Entry', 'fillnova' ),
		);
		foreach ( $this->preview_fields as $f ) {
			$cols[ 'f_' . $f['id'] ] = isset( $f['label'] ) ? $f['label'] : $f['id'];
		}
		$cols['created_at'] = __( 'Date', 'fillnova' );
		return apply_filters( 'fillnova_entries_columns', $cols, $this->form );
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'id'         => array( 'id', true ),
			'created_at' => array( 'created_at', false ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'read'   => __( 'Mark as read', 'fillnova' ),
			'unread' => __( 'Mark as unread', 'fillnova' ),
			'star'   => __( 'Star', 'fillnova' ),
			'delete' => __( 'Delete permanently', 'fillnova' ),
		);
	}

	/**
	 * Process bulk actions.
	 */
	public function process_bulk_action() {
		$action = $this->current_action();
		if ( ! $action ) {
			return;
		}
		check_admin_referer( 'bulk-entries' );
		if ( ! current_user_can( Fillnova_Admin::cap() ) ) {
			return;
		}
		$ids = isset( $_REQUEST['entry'] ) ? array_map( 'absint', (array) $_REQUEST['entry'] ) : array();
		foreach ( $ids as $id ) {
			switch ( $action ) {
				case 'read':
				case 'unread':
					Fillnova_Entries::update( $id, array( 'status' => $action ) );
					break;
				case 'star':
					Fillnova_Entries::update( $id, array( 'starred' => 1 ) );
					break;
				case 'delete':
					Fillnova_Entries::delete( $id );
					break;
			}
		}
	}

	/**
	 * Views (form switcher + status).
	 */
	protected function get_views() {
		return array();
	}

	/**
	 * Render the form switcher above the table.
	 */
	public function views() {
		$forms = Fillnova_Forms::all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_REQUEST['entry_status'] ) ? sanitize_key( $_REQUEST['entry_status'] ) : '';
		echo '<div class="fy-entries-head">';
		echo '<label class="fy-form-switch"><span>' . esc_html__( 'Form', 'fillnova' ) . '</span><select name="form_id" onchange="this.form.submit()">';
		foreach ( $forms as $p ) {
			echo '<option value="' . esc_attr( $p->ID ) . '"' . selected( $this->form_id, $p->ID, false ) . '>' . esc_html( $p->post_title ) . '</option>';
		}
		echo '</select></label>';
		$tabs = apply_filters(
			'fillnova_entry_status_tabs',
			array(
				''        => __( 'All', 'fillnova' ),
				'unread'  => __( 'Unread', 'fillnova' ),
				'starred' => __( 'Starred', 'fillnova' ),
			)
		);
		echo '<div class="fy-seg">';
		foreach ( $tabs as $k => $label ) {
			$url = add_query_arg(
				array(
					'page'         => 'fillnova-entries',
					'form_id'      => $this->form_id,
					'entry_status' => $k,
				),
				admin_url( 'admin.php' )
			);
			echo '<a class="' . ( $status === $k ? 'is-active' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</div></div>';
	}

	/**
	 * Prepare.
	 */
	public function prepare_items() {
		$this->process_bulk_action();
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$per_page              = 20;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$status  = isset( $_REQUEST['entry_status'] ) ? sanitize_key( $_REQUEST['entry_status'] ) : '';
		$search  = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$orderby = isset( $_REQUEST['orderby'] ) ? sanitize_key( $_REQUEST['orderby'] ) : 'id';
		$order   = isset( $_REQUEST['order'] ) ? sanitize_key( $_REQUEST['order'] ) : 'desc';
		// phpcs:enable

		$args = array(
			'form_id'  => $this->form_id ? $this->form_id : -1,
			'search'   => $search,
			'per_page' => $per_page,
			'page'     => $this->get_pagenum(),
			'orderby'  => $orderby,
			'order'    => $order,
		);
		if ( 'starred' === $status ) {
			$args['starred'] = true;
		} elseif ( $status ) {
			$args['status'] = $status;
		}
		$result      = Fillnova_Entries::query( $args );
		$this->items = $result['items'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Checkbox.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return '<input type="checkbox" name="entry[]" value="' . esc_attr( $item['id'] ) . '" />';
	}

	/**
	 * Star column.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	protected function column_star( $item ) {
		return $item['starred'] ? '<span class="dashicons dashicons-star-filled fy-star-on"></span>' : '';
	}

	/**
	 * ID column.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	protected function column_id( $item ) {
		$url = wp_nonce_url( admin_url( 'admin.php?page=fillnova-entries&entry=' . $item['id'] ), 'fillnova_view_entry_' . $item['id'] );
		$new = 'unread' === $item['status'] ? ' <span class="fy-dot" title="' . esc_attr__( 'Unread', 'fillnova' ) . '"></span>' : '';
		$tag = 'unread' === $item['status'] ? 'strong' : 'span';
		$out = '<a href="' . esc_url( $url ) . '"><' . $tag . '>#' . esc_html( $item['id'] ) . '</' . $tag . '></a>' . $new;
		$out .= apply_filters( 'fillnova_entry_row_badges', '', $item );
		return $out . $this->row_actions(
			array(
				'view'   => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View', 'fillnova' ) . '</a>',
				'delete' => '<a class="fy-danger" data-confirm="' . esc_attr__( 'Delete this entry permanently?', 'fillnova' ) . '" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fillnova_entry_action&do=delete&entry=' . $item['id'] ), 'fillnova_entry_' . $item['id'] ) ) . '">' . esc_html__( 'Delete', 'fillnova' ) . '</a>',
			)
		);
	}

	/**
	 * Date column.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		$ts = strtotime( get_gmt_from_date( $item['created_at'] ) );
		return '<span title="' . esc_attr( $item['created_at'] ) . '">' . esc_html( human_time_diff( $ts, time() ) . ' ' . __( 'ago', 'fillnova' ) ) . '</span>';
	}

	/**
	 * Default column.
	 *
	 * @param array  $item   Item.
	 * @param string $column Column.
	 * @return string
	 */
	protected function column_default( $item, $column ) {
		if ( 0 === strpos( $column, 'f_' ) ) {
			$fid = substr( $column, 2 );
			foreach ( $this->preview_fields as $f ) {
				if ( $f['id'] === $fid ) {
					$v = isset( $item['data'][ $fid ] ) ? Fillnova_Notifications::format_value( $f, $item['data'][ $fid ] ) : '';
					$v = wp_html_excerpt( $v, 60, '…' );
					return '' !== $v ? esc_html( $v ) : '<span class="fy-muted">—</span>';
				}
			}
		}
		return (string) apply_filters( 'fillnova_entries_column_' . $column, '', $item, $this->form );
	}

	/**
	 * No items.
	 */
	public function no_items() {
		esc_html_e( 'No entries yet. Share your form to start collecting responses.', 'fillnova' );
	}
}
