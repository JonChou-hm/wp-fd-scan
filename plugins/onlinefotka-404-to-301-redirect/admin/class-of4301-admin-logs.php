<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Admin_Logs {

	public static function render(): void {
		$per_page = 20;
		$paged    = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$search   = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$orderby  = sanitize_key( $_GET['orderby'] ?? 'created_at' );
		$order    = strtoupper( sanitize_key( $_GET['order'] ?? 'DESC' ) ) === 'ASC' ? 'ASC' : 'DESC';

		$logs  = OF4301_Logger::get_logs( [
			'per_page' => $per_page,
			'offset'   => ( $paged - 1 ) * $per_page,
			'search'   => $search,
			'orderby'  => $orderby,
			'order'    => $order,
		] );
		$total = OF4301_Logger::count( $search );
		$pages = (int) ceil( $total / $per_page );

		include OF4301_PATH . 'admin/views/logs.php';
	}
}
