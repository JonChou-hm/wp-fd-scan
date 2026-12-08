<?php
/**
 * Global settings page for timeline blocks.
 *
 * @package EvaficyRoadmapTimeline
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'evrt_add_settings_page' );
add_action( 'admin_init', 'evrt_register_settings' );

/**
 * Returns the default global settings.
 *
 * @return array<string,mixed>
 */
function evrt_get_default_settings() {
	return array(
		'layout'           => 'horizontal',
		'designStyle'      => 'default',
		'showArrows'       => true,
		'viewportHeight'   => 480,
		'verticalMaxWidth' => 720,
	);
}

/**
 * Returns the saved global settings merged with the defaults.
 *
 * @return array<string,mixed>
 */
function evrt_get_settings() {
	$saved = get_option( 'evrt_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), evrt_get_default_settings() );
}

/**
 * Adds the Settings submenu under Timeline Items.
 *
 * @return void
 */
function evrt_add_settings_page() {
	add_submenu_page(
		'evrt-general',
		__( 'Timeline Settings', 'evaficy-roadmap-timeline' ),
		__( 'Settings', 'evaficy-roadmap-timeline' ),
		'manage_options',
		'evrt-settings',
		'evrt_render_settings_page'
	);
}

/**
 * Registers the settings option.
 *
 * @return void
 */
function evrt_register_settings() {
	register_setting(
		'evrt_settings_group',
		'evrt_settings',
		array(
			'type'              => 'object',
			'default'           => evrt_get_default_settings(),
			'sanitize_callback' => 'evrt_sanitize_settings',
		)
	);
}

/**
 * Sanitizes the submitted settings.
 *
 * @param mixed $input Raw input.
 * @return array<string,mixed>
 */
function evrt_sanitize_settings( $input ) {
	$input    = is_array( $input ) ? $input : array();
	$defaults = evrt_get_default_settings();

	$layout = isset( $input['layout'] ) ? sanitize_key( $input['layout'] ) : '';
	$style  = isset( $input['designStyle'] ) ? sanitize_key( $input['designStyle'] ) : '';
	$height = isset( $input['viewportHeight'] ) ? (int) $input['viewportHeight'] : $defaults['viewportHeight'];
	$max_w  = isset( $input['verticalMaxWidth'] ) ? (int) $input['verticalMaxWidth'] : $defaults['verticalMaxWidth'];

	return array(
		'layout'           => in_array( $layout, array( 'horizontal', 'vertical', 'roadmap' ), true ) ? $layout : $defaults['layout'],
		'designStyle'      => in_array( $style, array( 'default', 'minimal', 'dark' ), true ) ? $style : $defaults['designStyle'],
		'showArrows'       => ! empty( $input['showArrows'] ),
		'viewportHeight'   => max( 200, min( 1200, $height ) ),
		'verticalMaxWidth' => max( 0, min( 1200, $max_w ) ),
	);
}
/**
 * Renders the settings page.
 *
 * @return void
 */
function evrt_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$settings = evrt_get_settings();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Timeline Settings', 'evaficy-roadmap-timeline' ); ?></h1>
		<p><?php esc_html_e( 'These defaults are used by timeline blocks when no value is stored for an option.', 'evaficy-roadmap-timeline' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'evrt_settings_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="evrt-layout"><?php esc_html_e( 'Default layout', 'evaficy-roadmap-timeline' ); ?></label></th>
					<td>
						<select id="evrt-layout" name="evrt_settings[layout]">
							<option value="horizontal" <?php selected( $settings['layout'], 'horizontal' ); ?>><?php esc_html_e( 'Horizontal', 'evaficy-roadmap-timeline' ); ?></option>
							<option value="vertical" <?php selected( $settings['layout'], 'vertical' ); ?>><?php esc_html_e( 'Vertical', 'evaficy-roadmap-timeline' ); ?></option>
							<option value="roadmap" <?php selected( $settings['layout'], 'roadmap' ); ?>><?php esc_html_e( 'Roadmap', 'evaficy-roadmap-timeline' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="evrt-design-style"><?php esc_html_e( 'Default style', 'evaficy-roadmap-timeline' ); ?></label></th>
					<td>
						<select id="evrt-design-style" name="evrt_settings[designStyle]">
							<option value="default" <?php selected( $settings['designStyle'], 'default' ); ?>><?php esc_html_e( 'Default', 'evaficy-roadmap-timeline' ); ?></option>
							<option value="minimal" <?php selected( $settings['designStyle'], 'minimal' ); ?>><?php esc_html_e( 'Minimal', 'evaficy-roadmap-timeline' ); ?></option>
							<option value="dark" <?php selected( $settings['designStyle'], 'dark' ); ?>><?php esc_html_e( 'Dark', 'evaficy-roadmap-timeline' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Navigation arrows', 'evaficy-roadmap-timeline' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="evrt_settings[showArrows]" value="1" <?php checked( $settings['showArrows'] ); ?>>
							<?php esc_html_e( 'Show previous and next arrows in horizontal layout', 'evaficy-roadmap-timeline' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="evrt-viewport-height"><?php esc_html_e( 'Viewport height (px)', 'evaficy-roadmap-timeline' ); ?></label></th>
					<td>
						<input type="number" id="evrt-viewport-height" name="evrt_settings[viewportHeight]" value="<?php echo esc_attr( $settings['viewportHeight'] ); ?>" min="200" max="1200" step="1" class="small-text">
						<p class="description"><?php esc_html_e( 'Between 200 and 1200.', 'evaficy-roadmap-timeline' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="evrt-vertical-max-width"><?php esc_html_e( 'Vertical max width (px)', 'evaficy-roadmap-timeline' ); ?></label></th>
					<td>
						<input type="number" id="evrt-vertical-max-width" name="evrt_settings[verticalMaxWidth]" value="<?php echo esc_attr( $settings['verticalMaxWidth'] ); ?>" min="0" max="1200" step="1" class="small-text">
						<p class="description"><?php esc_html_e( 'Between 0 and 1200. Use 0 for no limit.', 'evaficy-roadmap-timeline' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}


