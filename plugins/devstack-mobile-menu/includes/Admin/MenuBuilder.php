<?php
/**
 * DS Mobile Menu — Menu Builder Admin Page
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Menu Builder page renderer and data provider.
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */
class MenuBuilder {

	/**
	 * Render the Menu Builder page.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'devstack-mobile-menu' ) );
		}

		$template = DSMM_TEMPLATES_PATH . 'admin/menu-builder.php';

		if ( file_exists( $template ) ) {
			$items      = (array) get_option( 'dsmm_menu_items', array() );
			$woo_active = class_exists( 'WooCommerce' );
			include $template;
		}
	}

	/**
	 * Get available icon types.
	 *
	 * @since  1.0.0
	 * @return array<string, string>
	 */
	public static function get_icon_types(): array {
		$types = array(
			'dashicons'   => esc_html__( 'Dashicons', 'devstack-mobile-menu' ),
			'fontawesome' => esc_html__( 'Font Awesome', 'devstack-mobile-menu' ),
			'svg'         => esc_html__( 'Custom SVG', 'devstack-mobile-menu' ),
		);

		/**
		 * Filter the available icon types.
		 *
		 * @since 1.0.0
		 * @param array $types The array of icon types.
		 */
		return (array) apply_filters( 'dsmm_icon_types', $types );
	}

	/**
	 * Get a curated list of common Dashicons for the icon picker.
	 *
	 * @since  1.0.0
	 * @return array<string, string>
	 */
	public static function get_dashicons(): array {
		$icons = array(
			'dashicons-admin-home'      => __( 'Home', 'devstack-mobile-menu' ),
			'dashicons-search'          => __( 'Search', 'devstack-mobile-menu' ),
			'dashicons-cart'            => __( 'Cart', 'devstack-mobile-menu' ),
			'dashicons-heart'           => __( 'Heart / Wishlist', 'devstack-mobile-menu' ),
			'dashicons-admin-users'     => __( 'Account / User', 'devstack-mobile-menu' ),
			'dashicons-menu'            => __( 'Hamburger Menu', 'devstack-mobile-menu' ),
			'dashicons-format-aside'    => __( 'Blog / Posts', 'devstack-mobile-menu' ),
			'dashicons-category'        => __( 'Categories', 'devstack-mobile-menu' ),
			'dashicons-phone'           => __( 'Phone', 'devstack-mobile-menu' ),
			'dashicons-email'           => __( 'Email', 'devstack-mobile-menu' ),
			'dashicons-location'        => __( 'Location', 'devstack-mobile-menu' ),
			'dashicons-star-filled'     => __( 'Star', 'devstack-mobile-menu' ),
			'dashicons-share'           => __( 'Share', 'devstack-mobile-menu' ),
			'dashicons-bell'            => __( 'Notification Bell', 'devstack-mobile-menu' ),
			'dashicons-info'            => __( 'Info', 'devstack-mobile-menu' ),
			'dashicons-grid-view'       => __( 'Grid', 'devstack-mobile-menu' ),
			'dashicons-list-view'       => __( 'List', 'devstack-mobile-menu' ),
			'dashicons-tag'             => __( 'Tag', 'devstack-mobile-menu' ),
			'dashicons-portfolio'       => __( 'Portfolio', 'devstack-mobile-menu' ),
			'dashicons-camera'          => __( 'Camera', 'devstack-mobile-menu' ),
			'dashicons-video-alt3'      => __( 'Video', 'devstack-mobile-menu' ),
			'dashicons-album'           => __( 'Album / Gallery', 'devstack-mobile-menu' ),
			'dashicons-admin-settings'  => __( 'Settings', 'devstack-mobile-menu' ),
			'dashicons-dashboard'       => __( 'Dashboard', 'devstack-mobile-menu' ),
			'dashicons-tickets-alt'     => __( 'Tickets', 'devstack-mobile-menu' ),
		);

		/**
		 * Filter the available Dashicons for the menu builder.
		 *
		 * @since 1.0.0
		 * @param array $icons Array of Dashicons.
		 */
		return (array) apply_filters( 'dsmm_dashicons', $icons );
	}

	/**
	 * Get available URL type options.
	 *
	 * @since  1.0.0
	 * @return array<string, string>
	 */
	public static function get_url_types(): array {
		$types = array(
			'home'    => esc_html__( 'Home', 'devstack-mobile-menu' ),
			'blog'    => esc_html__( 'Blog', 'devstack-mobile-menu' ),
			'search'  => esc_html__( 'Search', 'devstack-mobile-menu' ),
			'account' => esc_html__( 'Account / Login', 'devstack-mobile-menu' ),
			'page'    => esc_html__( 'Specific Page', 'devstack-mobile-menu' ),
			'custom'  => esc_html__( 'Custom URL', 'devstack-mobile-menu' ),
			'phone'   => esc_html__( 'Phone Number (tel:)', 'devstack-mobile-menu' ),
			'email'   => esc_html__( 'Email Address (mailto:)', 'devstack-mobile-menu' ),
			'popup'   => esc_html__( 'Popup Trigger', 'devstack-mobile-menu' ),
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$types['wc-shop']     = esc_html__( 'WC — Shop', 'devstack-mobile-menu' );
			$types['wc-cart']     = esc_html__( 'WC — Cart', 'devstack-mobile-menu' );
			$types['wc-checkout'] = esc_html__( 'WC — Checkout', 'devstack-mobile-menu' );
			$types['wc-account']  = esc_html__( 'WC — My Account', 'devstack-mobile-menu' );
			$types['wc-wishlist'] = esc_html__( 'WC — Wishlist', 'devstack-mobile-menu' );
		}

		/**
		 * Filter the available URL types.
		 *
		 * @since 1.0.0
		 * @param array $types The array of URL types.
		 */
		return (array) apply_filters( 'dsmm_url_types', $types );
	}

	/**
	 * Get available per-item animation options.
	 *
	 * @since  1.0.0
	 * @return array<string, string>
	 */
	public static function get_animations(): array {
		$animations = array(
			'none'   => esc_html__( 'None', 'devstack-mobile-menu' ),
			'bounce' => esc_html__( 'Bounce', 'devstack-mobile-menu' ),
			'pulse'  => esc_html__( 'Pulse', 'devstack-mobile-menu' ),
			'shake'  => esc_html__( 'Shake', 'devstack-mobile-menu' ),
			'scale'  => esc_html__( 'Scale Up', 'devstack-mobile-menu' ),
		);

		/**
		 * Filter the available CSS animations.
		 *
		 * @since 1.0.0
		 * @param array $animations Array of CSS animations.
		 */
		return (array) apply_filters( 'dsmm_animations', $animations );
	}

	/**
	 * Get available badge dynamic source options.
	 *
	 * @since  1.0.0
	 * @return array<string, string>
	 */
	public static function get_badge_dynamic_options(): array {
		$options = array(
			'' => esc_html__( 'None (static badge only)', 'devstack-mobile-menu' ),
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$options['cart_count']     = esc_html__( 'WooCommerce Cart Count', 'devstack-mobile-menu' );
			$options['wishlist_count'] = esc_html__( 'WooCommerce Wishlist Count', 'devstack-mobile-menu' );
		}

		/**
		 * Filter the available dynamic badge options.
		 *
		 * @since 1.0.0
		 * @param array $options Array of dynamic options.
		 */
		return (array) apply_filters( 'dsmm_badge_dynamic_options', $options );
	}
}

