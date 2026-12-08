<?php
/**
 * Free settings: one contact, a preview and no external calls on save.
 *
 * @package SSF_Chat_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Add the native WordPress Settings page. */
function ssfcc_admin_menu() {
	add_options_page( __( 'SSF Chat Connect', 'ssf-chat-connect' ), __( 'SSF Chat Connect', 'ssf-chat-connect' ), 'manage_options', 'ssf-chat-connect', 'ssfcc_settings_page' );
}
add_action( 'admin_menu', 'ssfcc_admin_menu' );

/** Register option sanitisation and Settings API nonce/capability handling. */
function ssfcc_register_settings() {
	register_setting(
		'ssfcc_options',
		'ssfcc_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'ssfcc_validate_settings',
			'default'           => ssfcc_defaults(),
			'show_in_rest'      => false,
		)
	);
}
add_action( 'admin_init', 'ssfcc_register_settings' );

/**
 * Validate a Settings API submission, without changing any other plugin.
 *
 * @param mixed $input Submitted option.
 * @return array
 */
function ssfcc_validate_settings( $input ) {
	$result = ssfcc_sanitize_settings( $input );
	if ( is_array( $input ) && ! empty( $input['phone'] ) && '' === $result['phone'] ) {
		add_settings_error( 'ssfcc_settings', 'ssfcc_phone_invalid', __( 'Enter a valid international WhatsApp number: country code and 7–15 digits, without an initial zero. The button remains disabled until a valid number is saved.', 'ssf-chat-connect' ) );
	} elseif ( is_array( $input ) && ! empty( $input['enabled'] ) && '' === $result['phone'] ) {
		add_settings_error( 'ssfcc_settings', 'ssfcc_phone_missing', __( 'Add your WhatsApp number before enabling the contact button.', 'ssf-chat-connect' ) );
	}
	return $result;
}

/**
 * Load local preview assets only on this plugin's settings page.
 *
 * @param string $hook Current admin page.
 */
function ssfcc_admin_assets( $hook ) {
	if ( 'settings_page_ssf-chat-connect' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'ssf-chat-connect-admin', plugins_url( 'assets/admin.css', SSFCC_PLUGIN_FILE ), array(), SSFCC_VERSION );
	wp_enqueue_script( 'ssf-chat-connect-admin', plugins_url( 'assets/admin.js', SSFCC_PLUGIN_FILE ), array(), SSFCC_VERSION, true );
	wp_localize_script(
		'ssf-chat-connect-admin',
		'ssfcc_admin',
		array(
			'defaultLabel' => __( 'Chat with us', 'ssf-chat-connect' ),
			'valid'        => __( 'The test opens WhatsApp with a prepared message. It does not send a message automatically.', 'ssf-chat-connect' ),
			'invalid'      => __( 'Enter a valid international number to enable the test link.', 'ssf-chat-connect' ),
			'pageTitle'    => __( 'Example product', 'ssf-chat-connect' ),
			'siteName'     => sanitize_text_field( get_bloginfo( 'name' ) ),
			'pageUrl'      => home_url( '/' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'ssfcc_admin_assets' );

/** Render the accessible settings and local preview. */
function ssfcc_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = ssfcc_get_settings();
	?>
	<div class="wrap ssfcc-admin">
		<h1><?php esc_html_e( 'SSF Chat Connect', 'ssf-chat-connect' ); ?></h1>
		<p class="ssfcc-intro"><?php esc_html_e( 'Make it easy for visitors to contact your business through WhatsApp or WhatsApp Business.', 'ssf-chat-connect' ); ?></p>
		<?php settings_errors( 'ssfcc_settings' ); ?>
		<div class="ssfcc-admin-grid">
			<div class="ssfcc-panel">
				<h2><?php esc_html_e( 'Your contact button', 'ssf-chat-connect' ); ?></h2>
				<form method="post" action="options.php" id="ssfcc-settings-form">
					<?php settings_fields( 'ssfcc_options' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Display button', 'ssf-chat-connect' ); ?></th>
							<td><label><input type="checkbox" name="ssfcc_settings[enabled]" value="1" <?php checked( $settings['enabled'] ); ?>> <?php esc_html_e( 'Enable the floating button and shortcode', 'ssf-chat-connect' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="ssfcc-phone"><?php esc_html_e( 'WhatsApp number', 'ssf-chat-connect' ); ?></label></th>
							<td><input type="tel" id="ssfcc-phone" class="regular-text" name="ssfcc_settings[phone]" value="<?php echo esc_attr( $settings['phone'] ); ?>" maxlength="40" autocomplete="off" aria-describedby="ssfcc-phone-help"><p class="description" id="ssfcc-phone-help"><?php esc_html_e( 'Use the country code and number, for example +44 7700 900123. Do not include a local leading zero. Enter a number you control and test its WhatsApp destination.', 'ssf-chat-connect' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="ssfcc-label"><?php esc_html_e( 'Button label', 'ssf-chat-connect' ); ?></label></th>
							<td><input type="text" id="ssfcc-label" class="regular-text" name="ssfcc_settings[label]" value="<?php echo esc_attr( $settings['label'] ); ?>" maxlength="80"></td>
						</tr>
						<tr>
							<th scope="row"><label for="ssfcc-message"><?php esc_html_e( 'Prepared message', 'ssf-chat-connect' ); ?></label></th>
							<td><textarea id="ssfcc-message" class="large-text" name="ssfcc_settings[message]" rows="5" maxlength="2000" aria-describedby="ssfcc-message-help"><?php echo esc_textarea( $settings['message'] ); ?></textarea><p class="description" id="ssfcc-message-help"><?php esc_html_e( 'Available placeholders: {site_name}, {page_title}, {page_url}. Visitors can edit the message before sending it in WhatsApp. Required canonical WordPress routing arguments are retained; visitor query parameters and fragments are excluded.', 'ssf-chat-connect' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="ssfcc-colour"><?php esc_html_e( 'Button colour', 'ssf-chat-connect' ); ?></label></th>
							<td><input type="color" id="ssfcc-colour" name="ssfcc_settings[colour]" value="<?php echo esc_attr( $settings['colour'] ); ?>"><p class="description"><?php esc_html_e( 'Text and icon colour adapt for readable contrast. Preview the button on your website.', 'ssf-chat-connect' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="ssfcc-position"><?php esc_html_e( 'Floating position', 'ssf-chat-connect' ); ?></label></th>
							<td><select name="ssfcc_settings[position]" id="ssfcc-position"><option value="right" <?php selected( $settings['position'], 'right' ); ?>><?php esc_html_e( 'Bottom right', 'ssf-chat-connect' ); ?></option><option value="left" <?php selected( $settings['position'], 'left' ); ?>><?php esc_html_e( 'Bottom left', 'ssf-chat-connect' ); ?></option></select></td>
						</tr>
						<tr>
							<th scope="row"><label for="ssfcc-devices"><?php esc_html_e( 'Device visibility', 'ssf-chat-connect' ); ?></label></th>
							<td><select name="ssfcc_settings[devices]" id="ssfcc-devices"><option value="both" <?php selected( $settings['devices'], 'both' ); ?>><?php esc_html_e( 'Mobile and desktop', 'ssf-chat-connect' ); ?></option><option value="mobile" <?php selected( $settings['devices'], 'mobile' ); ?>><?php esc_html_e( 'Mobile only (up to 767px)', 'ssf-chat-connect' ); ?></option><option value="desktop" <?php selected( $settings['devices'], 'desktop' ); ?>><?php esc_html_e( 'Desktop only (768px and wider)', 'ssf-chat-connect' ); ?></option></select></td>
						</tr>
					</table>
					<?php ssfcc_basket_settings_fields( $settings ); ?>
					<?php submit_button( __( 'Save contact button', 'ssf-chat-connect' ) ); ?>
				</form>
			</div>
			<aside class="ssfcc-panel ssfcc-preview-panel" aria-labelledby="ssfcc-preview-heading">
				<h2 id="ssfcc-preview-heading"><?php esc_html_e( 'Preview and test', 'ssf-chat-connect' ); ?></h2>
				<p><?php esc_html_e( 'This preview uses the fields above. Save your changes to update the public button.', 'ssf-chat-connect' ); ?></p>
				<div class="ssfcc-preview-stage"><span class="ssfcc-preview-button" id="ssfcc-preview-button"><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed local SVG. */ echo ssfcc_icon(); ?><span id="ssfcc-preview-label"><?php echo esc_html( $settings['label'] ); ?></span></span></div>
				<p id="ssfcc-test-status" aria-live="polite"><?php esc_html_e( 'Enter a valid international number to enable the test link.', 'ssf-chat-connect' ); ?></p>
				<p><a class="button button-secondary" id="ssfcc-test-link" target="_blank" rel="noopener noreferrer" aria-disabled="true"><?php esc_html_e( 'Test WhatsApp destination ↗', 'ssf-chat-connect' ); ?></a></p>
				<h3><?php esc_html_e( 'Add an inline button', 'ssf-chat-connect' ); ?></h3>
				<p><?php esc_html_e( 'Place this shortcode in a Shortcode block or supported content area. It uses the same saved number and message:', 'ssf-chat-connect' ); ?></p>
				<code>[ssf_chat_connect]</code>
				<p><?php esc_html_e( 'Optional custom label:', 'ssf-chat-connect' ); ?></p><code>[ssf_chat_connect label="Ask a question"]</code>
				<h3><?php esc_html_e( 'Privacy and conversations', 'ssf-chat-connect' ); ?></h3>
				<p><?php esc_html_e( 'Free stores settings in WordPress. The optional basket keeps item identifiers, options and quantities in browser session storage and checks them with this website. Personal questions stay in the browser until the visitor explicitly opens WhatsApp. No visitor messages are stored in the WordPress database. The visitor must press Send in WhatsApp.', 'ssf-chat-connect' ); ?></p>
				<p><?php esc_html_e( 'This independent plugin is not affiliated with or endorsed by WhatsApp or Meta.', 'ssf-chat-connect' ); ?></p>
			</aside>
		</div>
		<p class="description"><a href="<?php echo esc_url( 'https://ssfllc.com/ssf-chat-connect/' ); ?>"><?php esc_html_e( 'Product guide', 'ssf-chat-connect' ); ?></a> &middot; <a href="<?php echo esc_url( 'https://ssfllc.com/support/' ); ?>"><?php esc_html_e( 'Support', 'ssf-chat-connect' ); ?></a></p>
		<?php do_action( 'ssfcc_after_free_settings' ); ?>
	</div>
	<?php
}

/**
 * Add the native settings link in the installed plugins table.
 *
 * @param array $links Existing action links.
 * @return array
 */
function ssfcc_plugin_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=ssf-chat-connect' ) ) . '">' . esc_html__( 'Settings', 'ssf-chat-connect' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( SSFCC_PLUGIN_FILE ), 'ssfcc_plugin_links' );

/**
 * Render optional Free basket and weekly schedule inside the Settings API form.
 *
 * @param array $settings Sanitized settings.
 */
function ssfcc_basket_settings_fields( $settings ) {
	$days = array( __( 'Sunday', 'ssf-chat-connect' ), __( 'Monday', 'ssf-chat-connect' ), __( 'Tuesday', 'ssf-chat-connect' ), __( 'Wednesday', 'ssf-chat-connect' ), __( 'Thursday', 'ssf-chat-connect' ), __( 'Friday', 'ssf-chat-connect' ), __( 'Saturday', 'ssf-chat-connect' ) );
	?>
	<h2><?php esc_html_e( 'Free enquiry basket', 'ssf-chat-connect' ); ?></h2>
	<p><label><input type="checkbox" name="ssfcc_settings[basket_enabled]" value="1" <?php checked( $settings['basket_enabled'] ); ?>> <?php esc_html_e( 'Open the enquiry basket from the contact button', 'ssf-chat-connect' ); ?></label></p>
	<p><?php esc_html_e( 'One business destination, no enquiry quota and no licence key. Visitors can collect up to 20 different items per enquiry, with whole quantities from 1 to 9999. These technical limits keep requests and message links manageable.', 'ssf-chat-connect' ); ?></p>
	<p><?php esc_html_e( 'Classic WooCommerce product pages get an Add to enquiry basket button automatically. For a public page, post or supported product, use this shortcode with its ID:', 'ssf-chat-connect' ); ?> <code>[ssf_chat_product id="123"]</code></p>
	<p><?php esc_html_e( 'Supports simple and variable WooCommerce products. For block-based product templates, add the shortcode in a supported Shortcode block. Variable products need the standard WooCommerce variation form on their product page. Other product types and custom product-option extensions are not supported.', 'ssf-chat-connect' ); ?></p>
	<h3><?php esc_html_e( 'Business hours shown during basket review', 'ssf-chat-connect' ); ?></h3>
	<p><label><input type="checkbox" name="ssfcc_settings[hours_enabled]" value="1" <?php checked( $settings['hours_enabled'] ); ?>> <?php esc_html_e( 'Show scheduled hours or the away message', 'ssf-chat-connect' ); ?></label></p>
	<p><?php esc_html_e( 'Uses the timezone in Settings > General. An end time earlier than the start continues overnight. Equal start/end times disable that day. This is a schedule, not live staff presence. Enquiries remain available outside business hours.', 'ssf-chat-connect' ); ?> <strong><?php echo esc_html( wp_timezone_string() ); ?></strong></p>
	<table class="widefat"><thead><tr><th><?php esc_html_e( 'Open day', 'ssf-chat-connect' ); ?></th><th><?php esc_html_e( 'From', 'ssf-chat-connect' ); ?></th><th><?php esc_html_e( 'Until', 'ssf-chat-connect' ); ?></th></tr></thead><tbody>
	<?php foreach ( $days as $day => $label ) : ?>
		<tr><td><label><input type="checkbox" name="ssfcc_settings[hours][<?php echo esc_attr( $day ); ?>][enabled]" value="1" <?php checked( $settings['hours'][ $day ]['enabled'] ); ?>> <?php echo esc_html( $label ); ?></label></td>
		<td><input type="time" aria-label="<?php echo esc_attr( $label . ' — ' . __( 'From', 'ssf-chat-connect' ) ); ?>" name="ssfcc_settings[hours][<?php echo esc_attr( $day ); ?>][open]" value="<?php echo esc_attr( $settings['hours'][ $day ]['open'] ); ?>"></td>
		<td><input type="time" aria-label="<?php echo esc_attr( $label . ' — ' . __( 'Until', 'ssf-chat-connect' ) ); ?>" name="ssfcc_settings[hours][<?php echo esc_attr( $day ); ?>][close]" value="<?php echo esc_attr( $settings['hours'][ $day ]['close'] ); ?>"></td></tr>
	<?php endforeach; ?>
	</tbody></table>
	<p><label for="ssfcc-away"><?php esc_html_e( 'Away message', 'ssf-chat-connect' ); ?></label><textarea id="ssfcc-away" class="large-text" name="ssfcc_settings[away_message]" rows="3" maxlength="500"><?php echo esc_textarea( $settings['away_message'] ); ?></textarea></p>
	<?php
}
