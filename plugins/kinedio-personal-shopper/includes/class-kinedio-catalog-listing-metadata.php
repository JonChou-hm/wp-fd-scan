<?php
/**
 * Language-agnostic listing metadata for search_catalog (exact match vs browse fallback).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Catalog_Listing_Metadata
 */
class Kinedio_Catalog_Listing_Metadata {

	/**
	 * Extract structured filter slugs from search_catalog input (canonical, not translated).
	 *
	 * @param array<string,mixed> $input Tool input.
	 * @return array<string,mixed>
	 */
	public static function extract_filter_scope( array $input ) {
		$scope = array();

		if ( ! empty( $input['category_slugs'] ) && is_array( $input['category_slugs'] ) ) {
			$slugs = array_values(
				array_filter(
					array_map( 'sanitize_title', $input['category_slugs'] )
				)
			);
			if ( ! empty( $slugs ) ) {
				$scope['category_slugs'] = $slugs;
			}
		}

		if ( ! empty( $input['tag_slugs'] ) && is_array( $input['tag_slugs'] ) ) {
			$slugs = array_values(
				array_filter(
					array_map( 'sanitize_title', $input['tag_slugs'] )
				)
			);
			if ( ! empty( $slugs ) ) {
				$scope['tag_slugs'] = $slugs;
			}
		}

		if ( ! empty( $input['attributes'] ) && is_array( $input['attributes'] ) ) {
			$attrs = array();
			foreach ( $input['attributes'] as $tax => $terms ) {
				$tax = sanitize_key( (string) $tax );
				if ( '' === $tax || ! is_array( $terms ) ) {
					continue;
				}
				$term_slugs = array_values(
					array_filter(
						array_map( 'sanitize_title', $terms )
					)
				);
				if ( ! empty( $term_slugs ) ) {
					$attrs[ $tax ] = $term_slugs;
				}
			}
			if ( ! empty( $attrs ) ) {
				$scope['attributes'] = $attrs;
			}
		}

		return $scope;
	}

	/**
	 * Whether the input includes category/tag/attribute filters (excluding free-text query).
	 *
	 * @param array<string,mixed> $input Tool input.
	 * @return bool
	 */
	public static function has_structured_filters( array $input ) {
		return ! empty( self::extract_filter_scope( $input ) );
	}

	/**
	 * Normalized free-text query from input, or empty string.
	 *
	 * @param array<string,mixed> $input Tool input.
	 * @return string
	 */
	public static function normalized_query( array $input ) {
		if ( empty( $input['query'] ) || ! is_string( $input['query'] ) ) {
			return '';
		}
		return trim( sanitize_text_field( $input['query'] ) );
	}

	/**
	 * Whether the tool input includes search_term_groups with at least one term.
	 *
	 * @param array<string,mixed> $input Tool input.
	 * @return bool
	 */
	public static function has_search_term_groups( array $input ) {
		$term_data = Kinedio_Catalog_Search_Term_Groups::normalize_from_input( $input );
		return ! empty( $term_data['flat_terms'] );
	}

	/**
	 * Build listing metadata and update turn context for browse-fallback tracking.
	 *
	 * @param array<string,mixed>        $input            search_catalog input.
	 * @param int                        $returned         Rows returned this page.
	 * @param int                        $total_found      Total matches.
	 * @param Kinedio_Agent_Context|null $context          Turn context.
	 * @param string                     $text_search_mode How text matching ran: exact, term_groups, or none.
	 * @return array<string,mixed>
	 */
	public static function build_for_search_result( array $input, $returned, $total_found, ?Kinedio_Agent_Context $context = null, $text_search_mode = 'none' ) {
		$query            = self::normalized_query( $input );
		$has_query        = '' !== $query;
		$has_term_groups  = self::has_search_term_groups( $input );
		$has_text         = $has_query || $has_term_groups;
		$scope            = self::extract_filter_scope( $input );
		$has_structured   = ! empty( $scope );
		$returned         = max( 0, (int) $returned );
		$total_found      = max( 0, (int) $total_found );
		$has_matches      = $returned > 0 || $total_found > 0;
		$text_search_mode = in_array( $text_search_mode, array( 'exact', 'term_groups', 'none' ), true ) ? $text_search_mode : 'none';

		$meta = array(
			'listing_mode'     => 'structured_browse',
			'framing_required' => false,
		);

		if ( $has_text && ! $has_matches ) {
			if ( $context instanceof Kinedio_Agent_Context ) {
				$context->record_failed_catalog_text_query( $query );
			}
			$meta['listing_mode']     = 'no_results';
			$meta['framing_required'] = false;
			if ( $has_query ) {
				$meta['failed_query'] = $query;
			}
			return self::apply_filter( $meta, $input, $returned, $total_found );
		}

		if ( $has_text && $has_matches ) {
			if ( $context instanceof Kinedio_Agent_Context ) {
				$context->clear_browse_fallback_state();
			}
			if ( 'term_groups' === $text_search_mode ) {
				$meta['listing_mode'] = 'term_groups_match';
			} else {
				$meta['listing_mode'] = 'exact_match';
			}
			return self::apply_filter( $meta, $input, $returned, $total_found );
		}

		if ( ! $has_query && $has_structured && $has_matches ) {
			$is_fallback = false;
			if ( $context instanceof Kinedio_Agent_Context ) {
				$failed = $context->get_turn_failed_catalog_text_queries();
				if ( ! empty( $failed ) ) {
					$is_fallback = true;
					$context->set_browse_fallback_state(
						array(
							'failed_query'     => (string) end( $failed ),
							'filter_scope'     => $scope,
							'framing_required' => true,
							'listing_mode'     => 'category_browse_fallback',
						)
					);
				} elseif ( $context->is_browse_fallback_active() ) {
					$is_fallback = true;
				}
			}

			if ( $is_fallback ) {
				$state                    = ( $context instanceof Kinedio_Agent_Context ) ? $context->get_browse_fallback_state() : null;
				$meta['listing_mode']     = 'category_browse_fallback';
				$meta['framing_required'] = true;
				if ( is_array( $state ) ) {
					if ( ! empty( $state['failed_query'] ) ) {
						$meta['failed_query'] = (string) $state['failed_query'];
					}
					if ( ! empty( $state['filter_scope'] ) && is_array( $state['filter_scope'] ) ) {
						$meta['filter_scope'] = $state['filter_scope'];
					}
				}
				if ( empty( $meta['filter_scope'] ) ) {
					$meta['filter_scope'] = $scope;
				}
				return self::apply_filter( $meta, $input, $returned, $total_found );
			}

			if ( $context instanceof Kinedio_Agent_Context ) {
				$context->clear_browse_fallback_state();
			}
			$meta['listing_mode']     = 'structured_browse';
			$meta['filter_scope']     = $scope;
			$meta['framing_required'] = false;
			return self::apply_filter( $meta, $input, $returned, $total_found );
		}

		if ( ! $has_query && ! $has_structured && ! $has_matches ) {
			$meta['listing_mode'] = 'no_results';
		}

		return self::apply_filter( $meta, $input, $returned, $total_found );
	}

	/**
	 * Session block lines when browse fallback is active in the current HTTP turn.
	 *
	 * @param Kinedio_Agent_Context $context Turn context.
	 * @return string
	 */
	public static function format_session_extension( Kinedio_Agent_Context $context ) {
		if ( ! $context->is_browse_fallback_active() ) {
			return '';
		}

		$state = $context->get_browse_fallback_state();
		if ( ! is_array( $state ) || empty( $state['framing_required'] ) ) {
			return '';
		}

		$failed = isset( $state['failed_query'] ) ? (string) $state['failed_query'] : '';
		$scope  = isset( $state['filter_scope'] ) && is_array( $state['filter_scope'] )
			? $state['filter_scope']
			: array();

		$scope_json = wp_json_encode( $scope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $scope_json ) ) {
			$scope_json = '{}';
		}

		$lines   = array();
		$lines[] = 'BROWSE_FALLBACK_ACTIVE (this HTTP request — search_catalog used structured filters without query after a failed text query in the same turn):';
		$lines[] = '- listing_mode: category_browse_fallback';
		$lines[] = '- framing_required: yes';
		if ( '' !== $failed ) {
			$lines[] = '- failed_text_query: ' . $failed;
		}
		$lines[] = '- filter_scope (canonical slugs — use in shopper-facing copy via taxonomy snapshot labels, not translated slugs): ' . $scope_json;
		$lines[] = '- FINALIZE_RULE: When calling finalize_shop_reply with card_product_ids from this browse-fallback search, user_visible_text MUST follow BROWSE-FALLBACK FRAMING in the system rules: tell the shopper you did NOT find an exact match for failed_text_query (or the shopper\'s search term), and that you are showing other products from filter_scope — never present these results as a direct hit for their original term.';

		return implode( "\n", $lines );
	}

	/**
	 * Apply listing metadata filters to search_catalog output.
	 *
	 * @param array<string,mixed> $meta Metadata.
	 * @param array<string,mixed> $input Tool input.
	 * @param int                 $returned Rows returned.
	 * @param int                 $total_found Total matches.
	 * @return array<string,mixed>
	 */
	private static function apply_filter( array $meta, array $input, $returned, $total_found ) {
		/**
		 * Adjust search_catalog listing metadata before it is returned to the model.
		 *
		 * @param array<string,mixed> $meta Listing metadata.
		 * @param array<string,mixed> $input search_catalog input.
		 * @param int                 $returned Rows on this page.
		 * @param int                 $total_found Total matching products.
		 */
		return (array) apply_filters( 'kinedio_search_catalog_listing_metadata', $meta, $input, $returned, $total_found );
	}
}
