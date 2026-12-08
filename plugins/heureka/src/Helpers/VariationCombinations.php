<?php

namespace Heureka\Helpers;

use HeurekaDeps\Wpify\Model\OrderItemLine;
use WC_Order_Item_Product;
use WC_Product;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * Expanded "any" variation combinations → unique Heureka ITEM_IDs, plus inverse parsing.
 *
 * Single Source of Truth for the `_Q_` ID format. Any other module that needs to build,
 * parse or match a combination ID MUST call this helper — never manipulate the string
 * directly. See docs-internal/GENERIC-VARIATIONS-PLAN.md.
 */
class VariationCombinations {

	public const ID_PREFIX            = '_Q_';
	public const COMBINATION_ID_REGEX = '/^_Q_\d+(_\d+-\d+)+$/';

	/** @var callable|null signature: (string $type, int $product_id, array $extra) */
	private $add_issue;

	/**
	 * @param callable|null $add_issue Feed generation issue logger — typically
	 *                                 `[ $feed_instance, 'add_generation_issue' ]`.
	 *                                 When null, warnings are silently dropped.
	 */
	public function __construct( ?callable $add_issue = null ) {
		$this->add_issue = $add_issue;
	}

	/**
	 * Expand a variation into concrete feed combinations.
	 *
	 * Every returned item has a non-empty `id` — caller never needs to branch.
	 *
	 * Branches:
	 *  - Variation without "any" attrs → 1 item, id = $fallback_item_id, attributes/params/suffix empty.
	 *  - Variation with "any" on a LOCAL (non-taxonomy) attribute → same as above + warning issue.
	 *  - Variation with "any" on taxonomy attr(s) only → N×M×… items, id = `_Q_{vid}_{aid}-{tid}_…`.
	 *
	 * @return array<int, array{
	 *     id:string,
	 *     attributes:array<int,int>,
	 *     url:string,
	 *     name_suffix:string,
	 *     params:array<string, array{PARAM_NAME:string, VAL:string}>,
	 * }>
	 */
	public function expand( WC_Product_Variation $variation, WC_Product_Variable $parent, string $fallback_item_id ): array {
		$any_attr_ids = $this->collect_any_taxonomy_attribute_ids( $variation, $parent );

		if ( empty( $any_attr_ids ) ) {
			return array( $this->single( $variation, $fallback_item_id ) );
		}

		// Pro každý "any" atribut získáme povolené termy přiřazené parentovi.
		// Fail-closed: pokud *kterákoli* any taxonomie nemá validní doménu, vzdáme
		// expanzi celé variace (jinak by vznikl neúplný kartézský součin).
		$term_domains = array();
		foreach ( $any_attr_ids as $attr_id ) {
			$taxonomy = wc_attribute_taxonomy_name_by_id( $attr_id );
			if ( ! $taxonomy ) {
				$this->log_issue(
					'any_taxonomy_missing',
					(int) $parent->get_id(),
					array( 'variation_id' => (int) $variation->get_id(), 'attr_id' => $attr_id )
				);
				return array( $this->single( $variation, $fallback_item_id ) );
			}
			$options = $this->parent_attribute_option_ids( $parent, $taxonomy );
			if ( empty( $options ) ) {
				$this->log_issue(
					'any_taxonomy_empty_options',
					(int) $parent->get_id(),
					array( 'variation_id' => (int) $variation->get_id(), 'taxonomy' => $taxonomy )
				);
				return array( $this->single( $variation, $fallback_item_id ) );
			}
			$term_domains[ $attr_id ] = array(
				'taxonomy' => $taxonomy,
				'label'    => wc_attribute_label( $taxonomy ),
				'term_ids' => $options,
			);
		}

		$attr_ids_sorted = array_keys( $term_domains );
		sort( $attr_ids_sorted );

		$cartesian = $this->cartesian_product(
			array_map(
				static fn ( int $aid ) => $term_domains[ $aid ]['term_ids'],
				$attr_ids_sorted
			)
		);

		$variation_id = (int) $variation->get_id();
		$combinations = array();

		foreach ( $cartesian as $term_combo ) {
			$attrs_map = array();
			foreach ( $attr_ids_sorted as $i => $attr_id ) {
				$attrs_map[ $attr_id ] = (int) $term_combo[ $i ];
			}

			$combinations[] = array(
				'id'          => $this->format_id( $variation_id, $attrs_map ),
				'attributes'  => $attrs_map,
				'url'         => $this->build_url( $variation, $attrs_map, $term_domains ),
				'name_suffix' => $this->build_name_suffix( $attrs_map, $term_domains ),
				'params'      => $this->build_any_params( $attrs_map, $term_domains ),
			);
		}

		return $combinations;
	}

	/**
	 * Build the complete PARAM set for a concrete "any" attribute map.
	 * Caller typically uses this via expand(); exposed for potential re-use.
	 *
	 * @param array<int, int> $any_attrs attr_id → term_id
	 * @return array<string, array{PARAM_NAME:string, VAL:string}>
	 */
	public function build_params( WC_Product_Variation $variation, WC_Product_Variable $parent, array $any_attrs ): array {
		$term_domains = array();
		foreach ( $any_attrs as $attr_id => $_term_id ) {
			$taxonomy = wc_attribute_taxonomy_name_by_id( (int) $attr_id );
			if ( ! $taxonomy ) {
				continue;
			}
			$term_domains[ (int) $attr_id ] = array(
				'taxonomy' => $taxonomy,
				'label'    => wc_attribute_label( $taxonomy ),
			);
		}
		return $this->build_any_params( $any_attrs, $term_domains );
	}

	/**
	 * Compose a `_Q_` combination ID from an order item line.
	 *
	 * Uses OrderItemLine model (plugin convention) + reaches for the underlying native
	 * WC_Order_Item_Product via `get_wc_order_item()` only for attribute meta access.
	 * Returns empty string for non-combination cases — caller falls back to regular ID.
	 */
	public function id_from_order_item( OrderItemLine $item ): string {
		$wc_item = $item->get_wc_order_item();
		if ( ! $wc_item instanceof WC_Order_Item_Product ) {
			return '';
		}

		$variation_id = (int) $wc_item->get_variation_id();
		if ( $variation_id <= 0 ) {
			return '';
		}

		$variation = wc_get_product( $variation_id );
		if ( ! $variation instanceof WC_Product_Variation ) {
			return '';
		}

		$parent = wc_get_product( $variation->get_parent_id() );
		if ( ! $parent instanceof WC_Product_Variable ) {
			return '';
		}

		$any_attr_ids = $this->collect_any_taxonomy_attribute_ids( $variation, $parent );
		if ( empty( $any_attr_ids ) ) {
			return '';
		}

		$attrs_map = array();
		foreach ( $any_attr_ids as $attr_id ) {
			$taxonomy = wc_attribute_taxonomy_name_by_id( $attr_id );
			if ( ! $taxonomy ) {
				continue;
			}
			// WC ukládá order item attribute meta pod klíčem = taxonomy slug (např. "pa_color").
			$slug = (string) $wc_item->get_meta( $taxonomy, true );
			if ( '' === $slug ) {
				return '';
			}
			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( ! $term ) {
				return '';
			}
			$attrs_map[ $attr_id ] = (int) $term->term_id;
		}

		if ( count( $attrs_map ) !== count( $any_attr_ids ) ) {
			return '';
		}

		return $this->format_id( $variation_id, $attrs_map );
	}

	/**
	 * Parse a `_Q_` ID back to its components.
	 *
	 * @return array{variation_id:int, attributes:array<int,int>}|null
	 */
	public function parse_id( string $id ): ?array {
		if ( ! $this->is_combination_id( $id ) ) {
			return null;
		}
		$body         = substr( $id, strlen( self::ID_PREFIX ) );
		$parts        = explode( '_', $body );
		$variation_id = (int) array_shift( $parts );
		$attrs        = array();
		foreach ( $parts as $pair ) {
			if ( 1 !== substr_count( $pair, '-' ) ) {
				return null;
			}
			list( $attr_id, $term_id ) = explode( '-', $pair );
			$attr_id_int               = (int) $attr_id;
			if ( array_key_exists( $attr_id_int, $attrs ) ) {
				// Duplicate attribute ID in ID → invalid (SSOT round-trip guarantee).
				return null;
			}
			$attrs[ $attr_id_int ] = (int) $term_id;
		}
		return array(
			'variation_id' => $variation_id,
			'attributes'   => $attrs,
		);
	}

	public function is_combination_id( string $id ): bool {
		return 1 === preg_match( self::COMBINATION_ID_REGEX, $id );
	}

	/**
	 * Convert attr_id → term_id map to WC add_product "variation" arg shape.
	 *
	 * @param array<int, int> $attributes
	 * @return array<string, string>
	 */
	public function attributes_for_add_product( array $attributes ): array {
		$out = array();
		foreach ( $attributes as $attr_id => $term_id ) {
			$taxonomy = wc_attribute_taxonomy_name_by_id( (int) $attr_id );
			if ( ! $taxonomy ) {
				continue;
			}
			$term = get_term_by( 'id', (int) $term_id, $taxonomy );
			if ( ! $term ) {
				continue;
			}
			$out[ 'attribute_' . $taxonomy ] = $term->slug;
		}
		return $out;
	}

	/**
	 * Verify attr_id/term_id pairs are valid for the given variation:
	 *   - taxonomy exists,
	 *   - attribute is assigned to parent with variation=true,
	 *   - term is in parent attribute options,
	 *   - attribute is "any" on THIS variation (not a fixed/concrete value — inbound ID
	 *     must not override concrete attributes of the target variation),
	 *   - set of attributes exactly matches the variation's "any" set (no missing, no extra).
	 *
	 * @param array<int, int> $attributes
	 * @return array<int, array{attr_id:int, term_id:int, reason:string}>
	 */
	public function validate_attributes_against_parent( WC_Product_Variation $variation, array $attributes ): array {
		$invalid = array();
		$parent  = wc_get_product( $variation->get_parent_id() );
		if ( ! $parent instanceof WC_Product_Variable ) {
			foreach ( $attributes as $attr_id => $term_id ) {
				$invalid[] = array( 'attr_id' => (int) $attr_id, 'term_id' => (int) $term_id, 'reason' => 'no_parent' );
			}
			return $invalid;
		}

		$parent_attrs       = $parent->get_attributes();
		$variation_any_ids  = $this->collect_any_taxonomy_attribute_ids( $variation, $parent );
		$variation_any_flip = array_flip( $variation_any_ids );

		foreach ( $attributes as $attr_id => $term_id ) {
			$attr_id = (int) $attr_id;
			$term_id = (int) $term_id;

			$taxonomy = wc_attribute_taxonomy_name_by_id( $attr_id );
			if ( ! $taxonomy ) {
				$invalid[] = array( 'attr_id' => $attr_id, 'term_id' => $term_id, 'reason' => 'unknown_taxonomy' );
				continue;
			}
			if ( ! isset( $parent_attrs[ $taxonomy ] ) ) {
				$invalid[] = array( 'attr_id' => $attr_id, 'term_id' => $term_id, 'reason' => 'attr_not_on_parent' );
				continue;
			}
			$attr = $parent_attrs[ $taxonomy ];
			if ( ! $attr->get_variation() ) {
				$invalid[] = array( 'attr_id' => $attr_id, 'term_id' => $term_id, 'reason' => 'attr_not_variable' );
				continue;
			}
			$options = array_map( 'intval', (array) $attr->get_options() );
			if ( ! in_array( $term_id, $options, true ) ) {
				$invalid[] = array( 'attr_id' => $attr_id, 'term_id' => $term_id, 'reason' => 'term_not_in_options' );
				continue;
			}
			if ( ! isset( $variation_any_flip[ $attr_id ] ) ) {
				// Attribute is fixed/concrete on this variation, not "any" — inbound ID
				// must not override it.
				$invalid[] = array( 'attr_id' => $attr_id, 'term_id' => $term_id, 'reason' => 'attr_not_any_on_variation' );
				continue;
			}
		}

		// Ensure the attribute set is exactly the variation's "any" set (no missing).
		foreach ( $variation_any_ids as $required_attr_id ) {
			if ( ! array_key_exists( $required_attr_id, $attributes ) ) {
				$invalid[] = array(
					'attr_id' => (int) $required_attr_id,
					'term_id' => 0,
					'reason'  => 'missing_any_attribute',
				);
			}
		}

		return $invalid;
	}

	/**
	 * Diagnostic helper — returns `_Q_{variation_id}_` prefix used for dedup matching.
	 */
	public function combination_id_prefix_for_variation( int $variation_id ): string {
		return self::ID_PREFIX . $variation_id . '_';
	}

	/**
	 * Canonical SSOT matcher — only way external modules may decide whether a
	 * feed_product_id belongs to a given variation as a `_Q_` combination.
	 */
	public function is_combination_id_for_variation( string $id, int $variation_id ): bool {
		return 0 === strpos( $id, $this->combination_id_prefix_for_variation( $variation_id ) );
	}

	// =================================================================================
	// Private SSOT — called only from inside the helper. No other module may reproduce.
	// =================================================================================

	/**
	 * The one and only place where a `_Q_` ID string is composed.
	 *
	 * @param array<int, int> $attrs_map
	 */
	private function format_id( int $variation_id, array $attrs_map ): string {
		ksort( $attrs_map );
		$parts = array();
		foreach ( $attrs_map as $attr_id => $term_id ) {
			$parts[] = $attr_id . '-' . $term_id;
		}
		return self::ID_PREFIX . $variation_id . '_' . implode( '_', $parts );
	}

	/**
	 * The one and only place where a raw attribute value from get_variation_attributes()
	 * is interpreted as "any".
	 */
	private function is_any_value( $value ): bool {
		return null === $value || '' === $value;
	}

	/**
	 * Return attr_ids for the variation attributes that are "any" AND taxonomy-based.
	 * Non-taxonomy "any" → logs warning issue and is excluded (caller will fall back to
	 * the non-generic branch in expand()).
	 *
	 * @return array<int, int> list of attribute taxonomy IDs
	 */
	private function collect_any_taxonomy_attribute_ids( WC_Product_Variation $variation, WC_Product_Variable $parent ): array {
		$result           = array();
		$has_local_any    = false;
		$local_any_labels = array();

		foreach ( $variation->get_variation_attributes() as $key => $value ) {
			if ( ! $this->is_any_value( $value ) ) {
				continue;
			}

			// `$key` pro variation attributes je tvaru "attribute_{taxonomy}" nebo
			// "attribute_{local-name}". Parent `get_attributes()` je klíčovaný `taxonomy`
			// pro taxonomy atributy a custom name pro lokální atributy.
			$parent_key   = preg_replace( '/^attribute_/', '', (string) $key );
			$parent_attrs = $parent->get_attributes();
			if ( ! isset( $parent_attrs[ $parent_key ] ) ) {
				continue;
			}
			$attr = $parent_attrs[ $parent_key ];

			if ( ! $attr->is_taxonomy() ) {
				$has_local_any      = true;
				$local_any_labels[] = $attr->get_name();
				continue;
			}

			$result[] = (int) $attr->get_id();
		}

		if ( $has_local_any ) {
			$this->log_issue(
				'local_attribute_not_expanded',
				(int) $parent->get_id(),
				array(
					'variation_id' => (int) $variation->get_id(),
					'attributes'   => $local_any_labels,
				)
			);
			// Pokud má variation mix taxonomy+local any, rozhodujeme jít bezpečně
			// do non-generic větve (žádná expanze). Vracíme prázdné pole.
			return array();
		}

		return $result;
	}

	/**
	 * Helper — get term IDs assigned to parent for the given taxonomy.
	 *
	 * @return array<int, int>
	 */
	private function parent_attribute_option_ids( WC_Product_Variable $parent, string $taxonomy ): array {
		$attrs = $parent->get_attributes();
		if ( ! isset( $attrs[ $taxonomy ] ) ) {
			return array();
		}
		$options = $attrs[ $taxonomy ]->get_options();
		return array_values( array_map( 'intval', (array) $options ) );
	}

	/**
	 * Cartesian product of N arrays.
	 *
	 * @param array<int, array<int, int>> $sets
	 * @return array<int, array<int, int>>
	 */
	private function cartesian_product( array $sets ): array {
		if ( empty( $sets ) ) {
			return array();
		}
		$result = array( array() );
		foreach ( $sets as $set ) {
			$new = array();
			foreach ( $result as $partial ) {
				foreach ( $set as $value ) {
					$row   = $partial;
					$row[] = $value;
					$new[] = $row;
				}
			}
			$result = $new;
		}
		return $result;
	}

	/**
	 * Build the per-combination permalink. Includes both:
	 *  - concrete (fixed) attributes already set on the variation, and
	 *  - "any" attributes resolved by this combination
	 *
	 * Without the concrete part, mixed variations (e.g. fixed Color + any Size) would
	 * produce URLs missing the fixed value (e.g. `?attribute_pa_size=small` only) — WC
	 * frontend would then fail to pre-select the variation.
	 *
	 * @param array<int, int>                                 $attrs_map    "any" attr_id → term_id
	 * @param array<int, array{taxonomy:string,label:string}> $term_domains "any" attr metadata
	 */
	private function build_url( WC_Product_Variation $variation, array $attrs_map, array $term_domains ): string {
		// Start with the variation's concrete (fixed) attribute slugs — `get_variation_attributes()`
		// returns `attribute_pa_X => slug` for fixed attrs and `attribute_pa_X => ''` for "any".
		$var_attrs = array();
		foreach ( $variation->get_variation_attributes() as $key => $value ) {
			if ( ! $this->is_any_value( $value ) ) {
				$var_attrs[ $key ] = $value;
			}
		}

		// Overlay the resolved "any" values for this combination.
		foreach ( $attrs_map as $attr_id => $term_id ) {
			if ( ! isset( $term_domains[ $attr_id ] ) ) {
				continue;
			}
			$taxonomy = $term_domains[ $attr_id ]['taxonomy'];
			$term     = get_term_by( 'id', (int) $term_id, $taxonomy );
			if ( ! $term ) {
				continue;
			}
			$var_attrs[ 'attribute_' . $taxonomy ] = $term->slug;
		}

		return (string) $variation->get_permalink( array( 'variation' => $var_attrs ) );
	}

	/**
	 * Name suffix — values-only, comma-separated (e.g. "Blue, Large").
	 *
	 * Uses WC's native `wc_get_formatted_variation()` with `$flat = true, $include_names = false`
	 * so the output matches exactly what WC produces for concrete variations' names
	 * (e.g. `WC_Product_Variation::get_name()` → "Hoodie - Blue, Yes").
	 *
	 * Feed loop then concatenates with the WC-native separator
	 * (`woocommerce_product_variation_title_attributes_separator` filter, default " - ").
	 *
	 * @param array<int, int>                                 $attrs_map
	 * @param array<int, array{taxonomy:string,label:string}> $term_domains
	 */
	private function build_name_suffix( array $attrs_map, array $term_domains ): string {
		$formatted_attrs = array();
		foreach ( $attrs_map as $attr_id => $term_id ) {
			if ( ! isset( $term_domains[ $attr_id ] ) ) {
				continue;
			}
			$term = get_term_by( 'id', (int) $term_id, $term_domains[ $attr_id ]['taxonomy'] );
			if ( ! $term ) {
				continue;
			}
			$formatted_attrs[ 'attribute_' . $term_domains[ $attr_id ]['taxonomy'] ] = $term->name;
		}
		if ( empty( $formatted_attrs ) ) {
			return '';
		}
		return (string) wc_get_formatted_variation( $formatted_attrs, true, false );
	}

	/**
	 * @param array<int, int>                                 $attrs_map
	 * @param array<int, array{taxonomy:string,label:string}> $term_domains
	 * @return array<string, array{PARAM_NAME:string, VAL:string}>
	 */
	private function build_any_params( array $attrs_map, array $term_domains ): array {
		$params = array();
		foreach ( $attrs_map as $attr_id => $term_id ) {
			if ( ! isset( $term_domains[ $attr_id ] ) ) {
				continue;
			}
			$term = get_term_by( 'id', (int) $term_id, $term_domains[ $attr_id ]['taxonomy'] );
			if ( ! $term ) {
				continue;
			}
			$params[ '__custom:PARAM:any-' . $attr_id ] = array(
				'PARAM_NAME' => $term_domains[ $attr_id ]['label'],
				'VAL'        => $term->name,
			);
		}
		return $params;
	}

	/**
	 * Non-generic branch shortcut (variation without "any" or local-only "any").
	 *
	 * @return array{id:string, attributes:array<int,int>, url:string, name_suffix:string, params:array<string, array{PARAM_NAME:string, VAL:string}>}
	 */
	private function single( WC_Product_Variation $variation, string $fallback_item_id ): array {
		return array(
			'id'          => $fallback_item_id,
			'attributes'  => array(),
			'url'         => (string) $variation->get_permalink(),
			'name_suffix' => '',
			'params'      => array(),
		);
	}

	/**
	 * @param array<string, mixed> $extra
	 */
	private function log_issue( string $type, int $product_id, array $extra = array() ): void {
		if ( null === $this->add_issue ) {
			return;
		}
		( $this->add_issue )( $type, $product_id, $extra );
	}
}
