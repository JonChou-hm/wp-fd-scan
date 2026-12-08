<?php
/**
 * Plugin Name: Consentory CMP
 * Description: Connect your site to Consentory for cookie consent, Google Consent Mode v2 and a cookie declaration shortcode.
 * Version: 1.2.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Consentory
 * Author URI: https://consentory.io/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: consentory-cmp
 *
 * @package Consentory_CMP
 */

namespace Consentory\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Hosted Consentory service integration. */
final class Plugin {
	const OPTION = 'consentory_cmp_settings';

	/** Register WordPress hooks; activation alone does not contact Consentory. */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_banner' ), 0 );
		add_shortcode( 'consentory_cookie_declaration', array( __CLASS__, 'declaration' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'settings_link' ) );
	}

	/** Get only the supported, validated settings, including for legacy installs. */
	public static function settings() {
		$raw = get_option( self::OPTION, array() );
		$raw = is_array( $raw ) ? $raw : array();
		$token = isset( $raw['site_token'] ) && is_string( $raw['site_token'] ) ? $raw['site_token'] : '';
		return array(
			'site_token' => preg_match( '/\A[a-f0-9]{24}\z/', $token ) ? $token : '',
			'enabled'    => isset( $raw['enabled'] ) && in_array( $raw['enabled'], array( true, 1, '1' ), true ),
		);
	}

	/** Validate a complete settings form before replacing saved settings. */
	public static function sanitize_settings( $input ) {
		if ( ! is_array( $input ) ) {
			add_settings_error( self::OPTION, 'invalid_settings', __( 'Settings must be submitted as a form.', 'consentory-cmp' ) );
			return self::settings();
		}
		$token = isset( $input['site_token'] ) && is_string( $input['site_token'] ) ? strtolower( trim( $input['site_token'] ) ) : '';
		$enabled = isset( $input['enabled'] ) && in_array( $input['enabled'], array( true, 1, '1' ), true );
		if ( ( '' !== $token && ! preg_match( '/\A[a-f0-9]{24}\z/', $token ) ) || ( $enabled && '' === $token ) ) {
			add_settings_error( self::OPTION, 'invalid_token', __( 'Enter the 24-character site token from your Consentory installation snippet. Your previous settings were kept.', 'consentory-cmp' ) );
			return self::settings();
		}
		return array( 'site_token' => $token, 'enabled' => $enabled );
	}

	/** Register settings with WordPress capability and nonce protection. */
	public static function register_settings() {
		register_setting(
			'consentory_cmp',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array( 'site_token' => '', 'enabled' => false ),
				'show_in_rest'      => false,
			)
		);
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'Consentory CMP',
				'<p>' . esc_html__( 'If enabled by the site administrator, Consentory supplies this site’s consent banner and cookie declaration. The visitor’s browser requests scripts and published configuration from consentory.io. Consentory stores privacy choices and a pseudonymous visitor identifier in browser storage and sends consent choices, purposes, language and configuration evidence to its service. Network requests also expose standard connection metadata to the service infrastructure. Describe your purposes, retention, vendors and use of Consentory in your privacy notice. See https://consentory.io/privacy for the service privacy policy.', 'consentory-cmp' ) . '</p>'
			);
		}
	}

	/** Add a Settings submenu instead of a separate dashboard. */
	public static function admin_menu() {
		add_options_page( __( 'Consentory CMP', 'consentory-cmp' ), __( 'Consentory CMP', 'consentory-cmp' ), 'manage_options', 'consentory-cmp', array( __CLASS__, 'settings_page' ) );
	}

	/** Link from the installed plugins list. */
	public static function settings_link( $links ) {
		$links[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=consentory-cmp' ) ) . '">' . esc_html__( 'Settings', 'consentory-cmp' ) . '</a>';
		return $links;
	}

	/** Render the settings form without making external requests. */
	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::settings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Consentory CMP', 'consentory-cmp' ); ?></h1>
			<p><?php esc_html_e( 'Connect a published website configuration from your Consentory account. Activation alone does not load the service.', 'consentory-cmp' ); ?></p>
			<p><a href="https://consentory.io/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Consentory', 'consentory-cmp' ); ?></a> | <a href="https://consentory.io/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Service privacy policy', 'consentory-cmp' ); ?></a> | <a href="https://consentory.io/subscription-terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Service terms', 'consentory-cmp' ); ?></a></p>
			<?php settings_errors(); ?>
			<?php if ( function_exists( 'consentory_cmp_print_script' ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'An earlier Consentory snippet plugin is active. Deactivate it before enabling this integration to avoid loading the banner twice.', 'consentory-cmp' ); ?></p></div>
			<?php endif; ?>
			<form action="options.php" method="post">
				<?php settings_fields( 'consentory_cmp' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="consentory-site-token"><?php esc_html_e( 'Site token', 'consentory-cmp' ); ?></label></th>
						<td><input id="consentory-site-token" name="<?php echo esc_attr( self::OPTION ); ?>[site_token]" value="<?php echo esc_attr( $settings['site_token'] ); ?>" type="text" class="regular-text code" maxlength="24" pattern="[a-fA-F0-9]{24}" aria-describedby="consentory-token-help" autocomplete="off"><p class="description" id="consentory-token-help"><?php esc_html_e( 'Paste the token alone from your installation snippet, not the script URL. This public site identifier is not an API secret.', 'consentory-cmp' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Load Consentory', 'consentory-cmp' ); ?></th>
						<td><label for="consentory-enabled"><input id="consentory-enabled" name="<?php echo esc_attr( self::OPTION ); ?>[enabled]" value="1" type="checkbox" <?php checked( $settings['enabled'] ); ?>> <?php esc_html_e( 'Enable the Consentory service on public pages. I understand that visitor browsers will contact consentory.io for the banner, configuration and consent records.', 'consentory-cmp' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<h2><?php esc_html_e( 'Cookie declaration', 'consentory-cmp' ); ?></h2>
			<p><?php esc_html_e( 'Add this shortcode to your cookie notice or another page:', 'consentory-cmp' ); ?> <code>[consentory_cookie_declaration]</code></p>
			<h2><?php esc_html_e( 'Before going live', 'consentory-cmp' ); ?></h2>
			<p><?php esc_html_e( 'Remove duplicate Consentory installations, including any GTM tag or manual snippet. Exclude the Consentory scripts from delay, defer, combine and cache optimizations. Test accept, reject, individual purposes and later withdrawal on your site. Trackers that run before wp_head cannot be controlled by this plugin.', 'consentory-cmp' ); ?></p>
			<p><?php esc_html_e( 'Google Consent Mode signals do not automatically block every third-party tag or every network request. Configure your tags and Consentory purpose rules for your chosen basic or advanced setup. The plugin provides technical controls and does not guarantee legal compliance.', 'consentory-cmp' ); ?></p>
		</div>
		<?php
	}

	/** Build a fixed service URL only after the administrator explicitly enables it. */
	private static function service_url( $suffix ) {
		$settings = self::settings();
		if ( ! $settings['enabled'] || '' === $settings['site_token'] || function_exists( 'consentory_cmp_print_script' ) ) {
			return '';
		}
		return 'https://consentory.io/api/embed/v2/' . $settings['site_token'] . $suffix;
	}

	/** Print the registered CMP synchronously before the normal head script queue. */
	public static function print_banner() {
		if ( is_admin() || is_feed() ) {
			return;
		}
		$url = self::service_url( '.js' );
		if ( '' === $url ) {
			return;
		}
		// The service script is versioned/configured remotely. Do not defer a prior-consent CMP.
		wp_register_script( 'consentory-cmp', $url, array(), null, false ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Remote service URL is maintained by Consentory.
		wp_enqueue_script( 'consentory-cmp' );
		wp_print_scripts( array( 'consentory-cmp' ) );
	}

	/** Render one declaration container; WordPress deduplicates the shared loader. */
	public static function declaration() {
		if ( is_admin() || is_feed() ) {
			return '';
		}
		$url = self::service_url( '/declaration.js' );
		if ( '' === $url ) {
			return '';
		}
		wp_enqueue_script( 'consentory-cookie-declaration', $url, array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Remote service URL is maintained by Consentory.
		return '<div data-consentory-cookie-declaration></div>';
	}
}

Plugin::init();
