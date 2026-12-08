<?php
/**
 * Vars: $open_count (int), $max_id (int), $log_url (string). Provided by
 * Pivofim_Admin::render_pending_notice().
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="notice notice-warning is-dismissible pivofim-notice" data-pivofim-max-id="<?php echo esc_attr( $max_id ); ?>">
	<p>
		<?php
		printf(
			/* translators: %d: number of file changes awaiting review */
			esc_html( _n( 'P-ivo File Integrity Monitor: %d file change is awaiting review.', 'P-ivo File Integrity Monitor: %d file changes are awaiting review.', $open_count, 'p-ivo-file-integrity-monitor' ) ),
			(int) $open_count
		);
		?>
		<a href="<?php echo esc_url( $log_url ); ?>"><?php esc_html_e( 'Review changes', 'p-ivo-file-integrity-monitor' ); ?></a>
	</p>
</div>
