<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap meadowpages-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Subscribers', 'meadow-pages' ); ?></h1>
	<hr class="wp-header-end">

	<div class="meadowpages-subscribers-toolbar">
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="meadowpages-subscribers">
			<select name="page_id" onchange="this.form.submit()">
				<option value="0"><?php esc_html_e( 'All pages', 'meadow-pages' ); ?></option>
				<?php foreach ( $pages as $p ) : ?>
					<option value="<?php echo (int) $p->ID; ?>" <?php selected( $filter_page_id, $p->ID ); ?>>
						<?php echo esc_html( $p->post_title ?: __( 'Untitled Page', 'meadow-pages' ) ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</form>

		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=meadowpages_export_subscribers&page_id=' . $filter_page_id ), 'meadowpages_export_subscribers' ) ); ?>">
			<?php esc_html_e( 'Export CSV', 'meadow-pages' ); ?>
		</a>
	</div>

	<?php if ( empty( $subscribers ) ) : ?>
		<p><?php esc_html_e( 'No subscribers yet.', 'meadow-pages' ); ?></p>
	<?php else : ?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Email', 'meadow-pages' ); ?></th>
					<th><?php esc_html_e( 'Page', 'meadow-pages' ); ?></th>
					<th><?php esc_html_e( 'Date', 'meadow-pages' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $subscribers as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row->email ); ?></td>
						<td>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=meadowpages-builder&page_id=' . $row->page_id ) ); ?>">
								<?php echo esc_html( get_the_title( $row->page_id ) ); ?>
							</a>
						</td>
						<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row->created_at ) ); ?></td>
						<td>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=meadowpages_delete_subscriber&id=' . $row->id ), 'meadowpages_delete_subscriber_' . $row->id ) ); ?>"
								onclick="return confirm('<?php echo esc_js( __( 'Remove this subscriber?', 'meadow-pages' ) ); ?>');"
								class="meadowpages-danger-link">
								<?php esc_html_e( 'Delete', 'meadow-pages' ); ?>
							</a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
