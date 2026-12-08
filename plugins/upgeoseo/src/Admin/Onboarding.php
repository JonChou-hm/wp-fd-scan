<?php
/**
 * Getting started: the Settings link and the notice while something is not set up.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Admin;

use UPGeoSEO\Google\Connect;
use UPGeoSEO\Google\Connection;
use UPGeoSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a Settings link to the plugin's row on the Plugins screen. While IndexNow is off or the site is not connected
 * to UPGeoSEO, administrators also see one notice that names what is missing and points to the settings. It shows on
 * the Dashboard and the Plugins screen only, until one of them dismisses it.
 */
final class Onboarding {

	/**
	 * Option set once an administrator dismisses the notice.
	 */
	const DISMISSED_OPTION = 'upgeoseo_notice_dismissed';

	/**
	 * The admin-post action that dismisses the notice, and its nonce action.
	 */
	const DISMISS_ACTION = 'upgeoseo_dismiss_notice';

	/**
	 * Screens that may show the notice.
	 */
	const SCREENS = array( 'dashboard', 'plugins' );

	/**
	 * Registers the link, the notice and the dismiss handler.
	 */
	public static function register(): void {
		add_filter( 'plugin_action_links_' . plugin_basename( UPGEOSEO_FILE ), array( self::class, 'action_links' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( self::class, 'dismiss' ) );
	}

	/**
	 * The address of Settings → UPGeoSEO.
	 */
	public static function settings_url(): string {
		return admin_url( 'options-general.php?page=' . SettingsPage::SLUG );
	}

	/**
	 * Puts a Settings link first in the plugin's row.
	 *
	 * @param array<string, string> $links Action links.
	 * @return array<string, string>
	 */
	public static function action_links( $links ) {
		$settings = sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::settings_url() ), esc_html__( 'Settings', 'upgeoseo' ) );
		return array( 'settings' => $settings ) + (array) $links;
	}

	/**
	 * What is not set up yet: 'indexnow', 'connection', both, or neither.
	 *
	 * @return string[]
	 */
	public static function missing(): array {
		$missing = array();
		if ( ! Settings::get()['indexnow_enabled'] ) {
			$missing[] = 'indexnow';
		}
		if ( ! Connection::is_connected() ) {
			$missing[] = 'connection';
		}
		return $missing;
	}

	/**
	 * Whether the current screen shows the notice: an administrator, on the Dashboard or the Plugins screen, while
	 * something is not set up and nobody has dismissed the notice.
	 */
	public static function should_show(): bool {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, self::SCREENS, true ) || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		return array() !== self::missing() && ! get_option( self::DISMISSED_OPTION );
	}

	/**
	 * Prints the notice. It has a "Dismiss" link rather than the core close button, which would only hide it until
	 * the next page load.
	 */
	public static function notice(): void {
		if ( ! self::should_show() ) {
			return;
		}
		$missing = self::missing();
		if ( array( 'indexnow' ) === $missing ) {
			$message = __( 'UPGeoSEO is ready. Turn on IndexNow so Bing, Yandex, Naver, Seznam and Yep hear about your new and updated posts within seconds.', 'upgeoseo' );
			$button  = __( 'Turn on IndexNow', 'upgeoseo' );
			$url     = Connect::settings_url( 'indexnow' );
		} elseif ( array( 'connection' ) === $missing ) {
			$message = __( 'Connect UPGeoSEO to see which of your posts Google has indexed, and why the others are missing.', 'upgeoseo' );
			$button  = __( 'Connect Google Search Console', 'upgeoseo' );
			$url     = Connect::settings_url( 'connection' );
		} else {
			$message = __( 'UPGeoSEO is ready. Turn on IndexNow so Bing, Yandex, Naver, Seznam and Yep hear about new posts within seconds, and connect Google Search Console to see which posts Google has indexed.', 'upgeoseo' );
			$button  = __( 'Set up UPGeoSEO', 'upgeoseo' );
			$url     = self::settings_url();
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION );
		printf(
			'<div class="notice notice-info"><p>%1$s</p><p><a class="button button-primary" href="%2$s">%3$s</a> <a class="button-link" href="%4$s">%5$s</a></p></div>',
			esc_html( $message ),
			esc_url( $url ),
			esc_html( $button ),
			esc_url( $dismiss ),
			esc_html__( 'Dismiss', 'upgeoseo' )
		);
	}

	/**
	 * Handles "Dismiss": checks the nonce and the capability, remembers the choice and goes back.
	 */
	public static function dismiss(): void {
		check_admin_referer( self::DISMISS_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to dismiss this notice.', 'upgeoseo' ), '', array( 'response' => 403 ) );
		}
		update_option( self::DISMISSED_OPTION, true, false );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}
}
