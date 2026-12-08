<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap petalforms-wrap">
	<h1><?php esc_html_e( 'Petal Forms Settings', 'petal-forms' ); ?></h1>

	<?php if ( isset( $_GET['saved'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'petal-forms' ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! defined( 'MEADOWPAGES_VERSION' ) ) : ?>
		<div class="notice notice-info" style="padding:10px 12px; margin:15px 0;">
			<p style="margin:0;"><?php
				printf(
					wp_kses(
						/* translators: %s: URL to the Meadow Pages plugin listing on WordPress.org */
						__( 'Also building a landing page? <a href="%s" target="_blank" rel="noopener noreferrer">Meadow Pages</a> is a free WordPress plugin by the same developer &mdash; unlimited pages, no theme conflicts.', 'petal-forms' ),
						array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) )
					),
					esc_url( 'https://wordpress.org/plugins/meadow-pages/' )
				);
			?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="petalforms_save_settings">
		<?php wp_nonce_field( 'petalforms_save_settings' ); ?>

		<table class="form-table">
			<tr>
				<th scope="row"><label for="default_from_name"><?php esc_html_e( 'Default "From" Name', 'petal-forms' ); ?></label></th>
				<td><input type="text" id="default_from_name" name="default_from_name" class="regular-text" value="<?php echo esc_attr( $options['default_from_name'] ?? '' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="default_from_email"><?php esc_html_e( 'Default "From" Email', 'petal-forms' ); ?></label></th>
				<td><input type="email" id="default_from_email" name="default_from_email" class="regular-text" value="<?php echo esc_attr( $options['default_from_email'] ?? '' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row" colspan="2"><h2><?php esc_html_e( 'reCAPTCHA (optional)', 'petal-forms' ); ?></h2></th>
			</tr>
			<tr>
				<th scope="row"><label for="recaptcha_site_key"><?php esc_html_e( 'Site Key', 'petal-forms' ); ?></label></th>
				<td><input type="text" id="recaptcha_site_key" name="recaptcha_site_key" class="regular-text" value="<?php echo esc_attr( $options['recaptcha_site_key'] ?? '' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="recaptcha_secret_key"><?php esc_html_e( 'Secret Key', 'petal-forms' ); ?></label></th>
				<td><input type="text" id="recaptcha_secret_key" name="recaptcha_secret_key" class="regular-text" value="<?php echo esc_attr( $options['recaptcha_secret_key'] ?? '' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'On Uninstall', 'petal-forms' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $options['delete_data_on_uninstall'] ) ); ?>>
						<?php esc_html_e( 'Delete all forms and entries when this plugin is deleted', 'petal-forms' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save Settings', 'petal-forms' ) ); ?>
	</form>

	<?php
	$pro_fs = function_exists( 'petalforms_fs' ) ? petalforms_fs() : null;
	if ( $pro_fs && ! $pro_fs->is_paying() ) :
		?>
		<div class="card" style="max-width:640px; margin-top:20px;">
			<h2 style="margin-top:0;"><?php esc_html_e( 'Petal Forms Pro', 'petal-forms' ); ?></h2>
			<p><?php esc_html_e( 'Everything on this screen and in the builder stays free, with no caps. Pro is an optional $19/year add-on for three things:', 'petal-forms' ); ?></p>
			<ul style="list-style:disc; margin-left:20px;">
				<li><?php esc_html_e( 'Stripe payments on your forms', 'petal-forms' ); ?></li>
				<li><?php esc_html_e( 'Mailchimp sync for new entries', 'petal-forms' ); ?></li>
				<li><?php esc_html_e( 'Build with AI: describe a form in a sentence and get a starting set of fields, using the AI provider connected in WordPress 7.0 or later (only your description is sent, never entries)', 'petal-forms' ); ?></li>
			</ul>
			<p>
				<a class="button" href="<?php echo esc_url( $pro_fs->get_upgrade_url() ); ?>"><?php esc_html_e( 'See Pro plans', 'petal-forms' ); ?></a>
				<span class="description" style="margin-left:8px;"><?php esc_html_e( '7-day free trial available.', 'petal-forms' ); ?></span>
			</p>
		</div>
	<?php endif; ?>
</div>
