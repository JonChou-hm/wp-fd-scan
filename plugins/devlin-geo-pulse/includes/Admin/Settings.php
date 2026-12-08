<?php
/**
 * WooCommerce Settings page integration.
 *
 * Adds a custom tab to WooCommerce > Settings using the WC Settings API.
 * This is the recommended way to add plugin settings that integrate
 * seamlessly with the WooCommerce admin experience.
 *
 * @package DevlinGeoPulse\Admin
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Admin;

defined( 'ABSPATH' ) || exit;

final class Settings {

	/**
	 * WooCommerce base settings page class.
	 */
	private const SETTINGS_PAGE_BASE_CLASS = '\\WC_Settings_Page';

	public function __construct() {
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'add_settings_page' ) );
	}

	/**
	 * Register our settings page with WooCommerce.
	 *
	 * @param array<\WC_Settings_Page> $settings Existing settings pages.
	 * @return array<\WC_Settings_Page>
	 */
	public function add_settings_page( array $settings ): array {
		if ( ! class_exists( self::SETTINGS_PAGE_BASE_CLASS, false ) ) {
			return $settings;
		}

		$settings[] = new SettingsPage();

		return $settings;
	}
}
