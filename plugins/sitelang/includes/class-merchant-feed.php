<?php
/**
 * Google Merchant Center feed endpoints.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

/**
 * Exposes language-specific WooCommerce product feeds.
 */
final class Merchant_Feed {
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
	 * Number of items rendered in the current feed response.
	 *
	 * @var int
	 */
	private $last_item_count = 0;

	/**
	 * Constructor.
	 *
	 * @param Languages          $languages Languages service.
	 * @param Mapping_Repository $mapping Mapping repository.
	 */
	public function __construct( Languages $languages, Mapping_Repository $mapping ) {
		$this->languages = $languages;
		$this->mapping   = $mapping;
	}

	/**
	 * Register feed routing hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', array( $this, 'register_rewrites' ), 8 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_filter( 'mod_rewrite_rules', array( $this, 'mod_rewrite_rules' ), 999 );
		add_action( 'wp_loaded', array( $this, 'maybe_hard_flush_rewrites' ), 30 );
		add_action( 'template_redirect', array( $this, 'maybe_render_feed' ), 0 );
	}

	/**
	 * Register Google feed rewrite endpoint.
	 *
	 * @return void
	 */
	public function register_rewrites() {
		add_rewrite_tag( '%sitelang_feed%', '([^&]+)' );
		add_rewrite_tag( '%sitelang_feed_lang%', '([^&]+)' );
		add_rewrite_rule( '^sitelang-feed/([a-z0-9_-]+)/google\.xml$', 'index.php?sitelang_feed=google&sitelang_feed_lang=$matches[1]', 'top' );
	}

	/**
	 * Add feed query vars.
	 *
	 * @param array<int,string> $vars Query vars.
	 * @return array<int,string>
	 */
	public function query_vars( $vars ) {
		$vars[] = 'sitelang_feed';
		$vars[] = 'sitelang_feed_lang';
		return $vars;
	}

	/**
	 * Add an Apache rule before static-file short-circuit rules.
	 *
	 * Many WooCommerce hosts add .htaccess rules that stop missing .xml files
	 * before WordPress can route them. Google Merchant URLs should end in .xml,
	 * so this explicit pass-through keeps /sitelang-feed/de/google.xml reliable.
	 *
	 * @param string $rules Existing mod_rewrite rules.
	 * @return string
	 */
	public function mod_rewrite_rules( $rules ) {
		$feed_rules  = "# SiteLang Google Merchant feeds\n";
		$feed_rules .= "<IfModule mod_rewrite.c>\n";
		$feed_rules .= "RewriteEngine On\n";
		$feed_rules .= "RewriteRule ^sitelang-feed/([a-z0-9_-]+)/google\\.xml$ index.php?sitelang_feed=google&sitelang_feed_lang=$1 [L,QSA]\n";
		$feed_rules .= "</IfModule>\n\n";

		return $feed_rules . $rules;
	}

	/**
	 * Hard-flush rewrites once when the feed endpoint is introduced.
	 *
	 * @return void
	 */
	public function maybe_hard_flush_rewrites() {
		if ( ! get_option( 'sitelang_hard_rewrite_flush_needed' ) ) {
			return;
		}

		if ( $this->is_system_request() ) {
			return;
		}

		flush_rewrite_rules( true );
		delete_option( 'sitelang_hard_rewrite_flush_needed' );
	}

	/**
	 * Render feed for matching requests.
	 *
	 * @return void
	 */
	public function maybe_render_feed() {
		if ( $this->is_system_request() ) {
			return;
		}

		if ( 'google' !== get_query_var( 'sitelang_feed' ) ) {
			return;
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			status_header( 503 );
			header( 'Content-Type: text/plain; charset=' . get_option( 'blog_charset' ) );
			echo esc_html__( 'WooCommerce is required for this feed.', 'sitelang' );
			exit;
		}

		$language = $this->languages->sanitize_code( get_query_var( 'sitelang_feed_lang' ) );
		if ( ! $this->is_supported_feed_language( $language ) ) {
			status_header( 404 );
			header( 'Content-Type: text/plain; charset=' . get_option( 'blog_charset' ) );
			echo esc_html__( 'Unknown SiteLang feed language.', 'sitelang' );
			exit;
		}

		$this->languages->set_current( $language );
		$this->disable_feed_caching();
		$feed = $this->build_google_feed( $language );

		status_header( 200 );
		header( 'Content-Type: application/rss+xml; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Robots-Tag: noindex, follow', true );
		header( 'X-SiteLang-Feed-Language: ' . $language, true );
		header( 'X-SiteLang-Feed-Items: ' . absint( $this->last_item_count ), true );
		header( 'X-SiteLang-Generated-At: ' . gmdate( 'c' ), true );

		echo $feed; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Whether a language can have a product feed.
	 *
	 * @param string $language Language code.
	 * @return bool
	 */
	private function is_supported_feed_language( $language ) {
		if ( '' === $language ) {
			return false;
		}

		if ( $language === $this->languages->get_default_code() ) {
			return true;
		}

		$languages = (array) apply_filters( 'sitelang_frontend_languages', $this->languages->get_enabled() );
		return isset( $languages[ $language ] );
	}

	/**
	 * Build a Google Merchant RSS 2.0 product feed.
	 *
	 * @param string $language Language code.
	 * @return string
	 */
	private function build_google_feed( $language ) {
		$items = $this->get_feed_items( $language );
		$this->last_item_count = count( $items );
		$title = sprintf(
			/* translators: %s: site name. */
			__( '%s Google Merchant product feed', 'sitelang' ),
			get_bloginfo( 'name' )
		);

		$xml  = '<?xml version="1.0" encoding="' . esc_attr( get_option( 'blog_charset' ) ) . "\"?>\n";
		$xml .= '<rss xmlns:g="http://base.google.com/ns/1.0" version="2.0">' . "\n";
		$xml .= "<channel>\n";
		$xml .= '<title>' . $this->xml( $title ) . "</title>\n";
		$xml .= '<link>' . $this->xml( home_url( '/' ) ) . "</link>\n";
		$xml .= '<description>' . $this->xml( sprintf( 'SiteLang %s feed for Google Merchant Center.', strtoupper( $language ) ) ) . "</description>\n";

		foreach ( $items as $item ) {
			$xml .= $this->render_item( $item );
		}

		$xml .= "</channel>\n";
		$xml .= "</rss>\n";

		return $xml;
	}

	/**
	 * Get feed products for a language.
	 *
	 * @param string $language Language code.
	 * @return array<int,array<string,mixed>>
	 */
	private function get_feed_items( $language ) {
		$products = $this->get_language_products( $language );
		$items    = array();

		foreach ( $products as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product || ! $this->should_include_product( $product ) ) {
				continue;
			}

			if ( $product->is_type( 'variable' ) ) {
				$items = array_merge( $items, $this->build_variable_product_items( $product, $language ) );
				continue;
			}

			$item = $this->build_product_item( $product, $language );
			if ( ! empty( $item ) ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/** Read-only diagnostics calculated with the same eligibility rules as the public feed. */
	public function diagnostics( $language ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array( 'offers' => 0, 'products' => 0, 'available' => false );
		}
		$products = $this->get_language_products( $language );
		return array(
			'offers'    => count( $this->get_feed_items( $language ) ),
			'products'  => count( $products ),
			'available' => true,
		);
	}

	/**
	 * Get product IDs for the requested feed language.
	 *
	 * @param string $language Language code.
	 * @return array<int,int>
	 */
	private function get_language_products( $language ) {
		if ( $language === $this->languages->get_default_code() ) {
			return get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'meta_query'     => array(
						array(
							'key'     => '_sitelang_is_translation',
							'compare' => 'NOT EXISTS',
						),
					),
				)
			);
		}

		$ids = array();
		foreach ( $this->mapping->get_for_language( $language, 'product' ) as $row ) {
			$translation_id = (int) $row->translation_id;
			if ( $this->is_feed_ready_translation( $row ) ) {
				$ids[] = $translation_id;
			}
		}

		return array_values( array_unique( array_map( 'absint', $ids ) ) );
	}

	/**
	 * Whether a translated product row is ready for Merchant Center.
	 *
	 * @param object $row Mapping row.
	 * @return bool
	 */
	private function is_feed_ready_translation( $row ) {
		$translation_id = isset( $row->translation_id ) ? absint( $row->translation_id ) : 0;
		if ( ! $translation_id || 'publish' !== get_post_status( $translation_id ) ) {
			return false;
		}

		$row_status  = isset( $row->status ) ? sanitize_key( $row->status ) : '';
		$meta_status = sanitize_key( (string) get_post_meta( $translation_id, '_sitelang_translation_status', true ) );

		$ready = 'complete' === $row_status || 'complete' === $meta_status;
		if ( ! $ready ) {
			return false;
		}

		return (bool) apply_filters( 'sitelang_translation_is_frontend_ready', true, $translation_id, $row );
	}

	/**
	 * Whether a product should appear in the feed.
	 *
	 * @param \WC_Product $product Product.
	 * @return bool
	 */
	private function should_include_product( \WC_Product $product ) {
		// Merchant feeds should include publish-ready offers even when catalog
		// visibility is hidden, because visibility is a storefront concern.
		$include = $product->exists() && 'publish' === get_post_status( $product->get_id() );

		/**
		 * Filter whether a product is included in SiteLang Merchant feeds.
		 *
		 * @param bool        $include Product inclusion result.
		 * @param \WC_Product $product Product.
		 */
		return (bool) apply_filters( 'sitelang_merchant_feed_include_product', $include, $product );
	}

	/**
	 * Build variation items for a variable product.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $language Language code.
	 * @return array<int,array<string,mixed>>
	 */
	private function build_variable_product_items( \WC_Product $product, $language ) {
		$items = array();

		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );
			if ( ! $variation || ! $variation->exists() || 'publish' !== get_post_status( $variation_id ) ) {
				continue;
			}

			$item = $this->build_product_item( $variation, $language, $product );
			if ( ! empty( $item ) ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * Build one Google Merchant item.
	 *
	 * @param \WC_Product      $product Product or variation.
	 * @param string           $language Language code.
	 * @param \WC_Product|null $parent Parent variable product.
	 * @return array<string,mixed>
	 */
	private function build_product_item( \WC_Product $product, $language, \WC_Product $parent = null ) {
		$display_product = $parent ? $parent : $product;
		$link            = get_permalink( $display_product->get_id() );
		$image           = $this->get_product_image_url( $product, $display_product );
		$price           = $this->format_price( $product->get_price() );

		if ( ! $link || ! $image || ! $price ) {
			return array();
		}

		$title = $parent ? $this->variation_title( $parent, $product ) : $display_product->get_name();
		$desc  = $this->product_description( $display_product );
		$sku   = $product->get_sku();
		$id    = $sku ? $sku : (string) $product->get_id();

		$item = array(
			'id'          => $this->stable_offer_id( $id, $language ),
			'title'       => $this->trim_text( $title, 150 ),
			'description' => $this->trim_text( $desc, 5000 ),
			'link'        => $link,
			'image_link'  => $image,
			'availability'=> $this->availability( $product ),
			'price'       => $price,
			'condition'   => 'new',
			'brand'       => $this->brand( $display_product ),
			'mpn'         => $sku,
			'product_type'=> $this->product_type( $display_product ),
		);

		$settings = $this->languages->get_settings();
		if ( $language !== $this->languages->get_default_code() && ! empty( $settings['merchant_exclude_translated_display_ads'] ) ) {
			$item['excluded_destination'] = 'Display_ads';
		}

		if ( $parent ) {
			$item['item_group_id'] = $this->stable_offer_id( (string) $parent->get_id(), $language );
		}

		if ( $product->is_on_sale() && $product->get_sale_price() ) {
			$item['sale_price'] = $this->format_price( $product->get_sale_price() );
		}

		$gtin = $this->gtin( $product );
		if ( $gtin ) {
			$item['gtin'] = $gtin;
		} else {
			$item['identifier_exists'] = 'no';
		}

		$gallery = $this->gallery_urls( $display_product );
		if ( ! empty( $gallery ) ) {
			$item['additional_image_link'] = $gallery;
		}

		return $item;
	}

	/**
	 * Render one RSS item.
	 *
	 * @param array<string,mixed> $item Feed item.
	 * @return string
	 */
	private function render_item( array $item ) {
		$xml  = "<item>\n";
		$xml .= '<title>' . $this->xml( $item['title'] ) . "</title>\n";
		$xml .= '<link>' . $this->xml( $item['link'] ) . "</link>\n";
		$xml .= '<description>' . $this->xml( $item['description'] ) . "</description>\n";

		foreach ( $item as $key => $value ) {
			if ( '' === $value || null === $value ) {
				continue;
			}

			if ( is_array( $value ) ) {
				foreach ( $value as $single ) {
					if ( '' !== $single && null !== $single ) {
						$xml .= '<g:' . sanitize_key( $key ) . '>' . $this->xml( $single ) . '</g:' . sanitize_key( $key ) . ">\n";
					}
				}
				continue;
			}

			$xml .= '<g:' . sanitize_key( $key ) . '>' . $this->xml( $value ) . '</g:' . sanitize_key( $key ) . ">\n";
		}

		$xml .= "</item>\n";

		return $xml;
	}

	/**
	 * Stable language-specific offer ID.
	 *
	 * @param string $id Base product ID or SKU.
	 * @param string $language Language code.
	 * @return string
	 */
	private function stable_offer_id( $id, $language ) {
		$id = preg_replace( '/[^A-Za-z0-9_-]/', '-', (string) $id );
		return substr( trim( $id, '-' ) . '-' . strtoupper( $language ), 0, 50 );
	}

	/**
	 * Format price for Google Merchant.
	 *
	 * @param mixed $price Price.
	 * @return string
	 */
	private function format_price( $price ) {
		if ( '' === $price || null === $price ) {
			return '';
		}

		return number_format( (float) $price, 2, '.', '' ) . ' ' . get_woocommerce_currency();
	}

	/**
	 * Get product image URL.
	 *
	 * @param \WC_Product $product Product.
	 * @param \WC_Product $fallback Fallback product.
	 * @return string
	 */
	private function get_product_image_url( \WC_Product $product, \WC_Product $fallback ) {
		$image_id = $product->get_image_id() ? $product->get_image_id() : $fallback->get_image_id();
		$url      = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';

		return $url ? $url : '';
	}

	/**
	 * Get gallery image URLs.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<int,string>
	 */
	private function gallery_urls( \WC_Product $product ) {
		$urls = array();
		foreach ( array_slice( $product->get_gallery_image_ids(), 0, 10 ) as $image_id ) {
			$url = wp_get_attachment_image_url( $image_id, 'full' );
			if ( $url ) {
				$urls[] = $url;
			}
		}

		return $urls;
	}

	/**
	 * Product description as plain text.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private function product_description( \WC_Product $product ) {
		$description = $product->get_short_description();
		if ( '' === trim( wp_strip_all_tags( $description ) ) ) {
			$description = $product->get_description();
		}

		$description = strip_shortcodes( $description );
		$description = preg_replace( '/```(?:html|xml|json|text)?/i', '', $description );
		$description = wp_strip_all_tags( $description );
		$description = html_entity_decode( $description, ENT_QUOTES, get_option( 'blog_charset' ) );

		return preg_replace( '/\s+/', ' ', trim( $description ) );
	}

	/**
	 * Variation title with human-readable attributes.
	 *
	 * @param \WC_Product $parent Parent product.
	 * @param \WC_Product $variation Variation product.
	 * @return string
	 */
	private function variation_title( \WC_Product $parent, \WC_Product $variation ) {
		$attributes = wc_get_formatted_variation( $variation, true, false, true );
		return trim( $parent->get_name() . ( $attributes ? ' - ' . wp_strip_all_tags( $attributes ) : '' ) );
	}

	/**
	 * Availability value accepted by Google Merchant.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private function availability( \WC_Product $product ) {
		if ( $product->is_on_backorder() ) {
			return 'backorder';
		}

		return $product->is_in_stock() ? 'in stock' : 'out of stock';
	}

	/**
	 * Brand from product attribute or site name fallback.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private function brand( \WC_Product $product ) {
		$brand = $product->get_attribute( 'brand' );
		if ( ! $brand ) {
			$brand = $product->get_attribute( 'pa_brand' );
		}

		return $brand ? wp_strip_all_tags( $brand ) : get_bloginfo( 'name' );
	}

	/**
	 * Product type from assigned categories.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private function product_type( \WC_Product $product ) {
		$terms = get_the_terms( $product->get_id(), 'product_cat' );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return '';
		}

		return implode( ' > ', wp_list_pluck( $terms, 'name' ) );
	}

	/**
	 * GTIN from common WooCommerce metadata keys.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private function gtin( \WC_Product $product ) {
		foreach ( array( '_gtin', '_wpm_gtin_code', '_alg_ean', '_ts_gtin', 'hwp_product_gtin' ) as $key ) {
			$value = get_post_meta( $product->get_id(), $key, true );
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				return preg_replace( '/[^0-9]/', '', (string) $value );
			}
		}

		return '';
	}

	/**
	 * Trim text to a Google-friendly character limit.
	 *
	 * @param string $text Text.
	 * @param int    $limit Character limit.
	 * @return string
	 */
	private function trim_text( $text, $limit ) {
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, absint( $limit ) );
		}

		return substr( $text, 0, absint( $limit ) );
	}

	/**
	 * Escape XML text.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private function xml( $value ) {
		return esc_xml( (string) $value );
	}

	/**
	 * Disable browser, page-cache, and proxy caching for feed responses.
	 *
	 * @return void
	 */
	private function disable_feed_caching() {
		foreach ( array( 'DONOTCACHEPAGE', 'DONOTCACHEDB', 'DONOTCACHEOBJECT' ) as $sitelang_constant ) {
			if ( ! defined( $sitelang_constant ) ) {
				define( $sitelang_constant, true );
			}
		}

		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true );
		header( 'Pragma: no-cache', true );
		header( 'Expires: Wed, 11 Jan 1984 05:00:00 GMT', true );
	}

	/**
	 * Whether this is an admin/auth/API/system request.
	 *
	 * @return bool
	 */
	private function is_system_request() {
		if ( is_admin() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return true;
		}

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return false !== strpos( $script, 'wp-login.php' )
			|| false !== strpos( $uri, '/wp-login.php' )
			|| false !== strpos( $uri, '/wp-admin/' )
			|| false !== strpos( $uri, '/wp-json/' );
	}
}
