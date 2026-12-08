<?php
/**
 * View: not connected. API key form.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;
?>
<p><?php esc_html_e( 'Connect this site to your ADAComply dashboard. ADAComply then finds the PDFs in your media library, fixes them, and puts each fixed PDF back at the same web address, so no link breaks.', 'adacomply-pdf-connector' ); ?></p>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="adacomply_connect" />
	<?php wp_nonce_field( 'adacomply_connect' ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="adacomply_api_key"><?php esc_html_e( 'ADAComply API key', 'adacomply-pdf-connector' ); ?></label></th>
			<td>
				<input type="password" id="adacomply_api_key" name="adacomply_api_key" class="regular-text" autocomplete="off" required />
				<p class="description"><?php esc_html_e( 'Find it in your ADAComply dashboard. It is used once to connect and is not saved on this site.', 'adacomply-pdf-connector' ); ?></p>
			</td>
		</tr>
	</table>
	<?php submit_button( __( 'Connect', 'adacomply-pdf-connector' ) ); ?>
</form>
