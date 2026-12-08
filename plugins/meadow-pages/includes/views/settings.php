<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$maintenance_enabled = (bool) get_option( 'meadowpages_maintenance_enabled' );
$maintenance_page_id = (int) get_option( 'meadowpages_maintenance_page_id' );
?>
<div class="wrap meadowpages-wrap">
	<h1><?php esc_html_e( 'Meadow Pages Settings', 'meadow-pages' ); ?></h1>

	<?php if ( isset( $_GET['saved'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'meadow-pages' ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! defined( 'PETALFORMS_VERSION' ) ) : ?>
		<div class="notice notice-info" style="padding:10px 12px; margin:15px 0;">
			<p style="margin:0;"><?php
				printf(
					wp_kses(
						/* translators: %s: URL to the Petal Forms plugin listing on WordPress.org */
						__( 'Need a contact form too? <a href="%s" target="_blank" rel="noopener noreferrer">Petal Forms</a> is a free WordPress plugin by the same developer &mdash; no caps on fields or entries.', 'meadow-pages' ),
						array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) )
					),
					esc_url( 'https://wordpress.org/plugins/petal-forms/' )
				);
			?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'meadowpages_save_settings' ); ?>
		<input type="hidden" name="action" value="meadowpages_save_settings">

		<h2><?php esc_html_e( 'Coming Soon / Maintenance Mode', 'meadow-pages' ); ?></h2>
		<p class="description"><?php esc_html_e( 'When enabled, every visitor (other than logged-in editors) sees the page you choose below instead of your site — useful while you build, or for planned downtime.', 'meadow-pages' ); ?></p>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable', 'meadow-pages' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="maintenance_enabled" value="1" <?php checked( $maintenance_enabled ); ?>>
						<?php esc_html_e( 'Show a Coming Soon / Maintenance page to visitors', 'meadow-pages' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="maintenance_page_id"><?php esc_html_e( 'Page to show', 'meadow-pages' ); ?></label></th>
				<td>
					<select name="maintenance_page_id" id="maintenance_page_id">
						<option value=""><?php esc_html_e( '— Select a page —', 'meadow-pages' ); ?></option>
						<?php foreach ( $pages as $p ) : ?>
							<option value="<?php echo (int) $p->ID; ?>" <?php selected( $maintenance_page_id, $p->ID ); ?>>
								<?php echo esc_html( $p->post_title ?: __( 'Untitled Page', 'meadow-pages' ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php if ( empty( $pages ) ) : ?>
						<p class="description"><?php esc_html_e( 'Create a page first, then come back here to select it.', 'meadow-pages' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save Settings', 'meadow-pages' ) ); ?>
	</form>

	<?php
	$pro_fs = function_exists( 'meadowpages_fs' ) ? meadowpages_fs() : null;
	if ( $pro_fs && ! $pro_fs->is_paying() ) :
		?>
		<div class="card" style="max-width:640px; margin-top:20px;">
			<h2 style="margin-top:0;"><?php esc_html_e( 'Meadow Pages Pro', 'meadow-pages' ); ?></h2>
			<p><?php esc_html_e( 'Everything on this screen and in the builder stays free, with no caps. Pro is an optional $19/year add-on for:', 'meadow-pages' ); ?></p>
			<ul style="list-style:disc; margin-left:20px;">
				<li><?php esc_html_e( 'Mailchimp sync for captured emails', 'meadow-pages' ); ?></li>
				<li><?php esc_html_e( 'A/B split testing of a page', 'meadow-pages' ); ?></li>
				<li><?php esc_html_e( 'Custom code in the page header and footer', 'meadow-pages' ); ?></li>
				<li><?php esc_html_e( 'A redirect after signup, and a webhook for each new subscriber', 'meadow-pages' ); ?></li>
				<li><?php esc_html_e( 'Write with AI: draft the copy for a section from a short description, using the AI provider connected in WordPress 7.0 or later', 'meadow-pages' ); ?></li>
			</ul>
			<p>
				<a class="button" href="<?php echo esc_url( $pro_fs->get_upgrade_url() ); ?>"><?php esc_html_e( 'See Pro plans', 'meadow-pages' ); ?></a>
				<span class="description" style="margin-left:8px;"><?php esc_html_e( '7-day free trial available.', 'meadow-pages' ); ?></span>
			</p>
		</div>
	<?php endif; ?>
</div>
