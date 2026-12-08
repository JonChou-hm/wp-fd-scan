<?php
/**
 * Bootstrap: activation, WooCommerce detection, wiring of the parts.
 *
 * @package DFViewsWoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin singleton.
 */
final class Dfvi3dpr_Plugin {

	/** @var Dfvi3dpr_Plugin|null */
	private static ?Dfvi3dpr_Plugin $instance = null;

	/** Whether WooCommerce was found at `plugins_loaded`. */
	private static bool $wc_active = false;

	/** Whether start-up was skipped because the earlier test build is loaded. */
	private static bool $paused = false;

	/**
	 * Instance accessor.
	 *
	 * @return Dfvi3dpr_Plugin
	 */
	public static function instance(): Dfvi3dpr_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks that must exist before `plugins_loaded`.
	 */
	private function __construct() {
		add_action( 'before_woocommerce_init', array( $this, 'declare_wc_compatibility' ) );
		add_action( 'plugins_loaded', array( $this, 'boot' ), 20 );
	}

	/**
	 * HPOS and cart/checkout blocks: the plugin stores nothing in orders and does not touch checkout.
	 */
	public function declare_wc_compatibility(): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DFVI3DPR_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', DFVI3DPR_FILE, true );
		}
	}

	/**
	 * Wire everything once all plugins are loaded.
	 *
	 * The earlier test build (folder df-views-for-woocommerce, up to 0.6.1) defines DF_VIEWS_WOO_FILE. WordPress loads
	 * plugins alphabetically, this folder first, so the check waits for `plugins_loaded`. While that build is loaded this
	 * plugin starts nothing — no shortcode, block, product tab, settings page or storefront output — so a page never gets two
	 * 3D views; it shows one instruction on the Plugins screen and leaves the other plugin's status to the administrator.
	 */
	public function boot(): void {
		self::$wc_active = class_exists( 'WooCommerce' );
		if ( defined( 'DF_VIEWS_WOO_FILE' ) ) {
			self::$paused = true;
			if ( is_admin() ) {
				add_action( 'admin_notices', array( $this, 'earlier_build_notice' ) );
			}
			return;
		}
		Dfvi3dpr_Settings::maybe_upgrade();
		Dfvi3dpr_Settings::maybe_migrate();

		// Always: translations, shortcode, block, assets, settings page. These do not need WooCommerce.
		// Translations: WordPress loads them just in time (WordPress.org language packs; since 4.6 no load_plugin_textdomain() call —
		// Plugin Check flags it). The ZIP ships only the .pot template.
		add_action( 'init', array( 'Dfvi3dpr_Widget', 'register_assets' ) );
		Dfvi3dpr_Shortcode::init();
		if ( is_admin() ) {
			Dfvi3dpr_Admin::init();
			add_action( 'admin_notices', array( $this, 'notices' ) );
		}

		if ( self::$wc_active ) {
			Dfvi3dpr_Frontend::init();
			if ( is_admin() ) {
				Dfvi3dpr_Product_Tab::init();
				Dfvi3dpr_Variants::init_admin();
			}
		}
	}

	/**
	 * Is WooCommerce active (as seen at `plugins_loaded`)?
	 *
	 * @return bool
	 */
	public static function woocommerce_active(): bool {
		return self::$wc_active;
	}

	/**
	 * Admin notices: WooCommerce missing (no fatal error, the rest keeps working) and untrusted viewer address.
	 */
	public function notices(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$screen = get_current_screen();
		$ours   = $screen && ( false !== strpos( (string) $screen->id, Dfvi3dpr_Admin::PAGE ) || 'plugins' === $screen->id );
		if ( ! self::$wc_active && $ours ) {
			echo '<div class="notice notice-warning"><p>';
			echo esc_html__( 'DF Views – 3D Product Viewer: WooCommerce is not active, so product pages get no 3D view and the product tab is hidden. The shortcode, the block and this settings page keep working.', 'df-views-3d-product-viewer' );
			echo '</p></div>';
		}
		if ( ! Dfvi3dpr_Viewer::origin_is_trusted() && 'plugins' === ( $screen ? $screen->id : '' ) ) {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'DF Views – 3D Product Viewer: DFVI3DPR_VIEWER_ORIGIN in wp-config.php is not a trusted DF Views address; no 3D view will be shown.', 'df-views-3d-product-viewer' );
			echo '</p></div>';
		}
	}

	/**
	 * Did this plugin skip its start-up because the earlier test build is loaded?
	 *
	 * @return bool
	 */
	public static function paused(): bool {
		return self::$paused;
	}

	/**
	 * The one notice of the paused state: Plugins screen only, for users who can deactivate plugins — the place where the
	 * administrator can act on it. It names the other build as WordPress lists it and changes nothing by itself.
	 */
	public function earlier_build_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
			return;
		}
		$name = __( 'DF Views for WooCommerce', 'df-views-3d-product-viewer' );
		if ( function_exists( 'get_plugin_data' ) ) {
			$data = get_plugin_data( (string) constant( 'DF_VIEWS_WOO_FILE' ), false, false );
			if ( ! empty( $data['Name'] ) ) {
				$name = trim( $data['Name'] . ' ' . ( $data['Version'] ?? '' ) );
			}
		}
		echo '<div class="notice notice-warning" data-dfvi3dpr-notice="earlier-build"><p>';
		echo esc_html(
			sprintf(
				/* translators: %s: name and version of the earlier plugin build, as shown in the plugin list. */
				__( 'DF Views – 3D Product Viewer is paused: the earlier build "%1$s" is active. To switch, deactivate "%1$s" in the list below. Your products, 3D product IDs, viewer settings and Variant mapping are kept; this plugin takes over on the next page load.', 'df-views-3d-product-viewer' ),
				$name
			)
		);
		echo '</p></div>';
	}
}
