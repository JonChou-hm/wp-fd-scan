<?php
/**
 * Admin Settings View
 *
 * @package LinkChimp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$max_links = get_option( 'linkchimp_max_links_per_post', 3 );
$new_tab   = get_option( 'linkchimp_open_new_tab', 1 );
$default_rel = get_option( 'linkchimp_default_rel', 'dofollow' );
?>

<div class="wrap linkchimp-wrap">
	<div class="linkchimp-header">
		<h1><?php echo esc_html__( 'LinkChimp Settings', 'linkchimp' ); ?></h1>
		<p class="description"><?php echo esc_html__( 'Configure global rules for internal link building.', 'linkchimp' ); ?></p>
	</div>

	<?php if ( isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'] ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Settings saved successfully!', 'linkchimp' ); ?></p></div>
	<?php endif; ?>

	<div class="linkchimp-card linkchimp-settings-card">
		<form method="post" action="options.php">
			<?php
			settings_fields( 'linkchimp_settings_group' );
			do_settings_sections( 'linkchimp_settings_group' );
			?>
			<table class="form-table">
				<tr>
					<th scope="row">
						<label for="linkchimp_max_links_per_post"><?php echo esc_html__( 'Max Links Per Post', 'linkchimp' ); ?></label>
					</th>
					<td>
						<input type="number" id="linkchimp_max_links_per_post" name="linkchimp_max_links_per_post" value="<?php echo esc_attr( $max_links ); ?>" min="1" max="20" class="regular-text" />
						<p class="description"><?php echo esc_html__( 'Maximum number of auto internal links allowed per single post.', 'linkchimp' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="linkchimp_default_rel"><?php echo esc_html__( 'Default Rel Attribute', 'linkchimp' ); ?></label>
					</th>
					<td>
						<select id="linkchimp_default_rel" name="linkchimp_default_rel" class="regular-text">
							<option value="dofollow" <?php selected( $default_rel, 'dofollow' ); ?>><?php echo esc_html__( 'dofollow', 'linkchimp' ); ?></option>
							<option value="nofollow" <?php selected( $default_rel, 'nofollow' ); ?>><?php echo esc_html__( 'nofollow', 'linkchimp' ); ?></option>
							<option value="sponsored" <?php selected( $default_rel, 'sponsored' ); ?>><?php echo esc_html__( 'sponsored', 'linkchimp' ); ?></option>
						</select>
						<p class="description"><?php echo esc_html__( 'Default rel attribute for links.', 'linkchimp' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="linkchimp_open_new_tab"><?php echo esc_html__( 'Open Links in New Tab', 'linkchimp' ); ?></label>
					</th>
					<td>
						<label>
							<input type="checkbox" id="linkchimp_open_new_tab" name="linkchimp_open_new_tab" value="1" <?php checked( $new_tab, 1 ); ?> />
							<?php echo esc_html__( 'Open all auto internal links in a new browser tab (target="_blank").', 'linkchimp' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<?php submit_button( esc_html__( 'Save Settings', 'linkchimp' ) ); ?>
		</form>
	</div>
</div>