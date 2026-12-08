<?php
/**
 * Settings page for TalkToHim Fast Chat.
 *
 * @package TalkToHimFastChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitize checkbox values.
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function wsnm277_sanitize_checkbox( $value ) {
	return ! empty( $value ) ? '1' : '0';
}

/**
 * Sanitize widget position.
 *
 * @param string $value Submitted value.
 * @return string
 */
function wsnm277_sanitize_widget_position( $value ) {
	$value = sanitize_key( $value );
	return in_array( $value, array( 'left', 'right' ), true ) ? $value : 'right';
}

/**
 * Sanitize widget display mode.
 *
 * @param string $value Submitted value.
 * @return string
 */
function wsnm277_sanitize_widget_display_mode( $value ) {
	$value = sanitize_key( $value );
	return in_array( $value, array( 'icon_text', 'icon_only' ), true ) ? $value : 'icon_text';
}

/**
 * Sanitize a phone number field.
 *
 * @param string $value Submitted value.
 * @return string
 */
function wsnm277_sanitize_phone_number( $value ) {
	return preg_replace( '/\D+/', '', sanitize_text_field( $value ) );
}

/**
 * Sanitize a hex color value.
 *
 * @param string $value Submitted value.
 * @return string
 */
function wsnm277_sanitize_hex_color( $value ) {
	$value = sanitize_text_field( $value );
	$color = sanitize_hex_color( $value );

	return $color ? $color : '#25D366';
}

/**
 * Register plugin settings.
 */
function wsnm277_register_settings() {
	register_setting(
		'wsnm277_settings_group',
		'wsnm277_default_prefix',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '1',
		)
	);

	register_setting(
		'wsnm277_settings_group',
		'wsnm277_default_message',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_textarea_field',
			'default'           => '',
		)
	);

	register_setting(
		'wsnm277_settings_group',
		'wsnm277_widget_enabled',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'wsnm277_sanitize_checkbox',
			'default'           => '0',
		)
	);

	register_setting(
		'wsnm277_settings_group',
		'wsnm277_widget_prefix',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '1',
		)
	);

	register_setting(
		'wsnm277_settings_group',
		'wsnm277_widget_phone',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'wsnm277_sanitize_phone_number',
			'default'           => '',
		)
	);

	register_setting(
		'wsnm277_settings_group',
		'wsnm277_widget_message',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_textarea_field',
			'default'           => '',
		)
	);

	register_setting(
		'wsnm277_settings_group',
		'wsnm277_widget_label',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => 'Chat on WhatsApp',
		)
	);

	register_setting(
		'wsnm277_settings_group',
		'wsnm277_widget_position',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'wsnm277_sanitize_widget_position',
			'default'           => 'right',
		)
	);

	register_setting(
		'wsnm277_settings_group',
		'wsnm277_widget_display_mode',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'wsnm277_sanitize_widget_display_mode',
			'default'           => 'icon_text',
		)
	);

	register_setting(
		'wsnm277_settings_group',
		'wsnm277_widget_color',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'wsnm277_sanitize_hex_color',
			'default'           => '#25D366',
		)
	);

	register_setting(
		'wsnm277_settings_group',
		'wsnm277_widget_show_mobile',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'wsnm277_sanitize_checkbox',
			'default'           => '1',
		)
	);

	register_setting(
		'wsnm277_settings_group',
		'wsnm277_widget_show_desktop',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'wsnm277_sanitize_checkbox',
			'default'           => '1',
		)
	);
}
add_action( 'admin_init', 'wsnm277_register_settings' );

/**
 * Renders the settings page.
 */
function wsnm277_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'talktohim-fast-chat' ) );
	}

	$country_list        = wsnm277_get_country_list();
	$default_prefix      = get_option( 'wsnm277_default_prefix', '1' );
	$default_message     = get_option( 'wsnm277_default_message', '' );
	?>
	<div class="wsnm277-wrap wsnm277-admin-unified wsnm277-settings-page">
		<div class="wsnm277-header">
			<div class="wsnm277-header__text">
				<h1 class="wsnm277-title"><span class="wsnm277-title-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M6 4C4.89543 4 4 4.89543 4 6V14C4 15.1046 4.89543 16 6 16H8V20L13 16H18C19.1046 16 20 15.1046 20 14V6C20 4.89543 19.1046 4 18 4H6Z" fill="#2563eb"/></svg></span><?php esc_html_e( 'Quick Chat Settings', 'talktohim-fast-chat' ); ?></h1>
				<p><?php esc_html_e( 'Configure the default behaviour of the admin tool and shortcode.', 'talktohim-fast-chat' ); ?></p>
			</div>
		</div>

		<div class="wsnm277-layout wsnm277-layout--single">
			<div class="wsnm277-card">
				<form method="post" action="options.php">
					<?php settings_fields( 'wsnm277_settings_group' ); ?>

					<h2 class="wsnm277-card__title"><?php esc_html_e( 'Send Message Defaults', 'talktohim-fast-chat' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">
								<label for="wsnm277_default_prefix"><?php esc_html_e( 'Default Country Prefix', 'talktohim-fast-chat' ); ?></label>
							</th>
							<td>
								<select name="wsnm277_default_prefix" id="wsnm277_default_prefix" class="wsnm277-select">
									<?php foreach ( $country_list as $code => $label ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $default_prefix, $code ); ?>>
											<?php echo esc_html( $label ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'This prefix will be pre-selected both in the admin tool and in the shortcode.', 'talktohim-fast-chat' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="wsnm277_default_message"><?php esc_html_e( 'Default Pre-filled Message', 'talktohim-fast-chat' ); ?></label>
							</th>
							<td>
								<textarea
									name="wsnm277_default_message"
									id="wsnm277_default_message"
									class="wsnm277-textarea large-text"
									rows="4"
									placeholder="<?php esc_attr_e( 'Hi! I found your number on…', 'talktohim-fast-chat' ); ?>"
								><?php echo esc_textarea( $default_message ); ?></textarea>
								<p class="description"><?php esc_html_e( 'This text will be pre-filled in the message field each time the tool is opened. Users can edit or delete it before sending.', 'talktohim-fast-chat' ); ?></p>
							</td>
						</tr>
					</table>

					<?php submit_button( esc_html__( 'Save Settings', 'talktohim-fast-chat' ) ); ?>
				</form>
			</div>
		</div>
	</div>
	<?php
}
