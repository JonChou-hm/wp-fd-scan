<?php
/**
 * Site-wide settings: branding and default appearance.
 *
 * @package Turnquill
 */

declare( strict_types=1 );

namespace Turnquill;

defined( 'ABSPATH' ) || exit;

function register_settings(): void {
	register_setting(
		'turnquill',
		OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => __NAMESPACE__ . '\\sanitize_settings',
			'default'           => array(),
		)
	);
}

function add_settings_page(): void {
	add_submenu_page(
		'edit.php?post_type=' . POST_TYPE,
		__( 'Flipbook Settings', 'turnquill' ),
		__( 'Settings', 'turnquill' ),
		'manage_options',
		'turnquill-settings',
		__NAMESPACE__ . '\\settings_page'
	);
}

function settings_page(): void {
	$settings = get_site_settings();
	$logo     = $settings['brand_logo_id'] ? wp_get_attachment_image_url( $settings['brand_logo_id'], 'medium' ) : '';
	$themes   = array(
		'dark'  => __( 'Dark', 'turnquill' ),
		'light' => __( 'Light', 'turnquill' ),
		'auto'  => __( 'Match the visitor\'s device', 'turnquill' ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Flipbook Settings', 'turnquill' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'turnquill' ); ?>

			<h2><?php esc_html_e( 'Branding', 'turnquill' ); ?></h2>
			<p><?php esc_html_e( 'Shown in the title bar of every flipbook. Leave these empty for an unbranded reader.', 'turnquill' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="turnquill-brand-name"><?php esc_html_e( 'Brand name', 'turnquill' ); ?></label></th>
					<td><input id="turnquill-brand-name" type="text" class="regular-text" name="<?php echo esc_attr( OPTION ); ?>[brand_name]" value="<?php echo esc_attr( $settings['brand_name'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Logo', 'turnquill' ); ?></th>
					<td class="turnquill-logo">
						<input type="hidden" name="<?php echo esc_attr( OPTION ); ?>[brand_logo_id]" value="<?php echo esc_attr( (string) $settings['brand_logo_id'] ); ?>">
						<img src="<?php echo esc_url( (string) $logo ); ?>" alt="" <?php echo $logo ? '' : 'hidden'; ?>>
						<button type="button" class="button" data-turnquill-pick="logo"><?php esc_html_e( 'Choose logo', 'turnquill' ); ?></button>
						<button type="button" class="button-link" data-turnquill-clear="logo" <?php echo $logo ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'turnquill' ); ?></button>
						<p class="description"><?php esc_html_e( 'Replaces the brand name in the title bar. It is displayed 24 pixels tall.', 'turnquill' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="turnquill-brand-url"><?php esc_html_e( 'Brand link', 'turnquill' ); ?></label></th>
					<td><input id="turnquill-brand-url" type="url" class="regular-text code" name="<?php echo esc_attr( OPTION ); ?>[brand_url]" value="<?php echo esc_attr( $settings['brand_url'] ); ?>" placeholder="https://"></td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Default appearance', 'turnquill' ); ?></h2>
			<p><?php esc_html_e( 'Individual flipbooks can override any of these.', 'turnquill' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="turnquill-accent"><?php esc_html_e( 'Accent colour', 'turnquill' ); ?></label></th>
					<td><input id="turnquill-accent" type="text" class="code" style="width:7em" name="<?php echo esc_attr( OPTION ); ?>[accent]" value="<?php echo esc_attr( $settings['accent'] ); ?>" placeholder="#1d4ed8" pattern="#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})"></td>
				</tr>
				<tr>
					<th scope="row"><label for="turnquill-theme"><?php esc_html_e( 'Theme', 'turnquill' ); ?></label></th>
					<td>
						<select id="turnquill-theme" name="<?php echo esc_attr( OPTION ); ?>[theme]">
							<?php foreach ( $themes as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['theme'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="turnquill-height"><?php esc_html_e( 'Height', 'turnquill' ); ?></label></th>
					<td>
						<input id="turnquill-height" type="text" class="code" style="width:7em" name="<?php echo esc_attr( OPTION ); ?>[height]" value="<?php echo esc_attr( $settings['height'] ); ?>" placeholder="78vh">
						<p class="description"><?php esc_html_e( 'For example 640px or 80vh.', 'turnquill' ); ?></p>
					</td>
				</tr>
			</table>
			<h2><?php esc_html_e( 'Privacy', 'turnquill' ); ?></h2>
			<p>
				<label><input type="checkbox" name="<?php echo esc_attr( OPTION ); ?>[count_views]" value="1" <?php checked( $settings['count_views'] ); ?>> <?php esc_html_e( 'Count flipbook views', 'turnquill' ); ?></label>
			</p>
			<p class="description"><?php esc_html_e( 'When enabled, a salted hash of the visitor’s IP address and browser information is used for up to 30 minutes to avoid counting repeat opens.', 'turnquill' ); ?></p>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
