<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Admin Import/Export page.
 *
 * @package BasisRedirects
 */


// Placeholder import/export page
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Import / Export', 'basis-redirects' ); ?></h1>
	<p><?php echo esc_html__( 'CSV import/export tools will be implemented here.', 'basis-redirects' ); ?></p>
</div>


	<?php $notice_ok = isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'basis_redirects_import_result' ); ?>
	<?php if ( $notice_ok && ( ! empty( $_GET['imported'] ) || ! empty( $_GET['updated'] ) || ! empty( $_GET['errors'] ) ) ) : ?>
	<div class="notice notice-info">
		<p>
		<?php echo esc_html__( 'Imported:', 'basis-redirects' ) . ' ' . absint( isset( $_GET['imported'] ) ? sanitize_text_field( wp_unslash( $_GET['imported'] ) ) : 0 ); ?>,
		<?php echo esc_html__( 'Updated:', 'basis-redirects' ) . ' ' . absint( isset( $_GET['updated'] ) ? sanitize_text_field( wp_unslash( $_GET['updated'] ) ) : 0 ); ?>,
		<?php echo esc_html__( 'Errors:', 'basis-redirects' ) . ' ' . absint( isset( $_GET['errors'] ) ? sanitize_text_field( wp_unslash( $_GET['errors'] ) ) : 0 ); ?>
		</p>
	</div>
	<?php endif; ?>

	<h2><?php echo esc_html__( 'Export', 'basis-redirects' ); ?></h2>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="basis_redirects_export" />
	<?php wp_nonce_field( 'basis_redirects_export' ); ?>
	<p>
		<button class="button button-primary" type="submit"><?php echo esc_html__( 'Export CSV', 'basis-redirects' ); ?></button>
	</p>
	</form>

	<hr />

	<h2><?php echo esc_html__( 'Import', 'basis-redirects' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
	<input type="hidden" name="action" value="basis_redirects_import" />
	<?php wp_nonce_field( 'basis_redirects_import' ); ?>
	<p>
		<label><?php echo esc_html__( 'CSV File', 'basis-redirects' ); ?>
		<input type="file" name="csv" accept="text/csv" required />
		</label>
	</p>
	<p>
		<button class="button button-primary" type="submit"><?php echo esc_html__( 'Import CSV', 'basis-redirects' ); ?></button>
	</p>
	<p class="description"><?php echo esc_html__( 'Columns: source,target,match_type,regex_pattern,status_code,priority,enabled,notes', 'basis-redirects' ); ?></p>
	</form>

