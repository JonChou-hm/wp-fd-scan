<?php
/**
 * Conversation inbox table.
 *
 * @package Magna_Website_Chat
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists conversations.
 */
class Magna_WSC_List_Table extends WP_List_Table {

	/**
	 * Current status view.
	 *
	 * @var string
	 */
	private $view = 'all';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'magna_wsc_thread',
				'plural'   => 'magna_wsc_threads',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$cols = array(
			'cb'         => '<input type="checkbox">',
			'visitor'    => __( 'Visitor', 'magna-website-chat' ),
			'last_body'  => __( 'Latest message', 'magna-website-chat' ),
			'status'     => __( 'Status', 'magna-website-chat' ),
			'updated_at' => __( 'Last activity', 'magna-website-chat' ),
		);
		/**
		 * Filters the inbox columns. Add-ons render extra columns with the
		 * magna_wsc_inbox_column action.
		 *
		 * @param array $cols Columns.
		 */
		return (array) apply_filters( 'magna_wsc_inbox_columns', $cols );
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array( 'updated_at' => array( 'updated_at', true ) );
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function status_labels() {
		return array(
			'new'    => __( 'New', 'magna-website-chat' ),
			'open'   => __( 'Open', 'magna-website-chat' ),
			'closed' => __( 'Closed', 'magna-website-chat' ),
			'hidden' => __( 'Hidden', 'magna-website-chat' ),
		);
	}

	/**
	 * Status views.
	 *
	 * @return array
	 */
	protected function get_views() {
		$counts = Magna_WSC_DB::status_counts();
		$base   = admin_url( 'admin.php?page=' . Magna_WSC_Admin::SLUG );
		$all    = $counts['new'] + $counts['open'] + $counts['closed'];
		$views  = array(
			'all' => sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $base ),
				'all' === $this->view ? ' class="current" aria-current="page"' : '',
				esc_html__( 'All', 'magna-website-chat' ),
				esc_html( number_format_i18n( $all ) )
			),
		);
		foreach ( self::status_labels() as $key => $label ) {
			$views[ $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( add_query_arg( 'status', $key, $base ) ),
				$key === $this->view ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $counts[ $key ] ) )
			);
		}
		return $views;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		if ( 'hidden' === $this->view ) {
			return array( 'unhide' => __( 'Move back to inbox', 'magna-website-chat' ) );
		}
		return array(
			'mark_open' => __( 'Mark as read', 'magna-website-chat' ),
			'mark_new'  => __( 'Mark as unread', 'magna-website-chat' ),
			'close'     => __( 'Close', 'magna-website-chat' ),
			'hide'      => __( 'Hide (spam)', 'magna-website-chat' ),
		);
	}

	/**
	 * Loads rows.
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$status     = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$this->view = in_array( $status, Magna_WSC_DB::STATUSES, true ) ? $status : 'all';
		$search     = isset( $_REQUEST['s'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ), 0, 100 ) : '';
		$order      = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';
		$dept       = isset( $_GET['dept'] ) ? sanitize_key( wp_unslash( $_GET['dept'] ) ) : '';
		$agent      = isset( $_GET['agent'] ) ? absint( $_GET['agent'] ) : 0;
		// phpcs:enable
		$per_page              = 20;
		$result                = Magna_WSC_DB::query_threads(
			array(
				'status'     => $this->view,
				'search'     => $search,
				'department' => $dept,
				'agent_id'   => $agent,
				'order'      => $order,
				'per_page'   => $per_page,
				'page'       => $this->get_pagenum(),
			)
		);
		$this->items           = $result['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'visitor' );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . esc_attr( $item['id'] ) . '">';
	}

	/**
	 * Visitor column with row actions.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_visitor( $item ) {
		$link  = Magna_WSC_Chat::admin_link( (int) $item['id'] );
		$name  = '' !== $item['name'] ? $item['name'] : __( 'Visitor', 'magna-website-chat' ) . ' #' . $item['id'];
		$out   = '<strong><a class="row-title" href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a></strong>';
		$reach = array_filter( array( $item['email'], $item['phone'] ) );
		if ( $reach ) {
			$out .= '<br><span class="magna-wsc-muted">' . esc_html( implode( ' · ', $reach ) ) . '</span>';
		}
		$nonce   = wp_create_nonce( 'magna_wsc_status' );
		$actions = array(
			'view' => '<a href="' . esc_url( $link ) . '">' . esc_html__( 'Open', 'magna-website-chat' ) . '</a>',
		);
		foreach ( array(
			'closed' => __( 'Close', 'magna-website-chat' ),
			'hidden' => __( 'Hide', 'magna-website-chat' ),
		) as $status => $label ) {
			if ( $status !== $item['status'] ) {
				$actions[ $status ] = '<a href="' . esc_url( admin_url( 'admin-post.php?action=magna_wsc_status&status=' . $status . '&ids[]=' . (int) $item['id'] . '&_wpnonce=' . $nonce ) ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		return $out . $this->row_actions( $actions );
	}

	/**
	 * Latest message column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_last_body( $item ) {
		$text = wp_trim_words( (string) $item['last_body'], 18, '…' );
		/* translators: %s: number of messages. */
		$count = sprintf( _n( '%s message', '%s messages', (int) $item['message_count'], 'magna-website-chat' ), number_format_i18n( (int) $item['message_count'] ) );
		$extra = $item['after_hours'] ? ' · ' . __( 'after hours', 'magna-website-chat' ) : '';
		return esc_html( $text ) . '<br><span class="magna-wsc-muted">' . esc_html( $count . $extra ) . '</span>';
	}

	/**
	 * Status column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$labels = self::status_labels();
		$label  = isset( $labels[ $item['status'] ] ) ? $labels[ $item['status'] ] : $item['status'];
		return '<span class="magna-wsc-pill magna-wsc-pill--' . esc_attr( $item['status'] ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Last activity column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_updated_at( $item ) {
		$ts = (int) strtotime( $item['updated_at'] . ' UTC' );
		/* translators: %s: time ago, like "5 mins". */
		$ago = sprintf( __( '%s ago', 'magna-website-chat' ), human_time_diff( $ts ) );
		return '<span title="' . esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) ) . '">' . esc_html( $ago ) . '</span>';
	}

	/**
	 * Other columns (from add-ons).
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		ob_start();
		/**
		 * Renders an add-on column in the inbox.
		 *
		 * @param string $column_name Column.
		 * @param array  $item        Thread row.
		 */
		do_action( 'magna_wsc_inbox_column', $column_name, $item );
		return (string) ob_get_clean();
	}

	/**
	 * Empty state.
	 */
	public function no_items() {
		esc_html_e( 'No conversations yet. When visitors use the chat, their messages show up here.', 'magna-website-chat' );
	}
}
