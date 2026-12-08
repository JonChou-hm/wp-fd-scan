<?php
/**
 * Storefront assets of the 2.0 engine (docs/redevelopment/PLAN.md Phase 5, §6.4 #11–#12).
 *
 * - Keeps the 1.x handles (`smart-swatch` style and script, `smart-swatch-fontello`) and the
 *   `smart_swatches_settings` script global, which themes and add-ons rely on.
 * - Replaces 1.x's generated inline CSS with static stylesheets plus one `:root` rule of custom
 *   properties (Render\StyleVars). Additional CSS is printed last, unchanged.
 * - "Load assets only where swatches appear": the head only gets the assets on pages that will show
 *   swatches; anything that renders swatches elsewhere (quick view, a block, a shortcode) enqueues them
 *   late through ensure(), so they still work (styles then print in the footer).
 * - "Disable Plugin Default Stylesheet" drops the plugin's stylesheets (Additional CSS still prints).
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Frontend;

use ShapedPlugin\SmartSwatches\Frontend\Render\StyleVars;
use ShapedPlugin\SmartSwatches\Frontend\Render\SwatchRenderer;
use ShapedPlugin\SmartSwatches\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storefront assets.
 */
final class Assets {

	/**
	 * Handle of the static settings-driven stylesheet (also carries the custom properties).
	 */
	const STYLE = 'smart-swatches-frontend';

	/**
	 * Handle of the shop-card own-styles stylesheet.
	 */
	const SHOP_STYLE = 'smart-swatches-shop-styles';

	/**
	 * Blocks that show products (and so may show swatches).
	 */
	const PRODUCT_BLOCKS = array(
		'woocommerce/product-collection',
		'woocommerce/product-template',
		'woocommerce/single-product',
		'woocommerce/related-products',
		'woocommerce/handpicked-products',
		'woocommerce/product-best-sellers',
		'woocommerce/product-category',
		'woocommerce/product-new',
		'woocommerce/product-on-sale',
		'woocommerce/product-top-rated',
		'woocommerce/product-tag',
		'woocommerce/products-by-attribute',
	);

	/**
	 * Blocks whose inner product grids are extras (the empty cart's "New in store", cross-sells),
	 * not a reason to load the assets on every cart or checkout view.
	 */
	const SKIPPED_BLOCKS = array( 'woocommerce/cart', 'woocommerce/checkout', 'woocommerce/mini-cart' );

	/**
	 * Shortcodes that show products.
	 */
	const PRODUCT_SHORTCODES = array( 'products', 'product_page', 'product_category', 'product_attribute', 'recent_products', 'sale_products', 'best_selling_products', 'top_rated_products', 'featured_products' );

	/**
	 * Settings.
	 *
	 * @var Repository
	 */
	private $settings;

	/**
	 * `smart_swatches_settings` data.
	 *
	 * @var callable
	 */
	private $script_data;

	/**
	 * Whether the assets are enqueued for this request.
	 *
	 * @var bool
	 */
	private $enqueued = false;

	/**
	 * Whether swatches rendered before `wp_enqueue_scripts` (block themes).
	 *
	 * @var bool
	 */
	private $requested = false;

	/**
	 * Constructor.
	 *
	 * @param Repository $settings    Settings.
	 * @param callable   $script_data Returns the `smart_swatches_settings` array (built by Frontend, as in 1.x).
	 */
	public function __construct( Repository $settings, callable $script_data ) {
		$this->settings    = $settings;
		$this->script_data = $script_data;
	}

	/**
	 * `wp_enqueue_scripts`: register everything, enqueue where swatches are expected.
	 */
	public function register() {
		$version = SMART_SWATCHES_VERSION;
		$base    = SMART_SWATCHES_URL . 'Frontend/assets/';
		wp_register_style( 'smart-swatch', $base . 'css/style.min.css', array(), $version );
		wp_register_style( 'smart-swatch-fontello', $base . 'css/fontello.min.css', array(), $version );
		wp_register_script( 'smart-swatch', $base . 'js/scripts.min.js', array( 'jquery', 'wc-add-to-cart-variation' ), $version, true );

		// Shop own styles load between the 1.x base and the settings stylesheet, where 1.x generated them.
		$this->register_build_style( self::SHOP_STYLE, 'frontend/shop-styles', array( 'smart-swatch' ) );
		$this->register_build_style( self::STYLE, 'frontend/swatches', array( 'smart-swatch' ) );
		// 2.0 features (neutral for 1.x values) after the 1.x port; the 2.0 look last.
		$this->register_build_style( 'smart-swatches-features', 'frontend/features', array( self::STYLE ) );
		$this->register_build_style( 'smart-swatches-look', 'frontend/look-v2', array( 'smart-swatches-features' ) );

		if ( $this->requested || ! $this->settings->get( 'load_assets_conditionally' ) || $this->expected_here() ) {
			$this->enqueue();
		}
	}

	/**
	 * Enqueue now, unless already done. Called again by whatever renders swatches, so a page the
	 * conditions did not foresee still gets working swatches.
	 */
	public function ensure() {
		if ( $this->enqueued ) {
			return;
		}
		if ( did_action( 'wp_enqueue_scripts' ) ) {
			$this->enqueue();
		} else {
			// Block themes render the page before wp_head: enqueue with everything else then.
			$this->requested = true;
		}
	}

	/**
	 * Enqueue styles, script and data.
	 */
	private function enqueue() {
		$this->enqueued = true;

		if ( ! $this->settings->get( 'disable_default_stylesheet' ) ) {
			wp_enqueue_style( 'smart-swatch' );
			wp_enqueue_style( 'smart-swatch-fontello' );
			if ( ! $this->settings->get( 'shop_use_product_styles' ) ) {
				wp_enqueue_style( self::SHOP_STYLE );
			}
			wp_enqueue_style( self::STYLE );
			wp_add_inline_style( self::STYLE, ( new StyleVars( $this->settings ) )->css() );
			wp_enqueue_style( 'smart-swatches-features' );
			if ( 'v2' === $this->settings->get( 'storefront_look' ) ) {
				wp_enqueue_style( 'smart-swatches-look' );
			}
		}

		$additional = trim( (string) $this->settings->get( 'additional_css' ) );
		if ( '' !== $additional ) {
			// Printed unchanged (1.x squeezed it through a minifier, which could break strings in it).
			// After every plugin stylesheet, so it can override them.
			$handle = $this->settings->get( 'disable_default_stylesheet' ) ? 'smart-swatches-additional' : ( 'v2' === $this->settings->get( 'storefront_look' ) ? 'smart-swatches-look' : 'smart-swatches-features' );
			if ( 'smart-swatches-additional' === $handle ) {
				wp_register_style( $handle, false, array(), SMART_SWATCHES_VERSION );
				wp_enqueue_style( $handle );
			}
			// `</style` can't end the style block (values migrated from 1.x or the free plugin skip the 2.0
			// sanitizer, and wp_add_inline_style() only strips a whole <style>…</style> pair).
			wp_add_inline_style( $handle, preg_replace( '#</(style)#i', '<\\\\/$1', $additional ) );
		}

		// 2.0 display styles first: in the 2.0 look they claim the swatch rows before the 1.x script
		// builds its own sliders, accordions and scroll boxes (resources/js/frontend/display.js).
		$this->enqueue_build_script( 'display', array( 'jquery' ) );
		wp_enqueue_script( 'smart-swatch' );
		wp_localize_script( 'smart-swatch', 'smart_swatches_settings', call_user_func( $this->script_data ) );
		// Keyboard/ARIA states and shop card behaviour (run after the 1.x script).
		foreach ( array( 'a11y', 'cards' ) as $entry ) {
			$this->enqueue_build_script( $entry, array( 'smart-swatch' ) );
		}
		if ( $this->settings->get( 'tooltips_enabled' ) ) {
			// The live preview's tooltip, in place of the 1.x one (after the 1.x script, which still adds it).
			$this->enqueue_build_script( 'tooltips', array( 'smart-swatch' ) );
			wp_add_inline_script( 'smart-swatches-tooltips', 'window.smartSwatchesTooltip = ' . wp_json_encode( $this->tooltip_data(), JSON_HEX_TAG ) . ';', 'before' );
		}
	}

	/**
	 * Tooltip settings for the tooltip script (the keys the live preview reads from the draft).
	 *
	 * @return array
	 */
	private function tooltip_data() {
		$data = array();
		foreach ( array( 'tooltip_position', 'tooltip_effect', 'tooltip_text_color', 'tooltip_background', 'tooltip_font_size', 'tooltip_max_width', 'tooltip_image_size', 'tooltip_image_padding' ) as $key ) {
			$data[ $key ] = $this->settings->get( $key );
		}
		// The size's real box (sites can change Thumbnail and Medium in Settings › Media).
		$data['tooltip_image_box'] = SwatchRenderer::image_box( $data['tooltip_image_size'] );
		return $data;
	}

	/**
	 * Enqueue a compiled storefront script from build/frontend/.
	 *
	 * @param string $entry Entry name.
	 * @param array  $deps  Dependencies.
	 */
	private function enqueue_build_script( $entry, array $deps ) {
		$asset = SMART_SWATCHES_PATH . 'build/frontend/' . $entry . '.asset.php';
		if ( is_readable( $asset ) ) {
			$meta   = require $asset;
			$handle = 'smart-swatches-' . $entry;
			// The bundle's own dependencies too (wp-i18n for display.js's "Show all" / "Previous"), with its
			// translations.
			$deps = array_values( array_unique( array_merge( isset( $meta['dependencies'] ) ? $meta['dependencies'] : array(), $deps ) ) );
			wp_enqueue_script( $handle, plugins_url( 'build/frontend/' . $entry . '.js', SMART_SWATCHES_FILE ), $deps, $meta['version'], true );
			if ( in_array( 'wp-i18n', $deps, true ) ) {
				wp_set_script_translations( $handle, 'smart-swatches', SMART_SWATCHES_PATH . 'languages' );
			}
		}
	}

	/**
	 * `body_class`: layout and look classes (Render\StyleVars::body_classes()), and `ssw-block-theme`
	 * for block themes, whose WooCommerce stylesheet restyles the cards' variations table (features.scss).
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public function body_class( $classes ) {
		$classes = array_merge( $classes, ( new StyleVars( $this->settings ) )->body_classes() );
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			$classes[] = 'ssw-block-theme';
		}
		return $classes;
	}

	/**
	 * Register a compiled stylesheet from build/ (RTL variant included).
	 *
	 * @param string $handle Handle.
	 * @param string $entry  Entry name.
	 * @param array  $deps   Dependencies.
	 */
	private function register_build_style( $handle, $entry, array $deps ) {
		$asset   = SMART_SWATCHES_PATH . 'build/' . $entry . '.asset.php';
		$version = is_readable( $asset ) ? ( require $asset )['version'] : SMART_SWATCHES_VERSION;
		wp_register_style( $handle, plugins_url( 'build/' . $entry . '.css', SMART_SWATCHES_FILE ), $deps, $version );
		wp_style_add_data( $handle, 'rtl', 'replace' );
	}

	/**
	 * Whether this request is expected to show swatches.
	 *
	 * @return bool
	 */
	private function expected_here() {
		$shop = (bool) $this->settings->get( 'shop_swatches_enabled' );
		$load = is_product()
			|| ( $shop && ( is_shop() || is_product_taxonomy() ) )
			|| ( $shop && is_singular() && $this->content_has_products() );

		/**
		 * Filter whether the storefront assets load on this request when "Load assets only where
		 * swatches appear" is on. Pages that render swatches anyway still get them, later.
		 *
		 * @since 2.0.0
		 *
		 * @param bool $load Load.
		 */
		return (bool) apply_filters( 'smart_swatches_enqueue_conditions', $load );
	}

	/**
	 * Whether the current post shows products (WooCommerce product blocks or shortcodes).
	 *
	 * Only blocks that show products count: Cart, Checkout, My Account and the other WooCommerce
	 * blocks never render swatches. Pages this misses (product grids in synced patterns or inside the
	 * cart, third-party blocks) still get the assets through ensure() when swatches render, or through
	 * `smart_swatches_enqueue_conditions`.
	 *
	 * @return bool
	 */
	private function content_has_products() {
		$post = get_post();
		if ( ! $post ) {
			return false;
		}
		$content = (string) $post->post_content;
		foreach ( self::PRODUCT_SHORTCODES as $shortcode ) {
			if ( has_shortcode( $content, $shortcode ) ) {
				return true;
			}
		}
		return false !== strpos( $content, '<!-- wp:woocommerce/' ) && $this->blocks_have_products( parse_blocks( $content ) );
	}

	/**
	 * Whether parsed blocks hold a product block outside the cart and checkout.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return bool
	 */
	private function blocks_have_products( array $blocks ) {
		foreach ( $blocks as $block ) {
			$name = (string) $block['blockName'];
			if ( in_array( $name, self::SKIPPED_BLOCKS, true ) ) {
				continue;
			}
			// The older Products block is a core/query variation.
			if ( in_array( $name, self::PRODUCT_BLOCKS, true )
				|| ( 'core/query' === $name && isset( $block['attrs']['namespace'] ) && 'woocommerce/product-query' === $block['attrs']['namespace'] ) ) {
				return true;
			}
			if ( ! empty( $block['innerBlocks'] ) && $this->blocks_have_products( $block['innerBlocks'] ) ) {
				return true;
			}
		}
		return false;
	}
}
