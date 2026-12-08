<?php
/**
 * Assets loader.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and enqueues plugin assets.
 *
 * Only knows about the "core" (assets/css, assets/js) and each
 * element's file naming convention (frontend.css/frontend.js/admin.css/
 * admin.js inside includes/elements/{type}/). Doesn't know anything
 * about specific element types — it discovers them via
 * PersoNailit_Elements, the same way PersoNailit_Frontend and
 * PersoNailit_Cart do. Adding a new element (with its own asset files)
 * requires no changes here.
 */
class PersoNailit_Assets {

	/**
	 * Admin menu instance, used only to read its hook_suffix (returned
	 * by add_menu_page()) and decide whether the current page is ours.
	 * Optional so existing code that builds this class without
	 * arguments doesn't break.
	 *
	 * @var PersoNailit_Admin_Menu|null
	 */
	private $admin_menu;

	/**
	 * Register hooks.
	 *
	 * @param PersoNailit_Admin_Menu|null $admin_menu Admin menu instance.
	 */
	public function __construct( $admin_menu = null ) {

		$this->admin_menu = $admin_menu;

		// Frontend
		add_action(
			'wp_enqueue_scripts',
			array( $this, 'enqueue_frontend_assets' )
		);

		// Admin
		add_action(
			'admin_enqueue_scripts',
			array( $this, 'enqueue_admin_assets' )
		);
	}

	/**
	 * Frontend assets.
	 *
	 * Enqueues the core, then each registered element's own
	 * frontend.css/frontend.js — if they exist. An element with no
	 * frontend assets (e.g. purely logic) simply has nothing to enqueue.
	 *
	 * @return void
	 */
	public function enqueue_frontend_assets() {

		// Collapsible personalization details in the cart (see
		// PersoNailit_Cart_Order_Data::build_collapsible_row()). Loaded on
		// every frontend page, not just the cart: the mini-cart can be
		// shown anywhere. Small, CSS only.
		wp_enqueue_style(
			'personailit-cart',
			PERSONAILIT_URL . 'assets/css/cart.css',
			array(),
			$this->get_asset_version( 'assets/css/cart.css' )
		);

		wp_add_inline_style( 'personailit-cart', self::build_cart_inline_css( PersoNailit_Settings::get_global_settings() ) );

		$this->register_panel_assets();
		$this->enqueue_shop_assets();

		if ( ! is_product() ) {
			return;
		}

		$this->enqueue_product_panel_assets();

		// Core (generic, shared by every element).
		wp_enqueue_style(
			'personailit-frontend',
			PERSONAILIT_URL . 'assets/css/frontend.css',
			array(),
			$this->get_asset_version( 'assets/css/frontend.css' )
		);

		// Shared Combinations frontend utility
		// (window.PersoNailitCombinations). Loads before everything else
		// because the pricing engine and every combinable element
		// (color/box) depend on it to swap the product's main image —
		// a single point, instead of each file having its own copy of
		// the same function.
		wp_enqueue_script(
			'personailit-combinations',
			PERSONAILIT_URL . 'assets/js/combinations.js',
			array(),
			$this->get_asset_version( 'assets/js/combinations.js' ),
			true
		);

		// Central pricing engine. Loads before frontend.js (and any
		// element JS) because everything depends on PersoNailitPricing
		// already existing when it runs.
		wp_enqueue_script(
			'personailit-pricing',
			PERSONAILIT_URL . 'assets/js/pricing.js',
			array( 'personailit-combinations' ),
			$this->get_asset_version( 'assets/js/pricing.js' ),
			true
		);

		wp_enqueue_script(
			'personailit-frontend',
			PERSONAILIT_URL . 'assets/js/frontend.js',
			array( 'personailit-combinations', 'personailit-pricing' ),
			$this->get_asset_version( 'assets/js/frontend.js' ),
			true
		);

		$this->enqueue_element_assets(
			'frontend',
			'personailit-frontend',
			array( 'personailit-combinations', 'personailit-pricing', 'personailit-frontend' )
		);
	}

	/**
	 * Admin assets. Dispatches based on the current admin page: the
	 * product editor (post.php/post-new.php), or our own menu page —
	 * never both at once, and nothing is enqueued outside these two
	 * pages.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {

		if ( $this->is_personailit_menu_page( $hook ) ) {
			$this->enqueue_admin_menu_assets();
			return;
		}

		$this->enqueue_product_editor_assets( $hook );
	}

	/**
	 * True if $hook matches our own menu page (Global Settings /
	 * Element Settings).
	 *
	 * @param string $hook Current admin page hook.
	 * @return bool
	 */
	private function is_personailit_menu_page( $hook ) {

		if ( ! $this->admin_menu instanceof PersoNailit_Admin_Menu ) {
			return false;
		}

		$menu_hook = $this->admin_menu->get_hook_suffix();

		return false !== $menu_hook && $hook === $menu_hook;
	}

	/**
	 * Assets dedicated to wp-admin.php?page=personailit. No dependency
	 * on the product editor — this page never needs a media picker,
	 * color picker or sortable.
	 *
	 * @return void
	 */
	private function enqueue_admin_menu_assets() {

		wp_enqueue_style(
			'personailit-admin-menu',
			PERSONAILIT_URL . 'assets/css/admin-menu.css',
			array(),
			$this->get_asset_version( 'assets/css/admin-menu.css' )
		);

		wp_enqueue_script(
			'personailit-admin-menu',
			PERSONAILIT_URL . 'assets/js/admin-menu.js',
			array( 'jquery' ),
			$this->get_asset_version( 'assets/js/admin-menu.js' ),
			true
		);
	}

	/**
	 * Product editor assets (post.php/post-new.php for the 'product'
	 * post type).
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	private function enqueue_product_editor_assets( $hook ) {

		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		global $post;

		if ( ! $post || 'product' !== $post->post_type ) {
			return;
		}

		// Generic WordPress dependencies (media picker, color picker,
		// drag-to-reorder) that any element might need. Enqueuing these
		// WP core assets has no meaningful cost even if a given element
		// doesn't use them.
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'jquery-ui-sortable' );

		// The admin product panel's JS is split into 4 focused files
		// (Elements, Combinations, Style Presets, and the core
		// Enable/toggle/Save panel), linked by a small shared object
		// (window.PersoNailitAdmin, see the top of each file) instead of
		// one large script.
		//
		// Load order matters: 'personailit-products' must be LAST,
		// because the page-init code at the bottom of that file calls
		// functions that the other three only finish exposing on
		// PersoNailitAdmin during their OWN load — so it's the only one
		// that declares the other three as a dependency, not the other
		// way around.
		wp_enqueue_script(
			'personailit-products-elements',
			PERSONAILIT_URL . 'assets/js/products/products-elements.js',
			array( 'jquery', 'jquery-ui-sortable' ),
			$this->get_asset_version( 'assets/js/products/products-elements.js' ),
			true
		);

		wp_enqueue_script(
			'personailit-products-combinations',
			PERSONAILIT_URL . 'assets/js/products/products-combinations.js',
			array( 'jquery', 'jquery-ui-sortable' ),
			$this->get_asset_version( 'assets/js/products/products-combinations.js' ),
			true
		);

		wp_enqueue_script(
			'personailit-products-style-presets',
			PERSONAILIT_URL . 'assets/js/products/products-style-presets.js',
			array( 'jquery', 'personailit-products-elements', 'personailit-products-combinations' ),
			$this->get_asset_version( 'assets/js/products/products-style-presets.js' ),
			true
		);

		wp_enqueue_script(
			'personailit-products',
			PERSONAILIT_URL . 'assets/js/products/products.js',
			array( 'jquery', 'personailit-products-elements', 'personailit-products-combinations', 'personailit-products-style-presets' ),
			$this->get_asset_version( 'assets/js/products/products.js' ),
			true
		);

		// Same 4-way split as the JS above. The core
		// ('personailit-products') defines the shared variables
		// (--pi-admin-accent, etc.) and is therefore always a dependency
		// of the other three, so the CSS cascade respects that order.
		wp_enqueue_style(
			'personailit-products',
			PERSONAILIT_URL . 'assets/css/products/products.css',
			array(),
			$this->get_asset_version( 'assets/css/products/products.css' )
		);

		wp_enqueue_style(
			'personailit-products-elements',
			PERSONAILIT_URL . 'assets/css/products/products-elements.css',
			array( 'personailit-products' ),
			$this->get_asset_version( 'assets/css/products/products-elements.css' )
		);

		wp_enqueue_style(
			'personailit-products-combinations',
			PERSONAILIT_URL . 'assets/css/products/products-combinations.css',
			array( 'personailit-products' ),
			$this->get_asset_version( 'assets/css/products/products-combinations.css' )
		);

		wp_enqueue_style(
			'personailit-products-style-presets',
			PERSONAILIT_URL . 'assets/css/products/products-style-presets.css',
			array( 'personailit-products' ),
			$this->get_asset_version( 'assets/css/products/products-style-presets.css' )
		);

		$this->enqueue_element_assets(
			'admin',
			'personailit-products',
			array( 'jquery', 'wp-color-picker', 'jquery-ui-sortable', 'personailit-products' )
		);
	}

	/**
	 * Enqueues a given "context" (frontend|admin) assets for every
	 * currently registered element type, reading them directly from
	 * includes/elements/{type}/{context}.css and {context}.js.
	 *
	 * An element only needs to place the files that make sense for it
	 * — none are required.
	 *
	 * @param string $context     'frontend' or 'admin'.
	 * @param string $style_dep   Handle of the core CSS the element's CSS depends on.
	 * @param array  $script_deps Handles the element's JS depends on.
	 * @return void
	 */
	private function enqueue_element_assets( $context, $style_dep, $script_deps ) {

		$registry = new PersoNailit_Elements();

		foreach ( $registry->get_elements() as $type => $definition ) {

			$relative_dir = 'includes/elements/' . $type . '/';

			$css_relative = $relative_dir . $context . '.css';
			$js_relative  = $relative_dir . $context . '.js';

			$handle = 'personailit-element-' . $type . ( 'admin' === $context ? '-admin' : '' );

			if ( file_exists( PERSONAILIT_PATH . $css_relative ) ) {
				wp_enqueue_style(
					$handle,
					PERSONAILIT_URL . $css_relative,
					array( $style_dep ),
					$this->get_asset_version( $css_relative )
				);
			}

			if ( file_exists( PERSONAILIT_PATH . $js_relative ) ) {
				wp_enqueue_script(
					$handle,
					PERSONAILIT_URL . $js_relative,
					$script_deps,
					$this->get_asset_version( $js_relative ),
					true
				);
			}
		}
	}

	/**
	 * Shop swatches and shop panel. The CSS loads on every page (cards can be
	 * anywhere); the script is enqueued only when a card prints swatches.
	 *
	 * @return void
	 */
	private function enqueue_shop_assets() {

		if ( ! PersoNailit_Shop_Swatches::is_enabled() ) {
			return;
		}

		wp_enqueue_style(
			'personailit-shop-swatches',
			PERSONAILIT_URL . 'assets/css/panel/shop/shop-swatches.css',
			array(),
			$this->get_asset_version( 'assets/css/panel/shop/shop-swatches.css' )
		);

		wp_add_inline_style( 'personailit-shop-swatches', self::build_shop_inline_css( PersoNailit_Settings::get_global_settings() ) );

		// The shop panel, built on the panel core.
		wp_enqueue_style(
			'personailit-shop-panel',
			PERSONAILIT_URL . 'assets/css/panel/shop/shop-panel.css',
			array( 'personailit-shop-swatches', 'personailit-panel' ),
			$this->get_asset_version( 'assets/css/panel/shop/shop-panel.css' )
		);

		wp_register_script(
			'personailit-shop-panel',
			PERSONAILIT_URL . 'assets/js/panel/shop/shop-panel.js',
			array( 'personailit-panel' ),
			$this->get_asset_version( 'assets/js/panel/shop/shop-panel.js' ),
			true
		);

		wp_register_script(
			'personailit-shop-swatches',
			PERSONAILIT_URL . 'assets/js/panel/shop/shop-swatches.js',
			array( 'personailit-shop-panel' ),
			$this->get_asset_version( 'assets/js/panel/shop/shop-swatches.js' ),
			true
		);

		/**
		 * Filters the CSS selectors used to find a product card, its image,
		 * its price and its title (for themes with unusual cards). Each key
		 * given replaces that default — include the defaults in your value
		 * to keep supporting them (see docs/hooks.md).
		 *
		 * @param array $selectors 'card', 'image', 'price' and/or 'title' (CSS selectors).
		 */
		$selectors = apply_filters( 'personailit_shop_swatches_selectors', array() );

		wp_add_inline_script(
			'personailit-shop-swatches',
			'window.PersoNailitShopSwatches = ' . wp_json_encode(
				array(
					'selectors'    => (object) $selectors,
					'addToCartUrl' => class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'add_to_cart' ) : '',
					'i18n'         => array(
						'options' => __( 'Options', 'personailit' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Panel core, registered for the panels to load as a dependency.
	 *
	 * @return void
	 */
	private function register_panel_assets() {

		if ( ! PersoNailit_Shop_Swatches::is_enabled() && ! PersoNailit_Product_Panel::is_enabled() ) {
			return;
		}

		wp_register_style(
			'personailit-panel',
			PERSONAILIT_URL . 'assets/css/panel/panel.css',
			array(),
			$this->get_asset_version( 'assets/css/panel/panel.css' )
		);

		wp_add_inline_style( 'personailit-panel', self::build_panel_inline_css( PersoNailit_Settings::get_global_settings() ) );

		wp_register_script(
			'personailit-panel',
			PERSONAILIT_URL . 'assets/js/panel/panel.js',
			array(),
			$this->get_asset_version( 'assets/js/panel/panel.js' ),
			true
		);

		// The panels' title: the Box Title, when shown.
		$box_title = 'no' !== PersoNailit_Settings::get_global_setting( 'show_box_title', 'yes' )
			? (string) PersoNailit_Settings::get_global_setting( 'box_title', '' )
			: '';

		wp_add_inline_script(
			'personailit-panel',
			'window.PersoNailitPanelConfig = ' . wp_json_encode(
				array(
					'boxTitle'      => $box_title,
					'menuSelectors' => self::get_panel_menu_selectors(),
					'i18n'     => array(
						'personalize' => __( 'Personalize', 'personailit' ),
						'addToCart'   => __( 'Add to cart', 'personailit' ),
						'added'       => __( 'Added to cart', 'personailit' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Extra CSS selectors that match a site menu while it's open (the
	 * product page's panel steps aside). Filter: personailit_panel_menu_selectors.
	 *
	 * @return string[]
	 */
	public static function get_panel_menu_selectors() {

		$selectors = apply_filters( 'personailit_panel_menu_selectors', array() );

		if ( ! is_array( $selectors ) ) {
			return array();
		}

		$selectors = array_map( 'trim', array_filter( $selectors, 'is_string' ) );

		return array_values( array_filter( $selectors ) );
	}

	/**
	 * The panels' accent color, radius and background ("Box Accent Color",
	 * "Border Radius", "Box Background Color"), re-validated. Pure.
	 *
	 * @param array $settings PersoNailit_Settings::get_global_settings().
	 * @return string
	 */
	public static function build_panel_inline_css( array $settings ) {

		$defaults = PersoNailit_Admin_Global_Settings::get_defaults();

		$accent = isset( $settings['accent_color'] ) && preg_match( '/^#([0-9a-fA-F]{3}){1,2}$/', (string) $settings['accent_color'] )
			? $settings['accent_color']
			: $defaults['accent_color'];

		$radius = isset( $settings['border_radius'] ) && is_numeric( $settings['border_radius'] ) && (int) $settings['border_radius'] >= 0
			? min( 40, (int) $settings['border_radius'] )
			: $defaults['border_radius'];

		$surface = isset( $settings['background_color'] ) && preg_match( '/^#([0-9a-fA-F]{3}){1,2}$/', (string) $settings['background_color'] )
			? $settings['background_color']
			: $defaults['background_color'];

		return '.personailit-panel{--pi-panel-accent:' . $accent . ';--pi-panel-radius:' . $radius . 'px;--pi-panel-surface:' . $surface . ';}';
	}

	/**
	 * Product panel. The script is enqueued by PersoNailit_Product_Panel
	 * once a box is printed.
	 *
	 * @return void
	 */
	private function enqueue_product_panel_assets() {

		if ( ! PersoNailit_Product_Panel::is_enabled() ) {
			return;
		}

		wp_enqueue_style(
			PersoNailit_Product_Panel::HANDLE,
			PERSONAILIT_URL . 'assets/css/panel/product-panel.css',
			array( 'personailit-frontend', 'personailit-panel' ),
			$this->get_asset_version( 'assets/css/panel/product-panel.css' )
		);

		wp_register_script(
			PersoNailit_Product_Panel::HANDLE,
			PERSONAILIT_URL . 'assets/js/panel/product-panel.js',
			array( 'personailit-frontend', 'personailit-panel' ),
			$this->get_asset_version( 'assets/js/panel/product-panel.js' ),
			true
		);

		$height = self::get_panel_height( PersoNailit_Settings::get_global_settings(), 'product_dock_height' );

		wp_add_inline_script(
			PersoNailit_Product_Panel::HANDLE,
			'window.PersoNailitProductPanel = ' . wp_json_encode(
				array(
					'maxHeight' => $height,
					'i18n'      => array(
						'minimize' => __( 'Minimize', 'personailit' ),
						'expand'   => __( 'Open', 'personailit' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * A panel's height in % of the screen, kept within 25–90. Pure.
	 *
	 * @param array  $settings PersoNailit_Settings::get_global_settings().
	 * @param string $key      'product_dock_height' or 'listing_sheet_height'.
	 * @return int
	 */
	public static function get_panel_height( array $settings, $key ) {

		$defaults = PersoNailit_Admin_Global_Settings::get_defaults();
		$default  = isset( $defaults[ $key ] ) ? (int) $defaults[ $key ] : 40;

		return isset( $settings[ $key ] ) && is_numeric( $settings[ $key ] )
			? max( 25, min( 90, (int) $settings[ $key ] ) )
			: $default;
	}

	/**
	 * The shop swatch size and hover color, and the shop panel height,
	 * re-validated. Pure.
	 *
	 * @param array $settings PersoNailit_Settings::get_global_settings().
	 * @return string
	 */
	public static function build_shop_inline_css( array $settings ) {

		$defaults = PersoNailit_Admin_Global_Settings::get_defaults();

		$size = isset( $settings['listing_swatch_size'] ) && is_numeric( $settings['listing_swatch_size'] ) && (int) $settings['listing_swatch_size'] >= 10
			? (int) $settings['listing_swatch_size']
			: $defaults['listing_swatch_size'];

		$height = self::get_panel_height( $settings, 'listing_sheet_height' );

		$accent = isset( $settings['accent_color'] ) && preg_match( '/^#([0-9a-fA-F]{3}){1,2}$/', (string) $settings['accent_color'] )
			? $settings['accent_color']
			: $defaults['accent_color'];

		return '.personailit-listing-swatches{--pi-ls-size:' . $size . 'px;--pi-ls-accent:' . $accent . ';}'
			. '.personailit-ls-sheet{--pi-ls-sheet-height:' . $height . 'vh;}';
	}

	/**
	 * Builds the inline CSS that applies the "Cart Details Button"
	 * global settings (color, font size) to assets/css/cart.css, through
	 * the custom properties that file reads. Pure (no WordPress calls) so
	 * it can be unit-tested; every value is re-validated here, so a broken
	 * saved value can never end up inside the <style> tag.
	 *
	 * @param array $settings PersoNailit_Settings::get_global_settings().
	 * @return string
	 */
	public static function build_cart_inline_css( array $settings ) {

		$defaults = PersoNailit_Admin_Global_Settings::get_defaults();

		$color = isset( $settings['cart_details_color'] ) && preg_match( '/^#([0-9a-fA-F]{3}){1,2}$/', (string) $settings['cart_details_color'] )
			? $settings['cart_details_color']
			: $defaults['cart_details_color'];

		$font_size = isset( $settings['cart_details_font_size'] ) && is_numeric( $settings['cart_details_font_size'] ) && (int) $settings['cart_details_font_size'] >= 8
			? (int) $settings['cart_details_font_size']
			: $defaults['cart_details_font_size'];

		return '.personailit-cart-details{--pi-cart-accent:' . $color . ';--pi-cart-font-size:' . $font_size . 'px;}';
	}

	/**
	 * Returns the version string to use when enqueuing an asset.
	 *
	 * In debug mode (WP_DEBUG), uses the file's own filemtime() so any
	 * change during development invalidates the browser cache
	 * immediately. In production, uses the plugin's fixed version
	 * (PERSONAILIT_VERSION), avoiding a filesystem call (filemtime) on
	 * every request — just bump the plugin version when an asset changes.
	 *
	 * @param string $relative_path Path relative to the plugin root.
	 * @return string|int|false
	 */
	private function get_asset_version( $relative_path ) {

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {

			$path = PERSONAILIT_PATH . $relative_path;

			if ( file_exists( $path ) ) {
				return filemtime( $path );
			}
		}

		return PERSONAILIT_VERSION;
	}
}
