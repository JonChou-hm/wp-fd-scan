<?php
namespace BasisRedirects\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use function wp_verify_nonce;
use function sanitize_text_field;
use function wp_unslash;



use function esc_attr;
use function esc_url;
use function admin_url;
use function add_query_arg;
use function home_url;



use BasisRedirects\Model\RedirectRepository;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once \ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class RedirectsTable extends \WP_List_Table {

	private RedirectRepository $repo;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'redirect',
				'plural'   => 'redirects',
				'ajax'     => false,
			)
		);
		$this->repo = new RedirectRepository();
	}

	public function get_columns(): array {
		return array(
			'status_indicator' => '<span class="screen-reader-text">' . \__( 'Status', 'basis-redirects' ) . '</span>',
			'cb'               => '<input type="checkbox" />',
			'source'           => \__( 'Source', 'basis-redirects' ),
			'target'           => \__( 'Target', 'basis-redirects' ),
			'match_type'       => \__( 'Type', 'basis-redirects' ),
			'status_code'      => \__( 'Status Code', 'basis-redirects' ),
			'priority'         => \__( 'Priority', 'basis-redirects' ),
			'start_at'         => \__( 'Start', 'basis-redirects' ),
			'end_at'           => \__( 'End', 'basis-redirects' ),
			'enabled'          => \__( 'Enabled', 'basis-redirects' ),
			'hits'             => \__( 'Hits', 'basis-redirects' ),
			'last_hit'         => \__( 'Last Hit', 'basis-redirects' ),
		);
	}

	public function get_sortable_columns(): array {
		return array(
			'source'      => array( 'source', true ),
			'target'      => array( 'target', false ),
			'status_code' => array( 'status_code', false ),
			'priority'    => array( 'priority', true ),
			'start_at'    => array( 'start_at', false ),
			'end_at'      => array( 'end_at', false ),
			'hits'        => array( 'hits', true ),
			'last_hit'    => array( 'last_hit', true ),
		);
	}

	protected function column_status_indicator( $item ) {
		$enabled = ! empty( $item['enabled'] );
		$label   = $enabled ? \__( 'Enabled', 'basis-redirects' ) : \__( 'Disabled', 'basis-redirects' );
		$class   = $enabled ? 'enabled' : 'disabled';
		return '<span class="basis-status-dot ' . \esc_attr( $class ) . '" role="img" aria-label="' . \esc_attr( $label ) . '"></span>';
	}

	protected function get_bulk_actions(): array {
		return array(
			'bulk-enable'  => \__( 'Enable', 'basis-redirects' ),
			'bulk-disable' => \__( 'Disable', 'basis-redirects' ),
			'bulk-delete'  => \__( 'Delete', 'basis-redirects' ),
		);
	}

	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . \esc_attr( (string) $item['id'] ) . '" />';
	}

	protected function column_source( $item ) {
		$edit_url = \add_query_arg(
			array(
				'page'   => Admin::MENU_SLUG,
				'action' => 'edit',
				'id'     => $item['id'],
			),
			\admin_url( 'admin.php' )
		);
		$enabled  = ! empty( $item['enabled'] );
		$test_url = \home_url( $item['source'] );
		$actions  = array(
			'edit'   => '<a href="' . \esc_url( $edit_url ) . '">' . \esc_html__( 'Edit', 'basis-redirects' ) . '</a>',
			'toggle' => '<a href="#" class="basis-toggle" data-id="' . \esc_attr( (string) $item['id'] ) . '" data-enabled="' . ( $enabled ? '0' : '1' ) . '">' . ( $enabled ? \esc_html__( 'Disable', 'basis-redirects' ) : \esc_html__( 'Enable', 'basis-redirects' ) ) . '</a>',
			'delete' => '<a href="#" class="basis-delete-link" data-id="' . \esc_attr( (string) $item['id'] ) . '">' . \esc_html__( 'Delete', 'basis-redirects' ) . '</a>',
			'test'   => '<a target="_blank" href="' . \esc_url( $test_url ) . '">' . \esc_html__( 'Test', 'basis-redirects' ) . '</a>',
		);
		return '<strong>' . \esc_html( $item['source'] ) . '</strong> ' . $this->row_actions( $actions );
	}

	protected function column_enabled( $item ) {
		return ! empty( $item['enabled'] ) ? \__( 'Yes', 'basis-redirects' ) : \__( 'No', 'basis-redirects' );
	}

	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'target':
				return '<span class="basis-inline-edit basis-inline-target" data-id="' . \esc_attr( (string) $item['id'] ) . '" data-field="target">' . \esc_html( $item['target'] ) . '</span>';
			case 'match_type':
				return '<span class="basis-inline-edit basis-inline-match" data-id="' . \esc_attr( (string) $item['id'] ) . '" data-field="match_type">' . \esc_html( $item['match_type'] ) . '</span>';
			case 'status_code':
				return '<span class="basis-inline-edit" data-id="' . \esc_attr( (string) $item['id'] ) . '" data-field="status_code">' . \esc_html( (string) $item['status_code'] ) . '</span>';
			case 'priority':
				return '<span class="basis-inline-edit" data-id="' . \esc_attr( (string) $item['id'] ) . '" data-field="priority">' . \esc_html( (string) ( $item['priority'] ?? 10 ) ) . '</span>';
			case 'start_at':
				return ! empty( $item['start_at'] ) ? \esc_html( $item['start_at'] ) : '—';
			case 'end_at':
				return ! empty( $item['end_at'] ) ? \esc_html( $item['end_at'] ) : '—';
			case 'hits':
				return \esc_html( (string) $item['hits'] );
			case 'last_hit':
				return $item['last_hit'] ? \esc_html( $item['last_hit'] ) : '—';
			default:
				return '';
		}
	}

	public function prepare_items() {
		$per_page     = 20;
		$current_page = $this->get_pagenum();

		$nonce_ok = isset( $_GET['_wpnonce'] ) && \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'basis_redirects_filters' );
		$args     = array(
			's'           => ( $nonce_ok && isset( $_REQUEST['s'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['s'] ) ) : '',
			'enabled'     => ( $nonce_ok && isset( $_REQUEST['enabled'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['enabled'] ) ) : '',
			'match_type'  => ( $nonce_ok && isset( $_REQUEST['match_type'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['match_type'] ) ) : '',
			'status_code' => ( $nonce_ok && isset( $_REQUEST['status_code'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['status_code'] ) ) : '',
			'active_from' => ( $nonce_ok && isset( $_REQUEST['active_from'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['active_from'] ) ) : '',
			'active_to'   => ( $nonce_ok && isset( $_REQUEST['active_to'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['active_to'] ) ) : '',
			'orderby'     => ( $nonce_ok && isset( $_REQUEST['orderby'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['orderby'] ) ) : '',
			'order'       => ( $nonce_ok && isset( $_REQUEST['order'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['order'] ) ) : '',
		);

		$data        = $this->repo->list( $args, $per_page, $current_page );
		$total_items = $this->repo->count( $args );

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->items           = $data;

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_items / $per_page ),
			)
		);
	}
}
