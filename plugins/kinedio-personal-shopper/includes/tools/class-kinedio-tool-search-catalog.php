<?php
/**
 * Tool: search_catalog — product search (simplified v1, WP_Query).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Search_Catalog
 */
class Kinedio_Tool_Search_Catalog extends Kinedio_Tool_Abstract {

	/**
	 * Turn context.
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
		return 'search_catalog';
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'Search published products. Prefer category_slugs, tag_slugs and attribute filters from the taxonomy snapshot. Use query for exact free-text search over titles/descriptions; when the shopper uses varied morphology or synonyms, also pass search_term_groups (one inner array per concept with OR variants in the shopper language) — the server tries query first, then OR-matches all group terms automatically if query returns zero (one tool call, no separate retries). Result page size is capped by store settings (see returned vs total_found). If total_found > returned, more products exist: call again with the SAME filters and cursor set to next_cursor from the previous result. Each result includes search_mode, listing_mode, framing_required, and when applicable failed_query + filter_scope — read these before finalize_shop_reply (especially when listing_mode=category_browse_fallback). The shop displays cards for the FIRST products in the returned `products` array (order preserved); assistant replies must use exact products[].name from this result only — never invent product names.';
	}

	/**
	 * Input schema.
	 *
	 * @return array
	 */
	public function get_input_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'query'              => array(
					'type'        => 'string',
					'description' => 'Primary free-text keyword for exact substring search and shopper-facing framing.',
				),
				'search_term_groups' => array(
					'type'        => 'array',
					'description' => 'Optional. One inner array per search concept. List morphological variants and obvious synonyms in the shopper language. Used automatically when query returns zero matches: all terms are OR-matched in titles/descriptions (structured filters stay AND). Copy verbatim when paginating.',
					'items'       => array(
						'type'     => 'array',
						'minItems' => 1,
						'items'    => array(
							'type'      => 'string',
							'minLength' => 2,
						),
					),
				),
				'category_slugs'     => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'tag_slugs'          => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'attributes'         => array(
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'description'          => 'Taxonomy slug to term slugs: global attributes (pa_*) and any custom product taxonomy from the STORE TAXONOMY SNAPSHOT (e.g. author).',
				),
				'price_min'          => array( 'type' => 'number' ),
				'price_max'          => array( 'type' => 'number' ),
				'on_sale'            => array( 'type' => 'boolean' ),
				'sort'               => array(
					'type' => 'string',
					'enum' => array( 'relevance', 'price_asc', 'price_desc', 'date', 'popularity' ),
				),
				'limit'              => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 12,
					'description' => 'Page size (optional). Capped by store admin setting (max 12).',
				),
				'cursor'             => array(
					'type'        => 'string',
					'description' => 'Pagination: offset as string (e.g. "3"). Use next_cursor from the previous search_catalog result with the same filters.',
				),
			),
		);
	}

	/**
	 * Execute the search.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function execute( array $input ) {
		if ( $this->context ) {
			$this->context->last_catalog_search_input = $input;
		}

		$cap    = Kinedio_Catalog_Config::get_search_limit();
		$limit  = isset( $input['limit'] ) ? max( 1, min( $cap, (int) $input['limit'] ) ) : $cap;
		$offset = 0;
		if ( ! empty( $input['cursor'] ) && is_numeric( $input['cursor'] ) ) {
			$offset = max( 0, (int) $input['cursor'] );
		}

		$query_text = Kinedio_Catalog_Listing_Metadata::normalized_query( $input );
		$term_data  = Kinedio_Catalog_Search_Term_Groups::normalize_from_input( $input );
		$flat_terms = $term_data['flat_terms'];

		$args         = $this->build_base_query_args( $input, $query_text, $flat_terms );
		$price_bounds = $this->build_price_bounds( $input );
		$this->apply_sort_to_args( $args, $price_bounds, $input, $query_text, $flat_terms );

		$echo_in          = $input;
		$echo_in['limit'] = $limit;
		unset( $echo_in['cursor'] );
		ksort( $echo_in );
		$filters_json = wp_json_encode( $echo_in, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		$price_query = new Kinedio_Catalog_Price_Query();
		$search_run  = $this->run_text_search(
			$price_query,
			$args,
			$price_bounds,
			$limit,
			$offset,
			$query_text,
			$flat_terms,
			is_string( $filters_json ) ? $filters_json : ''
		);

		$page             = $search_run['page'];
		$active_args      = $search_run['active_args'];
		$text_search_mode = $search_run['text_search_mode'];
		$count_callback   = $search_run['count_callback'];

		$product_rows = array();
		$ids          = array();

		Kinedio_Catalog_Product_Prime::prime_by_ids( $page['ids'] );

		foreach ( $page['ids'] as $pid ) {
			$p = wc_get_product( $pid );
			if ( ! $p ) {
				continue;
			}
			$row = $this->map_product( $p );
			if ( $row ) {
				$product_rows[] = $row;
				$ids[]          = (int) $p->get_id();
			}
		}

		$returned    = count( $product_rows );
		$has_more    = ! empty( $page['has_more'] ) && $returned > 0;
		$total_found = Kinedio_Catalog_Query_Pagination::resolve_total_found(
			$offset,
			$returned,
			$has_more,
			is_string( $filters_json ) ? $filters_json : '',
			$this->context,
			$count_callback
		);

		$next = null;
		if ( $has_more ) {
			$next = (string) ( $offset + $returned );
		}

		$out = array(
			'ok'               => true,
			'products'         => $product_rows,
			'next_cursor'      => $next,
			'returned'         => $returned,
			'total_found'      => $total_found,
			'search_mode'      => $text_search_mode,
			'storefront_cards' => $this->build_storefront_cards_hint( $product_rows ),
		);

		if ( ! empty( $term_data['groups'] ) ) {
			$out['search_term_groups'] = $term_data['groups'];
		}

		$listing_meta = Kinedio_Catalog_Listing_Metadata::build_for_search_result(
			$input,
			$returned,
			$total_found,
			$this->context,
			$text_search_mode
		);
		$out          = array_merge( $out, $listing_meta );

		if ( $this->context ) {
			$this->context->last_search_catalog = $out;
			$this->context->merge_allowed_card_ids_for_search( $ids, $filters_json );

			$this->context->set_last_catalog_snapshot(
				array(
					'returned'         => $returned,
					'total_found'      => $total_found,
					'limit'            => (int) $limit,
					'has_more'         => $has_more,
					'next_cursor'      => null !== $next ? (string) $next : '',
					'filters_json'     => $filters_json,
					'text_search_mode' => $text_search_mode,
				)
			);
			$this->context->remember_product_rows( $product_rows );
		}

		return $out;
	}

	/**
	 * Run exact query search, then optional OR term-group fallback (single tool execution).
	 *
	 * @param Kinedio_Catalog_Price_Query $price_query   Price query runner.
	 * @param array<string,mixed>         $args          Base WP_Query args.
	 * @param array<string,mixed>         $bounds        Price bounds.
	 * @param int                         $limit         Page size.
	 * @param int                         $offset        Offset.
	 * @param string                      $query_text    Exact query string.
	 * @param array<int,string>           $flat_terms    Flattened OR terms.
	 * @param string                      $filters_json  Canonical filters signature.
	 * @return array{page:array{ids:int[],has_more:bool},active_args:array<string,mixed>,text_search_mode:string,count_callback:callable}
	 */
	private function run_text_search( Kinedio_Catalog_Price_Query $price_query, array $args, array $bounds, $limit, $offset, $query_text, array $flat_terms, $filters_json ) {
		$page             = array(
			'ids'      => array(),
			'has_more' => false,
		);
		$active_args      = $args;
		$text_search_mode = 'none';
		$count_callback   = static function () use ( $price_query, $args, $bounds ) {
			return $price_query->count_matching( $args, $bounds );
		};

		$skip_exact = false;
		if ( $offset > 0 && $this->context instanceof Kinedio_Agent_Context && ! empty( $flat_terms ) ) {
			$cached_mode = $this->context->get_catalog_text_search_mode_for_filters( $filters_json );
			if ( 'term_groups' === $cached_mode ) {
				$skip_exact = true;
			}
		}

		if ( ! $skip_exact && '' !== $query_text ) {
			$exact_args      = $args;
			$exact_args['s'] = $query_text;
			$page            = Kinedio_Catalog_Query_Pagination::fetch_page( $price_query, $exact_args, $bounds, $limit, $offset );
			if ( ! empty( $page['ids'] ) ) {
				$active_args      = $exact_args;
				$text_search_mode = 'exact';
				$count_callback   = static function () use ( $price_query, $exact_args, $bounds ) {
					return $price_query->count_matching( $exact_args, $bounds );
				};
			}
		}

		if ( empty( $page['ids'] ) && ! empty( $flat_terms ) ) {
			$expanded_args = Kinedio_Catalog_Search_Term_Groups::with_or_terms( $args, $flat_terms );
			$page          = Kinedio_Catalog_Search_Term_Groups::fetch_page( $price_query, $args, $bounds, $limit, $offset, $flat_terms );
			$active_args   = $expanded_args;
			if ( ! empty( $page['ids'] ) || $offset > 0 ) {
				$text_search_mode = 'term_groups';
			} elseif ( '' !== $query_text ) {
				$text_search_mode = 'term_groups';
			}
			$count_callback = static function () use ( $price_query, $expanded_args, $bounds, $flat_terms ) {
				return Kinedio_Catalog_Search_Term_Groups::count_matching( $price_query, $expanded_args, $bounds, $flat_terms );
			};
		}

		if ( 'none' === $text_search_mode && '' === $query_text && empty( $flat_terms ) ) {
			$page           = Kinedio_Catalog_Query_Pagination::fetch_page( $price_query, $args, $bounds, $limit, $offset );
			$active_args    = $args;
			$count_callback = static function () use ( $price_query, $args, $bounds ) {
				return $price_query->count_matching( $args, $bounds );
			};
		} elseif ( 'none' === $text_search_mode && '' !== $query_text && empty( $page['ids'] ) ) {
			$text_search_mode = 'exact';
		}

		return array(
			'page'             => $page,
			'active_args'      => $active_args,
			'text_search_mode' => $text_search_mode,
			'count_callback'   => $count_callback,
		);
	}

	/**
	 * Build shared WP_Query args (tax, visibility, post type).
	 *
	 * @param array<string,mixed> $input      Tool input.
	 * @param string              $query_text Normalized query.
	 * @param array<int,string>   $flat_terms Flattened OR terms.
	 * @return array<string,mixed>
	 */
	private function build_base_query_args( array $input, $query_text, array $flat_terms ) {
		$args = array(
			'post_type'   => 'product',
			'post_status' => 'publish',
			'fields'      => 'ids',
		);

		$tax_query = array( 'relation' => 'AND' );

		if ( ! empty( $input['category_slugs'] ) && is_array( $input['category_slugs'] )
			&& ( ! class_exists( 'Kinedio_Catalog_Visibility' ) || Kinedio_Catalog_Visibility::is_taxonomy_allowed( 'product_cat' ) ) ) {
			$slugs = array_map( 'sanitize_title', $input['category_slugs'] );
			$slugs = array_filter( $slugs );
			if ( ! empty( $slugs ) ) {
				$tax_query[] = array(
					'taxonomy' => 'product_cat',
					'field'    => 'slug',
					'terms'    => $slugs,
				);
			}
		}

		if ( ! empty( $input['tag_slugs'] ) && is_array( $input['tag_slugs'] )
			&& ( ! class_exists( 'Kinedio_Catalog_Visibility' ) || Kinedio_Catalog_Visibility::is_taxonomy_allowed( 'product_tag' ) ) ) {
			$slugs = array_map( 'sanitize_title', $input['tag_slugs'] );
			$slugs = array_filter( $slugs );
			if ( ! empty( $slugs ) ) {
				$tax_query[] = array(
					'taxonomy' => 'product_tag',
					'field'    => 'slug',
					'terms'    => $slugs,
				);
			}
		}

		if ( ! empty( $input['attributes'] ) && is_array( $input['attributes'] ) ) {
			foreach ( $input['attributes'] as $tax => $terms ) {
				$tax = sanitize_key( $tax );
				if ( ! is_array( $terms ) ) {
					continue;
				}
				if ( class_exists( 'Kinedio_Catalog_Visibility' ) ) {
					if ( ! Kinedio_Catalog_Visibility::is_taxonomy_allowed( $tax ) ) {
						continue;
					}
				} elseif ( ! taxonomy_exists( $tax ) || ! is_object_in_taxonomy( 'product', $tax ) ) {
					continue;
				}
				$term_slugs = array_map( 'sanitize_title', $terms );
				$term_slugs = array_values( array_filter( $term_slugs ) );
				if ( empty( $term_slugs ) ) {
					continue;
				}
				$tax_query[] = array(
					'taxonomy' => $tax,
					'field'    => 'slug',
					'terms'    => $term_slugs,
					'operator' => 'IN',
				);
			}
		}

		$has_text_search         = '' !== $query_text || ! empty( $flat_terms );
		$visibility_exclude_term = $has_text_search ? 'exclude-from-search' : 'exclude-from-catalog';
		$tax_query[]             = array(
			'taxonomy' => 'product_visibility',
			'field'    => 'name',
			'terms'    => array( $visibility_exclude_term ),
			'operator' => 'NOT IN',
		);

		if ( count( $tax_query ) > 1 ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Catalog search must filter by product category/attribute/visibility taxonomy; this is core plugin functionality, not an avoidable query.
			$args['tax_query'] = $tax_query;
		}

		return $args;
	}

	/**
	 * Build normalized min/max price bounds for catalog queries.
	 *
	 * @param array<string,mixed> $input      Tool input.
	 * @return array<string,mixed>
	 */
	private function build_price_bounds( array $input ) {
		$pmin             = isset( $input['price_min'] ) ? (float) $input['price_min'] : null;
		$pmax             = isset( $input['price_max'] ) ? (float) $input['price_max'] : null;
		$price_min_active = null !== $pmin && $pmin > 0;
		$price_max_active = null !== $pmax && $pmax > 0;

		$price_bounds = array();
		if ( $price_min_active ) {
			$price_bounds['min'] = $pmin;
		}
		if ( $price_max_active ) {
			$price_bounds['max'] = $pmax;
		}
		if ( ! empty( $input['on_sale'] ) ) {
			$price_bounds['on_sale'] = true;
		}
		return $price_bounds;
	}

	/**
	 * Apply sort order to query args.
	 *
	 * @param array<string,mixed> $args         WP_Query args (by reference).
	 * @param array<string,mixed> $price_bounds Price bounds (by reference).
	 * @param array<string,mixed> $input        Tool input.
	 * @param string              $query_text   Normalized query.
	 * @param array<int,string>   $flat_terms   Flattened OR terms.
	 * @return void
	 */
	private function apply_sort_to_args( array &$args, array &$price_bounds, array $input, $query_text, array $flat_terms ) {
		$sort = isset( $input['sort'] ) ? (string) $input['sort'] : 'relevance';
		switch ( $sort ) {
			case 'price_asc':
				$price_bounds['orderby_price'] = 'asc';
				break;
			case 'price_desc':
				$price_bounds['orderby_price'] = 'desc';
				break;
			case 'date':
				$args['orderby'] = 'date';
				$args['order']   = 'DESC';
				break;
			case 'popularity':
				$price_bounds['orderby_popularity'] = 'desc';
				break;
			default:
				if ( '' !== $query_text ) {
					$args['orderby'] = 'relevance';
				} elseif ( ! empty( $flat_terms ) ) {
					$args['orderby'] = array(
						'menu_order' => 'ASC',
						'title'      => 'ASC',
						'ID'         => 'ASC',
					);
				} else {
					$args['orderby'] = array(
						'menu_order' => 'ASC',
						'title'      => 'ASC',
						'ID'         => 'ASC',
					);
				}
				break;
		}
	}

	/**
	 * Align the assistant text with the cards: first N products as in Kinedio_Payload_Builder.
	 *
	 * @param array $product_rows Already-mapped rows.
	 * @return array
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
			'note'          => 'The UI shows cards for these products (first rows in products[], same order). Mention only these names when referring to card previews; describe other rows separately using their exact products[].name.',
		);
	}

	/**
	 * Map a product for the tool result.
	 *
	 * @param WC_Product $p Product.
	 * @return array|null
	 */
	private function map_product( $p ) {
		if ( ! is_a( $p, 'WC_Product' ) ) {
			return null;
		}
		$pid = (int) $p->get_id();
		if ( ! Kinedio_Catalog_Visibility::is_product_eligible_for_chat( $p, $pid ) ) {
			return null;
		}
		$url   = Kinedio_I18n::provider()->get_product_permalink( $pid );
		$type  = $p->get_type();
		$price = Kinedio_Payload_Builder::clean_price_html( $p->get_price_html() );

		$row = array(
			'id'         => $pid,
			'name'       => $p->get_name(),
			'type'       => $type,
			'price_html' => $price,
			'url'        => $url,
		);

		if ( Kinedio_Catalog_Config::expose_stock_in_tool_payloads() ) {
			$row['in_stock'] = $p->is_in_stock();
		}

		if ( 'variable' === $type ) {
			$row['variation_dimensions'] = Kinedio_Variation_Dimensions::compact_summary( $p );
		}

		return $row;
	}
}
