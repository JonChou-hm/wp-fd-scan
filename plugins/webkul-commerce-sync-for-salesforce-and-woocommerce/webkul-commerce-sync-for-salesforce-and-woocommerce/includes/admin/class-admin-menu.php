<?php
/**
 * Admin pages.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Admin;

use Webkul\SalesforceConnector\Core\Capabilities;
use Webkul\SalesforceConnector\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce → Salesforce Integration (dashboard SPA) and the hidden setup wizard page.
 */
class Admin_Menu {

	const SLUG        = 'wksfc';
	const WIZARD_SLUG = 'wksfc-setup';

	/**
	 * Hook.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_menu', array( $this, 'position_menu' ), PHP_INT_MAX );
		add_action( 'admin_init', array( $this, 'activation_redirect' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_filter( 'screen_settings', array( $this, 'screen_settings' ), 10, 2 );
		add_action( 'admin_head', array( $this, 'hide_wizard_menu' ) );
	}

	/**
	 * Hide the wizard entry from the WooCommerce menu.
	 */
	public function hide_wizard_menu() {
		remove_submenu_page( 'woocommerce', self::WIZARD_SLUG );
	}

	/**
	 * Place our entry right after "Orders" in the WooCommerce menu. Runs last, after
	 * WooCommerce and other plugins have added their submenus.
	 */
	public function position_menu() {
		global $submenu;
		if ( empty( $submenu['woocommerce'] ) || ! is_array( $submenu['woocommerce'] ) ) {
			return;
		}
		$items = array_values( $submenu['woocommerce'] );
		$ours  = null;
		foreach ( $items as $i => $item ) {
			if ( isset( $item[2] ) && self::SLUG === $item[2] ) {
				$ours = $item;
				unset( $items[ $i ] );
				break;
			}
		}
		if ( null === $ours ) {
			return;
		}
		$items = array_values( $items );
		$after = null;
		foreach ( $items as $i => $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';
			// HPOS orders screen, or the legacy post-type screen.
			if ( 'wc-orders' === $slug || 'edit.php?post_type=shop_order' === $slug ) {
				$after = $i;
				break;
			}
		}
		if ( null === $after ) {
			$items[] = $ours; // Orders not found (e.g. no access): keep it in the menu.
		} else {
			array_splice( $items, $after + 1, 0, array( $ours ) );
		}
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reordering core's submenu array is the documented way to position a submenu.
		$submenu['woocommerce'] = $items;
	}

	/**
	 * Register pages.
	 */
	public function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Salesforce Integration', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			__( 'Salesforce Integration', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			Capabilities::MANAGE,
			self::SLUG,
			array( $this, 'render_dashboard' )
		);
		// Registered under WooCommerce (so the page has a title) and hidden from the menu in admin_head.
		add_submenu_page(
			'woocommerce',
			__( 'Salesforce Integration setup', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			__( 'Salesforce Integration setup', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			Capabilities::MANAGE,
			self::WIZARD_SLUG,
			array( $this, 'render_wizard' )
		);
	}

	/**
	 * Dashboard root.
	 */
	public function render_dashboard() {
		echo '<div class="wrap wksfc-wrap"><h1 class="screen-reader-text">' . esc_html__( 'Webkul Commerce Data Sync for Salesforce and WooCommerce', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</h1><div id="wksfc-admin-root"><p class="wksfc-loading">' . esc_html__( 'Loading…', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</p></div></div>';
	}

	/**
	 * Wizard root (styled full-screen).
	 */
	public function render_wizard() {
		echo '<div id="wksfc-wizard-root" class="wksfc-wizard-root"><p class="wksfc-loading">' . esc_html__( 'Loading…', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</p></div>';
	}

	/**
	 * Give the dashboard core's own "Screen Options" tab and panel. The React list tables
	 * render their column / per-page options into this container.
	 *
	 * @param string     $settings Screen settings HTML.
	 * @param \WP_Screen $screen   Screen.
	 * @return string
	 */
	public function screen_settings( $settings, $screen = null ) {
		if ( self::is_page( self::SLUG ) ) {
			$settings .= '<div id="wksfc-screen-settings"></div>';
		}
		return $settings;
	}

	/**
	 * Full-screen wizard body class.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( self::is_page( self::WIZARD_SLUG ) ) {
			$classes .= ' wksfc-wizard-screen';
		} elseif ( self::is_page( self::SLUG ) ) {
			$classes .= ' wksfc-dashboard-screen';
		}
		return $classes;
	}

	/**
	 * Redirect to the wizard right after activation (once, single-site activation only).
	 */
	public function activation_redirect() {
		if ( ! get_transient( Installer::REDIRECT_TRANSIENT ) ) {
			return;
		}
		delete_transient( Installer::REDIRECT_TRANSIENT );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of core's bulk activation flag.
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! Capabilities::current_user_can() || get_option( 'wksfc_wizard_state' ) ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::WIZARD_SLUG ) );
		exit;
	}

	/**
	 * Whether the current request is one of our pages.
	 *
	 * @param string $slug Slug.
	 * @return bool
	 */
	public static function is_page( $slug ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return is_admin() && isset( $_GET['page'] ) && sanitize_key( wp_unslash( $_GET['page'] ) ) === $slug;
	}
}
