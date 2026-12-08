<?php
/**
 * Shared rule comparison helpers.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rule evaluation utilities.
 */
class WPEXT_Dealpulse_Rule_Helpers {

	/**
	 * Summary.
	 * @param mixed  $actual Actual value.
	 * @param mixed  $expected Expected value.
	 * @param string $operator Operator.
	 * @return bool
	 */
	public static function compare( $actual, $expected, $operator = '==' ) {
		switch ( $operator ) {
			case '!=':
				return $actual != $expected; // phpcs:ignore WordPress.PHP.StrictComparisons.LooseNotEqual
			case '>':
				return self::cmp( $actual, $expected ) > 0;
			case '<':
				return self::cmp( $actual, $expected ) < 0;
			case '>=':
				return self::cmp( $actual, $expected ) >= 0;
			case '<=':
				return self::cmp( $actual, $expected ) <= 0;
			case 'contains':
				return is_string( $actual ) && false !== stripos( $actual, (string) $expected );
			default:
				if ( is_array( $actual ) ) {
					return in_array( (string) $expected, array_map( 'strval', $actual ), true );
				}
				return (string) $actual === (string) $expected;
		}
	}

	/**
	 * Numeric comparison when both values are numbers; string comparison otherwise
	 * (handles Y-m-d dates and H:i times correctly).
	 *
	 * @param mixed $a First value.
	 * @param mixed $b Second value.
	 * @return int
	 */
	private static function cmp( $a, $b ) {
		if ( is_numeric( $a ) && is_numeric( $b ) ) {
			$fa = (float) $a;
			$fb = (float) $b;
			if ( $fa > $fb ) {
				return 1;
			}
			if ( $fa < $fb ) {
				return -1;
			}
			return 0;
		}

		return strcmp( (string) $a, (string) $b );
	}

	/**
	 * Summary.
	 * @param string|array<int|string> $condition Condition value(s).
	 * @return array<int>
	 */
	public static function parse_ids( $condition ) {
		if ( is_array( $condition ) ) {
			return array_filter( array_map( 'absint', $condition ) );
		}
		if ( '' === $condition || null === $condition ) {
			return array();
		}
		return array_filter( array_map( 'absint', explode( ',', (string) $condition ) ) );
	}

	/**
	 * Summary.
	 * @param int        $product_id Product id.
	 * @param array<int> $term_ids Term ids.
	 * @param string     $taxonomy Taxonomy.
	 * @param string     $operator any|none|all.
	 * @return bool
	 */
	public static function product_matches_terms( $product_id, $term_ids, $taxonomy, $operator = 'any' ) {
		if ( empty( $term_ids ) ) {
			return false;
		}

		// Resolve variation to parent — categories live on the parent product.
		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product && $product->is_type( 'variation' ) ) {
				$product_id = $product->get_parent_id();
			}
		}

		if ( class_exists( 'WPEXT_Dealpulse_Language_Compat' ) && WPEXT_Dealpulse_Language_Compat::is_multilingual_active() ) {
			$translated = array();
			foreach ( $term_ids as $term_id ) {
				$current = WPEXT_Dealpulse_Language_Compat::get_current_term_id( $term_id, $taxonomy );
				if ( $current ) {
					$translated[] = $current;
				}
			}
			$term_ids = array_unique( array_merge( $term_ids, $translated ) );
		}

		$product_terms = wp_get_post_terms( $product_id, $taxonomy, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $product_terms ) ) {
			return false;
		}

		// Expand selected terms with all children so parent selections match child-tagged products.
		$expanded_term_ids = $term_ids;
		foreach ( $term_ids as $term_id ) {
			$children = get_term_children( (int) $term_id, $taxonomy );
			if ( ! empty( $children ) && ! is_wp_error( $children ) ) {
				$expanded_term_ids = array_merge( $expanded_term_ids, $children );
			}
		}
		$expanded_term_ids = array_unique( array_map( 'absint', $expanded_term_ids ) );

		$matches = array_intersect( $expanded_term_ids, $product_terms );

		if ( 'none' === $operator ) {
			return empty( $matches );
		}
		if ( 'all' === $operator ) {
			return count( $matches ) >= count( $term_ids );
		}

		return ! empty( $matches );
	}

	/**
	 * Evaluate any/none/all operators for multi-select rules.
	 *
	 * @param array<int> $actual_ids   IDs present on the current page/context (e.g. product terms, cart product IDs).
	 * @param array<int> $selected_ids IDs selected in the rule.
	 * @param string     $operator     any|none|all.
	 * @return bool
	 */
	public static function match_multi_select( $actual_ids, $selected_ids, $operator = 'any' ) {
		$actual_ids   = array_map( 'absint', (array) $actual_ids );
		$selected_ids = array_map( 'absint', (array) $selected_ids );

		if ( empty( $selected_ids ) ) {
			return 'none' !== $operator;
		}

		$intersection = array_intersect( $selected_ids, $actual_ids );

		if ( 'none' === $operator ) {
			return empty( $intersection );
		}

		if ( 'all' === $operator ) {
			return count( $intersection ) === count( $selected_ids );
		}

		return ! empty( $intersection );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $context Runtime context.
	 * @return int
	 */
	public static function get_product_id_from_context( $context ) {
		if ( ! empty( $context['product_id'] ) ) {
			return absint( $context['product_id'] );
		}
		if ( ! empty( $context['product'] ) && is_object( $context['product'] ) && method_exists( $context['product'], 'get_id' ) ) {
			return (int) $context['product']->get_id();
		}
		return 0;
	}

	/**
	 * Product/variation ids for each cart line (cart and checkout pages).
	 *
	 * @param array<string, mixed> $context Runtime context.
	 * @return array<int>
	 */
	public static function get_cart_product_ids( $context = array() ) {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}

		$cart = null;
		if ( ! empty( $context['cart'] ) && $context['cart'] instanceof WC_Cart ) {
			$cart = $context['cart'];
		} else {
			$wc   = WC();
			$cart = $wc ? $wc->cart : null;
		}

		if ( ! $cart ) {
			return array();
		}

		$ids = array();
		foreach ( $cart->get_cart() as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$variation_id = isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0;
			$product_id   = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
			$id           = $variation_id > 0 ? $variation_id : $product_id;

			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Match a single product id or any cart line item (cart/checkout + allow_no_product).
	 *
	 * @param array<string, mixed> $context Runtime context.
	 * @param callable(int): bool  $matcher Product id matcher.
	 * @return bool
	 */
	public static function match_any_cart_product( $context, $matcher ) {
		$product_id = self::get_product_id_from_context( $context );
		if ( $product_id > 0 ) {
			return (bool) call_user_func( $matcher, $product_id );
		}

		if ( empty( $context['allow_no_product'] ) ) {
			return false;
		}

		$page = isset( $context['page'] ) ? sanitize_key( (string) $context['page'] ) : '';
		if ( '' === $page && class_exists( 'WPEXT_Dealpulse_Schedule_Type_Registry' ) ) {
			$page = WPEXT_Dealpulse_Schedule_Type_Registry::detect_page_context();
		}

		if ( ! in_array( $page, array( 'cart', 'checkout' ), true ) ) {
			return false;
		}

		foreach ( self::get_cart_product_ids( $context ) as $cart_product_id ) {
			if ( call_user_func( $matcher, $cart_product_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the id refers to a WooCommerce product or variation.
	 *
	 * @param int $product_id Product or variation id.
	 * @return bool
	 */
	public static function is_wc_product( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return false;
		}

		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			return $product && $product->get_id() > 0;
		}

		$post = get_post( $product_id );

		return $post instanceof WP_Post && in_array( $post->post_type, array( 'product', 'product_variation' ), true );
	}

	/**
	 * Whether a product or variation matches a list of product/variation ids.
	 *
	 * - Parent/simple product in the list → all child variations match.
	 * - Variation id(s) only → only those exact variations match (siblings do not).
	 *
	 * @param int        $product_id Product or variation id.
	 * @param array<int> $ids        Selected product/variation ids.
	 * @return bool
	 */
	public static function product_matches_ids( $product_id, $ids ) {
		$product_id = absint( $product_id );
		$ids        = array_filter( array_map( 'absint', (array) $ids ) );

		if ( $product_id <= 0 || empty( $ids ) ) {
			return false;
		}

		$selected = self::classify_selected_product_ids( $ids );

		if ( in_array( $product_id, $selected['variations'], true ) || in_array( $product_id, $selected['parents'], true ) ) {
			return true;
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_type( 'variation' ) ) {
			return false;
		}

		$parent_id = (int) $product->get_parent_id();

		return $parent_id > 0 && in_array( $parent_id, $selected['parents'], true );
	}

	/**
	 * Split selected ids into parent/simple products vs variation posts.
	 *
	 * @param array<int> $ids Selected ids.
	 * @return array{parents: array<int>, variations: array<int>}
	 */
	public static function classify_selected_product_ids( $ids ) {
		$parents    = array();
		$variations = array();

		foreach ( array_filter( array_map( 'absint', (array) $ids ) ) as $id ) {
			if ( $id <= 0 ) {
				continue;
			}

			$post_type = get_post_type( $id );
			if ( 'product_variation' === $post_type ) {
				$variations[] = $id;
				continue;
			}

			if ( function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $id );
				if ( $product && $product->is_type( 'variation' ) ) {
					$variations[] = $id;
					continue;
				}
			}

			$parents[] = $id;
		}

		return array(
			'parents'    => array_values( array_unique( $parents ) ),
			'variations' => array_values( array_unique( $variations ) ),
		);
	}

	/**
	 * Whether a deal defines at least one Products (product_select) rule.
	 *
	 * @param array<string, mixed> $deal Deal row.
	 * @return bool
	 */
	public static function deal_has_product_select_rules( $deal ) {
		$rules = isset( $deal['rules'] ) && is_array( $deal['rules'] ) ? $deal['rules'] : array();

		foreach ( $rules as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			foreach ( $group as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}

				if ( 'product_select' === sanitize_key( (string) ( $rule['rule_type'] ?? '' ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether a deal's rules include this product/variation.
	 *
	 * Groups are OR'ed and rules inside a group AND'ed (same as the rule engine). Every
	 * group is evaluated for this product, so a product list only restricts the group it
	 * belongs to (Category = Shoes OR Products = [X] keeps shoes), and every operator the
	 * rule type supports (any / none / all, legacy == / !=) is honoured.
	 *
	 * Used by the discount module so a variation-specific rule does not bleed to siblings.
	 *
	 * @param array<string, mixed> $deal       Deal row.
	 * @param int                  $product_id Product or variation id.
	 * @return bool
	 */
	public static function deal_includes_product( $deal, $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return false;
		}

		$rules = isset( $deal['rules'] ) && is_array( $deal['rules'] ) ? $deal['rules'] : array();
		if ( empty( $rules ) ) {
			return true;
		}

		if ( ! class_exists( 'WPEXT_Dealpulse_Rule_Engine' ) ) {
			return true;
		}

		$context = array(
			'product_id'      => $product_id,
			'display_context' => 'exclude_cart',
		);

		$guard = class_exists( 'WPEXT_Dealpulse_Deal_Engine' ) && method_exists( 'WPEXT_Dealpulse_Deal_Engine', 'begin_rule_evaluation' );
		if ( $guard ) {
			WPEXT_Dealpulse_Deal_Engine::begin_rule_evaluation();
		}

		$result = WPEXT_Dealpulse_Rule_Engine::match_groups( $rules, $context );

		if ( $guard ) {
			WPEXT_Dealpulse_Deal_Engine::end_rule_evaluation();
		}

		return $result;
	}

	/**
	 * Product and variation ids referenced in product_select rules.
	 *
	 * @param array<string, mixed> $deal Deal row.
	 * @return array<int>
	 */
	public static function get_deal_rule_product_ids( $deal ) {
		$rules = isset( $deal['rules'] ) && is_array( $deal['rules'] ) ? $deal['rules'] : array();
		$ids   = array();

		foreach ( $rules as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			foreach ( $group as $rule ) {
				if ( ! is_array( $rule ) || 'product_select' !== sanitize_key( (string) ( $rule['rule_type'] ?? '' ) ) ) {
					continue;
				}

				$ids = array_merge( $ids, self::parse_ids( $rule['condition'] ?? '' ) );
			}
		}

		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/**
	 * Bust WooCommerce price transients for products referenced in product_select rules.
	 *
	 * @param array<string, mixed> $deal Deal row.
	 * @return void
	 */
	public static function flush_wc_transients_for_deal_rules( $deal ) {
		if ( ! function_exists( 'wc_delete_product_transients' ) ) {
			return;
		}

		$ids = self::get_deal_rule_product_ids( $deal );
		if ( empty( $ids ) ) {
			return;
		}

		$flushed_parents = array();

		foreach ( $ids as $id ) {
			if ( ! function_exists( 'wc_get_product' ) ) {
				wc_delete_product_transients( $id );
				continue;
			}

			$product = wc_get_product( $id );
			if ( ! $product ) {
				wc_delete_product_transients( $id );
				continue;
			}

			if ( $product->is_type( 'variation' ) ) {
				$parent_id = (int) $product->get_parent_id();
				if ( $parent_id > 0 && ! in_array( $parent_id, $flushed_parents, true ) ) {
					wc_delete_product_transients( $parent_id );
					$flushed_parents[] = $parent_id;
				}
				continue;
			}

			wc_delete_product_transients( $id );
			if ( $product->is_type( 'variable' ) ) {
				$flushed_parents[] = $id;
			}
		}
	}

	/**
	 * Human-readable variation attribute values (e.g. "Blue, No").
	 *
	 * @param WC_Product $product Variation product.
	 * @return string
	 */
	public static function get_variation_attribute_label( $product ) {
		if ( ! is_a( $product, 'WC_Product' ) || ! $product->is_type( 'variation' ) ) {
			return '';
		}

		if ( function_exists( 'wc_get_formatted_variation' ) ) {
			$formatted = wc_get_formatted_variation( $product, true, false, false );
			$formatted = is_string( $formatted ) ? trim( wp_strip_all_tags( $formatted ) ) : '';
			if ( '' !== $formatted ) {
				return $formatted;
			}

			$formatted = wc_get_formatted_variation( $product, true, true, false );
			$formatted = is_string( $formatted ) ? trim( wp_strip_all_tags( $formatted ) ) : '';
			if ( '' !== $formatted ) {
				return $formatted;
			}
		}

		$parts = self::get_variation_attribute_values( (int) $product->get_id(), $product );

		return implode( ', ', $parts );
	}

	/**
	 * Summary.
	 * @param int             $variation_id Variation id.
	 * @param WC_Product|null $product      Optional loaded variation.
	 * @return array<int, string>
	 */
	private static function get_variation_attribute_values( $variation_id, $product = null ) {
		$variation_id = absint( $variation_id );
		if ( $variation_id <= 0 ) {
			return array();
		}

		$raw = array();
		if ( function_exists( 'wc_get_product_variation_attributes' ) ) {
			$raw = wc_get_product_variation_attributes( $variation_id );
		}

		if ( empty( $raw ) && is_a( $product, 'WC_Product' ) ) {
			foreach ( $product->get_attributes() as $name => $value ) {
				if ( '' === $value ) {
					continue;
				}
				$raw[ 'attribute_' . $name ] = $value;
			}
		}

		$parts = array();
		foreach ( $raw as $meta_key => $value ) {
			$value = is_string( $value ) ? trim( rawurldecode( $value ) ) : '';
			if ( '' === $value ) {
				continue;
			}

			$name = str_replace( 'attribute_', '', (string) $meta_key );
			if ( taxonomy_exists( $name ) ) {
				$term = get_term_by( 'slug', $value, $name );
				if ( $term && ! is_wp_error( $term ) && $term->name ) {
					$parts[] = $term->name;
					continue;
				}
			}

			$parts[] = $value;
		}

		return $parts;
	}

	/**
	 * Display label for a product or variation in admin pickers and rule summaries.
	 *
	 * @param int  $product_id Product or variation id.
	 * @param bool $include_id Append (#id) suffix.
	 * @return string
	 */
	public static function format_product_display_label( $product_id, $include_id = true ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return '';
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			$title = get_the_title( $product_id );
			if ( ! $title ) {
				return sprintf( '#%d', $product_id );
			}

			return $include_id ? sprintf( '%s (#%d)', $title, $product_id ) : $title;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			$title = get_the_title( $product_id );
			if ( ! $title ) {
				return sprintf( '#%d', $product_id );
			}

			return $include_id ? sprintf( '%s (#%d)', $title, $product_id ) : $title;
		}

		if ( $product->is_type( 'variation' ) ) {
			$parent      = wc_get_product( $product->get_parent_id() );
			$parent_name = $parent ? $parent->get_name() : get_the_title( $product->get_parent_id() );
			$attributes  = self::get_variation_attribute_label( $product );

			if ( $attributes ) {
				return $include_id
					? sprintf( '%s — %s (#%d)', $parent_name, $attributes, $product_id )
					: sprintf( '%s — %s', $parent_name, $attributes );
			}

			return $include_id
				? sprintf( '%s (#%d)', $parent_name, $product_id )
				: $parent_name;
		}

		return $include_id
			? sprintf( '%s (#%d)', $product->get_name(), $product_id )
			: $product->get_name();
	}
}
