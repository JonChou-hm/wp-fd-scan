<?php
/**
 * DS Mobile Menu — Activator
 *
 * Handles all routines that must run when the plugin is first activated.
 * Uses add_option() (non-destructive) so existing user settings are never
 * overwritten on plugin re-activation or updates.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin activator.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */
class Activator {

	/**
	 * Run activation routines.
	 *
	 * @since 1.0.0
	 */
	public static function activate(): void {
		self::set_defaults();
		self::create_directories();
		self::store_activation_meta();
		flush_rewrite_rules();
	}

	/**
	 * Set default plugin options on first activation.
	 *
	 * Uses add_option() so existing values are never overwritten.
	 *
	 * @since 1.0.0
	 */
	private static function set_defaults(): void {
		add_option( 'dsmm_general_settings', self::get_default_general_settings() );
		add_option( 'dsmm_active_layout', 'center-fab' );
		add_option( 'dsmm_menu_items', self::get_default_menu_items() );
		add_option( 'dsmm_style_settings', self::get_default_style_settings() );
		add_option( 'dsmm_visibility_rules', self::get_default_visibility_rules() );
		add_option( 'dsmm_wc_settings', self::get_default_wc_settings() );
		add_option( 'dsmm_db_version', DSMM_DB_VERSION );
	}

	/**
	 * Default general settings.
	 *
	 * @since  1.0.0
	 * @return array<string, mixed>
	 */
	private static function get_default_general_settings(): array {
		return array(
			'enable_plugin'            => true,
			'debug_mode'               => false,
			'delete_data_on_uninstall' => false,
			'enable_font_awesome'      => false,
			'font_awesome_version'     => '6',
		);
	}

	/**
	 * Default menu items (5 generic items for any site).
	 *
	 * URLs use {token} placeholders resolved at render time so they work
	 * correctly even after domain migration.
	 *
	 * @since  1.0.0
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_default_menu_items(): array {
		return array(
			array(
				'id'            => 'dsmm_item_home',
				'label'         => 'Home',
				'url'           => '{home_url}',
				'url_type'      => 'home',
				'icon_type'     => 'dashicons',
				'icon'          => 'dashicons-admin-home',
				'custom_svg'    => '',
				'badge'         => '',
				'badge_dynamic' => '',
				'tooltip'       => '',
				'hide_label'    => false,
				'target'        => '_self',
				'rel'           => '',
				'css_class'     => '',
				'icon_size'     => 24,
				'font_size'     => 11,
				'padding'       => '',
				'border_radius' => '',
				'shadow'        => '',
				'animation'     => 'none',
				'visibility'    => 'all',
				'order'         => 0,
				'enabled'       => true,
			),
			array(
				'id'            => 'dsmm_item_shop',
				'label'         => 'Shop',
				'url'           => '{shop_url}',
				'url_type'      => 'shop',
				'icon_type'     => 'dashicons',
				'icon'          => 'dashicons-store',
				'custom_svg'    => '',
				'badge'         => '',
				'badge_dynamic' => '',
				'tooltip'       => '',
				'hide_label'    => false,
				'target'        => '_self',
				'rel'           => '',
				'css_class'     => '',
				'icon_size'     => 24,
				'font_size'     => 11,
				'padding'       => '',
				'border_radius' => '',
				'shadow'        => '',
				'animation'     => 'none',
				'visibility'    => 'all',
				'order'         => 1,
				'enabled'       => true,
			),
			array(
				'id'            => 'dsmm_item_cart',
				'label'         => 'Cart',
				'url'           => '{cart_url}',
				'url_type'      => 'cart',
				'icon_type'     => 'dashicons',
				'icon'          => 'dashicons-cart',
				'custom_svg'    => '',
				'badge'         => '',
				'badge_dynamic' => '',
				'tooltip'       => '',
				'hide_label'    => false,
				'target'        => '_self',
				'rel'           => '',
				'css_class'     => '',
				'icon_size'     => 24,
				'font_size'     => 11,
				'padding'       => '',
				'border_radius' => '',
				'shadow'        => '',
				'animation'     => 'none',
				'visibility'    => 'all',
				'order'         => 2,
				'enabled'       => true,
			),
			array(
				'id'            => 'dsmm_item_wishlist',
				'label'         => 'Wishlist',
				'url'           => '{wishlist_url}',
				'url_type'      => 'wishlist',
				'icon_type'     => 'dashicons',
				'icon'          => 'dashicons-heart',
				'custom_svg'    => '',
				'badge'         => '',
				'badge_dynamic' => '',
				'tooltip'       => '',
				'hide_label'    => false,
				'target'        => '_self',
				'rel'           => '',
				'css_class'     => '',
				'icon_size'     => 24,
				'font_size'     => 11,
				'padding'       => '',
				'border_radius' => '',
				'shadow'        => '',
				'animation'     => 'none',
				'visibility'    => 'all',
				'order'         => 3,
				'enabled'       => true,
			),
			array(
				'id'            => 'dsmm_item_account',
				'label'         => 'Account',
				'url'           => '{account_url}',
				'url_type'      => 'account',
				'icon_type'     => 'dashicons',
				'icon'          => 'dashicons-admin-users',
				'custom_svg'    => '',
				'badge'         => '',
				'badge_dynamic' => '',
				'tooltip'       => '',
				'hide_label'    => false,
				'target'        => '_self',
				'rel'           => '',
				'css_class'     => '',
				'icon_size'     => 24,
				'font_size'     => 11,
				'padding'       => '',
				'border_radius' => '',
				'shadow'        => '',
				'animation'     => 'none',
				'visibility'    => 'all',
				'order'         => 4,
				'enabled'       => true,
			),
		);
	}

	/**
	 * Default style settings.
	 *
	 * @since  1.0.0
	 * @return array<string, mixed>
	 */
	private static function get_default_style_settings(): array {
		return array(
			// Colors.
			'primary_color'      => '#4F46E5',
			'primary_hover'      => '#4338CA',
			'secondary_color'    => '#7C3AED',
			'background_color'   => '#FFFFFF',
			'background_opacity' => 1.0,
			'text_color'         => '#374151',
			'text_muted_color'   => '#9CA3AF',
			'active_color'       => '#4F46E5',
			'inactive_color'     => '#9CA3AF',
			'border_color'       => '#E5E7EB',
			'badge_bg'           => '#EF4444',
			'badge_color'        => '#FFFFFF',
			// Dark mode colors.
			'dark_bg'            => '#1F2937',
			'dark_text'          => '#F9FAFB',
			'dark_text_muted'    => '#6B7280',
			'dark_border'        => '#374151',
			'dark_primary'       => '#6366F1',
			'dark_active'        => '#6366F1',
			// Typography.
			'font_family'        => 'inherit',
			'font_size'          => 11,
			'font_weight'        => '500',
			'icon_size'          => 24,
			// Spacing & shape.
			'nav_height'         => 64,
			'padding_x'          => 8,
			'padding_y'          => 8,
			'border_radius'      => 0,
			'border_width'       => 1,
			'border_style'       => 'solid',
			// Effects.
			'blur'               => 12,
			'shadow'             => '0 -2px 20px rgba(0,0,0,0.08)',
			'transition_duration' => '0.2s',
			'transition_easing'  => 'ease',
			// Misc.
			'safe_area_support'  => true,
			'z_index'            => 999999999,
		);
	}

	/**
	 * Default visibility rules.
	 *
	 * @since  1.0.0
	 * @return array<string, mixed>
	 */
	private static function get_default_visibility_rules(): array {
		return array(
			'hide_on_scroll'     => true,
			'hide_on_desktop'    => true,
			'hide_on_tablet'     => false,
			'hide_on_mobile'     => false,
			'show_logged_in'     => true,
			'show_logged_out'    => true,
			'user_roles'         => array(),
			'hide_on_pages'      => array(),
			'show_on_404'        => true,
			'show_on_search'     => true,
			'show_on_archive'    => true,
			'desktop_breakpoint' => 1024,
			'tablet_breakpoint'  => 768,
		);
	}

	/**
	 * Default WooCommerce settings.
	 *
	 * @since  1.0.0
	 * @return array<string, mixed>
	 */
	private static function get_default_wc_settings(): array {
		return array(
			'show_cart_count'     => true,
			'show_wishlist_count' => false,
			'wishlist_plugin'     => 'none',
			'cart_fragments'      => true,
		);
	}

	/**
	 * Create the generated/ CSS output directory with security files.
	 *
	 * @since 1.0.0
	 */
	private static function create_directories(): void {
		$upload_dir = wp_upload_dir();
		$base_dir   = wp_normalize_path( $upload_dir['basedir'] . '/devstack-mobile-menu/' );

		if ( ! is_dir( $base_dir ) ) {
			wp_mkdir_p( $base_dir );
		}

		// Prevent PHP execution in the generated directory.
		$htaccess = $base_dir . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents(
				$htaccess,
				"# DS Mobile Menu — Prevent PHP execution.\n<Files *.php>\n  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n  <IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n  </IfModule>\n</Files>\n"
			);
		}

		// Prevent directory listing.
		$index = $base_dir . 'index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
	}

	/**
	 * Store plugin activation metadata.
	 *
	 * @since 1.0.0
	 */
	private static function store_activation_meta(): void {
		add_option( 'dsmm_activation_date', gmdate( 'Y-m-d H:i:s' ) );
		update_option( 'dsmm_db_version', DSMM_DB_VERSION );
	}
}
