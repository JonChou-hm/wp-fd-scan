<?php
/**
 * WooCommerce integration.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Woo;

use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Woo\Widgets\MiniCart;
use Hosturia\Builder\Woo\Widgets\Products;
use Hosturia\Builder\Woo\Widgets\WooPart;

defined( 'ABSPATH' ) || exit;

/**
 * Everything WooCommerce, loaded only when WooCommerce is active:
 * - declares compatibility with order tables (HPOS) and the cart and
 *   checkout blocks;
 * - registers the WooCommerce widgets;
 * - keeps the mini cart up to date through WooCommerce's cart fragments.
 *
 * Cart, checkout and account are wrapped, never rebuilt: WooCommerce prints
 * them (block or classic shortcode), so payment gateways and extensions work.
 */
final class WooIntegration {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );

		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_action( 'hosturia_builder/components/register', array( $this, 'widgets' ) );
		add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'fragments' ) );
	}

	/**
	 * Tell WooCommerce this plugin works with its newer storage and blocks.
	 */
	public function declare_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', HOSTURIA_BUILDER_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', HOSTURIA_BUILDER_FILE, true );
		}
	}

	/**
	 * Register the WooCommerce widgets.
	 *
	 * @param ComponentRegistry $registry Widgets.
	 */
	public function widgets( ComponentRegistry $registry ): void {
		$registry->add( new Products() );
		$registry->add( new MiniCart() );

		$registry->add(
			new WooPart(
				'product-price',
				__( 'Product price', 'hosturia-builder' ),
				'tag',
				array( 'price', 'woocommerce' ),
				static fn( array $s ) => self::with_product( (int) ( $s['product'] ?? 0 ), static fn( \WC_Product $p ) => print( '<p class="price">' . wp_kses_post( $p->get_price_html() ) . '</p>' ) ),
				true,
				'',
				array(),
				true
			)
		);

		$registry->add(
			new WooPart(
				'add-to-cart',
				__( 'Add to cart', 'hosturia-builder' ),
				'shopping-cart',
				array( 'buy', 'button', 'woocommerce' ),
				static fn( array $s ) => self::add_to_cart( (int) ( $s['product'] ?? 0 ) ),
				true,
				'wp:wc-add-to-cart,wp:wc-add-to-cart-variation',
				array(),
				true
			)
		);

		$this->product_parts( $registry );

		$mode = array(
			'mode',
			__( 'Display', 'hosturia-builder' ),
			array(
				'block'   => __( 'WooCommerce block (as on its page)', 'hosturia-builder' ),
				'classic' => __( 'Classic (shortcode)', 'hosturia-builder' ),
			),
			'block',
		);
		foreach ( array(
			'cart'     => array( __( 'Cart', 'hosturia-builder' ), 'shopping-cart' ),
			'checkout' => array( __( 'Checkout', 'hosturia-builder' ), 'credit-card' ),
		) as $page => $meta ) {
			$registry->add(
				new WooPart(
					'woo-' . $page,
					$meta[0],
					$meta[1],
					array( $page, 'woocommerce' ),
					static fn( array $s ) => self::page( $page, (string) ( $s['mode'] ?? 'block' ) ),
					false,
					'',
					$mode
				)
			);
		}
		$registry->add(
			new WooPart(
				'woo-my-account',
				__( 'My account', 'hosturia-builder' ),
				'user',
				array( 'account', 'login', 'orders', 'woocommerce' ),
				static fn(): string => do_shortcode( '[woocommerce_my_account]' ),
				false
			)
		);
	}

	/**
	 * Parts of a product page and the shop, printed by WooCommerce's own
	 * template functions (for Single Product and Product Archive templates).
	 *
	 * @param ComponentRegistry $registry Widgets.
	 */
	private function product_parts( ComponentRegistry $registry ): void {
		$parts = array(
			'product-gallery'     => array( __( 'Product images', 'hosturia-builder' ), 'image', 'woocommerce_show_product_images' ),
			'product-description' => array( __( 'Product short description', 'hosturia-builder' ), 'text', 'woocommerce_template_single_excerpt' ),
			'product-rating'      => array( __( 'Product rating', 'hosturia-builder' ), 'star', 'woocommerce_template_single_rating' ),
			'product-stock'       => array( __( 'Product stock', 'hosturia-builder' ), 'package', static fn( \WC_Product $p ): string => wc_get_stock_html( $p ) ),
			'product-meta'        => array( __( 'Product meta (SKU, categories)', 'hosturia-builder' ), 'tag', 'woocommerce_template_single_meta' ),
			'product-tabs'        => array( __( 'Product tabs (description, reviews)', 'hosturia-builder' ), 'layout-dashboard', 'woocommerce_output_product_data_tabs' ),
			'product-related'     => array( __( 'Related products', 'hosturia-builder' ), 'layout-grid', 'woocommerce_output_related_products' ),
			'product-upsells'     => array( __( 'Upsells', 'hosturia-builder' ), 'trending-up', 'woocommerce_upsell_display' ),
		);

		foreach ( $parts as $name => $part ) {
			$callback = $part[2];
			$registry->add(
				new WooPart(
					$name,
					$part[0],
					$part[1],
					array( 'product', 'woocommerce' ),
					static fn() => self::with_product( 0, static fn( \WC_Product $p ) => is_string( $callback ) ? $callback() : $callback( $p ) ),
					true,
					'product-gallery' === $name ? 'wp:wc-single-product,wp:flexslider,wp:photoswipe-ui-default,wp:zoom' : ''
				)
			);
		}

		$registry->add( new WooPart( 'cart-cross-sells', __( 'Cart cross-sells', 'hosturia-builder' ), 'gift', array( 'cart', 'woocommerce' ), static fn() => null !== WC()->cart && woocommerce_cross_sell_display() ) );
		$registry->add( new WooPart( 'shop-notices', __( 'Shop notices', 'hosturia-builder' ), 'info', array( 'notices', 'messages', 'woocommerce' ), static fn() => woocommerce_output_all_notices() ) );
		$registry->add(
			new WooPart(
				'shop-sorting',
				__( 'Result count and sorting', 'hosturia-builder' ),
				'filter',
				array( 'sort', 'order', 'shop', 'woocommerce' ),
				static function (): void {
					echo '<div class="tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-4">';
					woocommerce_result_count();
					woocommerce_catalog_ordering();
					echo '</div>';
				}
			)
		);
	}

	/**
	 * Mini cart count and total after AJAX add to cart.
	 *
	 * @param array<string, string> $fragments Fragments (selector => HTML).
	 * @return array<string, string>
	 */
	public function fragments( array $fragments ): array {
		if ( null !== WC()->cart ) {
			$fragments[ 'span.' . MiniCart::COUNT_CLASS ] = MiniCart::count_html( MiniCart::count() );
			$fragments[ 'span.' . MiniCart::TOTAL_CLASS ] = MiniCart::total_html( MiniCart::total() );
		}

		return $fragments;
	}

	/**
	 * Run a callback with a product: the chosen one (published and
	 * visible), or the current product page's.
	 *
	 * @param int      $id       Chosen product id, or 0.
	 * @param \Closure $callback fn( WC_Product ): string|void — returned HTML, or prints through WooCommerce templates.
	 * @return string The HTML the callback returned ('' when it prints).
	 */
	public static function with_product( int $id, \Closure $callback ): string {
		if ( $id <= 0 ) {
			$current = $GLOBALS['product'] ?? null;
			if ( ! $current instanceof \WC_Product && is_singular( 'product' ) ) {
				$current = wc_get_product( get_queried_object_id() );
			}
			$returned = $current instanceof \WC_Product ? $callback( $current ) : '';

			return is_string( $returned ) ? $returned : '';
		}

		$product = wc_get_product( $id );
		if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_visible() ) {
			return '';
		}

		$saved_post    = $GLOBALS['post'] ?? null;
		$saved_product = $GLOBALS['product'] ?? null;
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce templates read these; restored below.
		$GLOBALS['post']    = get_post( $id );
		$GLOBALS['product'] = $product;
		try {
			$returned = $callback( $product );
		} finally {
			$GLOBALS['post']    = $saved_post;
			$GLOBALS['product'] = $saved_product;
		}
		// phpcs:enable

		return is_string( $returned ) ? $returned : '';
	}

	/**
	 * Add to cart: the full product form on the product's own page (quantity,
	 * variations), else WooCommerce's AJAX add-to-cart button.
	 *
	 * @param int $id Chosen product id, or 0 for the current product.
	 */
	private static function add_to_cart( int $id ): void {
		$on_product_page = 0 === $id && is_singular( 'product' );

		self::with_product(
			$id,
			static function () use ( $on_product_page ): void {
				if ( $on_product_page ) {
					woocommerce_template_single_add_to_cart();
					return;
				}
				woocommerce_template_loop_add_to_cart();
			}
		);
	}

	/**
	 * Cart or checkout as WooCommerce prints it: the block saved on its
	 * page (so its layout and settings are kept), or the classic shortcode.
	 *
	 * @param string $page cart or checkout.
	 * @param string $mode block or classic.
	 * @return string WooCommerce's HTML (escaped again with the page through wp_kses()).
	 */
	private static function page( string $page, string $mode ): string {
		if ( 'block' === $mode ) {
			$page_id = (int) wc_get_page_id( $page );
			$content = $page_id > 0 ? (string) get_post_field( 'post_content', $page_id ) : '';
			$name    = 'woocommerce/' . $page;
			foreach ( parse_blocks( $content ) as $block ) {
				if ( ( $block['blockName'] ?? '' ) === $name ) {
					return render_block( $block );
				}
			}
		}

		// No block saved on the page, or classic chosen.
		return do_shortcode( '[woocommerce_' . $page . ']' );
	}
}
