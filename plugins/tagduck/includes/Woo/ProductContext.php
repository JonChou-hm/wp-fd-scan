<?php
/**
 * The per-image context text of a WooCommerce product image.
 *
 * @package TagDuck
 */

namespace TagDuck\Woo;

defined( 'ABSPATH' ) || exit;

/**
 * `Product: {name}. Category: {category}.` and, for an image that only variations use,
 * `Variant: {attribute} {value}, ...` with the attributes all those variations share. Product description, price and
 * SKU are never part of it. Everything is read from posts, post meta and terms (no WooCommerce classes).
 */
class ProductContext {

	/** Primary-category meta of the SEO plugins (a `product_cat` term ID). */
	private const PRIMARY_KEYS = array( '_yoast_wpseo_primary_product_cat', 'rank_math_primary_product_cat' );

	/**
	 * Product images.
	 *
	 * @var ProductImages
	 */
	private ProductImages $images;

	/**
	 * Per-call caches.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $products = array();

	/**
	 * Constructor.
	 *
	 * @param ProductImages|null $images Product images.
	 */
	public function __construct( ?ProductImages $images = null ) {
		$this->images = $images ?? new ProductImages();
	}

	/**
	 * Context of each product image among the given images.
	 *
	 * @param int[] $image_ids Attachment IDs.
	 * @param int   $max       Maximum length (`perImageContextMaxLength`).
	 * @return array<int,string> Image ID → context; images without a usable context are left out.
	 */
	public function for_images( array $image_ids, int $max ): array {
		$out = array();
		foreach ( $this->images->resolve( $image_ids ) as $image => $found ) {
			$product = $this->product( $found['product'] );
			if ( '' === $product['name'] ) {
				continue;
			}
			$variant = array() === $found['variations'] ? array() : $this->shared_attributes( $found['variations'], $found['product'] );
			$text    = self::compose( $product['name'], $product['category'], $variant, $max );
			if ( '' !== $text ) {
				$out[ $image ] = $text;
			}
		}

		return $out;
	}

	/**
	 * Builds the text and fits it into `$max` characters. Order of giving way: the product name (shortened on a word
	 * boundary), then the variant attributes from the end, then the category. Labels are never cut in the middle.
	 *
	 * @param string                         $name     Product name.
	 * @param string                         $category Category name ('' = none).
	 * @param list<array{0:string,1:string}> $variant  Attribute label / value pairs.
	 * @param int                            $max      Maximum length.
	 * @return string '' when nothing sensible fits. As a last resort (one very long word) the value of the name itself is cut; the labels are never.
	 */
	public static function compose( string $name, string $category, array $variant, int $max ): string {
		$name = trim( $name );
		if ( '' === $name || $max < 1 ) {
			return '';
		}
		$levels = array();
		for ( $keep = count( $variant ); $keep >= 0; --$keep ) {
			$levels[] = array( $category, array_slice( $variant, 0, $keep ) );
		}
		if ( '' !== $category ) {
			$levels[] = array( '', array() );
		}
		foreach ( $levels as $level ) {
			$words = preg_split( '/\s+/u', $name );
			$words = is_array( $words ) ? $words : array( $name );
			for ( $count = count( $words ); $count >= 1; --$count ) {
				$text = self::assemble( implode( ' ', array_slice( $words, 0, $count ) ), $level[0], $level[1] );
				if ( mb_strlen( $text ) <= $max ) {
					return $text;
				}
			}
		}
		// Not even the shortest form fits: cut the value of the name itself (the label stays whole).
		$room = $max - mb_strlen( 'Product: .' );

		return $room > 0 ? 'Product: ' . rtrim( mb_substr( $name, 0, $room ) ) . '.' : '';
	}

	/**
	 * The text for known parts.
	 *
	 * @param string                         $name     Name.
	 * @param string                         $category Category.
	 * @param list<array{0:string,1:string}> $variant  Pairs.
	 * @return string
	 */
	private static function assemble( string $name, string $category, array $variant ): string {
		$text = 'Product: ' . $name . '.';
		if ( '' !== $category ) {
			$text .= ' Category: ' . $category . '.';
		}
		if ( array() !== $variant ) {
			$pairs = array_map( static fn( array $pair ): string => $pair[0] . ' ' . $pair[1], $variant );
			$text .= ' Variant: ' . implode( ', ', $pairs ) . '.';
		}

		return $text;
	}

	/**
	 * Name and category of a product (read once per call).
	 *
	 * @param int $id Product ID.
	 * @return array{name:string,category:string}
	 */
	private function product( int $id ): array {
		if ( ! isset( $this->products[ $id ] ) ) {
			$this->products[ $id ] = array(
				'name'     => self::clean( (string) get_post_field( 'post_title', $id ) ),
				'category' => $this->category( $id ),
			);
		}

		return $this->products[ $id ];
	}

	/**
	 * Primary category of an SEO plugin if it is still assigned, else the assigned category with the lowest ID that
	 * is not the default one; '' when there is none.
	 *
	 * @param int $product Product ID.
	 * @return string
	 */
	private function category( int $product ): string {
		$terms = wp_get_object_terms( $product, 'product_cat' );
		if ( ! is_array( $terms ) || array() === $terms ) {
			return '';
		}
		$by_id = array();
		foreach ( $terms as $term ) {
			$by_id[ $term->term_id ] = $term->name;
		}
		$default = (int) get_option( 'default_product_cat', 0 );
		foreach ( self::PRIMARY_KEYS as $key ) {
			$primary = (int) get_post_meta( $product, $key, true );
			if ( $primary > 0 && $primary !== $default && isset( $by_id[ $primary ] ) ) {
				return self::clean( $by_id[ $primary ] );
			}
		}
		unset( $by_id[ $default ] );
		if ( array() === $by_id ) {
			return '';
		}
		ksort( $by_id );

		return self::clean( (string) reset( $by_id ) );
	}

	/**
	 * The attributes (label, value) that every one of the variations has with the same value.
	 *
	 * @param int[] $variations Variation IDs.
	 * @param int   $product    Parent product ID.
	 * @return list<array{0:string,1:string}>
	 */
	private function shared_attributes( array $variations, int $product ): array {
		$shared = null;
		// One query for the meta of all the variations instead of one each.
		update_meta_cache( 'post', array_map( 'intval', $variations ) );
		foreach ( $variations as $variation ) {
			$pairs = array();
			$meta  = get_post_meta( $variation );
			foreach ( is_array( $meta ) ? $meta : array() as $key => $values ) {
				$key = (string) $key;
				if ( ! str_starts_with( $key, 'attribute_' ) ) {
					continue;
				}
				$value = is_array( $values ) ? (string) reset( $values ) : (string) $values;
				if ( '' === trim( $value ) ) {
					continue; // "Any ...".
				}
				$pairs[ $key ] = $value;
			}
			$shared = null === $shared ? $pairs : array_intersect_assoc( $shared, $pairs );
		}
		$out = array();
		foreach ( $shared ?? array() as $key => $value ) {
			$label = $this->attribute_label( $key, $product );
			$text  = $this->attribute_value( $key, $value, $product );
			if ( '' !== $label && '' !== $text ) {
				$out[] = array( $label, $text );
			}
		}

		return $out;
	}

	/**
	 * Human label of an attribute meta key (`attribute_pa_color` → "Color", `attribute_material` → "Material").
	 *
	 * @param string $key     Meta key of the variation.
	 * @param int    $product Parent product ID.
	 * @return string
	 */
	private function attribute_label( string $key, int $product ): string {
		$name = substr( $key, strlen( 'attribute_' ) );
		if ( str_starts_with( $name, 'pa_' ) ) {
			$taxonomy = get_taxonomy( $name );
			if ( $taxonomy instanceof \WP_Taxonomy ) {
				$label = ! empty( $taxonomy->labels->singular_name ) ? (string) $taxonomy->labels->singular_name : $taxonomy->label;
				if ( '' !== $label ) {
					return self::clean( $label );
				}
			}

			return self::clean( ucfirst( str_replace( '-', ' ', substr( $name, 3 ) ) ) );
		}
		$custom = $this->custom_attribute( $name, $product );

		return self::clean( null !== $custom ? $custom['name'] : ucfirst( str_replace( array( '-', '_' ), ' ', $name ) ) );
	}

	/**
	 * Display value of an attribute (the term name, or the text the shop owner typed).
	 *
	 * @param string $key     Meta key of the variation.
	 * @param string $value   Stored value (term slug, or text).
	 * @param int    $product Parent product ID.
	 * @return string
	 */
	private function attribute_value( string $key, string $value, int $product ): string {
		$name = substr( $key, strlen( 'attribute_' ) );
		if ( str_starts_with( $name, 'pa_' ) ) {
			$term = get_term_by( 'slug', $value, $name );

			return self::clean( $term instanceof \WP_Term ? $term->name : $value );
		}
		$custom = $this->custom_attribute( $name, $product );
		if ( null !== $custom ) {
			foreach ( explode( '|', $custom['value'] ) as $option ) {
				if ( 0 === strcasecmp( trim( $option ), trim( $value ) ) ) {
					return self::clean( $option );
				}
			}
		}

		return self::clean( $value );
	}

	/**
	 * A custom (non-taxonomy) attribute of the product, from `_product_attributes`.
	 *
	 * @param string $name    Sanitised attribute name (as in the variation meta key).
	 * @param int    $product Product ID.
	 * @return array{name:string,value:string}|null
	 */
	private function custom_attribute( string $name, int $product ): ?array {
		$attributes = get_post_meta( $product, '_product_attributes', true );
		if ( ! is_array( $attributes ) ) {
			return null;
		}
		foreach ( $attributes as $key => $attribute ) {
			if ( ! is_array( $attribute ) || ! isset( $attribute['name'] ) ) {
				continue;
			}
			if ( (string) $key === $name || sanitize_title( (string) $attribute['name'] ) === $name ) {
				return array(
					'name'  => (string) $attribute['name'],
					'value' => (string) ( $attribute['value'] ?? '' ),
				);
			}
		}

		return null;
	}

	/**
	 * Plain text: tags, shortcodes and entities gone, whitespace collapsed.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean( string $text ): string {
		$text = wp_strip_all_tags( strip_shortcodes( $text ) );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
