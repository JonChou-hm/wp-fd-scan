<?php
/**
 * AI Shopping Assistant — catalog serializer.
 *
 * Turns a WooCommerce product into the exact payload the assistant is grounded
 * on. This is deliberately a LEAF class: pure functions over a WC_Product, no
 * plugin singleton, no options, no HTTP. That is what makes the most
 * correctness-critical part of the module (what the model is allowed to believe
 * about the store) readable and testable on its own.
 *
 * DESIGN: every commercially meaningful field is sent as a NUMBER, not as a
 * pre-formatted price string. The assistant has to reason about discounts
 * ("what's on sale?", "best value under 300"), compare prices and respect a
 * budget — none of which is reliable when the only price it ever sees is
 * "1.299,00 lei" that must be re-parsed heuristically on the other side. The
 * formatted `price` string is still sent for display/back-compat.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Chat_Catalog {

	/**
	 * Hard cap on how many purchasable variant combinations we sync per product.
	 *
	 * This is deliberately NOT "send everything". The variant matrix is the most
	 * valuable signal we can give the assistant (it turns "Size: S,M,L +
	 * Color: Black,Red" — which merely IMPLIES six combinations, some of which
	 * may not exist — into ground truth about what a shopper can actually buy).
	 * But a 200-variation product would crowd every other candidate out of the
	 * model's prompt and make the assistant WORSE, not better. Signal density
	 * beats raw volume, so we cap and mark the remainder as truncated.
	 */
	const MAX_VARIANTS_PER_PRODUCT = 40;

	/** How much product copy the model gets. Mirrors the server DTO ceiling. */
	const DESCRIPTION_CHARS = 600;

	/**
	 * Build the catalog item for one product.
	 *
	 * @param WC_Product $product Product to serialize.
	 * @return array The grounding payload for a single product.
	 */
	public static function item( WC_Product $product ): array {
		$image_id = (int) $product->get_image_id();

		$options = array();
		if ( $product instanceof WC_Product_Variable ) {
			foreach ( $product->get_variation_attributes() as $name => $values ) {
				$label = wc_attribute_label( $name, $product );
				$vals  = array();
				foreach ( (array) $values as $v ) {
					if ( taxonomy_exists( $name ) ) {
						$term   = get_term_by( 'slug', $v, $name );
						$vals[] = $term ? $term->name : $v;
					} else {
						$vals[] = $v;
					}
				}
				$options[] = array(
					'name'   => self::decode( $label ),
					'values' => $vals,
				);
			}
		}

		$desc = self::truncate(
			wp_strip_all_tags( $product->get_short_description() ?: $product->get_description() ),
			self::DESCRIPTION_CHARS
		);

		// ── Pricing: authoritative NUMERIC values ────────────────────────────
		// `get_price()` is the effective (current) price; regular/sale let the
		// assistant state a real discount instead of guessing one.
		$regular = self::to_number( $product->get_regular_price() );
		$sale    = self::to_number( $product->get_sale_price() );
		$current = self::to_number( $product->get_price() );

		// A variable product's get_price() is only ONE of its variations, which
		// is misleading on its own ("from 99" reads as "costs 99"). Send the
		// real range so the assistant can say "between X and Y".
		$price_min = $current;
		$price_max = $current;
		if ( $product instanceof WC_Product_Variable ) {
			$price_min = self::to_number( $product->get_variation_price( 'min', true ) );
			$price_max = self::to_number( $product->get_variation_price( 'max', true ) );
		}

		$on_sale  = (bool) $product->is_on_sale();
		$discount = 0;
		if ( $on_sale && $regular > 0 && $current > 0 && $current < $regular ) {
			$discount = (int) round( ( ( $regular - $current ) / $regular ) * 100 );
		}

		$item = array(
			'id'          => (string) $product->get_id(),
			'name'        => self::decode( $product->get_name() ),
			// Formatted, for display + backward compatibility with older servers.
			'price'       => self::decode( wp_strip_all_tags( wc_price( (float) $product->get_price() ) ) ),
			'url'         => get_permalink( $product->get_id() ),
			'image'       => $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : '',
			'categories'  => self::term_names( $product->get_id(), 'product_cat' ),
			'options'     => $options,
			'description' => $desc,
			'stockStatus' => $product->is_in_stock() ? 'instock' : 'outofstock',

			// ── Numeric commerce signals ────────────────────────────────────
			'currency'        => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'priceValue'      => $current,
			'regularPrice'    => $regular,
			'salePrice'       => $sale,
			'priceMin'        => $price_min,
			'priceMax'        => $price_max,
			'onSale'          => $on_sale,
			'discountPercent' => $discount,
			'sku'             => (string) $product->get_sku(),
			'productType'     => (string) $product->get_type(),
			'rating'          => (float) $product->get_average_rating(),
			'reviewCount'     => (int) $product->get_review_count(),
			'totalSales'      => (int) $product->get_total_sales(),
			'featured'        => (bool) $product->is_featured(),
			'stockQuantity'   => null === $product->get_stock_quantity() ? null : (int) $product->get_stock_quantity(),
			'tags'            => self::term_names( $product->get_id(), 'product_tag' ),
			'brand'           => self::brand( $product ),
		);

		// ── Real variant matrix (size/color combinations that actually exist) ─
		if ( $product instanceof WC_Product_Variable ) {
			$variants = self::variant_rows( $product );
			if ( ! empty( $variants['rows'] ) ) {
				$item['variants']          = $variants['rows'];
				$item['variantsTruncated'] = $variants['truncated'];
			}
		}

		/**
		 * Filter the catalog payload for one product before it is synced.
		 *
		 * The professional escape hatch for stores with domain-specific data the
		 * assistant should know about (compatibility codes, lead times…). Keys
		 * unknown to the server are ignored, so an extension can never break a
		 * sync — it can only add signal.
		 *
		 * @param array      $item    The serialized product.
		 * @param WC_Product $product The source product.
		 */
		return (array) apply_filters( 'tryvue_chat_catalog_item', $item, $product );
	}

	/**
	 * Purchasable variant combinations with NUMERIC price + stock per row.
	 *
	 * Why not reuse TryVue_REST::variation_matrix(): that helper is built for the
	 * try-on studio UI and carries `price_html`, which for a discounted variation
	 * renders as "400 lei 280 lei" (both prices concatenated). That is unusable
	 * as a number and would reintroduce exactly the ambiguity this whole payload
	 * removes. We resolve slugs to human labels (so the model sees "Negru", not
	 * "negru") and emit real numbers instead.
	 *
	 * @param WC_Product_Variable $product Parent product.
	 * @return array{rows: array, truncated: bool}
	 */
	private static function variant_rows( WC_Product_Variable $product ): array {
		$rows      = array();
		$truncated = false;

		foreach ( $product->get_available_variations() as $v ) {
			if ( count( $rows ) >= self::MAX_VARIANTS_PER_PRODUCT ) {
				$truncated = true;
				break;
			}
			$variation = wc_get_product( (int) $v['variation_id'] );
			if ( ! $variation ) {
				continue;
			}

			// Resolve each attribute to its human-readable label.
			$attrs = array();
			foreach ( (array) $v['attributes'] as $key => $value ) {
				$value = (string) $value;
				if ( '' === $value ) {
					continue; // "any" — carries no information for the assistant
				}
				$taxonomy = str_replace( 'attribute_', '', $key );
				$label    = wc_attribute_label( $taxonomy, $product );
				$display  = $value;
				if ( taxonomy_exists( $taxonomy ) ) {
					$term = get_term_by( 'slug', $value, $taxonomy );
					if ( $term ) {
						$display = $term->name;
					}
				}
				$attrs[ self::decode( $label ) ] = self::decode( $display );
			}
			if ( empty( $attrs ) ) {
				continue;
			}

			$rows[] = array(
				'attributes'   => $attrs,
				'price'        => self::to_number( $variation->get_price() ),
				'regularPrice' => self::to_number( $variation->get_regular_price() ),
				'onSale'       => (bool) $variation->is_on_sale(),
				'inStock'      => ! empty( $v['is_in_stock'] ),
				'sku'          => (string) $variation->get_sku(),
			);
		}

		return array(
			'rows'      => $rows,
			'truncated' => $truncated,
		);
	}

	/**
	 * Best-effort brand resolution across the common WooCommerce brand plugins.
	 *
	 * There is no core brand taxonomy in older WooCommerce, so stores use
	 * whichever plugin they installed. We check the widely-used taxonomies in
	 * order and fall back to a "Brand"/"Marca" product attribute. Returns ''
	 * when the store has no brand concept at all — which is normal and must
	 * never break the sync.
	 *
	 * @param WC_Product $product Product to inspect.
	 */
	private static function brand( WC_Product $product ): string {
		$taxonomies = array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'berocket_brand' );
		foreach ( $taxonomies as $tax ) {
			if ( ! taxonomy_exists( $tax ) ) {
				continue;
			}
			$terms = self::term_names( $product->get_id(), $tax );
			if ( ! empty( $terms ) ) {
				return self::decode( (string) $terms[0] );
			}
		}
		foreach ( array( 'brand', 'marca', 'pa_brand', 'pa_marca' ) as $attr ) {
			$value = $product->get_attribute( $attr );
			if ( '' !== $value ) {
				// get_attribute() returns "A | B" for multi-value attributes.
				$first = trim( explode( '|', $value )[0] );
				if ( '' !== $first ) {
					return self::decode( $first );
				}
			}
		}
		return '';
	}

	/**
	 * Term names for a product, never a WP_Error.
	 *
	 * wp_get_post_terms() returns a WP_Error for a taxonomy that does not exist
	 * (a brand plugin deactivated between two syncs, say). Letting that value
	 * through would serialize an error object into the catalog payload, so every
	 * caller collapses it to an empty list here, once.
	 *
	 * @param int    $product_id Product id.
	 * @param string $taxonomy   Taxonomy name.
	 * @return string[]
	 */
	private static function term_names( int $product_id, string $taxonomy ): array {
		$terms = wp_get_post_terms( $product_id, $taxonomy, array( 'fields' => 'names' ) );
		return is_wp_error( $terms ) ? array() : array_values( (array) $terms );
	}

	/**
	 * Coerce a WooCommerce price (string, ''/null for "unset") to a float.
	 * Returns 0.0 when there is genuinely no price, which the server treats as
	 * "unknown" rather than "free".
	 *
	 * @param mixed $raw Raw price value.
	 */
	public static function to_number( $raw ): float {
		if ( '' === $raw || null === $raw ) {
			return 0.0;
		}
		return (float) wc_format_decimal( $raw, false, true );
	}

	/**
	 * Multibyte-safe truncation (never splits a UTF-8 character mid-sequence).
	 *
	 * Shared by the catalog serializer and the message proxy: a Romanian or
	 * Greek character cut in half would forward invalid UTF-8 upstream, which
	 * fails JSON encoding rather than merely looking wrong.
	 *
	 * @param string $s   Source string.
	 * @param int    $len Maximum length in characters.
	 */
	public static function truncate( string $s, int $len ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $s, 0, $len, 'UTF-8' );
		}
		return substr( $s, 0, $len );
	}

	/** Decode HTML entities so the model reads "Rochie & Co", not "Rochie &amp; Co". */
	private static function decode( string $value ): string {
		return html_entity_decode( $value, ENT_QUOTES, 'UTF-8' );
	}
}
