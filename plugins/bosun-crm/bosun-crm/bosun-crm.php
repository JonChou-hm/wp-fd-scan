<?php
/**
 * Plugin Name:       Bosun CRM – Website Chat & Lead Capture
 * Description:       Add a free live chat button to your site. Every visitor who writes in becomes a lead in your free Bosun CRM, with optional 24/7 AI replies.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            United Surface Coatings, LLC
 * Author URI:        https://www.bosuncrm.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bosun-crm
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BOSUN_CRM_VERSION', '1.0.0' );
define( 'BOSUN_CRM_OPTION', 'bosun_crm_settings' );
define( 'BOSUN_CRM_SITE', 'https://www.bosuncrm.com' );

/**
 * Default settings.
 *
 * @return array
 */
function bosun_crm_defaults() {
	return array(
		'enabled'   => 1,
		'workspace' => '',
		'color'     => '#1F5BD1',
		'position'  => 'right',
	);
}

/**
 * Saved settings merged with defaults.
 *
 * @return array
 */
function bosun_crm_get_settings() {
	$saved = get_option( BOSUN_CRM_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, bosun_crm_defaults() );
}

/**
 * Pull a workspace ID out of whatever the user pasted: the ID itself,
 * the full embed code from Bosun, or a chat link.
 *
 * @param string $raw Raw input.
 * @return string Valid workspace ID or empty string.
 */
function bosun_crm_parse_workspace( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return '';
	}
	if ( preg_match( '/data-workspace\s*=\s*["\']([a-z0-9-]+)["\']/i', $raw, $m ) ) {
		$raw = $m[1];
	} elseif ( preg_match( '/[?&]workspace=([a-z0-9-]+)/i', $raw, $m ) ) {
		$raw = $m[1];
	}
	$raw = strtolower( $raw );
	if ( 'main' === $raw || preg_match( '/^[a-z0-9](?:[a-z0-9-]{1,30}[a-z0-9])$/', $raw ) ) {
		return $raw;
	}
	return '';
}

/**
 * Sanitize settings on save.
 *
 * @param array $input Submitted values.
 * @return array
 */
function bosun_crm_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$out   = bosun_crm_defaults();

	$out['enabled'] = empty( $input['enabled'] ) ? 0 : 1;

	$raw_workspace    = isset( $input['workspace'] ) ? (string) $input['workspace'] : '';
	$out['workspace'] = bosun_crm_parse_workspace( $raw_workspace );
	if ( '' !== trim( $raw_workspace ) && '' === $out['workspace'] ) {
		add_settings_error(
			BOSUN_CRM_OPTION,
			'bosun_crm_workspace',
			__( 'That workspace ID doesn\'t look right. Copy it from Website chat in your Bosun account.', 'bosun-crm' )
		);
	}

	$color        = isset( $input['color'] ) ? sanitize_hex_color( $input['color'] ) : '';
	$out['color'] = $color ? $color : '#1F5BD1';

	$out['position'] = ( isset( $input['position'] ) && 'left' === $input['position'] ) ? 'left' : 'right';

	return $out;
}

/* ---------------------------------------------------------------------
 * Front end: load the chat button.
 * ------------------------------------------------------------------ */

/**
 * Enqueue the Bosun chat script when the plugin is set up.
 */
function bosun_crm_enqueue_chat() {
	if ( is_admin() ) {
		return;
	}
	$s = bosun_crm_get_settings();
	if ( empty( $s['enabled'] ) || '' === $s['workspace'] ) {
		return;
	}
	wp_enqueue_script(
		'bosun-crm-chat',
		BOSUN_CRM_SITE . '/bosun-chat.js',
		array(),
		BOSUN_CRM_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'async',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'bosun_crm_enqueue_chat' );

/**
 * Add the workspace, color and position attributes the chat script reads.
 *
 * @param string $tag    Script tag.
 * @param string $handle Script handle.
 * @return string
 */
function bosun_crm_script_attributes( $tag, $handle ) {
	if ( 'bosun-crm-chat' !== $handle ) {
		return $tag;
	}
	$s     = bosun_crm_get_settings();
	$attrs = '';
	if ( 'main' !== $s['workspace'] ) {
		$attrs .= ' data-workspace="' . esc_attr( $s['workspace'] ) . '"';
	}
	$attrs .= ' data-color="' . esc_attr( $s['color'] ) . '"';
	$attrs .= ' data-position="' . esc_attr( $s['position'] ) . '"';
	if ( false === strpos( $tag, ' async' ) ) {
		$attrs .= ' async';
	}
	return str_replace( '<script ', '<script' . $attrs . ' ', $tag );
}
add_filter( 'script_loader_tag', 'bosun_crm_script_attributes', 10, 2 );

/* ---------------------------------------------------------------------
 * Admin: settings page.
 * ------------------------------------------------------------------ */

/**
 * Register the setting.
 */
function bosun_crm_register_settings() {
	register_setting(
		'bosun_crm',
		BOSUN_CRM_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'bosun_crm_sanitize',
			'default'           => bosun_crm_defaults(),
		)
	);
}
add_action( 'admin_init', 'bosun_crm_register_settings' );

/**
 * Add the menu item.
 */
function bosun_crm_admin_menu() {
	add_options_page(
		__( 'Bosun CRM Website Chat', 'bosun-crm' ),
		__( 'Bosun Chat', 'bosun-crm' ),
		'manage_options',
		'bosun-crm',
		'bosun_crm_render_settings'
	);
}
add_action( 'admin_menu', 'bosun_crm_admin_menu' );

/**
 * Color picker on our page only.
 *
 * @param string $hook Current admin page.
 */
function bosun_crm_admin_assets( $hook ) {
	if ( 'settings_page_bosun-crm' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_script( 'wp-color-picker' );
	wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){$(".bosun-crm-color").wpColorPicker();});' );
}
add_action( 'admin_enqueue_scripts', 'bosun_crm_admin_assets' );

/**
 * Settings link on the Plugins screen.
 *
 * @param array $links Existing links.
 * @return array
 */
function bosun_crm_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=bosun-crm' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'bosun-crm' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'bosun_crm_action_links' );

/**
 * Remind admins to connect the plugin until a workspace is saved.
 */
function bosun_crm_setup_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && 'settings_page_bosun-crm' === $screen->id ) {
		return;
	}
	$s = bosun_crm_get_settings();
	if ( '' !== $s['workspace'] ) {
		return;
	}
	printf(
		'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
		esc_html__( 'Bosun Chat is almost ready.', 'bosun-crm' ),
		esc_url( admin_url( 'options-general.php?page=bosun-crm' ) ),
		esc_html__( 'Connect your free Bosun account to turn on the chat button.', 'bosun-crm' )
	);
}
add_action( 'admin_notices', 'bosun_crm_setup_notice' );

/**
 * Render the settings page.
 */
function bosun_crm_render_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s          = bosun_crm_get_settings();
	$connected  = '' !== $s['workspace'];
	$signup_url = BOSUN_CRM_SITE . '/signup?utm_source=wordpress&utm_medium=plugin&utm_campaign=bosun-chat';
	$chat_url   = BOSUN_CRM_SITE . '/admin/website-chat';
	$inbox_url  = BOSUN_CRM_SITE . '/crm/chats';
	$name       = BOSUN_CRM_OPTION;
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Bosun CRM Website Chat', 'bosun-crm' ); ?></h1>
		<?php settings_errors( BOSUN_CRM_OPTION ); ?>

		<div class="card" style="max-width:760px;">
			<?php if ( $connected ) : ?>
				<h2 style="margin-top:0;">&#9989; <?php esc_html_e( 'Your chat button is connected', 'bosun-crm' ); ?></h2>
				<p>
					<?php esc_html_e( 'Visitors can now chat with you from every page. New chats show up in Bosun under Chats and become leads automatically.', 'bosun-crm' ); ?>
				</p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $inbox_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open my chats in Bosun', 'bosun-crm' ); ?></a>
				</p>
			<?php else : ?>
				<h2 style="margin-top:0;"><?php esc_html_e( 'Connect in 2 steps', 'bosun-crm' ); ?></h2>
				<ol>
					<li>
						<?php esc_html_e( 'Create your free Bosun account (no credit card).', 'bosun-crm' ); ?>
						<a class="button button-primary" style="margin-left:8px;" href="<?php echo esc_url( $signup_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get my free account', 'bosun-crm' ); ?></a>
					</li>
					<li style="margin-top:10px;">
						<?php
						printf(
							/* translators: %s: link to the Website chat page in Bosun. */
							esc_html__( 'In Bosun, open %s, copy the embed code, and paste it below. We pull out your workspace ID for you.', 'bosun-crm' ),
							'<a href="' . esc_url( $chat_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Website chat', 'bosun-crm' ) . '</a>'
						);
						?>
					</li>
				</ol>
			<?php endif; ?>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'bosun_crm' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bosun-crm-workspace"><?php esc_html_e( 'Workspace ID or embed code', 'bosun-crm' ); ?></label></th>
					<td>
						<input type="text" class="regular-text code" id="bosun-crm-workspace" name="<?php echo esc_attr( $name ); ?>[workspace]" value="<?php echo esc_attr( $s['workspace'] ); ?>" placeholder="your-company" />
						<p class="description"><?php esc_html_e( 'Paste the embed code from Bosun or just the workspace ID.', 'bosun-crm' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Show chat button', 'bosun-crm' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( 1, (int) $s['enabled'] ); ?> />
							<?php esc_html_e( 'Show the chat button on my site', 'bosun-crm' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bosun-crm-color"><?php esc_html_e( 'Button color', 'bosun-crm' ); ?></label></th>
					<td>
						<input type="text" class="bosun-crm-color" id="bosun-crm-color" name="<?php echo esc_attr( $name ); ?>[color]" value="<?php echo esc_attr( $s['color'] ); ?>" data-default-color="#1F5BD1" />
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bosun-crm-position"><?php esc_html_e( 'Button position', 'bosun-crm' ); ?></label></th>
					<td>
						<select id="bosun-crm-position" name="<?php echo esc_attr( $name ); ?>[position]">
							<option value="right" <?php selected( 'right', $s['position'] ); ?>><?php esc_html_e( 'Bottom right', 'bosun-crm' ); ?></option>
							<option value="left" <?php selected( 'left', $s['position'] ); ?>><?php esc_html_e( 'Bottom left', 'bosun-crm' ); ?></option>
						</select>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save settings', 'bosun-crm' ) ); ?>
		</form>

		<div class="card" style="max-width:760px;">
			<h2 style="margin-top:0;"><?php esc_html_e( 'Want chats answered 24/7?', 'bosun-crm' ); ?></h2>
			<p><?php esc_html_e( 'On the Business plan, the Bosun AI assistant replies to visitors right away, day or night, and hands the chat to you when a person is needed. Your free account also includes contacts, deals, tasks and a calendar.', 'bosun-crm' ); ?></p>
			<p><a href="<?php echo esc_url( BOSUN_CRM_SITE . '/#pricing' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See plans', 'bosun-crm' ); ?></a></p>
		</div>
	</div>
	<?php
}
