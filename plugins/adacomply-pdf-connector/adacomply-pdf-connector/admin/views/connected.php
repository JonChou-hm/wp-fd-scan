<?php
/**
 * View: connected. Links, counts, replaced PDFs, disconnect.
 *
 * Expects $adacomply_view from ADAComply_Admin_Page::render().
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

$adacomply_post_url = admin_url( 'admin-post.php' );
?>
<p><strong><?php esc_html_e( 'Connected.', 'adacomply-pdf-connector' ); ?></strong>
	<?php esc_html_e( 'Your ADAComply dashboard is collecting this site\'s PDFs. Choose and fix PDFs in the dashboard; fixed PDFs appear here at the same address.', 'adacomply-pdf-connector' ); ?></p>
<?php if ( '' !== $adacomply_view['dashboard_url'] ) : ?>
	<p><a class="button button-primary" href="<?php echo esc_url( $adacomply_view['dashboard_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open dashboard', 'adacomply-pdf-connector' ); ?></a></p>
<?php endif; ?>
<table class="form-table" role="presentation">
	<tr><th scope="row"><?php esc_html_e( 'Receive URL', 'adacomply-pdf-connector' ); ?></th><td><code><?php echo esc_html( $adacomply_view['receive_url'] ); ?></code></td></tr>
	<tr><th scope="row"><?php esc_html_e( 'PDFs in media library', 'adacomply-pdf-connector' ); ?></th><td><?php echo esc_html( number_format_i18n( $adacomply_view['pdf_count'] ) ); ?></td></tr>
	<tr><th scope="row"><?php esc_html_e( 'Replaced with fixed PDF', 'adacomply-pdf-connector' ); ?></th><td><?php echo esc_html( number_format_i18n( $adacomply_view['placed'] ) ); ?></td></tr>
	<tr><th scope="row"><?php esc_html_e( 'Restored to original', 'adacomply-pdf-connector' ); ?></th><td><?php echo esc_html( number_format_i18n( $adacomply_view['restored'] ) ); ?></td></tr>
</table>

<h2><?php esc_html_e( 'Replaced PDFs', 'adacomply-pdf-connector' ); ?></h2>
<?php if ( empty( $adacomply_view['rows'] ) ) : ?>
	<p><?php esc_html_e( 'No PDFs replaced yet.', 'adacomply-pdf-connector' ); ?></p>
<?php else : ?>
	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Title', 'adacomply-pdf-connector' ); ?></th>
			<th><?php esc_html_e( 'URL', 'adacomply-pdf-connector' ); ?></th>
			<th><?php esc_html_e( 'Placed', 'adacomply-pdf-connector' ); ?></th>
			<th><?php esc_html_e( 'Status', 'adacomply-pdf-connector' ); ?></th>
			<th><?php esc_html_e( 'Action', 'adacomply-pdf-connector' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $adacomply_view['rows'] as $adacomply_id ) : ?>
			<?php
			$adacomply_url    = (string) wp_get_attachment_url( $adacomply_id );
			$adacomply_status = (string) get_post_meta( $adacomply_id, ADAComply_File_Placer::META_STATUS, true );
			$adacomply_placed = (int) get_post_meta( $adacomply_id, ADAComply_File_Placer::META_PLACED_AT, true );
			$adacomply_backup = (string) get_post_meta( $adacomply_id, ADAComply_Backup_Store::META_KEY, true );
			?>
			<tr>
				<td><?php echo esc_html( get_the_title( $adacomply_id ) ); ?></td>
				<td><a href="<?php echo esc_url( $adacomply_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $adacomply_url ); ?></a></td>
				<td><?php echo esc_html( $adacomply_placed ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $adacomply_placed ) : '' ); ?></td>
				<td><?php echo esc_html( 'restored' === $adacomply_status ? __( 'Original restored', 'adacomply-pdf-connector' ) : __( 'Fixed PDF in place', 'adacomply-pdf-connector' ) ); ?></td>
				<td>
				<?php if ( 'placed' === $adacomply_status && '' !== $adacomply_backup ) : ?>
					<form method="post" action="<?php echo esc_url( $adacomply_post_url ); ?>" onsubmit="return window.confirm('<?php echo esc_js( __( 'Put the original PDF back? The fixed, accessible PDF will no longer be on your site.', 'adacomply-pdf-connector' ) ); ?>');">
						<input type="hidden" name="action" value="adacomply_restore" />
						<input type="hidden" name="attachment_id" value="<?php echo esc_attr( (string) $adacomply_id ); ?>" />
						<?php wp_nonce_field( 'adacomply_restore_' . $adacomply_id ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Restore original', 'adacomply-pdf-connector' ); ?></button>
					</form>
				<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>

<h2><?php esc_html_e( 'Disconnect', 'adacomply-pdf-connector' ); ?></h2>
<p><?php esc_html_e( 'Disconnect deletes the shared secret on this site. After that, every delivery from the dashboard fails its signature check (HTTP 401), so the dashboard stops putting PDFs here. Replaced PDFs and the backups of the originals stay.', 'adacomply-pdf-connector' ); ?></p>
<form method="post" action="<?php echo esc_url( $adacomply_post_url ); ?>">
	<input type="hidden" name="action" value="adacomply_disconnect" />
	<?php wp_nonce_field( 'adacomply_disconnect' ); ?>
	<?php submit_button( __( 'Disconnect', 'adacomply-pdf-connector' ), 'delete', 'submit', false ); ?>
</form>
