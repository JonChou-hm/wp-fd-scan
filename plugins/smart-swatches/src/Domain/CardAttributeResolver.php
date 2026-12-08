<?php
/**
 * Which attributes a shop card shows (docs/redevelopment/PLAN.md §7.4).
 *
 * Modes (setting `card_attribute_mode`):
 * - `legacy`: upgraded stores until the 2.0 UI saves this setting. Follows the 1.x settings live:
 *   catalog mode off → every attribute; on → the 1.x catalog rules, ported line for line from
 *   Frontend 1.1.7 (verified by tests/php/Contract and the storefront baseline). Only the values
 *   1.x never wrote apply on top: "Hide swatches" on a product and the category settings.
 * - `all`, `custom`, `legacy_first`: product setting → category setting → product tag rules kept by
 *   the 1.x rule conversion (Smart Swatches Pro) → the store setting (the product's attributes in
 *   their order or the ticked attributes of the priority list, both up to Max Attributes Per Card;
 *   or the product's first attribute).
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

use ShapedPlugin\SmartSwatches\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Card attribute resolution.
 */
final class CardAttributeResolver {

	/**
	 * Product meta holding the per-product choice (1.x key, shared with the free plugin).
	 */
	const PRODUCT_META = 'ssp_settings';

	/**
	 * Product meta value meaning "hide swatches on this product's card" (new in 2.0).
	 */
	const NONE = '__none__';

	/**
	 * Category term meta holding the per-category choice (attribute id or 'none').
	 */
	const CATEGORY_META = 'ssp_card_attr';

	/**
	 * Category term meta: 'self' = the setting skips subcategories (rules converted from 1.x, whose
	 * category match did not include subcategories).
	 */
	const CATEGORY_SCOPE = 'ssp_card_attr_scope';

	/**
	 * Category term meta: position of the converted 1.x rule (the first matching rule won).
	 */
	const CATEGORY_RULE_INDEX = 'ssp_card_attr_rule_index';

	/**
	 * Why the attributes were chosen.
	 */
	const SOURCE_PRODUCT   = 'product';
	const SOURCE_CATEGORY  = 'category';
	const SOURCE_RULES     = 'legacy_rules';
	const SOURCE_TAGS      = 'legacy_tags';
	const SOURCE_ALL       = 'store_all';
	const SOURCE_CUSTOM    = 'store_custom';
	const SOURCE_AUTOMATIC = 'store_automatic';
	const SOURCE_FIRST     = 'store_first';

	/**
	 * Settings.
	 *
	 * @var Repository
	 */
	private $settings;

	/**
	 * Unsaved values to resolve with (the Edit Product screen's live explanation):
	 * `override` (product setting) and `categories` (term ids).
	 *
	 * @var array
	 */
	private $context = array();

	/**
	 * Constructor.
	 *
	 * @param Repository|null $settings Settings repository.
	 */
	public function __construct( ?Repository $settings = null ) {
		$this->settings = $settings ? $settings : new Repository();
	}

	/**
	 * A resolver that uses unsaved values instead of the stored ones.
	 *
	 * @param array $context { override?: string, categories?: int[] }.
	 * @return self
	 */
	public function with_context( array $context ) {
		$clone          = clone $this;
		$clone->context = $context;
		return $clone;
	}

	/**
	 * Attributes to show on a product card.
	 *
	 * @param int   $product_id Product id.
	 * @param array $attributes Variation attributes (taxonomy or local name => options), as from
	 *                          WC_Product_Variable::get_variation_attributes().
	 * @return array { attributes: array|false, source: string, category?: int }
	 */
	public function resolve( $product_id, array $attributes ) {
		$mode   = $this->settings->get( 'card_attribute_mode' );
		$result = 'legacy' === $mode ? $this->legacy( $product_id, $attributes ) : $this->current( $mode, $product_id, $attributes );

		/**
		 * Filter the attributes shown on a shop card.
		 *
		 * @since 2.0.0
		 *
		 * @param array $result     { attributes: array|false, source: string }.
		 * @param int   $product_id Product id.
		 * @param array $attributes All variation attributes of the product.
		 */
		return apply_filters( 'smart_swatches_archive_attributes', $result, $product_id, $attributes );
	}

	/**
	 * 1.1.7: attribute id chosen by the catalog rules.
	 *
	 * Specific products first, then categories, then product tags; within a type the first
	 * matching rule wins; the first All Products rule is the fallback, then the pre-1.1.7 global
	 * `attr_display`.
	 *
	 * @param int   $product_id Product id.
	 * @param array $legacy     1.x settings (Repository::legacy_view()).
	 * @return int Attribute id (0 if none).
	 */
	public function legacy_rule_attribute_id( $product_id, array $legacy ) {
		$rules = ( isset( $legacy['catalog_attr_rules'] ) ) ? (array) $legacy['catalog_attr_rules'] : array();

		$matched_attr = array(
			'specific_products' => null,
			'categories'        => null,
			'product_tags'      => null,
			'all_products'      => null,
		);

		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}

			$filter_by = ( isset( $rule['filter_by'] ) ) ? $rule['filter_by'] : 'all_products';
			$matched   = false;

			switch ( $filter_by ) {
				case 'all_products':
					$matched = true;
					break;
				case 'categories':
					$terms   = ( isset( $rule['filter_categories'] ) ) ? array_map( 'absint', (array) $rule['filter_categories'] ) : array();
					$matched = ( ! empty( $terms ) && has_term( $terms, 'product_cat', $product_id ) );
					break;
				case 'product_tags':
					$terms   = ( isset( $rule['filter_product_tags'] ) ) ? array_map( 'absint', (array) $rule['filter_product_tags'] ) : array();
					$matched = ( ! empty( $terms ) && has_term( $terms, 'product_tag', $product_id ) );
					break;
				case 'specific_products':
					$products = ( isset( $rule['filter_products'] ) ) ? array_map( 'absint', (array) $rule['filter_products'] ) : array();
					$matched  = in_array( (int) $product_id, $products, true );
					break;
			}

			if ( $matched && array_key_exists( $filter_by, $matched_attr ) && null === $matched_attr[ $filter_by ] ) {
				$matched_attr[ $filter_by ] = ( isset( $rule['display_attr'] ) ) ? absint( $rule['display_attr'] ) : 0;
			}
		}

		foreach ( $matched_attr as $attr ) {
			if ( null !== $attr ) {
				return $attr;
			}
		}

		return ( isset( $legacy['attr_display'] ) ) ? absint( $legacy['attr_display'] ) : 0;
	}

	/**
	 * 1.1.7: card attributes in catalog mode.
	 *
	 * The product setting wins when the product has that attribute; otherwise the rule attribute
	 * is used even if the product lacks it (→ no swatches). Only an empty rule attribute falls
	 * back to the product's first attribute.
	 *
	 * @param int   $product_id Product id.
	 * @param array $attributes Variation attributes.
	 * @param array $legacy     1.x settings.
	 * @return array|false
	 */
	public function legacy_card_attributes( $product_id, array $attributes, array $legacy ) {
		$global_attr = $this->legacy_rule_attribute_id( $product_id, $legacy );

		if ( ! empty( $global_attr ) ) {
			$attribute_object = wc_get_attribute( $global_attr );
			$global_attr      = ! empty( $attribute_object->slug ) ? $attribute_object->slug : '';
		}
		if ( '' !== $global_attr && ! taxonomy_is_product_attribute( $global_attr ) ) {
			$global_attr = '';
		}

		$product_attr = $this->product_choice( $product_id );
		$show         = ! empty( $product_attr ) && ! empty( $attributes[ $product_attr ] ) ? $product_attr : $global_attr;

		if ( empty( $show ) ) {
			$show = array_key_first( $attributes );
		}
		return ! empty( $attributes[ $show ] ) ? array( $show => $attributes[ $show ] ) : false;
	}

	/**
	 * `legacy` mode: the 1.x behaviour, plus the 2.0-only values (no 1.x store has them).
	 *
	 * @param int   $product_id Product id.
	 * @param array $attributes Variation attributes.
	 * @return array
	 */
	private function legacy( $product_id, array $attributes ) {
		$legacy       = $this->settings->edition_view();
		$catalog      = ! empty( $legacy['catalog_mode'] );
		$product_attr = $this->product_choice( $product_id );

		if ( self::NONE === $product_attr ) {
			return array(
				'attributes' => false,
				'source'     => self::SOURCE_PRODUCT,
			);
		}
		// 1.x applied the product setting only in catalog mode.
		if ( $catalog && '' !== $product_attr && ! empty( $attributes[ $product_attr ] ) ) {
			return array(
				'attributes' => array( $product_attr => $attributes[ $product_attr ] ),
				'source'     => self::SOURCE_PRODUCT,
			);
		}
		$category = $this->category_override( $product_id, $attributes );
		if ( $category ) {
			return $category;
		}
		return $catalog
			? array(
				'attributes' => $this->legacy_card_attributes( $product_id, $attributes, $legacy ),
				'source'     => self::SOURCE_RULES,
			)
			: array(
				'attributes' => $attributes,
				'source'     => self::SOURCE_ALL,
			);
	}

	/**
	 * `all`, `custom` and `legacy_first` modes.
	 *
	 * @param string $mode       Mode.
	 * @param int    $product_id Product id.
	 * @param array  $attributes Variation attributes.
	 * @return array
	 */
	private function current( $mode, $product_id, array $attributes ) {
		// 1. Product setting: an attribute the product lacks falls through (1.x behaviour).
		$product_attr = $this->product_choice( $product_id );
		if ( self::NONE === $product_attr ) {
			return array(
				'attributes' => false,
				'source'     => self::SOURCE_PRODUCT,
			);
		}
		if ( '' !== $product_attr && ! empty( $attributes[ $product_attr ] ) ) {
			return array(
				'attributes' => array( $product_attr => $attributes[ $product_attr ] ),
				'source'     => self::SOURCE_PRODUCT,
			);
		}

		// 2. Category setting (own categories, then their parents): a missing attribute shows nothing.
		$category = $this->category_override( $product_id, $attributes );
		if ( $category ) {
			return $category;
		}

		// 3. Product tag rules kept by the 1.x rule conversion: the first matching rule, as in 1.x.
		foreach ( (array) $this->settings->get( 'card_tag_rules' ) as $rule ) {
			$tags = isset( $rule['tags'] ) ? array_map( 'absint', (array) $rule['tags'] ) : array();
			if ( $tags && has_term( $tags, 'product_tag', $product_id ) ) {
				$taxonomy = wc_attribute_taxonomy_name_by_id( isset( $rule['attribute_id'] ) ? (int) $rule['attribute_id'] : 0 );
				return array(
					'attributes' => '' !== $taxonomy && ! empty( $attributes[ $taxonomy ] ) ? array( $taxonomy => $attributes[ $taxonomy ] ) : false,
					'source'     => self::SOURCE_TAGS,
				);
			}
		}

		// 4. Store setting.
		if ( 'all' === $mode ) {
			$max = max( 1, (int) $this->settings->get( 'card_max_attributes' ) );
			return array(
				'attributes' => array_slice( $attributes, 0, $max, true ),
				'source'     => self::SOURCE_ALL,
			);
		}
		if ( 'legacy_first' === $mode ) {
			// 1.x catalog mode without a store attribute: the product's first attribute.
			$first = array_key_first( $attributes );
			return array(
				'attributes' => null !== $first ? array( $first => $attributes[ $first ] ) : false,
				'source'     => self::SOURCE_FIRST,
			);
		}
		return $this->priority( $attributes );
	}

	/**
	 * Store priority list (as it applies to the current attributes): ticked attributes the product
	 * has and cards can show (CardPriority::shows()), the first N. A row also stands for the
	 * product's own (custom) attribute of the same name, and custom rows for custom attributes only;
	 * those have no swatch type, so they show while a Convert option is on (CustomAttributes).
	 *
	 * @param array $attributes Variation attributes.
	 * @return array
	 */
	private function priority( array $attributes ) {
		$max      = (int) $this->settings->get( 'card_max_attributes' );
		$chosen   = array();
		$store    = StoreAttributes::all();
		$types    = wp_list_pluck( $store, 'type', 'id' );
		$slugs    = wp_list_pluck( $store, 'slug', 'id' );
		$convert  = $this->settings->get( 'convert_to_images' ) || $this->settings->get( 'convert_to_buttons' );
		$priority = CardPriority::effective( (array) $this->settings->get( 'card_attribute_priority' ), $store );
		$own      = array();
		foreach ( array_keys( $attributes ) as $name ) {
			if ( ! taxonomy_is_product_attribute( $name ) ) {
				$own[ CustomAttributes::key( $name ) ] = $name;
			}
		}
		$own_shows = CardPriority::shows( '', $convert );
		foreach ( $priority as $item ) {
			if ( empty( $item['enabled'] ) ) {
				continue;
			}
			$id   = (int) $item['attribute_id'];
			$key  = $id ? CustomAttributes::key( $slugs[ $id ] ) : ( isset( $item['custom'] ) ? $item['custom'] : '' );
			$name = '';
			if ( $id ) {
				$taxonomy = wc_attribute_taxonomy_name_by_id( $id );
				if ( '' !== $taxonomy && ! empty( $attributes[ $taxonomy ] ) ) {
					$name = CardPriority::shows( $types[ $id ], $convert ) ? $taxonomy : '';
				} elseif ( $own_shows && isset( $own[ $key ] ) ) {
					$name = $own[ $key ];
				}
			} elseif ( $own_shows && '' !== $key && isset( $own[ $key ] ) ) {
				$name = $own[ $key ];
			}
			if ( '' !== $name && ! empty( $attributes[ $name ] ) ) {
				$chosen[ $name ] = $attributes[ $name ];
			}
			if ( count( $chosen ) >= $max ) {
				break;
			}
		}

		// Nothing saved yet (fresh install before the Shop / Archive tab is used) and no seeded attribute
		// on this product, e.g. one with local attributes only: "Automatic" (PLAN Phase 1 note),
		// a colour-like attribute first, else the first one. Never "no swatches" for an untouched list.
		if ( ! $chosen && ! $this->settings->get( 'card_attribute_priority' ) ) {
			$chosen = $this->automatic( $attributes, $max );
			return array(
				'attributes' => $chosen ? $chosen : false,
				'source'     => self::SOURCE_AUTOMATIC,
			);
		}

		return array(
			'attributes' => $chosen ? $chosen : false,
			'source'     => self::SOURCE_CUSTOM,
		);
	}

	/**
	 * The first category setting that applies to the product, as a result, or null.
	 *
	 * @param int   $product_id Product id.
	 * @param array $attributes Variation attributes.
	 * @return array|null
	 */
	private function category_override( $product_id, array $attributes ) {
		foreach ( $this->category_candidates( $product_id ) as $term_id ) {
			$value = (string) get_term_meta( $term_id, self::CATEGORY_META, true );
			if ( '' === $value || 'inherit' === $value ) {
				continue;
			}
			$taxonomy = 'none' === $value ? '' : wc_attribute_taxonomy_name_by_id( (int) $value );
			return array(
				'attributes' => '' !== $taxonomy && ! empty( $attributes[ $taxonomy ] ) ? array( $taxonomy => $attributes[ $taxonomy ] ) : false,
				'source'     => self::SOURCE_CATEGORY,
				'category'   => $term_id,
			);
		}
		return null;
	}

	/**
	 * The product setting (`ssp_settings.ssp_attr_type`, or the unsaved one in the context).
	 *
	 * @param int $product_id Product id.
	 * @return string '' (store setting), self::NONE or an attribute name.
	 */
	private function product_choice( $product_id ) {
		if ( array_key_exists( 'override', $this->context ) ) {
			return (string) $this->context['override'];
		}
		$meta = get_post_meta( $product_id, self::PRODUCT_META, true );
		return is_array( $meta ) && isset( $meta['ssp_attr_type'] ) && is_scalar( $meta['ssp_attr_type'] ) ? (string) $meta['ssp_attr_type'] : '';
	}

	/**
	 * "Automatic" card attributes: colour-like ones first (a colour or image swatch type, or a name
	 * like "Colour"), then the others in product order, the first `$max`.
	 *
	 * @param array $attributes Variation attributes.
	 * @param int   $max        Maximum.
	 * @return array
	 */
	private function automatic( array $attributes, $max ) {
		$visual = array();
		$others = array();
		foreach ( $attributes as $name => $options ) {
			$type = '';
			if ( taxonomy_is_product_attribute( $name ) ) {
				$attribute = wc_get_attribute( wc_attribute_taxonomy_id_by_name( $name ) );
				$type      = $attribute ? $attribute->type : '';
			}
			if ( in_array( $type, StoreAttributes::VISUAL_TYPES, true ) || preg_match( '/colou?r/i', wc_attribute_label( $name ) ) ) {
				$visual[ $name ] = $options;
			} else {
				$others[ $name ] = $options;
			}
		}
		return array_slice( $visual + $others, 0, max( 1, $max ), true );
	}

	/**
	 * Category ids to check for a setting: the product's categories (by id), then their direct
	 * parents, except parents whose setting skips subcategories. Converted 1.x rules keep their order
	 * (the first matching rule won) ahead of the rest.
	 *
	 * @param int $product_id Product id.
	 * @return int[]
	 */
	private function category_candidates( $product_id ) {
		if ( isset( $this->context['categories'] ) ) {
			$terms = array();
			foreach ( (array) $this->context['categories'] as $term_id ) {
				$term = get_term( (int) $term_id, 'product_cat' );
				if ( $term instanceof \WP_Term ) {
					$terms[] = $term;
				}
			}
		} else {
			$terms = get_the_terms( $product_id, 'product_cat' );
		}
		if ( ! is_array( $terms ) || ! $terms ) {
			return array();
		}
		usort(
			$terms,
			static function ( $a, $b ) {
				return $a->term_id - $b->term_id;
			}
		);
		$ids = array();
		foreach ( $terms as $term ) {
			$ids[] = (int) $term->term_id;
		}
		foreach ( $terms as $term ) {
			if ( $term->parent && 'self' !== get_term_meta( $term->parent, self::CATEGORY_SCOPE, true ) ) {
				$ids[] = (int) $term->parent;
			}
		}
		$ids = array_values( array_unique( $ids ) );

		$rank = array();
		foreach ( $ids as $position => $id ) {
			$index       = get_term_meta( $id, self::CATEGORY_RULE_INDEX, true );
			$rank[ $id ] = array( '' === $index ? PHP_INT_MAX : (int) $index, $position );
		}
		usort(
			$ids,
			static function ( $a, $b ) use ( $rank ) {
				return $rank[ $a ] <=> $rank[ $b ];
			}
		);
		return $ids;
	}
}
