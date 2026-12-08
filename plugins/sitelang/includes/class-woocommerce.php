<?php
/**
 * WooCommerce compatibility.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps translated products linked and optionally inheriting commerce data.
 */
final class WooCommerce {
	/**
	 * Languages service.
	 *
	 * @var Languages
	 */
	private $languages;

	/**
	 * Mapping repository.
	 *
	 * @var Mapping_Repository
	 */
	private $mapping;

	/**
	 * Translation service.
	 *
	 * @var Translation_Service
	 */
	private $translations;

	/**
	 * Router.
	 *
	 * @var Router
	 */
	private $router;

	/**
	 * Save guard.
	 *
	 * @var bool
	 */
	private $syncing = false;

	/**
	 * Translation product captured during add-to-cart normalization.
	 *
	 * @var int
	 */
	private $pending_cart_translation_id = 0;

	/**
	 * Constructor.
	 *
	 * @param Languages           $languages Languages service.
	 * @param Mapping_Repository  $mapping Mapping repository.
	 * @param Translation_Service $translations Translation service.
	 * @param Router              $router Router.
	 */
	public function __construct( Languages $languages, Mapping_Repository $mapping, Translation_Service $translations, Router $router ) {
		$this->languages    = $languages;
		$this->mapping      = $mapping;
		$this->translations = $translations;
		$this->router       = $router;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'save_post_product', array( $this, 'sync_inherited_translations' ), 50, 3 );
		add_action( 'sitelang_translation_created', array( $this, 'sync_translation_sku' ), 20, 3 );
		add_action( 'sitelang_ai_translation_applied', array( $this, 'sync_translation_sku' ), 20, 3 );
		add_action( 'sitelang_ai_full_translation_applied', array( $this, 'sync_translation_media' ), 20, 3 );
		add_filter( 'wc_product_has_unique_sku', array( $this, 'allow_linked_duplicate_sku' ), 10, 3 );
		add_action( 'pre_get_posts', array( $this, 'filter_product_queries_by_language' ) );
		add_filter( 'woocommerce_product_query_meta_query', array( $this, 'filter_woocommerce_product_meta_query' ), 10, 2 );
		add_filter( 'woocommerce_shortcode_products_query', array( $this, 'filter_shortcode_products_query' ), 10, 3 );
		add_filter( 'woocommerce_related_products', array( $this, 'filter_related_product_ids' ), 10, 3 );
		add_filter( 'woocommerce_product_upsell_ids', array( $this, 'filter_upsell_product_ids' ), 10, 2 );
		add_filter( 'woocommerce_product_crosssell_ids', array( $this, 'filter_crosssell_product_ids' ), 10, 2 );
		add_action( 'wp', array( $this, 'persist_language' ) );
		add_filter( 'woocommerce_get_cart_url', array( $this, 'localize_cart_url' ) );
		add_filter( 'woocommerce_get_checkout_url', array( $this, 'localize_checkout_url' ) );
		add_filter( 'woocommerce_get_myaccount_page_permalink', array( $this, 'localize_account_url' ) );
		add_filter( 'woocommerce_get_return_url', array( $this, 'localize_url' ) );
		add_filter( 'woocommerce_get_cancel_order_url', array( $this, 'localize_url' ) );
		add_filter( 'woocommerce_get_endpoint_url', array( $this, 'localize_endpoint_url' ), 10, 4 );
		add_filter( 'woocommerce_is_cart', array( $this, 'is_translated_cart' ) );
		add_filter( 'woocommerce_is_checkout', array( $this, 'is_translated_checkout' ) );
		add_filter( 'woocommerce_is_order_received_page', array( $this, 'is_translated_order_received_page' ) );
		add_filter( 'woocommerce_is_account_page', array( $this, 'is_translated_account_page' ) );
		add_filter( 'woocommerce_add_to_cart_product_id', array( $this, 'normalize_add_to_cart_product_id' ) );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_language_data' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_name', array( $this, 'cart_item_name' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_permalink', array( $this, 'cart_item_permalink' ), 10, 3 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'localize_order_line_item' ), 10, 4 );
	}

	/**
	 * Keep translated products free of SKU and owned stock quantity.
	 *
	 * @param int    $translation_id Translation product ID.
	 * @param int    $original_id Original product ID.
	 * @param string $language_code Language code.
	 * @return void
	 */
	public function sync_translation_sku( $translation_id, $original_id, $language_code ) {
		$this->translations->sync_translated_product_skus( $original_id, $translation_id, $language_code );
	}

	/**
	 * Refresh featured/gallery images after an explicit full product translation.
	 *
	 * @param int    $translation_id Translation product ID.
	 * @param int    $original_id Original product ID.
	 * @param string $language_code Language code.
	 * @return void
	 */
	public function sync_translation_media( $translation_id, $original_id, $language_code ) {
		unset( $language_code );
		$this->translations->sync_product_media_snapshot( $original_id, $translation_id );
	}

	/**
	 * Sync inherited product data from original to translated products.
	 *
	 * @param int      $post_id Product ID.
	 * @param \WP_Post $post Product post.
	 * @param bool     $update Is update.
	 * @return void
	 */
	public function sync_inherited_translations( $post_id, $post, $update ) {
		if ( $this->syncing || wp_is_post_revision( $post_id ) || ! $update ) {
			return;
		}

		if ( $this->mapping->is_translation( $post_id ) ) {
			return;
		}

		$rows = $this->mapping->get_translations_for_original( $post_id );
		if ( empty( $rows ) ) {
			return;
		}

		$this->syncing = true;

		foreach ( $rows as $row ) {
			if ( empty( $row->inherit_product_data ) ) {
				continue;
			}

			$this->translations->sync_product_data( $post_id, (int) $row->translation_id );
		}

		$this->syncing = false;
	}

	/**
	 * Allow duplicate SKUs among linked original/translated products.
	 *
	 * @param bool        $unique Whether SKU is unique.
	 * @param int         $product_id Product ID being saved.
	 * @param string|null $sku SKU.
	 * @return bool
	 */
	public function allow_linked_duplicate_sku( $unique, $product_id, $sku ) {
		if ( $unique || ! $sku ) {
			return $unique;
		}

		$root_id = $this->mapping->get_root_id( $product_id );
		if ( ! $root_id ) {
			return $unique;
		}

		$linked_ids = array( $root_id );
		foreach ( $this->mapping->get_translations_for_original( $root_id ) as $row ) {
			$linked_ids[] = (int) $row->translation_id;
		}

		$product_id_with_sku = function_exists( 'wc_get_product_id_by_sku' ) ? wc_get_product_id_by_sku( $sku ) : 0;
		return $product_id_with_sku && in_array( (int) $product_id_with_sku, $linked_ids, true );
	}

	/**
	 * Keep translated products out of default-language catalog archives.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public function filter_product_queries_by_language( $query ) {
		if ( is_admin() || ! $query instanceof \WP_Query ) {
			return;
		}

		if ( $query->is_singular() || $query->get( 'p' ) || $query->get( 'page_id' ) || $query->get( 'name' ) ) {
			return;
		}

		if ( ! $this->is_product_query( $query ) ) {
			return;
		}

		$language = $this->get_query_language();
		$meta_query = $this->append_product_language_meta_query( (array) $query->get( 'meta_query' ), $language );
		$query->set( 'meta_query', $meta_query );
	}

	/**
	 * Filter meta query for WC product data stores and loops.
	 *
	 * @param array<int,mixed> $meta_query Meta query.
	 * @param mixed            $query Query object.
	 * @return array<int,mixed>
	 */
	public function filter_woocommerce_product_meta_query( $meta_query, $query ) {
		return $this->append_product_language_meta_query( (array) $meta_query, $this->get_query_language() );
	}

	/**
	 * Filter WooCommerce shortcode product queries by active language.
	 *
	 * @param array<string,mixed> $query_args Query args.
	 * @param array<string,mixed> $attributes Shortcode attributes.
	 * @param string              $type Shortcode type.
	 * @return array<string,mixed>
	 */
	public function filter_shortcode_products_query( $query_args, $attributes, $type ) {
		$query_args['meta_query'] = $this->append_product_language_meta_query(
			isset( $query_args['meta_query'] ) && is_array( $query_args['meta_query'] ) ? $query_args['meta_query'] : array(),
			$this->get_query_language()
		);

		return $query_args;
	}

	/**
	 * Filter related product IDs to match the current language.
	 *
	 * @param array<int,int> $related_posts Related IDs.
	 * @param int            $product_id Current product ID.
	 * @param array<string,mixed> $args Query args.
	 * @return array<int,int>
	 */
	public function filter_related_product_ids( $related_posts, $product_id, $args ) {
		return $this->localize_product_id_list( (array) $related_posts, $this->get_query_language() );
	}

	/**
	 * Filter upsell product IDs to match the current language.
	 *
	 * @param array<int,int> $upsell_ids Upsell IDs.
	 * @param \WC_Product    $product Product.
	 * @return array<int,int>
	 */
	public function filter_upsell_product_ids( $upsell_ids, $product ) {
		return $this->localize_product_id_list( (array) $upsell_ids, $this->get_query_language() );
	}

	/**
	 * Filter cross-sell product IDs to match the current language.
	 *
	 * @param array<int,int> $crosssell_ids Cross-sell IDs.
	 * @param \WC_Product    $product Product.
	 * @return array<int,int>
	 */
	public function filter_crosssell_product_ids( $crosssell_ids, $product ) {
		return $this->localize_product_id_list( (array) $crosssell_ids, $this->get_query_language() );
	}

	/**
	 * Persist selected frontend language through cart and checkout.
	 *
	 * @return void
	 */
	public function persist_language() {
		if ( $this->should_bypass_language_cookie_logic() ) {
			return;
		}

		$language = $this->get_request_language();

		if ( function_exists( 'WC' ) && WC() && WC()->session ) {
			WC()->session->set( 'sitelang_language', $language );
		}

		if ( function_exists( 'wc_setcookie' ) ) {
			wc_setcookie( 'sitelang_language', $language, time() + MONTH_IN_SECONDS );
		}
	}

	/**
	 * Prefix WooCommerce URLs with the active/customer language.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public function localize_url( $url ) {
		if ( $this->should_bypass_language_cookie_logic() ) {
			return $url;
		}

		$language = $this->get_customer_language();
		if ( ! $language || $language === $this->languages->get_default_code() ) {
			return $this->router->unprefix_url( $url );
		}

		$page_key = $this->get_woocommerce_page_key_for_url( $url );
		if ( $page_key ) {
			return $this->localize_woocommerce_page_url( $url, $page_key, $language );
		}

		return $this->router->prefix_url( $url, $language );
	}

	/**
	 * Return the cart URL for the active SiteLang language.
	 *
	 * @param string $url Cart URL.
	 * @return string
	 */
	public function localize_cart_url( $url ) {
		return $this->localize_woocommerce_page_url( $url, 'cart' );
	}

	/**
	 * Return the checkout URL for the active SiteLang language.
	 *
	 * @param string $url Checkout URL.
	 * @return string
	 */
	public function localize_checkout_url( $url ) {
		return $this->localize_woocommerce_page_url( $url, 'checkout' );
	}

	/**
	 * Return the account URL for the active SiteLang language.
	 *
	 * @param string $url Account URL.
	 * @return string
	 */
	public function localize_account_url( $url ) {
		return $this->localize_woocommerce_page_url( $url, 'myaccount' );
	}

	/**
	 * Resolve a WooCommerce system URL to its linked translated page.
	 *
	 * Prefixing the original URL alone can display translated commerce strings on
	 * the English system page. A ready page mapping must take precedence so custom
	 * translated Cart, Checkout, and Account content is used as well.
	 *
	 * @param string      $url URL to localize.
	 * @param string      $page_key WooCommerce page key.
	 * @param string|null $language Optional language override.
	 * @return string
	 */
	private function localize_woocommerce_page_url( $url, $page_key, $language = null ) {
		if ( $this->should_bypass_language_cookie_logic() || ! function_exists( 'wc_get_page_id' ) ) {
			return $url;
		}

		$language = $language ? $this->languages->sanitize_code( $language ) : $this->get_customer_language();
		if ( ! $language || $language === $this->languages->get_default_code() ) {
			return $this->router->unprefix_url( $url );
		}

		$original_id = absint( wc_get_page_id( $page_key ) );
		if ( ! $original_id ) {
			return $this->router->prefix_url( $url, $language );
		}

		$translation_id = $this->mapping->get_ready_translation_id( $original_id, $language );
		if ( ! $translation_id ) {
			return $this->router->prefix_url( $url, $language );
		}

		$original_url   = get_permalink( $original_id );
		$translation_url = get_permalink( $translation_id );
		if ( ! $original_url || ! $translation_url ) {
			return $this->router->prefix_url( $url, $language );
		}

		if ( $this->url_uses_base( $url, $translation_url ) ) {
			return $url;
		}

		$unprefixed_url = $this->router->unprefix_url( $url );
		$localized      = $this->replace_url_base( $unprefixed_url, $original_url, $translation_url );

		return $localized ? $localized : $translation_url;
	}

	/**
	 * Detect whether a URL belongs to a mapped WooCommerce system page.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function get_woocommerce_page_key_for_url( $url ) {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return '';
		}

		$unprefixed_url = $this->router->unprefix_url( $url );
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page_key ) {
			$page_id = absint( wc_get_page_id( $page_key ) );
			if ( $page_id && $this->url_uses_base( $unprefixed_url, get_permalink( $page_id ) ) ) {
				return $page_key;
			}
		}

		return '';
	}

	/**
	 * Check whether a URL uses a base URL, including endpoint suffixes.
	 *
	 * @param string $url URL.
	 * @param string $base_url Base URL.
	 * @return bool
	 */
	private function url_uses_base( $url, $base_url ) {
		$url_path  = wp_parse_url( $url, PHP_URL_PATH );
		$base_path = wp_parse_url( $base_url, PHP_URL_PATH );
		if ( ! is_string( $url_path ) || ! is_string( $base_path ) ) {
			return false;
		}

		$url_path  = '/' . trim( $url_path, '/' );
		$base_path = '/' . trim( $base_path, '/' );

		return $url_path === $base_path || 0 === strpos( $url_path . '/', trailingslashit( $base_path ) );
	}

	/**
	 * Replace one internal URL base while retaining endpoint, query, and fragment.
	 *
	 * @param string $url URL to update.
	 * @param string $source_base Source base URL.
	 * @param string $target_base Target base URL.
	 * @return string
	 */
	private function replace_url_base( $url, $source_base, $target_base ) {
		$url_parts    = wp_parse_url( $url );
		$source_parts = wp_parse_url( $source_base );
		$target_parts = wp_parse_url( $target_base );
		if ( ! is_array( $url_parts ) || ! is_array( $source_parts ) || ! is_array( $target_parts ) || empty( $target_parts['host'] ) ) {
			return '';
		}

		$url_path    = isset( $url_parts['path'] ) ? '/' . trim( $url_parts['path'], '/' ) : '/';
		$source_path = isset( $source_parts['path'] ) ? '/' . trim( $source_parts['path'], '/' ) : '/';
		if ( $url_path !== $source_path && 0 !== strpos( $url_path . '/', trailingslashit( $source_path ) ) ) {
			return '';
		}

		$suffix      = ltrim( substr( $url_path, strlen( $source_path ) ), '/' );
		$target_path = isset( $target_parts['path'] ) ? '/' . trim( $target_parts['path'], '/' ) : '/';
		$target_path = user_trailingslashit( trim( $target_path . '/' . $suffix, '/' ) );
		$scheme      = ! empty( $target_parts['scheme'] ) ? $target_parts['scheme'] : ( is_ssl() ? 'https' : 'http' );
		$localized   = $scheme . '://' . $target_parts['host'];

		if ( ! empty( $target_parts['port'] ) ) {
			$localized .= ':' . absint( $target_parts['port'] );
		}

		$localized .= '/' . ltrim( $target_path, '/' );
		if ( ! empty( $url_parts['query'] ) ) {
			$localized .= '?' . $url_parts['query'];
		}
		if ( ! empty( $url_parts['fragment'] ) ) {
			$localized .= '#' . $url_parts['fragment'];
		}

		return $localized;
	}

	/**
	 * Localize WooCommerce endpoint URLs.
	 *
	 * @param string $url Endpoint URL.
	 * @param string $endpoint Endpoint key.
	 * @param string $value Endpoint value.
	 * @param string $permalink Base permalink.
	 * @return string
	 */
	public function localize_endpoint_url( $url, $endpoint, $value, $permalink ) {
		return $this->localize_url( $url );
	}

	/**
	 * Treat translated cart pages as WooCommerce cart pages.
	 *
	 * @param bool $is_cart Existing condition.
	 * @return bool
	 */
	public function is_translated_cart( $is_cart ) {
		return $is_cart || $this->is_translated_woocommerce_page( 'cart' );
	}

	/**
	 * Treat translated checkout pages/endpoints as WooCommerce checkout pages.
	 *
	 * @param bool $is_checkout Existing condition.
	 * @return bool
	 */
	public function is_translated_checkout( $is_checkout ) {
		return $is_checkout || $this->is_translated_woocommerce_page( 'checkout' );
	}

	/**
	 * Treat the order-received endpoint on a translated checkout as a thank-you page.
	 *
	 * WooCommerce's core conditional requires the original checkout page ID. Themes
	 * such as Woodmart use that conditional to decide between checkout and thank-you
	 * layouts, so translated checkout pages need an equivalent result.
	 *
	 * @param bool $is_order_received_page Existing condition.
	 * @return bool
	 */
	public function is_translated_order_received_page( $is_order_received_page ) {
		if ( $is_order_received_page || ! get_query_var( 'order-received' ) ) {
			return $is_order_received_page;
		}

		return $this->is_translated_woocommerce_page( 'checkout' );
	}

	/**
	 * Treat translated account pages as WooCommerce account pages.
	 *
	 * @param bool $is_account_page Existing condition.
	 * @return bool
	 */
	public function is_translated_account_page( $is_account_page ) {
		return $is_account_page || $this->is_translated_woocommerce_page( 'myaccount' );
	}

	/**
	 * Convert translated product add-to-cart submissions to the original product.
	 *
	 * This keeps stock, orders, taxes, and coupons attached to one commerce product
	 * while cart/checkout presentation uses the translated product title and URL.
	 *
	 * @param int $product_id Product ID.
	 * @return int
	 */
	public function normalize_add_to_cart_product_id( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id || ! $this->mapping->is_translation( $product_id ) ) {
			$this->pending_cart_translation_id = 0;
			return $product_id;
		}

		$original_id = $this->mapping->get_original_id( $product_id );
		if ( ! $original_id ) {
			return $product_id;
		}

		$this->pending_cart_translation_id = $product_id;
		return $original_id;
	}

	/**
	 * Add language and translation context to cart items.
	 *
	 * @param array<string,mixed> $cart_item_data Cart item data.
	 * @param int                 $product_id Product ID.
	 * @param int                 $variation_id Variation ID.
	 * @return array<string,mixed>
	 */
	public function add_cart_item_language_data( $cart_item_data, $product_id, $variation_id ) {
		$language       = $this->get_customer_language();
		$translation_id = $this->pending_cart_translation_id;

		if ( ! $translation_id && $language && $language !== $this->languages->get_default_code() ) {
			$translation_id = $this->mapping->get_ready_translation_id( $product_id, $language );
		}

		if ( $language && $language !== $this->languages->get_default_code() ) {
			$cart_item_data['_sitelang_language'] = $language;
		}

		if ( $translation_id ) {
			$cart_item_data['_sitelang_translation_product_id'] = $translation_id;
		}

		$this->pending_cart_translation_id = 0;

		return $cart_item_data;
	}

	/**
	 * Show translated product names in the cart/checkout.
	 *
	 * @param string              $name Product name HTML.
	 * @param array<string,mixed> $cart_item Cart item.
	 * @param string              $cart_item_key Cart item key.
	 * @return string
	 */
	public function cart_item_name( $name, $cart_item, $cart_item_key ) {
		$translation_id = $this->get_cart_translation_id( $cart_item );
		if ( ! $translation_id ) {
			return $name;
		}

		$title = get_the_title( $translation_id );
		if ( ! $title ) {
			return $name;
		}

		if ( ! is_cart() && ! is_checkout() ) {
			return esc_html( $title );
		}

		$link = get_permalink( $translation_id );
		return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
	}

	/**
	 * Point cart item links at translated products.
	 *
	 * @param string              $permalink Product permalink.
	 * @param array<string,mixed> $cart_item Cart item.
	 * @param string              $cart_item_key Cart item key.
	 * @return string
	 */
	public function cart_item_permalink( $permalink, $cart_item, $cart_item_key ) {
		$translation_id = $this->get_cart_translation_id( $cart_item );
		return $translation_id ? get_permalink( $translation_id ) : $this->localize_url( $permalink );
	}

	/**
	 * Store translated names on order line items.
	 *
	 * @param \WC_Order_Item_Product $item Order item.
	 * @param string                 $cart_item_key Cart item key.
	 * @param array<string,mixed>    $values Cart item values.
	 * @param \WC_Order              $order Order object.
	 * @return void
	 */
	public function localize_order_line_item( $item, $cart_item_key, $values, $order ) {
		$language       = ! empty( $values['_sitelang_language'] ) ? sanitize_key( $values['_sitelang_language'] ) : $this->get_customer_language();
		$translation_id = $this->get_cart_translation_id( $values );

		if ( $language ) {
			$item->add_meta_data( '_sitelang_language', $language, true );
		}

		if ( $translation_id ) {
			$item->add_meta_data( '_sitelang_translation_product_id', $translation_id, true );
			$title = get_the_title( $translation_id );
			if ( $title ) {
				$item->set_name( $title );
			}
		}
	}

	/**
	 * Get translated product ID from a cart item.
	 *
	 * @param array<string,mixed> $cart_item Cart item.
	 * @return int
	 */
	private function get_cart_translation_id( array $cart_item ) {
		if ( ! empty( $cart_item['_sitelang_translation_product_id'] ) ) {
			return absint( $cart_item['_sitelang_translation_product_id'] );
		}

		if ( empty( $cart_item['product_id'] ) ) {
			return 0;
		}

		$language = ! empty( $cart_item['_sitelang_language'] ) ? sanitize_key( $cart_item['_sitelang_language'] ) : $this->get_customer_language();
		if ( ! $language || $language === $this->languages->get_default_code() ) {
			return 0;
		}

		return $this->mapping->get_ready_translation_id( absint( $cart_item['product_id'] ), $language );
	}

	/**
	 * Is the queried page a translation of a WooCommerce system page?
	 *
	 * @param string $page_key WooCommerce page key.
	 * @return bool
	 */
	private function is_translated_woocommerce_page( $page_key ) {
		if ( ! function_exists( 'wc_get_page_id' ) || ! is_page() ) {
			return false;
		}

		$page_id = get_queried_object_id();
		if ( ! $page_id ) {
			return false;
		}

		$root_id = $this->mapping->get_root_id( $page_id );
		return (int) wc_get_page_id( $page_key ) === (int) $root_id;
	}

	/**
	 * Get active/customer language.
	 *
	 * @return string
	 */
	private function get_customer_language() {
		if ( $this->should_bypass_language_cookie_logic() ) {
			return $this->languages->get_default_code();
		}

		$request_language = $this->get_request_language();
		if ( $request_language ) {
			return $request_language;
		}

		if ( function_exists( 'WC' ) && WC() && WC()->session ) {
			$session_language = WC()->session->get( 'sitelang_language' );
			if ( $session_language && $this->languages->is_enabled( $session_language ) ) {
				return $this->languages->sanitize_code( $session_language );
			}
		}

		if ( ! empty( $_COOKIE['sitelang_language'] ) ) {
			$cookie_language = $this->languages->sanitize_code( sanitize_text_field( wp_unslash( $_COOKIE['sitelang_language'] ) ) );
			if ( $this->languages->is_enabled( $cookie_language ) ) {
				return $cookie_language;
			}
		}

		return $this->languages->get_default_code();
	}

	/**
	 * Resolve language from the current frontend request.
	 *
	 * The URL is authoritative. This prevents a language stored during an earlier
	 * translated visit from prefixing account and lost-password URLs on the
	 * unprefixed default-language site.
	 *
	 * @return string
	 */
	private function get_request_language() {
		$query_language = $this->languages->sanitize_code( get_query_var( 'sitelang_lang' ) );
		if ( $query_language && $this->languages->is_enabled( $query_language ) ) {
			return $query_language;
		}

		$current = $this->languages->sanitize_code( $this->languages->get_current() );
		if ( $current && $current !== $this->languages->get_default_code() && $this->languages->is_enabled( $current ) ) {
			return $current;
		}

		if ( $this->is_frontend_woocommerce_ajax() ) {
			$referrer_language = $this->get_frontend_referrer_language();
			return null !== $referrer_language ? $referrer_language : '';
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		$home_path    = wp_parse_url( home_url( '/' ), PHP_URL_PATH );

		if ( is_string( $request_path ) ) {
			$request_path = trim( $request_path, '/' );
			$home_path    = is_string( $home_path ) ? trim( $home_path, '/' ) : '';

			if ( '' !== $home_path && ( $request_path === $home_path || 0 === strpos( $request_path, $home_path . '/' ) ) ) {
				$request_path = ltrim( substr( $request_path, strlen( $home_path ) ), '/' );
			}

			$parts     = array_values( array_filter( explode( '/', $request_path ) ) );
			$candidate = $this->languages->sanitize_code( $parts[0] ?? '' );

			if ( $candidate && $this->languages->is_enabled( $candidate ) ) {
				return $candidate;
			}
		}

		return $this->languages->get_default_code();
	}

	/**
	 * Avoid language cookie/session logic during admin/auth requests.
	 *
	 * @return bool
	 */
	private function should_bypass_language_cookie_logic() {
		if ( $this->is_frontend_woocommerce_ajax() ) {
			return false;
		}

		if ( is_admin() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return true;
		}

		if ( get_query_var( 'sitelang_feed' ) || get_query_var( 'sitelang_sitemap' ) ) {
			return true;
		}

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		global $pagenow;
		if ( isset( $pagenow ) && in_array( $pagenow, array( 'wp-login.php', 'wp-register.php' ), true ) ) {
			return true;
		}

		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return false !== strpos( $script, 'wp-login.php' )
			|| false !== strpos( $uri, '/wp-login.php' )
			|| false !== strpos( $uri, '/wp-admin/' );
	}

	/**
	 * Whether this is a customer-facing WooCommerce AJAX request.
	 *
	 * @return bool
	 */
	private function is_frontend_woocommerce_ajax() {
		if ( defined( 'WC_AJAX' ) && WC_AJAX ) {
			return true;
		}

		if ( ! empty( $_REQUEST['wc-ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request context.
			return true;
		}

		if ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() ) {
			return false;
		}

		return null !== $this->get_frontend_referrer_language();
	}

	/**
	 * Resolve an internal frontend referrer to an explicit SiteLang language.
	 *
	 * An unprefixed referrer intentionally resolves to the default language. This
	 * prevents an old translated-language cookie from leaking into English AJAX.
	 *
	 * @return string|null
	 */
	private function get_frontend_referrer_language() {
		$referrer = wp_get_referer();
		if ( ! $referrer && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$referrer = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		}

		if ( ! $referrer ) {
			return null;
		}

		$home_parts     = wp_parse_url( home_url( '/' ) );
		$referrer_parts = wp_parse_url( $referrer );
		if ( empty( $home_parts['host'] ) || empty( $referrer_parts['host'] ) || strtolower( $home_parts['host'] ) !== strtolower( $referrer_parts['host'] ) ) {
			return null;
		}

		$path      = isset( $referrer_parts['path'] ) ? trim( $referrer_parts['path'], '/' ) : '';
		$home_path = isset( $home_parts['path'] ) ? trim( $home_parts['path'], '/' ) : '';
		if ( '' !== $home_path && ( $path === $home_path || 0 === strpos( $path, $home_path . '/' ) ) ) {
			$path = ltrim( substr( $path, strlen( $home_path ) ), '/' );
		}

		$first_segment = strtok( $path, '/' );
		if ( in_array( $first_segment, array( 'wp-admin', 'wp-login.php', 'wp-json' ), true ) ) {
			return null;
		}

		$candidate = $this->languages->sanitize_code( $first_segment ? $first_segment : '' );
		return $candidate && $this->languages->is_enabled( $candidate ) ? $candidate : $this->languages->get_default_code();
	}

	/**
	 * Resolve the language context for frontend product loops.
	 *
	 * @return string
	 */
	private function get_query_language() {
		$language = get_query_var( 'sitelang_lang' );
		if ( $language && $this->languages->is_enabled( $language ) ) {
			return $this->languages->sanitize_code( $language );
		}

		$current = $this->languages->get_current();
		if ( $current && $this->languages->is_enabled( $current ) ) {
			return $this->languages->sanitize_code( $current );
		}

		return $this->languages->get_default_code();
	}

	/**
	 * Apply language conditions to a product meta query.
	 *
	 * @param array<int,mixed> $meta_query Existing meta query.
	 * @param string           $language Language code.
	 * @return array<int,mixed>
	 */
	private function append_product_language_meta_query( array $meta_query, $language ) {
		$language = $this->languages->sanitize_code( $language );
		$default  = $this->languages->get_default_code();

		if ( $language && $language !== $default ) {
			$meta_query[] = array(
				'key'   => '_sitelang_language',
				'value' => $language,
			);
		} else {
			$meta_query[] = array(
				'key'     => '_sitelang_is_translation',
				'compare' => 'NOT EXISTS',
			);
		}

		return $meta_query;
	}

	/**
	 * Whether a query is a WooCommerce product query.
	 *
	 * @param \WP_Query $query Query.
	 * @return bool
	 */
	private function is_product_query( \WP_Query $query ) {
		$post_type = $query->get( 'post_type' );
		if ( 'product' === $post_type ) {
			return true;
		}

		if ( is_array( $post_type ) && in_array( 'product', $post_type, true ) ) {
			return true;
		}

		if ( $query->is_post_type_archive( 'product' ) || $query->is_tax( array( 'product_cat', 'product_tag' ) ) ) {
			return true;
		}

		$tax_query = $query->get( 'tax_query' );
		if ( is_array( $tax_query ) ) {
			foreach ( $tax_query as $tax_clause ) {
				if ( is_array( $tax_clause ) && ! empty( $tax_clause['taxonomy'] ) && in_array( $tax_clause['taxonomy'], array( 'product_cat', 'product_tag' ), true ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Normalize product ID lists for the active language context.
	 *
	 * @param array<int,mixed> $ids Product IDs.
	 * @param string           $language Language code.
	 * @return array<int,int>
	 */
	private function localize_product_id_list( array $ids, $language ) {
		$language = $this->languages->sanitize_code( $language );
		$default  = $this->languages->get_default_code();
		$localized = array();

		foreach ( $ids as $id ) {
			$id = absint( $id );
			if ( ! $id ) {
				continue;
			}

			$root_id = $this->mapping->get_root_id( $id );
			if ( ! $root_id ) {
				continue;
			}

			if ( $language && $language !== $default ) {
				$target_id = $this->mapping->get_ready_translation_id( $root_id, $language );
			} else {
				$target_id = $this->mapping->is_translation( $id ) ? 0 : $root_id;
			}

			if ( ! $target_id || 'publish' !== get_post_status( $target_id ) ) {
				continue;
			}

			$localized[] = (int) $target_id;
		}

		return array_values( array_unique( $localized ) );
	}
}
