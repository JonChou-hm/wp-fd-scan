<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Admin Logs page.
 *
 * @package BasisRedirects
 */


use BasisRedirects\Admin\LogsTable;

$table = new LogsTable();
$table->prepare_items();

$filters_nonce_ok = isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'basis_redirects_logs' );
$status_code      = ( $filters_nonce_ok && isset( $_GET['status_code'] ) ) ? sanitize_text_field( wp_unslash( $_GET['status_code'] ) ) : '';
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Redirect Logs', 'basis-redirects' ); ?></h1>
	<div class="basisr-card">
		<form method="get" class="basisr-form basis-filters">
			<input type="hidden" name="page" value="basis-redirects-logs" />
			<?php wp_nonce_field( 'basis_redirects_logs' ); ?>
			<label class="basisr-label"><?php echo esc_html__( 'Status Code', 'basis-redirects' ); ?>
				<select name="status_code">
					<option value=""><?php echo esc_html__( 'All', 'basis-redirects' ); ?></option>
					<?php foreach ( array( 301, 302, 307, 308 ) as $sc ) : ?>
						<option value="<?php echo esc_attr( (string) $sc ); ?>" <?php selected( $status_code, (string) $sc ); ?>><?php echo esc_html( (string) $sc ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<?php submit_button( esc_html__( 'Filter', 'basis-redirects' ), 'secondary', '', false ); ?>
			<?php $table->search_box( __( 'Search logs', 'basis-redirects' ), 'basis-redirects-logs' ); ?>
			<?php
				$export_args = array( 'action' => 'basis_redirects_export_logs' );
			if ( ! empty( $_GET['status_code'] ) ) {
				$export_args['status_code'] = sanitize_text_field( wp_unslash( $_GET['status_code'] ) );
			}
			if ( ! empty( $_GET['s'] ) ) {
				$export_args['q'] = sanitize_text_field( wp_unslash( $_GET['s'] ) );
			}
				$export_url = wp_nonce_url( add_query_arg( $export_args, admin_url( 'admin-post.php' ) ), 'basis_redirects_export_logs' );
			?>
			<a class="button" href="<?php echo esc_url( $export_url ); ?>"><?php echo esc_html__( 'Export CSV', 'basis-redirects' ); ?></a>
		</form>
	</div>
	<div class="basisr-card basisr-table-wrap">
		<form method="post">
			<?php $table->display(); ?>
		</form>
	</div>
</div>
