<?php
namespace BasisRedirects\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use function wp_verify_nonce;
use function sanitize_text_field;
use function wp_unslash;





use BasisRedirects\Model\LogRepository;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once \ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class LogsTable extends \WP_List_Table {

	private LogRepository $repo;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'log',
				'plural'   => 'logs',
				'ajax'     => false,
			)
		);
		$this->repo = new LogRepository();
	}

	public function get_columns(): array {
		return array(
			'created_at'  => \__( 'Date', 'basis-redirects' ),
			'status_code' => \__( 'Status', 'basis-redirects' ),
			'source_url'  => \__( 'Source URL', 'basis-redirects' ),
			'dest_url'    => \__( 'Destination', 'basis-redirects' ),
			'redirect_id' => \__( 'Redirect ID', 'basis-redirects' ),
			'referrer'    => \__( 'Referrer', 'basis-redirects' ),
			'user_agent'  => \__( 'User Agent', 'basis-redirects' ),
		);
	}

	public function get_sortable_columns(): array {
		return array(
			'created_at'  => array( 'created_at', true ),
			'status_code' => array( 'status_code', false ),
		);
	}

	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'created_at':
				return \esc_html( $item['created_at'] );
			case 'status_code':
				return \esc_html( (string) $item['status_code'] );
			case 'source_url':
				return '<code>' . \esc_html( $item['source_url'] ) . '</code>';
			case 'dest_url':
				return '<code>' . \esc_html( $item['dest_url'] ) . '</code>';
			case 'redirect_id':
				return $item['redirect_id'] ? \esc_html( (string) $item['redirect_id'] ) : '—';
			case 'referrer':
				return $item['referrer'] ? \esc_html( $item['referrer'] ) : '—';
			case 'user_agent':
				return $item['user_agent'] ? \esc_html( $item['user_agent'] ) : '—';
			default:
				return '';
		}
	}

	public function prepare_items() {
		$per_page     = 50;
		$current_page = $this->get_pagenum();
		$nonce_ok     = isset( $_GET['_wpnonce'] ) && \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'basis_redirects_logs' );
		$args         = array(
			'status_code' => ( $nonce_ok && isset( $_REQUEST['status_code'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['status_code'] ) ) : '',
			'q'           => ( $nonce_ok && isset( $_REQUEST['s'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['s'] ) ) : '',
		);
		$orderby      = ( $nonce_ok && isset( $_REQUEST['orderby'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['orderby'] ) ) : 'created_at';
		$order        = ( $nonce_ok && isset( $_REQUEST['order'] ) ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['order'] ) ) : 'DESC';

		$data        = $this->repo->recent( $args, $per_page, $current_page, $orderby, $order );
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
