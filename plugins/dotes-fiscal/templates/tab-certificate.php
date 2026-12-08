<?php
/**
 * Certificate tab: current certificate, upload, password and private folder.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dotes_fiscal_status   = Dotes_Fiscal_Certificate::status();
$dotes_fiscal_state    = $dotes_fiscal_status['state'];
$dotes_fiscal_constant = Dotes_Fiscal_Certificate::password_from_constant();
$dotes_fiscal_check    = Dotes_Fiscal_Vault::last_check();
$dotes_fiscal_states   = array(
	'valid'           => array( 'is-ok', __( 'Valid', 'dotes-fiscal' ) ),
	'expired'         => array( 'is-bad', __( 'Expired', 'dotes-fiscal' ) ),
	'password_needed' => array( 'is-bad', __( 'Password needed', 'dotes-fiscal' ) ),
	'missing_file'    => array( 'is-bad', __( 'File missing', 'dotes-fiscal' ) ),
);

if ( 'none' !== $dotes_fiscal_state ) :
	Dotes_Fiscal_Admin_Page::open_section( __( 'Current certificate', 'dotes-fiscal' ), 'dashicons-id-alt' );
	$dotes_fiscal_badge = $dotes_fiscal_states[ $dotes_fiscal_state ];
	if ( 'valid' === $dotes_fiscal_state && (int) $dotes_fiscal_status['days_left'] <= 30 ) {
		$dotes_fiscal_badge = array( 'is-warn', __( 'Expiring soon', 'dotes-fiscal' ) );
	}
	?>
	<table class="form-table dotes-fiscal-cert" role="presentation">
		<tr><th scope="row"><?php esc_html_e( 'Status', 'dotes-fiscal' ); ?></th><td><span class="dotes-fiscal-pill <?php echo esc_attr( $dotes_fiscal_badge[0] ); ?>"><?php echo esc_html( $dotes_fiscal_badge[1] ); ?></span></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Holder', 'dotes-fiscal' ); ?></th><td><?php echo esc_html( $dotes_fiscal_status['holder'] ); ?></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'CNPJ', 'dotes-fiscal' ); ?></th><td><?php echo esc_html( '' !== $dotes_fiscal_status['cnpj'] ? dotes_fiscal_format_cnpj( $dotes_fiscal_status['cnpj'] ) : __( 'Not found in the certificate', 'dotes-fiscal' ) ); ?></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Valid until', 'dotes-fiscal' ); ?></th><td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $dotes_fiscal_status['valid_to'] ) ); ?></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Days left', 'dotes-fiscal' ); ?></th><td><strong><?php echo esc_html( number_format_i18n( (int) $dotes_fiscal_status['days_left'] ) ); ?></strong></td></tr>
		<?php if ( ! empty( $dotes_fiscal_status['issuer'] ) ) : ?>
			<tr><th scope="row"><?php esc_html_e( 'Issued by', 'dotes-fiscal' ); ?></th><td><?php echo esc_html( $dotes_fiscal_status['issuer'] ); ?></td></tr>
		<?php endif; ?>
		<tr><th scope="row"><?php esc_html_e( 'Password', 'dotes-fiscal' ); ?></th><td>
			<?php
			if ( $dotes_fiscal_constant ) {
				esc_html_e( 'From the DOTES_NFE_CERT_SENHA constant in wp-config.php.', 'dotes-fiscal' );
			} elseif ( 'password_needed' === $dotes_fiscal_state ) {
				esc_html_e( 'Has to be typed again: the security keys (salts) of wp-config.php changed, so the stored password no longer opens.', 'dotes-fiscal' );
			} else {
				esc_html_e( 'Stored encrypted with the security keys of your site.', 'dotes-fiscal' );
			}
			?>
		</td></tr>
	</table>
	<?php // Only when the stored password no longer opens (salts changed, for example); to change it, upload the file again.
	if ( ! $dotes_fiscal_constant && 'password_needed' === $dotes_fiscal_state ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="dotes-fiscal-section__body dotes-fiscal-inline-form" autocomplete="off">
			<input type="hidden" name="action" value="dotes_fiscal_certificate_password">
			<?php wp_nonce_field( 'dotes_fiscal_certificate_password' ); ?>
			<label for="dotes-fiscal-new-password"><?php esc_html_e( 'Type the password again', 'dotes-fiscal' ); ?></label>
			<input type="password" id="dotes-fiscal-new-password" name="dotes_fiscal_password" autocomplete="new-password" required>
			<button type="submit" class="button"><?php esc_html_e( 'Save password', 'dotes-fiscal' ); ?></button>
		</form>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="dotes-fiscal-section__body" data-confirm="<?php esc_attr_e( 'Remove the certificate and its password from this site?', 'dotes-fiscal' ); ?>">
		<input type="hidden" name="action" value="dotes_fiscal_certificate_remove">
		<?php wp_nonce_field( 'dotes_fiscal_certificate_remove' ); ?>
		<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remove the certificate', 'dotes-fiscal' ); ?></button>
	</form>
	<?php
	Dotes_Fiscal_Admin_Page::close_section();
endif;

Dotes_Fiscal_Admin_Page::open_section(
	'none' === $dotes_fiscal_state ? __( 'Upload the A1 certificate', 'dotes-fiscal' ) : __( 'Upload a new certificate', 'dotes-fiscal' ),
	'dashicons-upload',
	__( 'The .pfx or .p12 file of your e-CNPJ A1 certificate. It is read right away on this server (nothing is sent anywhere) and stored with a random name in a private folder. A new upload replaces the previous file.', 'dotes-fiscal' )
);
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" autocomplete="off">
	<input type="hidden" name="action" value="dotes_fiscal_certificate_upload">
	<?php wp_nonce_field( 'dotes_fiscal_certificate_upload' ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="dotes-fiscal-pfx"><?php esc_html_e( 'Certificate file', 'dotes-fiscal' ); ?></label></th>
			<td><input type="file" id="dotes-fiscal-pfx" name="dotes_fiscal_pfx" accept=".pfx,.p12,application/x-pkcs12" required></td>
		</tr>
		<tr>
			<th scope="row"><label for="dotes-fiscal-password"><?php esc_html_e( 'Password', 'dotes-fiscal' ); ?></label></th>
			<td>
				<?php if ( $dotes_fiscal_constant ) : ?>
					<p><?php esc_html_e( 'The password comes from the DOTES_NFE_CERT_SENHA constant in wp-config.php.', 'dotes-fiscal' ); ?></p>
				<?php else : ?>
					<input type="password" class="regular-text" id="dotes-fiscal-password" name="dotes_fiscal_password" autocomplete="new-password">
					<p class="description"><?php esc_html_e( 'Stored encrypted with the security keys of your site. To keep it out of the database, define DOTES_NFE_CERT_SENHA in wp-config.php instead.', 'dotes-fiscal' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
	</table>
	<p class="dotes-fiscal-section__body"><button type="submit" class="button button-primary"><?php esc_html_e( 'Upload and check', 'dotes-fiscal' ); ?></button></p>
</form>
<?php
Dotes_Fiscal_Admin_Page::close_section();

Dotes_Fiscal_Admin_Page::open_section( __( 'Private folder', 'dotes-fiscal' ), 'dashicons-lock', '', 'dotes-fiscal-folder' );
?>
<div class="dotes-fiscal-section__body">
	<p><?php esc_html_e( 'Folder:', 'dotes-fiscal' ); ?> <code><?php echo esc_html( Dotes_Fiscal_Vault::dir() ); ?></code>
		<?php echo Dotes_Fiscal_Vault::is_custom() ? esc_html__( '(set with DOTES_FISCAL_DIR)', 'dotes-fiscal' ) : ''; ?></p>
	<?php if ( '' === Dotes_Fiscal_Vault::public_url() ) : ?>
		<p class="dotes-fiscal-ok"><?php esc_html_e( 'The folder is outside the public folder of the site: the best place.', 'dotes-fiscal' ); ?></p>
	<?php elseif ( $dotes_fiscal_check && 'exposed' === $dotes_fiscal_check['status'] ) : ?>
		<div class="notice notice-error inline">
			<p><strong><?php esc_html_e( 'Files of this folder can be downloaded from the web.', 'dotes-fiscal' ); ?></strong> <?php esc_html_e( 'Your server ignores .htaccess (Nginx does, for example). Do one of these, then check again:', 'dotes-fiscal' ); ?></p>
			<ol>
				<li><?php esc_html_e( 'Best: move the folder outside the public folder. Add to wp-config.php, with a path of your server above the site folder, and upload the certificate again:', 'dotes-fiscal' ); ?><br><code>define( 'DOTES_FISCAL_DIR', '<?php echo esc_html( dirname( untrailingslashit( wp_normalize_path( ABSPATH ) ) ) ); ?>/dotes-fiscal-privado' );</code></li>
				<li><?php esc_html_e( 'Or, on Nginx, add this rule to the server block of the site and reload Nginx:', 'dotes-fiscal' ); ?><br><code><?php echo esc_html( Dotes_Fiscal_Vault::nginx_rule() ); ?></code></li>
			</ol>
		</div>
	<?php elseif ( $dotes_fiscal_check && 'protected' === $dotes_fiscal_check['status'] ) : ?>
		<p class="dotes-fiscal-ok"><?php esc_html_e( 'Protected: the server refuses downloads from the folder.', 'dotes-fiscal' ); ?></p>
		<p class="description"><?php esc_html_e( 'Even safer: define DOTES_FISCAL_DIR in wp-config.php with a folder outside the public folder of the site.', 'dotes-fiscal' ); ?></p>
	<?php elseif ( $dotes_fiscal_check && 'unknown' === $dotes_fiscal_check['status'] ) : ?>
		<p><?php esc_html_e( 'The site did not answer the check (some hosts block requests of the site to itself).', 'dotes-fiscal' ); ?></p>
	<?php else : ?>
		<p><?php esc_html_e( 'Not checked yet. The check asks your own site for a test file of the folder: if it is served, the folder is not protected.', 'dotes-fiscal' ); ?></p>
	<?php endif; ?>
	<?php if ( $dotes_fiscal_check && ! empty( $dotes_fiscal_check['checked'] ) ) : ?>
		<p class="description">
			<?php
			/* translators: %s: date and time. */
			echo esc_html( sprintf( __( 'Last check: %s.', 'dotes-fiscal' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $dotes_fiscal_check['checked'] ) ) );
			?>
		</p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="dotes_fiscal_vault_check">
		<?php wp_nonce_field( 'dotes_fiscal_vault_check' ); ?>
		<button type="submit" class="button"><?php esc_html_e( 'Check the folder', 'dotes-fiscal' ); ?></button>
	</form>
</div>
<?php
Dotes_Fiscal_Admin_Page::close_section();
