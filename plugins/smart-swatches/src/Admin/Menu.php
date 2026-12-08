<?php
/**
 * The "Smart Swatches" admin menu for the 2.0 interface (docs/redevelopment/PLAN.md Phase 3).
 *
 * Keeps the 1.x page slug `ssp_settings`, so every existing link (plugin action links, review
 * notices, the activation redirect, bookmarks) opens the new settings app. The app maps the old
 * `#tab=…` hashes onto its own tabs.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Admin;

use ShapedPlugin\SmartSwatches\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin menu.
 */
final class Menu {

	/**
	 * Settings page slug (unchanged from 1.x).
	 */
	const SLUG = 'ssp_settings';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register' ), 98 );
		SettingsPage::init();
	}

	/**
	 * Top-level menu after WooCommerce/Products. Runs before the framework (priority 99) and removes it.
	 */
	public static function register() {
		$hook = add_menu_page(
			__( 'Smart Swatches', 'smart-swatches' ),
			__( 'Smart Swatches', 'smart-swatches' ),
			Capabilities::ui(),
			self::SLUG,
			array( SettingsPage::class, 'render' ),
			self::icon(),
			/**
			 * Filter the menu position (1.x filter; its default was 58, after Marketing). WooCommerce
			 * moves Products directly after WooCommerce (55.5) and puts Payments at 56, so 55.9 lands
			 * right after Products, where the design places it.
			 */
			apply_filters( 'smart_swatches_menu_position', '55.9' ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 1.x public filter (PLAN §6.5).
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( SettingsPage::class, 'load' ) );
		}
	}

	/**
	 * Menu icon (the 1.x icon; WordPress recolours it to match the admin colour scheme).
	 *
	 * @return string
	 */
	public static function icon() {
		$svg = '<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M17.6571 12.4H13.0286L16.2857 9.11429C16.7429 8.65714 16.9714 8.05714 16.9714 7.42857C16.9714 6.8 16.7143 6.2 16.2857 5.74286L14.3429 3.77143C13.8857 3.31429 13.2857 3.05714 12.6571 3.05714C12.0286 3.05714 11.4286 3.31429 10.9714 3.77143L7.71429 7.05714V2.4C7.71429 1.77143 7.45714 1.17143 7.02857 0.714286C6.57143 0.257143 5.97143 0 5.34286 0H2.57143C1.25714 0 0.2 1.08571 0.2 2.4V13.8571C0.0857145 14.1429 0 14.4857 0 14.8V17.6C0 18.9143 1.05714 20 2.37143 20H17.6286C18.9429 20 20 18.9143 20 17.6V14.8C20 13.4857 18.9429 12.4 17.6286 12.4H17.6571ZM12.5143 13.6571V18.7143H7.51429V13.6571H12.5143ZM11.8857 4.62857C12.0857 4.42857 12.3714 4.28571 12.6857 4.28571C13 4.28571 13.2571 4.4 13.4857 4.62857L15.4286 6.6C15.6286 6.8 15.7429 7.08571 15.7429 7.4C15.7429 7.71429 15.6286 8 15.4286 8.2L11.2857 12.4H4.2L11.8857 4.62857ZM2.6 1.22857H5.37143C5.65714 1.22857 5.94286 1.34286 6.17143 1.57143C6.37143 1.77143 6.48571 2.05714 6.48571 2.37143V8.28571L2.42857 12.3714C2.11429 12.3714 1.8 12.4286 1.51429 12.5714V2.37143C1.51429 1.74286 2.02857 1.22857 2.62857 1.22857H2.6ZM1.28571 17.5714V14.7714C1.28571 14.1429 1.8 13.6286 2.4 13.6286H6.28571V18.6857H2.4C1.77143 18.6857 1.28571 18.1714 1.28571 17.5429V17.5714ZM18.7714 17.5714C18.7714 18.2 18.2571 18.7143 17.6571 18.7143H13.7714V13.6571H17.6571C18.2857 13.6571 18.7714 14.1714 18.7714 14.8V17.6V17.5714Z" fill="#A8AAAD"/><path d="M3.97143 15.2C3.42857 15.2 3 15.6286 3 16.1714C3 16.7143 3.42857 17.1428 3.97143 17.1428C4.51429 17.1428 4.94286 16.7143 4.94286 16.1714C4.94286 15.6286 4.51429 15.2 3.97143 15.2Z" fill="#A8AAAD"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * URL of the settings app, optionally on a tab.
	 *
	 * @param string $tab Tab (general|product|archive|settings), optionally with a sub-tab ("settings/css").
	 * @return string
	 */
	public static function url( $tab = '' ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		if ( '' === $tab ) {
			return $url;
		}
		$parts = explode( '/', $tab, 2 );
		return $url . '#tab=' . $parts[0] . ( isset( $parts[1] ) ? '&sub=' . $parts[1] : '' );
	}
}
