<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap petalforms-wrap">
	<h1><?php esc_html_e( 'Entries', 'petal-forms' ); ?></h1>

	<?php if ( isset( $_GET['deleted'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Entry deleted.', 'petal-forms' ); ?></p></div>
	<?php endif; ?>

	<?php if ( empty( $forms ) ) : ?>
		<p>
			<?php esc_html_e( 'No forms yet.', 'petal-forms' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=petalforms-builder' ) ); ?>"><?php esc_html_e( 'Create one', 'petal-forms' ); ?></a>
		</p>
	<?php return; endif; ?>

	<form method="get" class="petalforms-entries-form-select">
		<input type="hidden" name="page" value="petalforms-entries">
		<select name="form_id" onchange="this.form.submit()">
			<?php foreach ( $forms as $f ) : ?>
				<option value="<?php echo (int) $f['id']; ?>" <?php selected( $form_id, $f['id'] ); ?>>
					<?php echo esc_html( $f['title'] ?: __( 'Untitled Form', 'petal-forms' ) ); ?>
				</option>
			<?php endforeach; ?>
		</select>
	</form>

	<?php if ( ! $form ) : ?>
		<p><?php esc_html_e( 'Select a form to view its entries.', 'petal-forms' ); ?></p>
		<?php return; endif; ?>

	<?php if ( $entry ) : ?>
		<div class="petalforms-single-entry">
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=petalforms-entries&form_id=' . $form_id ) ); ?>">
					&larr; <?php esc_html_e( 'Back to all entries', 'petal-forms' ); ?>
				</a>
			</p>
			<h2><?php printf( esc_html__( 'Entry #%d', 'petal-forms' ), (int) $entry['id'] ); ?></h2>
			<p class="description">
				<?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $entry['created_at'] ) ); ?>
				&middot; <?php echo esc_html( $entry['user_ip'] ); ?>
			</p>
			<table class="wp-list-table widefat fixed striped">
				<tbody>
					<?php foreach ( $form['fields'] as $field ) :
						if ( 'html' === $field['type'] ) {
							continue;
						}
						$value = $entry['entry_data'][ $field['id'] ] ?? '';
						$flat  = is_array( $value ) ? implode( ', ', $value ) : $value;
						?>
						<tr>
							<th style="width:220px;text-align:left;"><?php echo esc_html( $field['label'] ); ?></th>
							<td>
								<?php if ( 'file' === $field['type'] && $flat ) : ?>
									<a href="<?php echo esc_url( $flat ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( basename( $flat ) ); ?></a>
								<?php else : ?>
									<?php echo nl2br( esc_html( $flat ) ); ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php else : ?>
		<p class="petalforms-export-link">
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=petalforms_export_entries&form_id=' . $form_id ), 'petalforms_export_entries_' . $form_id ) ); ?>">
				<?php esc_html_e( 'Export CSV', 'petal-forms' ); ?>
			</a>
		</p>
		<?php
		$list_table = new PetalForms_Entries_List_Table( $form );
		$list_table->prepare_items();
		?>
		<form method="post">
			<?php $list_table->display(); ?>
		</form>
	<?php endif; ?>
</div>
