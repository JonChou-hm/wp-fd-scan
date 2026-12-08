<?php
/**
 * The Frontend class to manage all public-facing functionality of the plugin.
 *
 * @package    smart-swatches
 * @subpackage smart-swatches/Frontend
 * @author     ShapedPlugin <support@shapedplugin.com>
 */

namespace ShapedPlugin\SmartSwatches\Frontend;

use ShapedPlugin\SmartSwatches\Core\Edition;
use ShapedPlugin\SmartSwatches\Core\FeatureFlags;
use ShapedPlugin\SmartSwatches\Domain\CardAttributeResolver;
use ShapedPlugin\SmartSwatches\Domain\ImageSubsizes;
use ShapedPlugin\SmartSwatches\Domain\TermSwatch;
use ShapedPlugin\SmartSwatches\Frontend\Render\ShopCardRenderer;
use ShapedPlugin\SmartSwatches\Frontend\Render\SwatchRenderer;
use ShapedPlugin\SmartSwatches\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * The Frontend class to manage all public facing stuffs.
 *
 * @since 1.0.0
 */
class Frontend {
	/**
	 * Instance of Helper class
	 *
	 * @var Helper
	 * @since  1.0.0
	 */
	private $helper;


	/**
	 * All global settings.
	 *
	 * @var array
	 */
	public $settings = array();

	/**
	 * Card attribute resolution (1.x catalog rules live there since 2.0).
	 *
	 * @var CardAttributeResolver
	 */
	private $resolver;

	/**
	 * 2.0 storefront assets (null while the 2.0 engine is off).
	 *
	 * @var Assets|null
	 */
	private $assets = null;

	/**
	 * 2.0 shop card renderer (null while the 2.0 engine is off).
	 *
	 * @var ShopCardRenderer|null
	 */
	private $cards = null;

	/**
	 * 2.0 swatch renderer (null while the 2.0 engine is off).
	 *
	 * @var SwatchRenderer|null
	 */
	private $renderer = null;

	/**
	 * Settings repository.
	 *
	 * @var Repository
	 */
	private $repository;

	/**
	 * Swatches on block-rendered product cards.
	 *
	 * @var BlockCards
	 */
	private $block_cards;

	/**
	 * Initialize the class.
	 */
	public function __construct() {

		$this->helper = new Helper();
		// Get plugin settings from the database: the stored option merged with Helper::$defaults, as in 1.x.
		$repository       = new Repository();
		$this->repository = $repository;
		$ssp_settings     = $repository->legacy_raw();
		$this->settings   = $repository->edition_view();
		$this->resolver   = new CardAttributeResolver( $repository );

		// Register image sizes.
		add_action( 'init', array( $this->helper, 'add_image_sizes' ) );

		// Enqueue front-end scripts: the 2.0 engine's assets behind the flag, otherwise exactly 1.x's.
		if ( FeatureFlags::next_frontend() ) {
			$script_data    = function () use ( $repository ) {
				$data = $this->script_data();
				// Selected Variation Label as the 2.0 settings read it (fresh installs have no 1.x value).
				// "Always show selected value as text" keeps the value in the page while the label is off:
				// for screen readers only (StyleVars' `ssw-label-sr` hides it on screen).
				$data['show_variation_label'] = $repository->get( 'show_selected_label' ) || $repository->get( 'a11y_selected_text' ) ? '1' : '0';
				// Disabled Attribute Styles as the 2.0 settings read it (a known style, whatever is stored).
				$data['disabled_class'] = 'smart-swatches-' . $repository->get( 'disabled_style' );
				// Shop cards (cards.js): carry the choice to the product page, select on hover.
				$data['carry_selection']   = $repository->get( 'carry_selection' ) ? '1' : '';
				$data['card_hover_select'] = 'hover' === $repository->get( 'swatches_activate_on' ) ? '1' : '';
				return $data;
			};
			$this->assets   = new Assets( $repository, $script_data );
			$this->renderer = new SwatchRenderer( $repository, $this->helper );
			$this->cards    = new ShopCardRenderer( $repository, $this->resolver );
			add_action( 'wp_enqueue_scripts', array( $this->assets, 'register' ) );
			add_filter( 'body_class', array( $this->assets, 'body_class' ) );
			// Swatch image files missing from older images, made in the background (Action Scheduler).
			ImageSubsizes::init();
		} else {
			add_action( 'wp_enqueue_scripts', array( $this, 'front_scripts' ) );
		}

		// Customize variation attribute HTML.
		add_filter( 'woocommerce_dropdown_variation_attribute_options_html', array( $this, 'variation_attribute_custom_html' ), 999, 2 );

		// Determine position of variation swatches on shop page and add them accordingly.
		add_action( 'after_setup_theme', array( $this, 'init_swatches_hook' ), 20 );

		// Block themes and block product grids: the swatches hang on the card's own blocks.
		$this->block_cards = new BlockCards( array( $this, 'shop_card_swatches' ), array( $this, 'swatches_position_key' ) );
		$this->block_cards->init();

		// Catalog mode: hide price and add to cart on shop/archive pages only.
		add_action( 'wp', array( $this, 'catalog_mode_shop_page' ) );

		// Catalog mode: hide price and add to cart blocks in block-based product grids (Product Collection, All Products).
		add_filter( 'render_block', array( $this, 'catalog_mode_hide_shop_blocks' ), 10, 2 );

		// Catalog mode: universal + theme-specific filters for themes that bypass
		// Woo's loop hooks and call the price/add-to-cart templates directly (Astra, OceanWP).
		add_action( 'wp', array( $this, 'catalog_mode_theme_compat' ) );

		// Product slider pro plugin compatibility.
		$ssp_swatch_position = isset( $ssp_settings['swatch_postion'] ) ? $ssp_settings['swatch_postion'] : '';
		if ( $this->cards ) {
			// 2.0: the setting as the Repository reads it (fresh installs have no 1.x value), and the
			// new positions mapped to the nearest hooks these plugins offer.
			$nearest             = array(
				'over_image'  => 'before_title',
				'below_image' => 'before_title',
				'after_cart'  => 'after_price',
			);
			$ssp_swatch_position = $this->cards->position();
			$ssp_swatch_position = isset( $nearest[ $ssp_swatch_position ] ) ? $nearest[ $ssp_swatch_position ] : $ssp_swatch_position;
		}

		// Other plugin or theme hook map.
		$hook_map = array(
			// Woo Product Slider + WP Carousel compatibility.
			'before_title' => array(
				'sp_wpspro_before_product_title',
				'sp_wpcp_before_product_title',
			),
			'after_title'  => array(
				'sp_wpspro_after_product_title',
				'sp_wpcp_after_product_title',
			),
			'before_price' => array(
				'sp_wpspro_before_product_price',
				'sp_wpcp_before_product_price',
			),
			'after_price'  => array(
				'sp_wpspro_after_product_price',
				'sp_wpcp_after_product_price',
			),
		);

		if ( isset( $hook_map[ $ssp_swatch_position ] ) ) {
			foreach ( (array) $hook_map[ $ssp_swatch_position ] as $hook_name ) {
				add_action( $hook_name, array( $this, 'variation_swatches_html_shop_page' ), 10 );
			}
		}

		// Woo Product Slider Free compatibility.
		add_action( 'sp_wpsf_before_product_price', array( $this, 'variation_swatches_html_shop_page' ), 10 );

		// Customize AJAX variation threshold.
		add_filter( 'woocommerce_ajax_variation_threshold', array( $this, 'custom_ajax_variation_threshold' ), 10, 2 );

		// Customize widget term HTML if enabled.
		if ( $this->settings['swatch_widget'] ) {
			add_filter( 'woocommerce_layered_nav_term_html', array( $this, $this->renderer ? 'widget_term_html' : 'filter_widget_term_html' ), 10, 4 );
		}

		// AJAX add to cart functionality.
		add_action( 'wp_ajax_smart_swatches_ajax_add_to_cart', array( $this, 'smart_swatches_ajax_add_to_cart' ) );
		add_action( 'wp_ajax_nopriv_smart_swatches_ajax_add_to_cart', array( $this, 'smart_swatches_ajax_add_to_cart' ) );

		// Disable out of stock items.
		add_filter( 'woocommerce_variation_is_active', array( $this, 'disable_out_of_stock_item' ), 10, 2 );
	}

	/**
	 * Hide add to cart button and price on shop/archive pages when
	 * the corresponding Catalog Mode options are enabled.
	 * Single product pages are never affected.
	 *
	 * @return void
	 * @since 1.1.7
	 */
	public function catalog_mode_shop_page() {
		if ( empty( $this->settings['catalog_mode'] ) || ! $this->helper->add_shop_settings() ) {
			return;
		}

		if ( ! empty( $this->settings['catalog_mode_hide_add_to_cart'] ) ) {
			remove_action( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10 );
		}

		if ( ! empty( $this->settings['catalog_mode_hide_price'] ) ) {
			remove_action( 'woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_price', 10 );
		}
	}

	/**
	 * Hide price and add to cart blocks rendered by block-based product grids
	 * (Product Collection, All Products) when the corresponding Catalog Mode
	 * options are enabled. Single product pages are never affected.
	 *
	 * @param string $block_content The block content about to be rendered.
	 * @param array  $block         The full block, including name and attributes.
	 * @return string
	 * @since 1.1.7
	 */
	public function catalog_mode_hide_shop_blocks( $block_content, $block ) {
		if ( empty( $this->settings['catalog_mode'] ) || ! $this->helper->add_shop_settings() ) {
			return $block_content;
		}

		$blocks_to_hide = array();
		if ( ! empty( $this->settings['catalog_mode_hide_price'] ) ) {
			$blocks_to_hide[] = 'woocommerce/product-price';
		}
		if ( ! empty( $this->settings['catalog_mode_hide_add_to_cart'] ) ) {
			$blocks_to_hide[] = 'woocommerce/product-button';
		}

		// The parsed block array stores the block name under the blockName key.
		$block_name = isset( $block['blockName'] ) ? $block['blockName'] : '';
		if ( empty( $blocks_to_hide ) || ! in_array( $block_name, $blocks_to_hide, true ) ) {
			return $block_content;
		}

		return '';
	}

	/**
	 * Register universal and theme-specific catalog mode filters on shop/archive
	 * pages. Themes like Astra and OceanWP remove Woo's loop hooks and call the
	 * price/add-to-cart template functions directly, so remove_action() alone
	 * cannot hide them. The universal filters fire inside the template functions
	 * themselves, so every render path (default hooks, direct theme calls,
	 * block grids) is covered.
	 *
	 * @return void
	 * @since 1.1.7
	 */
	public function catalog_mode_theme_compat() {
		if ( empty( $this->settings['catalog_mode'] ) || ! $this->helper->add_shop_settings() ) {
			return;
		}

		if ( ! empty( $this->settings['catalog_mode_hide_price'] ) ) {
			add_filter( 'woocommerce_get_price_html', array( $this, 'catalog_mode_empty_price_html' ), 999, 2 );
		}

		if ( ! empty( $this->settings['catalog_mode_hide_add_to_cart'] ) ) {
			add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'catalog_mode_empty_add_to_cart_link' ), 999, 3 );
			add_filter( 'astra_addon_shop_cards_buttons_html', array( $this, 'catalog_mode_astra_modern_buttons' ), 10, 2 );
		}

		if ( ! empty( $this->settings['catalog_mode_hide_price'] ) || ! empty( $this->settings['catalog_mode_hide_add_to_cart'] ) ) {
			add_filter( 'astra_woo_shop_product_structure', array( $this, 'catalog_mode_astra_structure' ) );
			add_filter( 'ocean_woo_product_elements_positioning', array( $this, 'catalog_mode_oceanwp_elements' ) );
		}
	}

	/**
	 * Blank the product price HTML on shop/archive pages. The loop price
	 * template checks the returned value, so an empty string suppresses the
	 * whole price markup.
	 *
	 * @param string     $price   Product price HTML.
	 * @param WC_Product $product Product object.
	 * @return string
	 * @since 1.1.7
	 */
	public function catalog_mode_empty_price_html( $price, $product ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- filter callback signature.
		return '';
	}

	/**
	 * Blank the loop add to cart link on shop/archive pages.
	 *
	 * @param string     $html    Add to cart link HTML.
	 * @param WC_Product $product Product object.
	 * @param array      $args    Link arguments.
	 * @return string
	 * @since 1.1.7
	 */
	public function catalog_mode_empty_add_to_cart_link( $html, $product, $args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- filter callback signature.
		return '';
	}

	/**
	 * Remove price/add to cart entries from the Astra shop product structure so
	 * no empty summary markup is left behind.
	 *
	 * @param array $structure Astra shop product structure elements.
	 * @return array
	 * @since 1.1.7
	 */
	public function catalog_mode_astra_structure( $structure ) {
		if ( ! is_array( $structure ) ) {
			return $structure;
		}

		$remove = array();
		if ( ! empty( $this->settings['catalog_mode_hide_price'] ) ) {
			$remove[] = 'price';
		}
		if ( ! empty( $this->settings['catalog_mode_hide_add_to_cart'] ) ) {
			$remove[] = 'add_cart';
		}

		return array_values( array_diff( $structure, $remove ) );
	}

	/**
	 * Remove price/button entries from the OceanWP archive product elements so
	 * no empty wrapper markup is left behind. Note: OceanWP's hover product
	 * style ignores this array; the universal filters cover that layout.
	 *
	 * @param array $elements OceanWP product elements positioning.
	 * @return array
	 * @since 1.1.7
	 */
	public function catalog_mode_oceanwp_elements( $elements ) {
		if ( ! is_array( $elements ) ) {
			return $elements;
		}

		$remove = array();
		if ( ! empty( $this->settings['catalog_mode_hide_price'] ) ) {
			$remove[] = 'price-rating';
		}
		if ( ! empty( $this->settings['catalog_mode_hide_add_to_cart'] ) ) {
			$remove[] = 'button';
		}

		return array_values( array_diff( $elements, $remove ) );
	}

	/**
	 * Remove the on-image add to cart trigger from Astra's modern shop style
	 * card buttons markup. The trigger anchor always carries the
	 * ast-select-options-trigger class, while the sale badge uses
	 * ast-onsale-card, so only the button is stripped.
	 *
	 * @param string     $html    Card buttons HTML.
	 * @param WC_Product $product Product object.
	 * @return string
	 * @since 1.1.7
	 */
	public function catalog_mode_astra_modern_buttons( $html, $product ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- filter callback signature.
		$without_button = preg_replace( '/<a\b[^>]*ast-select-options-trigger[^>]*>.*?<\/a>/s', '', $html );

		return null === $without_button ? $html : $without_button;
	}

	/**
	 * Hooks variation swatches onto the shop page.
	 *
	 * @since 1.0.0
	 */
	public function init_swatches_hook() {
		$position = $this->get_swatches_position();
		add_action( $position['action'], array( $this, 'variation_swatches_html_shop_page' ), $position['priority'] );
	}

	/**
	 * Returns the position of swatches on the shop page.
	 *
	 * @return array The swatch positions.
	 * @since 1.0.0
	 */
	public function get_swatches_position() {
		// Default WooCommerce positions.
		$default_positions = array(
			'before_title' => array(
				'action'   => 'woocommerce_shop_loop_item_title',
				'priority' => 0,
			),
			'after_title'  => array(
				'action'   => 'woocommerce_shop_loop_item_title',
				'priority' => 9999,
			),
			'before_price' => array(
				'action'   => 'woocommerce_after_shop_loop_item_title',
				'priority' => 9,
			),
			'after_price'  => array(
				'action'   => 'woocommerce_after_shop_loop_item_title',
				'priority' => 11,
			),
		);

		// 2.0 positions (PLAN Phase 6): right after the card image, and after the Add to Cart button.
		if ( $this->cards ) {
			$default_positions['over_image']  = array(
				'action'   => 'woocommerce_before_shop_loop_item_title',
				'priority' => 11,
			);
			$default_positions['below_image'] = $default_positions['over_image'];
			$default_positions['after_cart']  = array(
				'action'   => 'woocommerce_after_shop_loop_item',
				'priority' => 11,
			);
		}

		// Get current theme (a child theme takes its parent's positions unless it has its own).
		$current_theme = wp_get_theme();
		$theme_name    = is_object( $current_theme ) ? $current_theme->get( 'Name' ) : '';
		$parent_theme  = is_object( $current_theme ) && $current_theme->parent() ? $current_theme->parent()->get( 'Name' ) : '';

		// Theme-specific overrides.
		$theme_positions = array(
			'OceanWP'  => array(
				'before_title' => array(
					'action'   => 'ocean_before_archive_product_title_inner',
					'priority' => 0,
				),
				'after_title'  => array(
					'action'   => 'ocean_after_archive_product_title_inner',
					'priority' => 10,
				),
				'before_price' => array(
					'action'   => 'ocean_before_archive_product_price',
					'priority' => 0,
				),
				'after_price'  => array(
					'action'   => 'ocean_after_archive_product_price',
					'priority' => 99,
				),
			),
			'Woostify' => array(
				'before_price' => array(
					'action'   => 'woocommerce_shop_loop_item_title',
					'priority' => 9999,
				),
			),
			'Astra'    => array(
				'before_title' => array(
					'action'   => 'astra_woo_shop_title_before',
					'priority' => 0,
				),
				'after_title'  => array(
					'action'   => 'astra_woo_shop_title_after',
					'priority' => 9,
				),
				'before_price' => array(
					'action'   => 'astra_woo_shop_price_before',
					'priority' => 9,
				),
				'after_price'  => array(
					'action'   => 'astra_woo_shop_price_after',
					'priority' => 11,
				),
			),
			// Blocksy prints the card from its own layers and moves the WooCommerce title hooks' callbacks
			// before or after its title, so the positions take its own title and price hooks. "Type 2"
			// cards show the price in the actions row, with the button.
			'Blocksy'  => array(
				'before_title' => array(
					'action'   => 'blocksy:woocommerce:product-card:title:before',
					'priority' => 10,
				),
				'after_title'  => array(
					'action'   => 'blocksy:woocommerce:product-card:title:after',
					'priority' => 10,
				),
				'before_price' => array(
					'action'   => 'type-2' === get_theme_mod( 'shop_cards_type', 'type-1' ) ? 'blocksy:woocommerce:product-card:actions:before' : 'blocksy:woocommerce:product-card:price:before',
					'priority' => 10,
				),
				'after_price'  => array(
					'action'   => 'type-2' === get_theme_mod( 'shop_cards_type', 'type-1' ) ? 'blocksy:woocommerce:product-card:actions:after' : 'blocksy:woocommerce:product-card:price:after',
					'priority' => 10,
				),
			),
			// Support more themes here as needed.
		);
		if ( $this->cards ) {
			// Themes that print the card image or the button themselves (checked in Phase 6 on each theme).
			$image                        = array(
				'action'   => 'ocean_after_archive_product_image',
				'priority' => 10,
			);
			$theme_positions['OceanWP']  += array(
				'over_image'  => $image,
				'below_image' => $image,
				'after_cart'  => array(
					'action'   => 'ocean_after_archive_product_add_to_cart',
					'priority' => 10,
				),
			);
			$image                        = array(
				'action'   => 'woocommerce_before_shop_loop_item_title',
				'priority' => 99,
			);
			$theme_positions['Woostify'] += array(
				'over_image'  => $image,
				'below_image' => $image,
			);
			$theme_positions['Astra']    += array(
				'after_cart' => array(
					'action'   => 'astra_woo_shop_add_to_cart_after',
					'priority' => 10,
				),
			);
		}

		// Apply theme-specific positions.
		if ( ! isset( $theme_positions[ $theme_name ] ) && isset( $theme_positions[ $parent_theme ] ) ) {
			$theme_name = $parent_theme;
		}
		if ( isset( $theme_positions[ $theme_name ] ) ) {
			foreach ( $theme_positions[ $theme_name ] as $key => $value ) {
				$default_positions[ $key ] = $value;
			}
		}

		// Apply filter for full positions array.
		$positions = apply_filters( 'smart_swatches_shop_page_position', $default_positions );

		$key = $this->swatches_position_key();

		return isset( $positions[ $key ] ) ? $positions[ $key ] : $positions['before_title'];
	}

	/**
	 * The Swatch Position key of shop cards.
	 *
	 * @return string
	 */
	public function swatches_position_key() {
		// Determine key from settings or fallback (2.0: as the Repository reads it, so fresh installs get
		// their own default instead of 1.x's).
		$stored = $this->cards ? $this->cards->position() : ( isset( $this->settings['swatch_postion'] ) ? $this->settings['swatch_postion'] : null );
		return (string) ( null !== $stored
			? apply_filters( 'smart_swatches_shop_page_position_key', $stored )
			: 'before_price' );
	}

	/**
	 * A shop card's swatch HTML (BlockCards; the global product is the card's).
	 *
	 * @return string
	 */
	public function shop_card_swatches() {
		ob_start();
		$this->variation_swatches_html_shop_page();
		return (string) ob_get_clean();
	}

	/**
	 * Adds inline CSS for custom swatch styles.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function custom_css() {
		// Every value printed into the CSS below is validated first (css_settings()), so a stored
		// value can never end its declaration and add CSS of its own.
		$settings   = self::css_settings( $this->settings );
		$custom_css = '';
		$cross_icon = 'data:image/svg+xml;base64,' . base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- SVG data URI.
			'<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M21.8808 0.363592C22.3656 -0.121197 23.1516 -0.121197 23.6364 0.363592C24.1212 0.84838 24.1212 1.63438 23.6364 2.11917L13.7556 12L23.6364 21.8808C24.1212 22.3656 24.1212 23.1516 23.6364 23.6364C23.1516 24.1212 22.3656 24.1212 21.8808 23.6364L12 13.7556L2.11917 23.6364C1.63438 24.1212 0.848379 24.1212 0.363592 23.6364C-0.121197 23.1516 -0.121197 22.3656 0.363592 21.8808L10.2444 12L0.363592 2.11917C-0.121197 1.63438 -0.121197 0.84838 0.363592 0.363592C0.848381 -0.121197 1.63438 -0.121197 2.11917 0.363592L12 10.2444L21.8808 0.363592Z" fill="' . $settings['cross_color'] . '"/></svg>'
		);
		$effect     = $settings['tooltip_effect'];
		// Product page swatch styles.
		if ( $settings['tooltip'] ) {
			$tooltip_css = "
            .spf-swatch-tooltip {
                color: {$settings['tooltip_color']['color']};
                background-color: {$settings['tooltip_color']['bg_color']};
                max-width: {$settings['tooltip_max_width']}px;
            }
			.spf-swatch-tooltip .smart-swatch-tooltip-inner-text{
                font-size: {$settings['tooltip_font_size']}px;
			}
			.spf-swatch-tooltip span.smart-swatch-tooltip-inner-img{
				  padding: {$settings['tooltip_padding']['top']}px {$settings['tooltip_padding']['right']}px {$settings['tooltip_padding']['bottom']}px;
			}
            .spf-swatch-tooltip.smart-swatch-arrow-right:before {
                border-right-color: {$settings['tooltip_color']['bg_color']};
            }
            .spf-swatch-tooltip.smart-swatch-arrow-left:before {
                border-left-color:  {$settings['tooltip_color']['bg_color']};
            }
            .spf-swatch-tooltip.smart-swatch-arrow-top:before {
                border-top-color: {$settings['tooltip_color']['bg_color']};
            }
            .spf-swatch-tooltip.smart-swatch-arrow-bottom:before {
                border-bottom-color: {$settings['tooltip_color']['bg_color']};
            }";
			$custom_css .= $tooltip_css;
			if ( 'fade' === $effect || 'grow' === $effect || 'slide' === $effect ) {
				$custom_css .= '.spf-swatch-tooltip { opacity: 0; }';
				if ( 'grow' === $effect ) {
					$custom_css .= '.spf-swatch-tooltip { transform: scale(0.1); }';
				} elseif ( 'slide' === $effect ) {
					$custom_css .= '.spf-swatch-tooltip { opacity: 0; transform: translateY(-10px); }';
				}
			}
		}
		// Swatch Variation alignment for shop page.
		$shop_flex_alignment = 'left';
		switch ( $settings['swatch_alignment'] ) {
			case 'center':
				$shop_flex_alignment = 'center';
				break;
			case 'right':
				$shop_flex_alignment = 'flex-end';
				break;
		}
		$custom_css .= '.smart-swatches-cross::before, .smart-swatches-blur_with_cross::before{
			background-image: url(' . $cross_icon . ');
		}';
		$custom_css .= '.spswp-shop-variations td.label{
			text-align: ' . $settings['swatch_alignment'] . ' !important;
			justify-content: ' . $shop_flex_alignment . ';
			width: 100%;
			padding: 0;
		}
		.spswp-shop-variations tr td.value {
			padding: ' . $settings['swatch_margin']['top'] . 'px  ' . $settings['swatch_margin']['right'] . 'px ' . $settings['swatch_margin']['bottom'] . 'px ' . $settings['swatch_margin']['left'] . 'px;
			margin: 0;
		}
		.spswp-shop-variations .smart-swatch-slider-wrapper,
		.spswp-shop-variations .sp-smart-swatches-container{
			justify-content: ' . $shop_flex_alignment . ';
			width: 100%;
		}';
		// Shop page swatch styles.
		if ( ! $settings['override_product_page_style'] ) {
			$shop_swatch_css = ".spswp-shop-variations .sp-smart-swatches-item {
                outline: {$settings['shop_swatch_border']['all']}px solid {$settings['shop_swatch_border']['color']};
                background: {$settings['shop_swatch_bg']['color']};
                border-radius: {$settings['shop_swatch_border']['radius']}px;
            }
            .spswp-shop-variations .sp-smart-swatches-item:not(.sp-smart-swatches-out-of-stock):hover {
				outline: {$settings['shop_swatch_border']['all_hover']}px solid {$settings['shop_swatch_border']['color2']};
                border-color: ;
                background: {$settings['shop_swatch_bg']['hover_color']};
            }
			.spswp-shop-variations .sp-smart-swatches-item {
				padding: {$settings['shop_swatch_padding']['width']}px {$settings['shop_swatch_padding']['height']}px;
			}
			.spswp-shop-variations .sp-smart-swatches-item.sp-smart-swatch-label-option {
				padding: {$settings['shop_button_swatch_padding']['width']}px {$settings['shop_button_swatch_padding']['height']}px;
			}
            .spswp-shop-variations .sp-smart-swatch-label-option.sp-smart-swatches-item.sp-smart-selected-swatch {
                border-color: {$settings['shop_swatch_border']['color3']};
                background: {$settings['shop_swatch_bg']['active_color']};
				color: {$settings['shop_swatch_text_color']['active_color']};
            }
            .spswp-shop-variations .sp-smart-swatch-label-option.sp-smart-swatches-item {
                color: {$settings['shop_swatch_text_color']['color']};
                font-size: {$settings['shop_swatch_font_size']}px;
            }
            .spswp-shop-variations .sp-smart-swatch-label-option.sp-smart-swatches-item:not(.sp-smart-swatches-out-of-stock):hover {
                color: {$settings['shop_swatch_text_color']['hover_color']};
            }
            .spswp-shop-variations .sp-smart-selected-swatch.sp-smart-swatch-label-option.sp-smart-swatches-item:not(.sp-smart-swatches-out-of-stock):hover {
                color: {$settings['shop_swatch_text_color']['active_color']};
            }";
			$custom_css     .= $shop_swatch_css;
		}
		$swatch_outline = (int) $settings['swatch_border']['all_hover'] - (int) $settings['swatch_border']['all'];

		// Global swatch styles.
		$global_swatch_css = "
        .sp-smart-swatches-item {
            line-height: 1.3;
            outline: {$settings['swatch_border']['all']}px solid {$settings['swatch_border']['color']};
            background: {$settings['swatch_bg_color']['color']};
            border-radius: {$settings['swatch_border']['radius']}px;
			border: none;
        }
        .sp-smart-swatches-item:not(.sp-smart-swatches-out-of-stock):hover {
        	background: {$settings['swatch_bg_color']['hover_color']};
        }
		.sp-smart-swatches-item:not(.sp-smart-swatches-out-of-stock):hover {
           outline: {$settings['swatch_border']['all_hover']}px solid {$settings['swatch_border']['color2']};
        }
        .sp-smart-selected-swatch.sp-smart-swatches-item {
            outline-color: {$settings['swatch_border']['color3']};
            background: {$settings['swatch_bg_color']['active_color']};
        }
        .sp-smart-swatches-item {
            color: {$settings['swatch_text_color']['color']};
            font-size: {$settings['swatch_font_size']}px;
			padding: {$settings['swatch_padding']['width']}px {$settings['swatch_padding']['height']}px;
        }
		 .sp-smart-swatches-item.sp-smart-swatch-label-option {
				padding: {$settings['button_swatch_padding']['width']}px {$settings['button_swatch_padding']['height']}px !important;
		}
        .sp-smart-swatches-item:not(.sp-smart-swatches-out-of-stock):hover {
            color: {$settings['swatch_text_color']['hover_color']};
        }
        .sp-smart-selected-swatch.sp-smart-swatches-item:not(.sp-smart-swatches-out-of-stock) {
            color: {$settings['swatch_text_color']['active_color']};
        }";
		$custom_css       .= $global_swatch_css;
		if ( ! empty( $this->settings['advanced_tabbed']['additional_css'] ) ) {
			// Stylesheet text: a stored "</style" must not end the inline <style> element (as Assets).
			$custom_css .= preg_replace( '#</(style)#i', '<\\\\/$1', (string) $this->settings['advanced_tabbed']['additional_css'] );
		}
		// Apply the generated custom CSS.
		if ( ! empty( $custom_css ) ) {
			wp_add_inline_style( 'smart-swatch', self::minify_css( $custom_css ) );
		}
	}

	/**
	 * The settings custom_css() prints, each made safe for a CSS declaration: colours as
	 * TermSwatch::css_color() allows them (hex, rgb/rgba, hsl/hsla, named colours), sizes as whole
	 * non-negative numbers (css_int()) and the alignment as left, center or right.
	 *
	 * @param array $settings 1.x settings view.
	 * @return array
	 */
	private static function css_settings( array $settings ) {
		$colors = array( 'cross_color' );
		$groups = array(
			'tooltip_color'              => 'color',
			'shop_swatch_border'         => 'border',
			'swatch_border'              => 'border',
			'shop_swatch_bg'             => 'color',
			'swatch_bg_color'            => 'color',
			'shop_swatch_text_color'     => 'color',
			'swatch_text_color'          => 'color',
			'tooltip_padding'            => 'int',
			'swatch_margin'              => 'int',
			'swatch_padding'             => 'int',
			'shop_swatch_padding'        => 'int',
			'button_swatch_padding'      => 'int',
			'shop_button_swatch_padding' => 'int',
		);
		$ints   = array( 'tooltip_max_width', 'tooltip_font_size', 'swatch_font_size', 'shop_swatch_font_size' );

		foreach ( $colors as $key ) {
			$settings[ $key ] = TermSwatch::css_color( isset( $settings[ $key ] ) ? $settings[ $key ] : '' );
		}
		foreach ( $ints as $key ) {
			$settings[ $key ] = self::css_int( isset( $settings[ $key ] ) ? $settings[ $key ] : '' );
		}
		foreach ( $groups as $key => $kind ) {
			$group = isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ? $settings[ $key ] : array();
			foreach ( $group as $part => $value ) {
				if ( 'unit' === $part ) {
					continue;
				}
				// Borders hold widths and a radius next to their colours.
				$color          = 'color' === $kind || ( 'border' === $kind && 0 === strpos( (string) $part, 'color' ) );
				$group[ $part ] = $color ? TermSwatch::css_color( $value ) : self::css_int( $value );
			}
			$settings[ $key ] = $group;
		}
		$alignment                    = isset( $settings['swatch_alignment'] ) ? $settings['swatch_alignment'] : '';
		$settings['swatch_alignment'] = in_array( $alignment, array( 'left', 'center', 'right' ), true ) ? $alignment : 'left';
		return $settings;
	}

	/**
	 * A stored size as a whole non-negative number; an empty one stays empty, as it printed before.
	 *
	 * @param mixed $value Stored size.
	 * @return int|string
	 */
	private static function css_int( $value ) {
		return is_scalar( $value ) && '' !== trim( (string) $value ) ? absint( $value ) : '';
	}

	/**
	 * Minifies CSS by removing comments, extra spaces, and unnecessary whitespace.
	 *
	 * @param string $css The raw CSS code to be minified.
	 * @return string Minified CSS code.
	 */
	public static function minify_css( $css ) {
		// Remove comments.
		$css = preg_replace( '!/\*.*?\*/!s', '', $css );
		// Remove whitespace, new lines, and extra spaces.
		$css = preg_replace( '/\s+/', ' ', $css );
		// Remove spaces before and after selectors, brackets, and semicolons.
		$css = preg_replace( '/\s*({|}|;|,|:)\s*/', '$1', $css );
		return trim( $css );
	}

	/**
	 * Disable out of stock_item.
	 *
	 * @param  bool   $active is active.
	 * @param  object $variation Variations object.
	 * @return bool
	 */
	public function disable_out_of_stock_item( $active, $variation ) {
		if ( ! $variation->is_in_stock() && $this->settings['disable_stock_out'] ) {
			return false;
		}

		return $active;
	}

	/**
	 * The product, variation and attributes an add-to-cart request may add.
	 *
	 * A variation posted as the product is mapped to its parent (as WC_Cart::add_to_cart() does). The
	 * variation ID is kept only when it is a variation of that product. The attributes are kept only
	 * for a variable product, and only its own `attribute_*` variation keys with scalar values; they
	 * stay as posted (slashed), because WC_Cart::add_to_cart() unslashes and sanitizes them and then
	 * rebuilds them from the variation.
	 *
	 * @param mixed $product_id   Posted product ID.
	 * @param mixed $variation_id Posted variation ID.
	 * @param mixed $posted       Posted attributes.
	 * @return array Product ID, variation ID and attributes.
	 */
	public static function cart_request( $product_id, $variation_id, $posted ) {
		$product_id   = is_scalar( $product_id ) ? absint( $product_id ) : 0;
		$variation_id = is_scalar( $variation_id ) ? absint( $variation_id ) : 0;

		if ( $product_id && 'product_variation' === get_post_type( $product_id ) ) {
			$variation_id = $variation_id ? $variation_id : $product_id;
			$product_id   = wp_get_post_parent_id( $product_id );
		}

		$product = $product_id ? wc_get_product( $product_id ) : false;
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return array( $product_id, 0, array() );
		}

		if ( $variation_id && ( 'product_variation' !== get_post_type( $variation_id ) || wp_get_post_parent_id( $variation_id ) !== $product_id ) ) {
			$variation_id = 0;
		}

		$variation = array();
		if ( is_array( $posted ) ) {
			foreach ( $product->get_attributes() as $attribute ) {
				if ( ! $attribute->get_variation() ) {
					continue;
				}
				$key = 'attribute_' . sanitize_title( $attribute->get_name() );
				if ( isset( $posted[ $key ] ) && is_scalar( $posted[ $key ] ) ) {
					$variation[ $key ] = (string) $posted[ $key ];
				}
			}
		}

		return array( $product_id, $variation_id, $variation );
	}

	/**
	 * Where a failed add-to-cart sends the shopper: the page of a published product, otherwise the shop
	 * (never the link of a draft, a private post or another post type, whatever ID was posted).
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	private static function product_url( $product_id ) {
		$url = 'product' === get_post_type( $product_id ) && 'publish' === get_post_status( $product_id )
			? get_permalink( $product_id )
			: wc_get_page_permalink( 'shop' );
		return apply_filters( 'woocommerce_cart_redirect_after_error', $url, $product_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter.
	}

	/**
	 * Handles AJAX request to add a product to the cart with smart swatches.
	 *
	 * @throws \Exception If there is an error adding the product to the cart.
	 */
	public function smart_swatches_ajax_add_to_cart() {
		// Security check, for logged-in users only: adding to a cart needs no CSRF protection (WooCommerce's
		// own add-to-cart has none), and a guest's nonce in a cached page expires, which broke every card.
		// A failed check answers like any other failure, so the script opens the product page.
		if ( is_user_logged_in() && ! check_ajax_referer( 'smart_swatches_ajax_add_to_cart', 'security', false ) ) {
			wp_send_json_error(
				array(
					'error'       => esc_html__( 'Invalid request', 'smart-swatches' ),
					'product_url' => self::product_url( isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0 ),
				)
			);
		}

		// Get data and sanitize.
		$quantity = ! empty( $_POST['quantity'] ) ? wc_stock_amount( absint( $_POST['quantity'] ) ) : 1;
		// Only a variable product's own variation attributes reach the cart (the posted array would
		// otherwise become order item meta for simple products, e.g. `_reduced_stock`).
		list( $product_id, $variation_id, $variation ) = self::cart_request(
			isset( $_POST['product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['product_id'] ) ) : 0,
			isset( $_POST['variation_id'] ) ? sanitize_text_field( wp_unslash( $_POST['variation_id'] ) ) : 0,
			isset( $_POST['variation'] ) ? $_POST['variation'] : array() // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Keys are whitelisted in cart_request(); WC_Cart::add_to_cart() unslashes and sanitizes the values.
		);

		// Validate and prepare data.
		$passed_validation = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$product_status    = get_post_status( $product_id );
		$cart_url          = wc_get_cart_url();
		try {
			// Add to cart.
			// Published products only, checked before adding (it used to be checked after, so a private
			// product the user may edit went into the cart and the request still failed).
			if ( $passed_validation && 'publish' === $product_status && \WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation ) !== false ) {
				do_action( 'woocommerce_ajax_added_to_cart', $product_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
				$response = array(
					'success' => true,
				);
				// Redirect if option enabled.
				if ( 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ) {
					wc_add_to_cart_message( array( $product_id => $quantity ), true );
				} else {
					$added_notice = sprintf(
						/* translators: 1: product name, 2: "View Cart" link. */
						esc_html__( '"%1$s" has been added to your cart. %2$s', 'smart-swatches' ),
						esc_html( get_the_title( $product_id ) ),
						'<a href="' . esc_url( $cart_url ) . '">' . esc_html__( 'View Cart', 'smart-swatches' ) . '</a>'
					);
					wc_add_notice( $added_notice );
				}
				// Refresh cart fragments.
				$response['fragments'] = \WC_AJAX::get_refreshed_fragments();
				wp_send_json_success( $response );
			} else {
				throw new \Exception( 'Error adding product to cart' );
			}
		} catch ( \Exception $e ) {
			// Error handling.
			wp_send_json_error(
				array(
					'error'       => $e->getMessage(),
					'product_url' => self::product_url( $product_id ),
				)
			);
		}
	}

	/**
	 * Custom ajax variation threshold.
	 *
	 * @param  int $threshold_value defualt threshold value.
	 * @return int
	 */
	public function custom_ajax_variation_threshold( $threshold_value ) {

		$threshold = ! empty( $this->settings['variation_threshold'] ) ? $this->settings['variation_threshold'] : 30;
		if ( $threshold && is_numeric( $threshold ) ) {
			$threshold_value = $threshold;
		}
		return $threshold_value;
	}

	/**
	 * Resolve the catalog display attribute for a product from the saved rules.
	 *
	 * Rules are matched by type in a fixed priority: specific products first,
	 * then categories, then product tags. Within the same type, the first
	 * matching rule in saved order wins. The first All Products rule acts as
	 * the fallback when nothing specific matches, followed by the legacy
	 * global attr_display value.
	 *
	 * @param int $product_id Product ID.
	 * @return int Attribute ID (0 if none).
	 * @since 1.1.7
	 */
	public function get_catalog_display_attribute_id( $product_id ) {
		return $this->resolver->legacy_rule_attribute_id( $product_id, $this->settings );
	}

	/**
	 * Add catalog attribute functionality on shop page.
	 *
	 * @param int   $product_id Product id.
	 * @param array $attributes Product attributes.
	 * @return array
	 * @since 1.0.0
	 */
	public function catalog_show_attr_shop_page( $product_id, $attributes ) {
		return $this->resolver->legacy_card_attributes( $product_id, (array) $attributes, $this->settings );
	}
	/**
	 * Swatch Filter Widget with the 2.0 engine (PLAN Phase 12): the 2.0 look's widget swatches, or
	 * for the 1.x look 1.x's markup with the correct `data-swatches-attr` added next to its
	 * misspelled `data-watches-attr` (kept for code that reads it).
	 *
	 * @param string  $term_html WooCommerce's markup.
	 * @param object  $term      Term.
	 * @param string  $link      Filter link.
	 * @param integer $count     Products with the term.
	 * @return string
	 * @since 2.0.0
	 */
	public function widget_term_html( $term_html, $term, $link, $count ) {
		if ( ! $this->settings['archive_swatch'] ) {
			return $term_html;
		}
		$this->assets->ensure();
		if ( 'v2' === $this->repository->get( 'storefront_look' ) ) {
			return $this->renderer->widget_term( $term_html, $term, $link, $count );
		}
		return preg_replace( "/data-watches-attr='([^']*)'/", "data-swatches-attr='$1' data-watches-attr='$1'", $this->filter_widget_term_html( $term_html, $term, $link, $count ) );
	}

	/**
	 * Plugin Styles.
	 *
	 * @return void
	 */
	public function front_scripts() {
		wp_enqueue_style( 'smart-swatch', SMART_SWATCHES_URL . 'Frontend/assets/css/style.min.css', array(), SMART_SWATCHES_VERSION );
		wp_enqueue_style( 'smart-swatch-fontello', SMART_SWATCHES_URL . 'Frontend/assets/css/fontello.min.css', array(), SMART_SWATCHES_VERSION );
		wp_enqueue_script( 'smart-swatch', SMART_SWATCHES_URL . 'Frontend/assets/js/scripts.min.js', array( 'jquery', 'wc-add-to-cart-variation' ), SMART_SWATCHES_VERSION, true );
		wp_localize_script( 'smart-swatch', 'smart_swatches_settings', $this->script_data() );
		$this->custom_css();
	}

	/**
	 * The `smart_swatches_settings` script global (public contract, PLAN §6.5).
	 *
	 * @return array
	 */
	public function script_data() {
		return array(
			'ajax_url'               => admin_url( 'admin-ajax.php' ),
			'clear_reselect'         => $this->settings['clear_reselect'],
			'swatch_active_on'       => $this->settings['swatch_active_on'],
			'catalog_mode'           => $this->settings['catalog_mode'],
			'generate_variation_url' => $this->settings['generate_variation_url'],
			// Class names in scripts.js's tooltip markup: never anything but a class name.
			'tooltip_position'       => sanitize_html_class( (string) $this->settings['tooltip_position'] ),
			'tooltip_effect'         => sanitize_html_class( (string) $this->settings['tooltip_effect'] ),
			'label_separator'        => $this->settings['vari_label_separator'],
			'show_variation_label'   => $this->settings['show_variation_label'],
			'disabled_class'         => 'smart-swatches-' . sanitize_html_class( (string) $this->settings['disable_attr_style'] ),
			'is_single_product'      => $this->helper->add_product_settings(),
			'product_list_class'     => apply_filters( 'sp_smart_swatches_free_product_list_class', '.wpspro-product-data, .wpsp-product, .wps-product-data,.wpsf-product, .wpcp-single-item, .wp-theme-merto .products section.product' ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 1.x public filter.
			'unavailable_text'       => __( 'Selected variant is unavailable.', 'smart-swatches' ),
			'nonce'                  => wp_create_nonce( 'smart_swatches_ajax_add_to_cart' ),
			// Swatches Per View cuts Default rows at N; the "+N more" chip is Pro's Wrap style.
			'more_chip'              => Edition::is_pro(),
		);
	}



	/**
	 * Generates variation attributes for shop page
	 *
	 * @return void
	 * @since  1.0.0
	 */
	public function variation_swatches_html_shop_page() {
		global $product;
		// Block card templates show the swatches on their own blocks (BlockCards).
		if ( $this->block_cards && $this->block_cards->handles_cards() ) {
			return;
		}
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		if ( $this->cards ) {
			$html = $this->cards->render( $product );
			if ( '' !== $html ) {
				$this->assets->ensure();
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by ShopCardRenderer.
			}
			return;
		}
		if ( ! $product->is_type( 'variable' ) || ! $this->settings['archive_swatch'] ) {
			return;
		}
		if ( ! $product->get_available_variations() ) {
			return;
		}
		$product_id = $product->get_id();
		// Get Available variations.
		$get_variations       = count( $product->get_children() ) <= apply_filters( 'woocommerce_ajax_variation_threshold', 30, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$available_variations = $get_variations ? $product->get_available_variations() : false;
		$attributes           = $product->get_variation_attributes();
		// Catelog mode functionality.
		$count_class_for_catalog = '';
		if ( ! empty( $this->settings['catalog_mode'] ) ) {
			$count_class_for_catalog = count( $attributes ) > 1 ? '' : '';
			$attributes              = $this->catalog_show_attr_shop_page( $product_id, $attributes );
			if ( empty( $attributes ) ) {
				return;
			}
		}
		$attribute_keys  = array_keys( $attributes );
		$variations_json = wp_json_encode( $available_variations );
		?>
		<div class="spswp_variations_form variations_form" data-product_variations="<?php echo esc_attr( $variations_json ); ?>" data-product_id="<?php echo absint( $product_id ); ?>">
			<?php if ( empty( $available_variations ) && false !== $available_variations ) { ?>
				<p class="stock out-of-stock"><?php echo esc_html( apply_filters( 'woocommerce_out_of_stock_message', __( 'This product is currently out of stock and unavailable.', 'smart-swatches' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook. ?></p>
			<?php } else { ?>
				<table class="spswp-shop-variations variations" cellspacing="0">
					<tbody>
						<?php
						foreach ( $attributes as $attribute_name => $options ) {
							if ( $this->settings['shop_variation_label'] ) {
								?>
							<tr>
								<td class="label woocommerce-loop-product__title"><label for="<?php echo esc_attr( sanitize_title( $attribute_name ) ); ?>">
									<?php echo esc_html( wc_attribute_label( $attribute_name ) ); ?>
									</label>
								</td>
							</tr>
							<?php } ?>
							<tr>
								<td class="value">
									<?php
									wc_dropdown_variation_attribute_options(
										array(
											'options'   => $options,
											'attribute' => $attribute_name,
											'product'   => $product,
										)
									);
									echo end( $attribute_keys ) === $attribute_name ? wp_kses_post( apply_filters( 'woocommerce_reset_variations_link', '<a class="reset_variations" href="#">' . esc_html__( 'Clear', 'smart-swatches' ) . '</a>' ) ) : ''; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
									?>
								</td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			<?php } ?>
		</div>
			<?php
	}

	/**
	 * Return variation product attributes.
	 *
	 * @param string $select_html Default attribute template.
	 * @param array  $args Attributes settings options.
	 * @return string
	 * @since  1.0.0
	 */
	public function variation_attribute_custom_html( $select_html, $args ) {
		// The product WooCommerce renders the dropdown for (a quick view or block may show another one
		// than the page's), else the global one, as before; without either, WooCommerce's select.
		$product = isset( $args['product'] ) && $args['product'] instanceof \WC_Product
			? $args['product']
			: ( isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null );
		if ( ! $product instanceof \WC_Product ) {
			return $select_html;
		}
		if ( $this->renderer ) {
			$this->assets->ensure();
			return $this->renderer->render( $select_html, $args, $product );
		}
		$settings     = $this->get_attribute_options( $product, $args );
		$type         = $this->helper->get_attribute_type( strtolower( $args['attribute'] ) );
		$common_style = '';
		// Tooltip for variation.
		$ssp_tooltip = false;
		if ( $this->settings['tooltip'] ) {
			$tooltip_display = $this->settings['tooltip_display'];
			if ( 'both' === $tooltip_display ) {
				$ssp_tooltip = true;
			} elseif ( 'product' === $tooltip_display && $this->helper->add_product_settings() ) {
				$ssp_tooltip = true;
			} elseif ( 'shop' === $tooltip_display && ! $this->helper->add_product_settings() ) {
				$ssp_tooltip = true;
			}
		}
		$this->settings['tooltip'] = $ssp_tooltip;
		if ( 'color' === $type || 'image' === $type ) {
			switch ( $settings['shape'] ) {
				case 'circle':
					$border_radius = '100%';
					break;
				case 'square':
					$border_radius = '0px';
					break;
				case 'radius':
					$border_radius = '3px';
					break;
				default:
					break;
			}

			// Check size settings priority and assign dimensions.
			if ( $this->settings['check_global_size'] ) {
				// Use global size settings.
				$common_style .= 'min-width:' . $this->settings['attr_box_size']['width'] . 'px;';
				$common_style .= 'min-height:' . $this->settings['attr_box_size']['height'] . 'px;';
			} elseif ( ! $this->helper->add_product_settings() && ! $this->settings['check_global_size'] ) {
				// Use shop-specific size settings when global size is disabled.
				$common_style .= 'min-width:' . $this->settings['attr_box_size_for_shop']['width'] . 'px;';
				$common_style .= 'min-height:' . $this->settings['attr_box_size_for_shop']['height'] . 'px;';
			} else {
				// Use default shape size.
				$common_style .= 'min-width:' . $settings['attr_shape_size'] . 'px;';
				$common_style .= 'min-height:' . $settings['attr_shape_size'] . 'px;';
			}

			$common_style .= 'border-radius:' . $border_radius . ';';
		}
		$html = '';

		switch ( $type ) {
			case 'color':
			case 'image':
			case 'img_with_label':
			case 'label':
				$html .= $this->generate_smart_swatches_html( $type, $args, $product, $common_style, $settings );
				break;
			case 'radio_btn':
				$html .= $this->generate_smart_swatches_radio_html( $args, $product );
				break;
			default:
				if ( ! $this->should_convert_to_button_or_image( $type ) ) {
					$html .= $this->generate_auto_convert_html( $args, $product, $common_style, $settings );
				}
				break;
		}

		if ( ! empty( $html ) ) {
			return '<div class="sp-smart-hidden-select">' . $select_html . '</div>' . $html;
		}

		return $select_html;
	}

	/**
	 * Retrieve attribute options.
	 *
	 * @param WC_Product $product Product object.
	 * @param array      $args Attributes settings options.
	 * @return array
	 */
	private function get_attribute_options( $product, $args ) {
		$attribute         = $product->get_attributes();
		$attr_id           = isset( $attribute[ strtolower( $args['attribute'] ) ] ) ? $attribute[ strtolower( $args['attribute'] ) ]->get_id() : 0;
		$attribute_options = get_option( 'smart_swatches_smart_swatches_attr_' . $attr_id );
		return array(
			'shape'                   => isset( $attribute_options['attr_shape'] ) ? $attribute_options['attr_shape'] : 'square',
			'attr_shape_size'         => isset( $attribute_options['attr_shape_size'] ) ? $attribute_options['attr_shape_size'] : '30',
			'product_page_show_style' => isset( $attribute_options['product_page_show_style'] ) ? $attribute_options['product_page_show_style'] : 'default',
			'shop_page_show_style'    => isset( $attribute_options['shop_page_show_style'] ) ? $attribute_options['shop_page_show_style'] : 'default',
			'disable_stock_out'       => $this->settings['disable_stock_out'],
			'tooltip_type'            => isset( $attribute_options['tooltip_type'] ) ? $attribute_options['tooltip_type'] : ( $this->settings['tooltip'] ? 'text' : 'none' ),
		);
	}

	/**
	 * Generate HTML markup for smart swatches based on provided parameters.
	 *
	 * @param string     $type Attribute type ('color', 'image', 'img_with_label').
	 * @param array      $args Attributes settings options.
	 * @param WC_Product $product Product object.
	 * @param string     $common_style Common style for the swatches.
	 * @param array      $settings Settings for the smart swatches.
	 * @return string HTML markup for the smart swatches.
	 */
	private function generate_smart_swatches_html( $type, $args, $product, $common_style, $settings ) {
		$attr_limit           = isset( $this->settings['attr_limit'] ) ? $this->settings['attr_limit'] : 5;
		$display_per_view     = ! empty( $this->settings['display_per_view'] ) ? $this->settings['display_per_view'] : 5;
		$attr_terms_array     = $this->helper->get_attr_data( $product->get_id(), $args, $attr_limit );
		$available_variations = $this->helper->get_available_variations( $product );
		$attr_terms           = $attr_terms_array['attributes'];
		$more_link            = $attr_terms_array['more_link'];
		$get_attribute_name   = wc_variation_attribute_name( $args['attribute'] );
		$tooltip_class        = $this->settings['tooltip'] ? ' smart-swatch-tooltip' : '';
		$tooltip_type         = $settings['tooltip_type'];
		$swatches_image_size  = ! empty( $this->settings['thumbnails_sizes'] ) ? $this->settings['thumbnails_sizes'] : 'smart_swatches_image_size';
		$html                 = "<div class='sp-smart-swatches-container' data-display_per_view='" . esc_attr( $display_per_view ) . "' data-swatches-attr='" . esc_attr( $get_attribute_name ) . "' data-showstyle='" . esc_attr( $settings['shop_page_show_style'] ) . "' data-product-showstyle='" . esc_attr( $settings['product_page_show_style'] ) . "'>";
		foreach ( $attr_terms as $term ) {
			switch ( $type ) {
				case 'color':
					$html .= $this->helper->generate_smart_swatch_html( $term, $args, $available_variations, $common_style, $tooltip_class, $this->settings, $get_attribute_name, 'color', $swatches_image_size, $tooltip_type );
					break;
				case 'image':
					$html .= $this->helper->generate_smart_swatch_html( $term, $args, $available_variations, $common_style, $tooltip_class, $this->settings, $get_attribute_name, 'image', $swatches_image_size, $tooltip_type );
					break;
				case 'img_with_label':
					$html .= $this->helper->generate_smart_swatch_html( $term, $args, $available_variations, $common_style, $tooltip_class, $this->settings, $get_attribute_name, 'image_with_label', $swatches_image_size, $tooltip_type );
					break;
				case 'label':
					$html .= $this->helper->generate_smart_swatch_html( $term, $args, $available_variations, $common_style, $tooltip_class, $this->settings, $get_attribute_name, 'label', $swatches_image_size, $tooltip_type );
					break;
			}
		}

		$html .= $more_link ? '<span class="sp-smart-more-link" >' . $more_link . '</span>' : '';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Generate HTML markup for smart swatches radio inputs based on provided parameters.
	 *
	 * @param array      $args Attributes settings options.
	 * @param WC_Product $product Product object.
	 * @return string HTML markup for the smart swatches radio inputs.
	 */
	private function generate_smart_swatches_radio_html( $args, $product ) {
		$attr_limit           = isset( $this->settings['attr_limit'] ) ? $this->settings['attr_limit'] : 5;
		$display_per_view     = ! empty( $this->settings['display_per_view'] ) ? $this->settings['display_per_view'] : 5;
		$attr_terms           = $this->helper->get_attr_data( $product->get_id(), $args, $attr_limit )['attributes'];
		$get_attribute_name   = wc_variation_attribute_name( $args['attribute'] );
		$available_variations = $this->helper->get_available_variations( $product );
		$html                 = "<div class='sp-smart-swatches-container' data-display_per_view='" . esc_attr( $display_per_view ) . "' data-swatches-attr='" . esc_attr( $get_attribute_name ) . "' >";
		foreach ( $attr_terms as $term ) {
			$html .= $this->helper->generate_smart_swatch_radio_input_html( $term, $args, $available_variations, $get_attribute_name, $product->get_id() );
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Generates HTML markup for auto-convert smart swatches based on provided parameters.
	 *
	 * @param array      $args Attributes settings options.
	 * @param WC_Product $product Product object.
	 * @param string     $common_style Common style for the swatches.
	 * @param array      $settings Settings for the smart swatches.
	 * @return string HTML markup for the auto-convert smart swatches.
	 */
	private function generate_auto_convert_html( $args, $product, $common_style, $settings ) {
		$attr_limit           = isset( $this->settings['attr_limit'] ) ? $this->settings['attr_limit'] : 5;
		$display_per_view     = ! empty( $this->settings['display_per_view'] ) ? $this->settings['display_per_view'] : 5;
		$attr_terms           = $this->helper->get_attr_data( $product->get_id(), $args, $attr_limit )['attributes'];
		$get_attribute_name   = wc_variation_attribute_name( $args['attribute'] );
		$auto_convert_button  = $this->settings['dropdwon_to_button'];
		$auto_convert_image   = $this->settings['dropdwon_to_image'];
		$tooltip_class        = $this->settings['tooltip'] ? ' smart-swatch-tooltip' : '';
		$tooltip_type         = $settings['tooltip_type'];
		$available_variations = $this->helper->get_available_variations( $product );

		$common_style .= 'min-width:' . $this->settings['attr_box_size']['width'] . 'px;';
		$common_style .= 'min-height:' . $this->settings['attr_box_size']['height'] . 'px;';
		$common_style .= 'border-radius:' . $this->settings['shop_swatch_border']['radius'] . 'px;';
		$html          = "<div class='sp-smart-swatches-container' data-display_per_view='" . esc_attr( $display_per_view ) . "' data-swatches-attr='" . esc_attr( $get_attribute_name ) . "' data-showstyle='" . esc_attr( $settings['shop_page_show_style'] ) . "' data-product-showstyle='" . esc_attr( $settings['product_page_show_style'] ) . "'>";
		if ( $auto_convert_image ) {
			foreach ( $attr_terms as $term ) {
				$html .= $this->helper->generate_smart_swatch_html( $term, $args, $available_variations, $common_style, $tooltip_class, $this->settings, $get_attribute_name, 'auto_convert_image', $tooltip_type );
			}
		} else {
			foreach ( $attr_terms as $term ) {
				$html .= $this->helper->generate_smart_swatch_html( $term, $args, $available_variations, $common_style, $tooltip_class, $this->settings, $get_attribute_name, 'auto_convert_button', $tooltip_type );
			}
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Check if auto conversion to button or image is needed.
	 *
	 * @param string $type Attribute type.
	 * @return bool
	 */
	private function should_convert_to_button_or_image( $type ) {
		return 'label' !== $type && ! $this->settings['dropdwon_to_button'] && ! $this->settings['dropdwon_to_image'];
	}

	/**
	 * Generates swatches html for filters.
	 *
	 * @param string  $term_html default html.
	 * @param object  $term current term object.
	 * @param string  $link filter link.
	 * @param integer $count total product associated with term count.
	 * @return string
	 * @since 1.0.0
	 */
	public function filter_widget_term_html( $term_html, $term, $link, $count ) {
		$filter_by_widget = isset( $this->settings['swatch_widget'] ) ? $this->settings['swatch_widget'] : false;
		if ( ! $filter_by_widget || ! $this->settings['archive_swatch'] ) {
			return $term_html;
		}
		$current_taxonomy        = $term->taxonomy;
		$type                    = $this->helper->get_attribute_type( $current_taxonomy );
		$container_class         = '';
		$attribute_full_name     = wc_variation_attribute_name( $current_taxonomy );
		$attr_id                 = wc_attribute_taxonomy_id_by_name( $current_taxonomy );
		$attribute_options       = get_option( 'smart_swatches_smart_swatches_attr_' . $attr_id );
		$shape                   = isset( $attribute_options['attr_shape'] ) ? $attribute_options['attr_shape'] : 'square';
		$attr_shape_size         = isset( $attribute_options['attr_shape_size'] ) && is_numeric( $attribute_options['attr_shape_size'] ) ? (string) $attribute_options['attr_shape_size'] : '30';
		$product_page_show_style = isset( $attribute_options['product_page_show_style'] ) ? $attribute_options['product_page_show_style'] : 'default';
		$tooltip_type            = isset( $attribute_options['tooltip_type'] ) ? $attribute_options['product_page_show_style'] : 'text';
		$border_radius           = '0px';
		$disable_stock_out       = $this->settings['disable_stock_out'];
		$swatches_image_size     = ! empty( $this->settings['thumbnails_sizes'] ) ? $this->settings['thumbnails_sizes'] : 'smart_swatches_image_size';
		$common_style            = '';
		if ( 'color' === $type || 'image' === $type ) {
			switch ( $shape ) {
				case 'circle':
					$border_radius = '100%';
					break;
				case 'square':
					$border_radius = '0px';
					break;
				case 'radius':
					$border_radius = '3px';
					break;
				default:
					break;
			}
			$common_style  = 'min-width:' . $attr_shape_size . 'px;';
			$common_style .= 'min-height:' . $attr_shape_size . 'px;';
			$common_style .= 'border-radius:' . $border_radius . ';';
		}
		switch ( $type ) {
			case 'color':
				$html         = "<div class='sp-smart-swatches-container " . esc_attr( $container_class ) . "'>";
				$term_id      = $term->term_id;
				$term_name    = ! empty( $term->name ) ? $term->name : '';
				$color_meta   = get_term_meta( $term_id, 'ssp_attribute_options_' . $current_taxonomy, true );
				$color_type   = isset( $color_meta['color_type'] ) ? $color_meta['color_type'] : 'single_color';
				$multi_color  = isset( $color_meta['multi_color'] ) ? $color_meta['multi_color'] : array(
					'color-1' => '',
					'color-2' => '',
				);
				$single_color = isset( $color_meta['single_color'] ) ? $color_meta['single_color'] : '#02ff67';
				$tooltip_text = isset( $color_meta['tooltip_text'] ) ? $color_meta['tooltip_text'] : $term_name;
				$style        = $common_style;
				$inner_style  = 'background-color:' . TermSwatch::css_color( $single_color ) . ';';
				$html        .= "<div class='sp-smart-swatches-item ' title='" . esc_attr( $term_name ) . "' data-title='" . esc_attr( $term_name ) . "' data-tooltip='" . esc_attr( $tooltip_text ) . "' style='" . esc_attr( $style ) . "'>" . '<div class="sp-smart-swatches-inner" style="' . esc_attr( $inner_style ) . '"></div></div>';
				$html        .= esc_attr( $term_name ) . '<span class="count">(' . $count . ')</span></div>';
				break;
			case 'image':
				$html          = "<div class='sp-smart-swatches-container " . esc_attr( $container_class ) . "' data-swatches-attr='" . esc_attr( $attribute_full_name ) . "'>";
				$term_id       = $term->term_id;
				$term_name     = ! empty( $term->name ) ? $term->name : '';
				$image_meta    = get_term_meta( $term_id, 'ssp_attribute_options_' . $current_taxonomy, true );
				$tooltip_text  = isset( $image_meta['tooltip_text'] ) ? $image_meta['tooltip_text'] : $term_name;
				$tooltip_image = isset( $image_meta['tooltip_image'] ) ? $image_meta['tooltip_image'] : '';
				$image         = isset( $image_meta['smart_swatch_image'] ) ? $image_meta['smart_swatch_image'] : '';
				if ( filter_var( $image, FILTER_VALIDATE_URL ) ) {
					// $image is a URL
					$image_url = $image;
				} else {
					// $image is an attachment ID
					$image_url = wp_get_attachment_image_url( $image, $swatches_image_size );
				}
				$image_url   = ! empty( $image_url ) ? $image_url : wc_placeholder_img_src();
				$style       = $common_style;
				$inner_style = "background-image:url('" . TermSwatch::css_url( $image_url ) . "');background-size:cover;";
				$html       .= "<div class='sp-smart-swatches-item sp-smart-swatch-image-option' data-title='" . esc_attr( $term_name ) . "' data-tooltip='" . esc_attr( $tooltip_text ) . "' style='" . esc_attr( $style ) . "'>" . '<div class="sp-smart-swatches-inner" style="' . esc_attr( $inner_style ) . '"></div></div>';
				$html       .= esc_attr( $term_name ) . '<span class="count">(' . $count . ')</span></div>';
				break;
			case 'img_with_label':
				$html          = "<div class='sp-smart-swatches-container " . esc_attr( $container_class ) . "' data-swatches-attr='" . esc_attr( $attribute_full_name ) . "'>";
				$term_id       = $term->term_id;
				$term_name     = ! empty( $term->name ) ? $term->name : '';
				$image_meta    = get_term_meta( $term_id, 'ssp_attribute_options_' . $current_taxonomy, true );
				$tooltip_text  = isset( $image_meta['tooltip_text'] ) ? $image_meta['tooltip_text'] : $term_name;
				$tooltip_image = isset( $image_meta['tooltip_image'] ) ? $image_meta['tooltip_image'] : '';
				$image         = isset( $image_meta['smart_swatch_image'] ) ? $image_meta['smart_swatch_image'] : '';
				if ( filter_var( $image, FILTER_VALIDATE_URL ) ) {
					// $image is a URL
					$image_url = $image;
				} else {
					// $image is an attachment ID
					$image_url = wp_get_attachment_image_url( $image, $swatches_image_size );
				}
				$image_url   = ! empty( $image_url ) ? $image_url : wc_placeholder_img_src();
				$image_url   = str_replace( ' ', '%20', $image_url );
				$style       = $common_style;
				$inner_style = "background-image:url('" . TermSwatch::css_url( $image_url ) . "');background-size:cover;";
				$html       .= "<div class='sp-smart-swatches-item sp-smart-swatch-image-option sp-smart-swatch-image-option-with-label' data-title='" . esc_attr( $term_name ) . "' data-tooltip='" . esc_attr( $tooltip_text ) . "' style='" . esc_attr( $style ) . "'>";
				$html       .= '<div class="sp-smart-swatches-inner" style="' . esc_attr( $inner_style ) . '"></div><div class="sp-smart-swatches-item-text">' . esc_html( $term_name ) . '<span class="count">(' . $count . ')</span></div></div>';
				$html       .= '</div>';
				break;
			case 'radio_btn':
				$html         = "<div class='sp-smart-swatches-container " . esc_attr( $container_class ) . "' data-watches-attr='" . esc_attr( $attribute_full_name ) . "'>";
				$term_id      = $term->term_id;
				$term_name    = ! empty( $term->name ) ? $term->name : '';
				$image_meta   = get_term_meta( $term_id, 'ssp_attribute_options_' . $current_taxonomy, true );
				$tooltip_text = isset( $image_meta['tooltip_text'] ) ? $image_meta['tooltip_text'] : $term_name;
				$html        .= '<label class="sp-smart-swatches-container sp-smart-swatches-item-radio-input-wrapper"><input name="name" class="sp-smart-swatches-item-radio-input" type="radio" value="' . esc_attr( $term_name ) . '"  /><span class="variable-item-radio-value-wrapper">' . esc_html( $term_name ) . '</span><span class="count">(' . $count . ')</span></label>';
				$html        .= '</div>';
				break;
			default:
				$auto_convert_button = $this->settings['dropdwon_to_button'];
				$auto_convert_image  = $this->settings['dropdwon_to_image'];
				if ( 'label' !== $type && ! $auto_convert_button && ! $auto_convert_image ) {
					break;
				}
				$html         = "<div class='sp-smart-swatches-container " . esc_attr( $container_class ) . "' data-swatches-attr='" . esc_attr( $attribute_full_name ) . "'>";
				$image_url    = '';
				$term_id      = $term->term_id;
				$term_name    = ! empty( $term->name ) ? $term->name : '';
				$image_meta   = get_term_meta( $term_id, 'ssp_attribute_options_' . $current_taxonomy, true );
				$tooltip_text = isset( $image_meta['tooltip_text'] ) ? $image_meta['tooltip_text'] : $term_name;
				$style        = $common_style;
				$html        .= "<div class='sp-smart-swatches-item sp-smart-swatch-label-option'  data-title='" . esc_attr( $term_name ) . "' style='" . esc_attr( $style ) . "'>" . '<div class="sp-smart-swatches-inner">' . esc_html( $term_name ) . '<span class="count">(' . $count . ')</span></div></div>';
				$html        .= '</div>';
				break;
		}
		if ( ! empty( $html ) ) {
			return '<a ref="nofollow" style="border-radius:' . esc_attr( $border_radius ) . '" href="' . esc_url( $link ) . '">' . $html . '</a>';
		}
		return $term_html;
	}
}
