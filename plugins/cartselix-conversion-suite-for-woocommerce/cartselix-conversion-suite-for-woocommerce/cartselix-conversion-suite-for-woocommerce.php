<?php
/**
 * Plugin Name:       Cartselix Conversion Suite for WooCommerce
 * Plugin URI:        https://cartselix.pages.dev/
 * Description:       Modular conversion, slide cart drawer, volume quantity breaks, product bundles, photo reviews, Schema.org JSON-LD, and GDPR consent bar suite for WooCommerce.
 * Version:           1.3.1
 * Author:            Utkarsh Yadav
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cartselix-conversion-suite-for-woocommerce
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 *
 * @package Cartselix_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CARTSELIX_VERSION', '1.3.1' );
define( 'CARTSELIX_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CARTSELIX_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CARTSELIX_OPTION_KEY', 'cartselix_suite_settings' );

// WordPress.org directory edition: zero bundled commercial SDKs or external telemetry.

/**
 * Clean up plugin options, transients, and scheduled hooks upon uninstallation.
 */
function cartselix_uninstall_cleanup() {
	delete_option( 'cartselix_suite_settings' );
	delete_option( 'cartselix_captured_leads' );
	delete_transient( 'cartselix_recent_orders' );
	wp_clear_scheduled_hook( 'cartselix_send_review_email' );
}

/**
 * Add direct Settings link on the WordPress Plugins administration screen.
 */
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$settings_link  = '<a href="' . esc_url( admin_url( 'admin.php?page=cartselix-suite' ) ) . '">' . esc_html__( 'Settings', 'cartselix-conversion-suite-for-woocommerce' ) . '</a>';
		$concierge_link = '<a href="' . esc_url( 'https://cartselix.pages.dev/#pricing' ) . '" target="_blank" rel="noopener noreferrer" style="font-weight:600;color:#05603a;">' . esc_html__( 'Pro Concierge', 'cartselix-conversion-suite-for-woocommerce' ) . '</a>';
		array_unshift( $links, $settings_link, $concierge_link );
		return $links;
	}
);

add_filter(
	'plugin_row_meta',
	function ( $links, $file ) {
		if ( plugin_basename( __FILE__ ) === $file ) {
			$links[] = '<a href="' . esc_url( 'https://cartselix.pages.dev/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Docs & Live Demo', 'cartselix-conversion-suite-for-woocommerce' ) . '</a>';
			$links[] = '<a href="' . esc_url( 'https://wordpress.org/support/plugin/cartselix-conversion-suite-for-woocommerce/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support Forum', 'cartselix-conversion-suite-for-woocommerce' ) . '</a>';
			$links[] = '<a href="' . esc_url( 'https://wordpress.org/support/plugin/cartselix-conversion-suite-for-woocommerce/reviews/#new-post' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Rate Plugin', 'cartselix-conversion-suite-for-woocommerce' ) . '</a>';
		}
		return $links;
	},
	10,
	2
);

/**
 * Declare WooCommerce HPOS (High-Performance Order Storage) compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'cartselix_send_review_email' );
	}
);

require_once CARTSELIX_PLUGIN_DIR . 'includes/class-cartselix-risk-scanner.php';
require_once CARTSELIX_PLUGIN_DIR . 'includes/class-cartselix-discounts.php';
require_once CARTSELIX_PLUGIN_DIR . 'includes/class-cartselix-reviews-schema.php';
require_once CARTSELIX_PLUGIN_DIR . 'includes/class-cartselix-woo-bridge.php';
require_once CARTSELIX_PLUGIN_DIR . 'admin/admin-dashboard.php';

/**
 * Return structured 40-module catalog metadata for the admin suite.
 *
 * @return array<string, array<string, mixed>>
 */
function cartselix_get_module_catalog() {
	return array(
		'sticky_atc'           => array( 'num' => 1, 'name' => 'Sticky Add-to-Cart Bar', 'cat' => 'conversion', 'tier' => 'free', 'impact' => 'Product Bar', 'desc' => 'Keeps a clean instant purchase bar pinned on scroll across desktop and mobile.' ),
		'slide_cart_drawer'    => array( 'num' => 2, 'name' => 'Slide-Out Smart Cart Drawer', 'cat' => 'conversion', 'tier' => 'core', 'impact' => 'AJAX Drawer', 'desc' => 'Instant side cart drawer with quantity controls, subtotals, shipping estimator, and reward milestones.' ),
		'countdown_timer'      => array( 'num' => 3, 'name' => 'Promotional Offer Countdown', 'cat' => 'conversion', 'tier' => 'free', 'impact' => 'Product Timer', 'desc' => 'Tabular ticking offer countdown timer placed cleanly inside product summaries.' ),
		'stock_scarcity'       => array( 'num' => 4, 'name' => 'Managed Low-Stock Meter', 'cat' => 'conversion', 'tier' => 'free', 'impact' => 'Stock Meter', 'desc' => 'Displays remaining units when WooCommerce product stock management is enabled and below your threshold.' ),
		'announcement_bar'     => array( 'num' => 5, 'name' => 'Free Shipping & Promo Top Bar', 'cat' => 'conversion', 'tier' => 'free', 'impact' => 'Top Banner', 'desc' => 'Full-width top announcement bar with configurable message and featured coupon code.' ),
		'spin_wheel'           => array( 'num' => 6, 'name' => 'Interactive Coupon Prize Wheel', 'cat' => 'conversion', 'tier' => 'core', 'impact' => 'Email Opt-In', 'desc' => 'Opt-in discount wheel capturing shopper email leads before applying your featured coupon code.' ),
		'exit_intent'          => array( 'num' => 7, 'name' => 'Exit-Intent Coupon Modal', 'cat' => 'conversion', 'tier' => 'core', 'impact' => 'Exit Modal', 'desc' => 'Detects desktop cursor exit movement and presents a 1-click store coupon offer.' ),
		'trust_badges'         => array( 'num' => 8, 'name' => 'Checkout Security & Payment Seals', 'cat' => 'conversion', 'tier' => 'free', 'impact' => 'Summary Badges', 'desc' => 'Clean SSL, guarantee, and payment method badges rendered below the product summary.' ),
		'sales_popups'         => array( 'num' => 9, 'name' => 'Recent Order Notification Toast', 'cat' => 'conversion', 'tier' => 'core', 'impact' => 'Real Orders', 'desc' => 'Displays genuine completed or processing WooCommerce orders in a subtle corner toast.' ),
		'currency_switcher'    => array( 'num' => 10, 'name' => 'Multi-Currency Price Switcher', 'cat' => 'conversion', 'tier' => 'free', 'impact' => 'Price Switch', 'desc' => 'Client-side USD, EUR, GBP, and INR display converter across WooCommerce price elements.' ),
		'size_chart'           => array( 'num' => 11, 'name' => 'CM / Inch Size Guide Modal', 'cat' => 'conversion', 'tier' => 'free', 'impact' => 'Sizing Modal', 'desc' => 'Unit-toggleable metric and imperial sizing chart modal on single product pages.' ),
		'whatsapp_chat'        => array( 'num' => 12, 'name' => 'Direct Click-to-Chat Concierge', 'cat' => 'conversion', 'tier' => 'free', 'impact' => 'Click-to-Chat', 'desc' => 'Optional user-initiated wa.me chat button pre-filled with the current product title.' ),
		'back_to_top'          => array( 'num' => 13, 'name' => 'Quick-Scroll Navigation Pill', 'cat' => 'conversion', 'tier' => 'free', 'impact' => 'Scroll Control', 'desc' => 'One-tap smooth return-to-top button for long product detail and catalog pages.' ),
		'preorder_mode'        => array( 'num' => 14, 'name' => 'Out-of-Stock Pre-Order Mode', 'cat' => 'conversion', 'tier' => 'core', 'impact' => 'Backorders', 'desc' => 'Enables WooCommerce backorders on sold-out items and labels buttons for pre-order checkout.' ),
		'recently_viewed'      => array( 'num' => 15, 'name' => 'Recently Viewed History Strip', 'cat' => 'conversion', 'tier' => 'free', 'impact' => 'History Strip', 'desc' => 'Local browsing history strip helping shoppers revisit recently viewed products.' ),
		'related_slider'       => array( 'num' => 16, 'name' => 'Complementary Cross-Sell Grid', 'cat' => 'conversion', 'tier' => 'core', 'impact' => 'Cross-Sell', 'desc' => 'Catalog-synced complementary product cards with 1-click Quick Add buttons.' ),
		'terms_checkbox'       => array( 'num' => 17, 'name' => 'Cart Terms & Policy Gate', 'cat' => 'conversion', 'tier' => 'core', 'impact' => 'Checkout Gate', 'desc' => 'Requires explicit Terms & Policy checkbox confirmation inside the cart drawer before checkout.' ),
		'instant_search'       => array( 'num' => 18, 'name' => 'Instant Catalog Autocomplete', 'cat' => 'conversion', 'tier' => 'core', 'impact' => 'Live Search', 'desc' => 'Fast in-memory published catalog search dropdown with prices and instant cart add.' ),
		'gdpr_cookie_banner'   => array( 'num' => 19, 'name' => 'EU GDPR & Consent Mode v2 Banner', 'cat' => 'conversion', 'tier' => 'core', 'impact' => 'Consent Mode v2', 'desc' => 'Dispatches gtag consent update signals (ad_storage, analytics_storage, ad_user_data, ad_personalization).' ),
		'tab_title_blinker'    => array( 'num' => 20, 'name' => 'Inactive Tab Cart Reminder', 'cat' => 'conversion', 'tier' => 'core', 'impact' => 'Tab Reminder', 'desc' => 'Updates the browser tab title when shoppers switch tabs with items in cart.' ),
		'quantity_breaks'      => array( 'num' => 21, 'name' => 'Tiered Volume Quantity Breaks', 'cat' => 'aov', 'tier' => 'core', 'impact' => 'Checkout Fee', 'desc' => 'Interactive 1x / 2x / 3x tiered pricing selector synced with WooCommerce checkout cart fees.' ),
		'fbt_bundles'          => array( 'num' => 22, 'name' => 'Frequently Bought Together Bundle', 'cat' => 'aov', 'tier' => 'core', 'impact' => 'Bundle Rule', 'desc' => 'Checkable multi-item bundle widget adding selected products with automatic checkout fee savings.' ),
		'bogo_deals'           => array( 'num' => 23, 'name' => 'BOGO Buy-X-Get-Y Engine', 'cat' => 'aov', 'tier' => 'core', 'impact' => 'BOGO Fee', 'desc' => 'Automatic Buy 1 Get 1 discounted rule synchronized with server-side WooCommerce cart fees.' ),
		'free_gift_bar'        => array( 'num' => 24, 'name' => 'Free Gift Unlock Progress Bar', 'cat' => 'aov', 'tier' => 'core', 'impact' => 'Gift Progress', 'desc' => 'Displays progress toward unlocking a bonus gift once cart subtotal crosses your threshold.' ),
		'post_purchase_upsell' => array( 'num' => 25, 'name' => '1-Click Checkout Order Bump', 'cat' => 'aov', 'tier' => 'core', 'impact' => 'Order Bump', 'desc' => 'Presents an optional 50%-off add-on offer synced into WooCommerce checkout fees.' ),
		'tiered_cart_rewards'  => array( 'num' => 26, 'name' => '3-Tier Cart Milestone Tracker', 'cat' => 'aov', 'tier' => 'core', 'impact' => 'Goal Tracker', 'desc' => 'Progressive cart bar tracking Free Shipping, 10% Milestone Discount, and Bonus Gift thresholds.' ),
		'cart_reserved_timer'  => array( 'num' => 27, 'name' => 'Cart Reservation Countdown', 'cat' => 'aov', 'tier' => 'core', 'impact' => 'Drawer Timer', 'desc' => 'Displays a 10-minute reservation countdown inside the slide-out cart drawer.' ),
		'skip_to_checkout'     => array( 'num' => 28, 'name' => 'Express Direct Checkout Button', 'cat' => 'aov', 'tier' => 'core', 'impact' => 'Direct Checkout', 'desc' => 'One-click express checkout button syncing selected items directly to WooCommerce checkout.' ),
		'shipping_calculator'  => array( 'num' => 29, 'name' => 'In-Drawer Shipping Estimator', 'cat' => 'aov', 'tier' => 'core', 'impact' => 'ZIP Estimator', 'desc' => 'Postal/ZIP shipping threshold estimator embedded inside the slide-out cart drawer.' ),
		'custom_badges'        => array( 'num' => 30, 'name' => 'Product Merchandising Badges', 'cat' => 'aov', 'tier' => 'free', 'impact' => 'Summary Pills', 'desc' => 'Clean Bestseller, Flash Offer, and Featured labels rendered above product summaries.' ),
		'photo_reviews'        => array( 'num' => 31, 'name' => 'Customer Star Reviews Grid', 'cat' => 'reviews', 'tier' => 'core', 'impact' => 'WP Moderation', 'desc' => 'Displays approved WooCommerce product reviews and submits new reviews to WordPress moderation.' ),
		'csv_review_importer'  => array( 'num' => 32, 'name' => 'Bulk CSV Review Importer', 'cat' => 'reviews', 'tier' => 'core', 'impact' => 'Admin Importer', 'desc' => 'Admin importer storing standard 4-column CSV reviews strictly as unverified WooCommerce comments.' ),
		'auto_review_request'  => array( 'num' => 33, 'name' => 'Post-Order Review Request Email', 'cat' => 'reviews', 'tier' => 'core', 'impact' => 'WP-Cron Email', 'desc' => 'Schedules an automated wp_mail() review invitation 3 days after WooCommerce order completion.' ),
		'review_carousel'      => array( 'num' => 34, 'name' => 'Customer Testimonial Carousel', 'cat' => 'reviews', 'tier' => 'core', 'impact' => 'Review Slider', 'desc' => 'Compact highlight slider populated from approved WooCommerce product reviews.' ),
		'product_qa'           => array( 'num' => 35, 'name' => 'Interactive Customer Q&A Tab', 'cat' => 'reviews', 'tier' => 'core', 'impact' => 'Q&A Accordion', 'desc' => 'Product Q&A accordion storing customer questions on WooCommerce product post meta.' ),
		'jsonld_rich_snippets' => array( 'num' => 36, 'name' => 'Product Schema.org JSON-LD', 'cat' => 'reviews', 'tier' => 'core', 'impact' => 'JSON-LD Schema', 'desc' => 'Outputs Schema.org Product, Brand, Offer, and AggregateRating markup when approved reviews exist.' ),
		'wishlist_drawer'      => array( 'num' => 37, 'name' => 'Save-for-Later Wishlist Drawer', 'cat' => 'boosters', 'tier' => 'free', 'impact' => 'Wishlist Panel', 'desc' => 'Persistent wishlist save toggle and slide-out drawer with 1-click Move to Cart.' ),
		'back_in_stock_alert'  => array( 'num' => 38, 'name' => 'Back-in-Stock Waitlist Capture', 'cat' => 'boosters', 'tier' => 'core', 'impact' => 'Waitlist Meta', 'desc' => 'Captures shopper restock alert emails onto sold-out WooCommerce product metadata.' ),
		'ai_seo_meta'          => array( 'num' => 39, 'name' => 'Missing Alt-Text & Meta Fallback', 'cat' => 'boosters', 'tier' => 'core', 'impact' => 'Image Alt/Meta', 'desc' => 'Populates empty product image alt attributes and missing page meta descriptions.' ),
		'click_analytics'      => array( 'num' => 40, 'name' => 'Local Conversion Counter', 'cat' => 'boosters', 'tier' => 'core', 'impact' => 'Local Counter', 'desc' => 'Cookie-free browser counter tracking Views, Add-to-Cart, Bundles, Upsells, and Checkouts.' ),
	);
}

/**
 * Return free hook feature IDs (12 core modules enabled on fresh install).
 *
 * @return string[]
 */
function cartselix_get_free_feature_ids() {
	return array(
		'sticky_atc', 'countdown_timer', 'stock_scarcity', 'announcement_bar',
		'trust_badges', 'currency_switcher', 'size_chart', 'whatsapp_chat',
		'back_to_top', 'recently_viewed', 'custom_badges', 'wishlist_drawer',
	);
}

/**
 * Return default 40-feature map.
 *
 * @return array<string, bool>
 */
function cartselix_get_default_features() {
	$free    = cartselix_get_free_feature_ids();
	$catalog = cartselix_get_module_catalog();
	$out     = array();
	foreach ( array_keys( $catalog ) as $id ) {
		$out[ $id ] = in_array( $id, $free, true );
	}
	return $out;
}

// All 40 modules are unlocked natively in the WordPress.org edition.

/**
 * Retrieve sanitized plugin settings merged with defaults.
 *
 * @return array<string, mixed>
 */
function cartselix_get_settings() {
	$saved    = get_option( CARTSELIX_OPTION_KEY, array() );
	$defaults = array(
		'promo_text'          => 'Free Shipping over $75 · Save 20% Today',
		'coupon_code'         => 'CART20',
		'qty2_discount_pct'   => 10,
		'qty3_discount_pct'   => 20,
		'bogo_discount_pct'   => 50,
		'fbt_discount_pct'    => 15,
		'free_ship_goal'      => 75,
		'tier_disc_goal'      => 120,
		'free_gift_goal'      => 100,
		'goal_gift_threshold' => 150,
		'countdown_minutes'   => 135,
		'low_stock_threshold' => 4,
		'whatsapp'            => '',
		'gdpr_text'           => 'Cookies & Consent Mode v2 help personalize your shopping experience.',
		'accent_color'        => '#0e0f0c',
		'features'            => cartselix_get_default_features(),
	);
	$merged             = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	$merged['features'] = wp_parse_args(
		isset( $saved['features'] ) && is_array( $saved['features'] ) ? $saved['features'] : array(),
		$defaults['features']
	);

	return $merged;
}

/**
 * Enqueue lightweight storefront core assets only on relevant WooCommerce storefront views.
 */
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_admin() ) {
			return;
		}
		if ( ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_account_page' ) && is_account_page() ) ) {
			return;
		}

		$is_product_page = function_exists( 'is_product' ) && is_product();
		$is_woo_context  = $is_product_page || ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) || ( function_exists( 'is_cart' ) && is_cart() ) || is_front_page();
		if ( ! $is_woo_context ) {
			return;
		}

		wp_enqueue_style( 'cartselix-core', CARTSELIX_PLUGIN_URL . 'assets/cartselix-core.css', array(), CARTSELIX_VERSION );
		wp_enqueue_script( 'cartselix-core', CARTSELIX_PLUGIN_URL . 'assets/cartselix-core.js', array(), CARTSELIX_VERSION, true );

		$settings   = cartselix_get_settings();
		$accent_hex = sanitize_hex_color( $settings['accent_color'] );
		if ( $accent_hex ) {
			wp_add_inline_style( 'cartselix-core', ':root{--vb-p:' . $accent_hex . ';}' );
		}

		$prod_id_int = 0;
		$prod_id     = '';
		$prod_title  = '';
		$prod_price  = 0.0;
		$is_oos      = false;
		$stock_qty   = null;

		if ( $is_product_page ) {
			$cartselix_product = isset( $GLOBALS['product'] ) && is_a( $GLOBALS['product'], 'WC_Product' )
				? $GLOBALS['product']
				: ( function_exists( 'wc_get_product' ) ? wc_get_product( get_queried_object_id() ) : null );
			if ( is_a( $cartselix_product, 'WC_Product' ) ) {
				$prod_id_int = (int) $cartselix_product->get_id();
				$prod_id     = (string) $prod_id_int;
				$prod_title  = wp_strip_all_tags( $cartselix_product->get_name() );
				$prod_price  = (float) $cartselix_product->get_price();
				$is_oos      = ! $cartselix_product->is_in_stock();
				if ( $cartselix_product->managing_stock() && null !== $cartselix_product->get_stock_quantity() ) {
					$stock_qty = (int) $cartselix_product->get_stock_quantity();
				}
			}
		}

		$config = array(
			'isDemo'            => false,
			'isProductPage'     => $is_product_page && $prod_id_int > 0,
			'syncLocalStorage'  => false,
			'productId'         => $prod_id,
			'productTitle'      => $prod_title,
			'productPrice'      => $prod_price,
			'outOfStock'        => $is_oos,
			'stockQty'          => $stock_qty,
			'promoText'         => $settings['promo_text'],
			'couponCode'        => $settings['coupon_code'],
			'qty2Pct'           => (int) $settings['qty2_discount_pct'],
			'qty3Pct'           => (int) $settings['qty3_discount_pct'],
			'bogoPct'           => (int) $settings['bogo_discount_pct'],
			'fbtPct'            => (int) $settings['fbt_discount_pct'],
			'whatsapp'          => $settings['whatsapp'],
			'gdprText'          => $settings['gdpr_text'],
			'countdownSec'      => max( 60, (int) $settings['countdown_minutes'] * 60 ),
			'lowStockLeft'      => max( 1, (int) $settings['low_stock_threshold'] ),
			'freeShipThreshold' => (float) $settings['free_ship_goal'],
			'tierOffThreshold'  => (float) $settings['tier_disc_goal'],
			'freeGiftThreshold' => (float) $settings['free_gift_goal'],
			'goalGiftThreshold' => (float) $settings['goal_gift_threshold'],
			'storeCurrency'     => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
			'checkoutUrl'       => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/checkout/' ),
			'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
			'cartNonce'         => wp_create_nonce( 'cartselix_storefront_nonce' ),
			'catalog'           => Cartselix_Woo_Bridge::get_live_catalog(),
			'liveReviews'       => Cartselix_Woo_Bridge::get_live_reviews( $prod_id_int ),
			'liveQa'            => Cartselix_Woo_Bridge::get_live_qa( $prod_id_int ),
			'recentOrders'      => Cartselix_Woo_Bridge::get_recent_orders(),
			'features'          => $settings['features'],
		);

		wp_localize_script( 'cartselix-core', 'CARTSELIX_CONFIG', $config );
	}
);

add_action(
	'woocommerce_single_product_summary',
	function () {
		echo '<div id="vb-product-meta"></div><div id="vb-actions-slot"></div>';
	},
	25
);

add_action(
	'woocommerce_after_single_product_summary',
	function () {
		echo '<div id="vb-catalog-anchor"></div><div id="vb-reviews-anchor"></div>';
	},
	15
);

Cartselix_Discounts::init();
Cartselix_Reviews_Schema::init();
Cartselix_Woo_Bridge::init();
