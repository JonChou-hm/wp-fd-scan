<?php
/**
 * Tool: get_product_recommendations — cross-sell, upsell, related (curated + fallbacks).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Get_Product_Recommendations
 */
class Kinedio_Tool_Get_Product_Recommendations extends Kinedio_Tool_Abstract {

	/**
	 * Maximum number of model-supplied exclude_ids honoured per request (caps the post__not_in clause).
	 */
	const MAX_EXCLUDE_IDS = 50;

	/**
	 * Turn context (card whitelist).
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
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'get_product_recommendations';
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'Recommend products relative to a source product ID. type=cross_sell: complements that pair with the source; if none configured in WooCommerce, fallback matches other products sharing a product_tag in a different category (see shared_tag_slugs). type=upsell: higher-tier alternatives; if none, same category higher price. type=related: similar items; if none, same category. Use when the shopper anchors on one product — not for open-ended browsing (search_catalog). Variation IDs promote to parent. Use exact products[].name and products[].price_html. Shopper-facing framing when basis=shared_tags_different_category: simple first-person wording (e.g. other products with the same tag label from shared_tag_slugs)—never tell the shopper pairing was not configured or cite system/backend terms. When products is empty and fallback_hint is ask_clarification, ask how they plan to use the item.';
	}

	/**
	 * Input schema.
	 *
	 * @return array
	 */
	public function get_input_schema() {
		return array(
			'type'                 => 'object',
			'required'             => array( 'product_id', 'type' ),
			'additionalProperties' => false,
			'properties'           => array(
				'product_id'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Source product ID (parent or variation; variations use the parent).',
				),
				'type'        => array(
					'type'        => 'string',
					'enum'        => array( 'cross_sell', 'upsell', 'related' ),
					'description' => 'cross_sell=complement; upsell=higher-tier; related=same kind.',
				),
				'limit'       => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 12,
					'description' => 'Max products (optional). Capped by store search limit setting.',
				),
				'exclude_ids' => array(
					'type'        => 'array',
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'description' => 'Product IDs already shown this turn; omit from results.',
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
		$input_id = isset( $input['product_id'] ) ? absint( $input['product_id'] ) : 0;
		if ( $input_id <= 0 ) {
			return array(
				'ok'    => false,
				'error' => 'invalid_product_id',
			);
		}

		$type = isset( $input['type'] ) ? sanitize_key( (string) $input['type'] ) : '';
		if ( ! in_array( $type, array( 'cross_sell', 'upsell', 'related' ), true ) ) {
			return array(
				'ok'    => false,
				'error' => 'invalid_type',
			);
		}

		$resolved = $this->resolve_source_product( $input_id );
		if ( empty( $resolved['product'] ) ) {
			return array(
				'ok'    => false,
				'error' => 'not_found',
			);
		}

		/**
		 * Resolved source product.
		 *
		 * @var WC_Product $source
		 */
		$source    = $resolved['product'];
		$source_id = (int) $resolved['parent_id'];
		$cap       = Kinedio_Catalog_Config::get_search_limit();
		$limit     = isset( $input['limit'] ) ? max( 1, min( $cap, (int) $input['limit'] ) ) : Kinedio_Catalog_Config::get_cards_max();
		$exclude   = $this->parse_exclude_ids( $input, $source_id );

		$chain = array();
		$fetch = array();

		switch ( $type ) {
			case 'cross_sell':
				$fetch = $this->fetch_cross_sell_chain( $source, $limit, $exclude, $chain );
				break;
			case 'upsell':
				$fetch = $this->fetch_upsell_chain( $source, $limit, $exclude, $chain );
				break;
			case 'related':
				$fetch = $this->fetch_related_chain( $source, $source_id, $limit, $exclude, $chain );
				break;
		}

		$product_rows = $this->map_product_ids( $fetch['ids'], $limit );
		// Never recommend products that are hidden from the storefront: the merchant excluded them
		// from catalog and search, so the assistant must not describe or card them.
		$product_rows = array_values(
			array_filter(
				$product_rows,
				static function ( $row ) {
					$pid = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
					return $pid > 0 && Kinedio_Catalog_Visibility::is_product_eligible_for_chat( wc_get_product( $pid ), $pid );
				}
			)
		);
		$ids          = array();
		foreach ( $product_rows as $row ) {
			if ( ! empty( $row['id'] ) ) {
				$ids[] = (int) $row['id'];
			}
		}

		if ( $this->context ) {
			if ( ! empty( $ids ) ) {
				$this->context->merge_allowed_card_ids( $ids );
			}
			$source_row = $this->map_product( $source );
			if ( $source_row ) {
				$this->context->remember_product_row( $source_row );
			}
			$this->context->remember_product_rows( $product_rows );
		}

		$out = array(
			'ok'                  => true,
			'type_requested'      => $type,
			'source'              => $fetch['source'],
			'basis'               => $fetch['basis'],
			'source_product_id'   => $source_id,
			'products'            => $product_rows,
			'returned'            => count( $product_rows ),
			'fallback_chain_used' => $chain,
			'fallback_hint'       => $fetch['fallback_hint'],
			'storefront_cards'    => $this->build_storefront_cards_hint( $product_rows ),
		);

		if ( ! empty( $resolved['promoted_from_variation'] ) ) {
			$out['source_product_id_input'] = $input_id;
		}

		if ( ! empty( $fetch['shared_tag_slugs'] ) ) {
			$out['shared_tag_slugs'] = $fetch['shared_tag_slugs'];
		}

		if ( $this->context ) {
			if (
				! empty( $fetch['fallback_hint'] )
				&& 'ask_clarification' === $fetch['fallback_hint']
				&& is_array( $this->context->last_search_catalog )
				&& ! empty( $this->context->last_search_catalog['products'] )
			) {
				$this->context->mark_suppress_search_catalog_card_fallback();
			}
			$this->context->last_product_recommendations = $out;
		}

		return $out;
	}

	/**
	 * Resolve source product; promote variations to parent.
	 *
	 * @param int $product_id Input ID.
	 * @return array{product:?WC_Product,parent_id:int,promoted_from_variation:bool}
	 */
	private function resolve_source_product( $product_id ) {
		$p = wc_get_product( $product_id );
		if ( ! $p ) {
			return array(
				'product'                 => null,
				'parent_id'               => 0,
				'promoted_from_variation' => false,
			);
		}

		$promoted = false;
		$parent   = $product_id;

		if ( $p->is_type( 'variation' ) ) {
			$parent_id = (int) $p->get_parent_id();
			if ( $parent_id <= 0 ) {
				return array(
					'product'                 => null,
					'parent_id'               => 0,
					'promoted_from_variation' => false,
				);
			}
			$parent   = $parent_id;
			$p        = wc_get_product( $parent_id );
			$promoted = true;
		}

		if ( ! $p || 'publish' !== get_post_status( $parent ) ) {
			return array(
				'product'                 => null,
				'parent_id'               => 0,
				'promoted_from_variation' => $promoted,
			);
		}

		return array(
			'product'                 => $p,
			'parent_id'               => $parent,
			'promoted_from_variation' => $promoted,
		);
	}

	/**
	 * Parse excluded product IDs from tool input.
	 *
	 * @param array $input       Tool input.
	 * @param int   $source_id   Resolved parent ID.
	 * @return array<int,bool>
	 */
	private function parse_exclude_ids( array $input, $source_id ) {
		$exclude = array( $source_id => true );
		if ( ! empty( $input['exclude_ids'] ) && is_array( $input['exclude_ids'] ) ) {
			// Hard cap the exclusion list so the post__not_in clause stays small regardless of the model's input.
			foreach ( array_slice( $input['exclude_ids'], 0, self::MAX_EXCLUDE_IDS ) as $eid ) {
				$eid = absint( $eid );
				if ( $eid > 0 ) {
					$exclude[ $eid ] = true;
				}
			}
		}
		return $exclude;
	}

	/**
	 * Cross-sell: curated → shared tags (different category) → empty.
	 *
	 * @param WC_Product      $source  Parent product.
	 * @param int             $limit   Max rows.
	 * @param array<int,bool> $exclude Excluded IDs.
	 * @param array           $chain   Chain log (by ref).
	 * @return array{ids:int[],source:string,basis:string,fallback_hint:?string,shared_tag_slugs?:string[]}
	 */
	private function fetch_cross_sell_chain( WC_Product $source, $limit, array $exclude, array &$chain ) {
		$curated = array_map( 'absint', (array) $source->get_cross_sell_ids() );
		$curated = $this->filter_candidate_ids( $curated, $exclude, $limit );
		if ( ! empty( $curated ) ) {
			$chain[] = 'curated';
			return array(
				'ids'           => $curated,
				'source'        => 'curated',
				'basis'         => 'wc_cross_sell_ids',
				'fallback_hint' => null,
			);
		}
		$chain[] = 'curated_empty';

		$synthetic = $this->query_shared_tags_different_category( (int) $source->get_id(), $limit, $exclude );
		if ( ! empty( $synthetic['ids'] ) ) {
			$chain[] = 'synthetic_shared_tags';
			$out     = array(
				'ids'           => $synthetic['ids'],
				'source'        => 'synthetic',
				'basis'         => 'shared_tags_different_category',
				'fallback_hint' => null,
			);
			if ( ! empty( $synthetic['tag_slugs'] ) ) {
				$out['shared_tag_slugs'] = $synthetic['tag_slugs'];
			}
			return $out;
		}
		$chain[] = 'synthetic_empty';

		return array(
			'ids'           => array(),
			'source'        => 'curated',
			'basis'         => 'wc_cross_sell_ids',
			'fallback_hint' => 'ask_clarification',
		);
	}

	/**
	 * Upsell: curated → same category higher price → empty.
	 *
	 * @param WC_Product      $source  Parent product.
	 * @param int             $limit   Max rows.
	 * @param array<int,bool> $exclude Excluded IDs.
	 * @param array           $chain   Chain log (by ref).
	 * @return array{ids:int[],source:string,basis:string,fallback_hint:?string}
	 */
	private function fetch_upsell_chain( WC_Product $source, $limit, array $exclude, array &$chain ) {
		$curated = array_map( 'absint', (array) $source->get_upsell_ids() );
		$curated = $this->filter_candidate_ids( $curated, $exclude, $limit );
		if ( ! empty( $curated ) ) {
			$chain[] = 'curated';
			return array(
				'ids'           => $curated,
				'source'        => 'curated',
				'basis'         => 'wc_upsell_ids',
				'fallback_hint' => null,
			);
		}
		$chain[] = 'curated_empty';

		$synthetic = $this->query_same_category_higher_price( $source, $limit, $exclude );
		if ( ! empty( $synthetic ) ) {
			$chain[] = 'synthetic_higher_price';
			return array(
				'ids'           => $synthetic,
				'source'        => 'synthetic',
				'basis'         => 'same_category_higher_price',
				'fallback_hint' => null,
			);
		}
		$chain[] = 'synthetic_empty';

		return array(
			'ids'           => array(),
			'source'        => 'curated',
			'basis'         => 'wc_upsell_ids',
			'fallback_hint' => 'ask_clarification',
		);
	}

	/**
	 * Related: wc_get_related_products → same category → empty.
	 *
	 * @param WC_Product      $source    Parent product.
	 * @param int             $source_id Parent ID.
	 * @param int             $limit     Max rows.
	 * @param array<int,bool> $exclude  Excluded IDs.
	 * @param array           $chain     Chain log (by ref).
	 * @return array{ids:int[],source:string,basis:string,fallback_hint:?string}
	 */
	private function fetch_related_chain( WC_Product $source, $source_id, $limit, array $exclude, array &$chain ) {
		$exclude_list = array_keys( $exclude );
		if ( function_exists( 'wc_get_related_products' ) ) {
			$related = wc_get_related_products( $source_id, $limit + count( $exclude_list ), $exclude_list );
			$related = $this->filter_candidate_ids( array_map( 'absint', (array) $related ), $exclude, $limit );
			if ( ! empty( $related ) ) {
				$chain[] = 'algorithmic';
				return array(
					'ids'           => $related,
					'source'        => 'algorithmic',
					'basis'         => 'wc_get_related_products',
					'fallback_hint' => null,
				);
			}
		}
		$chain[] = 'algorithmic_empty';

		$synthetic = $this->query_same_category( (int) $source->get_id(), $limit, $exclude );
		if ( ! empty( $synthetic ) ) {
			$chain[] = 'synthetic_same_category';
			return array(
				'ids'           => $synthetic,
				'source'        => 'synthetic',
				'basis'         => 'same_product_cat',
				'fallback_hint' => null,
			);
		}
		$chain[] = 'synthetic_empty';

		return array(
			'ids'           => array(),
			'source'        => 'algorithmic',
			'basis'         => 'wc_get_related_products',
			'fallback_hint' => 'ask_clarification',
		);
	}

	/**
	 * Shared product_tag, excluding any product_cat assigned to the source.
	 *
	 * @param int             $source_id Source parent ID.
	 * @param int             $limit     Max IDs.
	 * @param array<int,bool> $exclude  Excluded IDs.
	 * @return array{ids:int[],tag_slugs:string[]}
	 */
	private function query_shared_tags_different_category( $source_id, $limit, array $exclude ) {
		$tag_terms = wp_get_post_terms( $source_id, 'product_tag', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $tag_terms ) || empty( $tag_terms ) ) {
			return array(
				'ids'       => array(),
				'tag_slugs' => array(),
			);
		}

		$cat_terms = wp_get_post_terms( $source_id, 'product_cat', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $cat_terms ) ) {
			$cat_terms = array();
		}

		$tag_slugs = array();
		foreach ( $tag_terms as $tid ) {
			$term = get_term( (int) $tid, 'product_tag' );
			if ( $term && ! is_wp_error( $term ) && ! empty( $term->slug ) ) {
				$tag_slugs[] = (string) $term->slug;
			}
		}
		$tag_slugs = array_values( array_unique( array_filter( $tag_slugs ) ) );
		if ( empty( $tag_slugs ) ) {
			return array(
				'ids'       => array(),
				'tag_slugs' => array(),
			);
		}

		$tax_query = array(
			'relation' => 'AND',
			array(
				'taxonomy' => 'product_tag',
				'field'    => 'term_id',
				'terms'    => array_map( 'absint', $tag_terms ),
				'operator' => 'IN',
			),
		);
		if ( ! empty( $cat_terms ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => array_map( 'absint', $cat_terms ),
				'operator' => 'NOT IN',
			);
		}

		$ids = $this->run_product_query(
			array(
				'posts_per_page' => $limit + count( $exclude ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Recommendations must filter by product taxonomy (category/tag); this is core plugin functionality, not an avoidable query.
				'tax_query'      => $tax_query,
			),
			$exclude,
			$limit,
			array( 'orderby_popularity' => 'desc' )
		);

		return array(
			'ids'       => $ids,
			'tag_slugs' => $tag_slugs,
		);
	}

	/**
	 * Same product_cat, price strictly above source.
	 *
	 * @param WC_Product      $source  Parent product.
	 * @param int             $limit   Max IDs.
	 * @param array<int,bool> $exclude Excluded IDs.
	 * @return int[]
	 */
	private function query_same_category_higher_price( WC_Product $source, $limit, array $exclude ) {
		$source_id = (int) $source->get_id();
		$cat_terms = wp_get_post_terms( $source_id, 'product_cat', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $cat_terms ) || empty( $cat_terms ) ) {
			return array();
		}

		$min_price = $this->get_product_price_for_compare( $source );
		if ( $min_price <= 0 ) {
			return array();
		}

		$args = array(
			'posts_per_page' => $limit + count( $exclude ),
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Recommendations must filter by product category; this is core plugin functionality, not an avoidable query.
			'tax_query'      => array(
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => array_map( 'absint', $cat_terms ),
					'operator' => 'IN',
				),
			),
		);

		$price_query = new Kinedio_Catalog_Price_Query();
		$q           = $price_query->run(
			$args,
			array(
				'min'           => $min_price,
				'min_exclusive' => true,
				'orderby_price' => 'asc',
			)
		);

		if ( empty( $q->posts ) ) {
			return array();
		}

		return $this->filter_candidate_ids( array_map( 'absint', $q->posts ), $exclude, $limit );
	}

	/**
	 * Same product_cat (popularity order).
	 *
	 * @param int             $source_id Source parent ID.
	 * @param int             $limit     Max IDs.
	 * @param array<int,bool> $exclude  Excluded IDs.
	 * @return int[]
	 */
	private function query_same_category( $source_id, $limit, array $exclude ) {
		$cat_terms = wp_get_post_terms( $source_id, 'product_cat', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $cat_terms ) || empty( $cat_terms ) ) {
			return array();
		}

		return $this->run_product_query(
			array(
				'posts_per_page' => $limit + count( $exclude ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Recommendations must filter by product category; this is core plugin functionality, not an avoidable query.
				'tax_query'      => array(
					array(
						'taxonomy' => 'product_cat',
						'field'    => 'term_id',
						'terms'    => array_map( 'absint', $cat_terms ),
						'operator' => 'IN',
					),
				),
			),
			$exclude,
			$limit,
			array( 'orderby_popularity' => 'desc' )
		);
	}

	/**
	 * Run a product query with optional lookup bounds.
	 *
	 * @param array               $args    WP_Query args (post_type/status merged here).
	 * @param array<int,bool>     $exclude Excluded IDs.
	 * @param int                 $limit   Max returned IDs.
	 * @param array<string,mixed> $lookup_bounds Optional wc_product_meta_lookup bounds/order.
	 * @return int[]
	 */
	private function run_product_query( array $args, array $exclude, $limit, array $lookup_bounds = array() ) {
		$args['post_type']     = 'product';
		$args['post_status']   = 'publish';
		$args['fields']        = 'ids';
		$args['no_found_rows'] = true;
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Excludes the source product plus already-shown IDs; the list is hard-capped at self::MAX_EXCLUDE_IDS in parse_exclude_ids(), so the post__not_in clause stays small.
		$args['post__not_in'] = array_keys( $exclude );

		if ( ! empty( $lookup_bounds ) ) {
			$price_query = new Kinedio_Catalog_Price_Query();
			$q           = $price_query->run( $args, $lookup_bounds );
		} else {
			$q = new WP_Query( $args );
		}
		if ( empty( $q->posts ) ) {
			return array();
		}

		return $this->filter_candidate_ids( array_map( 'absint', $q->posts ), $exclude, $limit );
	}

	/**
	 * Filter candidate product IDs against exclusions and limit.
	 *
	 * @param int[]           $ids     Candidate IDs (order preserved).
	 * @param array<int,bool> $exclude Excluded IDs.
	 * @param int             $limit   Max count.
	 * @return int[]
	 */
	private function filter_candidate_ids( array $ids, array $exclude, $limit ) {
		$out = array();
		foreach ( $ids as $id ) {
			$id = absint( $id );
			if ( $id <= 0 || ! empty( $exclude[ $id ] ) ) {
				continue;
			}
			if ( 'publish' !== get_post_status( $id ) ) {
				continue;
			}
			$out[] = $id;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Map product IDs to compact recommendation rows.
	 *
	 * @param int[] $ids   Product IDs in order.
	 * @param int   $limit Max mapped rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function map_product_ids( array $ids, $limit ) {
		$slice = array();
		foreach ( $ids as $id ) {
			if ( count( $slice ) >= $limit ) {
				break;
			}
			$id = absint( $id );
			if ( $id > 0 ) {
				$slice[] = $id;
			}
		}

		Kinedio_Catalog_Product_Prime::prime_by_ids( $slice );

		$rows = array();
		foreach ( $slice as $id ) {
			$p   = wc_get_product( $id );
			$row = $this->map_product( $p );
			if ( $row ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Map a WooCommerce product to a recommendation row.
	 *
	 * @param WC_Product|null $p Product.
	 * @return array<string,mixed>|null
	 */
	private function map_product( $p ) {
		if ( ! is_a( $p, 'WC_Product' ) ) {
			return null;
		}
		$pid = (int) $p->get_id();
		if ( ! Kinedio_Catalog_Visibility::is_product_eligible_for_chat( $p, $pid ) ) {
			return null;
		}
		$type = $p->get_type();

		$row = array(
			'id'         => $pid,
			'name'       => $p->get_name(),
			'type'       => $type,
			'price_html' => Kinedio_Payload_Builder::clean_price_html( $p->get_price_html() ),
			'url'        => Kinedio_I18n::provider()->get_product_permalink( $pid ),
		);

		if ( Kinedio_Catalog_Config::expose_stock_in_tool_payloads() ) {
			$row['in_stock'] = $p->is_in_stock();
		}

		if ( 'variable' === $type ) {
			$row['variation_dimensions'] = Kinedio_Variation_Dimensions::compact_summary( $p );
		}

		return $row;
	}

	/**
	 * Return the comparable price for a product (min variation price when variable).
	 *
	 * @param WC_Product $product Product.
	 * @return float
	 */
	private function get_product_price_for_compare( WC_Product $product ) {
		if ( $product->is_type( 'variable' ) ) {
			return (float) $product->get_variation_price( 'min', true );
		}
		return (float) $product->get_price();
	}

	/**
	 * Build storefront card hint metadata for mapped product rows.
	 *
	 * @param array<int,array<string,mixed>> $product_rows Mapped rows.
	 * @return array<string,mixed>
	 */
	private function build_storefront_cards_hint( array $product_rows ) {
		$max   = Kinedio_Catalog_Config::get_cards_max();
		$slice = array_slice( $product_rows, 0, $max );
		$ids   = array();
		$names = array();
		foreach ( $slice as $row ) {
			if ( empty( $row['id'] ) ) {
				continue;
			}
			$ids[]   = (int) $row['id'];
			$names[] = (string) $row['name'];
		}
		return array(
			'count'         => count( $ids ),
			'product_ids'   => $ids,
			'product_names' => $names,
			'note'          => 'The UI shows cards for these products (first rows in products[], same order). Mention only these names when referring to card previews; use exact products[].name for all others.',
		);
	}
}
