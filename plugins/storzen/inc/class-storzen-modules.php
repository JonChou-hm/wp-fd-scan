<?php
/**
 * Storzen Modules — Registry & Manager
 *
 * Defines all available modules.
 * Handles toggle-based enable/disable from admin panel.
 * Loads each module's class file only when enabled.
 *
 * @package storzen
 * @since   1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Storzen_Modules' ) ) {

	class Storzen_Modules {

		/** @var static */
		private static $instance = null;

		/** @var string Option key for module states */
		const OPTION_KEY = 'storzen_modules_settings';

		/**
		 * All available modules definition.
		 * 
		 * Structure:
		 *   'module_key' => [
		 *       'label'       => string  — Display name in admin
		 *       'description' => string  — Tooltip / info text
		 *       'default'     => bool    — Enabled by default?
		 *       'class_file'  => string  — Relative path from STORZEN_INC
		 *       'class_name'  => string  — PHP class to instantiate after load
		 *       'has_settings'=> bool    — Shows gear icon with sub-settings?
		 *       'settings'    => array   — Sub-settings fields (key => [type, label, default, options])
		 *   ]
		 *
		 * @return array
		 */
		public static function get_module_definitions() {
			// Building the registry runs ~hundreds of translation calls, and it is
			// queried by is_enabled() for every module. Cache it per request, but
			// only once translations can be loaded safely (after `init`).
			static $cache = array();

			if ( ! did_action( 'init' ) ) {
				return self::build_module_definitions();
			}

			$locale = get_locale();
			if ( ! isset( $cache[ $locale ] ) ) {
				$cache[ $locale ] = self::build_module_definitions();
			}

			return $cache[ $locale ];
		}

		/**
		 * Builds the (uncached) module registry. Use get_module_definitions().
		 *
		 * @return array
		 */
		private static function build_module_definitions() {
			return array(

				// ── FREE MODULES ────────────────────────────────────────────

				'variation_swatches' => array(
					'label'        => __( 'Variation Swatches', 'storzen' ),
					'description'  => __( 'Show color, image, or button swatches for product variations instead of plain dropdowns — proven to lift conversion on variable products.', 'storzen' ),
					'default'      => false,
					'class_file'   => '/modules/class-storzen-module-variation-swatches.php',
					'class_name'   => 'Storzen_Module_Variation_Swatches',
					'has_settings' => true,
					'tabs'         => array(
						'general'  => __( 'General', 'storzen' ),
						'display'  => __( 'Display', 'storzen' ),
						'behavior' => __( 'Behavior', 'storzen' ),
					),
					'settings'     => array(

						// ── General ────────────────────────────────────────
						'swatch_type' => array(
							'type'        => 'select',
							'tab'         => 'general',
							'label'       => __( 'Default Swatch Type', 'storzen' ),
							'description' => __( 'Used for attributes that don\'t have a swatch defined at the attribute level.', 'storzen' ),
							'default'     => 'color',
							'options'     => array(
								'auto'   => __( 'Auto (use attribute setting)', 'storzen' ),
								'color'  => __( 'Color Swatch', 'storzen' ),
								'image'  => __( 'Image Swatch', 'storzen' ),
								'button' => __( 'Button / Label', 'storzen' ),
							),
						),
						'show_on' => array(
							'type'        => 'multi_select',
							'tab'         => 'general',
							'label'       => __( 'Show Swatches On', 'storzen' ),
							'description' => __( 'Pick the locations where swatches should replace dropdowns.', 'storzen' ),
							'default'     => array( 'single', 'shop' ),
							'options'     => array(
								'single'     => __( 'Single Product Page', 'storzen' ),
								'shop'       => __( 'Shop / Category Pages', 'storzen' ),
								'quick_view' => __( 'Quick View Modal', 'storzen' ),
								'cart'       => __( 'Cart / Mini Cart', 'storzen' ),
							),
						),
						'show_label' => array(
							'type'        => 'toggle',
							'tab'         => 'general',
							'label'       => __( 'Show Selected Value Label', 'storzen' ),
							'description' => __( 'Displays text like "Color: Red" next to the swatches.', 'storzen' ),
							'default'     => true,
						),
						'attribute_image_size' => array(
							'type'    => 'select',
							'tab'     => 'general',
							'label'   => __( 'Variation Image Size', 'storzen' ),
							'default' => 'thumbnail',
							'options' => array(
								'thumbnail'    => __( 'Thumbnail (150×150)', 'storzen' ),
								'medium'       => __( 'Medium (300×300)', 'storzen' ),
								'woocommerce_thumbnail' => __( 'WooCommerce Thumbnail', 'storzen' ),
							),
						),

						// ── Display ────────────────────────────────────────
						'swatch_size' => array(
							'type'        => 'number',
							'tab'         => 'display',
							'label'       => __( 'Swatch Size (px)', 'storzen' ),
							'description' => __( 'Width and height of color/image swatches.', 'storzen' ),
							'default'     => 28,
							'min'         => 16,
							'max'         => 80,
						),
						'shape' => array(
							'type'    => 'select',
							'tab'     => 'display',
							'label'   => __( 'Swatch Shape', 'storzen' ),
							'default' => 'rounded',
							'options' => array(
								'square'  => __( 'Square', 'storzen' ),
								'rounded' => __( 'Rounded Square', 'storzen' ),
								'circle'  => __( 'Circle', 'storzen' ),
							),
						),
						'spacing' => array(
							'type'        => 'number',
							'tab'         => 'display',
							'label'       => __( 'Spacing Between Swatches (px)', 'storzen' ),
							'default'     => 6,
							'min'         => 0,
							'max'         => 30,
						),
						'selected_style' => array(
							'type'    => 'select',
							'tab'     => 'display',
							'label'   => __( 'Selected Indicator Style', 'storzen' ),
							'default' => 'border',
							'options' => array(
								'border'    => __( 'Outline Border', 'storzen' ),
								'checkmark' => __( 'Checkmark Overlay', 'storzen' ),
								'shadow'    => __( 'Soft Shadow Glow', 'storzen' ),
								'border_check' => __( 'Border + Checkmark', 'storzen' ),
							),
						),
						'accent_color' => array(
							'type'        => 'color',
							'tab'         => 'display',
							'label'       => __( 'Selected / Hover Color', 'storzen' ),
							'description' => __( 'Used for the border, checkmark, and hover state.', 'storzen' ),
							'default'     => '#FF3636',
						),
						'show_tooltip' => array(
							'type'    => 'toggle',
							'tab'     => 'display',
							'label'   => __( 'Show Tooltip on Hover', 'storzen' ),
							'default' => true,
						),
						'tooltip_position' => array(
							'type'    => 'select',
							'tab'     => 'display',
							'label'   => __( 'Tooltip Position', 'storzen' ),
							'default' => 'top',
							'options' => array(
								'top'    => __( 'Above Swatch', 'storzen' ),
								'bottom' => __( 'Below Swatch', 'storzen' ),
							),
						),

						// ── Behavior ───────────────────────────────────────
						'out_of_stock_style' => array(
							'type'        => 'select',
							'tab'         => 'behavior',
							'label'       => __( 'Out-of-Stock Variations', 'storzen' ),
							'description' => __( 'How to handle swatches whose variation is sold out.', 'storzen' ),
							'default'     => 'crossed',
							'options'     => array(
								'crossed' => __( 'Show with Diagonal Strike-Through', 'storzen' ),
								'faded'   => __( 'Fade to 40% Opacity', 'storzen' ),
								'hide'    => __( 'Hide Completely', 'storzen' ),
								'none'    => __( 'No Visual Change', 'storzen' ),
							),
						),
						'auto_select_first' => array(
							'type'        => 'toggle',
							'tab'         => 'behavior',
							'label'       => __( 'Auto-Select First Available Variation', 'storzen' ),
							'description' => __( 'Customers see a price and add-to-cart immediately instead of having to click swatches first.', 'storzen' ),
							'default'     => true,
						),
						'update_main_image' => array(
							'type'        => 'toggle',
							'tab'         => 'behavior',
							'label'       => __( 'Update Main Product Image on Click', 'storzen' ),
							'description' => __( 'When a swatch is clicked on shop cards, the card image switches to that variation.', 'storzen' ),
							'default'     => true,
						),
						'show_price_change' => array(
							'type'        => 'toggle',
							'tab'         => 'behavior',
							'label'       => __( 'Animate Price on Variation Change', 'storzen' ),
							'description' => __( 'Fades the price when a different variation is selected.', 'storzen' ),
							'default'     => true,
						),

					),
				),

				'sale_notification' => array(
					'label'        => __( 'Sale Notification', 'storzen' ),
					'description'  => __( 'Show live purchase popups (social proof) using real WooCommerce orders or virtual data.', 'storzen' ),
					'default'      => false,
					'class_file'   => '/modules/class-storzen-module-sale-notification.php',
					'class_name'   => 'Storzen_Module_Sale_Notification',
					'has_settings' => true,
					'tabs'         => array(
						'general' => __( 'General', 'storzen' ),
						'timing'  => __( 'Timing', 'storzen' ),
						'display' => __( 'Display', 'storzen' ),
					),
					'settings'     => array(

						'message' => array(
							'type'        => 'text',
							'tab'         => 'general',
							'label'       => __( 'Notification Message', 'storzen' ),
							'description' => __( 'Placeholders: {name}, {city}, {country}, {product}, {time}', 'storzen' ),
							'default'     => '{name} from {city} purchased {product}',
						),

						'position' => array(
							'type'    => 'select',
							'tab'     => 'general',
							'label'   => __( 'Notification Position', 'storzen' ),
							'default' => 'bottom-left',
							'options' => array(
								'bottom-left'  => __( 'Bottom Left', 'storzen' ),
								'bottom-right' => __( 'Bottom Right', 'storzen' ),
								'top-left'     => __( 'Top Left', 'storzen' ),
								'top-right'    => __( 'Top Right', 'storzen' ),
							),
						),

						'data_source' => array(
							'type'        => 'select',
							'tab'         => 'general',
							'label'       => __( 'Data Source', 'storzen' ),
							'description' => __( 'Virtual mode is GDPR-safe — no real customer data is shown.', 'storzen' ),
							'default'     => 'real',
							'options'     => array(
								'real'    => __( 'Real Orders Only', 'storzen' ),
								'virtual' => __( 'Virtual (Generated)', 'storzen' ),
								'mixed'   => __( 'Mixed (Real + Virtual)', 'storzen' ),
							),
						),

						'lookback_days' => array(
							'type'        => 'number',
							'tab'         => 'general',
							'label'       => __( 'Lookback Period (days)', 'storzen' ),
							'description' => __( 'How far back to pull real orders from.', 'storzen' ),
							'default'     => 30,
							'min'         => 1,
							'max'         => 365,
						),

						'max_notifications' => array(
							'type'    => 'number',
							'tab'     => 'general',
							'label'   => __( 'Max Notifications per Visit', 'storzen' ),
							'default' => 10,
							'min'     => 1,
							'max'     => 50,
						),

						'first_delay' => array(
							'type'    => 'number',
							'tab'     => 'timing',
							'label'   => __( 'First Show Delay (seconds)', 'storzen' ),
							'default' => 5,
							'min'     => 0,
							'max'     => 120,
						),

						'display_duration' => array(
							'type'    => 'number',
							'tab'     => 'timing',
							'label'   => __( 'Display Duration (seconds)', 'storzen' ),
							'default' => 6,
							'min'     => 2,
							'max'     => 60,
						),

						'between_delay' => array(
							'type'    => 'number',
							'tab'     => 'timing',
							'label'   => __( 'Gap Between Notifications (seconds)', 'storzen' ),
							'default' => 8,
							'min'     => 2,
							'max'     => 120,
						),

						'animation' => array(
							'type'    => 'select',
							'tab'     => 'display',
							'label'   => __( 'Animation Style', 'storzen' ),
							'default' => 'slide-up',
							'options' => array(
								'slide-up'   => __( 'Slide Up', 'storzen' ),
								'slide-side' => __( 'Slide From Side', 'storzen' ),
								'fade'       => __( 'Fade In', 'storzen' ),
							),
						),

						'show_avatar' => array(
							'type'    => 'toggle',
							'tab'     => 'display',
							'label'   => __( 'Show Product Image', 'storzen' ),
							'default' => true,
						),

						'show_time' => array(
							'type'    => 'toggle',
							'tab'     => 'display',
							'label'   => __( 'Show Relative Time', 'storzen' ),
							'default' => true,
						),

						'show_close' => array(
							'type'    => 'toggle',
							'tab'     => 'display',
							'label'   => __( 'Show Close Button', 'storzen' ),
							'default' => true,
						),

					),
				),

				'quick_view' => array(
					'label'        => __( 'Quick View', 'storzen' ),
					'description'  => __( 'Open a product modal with gallery, variations, and AJAX add to cart — without leaving the shop page.', 'storzen' ),
					'default'      => false,
					'class_file'   => '/modules/class-storzen-module-quick-view.php',
					'class_name'   => 'Storzen_Module_Quick_View',
					'has_settings' => true,
					'tabs'         => array(
						'general' => __( 'General', 'storzen' ),
						'content' => __( 'Modal Content', 'storzen' ),
					),
					'settings'     => array(

						'btn_text' => array(
							'type'    => 'text',
							'tab'     => 'general',
							'label'   => __( 'Button Label', 'storzen' ),
							'default' => 'Quick View',
						),

						'button_position' => array(
							'type'    => 'select',
							'tab'     => 'general',
							'label'   => __( 'Button Position', 'storzen' ),
							'default' => 'on-image',
							'options' => array(
								'on-image'    => __( 'Overlay on Product Image (Recommended)', 'storzen' ),
								'after-title' => __( 'Below Product Title', 'storzen' ),
								'after-item'  => __( 'After Add to Cart', 'storzen' ),
							),
						),

						'icon' => array(
							'type'    => 'select',
							'tab'     => 'general',
							'label'   => __( 'Button Icon', 'storzen' ),
							'default' => 'eye',
							'options' => array(
								'eye'    => __( 'Eye', 'storzen' ),
								'search' => __( 'Magnifier', 'storzen' ),
								'plus'   => __( 'Plus', 'storzen' ),
								'none'   => __( 'No Icon', 'storzen' ),
							),
						),

						'ajax_add_to_cart' => array(
							'type'        => 'toggle',
							'tab'         => 'general',
							'label'       => __( 'AJAX Add to Cart in Modal', 'storzen' ),
							'description' => __( 'Stay in modal after adding to cart.', 'storzen' ),
							'default'     => true,
						),

						'show_gallery' => array(
							'type'    => 'toggle',
							'tab'     => 'content',
							'label'   => __( 'Show Image Gallery', 'storzen' ),
							'default' => true,
						),

						'show_sku' => array(
							'type'    => 'toggle',
							'tab'     => 'content',
							'label'   => __( 'Show SKU', 'storzen' ),
							'default' => false,
						),

						'show_categories' => array(
							'type'    => 'toggle',
							'tab'     => 'content',
							'label'   => __( 'Show Categories', 'storzen' ),
							'default' => true,
						),

						'show_tags' => array(
							'type'    => 'toggle',
							'tab'     => 'content',
							'label'   => __( 'Show Tags', 'storzen' ),
							'default' => false,
						),

					),
				),

				'sale_badge' => array(
					'label'        => __( 'Sale Badge', 'storzen' ),
					'description'  => __( 'Automatically show Hot, New, and Sale % badges on product cards.', 'storzen' ),
					'default'      => false,
					'class_file'   => '/modules/class-storzen-module-sale-badge.php',
					'class_name'   => 'Storzen_Module_Sale_Badge',
					'has_settings' => true,
					'tabs'         => array(
						'general' => __( 'General', 'storzen' ),
						'display' => __( 'Display', 'storzen' ),
					),
					'settings'     => array(
						'show_discount_pct' => array(
							'type'    => 'toggle',
							'tab'     => 'general',
							'label'   => __( 'Show Discount %', 'storzen' ),
							'default' => true,
						),
						'new_badge_days' => array(
							'type'    => 'number',
							'tab'     => 'general',
							'label'   => __( '"New" Badge Window (days)', 'storzen' ),
							'description' => __( 'Show "New" badge for products added within this many days.', 'storzen' ),
							'default' => 30,
							'min'     => 1,
							'max'     => 365,
						),
						'badge_style' => array(
							'type'    => 'select',
							'tab'     => 'display',
							'label'   => __( 'Badge Style', 'storzen' ),
							'default' => 'rounded',
							'options' => array(
								'rounded' => __( 'Rounded', 'storzen' ),
								'square'  => __( 'Square', 'storzen' ),
								'ribbon'  => __( 'Ribbon', 'storzen' ),
							),
						),

					),
				),

				'wishlist' => array(
					'label'        => __( 'Wishlist', 'storzen' ),
					'description'  => __( 'Let customers save products to a wishlist without registration.', 'storzen' ),
					'default'      => false,
					'class_file'   => '/modules/class-storzen-module-wishlist.php',
					'class_name'   => 'Storzen_Module_Wishlist',
					'has_settings' => true,
					'tabs'         => array(
						'general' => __( 'General', 'storzen' ),
					),
					'settings'     => array(
						'guest_storage' => array(
							'type'    => 'select',
							'tab'     => 'general',
							'label'   => __( 'Guest User Storage', 'storzen' ),
							'default' => 'cookie',
							'options' => array(
								'cookie'  => __( 'Cookie', 'storzen' ),
								'session' => __( 'Session', 'storzen' ),
							),
						),
						'wishlist_page' => array(
							'type'    => 'page_select',
							'tab'     => 'general',
							'label'   => __( 'Wishlist Page', 'storzen' ),
							'default' => 0,
						),

					),
				),

				'compare' => array(
					'label'        => __( 'Compare Products', 'storzen' ),
					'description'  => __( 'Let customers add products to a side-by-side comparison table — perfect for stores with technical specs or feature-rich products.', 'storzen' ),
					'default'      => false,
					'class_file'   => '/modules/class-storzen-module-compare.php',
					'class_name'   => 'Storzen_Module_Compare',
					'has_settings' => true,
					'tabs'         => array(
						'general'    => __( 'General', 'storzen' ),
						'fields'     => __( 'Fields', 'storzen' ),
						'display'    => __( 'Display', 'storzen' ),
					),
					'settings'     => array(

						// ── General ────────────────────────────────────────
						'max_products' => array(
							'type'        => 'number',
							'tab'         => 'general',
							'label'       => __( 'Max Products to Compare', 'storzen' ),
							'description' => __( 'How many products can be added before the oldest is bumped out. 3–4 works best on mobile.', 'storzen' ),
							'default'     => 4,
							'min'         => 2,
							'max'         => 6,
						),
						'button_label' => array(
							'type'    => 'text',
							'tab'     => 'general',
							'label'   => __( 'Add Button Label', 'storzen' ),
							'default' => 'Compare',
						),
						'added_label' => array(
							'type'        => 'text',
							'tab'         => 'general',
							'label'       => __( 'Already-Added Label', 'storzen' ),
							'description' => __( 'Shown when a product is already in the compare list.', 'storzen' ),
							'default'     => '✓ Added',
						),
						'button_position' => array(
							'type'        => 'select',
							'tab'         => 'general',
							'label'       => __( 'Button Placement', 'storzen' ),
							'description' => __( 'Where the Compare button appears on product cards and single pages.', 'storzen' ),
							'default'     => 'after_add_to_cart',
							'options'     => array(
								'after_add_to_cart' => __( 'After Add to Cart', 'storzen' ),
								'after_title'       => __( 'After Product Title', 'storzen' ),
								'on_image'          => __( 'Overlay on Product Image', 'storzen' ),
								'shortcode_only'    => __( 'Shortcode Only (manual placement)', 'storzen' ),
							),
						),
						'icon_style' => array(
							'type'    => 'select',
							'tab'     => 'general',
							'label'   => __( 'Button Icon', 'storzen' ),
							'default' => 'arrows',
							'options' => array(
								'arrows'  => __( 'Arrows ⇄', 'storzen' ),
								'balance' => __( 'Balance Scale ⚖', 'storzen' ),
								'list'    => __( 'List Icon', 'storzen' ),
								'none'    => __( 'No Icon', 'storzen' ),
							),
						),
						'compare_page' => array(
							'type'        => 'page_select',
							'tab'         => 'general',
							'label'       => __( 'Compare Page', 'storzen' ),
							'description' => __( 'Page containing the [storzen_compare] shortcode. Leave empty to use a modal popup only.', 'storzen' ),
							'default'     => 0,
						),

						// ── Fields ─────────────────────────────────────────
						'fields_to_compare' => array(
							'type'        => 'multi_select',
							'tab'         => 'fields',
							'label'       => __( 'Rows to Show in Comparison Table', 'storzen' ),
							'description' => __( 'Pick the data points customers will compare across products.', 'storzen' ),
							'default'     => array( 'image', 'price', 'rating', 'short_desc', 'add_to_cart' ),
							'options'     => array(
								'image'       => __( 'Product Image', 'storzen' ),
								'price'       => __( 'Price', 'storzen' ),
								'rating'      => __( 'Star Rating', 'storzen' ),
								'sku'         => __( 'SKU', 'storzen' ),
								'stock'       => __( 'Stock Status', 'storzen' ),
								'short_desc'  => __( 'Short Description', 'storzen' ),
								'categories'  => __( 'Categories', 'storzen' ),
								'tags'        => __( 'Tags', 'storzen' ),
								'attributes'  => __( 'Product Attributes', 'storzen' ),
								'weight'      => __( 'Weight', 'storzen' ),
								'dimensions'  => __( 'Dimensions', 'storzen' ),
								'add_to_cart' => __( 'Add to Cart Button', 'storzen' ),
							),
						),
						'highlight_diffs' => array(
							'type'        => 'toggle',
							'tab'         => 'fields',
							'label'       => __( 'Highlight Differences', 'storzen' ),
							'description' => __( 'Subtly tints rows where products differ — makes it obvious at a glance.', 'storzen' ),
							'default'     => true,
						),
						'hide_identical_rows' => array(
							'type'        => 'toggle',
							'tab'         => 'fields',
							'label'       => __( 'Hide Rows Where All Values Match', 'storzen' ),
							'description' => __( 'Keeps the table focused on the differences only.', 'storzen' ),
							'default'     => false,
						),

						// ── Display ────────────────────────────────────────
						'layout' => array(
							'type'    => 'select',
							'tab'     => 'display',
							'label'   => __( 'Comparison Layout', 'storzen' ),
							'default' => 'table',
							'options' => array(
								'table' => __( 'Classic Table (rows = fields)', 'storzen' ),
								'cards' => __( 'Side-by-Side Cards', 'storzen' ),
							),
						),
						'sticky_bar' => array(
							'type'        => 'toggle',
							'tab'         => 'display',
							'label'       => __( 'Show Sticky Compare Bar', 'storzen' ),
							'description' => __( 'A floating bar at the bottom showing added products with a "Compare Now" button.', 'storzen' ),
							'default'     => true,
						),
						'sticky_bar_position' => array(
							'type'    => 'select',
							'tab'     => 'display',
							'label'   => __( 'Sticky Bar Position', 'storzen' ),
							'default' => 'bottom',
							'options' => array(
								'bottom' => __( 'Bottom of Page', 'storzen' ),
								'top'    => __( 'Top of Page', 'storzen' ),
							),
						),
						'open_in' => array(
							'type'    => 'select',
							'tab'     => 'display',
							'label'   => __( 'Open Comparison In', 'storzen' ),
							'default' => 'modal',
							'options' => array(
								'modal' => __( 'Modal Popup', 'storzen' ),
								'page'  => __( 'Dedicated Compare Page', 'storzen' ),
							),
						),
						'accent_color' => array(
							'type'        => 'color',
							'tab'         => 'display',
							'label'       => __( 'Accent Color', 'storzen' ),
							'description' => __( 'Used for the button, sticky bar, and row highlights.', 'storzen' ),
							'default'     => '#FF3636',
						),

					),
				),

				'sticky_atc' => array(
					'label'        => __( 'Sticky Add to Cart', 'storzen' ),
					'description'  => __( 'Floating product bar with Add to Cart + Buy Now that follows the customer as they scroll the product page.', 'storzen' ),
					'default'      => false,
					'class_file'   => '/modules/class-storzen-module-sticky-atc.php',
					'class_name'   => 'Storzen_Module_Sticky_Atc',
					'has_settings' => true,
					'tabs'         => array(
						'general'  => __( 'General', 'storzen' ),
						'elements' => __( 'Bar Elements', 'storzen' ),
						'devices'  => __( 'Devices', 'storzen' ),
					),
					'settings'     => array(

						'position' => array(
							'type'        => 'select',
							'tab'         => 'general',
							'label'       => __( 'Bar Position', 'storzen' ),
							'description' => __( 'Bottom converts best on mobile; top works well on desktop.', 'storzen' ),
							'default'     => 'bottom',
							'options'     => array(
								'bottom' => __( 'Bottom of Screen', 'storzen' ),
								'top'    => __( 'Top of Screen', 'storzen' ),
							),
						),

						'animation' => array(
							'type'    => 'select',
							'tab'     => 'general',
							'label'   => __( 'Reveal Animation', 'storzen' ),
							'default' => 'slide',
							'options' => array(
								'slide' => __( 'Slide', 'storzen' ),
								'fade'  => __( 'Fade', 'storzen' ),
							),
						),

						'trigger_offset' => array(
							'type'        => 'number',
							'tab'         => 'general',
							'label'       => __( 'Show After Scrolling (px)', 'storzen' ),
							'description' => __( 'Bar appears once the customer scrolls past this many pixels.', 'storzen' ),
							'default'     => 500,
							'min'         => 100,
							'max'         => 3000,
						),

						'button_text' => array(
							'type'    => 'text',
							'tab'     => 'general',
							'label'   => __( 'Add to Cart Button Label', 'storzen' ),
							'default' => 'Add to Cart',
						),

						'buy_now_text' => array(
							'type'    => 'text',
							'tab'     => 'general',
							'label'   => __( 'Buy Now Button Label', 'storzen' ),
							'default' => 'Buy Now',
						),

						'show_buy_now' => array(
							'type'    => 'toggle',
							'tab'     => 'elements',
							'label'   => __( 'Show Buy Now Button', 'storzen' ),
							'default' => true,
						),

						'show_thumbnail' => array(
							'type'    => 'toggle',
							'tab'     => 'elements',
							'label'   => __( 'Show Product Thumbnail', 'storzen' ),
							'default' => true,
						),

						'show_title' => array(
							'type'    => 'toggle',
							'tab'     => 'elements',
							'label'   => __( 'Show Product Title', 'storzen' ),
							'default' => true,
						),

						'show_price' => array(
							'type'    => 'toggle',
							'tab'     => 'elements',
							'label'   => __( 'Show Product Price', 'storzen' ),
							'default' => true,
						),

						'show_quantity' => array(
							'type'    => 'toggle',
							'tab'     => 'elements',
							'label'   => __( 'Show Quantity Selector', 'storzen' ),
							'default' => true,
						),

						'shadow' => array(
							'type'    => 'toggle',
							'tab'     => 'elements',
							'label'   => __( 'Drop Shadow', 'storzen' ),
							'default' => true,
						),

						'border_top' => array(
							'type'    => 'toggle',
							'tab'     => 'elements',
							'label'   => __( 'Divider Line', 'storzen' ),
							'default' => true,
						),

						'show_on_mobile' => array(
							'type'    => 'toggle',
							'tab'     => 'devices',
							'label'   => __( 'Show on Mobile', 'storzen' ),
							'default' => true,
						),

						'show_on_desktop' => array(
							'type'    => 'toggle',
							'tab'     => 'devices',
							'label'   => __( 'Show on Desktop / Tablet', 'storzen' ),
							'default' => true,
						),

					),
				),

				'flash_countdown' => array(
					'label'        => __( 'Flash Sale Countdown', 'storzen' ),
					'description'  => __( 'Countdown timer based on WooCommerce sale end date.', 'storzen' ),
					'default'      => false,
					'class_file'   => '/modules/class-storzen-module-flash-countdown.php',
					'class_name'   => 'Storzen_Module_Flash_Countdown',
					'has_settings' => true,
					'tabs'         => array(
						'general'  => __( 'General', 'storzen' ),
						'display'  => __( 'Display', 'storzen' ),
					),
					'settings'     => array(
						'label_text' => array(
							'type'    => 'text',
							'tab'     => 'general',
							'label'   => __( 'Timer Label Text', 'storzen' ),
							'default' => __( 'Offer ends in:', 'storzen' ),
						),
						'show_on_cards' => array(
							'type'    => 'toggle',
							'tab'     => 'display',
							'label'   => __( 'Show on Shop Cards', 'storzen' ),
							'default' => true,
						),
						'show_on_single' => array(
							'type'    => 'toggle',
							'tab'     => 'display',
							'label'   => __( 'Show on Single Product Page', 'storzen' ),
							'default' => true,
						),

					),
				),

				'shipping_bar' => array(
					'label'        => __( 'Free Shipping Progress Bar', 'storzen' ),
					'description'  => __( 'Show a progress bar with how much more the customer needs to spend for free shipping. Industry-standard for boosting average order value.', 'storzen' ),
					'default'      => false,
					'class_file'   => '/modules/class-storzen-module-shipping-bar.php',
					'class_name'   => 'Storzen_Module_Shipping_Bar',
					'has_settings' => true,
					'tabs'         => array(
						'general'   => __( 'General', 'storzen' ),
						'locations' => __( 'Where to Show', 'storzen' ),
						'display'   => __( 'Display', 'storzen' ),
					),
					'settings'     => array(

						'threshold' => array(
							'type'        => 'number',
							'float'       => true,
							'tab'         => 'general',
							'label'       => __( 'Free Shipping Threshold', 'storzen' ),
							'description' => __( 'The cart subtotal needed to qualify for free shipping (in your store currency).', 'storzen' ),
							'default'     => 50,
							'min'         => 0,
							'max'         => 100000,
						),

						'initial_msg' => array(
							'type'        => 'text',
							'tab'         => 'general',
							'label'       => __( 'Progress Message', 'storzen' ),
							'description' => __( 'Shown while customer is below threshold. Placeholders: {remaining}, {threshold}, {subtotal}', 'storzen' ),
							'default'     => 'Spend {remaining} more to get FREE shipping!',
						),

						'achieved_msg' => array(
							'type'        => 'text',
							'tab'         => 'general',
							'label'       => __( 'Goal Achieved Message', 'storzen' ),
							'description' => __( 'Shown when the cart subtotal reaches the threshold.', 'storzen' ),
							'default'     => 'You\'ve unlocked FREE shipping!',
						),

						'show_on_cart' => array(
							'type'    => 'toggle',
							'tab'     => 'locations',
							'label'   => __( 'Cart Page', 'storzen' ),
							'default' => true,
						),

						'show_on_mini_cart' => array(
							'type'    => 'toggle',
							'tab'     => 'locations',
							'label'   => __( 'Mini Cart / Cart Widget', 'storzen' ),
							'default' => true,
						),

						'show_on_checkout' => array(
							'type'    => 'toggle',
							'tab'     => 'locations',
							'label'   => __( 'Checkout Page', 'storzen' ),
							'default' => false,
						),

						'show_on_sticky' => array(
							'type'        => 'toggle',
							'tab'         => 'locations',
							'label'       => __( 'Sticky Banner (every page)', 'storzen' ),
							'description' => __( 'Show a full-width announcement bar at the top or bottom of every page.', 'storzen' ),
							'default'     => false,
						),

						'sticky_position' => array(
							'type'    => 'select',
							'tab'     => 'locations',
							'label'   => __( 'Sticky Banner Position', 'storzen' ),
							'default' => 'top',
							'options' => array(
								'top'    => __( 'Top of Page', 'storzen' ),
								'bottom' => __( 'Bottom of Page', 'storzen' ),
							),
						),

						'icon' => array(
							'type'    => 'select',
							'tab'     => 'display',
							'label'   => __( 'Icon', 'storzen' ),
							'default' => 'truck',
							'options' => array(
								'truck' => __( 'Truck 🚚', 'storzen' ),
								'gift'  => __( 'Gift 🎁', 'storzen' ),
								'cart'  => __( 'Cart 🛒', 'storzen' ),
								'none'  => __( 'No Icon', 'storzen' ),
							),
						),

						'show_progress' => array(
							'type'        => 'toggle',
							'tab'         => 'display',
							'label'       => __( 'Show Progress Bar', 'storzen' ),
							'description' => __( 'Uncheck to show only the text message without the visual bar.', 'storzen' ),
							'default'     => true,
						),

						'animate' => array(
							'type'        => 'toggle',
							'tab'         => 'display',
							'label'       => __( 'Animate Progress Fill', 'storzen' ),
							'description' => __( 'Smoothly animate the bar fill when the cart updates.', 'storzen' ),
							'default'     => true,
						),

					),
				),

				'stock_scarcity' => array(
					'label'        => __( 'Stock Scarcity Messages', 'storzen' ),
					'description'  => __( 'Show "Only X left in stock!" urgency messages on product pages when inventory runs low. Pairs powerfully with Sale Notification for a complete urgency stack.', 'storzen' ),
					'default'      => false,
					'class_file'   => '/modules/class-storzen-module-stock-scarcity.php',
					'class_name'   => 'Storzen_Module_Stock_Scarcity',
					'has_settings' => true,
					'tabs'         => array(
						'general'  => __( 'General', 'storzen' ),
						'critical' => __( 'Critical Stock', 'storzen' ),
						'display'  => __( 'Display', 'storzen' ),
					),
					'settings'     => array(

						'threshold' => array(
							'type'        => 'number',
							'tab'         => 'general',
							'label'       => __( 'Low Stock Threshold', 'storzen' ),
							'description' => __( 'Show the message when remaining stock is at or below this number. Recommended: 10.', 'storzen' ),
							'default'     => 10,
							'min'         => 1,
							'max'         => 1000,
						),

						'message' => array(
							'type'        => 'text',
							'tab'         => 'general',
							'label'       => __( 'Low Stock Message', 'storzen' ),
							'description' => __( 'Use {stock} as a placeholder for the remaining quantity.', 'storzen' ),
							'default'     => 'Hurry! Only {stock} left in stock',
						),

						'critical_threshold' => array(
							'type'        => 'number',
							'tab'         => 'critical',
							'label'       => __( 'Critical Stock Threshold', 'storzen' ),
							'description' => __( 'At this stock level or below, switch to a more urgent style and message.', 'storzen' ),
							'default'     => 3,
							'min'         => 1,
							'max'         => 1000,
						),

						'critical_message' => array(
							'type'        => 'text',
							'tab'         => 'critical',
							'label'       => __( 'Critical Stock Message', 'storzen' ),
							'description' => __( 'Use {stock} as a placeholder for the remaining quantity.', 'storzen' ),
							'default'     => 'Almost gone! Only {stock} left',
						),

						'icon' => array(
							'type'    => 'select',
							'tab'     => 'display',
							'label'   => __( 'Icon', 'storzen' ),
							'default' => 'fire',
							'options' => array(
								'fire'  => __( 'Fire 🔥 (urgency)', 'storzen' ),
								'clock' => __( 'Clock ⏰', 'storzen' ),
								'alert' => __( 'Alert ⚠️', 'storzen' ),
								'none'  => __( 'No Icon', 'storzen' ),
							),
						),

						'show_progress' => array(
							'type'        => 'toggle',
							'tab'         => 'display',
							'label'       => __( 'Show Progress Bar', 'storzen' ),
							'description' => __( 'Visual stock-level indicator under the message.', 'storzen' ),
							'default'     => true,
						),

						'show_on_variable' => array(
							'type'        => 'toggle',
							'tab'         => 'display',
							'label'       => __( 'Show on Variable Products', 'storzen' ),
							'description' => __( 'Display message when a low-stock variation is selected.', 'storzen' ),
							'default'     => true,
						),

						'show_on_shop' => array(
							'type'        => 'toggle',
							'tab'         => 'display',
							'label'       => __( 'Show on Shop / Category Pages', 'storzen' ),
							'description' => __( 'Compact version appears on product cards.', 'storzen' ),
							'default'     => false,
						),

					),
				),


				'back_in_stock' => array(
					'label'        => __( 'Back in Stock Notifier', 'storzen' ),
					'description'  => __( 'Shows an email opt-in form on out-of-stock product pages. Automatically emails subscribers the moment a product is back in stock. Supports simple + variable products, double opt-in, GDPR consent, and WooCommerce HPOS.', 'storzen' ),
					'default'      => false,
					'class_file'   => '/modules/class-storzen-module-back-in-stock.php',
					'class_name'   => 'Storzen_Module_Back_In_Stock',
					'has_settings' => true,
					'tabs'         => array(
						'general'  => __( 'General', 'storzen' ),
						'messages' => __( 'Messages', 'storzen' ),
						'email'    => __( 'Email', 'storzen' ),
						'style'    => __( 'Style', 'storzen' ),
					),
					'settings'     => array(

						// ── General ──────────────────────────────────────────────
						'show_oos_only' => array(
							'type'        => 'toggle',
							'tab'         => 'general',
							'label'       => __( 'Show Only When Out of Stock', 'storzen' ),
							'description' => __( 'Hide the opt-in form when the product is in stock. Recommended: ON.', 'storzen' ),
							'default'     => true,
						),
						'show_for_variable' => array(
							'type'        => 'toggle',
							'tab'         => 'general',
							'label'       => __( 'Support Variable Products', 'storzen' ),
							'description' => __( 'Show the opt-in form when the selected variation is out of stock. The form is hidden until a variation is chosen.', 'storzen' ),
							'default'     => true,
						),
						'double_optin' => array(
							'type'        => 'toggle',
							'tab'         => 'general',
							'label'       => __( 'Double Opt-In', 'storzen' ),
							'description' => __( 'Send a confirmation email before adding the subscriber. Recommended for GDPR compliance.', 'storzen' ),
							'default'     => false,
						),
						'show_consent' => array(
							'type'        => 'toggle',
							'tab'         => 'general',
							'label'       => __( 'Show GDPR Consent Checkbox', 'storzen' ),
							'description' => __( 'Adds a mandatory consent checkbox to the opt-in form.', 'storzen' ),
							'default'     => false,
						),
						'consent_text' => array(
							'type'        => 'text',
							'tab'         => 'general',
							'label'       => __( 'Consent Label', 'storzen' ),
							'description' => __( 'Text shown next to the GDPR checkbox.', 'storzen' ),
							'default'     => __( 'I agree to be emailed when this product is back in stock.', 'storzen' ),
						),
						'emails_per_batch' => array(
							'type'        => 'number',
							'tab'         => 'general',
							'label'       => __( 'Emails Per Batch', 'storzen' ),
							'description' => __( 'Maximum emails sent per WP Cron run. Lower this if your host has email-per-hour limits.', 'storzen' ),
							'default'     => 50,
						),
						'notify_delay_hours' => array(
							'type'        => 'number',
							'tab'         => 'general',
							'label'       => __( 'Notification Delay (hours)', 'storzen' ),
							'description' => __( 'Wait this many hours after stock restores before sending notifications. Set to 0 for immediate.', 'storzen' ),
							'default'     => 0,
						),

						// ── Messages ─────────────────────────────────────────────
						'placeholder' => array(
							'type'    => 'text',
							'tab'     => 'messages',
							'label'   => __( 'Email Field Placeholder', 'storzen' ),
							'default' => __( 'Enter your email address', 'storzen' ),
						),
						'btn_text' => array(
							'type'    => 'text',
							'tab'     => 'messages',
							'label'   => __( 'Button Text', 'storzen' ),
							'default' => __( 'Notify Me When Available', 'storzen' ),
						),
						'success_msg' => array(
							'type'    => 'textarea',
							'tab'     => 'messages',
							'label'   => __( 'Success Message', 'storzen' ),
							'default' => __( "You\'re on the list! We\'ll email you when this product is back in stock.", 'storzen' ),
						),

						// ── Email ────────────────────────────────────────────────
						'notify_subject' => array(
							'type'        => 'text',
							'tab'         => 'email',
							'label'       => __( 'Notification Email Subject', 'storzen' ),
							'description' => __( 'Subject line for the back-in-stock notification email sent to subscribers.', 'storzen' ),
							'default'     => '',
						),
						'confirm_subject' => array(
							'type'        => 'text',
							'tab'         => 'email',
							'label'       => __( 'Confirmation Email Subject', 'storzen' ),
							'description' => __( 'Subject for the double-opt-in confirmation email. Only used when Double Opt-In is enabled.', 'storzen' ),
							'default'     => __( 'Confirm your back-in-stock notification', 'storzen' ),
						),

						// ── Style ────────────────────────────────────────────────
						'bg_color' => array(
							'type'    => 'color',
							'tab'     => 'style',
							'label'   => __( 'Form Background', 'storzen' ),
							'default' => '#f9fafb',
						),
						'btn_color' => array(
							'type'    => 'color',
							'tab'     => 'style',
							'label'   => __( 'Button Background', 'storzen' ),
							'default' => '#111827',
						),
						'btn_text_color' => array(
							'type'    => 'color',
							'tab'     => 'style',
							'label'   => __( 'Button Text Color', 'storzen' ),
							'default' => '#ffffff',
						),
					),
				),

				'announcement_bar' => array(
					'label'       => __( 'Announcement Bar', 'storzen' ),
					'description' => __( 'Sitewide promotional bar above the header with countdown, cookie dismiss, schedule, and page targeting.', 'storzen' ),
					'default'     => false,
					'class_file'  => '/modules/class-storzen-module-announcement-bar.php',
					'class_name'  => 'Storzen_Module_Announcement_Bar',
					'has_settings'=> true,
					'tabs'        => array(
						'general'  => __( 'General', 'storzen' ),
						'style'    => __( 'Style', 'storzen' ),
						'schedule' => __( 'Schedule', 'storzen' ),
					),
					'settings'    => array(
						'message'       => array( 'type'=>'textarea','tab'=>'general','label'=>__('Message','storzen'),'default'=>__('🎉 Free shipping on orders over $50!','storzen') ),
						'icon'          => array( 'type'=>'text',    'tab'=>'general','label'=>__('Emoji / Icon Prefix','storzen'),'default'=>'' ),
						'bg_color'      => array( 'type'=>'color',   'tab'=>'style',  'label'=>__('Background Color','storzen'),'default'=>'#111827' ),
						'text_color'    => array( 'type'=>'color',   'tab'=>'style',  'label'=>__('Text Color','storzen'),'default'=>'#ffffff' ),
						'sticky'        => array( 'type'=>'toggle',  'tab'=>'general','label'=>__('Sticky (Fixed Top)','storzen'),'default'=>true ),
						'closeable'     => array( 'type'=>'toggle',  'tab'=>'general','label'=>__('Show Close Button','storzen'),'default'=>true ),
						'cookie_days'   => array( 'type'=>'number',  'tab'=>'general','label'=>__('Dismiss Cookie Duration (days)','storzen'),'default'=>3 ),
						'show_on'       => array( 'type'=>'select',  'tab'=>'general','label'=>__('Show On','storzen'),'default'=>'all','options'=>array('all'=>__('All Pages','storzen'),'shop'=>__('Shop / Archive','storzen'),'product'=>__('Product Pages','storzen'),'cart_checkout'=>__('Cart & Checkout','storzen')) ),
						'start_date'    => array( 'type'=>'text',   'tab'=>'schedule','label'=>__('Start Date (YYYY-MM-DD)','storzen'),'default'=>'' ),
						'end_date'      => array( 'type'=>'text',   'tab'=>'schedule','label'=>__('End Date (YYYY-MM-DD)','storzen'),'default'=>'' ),
						'show_countdown'=> array( 'type'=>'toggle', 'tab'=>'schedule','label'=>__('Show Countdown Timer','storzen'),'default'=>false ),
						'countdown_end' => array( 'type'=>'text',   'tab'=>'schedule','label'=>__('Countdown End (YYYY-MM-DD HH:MM:SS)','storzen'),'default'=>'' ),
					),
				),

				// ── v1.1.6 FREE MODULES ────────────────────────────────────

				'order_bump' => array(
					'label'       => __( 'Order Bump', 'storzen' ),
					'description' => __( 'Show a single text-based order bump offer on the checkout page. Customer can add it with one checkbox click.', 'storzen' ),
					'default'     => false,
					'class_file'  => '/modules/class-storzen-module-order-bump.php',
					'class_name'  => 'Storzen_Module_Order_Bump',
					'has_settings'=> true,
					'tabs'        => array(
						'general'  => __( 'General', 'storzen' ),
						'content'  => __( 'Content', 'storzen' ),
						'style'    => __( 'Style', 'storzen' ),
					),
					'settings'    => array(
						'product_id'   => array( 'type' => 'number', 'tab' => 'general', 'label' => __( 'Bump Product ID', 'storzen' ), 'description' => __( 'Enter the WooCommerce product ID to offer as the order bump.', 'storzen' ), 'default' => 0 ),
						'headline'     => array( 'type' => 'text',   'tab' => 'content', 'label' => __( 'Headline', 'storzen' ), 'default' => __( '🎁 Special One-Time Offer!', 'storzen' ) ),
						'body_text'    => array( 'type' => 'textarea', 'tab' => 'content', 'label' => __( 'Body Text', 'storzen' ), 'default' => '' ),
						'cta_label'    => array( 'type' => 'text',   'tab' => 'content', 'label' => __( 'CTA Button Label', 'storzen' ), 'default' => __( 'Yes! Add this to my order', 'storzen' ) ),
						'border_color' => array( 'type' => 'color',  'tab' => 'style',   'label' => __( 'Border Color', 'storzen' ), 'default' => '#16a34a' ),
						'btn_color'    => array( 'type' => 'color',  'tab' => 'style',   'label' => __( 'Button Color', 'storzen' ), 'default' => '#16a34a' ),
					),
				),

				'recently_viewed' => array(
					'label'       => __( 'Recently Viewed Products', 'storzen' ),
					'description' => __( 'Tracks recently viewed products in a browser cookie (zero DB writes) and optionally shows a product strip below single product pages. Use the Recently Viewed Elementor widget for full layout control.', 'storzen' ),
					'default'     => false,
					'class_file'  => '/modules/class-storzen-module-recently-viewed.php',
					'class_name'  => 'Storzen_Module_Recently_Viewed',
					'has_settings'=> true,
					'tabs'        => array(
						'general' => __( 'General', 'storzen' ),
						'style'   => __( 'Style', 'storzen' ),
					),
					'settings'    => array(
						'show_bar'   => array( 'type' => 'toggle', 'tab' => 'general', 'label' => __( 'Show Bar on Product Pages', 'storzen' ), 'default' => true ),
						'bar_title'  => array( 'type' => 'text',   'tab' => 'general', 'label' => __( 'Bar Title', 'storzen' ), 'default' => __( 'Recently Viewed', 'storzen' ) ),
						'max_items'  => array( 'type' => 'number', 'tab' => 'general', 'label' => __( 'Max Items to Track', 'storzen' ), 'default' => 12 ),
						'cookie_days'=> array( 'type' => 'number', 'tab' => 'general', 'label' => __( 'Cookie Duration (days)', 'storzen' ), 'default' => 30 ),
					),
				),

				'recommendation_bar' => array(
					'label'       => __( 'Product Recommendation Bar', 'storzen' ),
					'description' => __( 'Shows a "You Might Also Like" product strip on single product pages based on shared categories. Results are cached for 6 hours.', 'storzen' ),
					'default'     => false,
					'class_file'  => '/modules/class-storzen-module-recommendation-bar.php',
					'class_name'  => 'Storzen_Module_Recommendation_Bar',
					'has_settings'=> true,
					'tabs'        => array(
						'general' => __( 'General', 'storzen' ),
					),
					'settings'    => array(
						'bar_title' => array( 'type' => 'text',   'tab' => 'general', 'label' => __( 'Bar Title', 'storzen' ), 'default' => __( 'You Might Also Like', 'storzen' ) ),
						'limit'     => array( 'type' => 'number', 'tab' => 'general', 'label' => __( 'Max Products', 'storzen' ), 'default' => 6 ),
					),
				),

			);
		}

		/**
		 * Singleton accessor.
		 *
		 * @return static
		 */
		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		public function __construct() {
			add_action( 'wp_ajax_storzen_save_modules', array( $this, 'ajax_save' ) );
			add_action( 'init', array( $this, 'load_active_modules' ), 15 );
		}

		/**
		 * Get saved module states from DB.
		 *
		 * @return array
		 */
		public function get_saved_states() {
			$saved = get_option( self::OPTION_KEY, array() );
			return is_array( $saved ) ? $saved : array();
		}

		/**
		 * Check if a specific module is enabled.
		 *
		 * @param string $module_key
		 * @return bool
		 */
		public function is_enabled( $module_key ) {
			$defs  = self::get_module_definitions();
			$saved = $this->get_saved_states();

			// Unknown module keys (e.g. left over from a previous version) are never enabled.
			if ( ! isset( $defs[ $module_key ] ) ) {
				return false;
			}

			if ( isset( $saved['modules'][ $module_key ] ) ) {
				return (bool) $saved['modules'][ $module_key ];
			}

			// Fall back to default
			return ! empty( $defs[ $module_key ]['default'] );
		}

		/**
		 * Get a specific module setting value.
		 *
		 * @param string $module_key
		 * @param string $setting_key
		 * @return mixed
		 */
		public function get_module_setting( $module_key, $setting_key ) {
			$saved   = $this->get_saved_states();
			$defs    = self::get_module_definitions();
			$default = isset( $defs[ $module_key ]['settings'][ $setting_key ]['default'] )
				? $defs[ $module_key ]['settings'][ $setting_key ]['default']
				: null;

			return isset( $saved['settings'][ $module_key ][ $setting_key ] )
				? $saved['settings'][ $module_key ][ $setting_key ]
				: $default;
		}

		/**
		 * Load all enabled module class files.
		 */
		public function load_active_modules() {
			if ( ! class_exists( 'WooCommerce' ) ) {
				return;
			}

			foreach ( self::get_module_definitions() as $key => $def ) {
				if ( ! $this->is_enabled( $key ) ) {
					continue;
				}
				$file = STORZEN_INC . $def['class_file'];
				if ( file_exists( $file ) ) {
					require_once $file;
					if ( ! empty( $def['class_name'] ) && class_exists( $def['class_name'] ) ) {
						new $def['class_name']();
					}
				}
			}
		}

		/**
		 * AJAX handler — save module toggles + settings.
		 */
		public function ajax_save() {
			check_ajax_referer( 'storzen_modules_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'storzen' ) ) );
			}

			$raw_modules  = isset( $_POST['modules'] )  ? wp_unslash( $_POST['modules'] )  : array();  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below
			$raw_settings = isset( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below

			$defs           = self::get_module_definitions();
			$clean_modules  = array();
			$clean_settings = array();

			// Sanitize module toggles
			foreach ( $defs as $key => $def ) {
				$clean_modules[ $key ] = ! empty( $raw_modules[ $key ] );
			}

			// Sanitize module settings
			foreach ( $defs as $key => $def ) {
				if ( empty( $def['settings'] ) ) {
					continue;
				}

				foreach ( $def['settings'] as $setting_key => $field ) {
					$raw_val = isset( $raw_settings[ $key ][ $setting_key ] )
						? $raw_settings[ $key ][ $setting_key ]
						: null;

					switch ( $field['type'] ) {
						case 'number':
							// Some fields (currency thresholds, percentages) need decimals.
							// Opt-in via 'float' => true on the field definition.
							if ( ! empty( $field['float'] ) ) {
								$val = (float) $raw_val;
								if ( isset( $field['min'] ) ) $val = max( (float) $field['min'], $val );
								if ( isset( $field['max'] ) ) $val = min( (float) $field['max'], $val );
								$clean_settings[ $key ][ $setting_key ] = $val;
							} else {
								$val = (int) $raw_val;
								if ( isset( $field['min'] ) ) $val = max( $field['min'], $val );
								if ( isset( $field['max'] ) ) $val = min( $field['max'], $val );
								$clean_settings[ $key ][ $setting_key ] = $val;
							}
							break;
						case 'toggle':
							$clean_settings[ $key ][ $setting_key ] = (bool) $raw_val;
							break;
						case 'select':
							$options = array_keys( $field['options'] );
							$clean_settings[ $key ][ $setting_key ] = in_array( $raw_val, $options, true )
								? $raw_val
								: $field['default'];
							break;
						case 'multi_select':
							// Whitelist each value against the allowed options; preserve order.
							$allowed   = array_keys( $field['options'] );
							$incoming  = is_array( $raw_val ) ? $raw_val : array();
							$filtered  = array();
							foreach ( $incoming as $v ) {
								$v = (string) $v;
								if ( in_array( $v, $allowed, true ) && ! in_array( $v, $filtered, true ) ) {
									$filtered[] = $v;
								}
							}
							$clean_settings[ $key ][ $setting_key ] = $filtered;
							break;
						case 'color':
							// Accept #rgb, #rrggbb (sanitize_hex_color), or empty string for "no color".
							$hex = sanitize_hex_color( (string) $raw_val );
							$clean_settings[ $key ][ $setting_key ] = $hex
								? $hex
								: (string) ( $field['default'] ?? '' );
							break;
						case 'textarea':
							// Multi-line text — strip tags by default; opt-in HTML via 'allow_html' => true.
							if ( ! empty( $field['allow_html'] ) ) {
								$clean_settings[ $key ][ $setting_key ] = wp_kses_post( (string) $raw_val );
							} else {
								$clean_settings[ $key ][ $setting_key ] = sanitize_textarea_field( (string) $raw_val );
							}
							break;
						case 'page_select':
							$clean_settings[ $key ][ $setting_key ] = absint( $raw_val );
							break;
						case 'text':
						default:
							$clean_settings[ $key ][ $setting_key ] = sanitize_text_field( (string) $raw_val );
							break;
					}
				}
			}

			update_option(
				self::OPTION_KEY,
				array(
					'modules'  => $clean_modules,
					'settings' => $clean_settings,
				),
				false
			);

			wp_send_json_success( array( 'message' => __( 'Modules saved!', 'storzen' ) ) );
		}

	} // end class

	// Boot on plugins_loaded
	add_action( 'plugins_loaded', array( 'Storzen_Modules', 'instance' ), 6 );

} // end class_exists

/**
 * Global helper — check if a Storzen module is enabled.
 *
 * Usage: if ( storzen_module_enabled( 'quick_view' ) ) { ... }
 *
 * @param string $module_key
 * @return bool
 */
function storzen_module_enabled( $module_key ) {
	return Storzen_Modules::instance()->is_enabled( $module_key );
}

/**
 * Global helper — get a module setting value.
 *
 * Usage: $size = storzen_module_setting( 'variation_swatches', 'swatch_size' );
 *
 * @param string $module_key
 * @param string $setting_key
 * @return mixed
 */
function storzen_module_setting( $module_key, $setting_key ) {
	return Storzen_Modules::instance()->get_module_setting( $module_key, $setting_key );
}
