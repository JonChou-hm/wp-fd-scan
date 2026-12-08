<?php
/**
 * Tool: resolve_variation (batch — 1 to N variable parents per call).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Resolve_Variation
 */
class Kinedio_Tool_Resolve_Variation extends Kinedio_Tool_Abstract {

	/**
	 * Default upper bound for resolutions per call.
	 */
	const DEFAULT_MAX_BATCH = 3;

	/**
	 * Turn context (card permalink, decision_unlocked).
	 *
	 * @var Kinedio_Agent_Context|null
	 */
	private $context;

	/**
	 * Constructor.
	 *
	 * @param Kinedio_Agent_Context|null $context Context.
	 */
	public function __construct( ?Kinedio_Agent_Context $context = null ) {
		$this->context = $context;
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'resolve_variation';
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'Resolve 1 to ' . $this->get_max_batch() . ' variable products to purchasable variation_id values from attribute slugs in a single call. Call get_product_details(product_ids:[…], include_variations:true) first; use taxonomy keys and option slugs from variation_attributes_summary when the shopper must choose. Attributes already chosen in this chat (products_context) are merged automatically with the attributes you pass. Dimensions omitted from the summary because only one purchasable option exists are auto-filled when missing from attributes (see results[].implicit_attributes). Never invent multi-option values. On matched=true confirms variation_id for add_to_cart and enables inline "Add to cart" on the storefront card when that parent is listed in finalize_shop_reply.card_product_ids — you MUST still call finalize_shop_reply every turn; the server may auto-show one card if you omit finalize after a full match, but never rely on that. On matched=false, known attributes are still stored for card "View product" PDP links (see results[].attributes_for_card_link); include the parent in finalize_shop_reply.card_product_ids when asking for remaining options.';
	}

	/**
	 * Schema.
	 *
	 * @return array
	 */
	public function get_input_schema() {
		$resolution_item = array(
			'type'                 => 'object',
			'required'             => array( 'product_id', 'attributes' ),
			'additionalProperties' => false,
			'properties'           => array(
				'product_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Variable parent product ID.',
				),
				'attributes' => array(
					'type'                 => 'object',
					'description'          => 'Taxonomy slug (pa_*) => term slug from variation_attributes_summary.',
					'additionalProperties' => array( 'type' => 'string' ),
				),
			),
		);

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'resolutions' => array(
					'type'        => 'array',
					'description' => 'One or more variable parents to resolve (preferred batch form).',
					'items'       => $resolution_item,
					'minItems'    => 1,
					'maxItems'    => $this->get_max_batch(),
				),
				'product_id'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Legacy single-product form; use resolutions[] for multiple parents.',
				),
				'attributes'  => array(
					'type'                 => 'object',
					'description'          => 'Legacy single-product attributes (with product_id).',
					'additionalProperties' => array( 'type' => 'string' ),
				),
			),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function execute( array $input ) {
		$resolutions = $this->normalize_resolutions( $input );
		if ( empty( $resolutions ) ) {
			return array(
				'ok'        => false,
				'error'     => 'invalid_input',
				'requested' => 0,
				'returned'  => 0,
				'results'   => array(),
			);
		}

		$max = $this->get_max_batch();
		if ( count( $resolutions ) > $max ) {
			$resolutions = array_slice( $resolutions, 0, $max );
		}

		$results = array();
		$matched = 0;
		foreach ( $resolutions as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$results[] = $this->resolve_one( $row );
			if ( ! empty( $results[ count( $results ) - 1 ]['matched'] ) ) {
				++$matched;
			}
		}

		$out = array(
			'ok'        => ! empty( $results ),
			'requested' => count( $resolutions ),
			'returned'  => count( $results ),
			'matched'   => $matched,
			'results'   => $results,
		);

		// Legacy convenience: single resolution via product_id + attributes.
		if ( 1 === count( $results ) && ! empty( $input['product_id'] ) && empty( $input['resolutions'] ) ) {
			$one = $results[0];
			if ( ! empty( $one['matched'] ) && ! empty( $one['variation_id'] ) ) {
				$out['variation_id'] = (int) $one['variation_id'];
			}
			if ( isset( $one['matched'] ) ) {
				$out['matched'] = (bool) $one['matched'];
			}
		}

		return $out;
	}

	/**
	 * Max resolutions per call.
	 *
	 * @return int
	 */
	private function get_max_batch() {
		return max( 1, (int) apply_filters( 'kinedio_resolve_variation_max_batch', self::DEFAULT_MAX_BATCH ) );
	}

	/**
	 * Normalize batch or legacy single input.
	 *
	 * @param array $input Tool input.
	 * @return array<int,array<string,mixed>>
	 */
	private function normalize_resolutions( array $input ) {
		if ( ! empty( $input['resolutions'] ) && is_array( $input['resolutions'] ) ) {
			return array_values( $input['resolutions'] );
		}
		$pid = isset( $input['product_id'] ) ? absint( $input['product_id'] ) : 0;
		if ( $pid <= 0 ) {
			return array();
		}
		$attrs = isset( $input['attributes'] ) && is_array( $input['attributes'] ) ? $input['attributes'] : array();
		return array(
			array(
				'product_id' => $pid,
				'attributes' => $attrs,
			),
		);
	}

	/**
	 * Resolve one variable parent.
	 *
	 * @param array<string,mixed> $row product_id + attributes.
	 * @return array<string,mixed>
	 */
	private function resolve_one( array $row ) {
		$pid = isset( $row['product_id'] ) ? absint( $row['product_id'] ) : 0;
		if ( ! $pid ) {
			return array(
				'product_id' => 0,
				'ok'         => false,
				'error'      => 'invalid_product_id',
				'matched'    => false,
			);
		}

		$parent = wc_get_product( $pid );
		if ( ! $parent || ! $parent->is_type( 'variable' ) ) {
			return array(
				'product_id' => $pid,
				'ok'         => false,
				'error'      => 'not_variable',
				'matched'    => false,
			);
		}

		// Never resolve variations for products hidden from the storefront (defense in depth: the
		// assistant cannot surface them, so it should not be able to act on them either).
		if ( ! Kinedio_Catalog_Visibility::is_product_eligible_for_chat( $parent, $pid ) ) {
			return array(
				'product_id' => $pid,
				'ok'         => false,
				'error'      => 'not_found',
				'matched'    => false,
			);
		}

		$chosen = isset( $row['attributes'] ) && is_array( $row['attributes'] ) ? $row['attributes'] : array();
		if ( $this->context ) {
			$chosen = $this->merge_prior_variation_attributes( $pid, $chosen );
		}
		$attr_in = $this->chosen_attributes_to_wc_keys( $chosen );

		$implicit = $this->apply_implicit_single_option_attributes( $parent, $attr_in, $chosen );

		$data_store = \WC_Data_Store::load( 'product' );
		$var_id     = $data_store->find_matching_product_variation( $parent, $attr_in );

		if ( ! is_numeric( $var_id ) || (int) $var_id <= 0 ) {
			$link_map = $this->persist_variation_link_attributes_for_card( $pid, $chosen, $implicit, false );
			$fail     = array(
				'product_id'         => $pid,
				'ok'                 => true,
				'matched'            => false,
				'variation_id'       => null,
				'missing_attributes' => $this->list_missing( $parent, $attr_in ),
			);
			if ( ! empty( $implicit ) ) {
				$fail['implicit_attributes'] = $implicit;
			}
			if ( ! empty( $link_map ) ) {
				$fail['attributes_for_card_link'] = $link_map;
			}
			$this->after_resolve_variation_touch( $pid );
			return $fail;
		}

		$var_id = (int) $var_id;

		if ( $this->context ) {
			$this->context->remember_resolved_variation_id( $pid, $var_id );
			$this->persist_variation_link_attributes_for_card( $pid, $chosen, $implicit, true );
			$this->context->remember_resolved_variation_for_product( $pid, $var_id );
		}
		$this->after_resolve_variation_touch( $pid );

		$success = array(
			'product_id'   => $pid,
			'ok'           => true,
			'matched'      => true,
			'variation_id' => $var_id,
		);
		if ( ! empty( $implicit ) ) {
			$success['implicit_attributes'] = $implicit;
		}

		return $success;
	}

	/**
	 * Merge tool attributes with implicit single-option dimensions.
	 *
	 * @param array<string,string> $chosen   Raw tool attributes.
	 * @param array<string,string> $implicit Auto-filled pa_* => slug map.
	 * @return array<string,string>
	 */
	private function merge_chosen_with_implicit( array $chosen, array $implicit ) {
		$merged = $chosen;
		foreach ( $implicit as $tax => $slug ) {
			if ( ! $this->chosen_has_taxonomy_value( $chosen, $tax ) ) {
				$merged[ $tax ] = $slug;
			}
		}
		return $merged;
	}

	/**
	 * Store taxonomy => slug pairs for storefront card PDP links (full or partial selection).
	 *
	 * @param int                  $pid      Variable parent product ID.
	 * @param array<string,string> $chosen   Raw tool attributes.
	 * @param array<string,string> $implicit Auto-filled attributes.
	 * @param bool                 $replace  True replaces the map; false merges partial selections.
	 * @return array<string,string> Sanitized taxonomy => slug map stored for cards.
	 */
	private function persist_variation_link_attributes_for_card( $pid, array $chosen, array $implicit, $replace ) {
		if ( ! $this->context ) {
			return array();
		}
		$merged   = $this->merge_chosen_with_implicit( $chosen, $implicit );
		$link_map = $this->attributes_input_to_taxonomy_slug_map( $merged );
		if ( empty( $link_map ) ) {
			return array();
		}
		if ( $replace ) {
			$this->context->remember_resolved_variation_link_attributes( $pid, $link_map );
		} else {
			$this->context->merge_variation_link_attributes( $pid, $link_map );
		}
		return $link_map;
	}

	/**
	 * Merge attributes already chosen in this chat (products_context / prior resolve) into the tool input.
	 *
	 * @param int                  $pid    Variable parent product ID.
	 * @param array<string,string> $chosen Attributes from the current resolve_variation call.
	 * @return array<string,string>
	 */
	private function merge_prior_variation_attributes( $pid, array $chosen ) {
		if ( ! $this->context ) {
			return $chosen;
		}
		$prior = $this->context->get_resolved_variation_link_attributes_for_product( $pid );
		if ( empty( $prior ) ) {
			return $chosen;
		}
		foreach ( $prior as $tax => $slug ) {
			if ( $this->chosen_has_taxonomy_value( $chosen, (string) $tax ) ) {
				continue;
			}
			$chosen[ (string) $tax ] = (string) $slug;
		}
		return $chosen;
	}

	/**
	 * Whitelist the parent for cards and record resolve_variation activity this turn.
	 *
	 * @param int $pid Variable parent product ID.
	 * @return void
	 */
	private function after_resolve_variation_touch( $pid ) {
		if ( ! $this->context ) {
			return;
		}
		$this->context->note_resolve_variation_for_product( $pid );
		$this->context->merge_allowed_card_ids( array( $pid ) );
	}

	/**
	 * Fill missing variation attributes when only one purchasable option exists for that taxonomy.
	 *
	 * Does not override explicit shopper/tool values. Skipped when the filter returns false.
	 *
	 * @param WC_Product_Variable  $parent_product Variable parent.
	 * @param array<string,string> $attr_in        attribute_* map (updated in place).
	 * @param array<string,string> $chosen         Raw tool attributes (for conflict detection).
	 * @return array<string,string> pa_* taxonomy => slug auto-filled.
	 */
	private function apply_implicit_single_option_attributes( WC_Product_Variable $parent_product, array &$attr_in, array $chosen ) {
		if ( ! apply_filters( 'kinedio_resolve_variation_implicit_single_option', true, $parent_product ) ) {
			return array();
		}

		$options_by_tax = Kinedio_Variation_Dimensions::collect_options_by_taxonomy( $parent_product );
		$implicit       = array();

		foreach ( $parent_product->get_variation_attributes() as $taxonomy => $allowed_slugs ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			if ( '' === $taxonomy ) {
				continue;
			}

			$wc_key = 'attribute_' . $taxonomy;
			if ( ! empty( $attr_in[ $wc_key ] ) ) {
				continue;
			}
			if ( $this->chosen_has_taxonomy_value( $chosen, $taxonomy ) ) {
				continue;
			}

			$slugs = isset( $options_by_tax[ $taxonomy ] ) ? array_keys( $options_by_tax[ $taxonomy ] ) : array();
			if ( 1 !== count( $slugs ) ) {
				continue;
			}

			$slug = sanitize_title( (string) $slugs[0] );
			if ( '' === $slug ) {
				continue;
			}

			$attr_in[ $wc_key ]    = $slug;
			$implicit[ $taxonomy ] = $slug;
		}

		return $implicit;
	}

	/**
	 * True when the tool input already supplies a non-empty value for a taxonomy.
	 *
	 * @param array<string,string> $chosen   Raw attributes.
	 * @param string               $taxonomy pa_* taxonomy.
	 * @return bool
	 */
	private function chosen_has_taxonomy_value( array $chosen, $taxonomy ) {
		$taxonomy = sanitize_key( (string) $taxonomy );
		if ( '' === $taxonomy ) {
			return false;
		}

		$candidates = array( $taxonomy, 'attribute_' . $taxonomy );
		if ( 0 === strpos( $taxonomy, 'pa_' ) ) {
			$candidates[] = substr( $taxonomy, 3 );
		} else {
			$candidates[] = 'pa_' . $taxonomy;
		}

		foreach ( $candidates as $key ) {
			if ( ! array_key_exists( $key, $chosen ) ) {
				continue;
			}
			if ( '' !== sanitize_title( (string) $chosen[ $key ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Shopper/tool attributes → WooCommerce attribute_* keys.
	 *
	 * @param array<string,string> $chosen Raw attributes.
	 * @return array<string,string>
	 */
	private function chosen_attributes_to_wc_keys( array $chosen ) {
		$attr_in = array();
		foreach ( $chosen as $k => $v ) {
			$key = sanitize_key( (string) $k );
			$val = sanitize_title( (string) $v );
			if ( '' === $key || '' === $val ) {
				continue;
			}
			if ( 0 === strpos( $key, 'attribute_' ) ) {
				$attr_key = $key;
			} elseif ( 0 === strpos( $key, 'pa_' ) ) {
				$attr_key = 'attribute_' . $key;
			} else {
				$attr_key = 'attribute_pa_' . $key;
			}
			$attr_in[ $attr_key ] = $val;
		}
		return $attr_in;
	}

	/**
	 * Tool input → taxonomy keys (pa_*) for add_query_arg / Kinedio_Product_Card_Url.
	 *
	 * @param array $chosen Raw attributes as passed in (same names used in execute).
	 * @return array<string,string>
	 */
	private function attributes_input_to_taxonomy_slug_map( array $chosen ) {
		$out = array();
		foreach ( $chosen as $k => $v ) {
			$key = sanitize_key( (string) $k );
			$val = sanitize_title( (string) $v );
			if ( '' === $key || '' === $val ) {
				continue;
			}
			$tax = $key;
			if ( 0 === strpos( $tax, 'attribute_' ) ) {
				$tax = substr( $tax, strlen( 'attribute_' ) );
			} elseif ( 0 !== strpos( $tax, 'pa_' ) ) {
				$tax = 'pa_' . $tax;
			}
			$out[ $tax ] = $val;
		}
		return $out;
	}

	/**
	 * List of missing attributes (simplified).
	 *
	 * @param WC_Product_Variable $parent_product Parent.
	 * @param array               $chosen         Selected attribute_*.
	 * @return array
	 */
	private function list_missing( $parent_product, array $chosen ) {
		$missing = array();
		foreach ( $parent_product->get_variation_attributes() as $taxonomy => $options ) {
			$key = 'attribute_' . $taxonomy;
			if ( empty( $chosen[ $key ] ) ) {
				$missing[] = $taxonomy;
			}
		}
		return $missing;
	}
}
