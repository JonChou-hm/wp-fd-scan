<?php
/**
 * Builds the store snapshot that AddPlug_CRO_Analyzer::generate_suggestions()
 * reads. Everything is read in process through WooCommerce and WordPress
 * functions. Nothing is sent anywhere.
 *
 * The snapshot holds the store's price format settings and, for each
 * published product scanned, the plain text and data the analyzer is allowed to
 * build suggestions from: name, descriptions, prices, sales, images with
 * their alt text, categories, visible attributes, dimensions and weight.
 *
 * @package AddPlug_CRO
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AddPlug_CRO_Data_Collector
 */
class AddPlug_CRO_Data_Collector {

	/** Max number of products to include in one snapshot. */
	const MAX_PRODUCTS = 500;

	/** How many attachment IDs to load per query when priming caches. */
	const ATTACHMENT_BATCH_SIZE = 200;

	/** How many passes to make when unwrapping nested shortcodes. */
	const MAX_SHORTCODE_PASSES = 5;

	/**
	 * Build the snapshot consumed by AddPlug_CRO_Analyzer::generate_suggestions():
	 * array( 'store' => array( 'settings' => array(...), 'products' => array(...) ) ).
	 *
	 * @return array
	 */
	public static function build_snapshot() {
		return array(
			'store' => array(
				'settings' => self::get_store_settings(),
				'products' => self::get_products(),
			),
		);
	}

	/**
	 * The store settings the analyzer needs to format prices the way the
	 * shop displays them, and to recognize the default ("Uncategorized")
	 * product category.
	 *
	 * @return array
	 */
	public static function get_store_settings() {
		$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '';
		$format = function_exists( 'get_woocommerce_price_format' ) ? get_woocommerce_price_format() : '%1$s%2$s';

		return array(
			'currencySymbol'    => html_entity_decode( (string) $symbol, ENT_QUOTES, 'UTF-8' ),
			'priceFormat'       => str_replace( '&nbsp;', ' ', (string) $format ),
			'decimals'          => function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2,
			'decimalSeparator'  => function_exists( 'wc_get_price_decimal_separator' ) ? (string) wc_get_price_decimal_separator() : '.',
			'thousandSeparator' => function_exists( 'wc_get_price_thousand_separator' ) ? (string) wc_get_price_thousand_separator() : ',',
			'defaultCategoryId' => (int) get_option( 'default_product_cat', 0 ),
		);
	}

	/**
	 * Collect data for the published products, up to MAX_PRODUCTS. On a
	 * larger catalog the best sellers are included first, since an issue on
	 * a product that sells costs the most.
	 *
	 * @return array[]
	 */
	public static function get_products() {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$ids = self::get_product_ids();
		if ( empty( $ids ) ) {
			return array();
		}

		$results = wc_get_products(
			array(
				'include' => $ids,
				'status'  => 'publish',
				'limit'   => count( $ids ),
				'return'  => 'objects',
			)
		);

		if ( ! is_array( $results ) ) {
			return array();
		}

		$products = array();
		foreach ( $results as $product ) {
			if ( $product instanceof WC_Product ) {
				$products[] = $product;
			}
		}

		// Load every referenced attachment up front: one query per batch
		// instead of two per image, and a reliable way to skip image IDs
		// that point to attachments which were deleted from the media library.
		$attachment_ids = array();
		foreach ( $products as $product ) {
			foreach ( self::get_image_ids( $product ) as $attachment_id ) {
				$attachment_ids[] = $attachment_id;
			}
		}
		$existing_attachments = self::load_attachments( $attachment_ids );

		$out = array();
		foreach ( $products as $product ) {
			$out[] = self::product_to_array( $product, $existing_attachments );
		}

		return $out;
	}

	/**
	 * IDs of the published products to scan: best sellers first, then the
	 * oldest products, up to MAX_PRODUCTS. A product with no sales record
	 * counts as zero sales, so it is still included.
	 *
	 * @return int[]
	 */
	private static function get_product_ids() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = 'total_sales'
				WHERE p.post_type = 'product' AND p.post_status = 'publish'
				ORDER BY CAST( COALESCE( s.meta_value, '0' ) AS DECIMAL( 20, 2 ) ) DESC, p.ID ASC
				LIMIT %d",
				self::MAX_PRODUCTS
			)
		);

		return array_values( array_unique( array_map( 'absint', (array) $ids ) ) );
	}

	/**
	 * Convert a single WC_Product into the snapshot's product shape.
	 *
	 * @param WC_Product $product              Product object.
	 * @param bool[]     $existing_attachments Map of attachment ID to true, for attachments that exist.
	 * @return array
	 */
	private static function product_to_array( WC_Product $product, array $existing_attachments ) {
		$images      = self::get_images( $product, $existing_attachments );
		$featured_id = ( ! empty( $images ) && $images[0]['featured'] ) ? $images[0]['id'] : 0;

		$weight = '';
		if ( $product->has_weight() && function_exists( 'wc_format_weight' ) ) {
			$weight = self::plain_text( wc_format_weight( $product->get_weight() ) );
		}

		$dimensions = '';
		if ( $product->has_dimensions() && function_exists( 'wc_format_dimensions' ) ) {
			$dimensions = self::plain_text( wc_format_dimensions( $product->get_dimensions( false ) ) );
		}

		return array(
			'id'               => (int) $product->get_id(),
			'name'             => self::plain_text( $product->get_name() ),
			'type'             => (string) $product->get_type(),
			'description'      => self::plain_content( $product->get_description() ),
			'shortDescription' => self::plain_content( $product->get_short_description() ),
			'price'            => (string) $product->get_price( 'edit' ),
			'regularPrice'     => (string) $product->get_regular_price( 'edit' ),
			'totalSales'       => (int) $product->get_total_sales(),
			'stockStatus'      => (string) $product->get_stock_status(),
			'featuredImageId'  => $featured_id,
			'images'           => $images,
			'categories'       => self::get_categories( $product ),
			'attributes'       => self::get_attributes( $product ),
			'weight'           => $weight,
			'dimensions'       => $dimensions,
		);
	}

	/**
	 * A product's image attachment IDs: the featured image first, then the
	 * gallery in gallery order, without duplicates.
	 *
	 * @param WC_Product $product Product object.
	 * @return int[]
	 */
	private static function get_image_ids( WC_Product $product ) {
		$ids = array();

		$featured_id = (int) $product->get_image_id();
		if ( $featured_id > 0 ) {
			$ids[] = $featured_id;
		}

		$gallery_ids = $product->get_gallery_image_ids();
		if ( is_array( $gallery_ids ) ) {
			foreach ( $gallery_ids as $gallery_id ) {
				$gallery_id = (int) $gallery_id;
				if ( $gallery_id > 0 && ! in_array( $gallery_id, $ids, true ) ) {
					$ids[] = $gallery_id;
				}
			}
		}

		return $ids;
	}

	/**
	 * Load the given attachments in batches, which also primes the post and
	 * post meta caches so reading alt text afterwards needs no extra queries.
	 *
	 * @param int[] $attachment_ids Attachment IDs, may contain duplicates.
	 * @return bool[] Map of attachment ID to true, for every attachment that exists.
	 */
	private static function load_attachments( array $attachment_ids ) {
		$attachment_ids = array_values( array_unique( array_filter( array_map( 'absint', $attachment_ids ) ) ) );
		$existing       = array();

		foreach ( array_chunk( $attachment_ids, self::ATTACHMENT_BATCH_SIZE ) as $batch ) {
			$posts = get_posts(
				array(
					'post_type'              => 'attachment',
					'post_status'            => 'any',
					'post__in'               => $batch,
					'posts_per_page'         => count( $batch ),
					'orderby'                => 'post__in',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				)
			);

			foreach ( $posts as $post ) {
				$existing[ (int) $post->ID ] = true;
			}
		}

		return $existing;
	}

	/**
	 * The product's images with their current alt text. The featured image
	 * comes first and is the only entry marked featured. Image IDs that no
	 * longer point to an existing attachment are left out, because the shop
	 * does not show them either.
	 *
	 * @param WC_Product $product              Product object.
	 * @param bool[]     $existing_attachments Map of attachment ID to true, for attachments that exist.
	 * @return array[] Each entry: array( 'id' => int, 'alt' => string, 'featured' => bool ).
	 */
	private static function get_images( WC_Product $product, array $existing_attachments ) {
		$images      = array();
		$featured_id = (int) $product->get_image_id();

		foreach ( self::get_image_ids( $product ) as $attachment_id ) {
			if ( ! isset( $existing_attachments[ $attachment_id ] ) ) {
				continue;
			}

			$alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );

			$images[] = array(
				'id'       => $attachment_id,
				'alt'      => is_string( $alt ) ? $alt : '',
				'featured' => ( $attachment_id === $featured_id ),
			);
		}

		return $images;
	}

	/**
	 * The product's categories, in the order WooCommerce returns them.
	 *
	 * @param WC_Product $product Product object.
	 * @return array[] Each entry: array( 'id' => int, 'name' => string ).
	 */
	private static function get_categories( WC_Product $product ) {
		$categories = array();

		foreach ( (array) $product->get_category_ids() as $term_id ) {
			$term = get_term( (int) $term_id, 'product_cat' );
			if ( ! $term instanceof WP_Term ) {
				continue;
			}

			$categories[] = array(
				'id'   => (int) $term->term_id,
				'name' => self::plain_text( $term->name ),
			);
		}

		return $categories;
	}

	/**
	 * The product's visible attributes as label and value pairs. Hidden
	 * attributes are left out because the merchant chose not to show them.
	 * Attributes with several values come back joined with ", ", the way
	 * WooCommerce displays them.
	 *
	 * @param WC_Product $product Product object.
	 * @return array[] Each entry: array( 'label' => string, 'value' => string ).
	 */
	private static function get_attributes( WC_Product $product ) {
		$attributes = array();

		foreach ( (array) $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->get_visible() ) {
				continue;
			}

			$name  = $attribute->get_name();
			$label = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $name, $product ) : $name;
			$value = self::plain_text( $product->get_attribute( $name ) );

			if ( '' === $value ) {
				continue;
			}

			$attributes[] = array(
				'label' => self::plain_text( $label ),
				'value' => $value,
			);
		}

		return $attributes;
	}

	/**
	 * Reduce product content (description or short description) to plain
	 * text. Shortcode tags are removed but the text they wrap is kept, so a
	 * description built with a page builder is measured by its real words.
	 *
	 * @param string $content Raw post content or excerpt.
	 * @return string
	 */
	private static function plain_content( $content ) {
		return self::plain_text( self::unwrap_shortcodes( (string) $content ) );
	}

	/**
	 * Remove the tags of registered shortcodes while keeping their enclosed
	 * content. Unlike strip_shortcodes(), which drops the enclosed content
	 * as well, this keeps text written inside page builder blocks.
	 *
	 * @param string $content Raw content.
	 * @return string
	 */
	private static function unwrap_shortcodes( $content ) {
		global $shortcode_tags;

		if ( false === strpos( $content, '[' ) || empty( $shortcode_tags ) || ! function_exists( 'get_shortcode_regex' ) ) {
			return $content;
		}

		$pattern = '/' . get_shortcode_regex() . '/';

		for ( $pass = 0; $pass < self::MAX_SHORTCODE_PASSES; $pass++ ) {
			$unwrapped = preg_replace_callback(
				$pattern,
				static function ( $match ) {
					// An escaped shortcode such as [[foo]] is literal text.
					if ( '[' === $match[1] && ']' === $match[6] ) {
						return substr( $match[0], 1, -1 );
					}
					return $match[1] . ' ' . $match[5] . ' ' . $match[6];
				},
				$content
			);

			if ( ! is_string( $unwrapped ) || $unwrapped === $content ) {
				break;
			}

			$content = $unwrapped;
		}

		return $content;
	}

	/**
	 * Convert a string that may hold HTML and entities into plain text:
	 * tags stripped, entities decoded, whitespace (including non breaking
	 * spaces) collapsed to single spaces.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function plain_text( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$text = wp_strip_all_tags( (string) $value );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = str_replace( "\xC2\xA0", ' ', $text );
		$text = preg_replace( '/\s+/', ' ', $text );

		return trim( (string) $text );
	}
}
