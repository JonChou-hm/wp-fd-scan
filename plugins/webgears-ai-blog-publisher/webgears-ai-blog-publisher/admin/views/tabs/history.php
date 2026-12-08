<?php
/**
 * History tab: the last 50 attempts.
 * Entries whose post was deleted or moved to the trash are shown in grey and can be cleaned up.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wgbp_log_rows = $wgbp_log_exists
	? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY published_at DESC, id DESC LIMIT 50', $wgbp_log_table ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
	: array();

$wgbp_gone = 0;
foreach ( $wgbp_log_rows as $wgbp_log ) {
	$wgbp_log->wgbp_state = WGBP_Admin::post_state( $wgbp_log->post_id );
	if ( in_array( $wgbp_log->wgbp_state, array( 'trash', 'deleted' ), true ) ) {
		$wgbp_gone++;
	}
}
?>

<div class="wgbp-history-head">
	<p class="description"><?php echo esc_html__( 'The last 50 attempts, by hand or by the schedule. Entries older than 30 days are removed automatically.', 'webgears-ai-blog-publisher' ); ?></p>
	<?php if ( $wgbp_gone > 0 ) : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wgbp-confirm-form"
		data-confirm="<?php echo esc_attr__( 'Remove the history entries of posts that were deleted or moved to the trash? The posts themselves are not touched.', 'webgears-ai-blog-publisher' ); ?>">
		<input type="hidden" name="action" value="wgbp_clean_history">
		<?php wp_nonce_field( 'wgbp_clean_history' ); ?>
		<button type="submit" class="button">
			<span class="dashicons dashicons-trash" style="vertical-align:text-bottom;"></span>
			<?php
			/* translators: %d: number of history entries whose post no longer exists */
			echo esc_html( sprintf( _n( 'Clean up %d entry of a deleted post', 'Clean up %d entries of deleted posts', $wgbp_gone, 'webgears-ai-blog-publisher' ), $wgbp_gone ) );
			?>
		</button>
	</form>
	<?php endif; ?>
</div>

<table class="wp-list-table widefat fixed striped">
	<thead>
		<tr>
			<th style="width:150px;"><?php echo esc_html__( 'When', 'webgears-ai-blog-publisher' ); ?></th>
			<th><?php echo esc_html__( 'Topic', 'webgears-ai-blog-publisher' ); ?></th>
			<th style="width:100px;"><?php echo esc_html__( 'Result', 'webgears-ai-blog-publisher' ); ?></th>
			<th><?php echo esc_html__( 'Details', 'webgears-ai-blog-publisher' ); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $wgbp_log_rows ) ) : ?>
		<tr class="wgbp-no-topics"><td colspan="4"><?php echo esc_html__( 'Nothing yet. Entries appear here after a post is generated.', 'webgears-ai-blog-publisher' ); ?></td></tr>
	<?php else : ?>
		<?php foreach ( $wgbp_log_rows as $wgbp_log ) : ?>
		<?php $wgbp_is_gone = in_array( $wgbp_log->wgbp_state, array( 'trash', 'deleted' ), true ); ?>
		<tr<?php echo $wgbp_is_gone ? ' class="wgbp-row-gone"' : ''; ?>>
			<td><?php echo esc_html( wp_date( $wgbp_date_format, strtotime( $wgbp_log->published_at . ' UTC' ) ) ); ?></td>
			<td><?php echo esc_html( $wgbp_log->title ); ?></td>
			<td>
				<?php if ( 'success' === $wgbp_log->status ) : ?>
					<span class="wgbp-pill wgbp-pill-used"><?php echo esc_html__( 'Written', 'webgears-ai-blog-publisher' ); ?></span>
				<?php else : ?>
					<span class="wgbp-pill wgbp-pill-failed"><?php echo esc_html__( 'Failed', 'webgears-ai-blog-publisher' ); ?></span>
				<?php endif; ?>
			</td>
			<td>
				<?php if ( 'ok' === $wgbp_log->wgbp_state ) : ?>
					<a href="<?php echo esc_url( get_edit_post_link( $wgbp_log->post_id ) ); ?>"><?php echo esc_html__( 'Edit post', 'webgears-ai-blog-publisher' ); ?></a>
				<?php elseif ( 'trash' === $wgbp_log->wgbp_state ) : ?>
					<span class="wgbp-gone-note"><span class="dashicons dashicons-trash"></span><?php echo esc_html__( 'The post is in the trash', 'webgears-ai-blog-publisher' ); ?></span>
				<?php elseif ( 'deleted' === $wgbp_log->wgbp_state ) : ?>
					<span class="wgbp-gone-note"><span class="dashicons dashicons-dismiss"></span><?php echo esc_html__( 'The post was deleted', 'webgears-ai-blog-publisher' ); ?></span>
				<?php endif; ?>
				<?php if ( $wgbp_log->message ) : ?>
					<span class="wgbp-log-error"><?php echo esc_html( $wgbp_log->message ); ?></span>
				<?php elseif ( ! $wgbp_log->post_id ) : ?>
					&mdash;
				<?php endif; ?>
			</td>
		</tr>
		<?php endforeach; ?>
	<?php endif; ?>
</tbody>
</table>
