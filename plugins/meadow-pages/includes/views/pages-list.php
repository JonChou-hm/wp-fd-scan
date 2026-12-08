<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap meadowpages-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Meadow Pages', 'meadow-pages' ); ?></h1>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=meadowpages-builder' ) ); ?>" class="page-title-action">
		<?php esc_html_e( 'Add New', 'meadow-pages' ); ?>
	</a>
	<hr class="wp-header-end">

	<?php if ( isset( $_GET['deleted'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Page moved to trash.', 'meadow-pages' ); ?></p></div>
	<?php endif; ?>

	<?php if ( empty( $pages ) ) : ?>
		<div class="meadowpages-empty-state">
			<p><?php esc_html_e( 'No pages yet. Create your first one.', 'meadow-pages' ); ?></p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=meadowpages-builder' ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'Create Your First Page', 'meadow-pages' ); ?>
			</a>
		</div>
	<?php else : ?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Title', 'meadow-pages' ); ?></th>
					<th><?php esc_html_e( 'Sections', 'meadow-pages' ); ?></th>
					<th><?php esc_html_e( 'Last Updated', 'meadow-pages' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $pages as $p ) : ?>
					<tr>
						<td>
							<strong>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=meadowpages-builder&page_id=' . $p->ID ) ); ?>">
									<?php echo esc_html( $p->post_title ?: __( 'Untitled Page', 'meadow-pages' ) ); ?>
								</a>
							</strong>
							<div class="row-actions">
								<span class="edit">
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=meadowpages-builder&page_id=' . $p->ID ) ); ?>"><?php esc_html_e( 'Edit', 'meadow-pages' ); ?></a> |
								</span>
								<span class="view">
									<a href="<?php echo esc_url( get_permalink( $p->ID ) ); ?>" target="_blank"><?php esc_html_e( 'View', 'meadow-pages' ); ?></a> |
								</span>
								<span class="delete">
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=meadowpages_delete_page&page_id=' . $p->ID ), 'meadowpages_delete_page_' . $p->ID ) ); ?>"
										onclick="return confirm('<?php echo esc_js( __( 'Move this page to trash?', 'meadow-pages' ) ); ?>');"
										class="meadowpages-danger-link">
										<?php esc_html_e( 'Delete', 'meadow-pages' ); ?>
									</a>
								</span>
							</div>
						</td>
						<td><?php echo (int) count( MeadowPages_Post_Type::get_sections( $p->ID ) ); ?></td>
						<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $p->post_modified ) ); ?></td>
						<td>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=meadowpages-builder&page_id=' . $p->ID ) ); ?>" class="button button-small">
								<?php esc_html_e( 'Edit', 'meadow-pages' ); ?>
							</a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
