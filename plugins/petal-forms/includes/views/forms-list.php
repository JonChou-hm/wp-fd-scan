<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap petalforms-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Petal Forms', 'petal-forms' ); ?></h1>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=petalforms-builder' ) ); ?>" class="page-title-action">
		<?php esc_html_e( 'Add New', 'petal-forms' ); ?>
	</a>
	<hr class="wp-header-end">

	<?php if ( isset( $_GET['deleted'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Form deleted.', 'petal-forms' ); ?></p></div>
	<?php endif; ?>

	<?php if ( empty( $forms ) ) : ?>
		<div class="petalforms-empty-state">
			<p><?php esc_html_e( 'No forms yet. Create your first one — it takes about a minute.', 'petal-forms' ); ?></p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=petalforms-builder' ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'Create Your First Form', 'petal-forms' ); ?>
			</a>
		</div>
	<?php else : ?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Title', 'petal-forms' ); ?></th>
					<th><?php esc_html_e( 'Shortcode', 'petal-forms' ); ?></th>
					<th><?php esc_html_e( 'Entries', 'petal-forms' ); ?></th>
					<th><?php esc_html_e( 'Last Updated', 'petal-forms' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $forms as $f ) : ?>
					<tr>
						<td>
							<strong>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=petalforms-builder&form_id=' . $f['id'] ) ); ?>">
									<?php echo esc_html( $f['title'] ?: __( 'Untitled Form', 'petal-forms' ) ); ?>
								</a>
							</strong>
							<div class="row-actions">
								<span class="edit">
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=petalforms-builder&form_id=' . $f['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'petal-forms' ); ?></a> |
								</span>
								<span class="entries">
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=petalforms-entries&form_id=' . $f['id'] ) ); ?>"><?php esc_html_e( 'Entries', 'petal-forms' ); ?></a> |
								</span>
								<span class="delete">
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=petalforms_delete_form&form_id=' . $f['id'] ), 'petalforms_delete_form_' . $f['id'] ) ); ?>"
										onclick="return confirm('<?php echo esc_js( __( 'Delete this form and all of its entries? This cannot be undone.', 'petal-forms' ) ); ?>');"
										class="petalforms-danger-link">
										<?php esc_html_e( 'Delete', 'petal-forms' ); ?>
									</a>
								</span>
							</div>
						</td>
						<td><code>[petal_form id="<?php echo (int) $f['id']; ?>"]</code></td>
						<td><?php echo (int) PetalForms_DB::count_entries( $f['id'] ); ?></td>
						<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $f['updated_at'] ) ); ?></td>
						<td>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=petalforms-builder&form_id=' . $f['id'] ) ); ?>" class="button button-small">
								<?php esc_html_e( 'Edit', 'petal-forms' ); ?>
							</a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
