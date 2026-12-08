<?php
/**
 * Post Query Handler
 *
 * @package Envision_Posts_Design
 */

namespace EVPD;

use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Query
 *
 * Handles sanitation and execution of WP_Query parameters for Envision Posts Design.
 */
class Query {

	/**
	 * Build sanitized query arguments array for WP_Query.
	 *
	 * @param array $query Raw query attributes from block.
	 * @return array Sanitized WP_Query arguments.
	 */
	public static function build_args( array $query = [] ) : array {
		$args = [];

		// 1. Post Types
		$raw_post_type = $query['post_type'] ?? 'post';
		if ( is_array( $raw_post_type ) ) {
			$args['post_type'] = array_values( array_filter( array_map( 'sanitize_key', $raw_post_type ) ) );
			if ( empty( $args['post_type'] ) ) {
				$args['post_type'] = 'post';
			}
		} else {
			$args['post_type'] = sanitize_key( $raw_post_type ) ?: 'post';
		}

		// 2. Posts Per Page & Pagination
		if ( isset( $query['posts_per_page'] ) ) {
			$ppp = intval( $query['posts_per_page'] );
			$args['posts_per_page'] = ( -1 === $ppp ) ? -1 : min( 100, max( 1, $ppp ) );
		} else {
			$args['posts_per_page'] = 9;
		}

		if ( ! empty( $query['paged'] ) ) {
			$args['paged'] = max( 1, absint( $query['paged'] ) );
		}

		// 3. Offset (only apply if positive to protect pagination)
		if ( ! empty( $query['offset'] ) && absint( $query['offset'] ) > 0 ) {
			$args['offset'] = absint( $query['offset'] );
		}

		// 4. Order & Orderby
		$allowed_orders = [ 'ASC', 'DESC' ];
		$args['order']   = ( isset( $query['order'] ) && in_array( strtoupper( $query['order'] ), $allowed_orders, true ) )
			? strtoupper( $query['order'] )
			: 'DESC';

		$allowed_orderby = [
			'none',
			'ID',
			'author',
			'post_author',
			'title',
			'post_title',
			'name',
			'post_name',
			'type',
			'post_type',
			'date',
			'post_date',
			'modified',
			'post_modified',
			'parent',
			'post_parent',
			'rand',
			'comment_count',
			'relevance',
			'menu_order',
			'meta_value',
			'meta_value_num',
			'post__in',
			'post_name__in',
			'post_parent__in',
		];

		$raw_orderby = $query['orderby'] ?? 'date';
		if ( is_array( $raw_orderby ) ) {
			$sanitized_orderby = [];
			foreach ( $raw_orderby as $key => $val ) {
				if ( is_string( $key ) && in_array( $key, $allowed_orderby, true ) ) {
					$sanitized_orderby[ $key ] = in_array( strtoupper( $val ), $allowed_orders, true ) ? strtoupper( $val ) : 'DESC';
				} elseif ( is_int( $key ) && in_array( $val, $allowed_orderby, true ) ) {
					$sanitized_orderby[] = $val;
				}
			}
			$args['orderby'] = ! empty( $sanitized_orderby ) ? $sanitized_orderby : 'date';
		} else {
			$args['orderby'] = in_array( $raw_orderby, $allowed_orderby, true ) ? $raw_orderby : 'date';
		}

		// Support custom meta_key when ordering by meta_value or meta_value_num
		if ( ! empty( $query['meta_key'] ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required for orderby meta_value / meta_value_num; value is sanitized.
			$args['meta_key'] = sanitize_text_field( $query['meta_key'] );
		}

		// 5. Sticky Posts
		$args['ignore_sticky_posts'] = ! empty( $query['ignore_sticky_posts'] );

		// 6. Post Status (Security: Enforce public published status)
		$args['post_status'] = 'publish';

		// 7. Post Inclusions (post__in, post_name__in, post_parent__in)
		if ( ! empty( $query['post__in'] ) && is_array( $query['post__in'] ) ) {
			$post_in = array_values( array_filter( array_map( 'absint', $query['post__in'] ) ) );
			if ( ! empty( $post_in ) ) {
				$args['post__in'] = $post_in;
			}
		}

		if ( ! empty( $query['post_name__in'] ) && is_array( $query['post_name__in'] ) ) {
			$post_name_in = array_values( array_filter( array_map( 'sanitize_title', $query['post_name__in'] ) ) );
			if ( ! empty( $post_name_in ) ) {
				$args['post_name__in'] = $post_name_in;
			}
		}

		if ( ! empty( $query['post_parent__in'] ) && is_array( $query['post_parent__in'] ) ) {
			$post_parent_in = array_values( array_filter( array_map( 'absint', $query['post_parent__in'] ) ) );
			if ( ! empty( $post_parent_in ) ) {
				$args['post_parent__in'] = $post_parent_in;
			}
		}

		// 8. Post Exclusions (post__not_in, post_parent__not_in)
		$post_not_in = [];
		if ( ! empty( $query['post__not_in'] ) && is_array( $query['post__not_in'] ) ) {
			$post_not_in = array_values( array_filter( array_map( 'absint', $query['post__not_in'] ) ) );
		}
		if ( ! empty( $post_not_in ) ) {
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Legitimate post exclusion parameter configured by block editor user; post IDs are strictly cast to positive integers.
			$args['post__not_in'] = array_unique( $post_not_in );
		}

		if ( ! empty( $query['post_parent__not_in'] ) && is_array( $query['post_parent__not_in'] ) ) {
			$post_parent_not_in = array_values( array_filter( array_map( 'absint', $query['post_parent__not_in'] ) ) );
			if ( ! empty( $post_parent_not_in ) ) {
				$args['post_parent__not_in'] = array_unique( $post_parent_not_in );
			}
		}

		// 9. Single Post / Page Identifier
		if ( ! empty( $query['p'] ) ) {
			$args['p'] = absint( $query['p'] );
		}
		if ( ! empty( $query['page_id'] ) ) {
			$args['page_id'] = absint( $query['page_id'] );
		}

		// 10. Author Inclusions & Exclusions
		if ( ! empty( $query['author__in'] ) && is_array( $query['author__in'] ) ) {
			$author_in = array_values( array_filter( array_map( 'absint', $query['author__in'] ) ) );
			if ( ! empty( $author_in ) ) {
				$args['author__in'] = $author_in;
			}
		}

		if ( ! empty( $query['author__not_in'] ) && is_array( $query['author__not_in'] ) ) {
			$author_not_in = array_values( array_filter( array_map( 'absint', $query['author__not_in'] ) ) );
			if ( ! empty( $author_not_in ) ) {
				$args['author__not_in'] = $author_not_in;
			}
		}

		// 11. Categories & Tags (Direct slugs/IDs)
		if ( ! empty( $query['category_name'] ) && is_string( $query['category_name'] ) ) {
			$args['category_name'] = sanitize_text_field( $query['category_name'] );
		}
		if ( ! empty( $query['tag'] ) && is_string( $query['tag'] ) ) {
			$args['tag'] = sanitize_text_field( $query['tag'] );
		}
		if ( ! empty( $query['cat'] ) ) {
			$args['cat'] = sanitize_text_field( (string) $query['cat'] );
		}

		// 12. Taxonomy Query
		if ( ! empty( $query['tax_query'] ) && is_array( $query['tax_query'] ) ) {
			$sanitized_tax_query = [];
			$allowed_operators   = [ 'IN', 'NOT IN', 'AND', 'EXISTS', 'NOT EXISTS' ];

			foreach ( $query['tax_query'] as $tax_clause ) {
				if ( ! is_array( $tax_clause ) || empty( $tax_clause['taxonomy'] ) ) {
					continue;
				}

				$tax_name = sanitize_key( $tax_clause['taxonomy'] );
				$operator = isset( $tax_clause['operator'] ) && in_array( strtoupper( $tax_clause['operator'] ), $allowed_operators, true )
					? strtoupper( $tax_clause['operator'] )
					: 'IN';

				$clause = [
					'taxonomy'         => $tax_name,
					'operator'         => $operator,
					'include_children' => true,
				];

				if ( ! in_array( $operator, [ 'EXISTS', 'NOT EXISTS' ], true ) ) {
					$raw_terms = (array) ( $tax_clause['terms'] ?? [] );
					if ( empty( $raw_terms ) ) {
						continue;
					}

					$field = ( isset( $tax_clause['field'] ) && in_array( $tax_clause['field'], [ 'slug', 'term_id', 'name' ], true ) )
						? $tax_clause['field']
						: ( is_numeric( reset( $raw_terms ) ) ? 'term_id' : 'slug' );

					$clause['field'] = $field;
					$clause['terms'] = ( 'term_id' === $field )
						? array_values( array_filter( array_map( 'absint', $raw_terms ) ) )
						: array_values( array_filter( array_map( 'sanitize_text_field', $raw_terms ) ) );
				}

				$sanitized_tax_query[] = $clause;
			}

			if ( ! empty( $sanitized_tax_query ) ) {
				if ( count( $sanitized_tax_query ) > 1 ) {
					$rel = isset( $query['tax_relation'] ) && 'OR' === strtoupper( $query['tax_relation'] ) ? 'OR' : 'AND';
					$sanitized_tax_query['relation'] = $rel;
				}
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required for taxonomy filtering in posts layout; taxonomies and terms are strictly sanitized.
				$args['tax_query'] = $sanitized_tax_query;
			}
		}

		// 13. Meta Query
		if ( ! empty( $query['meta_query'] ) && is_array( $query['meta_query'] ) ) {
			$sanitized_meta_query = [];
			$allowed_compares     = [ '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'IN', 'NOT IN', 'BETWEEN', 'NOT BETWEEN', 'EXISTS', 'NOT EXISTS' ];
			$allowed_types        = [ 'CHAR', 'NUMERIC', 'BINARY', 'DATE', 'DATETIME', 'DECIMAL', 'TIME' ];

			foreach ( $query['meta_query'] as $meta_clause ) {
				if ( ! is_array( $meta_clause ) || empty( $meta_clause['key'] ) ) {
					continue;
				}

				$compare = isset( $meta_clause['compare'] ) && in_array( strtoupper( $meta_clause['compare'] ), $allowed_compares, true )
					? strtoupper( $meta_clause['compare'] )
					: '=';

				$clause = [
					'key'     => sanitize_key( $meta_clause['key'] ),
					'compare' => $compare,
				];

				if ( isset( $meta_clause['type'] ) && in_array( strtoupper( $meta_clause['type'] ), $allowed_types, true ) ) {
					$clause['type'] = strtoupper( $meta_clause['type'] );
				}

				if ( ! in_array( $compare, [ 'EXISTS', 'NOT EXISTS' ], true ) ) {
					$raw_val = $meta_clause['value'] ?? '';
					if ( in_array( $compare, [ 'IN', 'NOT IN', 'BETWEEN', 'NOT BETWEEN' ], true ) ) {
						if ( is_string( $raw_val ) ) {
							$clause['value'] = array_map( 'sanitize_text_field', array_map( 'trim', explode( ',', $raw_val ) ) );
						} else {
							$clause['value'] = array_map( 'sanitize_text_field', (array) $raw_val );
						}
					} else {
						$clause['value'] = sanitize_text_field( (string) $raw_val );
					}
				}

				$sanitized_meta_query[] = $clause;
			}

			if ( ! empty( $sanitized_meta_query ) ) {
				if ( count( $sanitized_meta_query ) > 1 ) {
					$rel = isset( $query['meta_relation'] ) && 'OR' === strtoupper( $query['meta_relation'] ) ? 'OR' : 'AND';
					$sanitized_meta_query['relation'] = $rel;
				}
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required for custom field filtering in posts layout; keys, operators, and values are strictly sanitized.
				$args['meta_query'] = $sanitized_meta_query;
			}
		}

		// 14. Date Query
		if ( ! empty( $query['date_query'] ) && is_array( $query['date_query'] ) ) {
			$sanitized_date_query = [];
			$allowed_columns      = [ 'post_date', 'post_modified', 'post_date_gmt', 'post_modified_gmt' ];

			foreach ( $query['date_query'] as $date_clause ) {
				if ( ! is_array( $date_clause ) ) {
					continue;
				}

				$clause = [];

				if ( ! empty( $date_clause['after'] ) ) {
					$clause['after'] = sanitize_text_field( $date_clause['after'] );
				}
				if ( ! empty( $date_clause['before'] ) ) {
					$clause['before'] = sanitize_text_field( $date_clause['before'] );
				}
				if ( isset( $date_clause['inclusive'] ) ) {
					$clause['inclusive'] = (bool) $date_clause['inclusive'];
				}
				if ( ! empty( $date_clause['year'] ) ) {
					$clause['year'] = absint( $date_clause['year'] );
				}
				if ( ! empty( $date_clause['month'] ) ) {
					$clause['month'] = min( 12, max( 1, absint( $date_clause['month'] ) ) );
				}
				if ( ! empty( $date_clause['day'] ) ) {
					$clause['day'] = min( 31, max( 1, absint( $date_clause['day'] ) ) );
				}
				if ( ! empty( $date_clause['column'] ) && in_array( $date_clause['column'], $allowed_columns, true ) ) {
					$clause['column'] = $date_clause['column'];
				}

				if ( ! empty( $clause ) ) {
					$sanitized_date_query[] = $clause;
				}
			}

			if ( ! empty( $sanitized_date_query ) ) {
				$args['date_query'] = $sanitized_date_query;
			}
		}

		// 15. Search Keyword
		if ( ! empty( $query['s'] ) ) {
			$args['s'] = sanitize_text_field( $query['s'] );
		}

		return $args;
	}

	/**
	 * Execute WP_Query with sanitized arguments.
	 *
	 * @param array $query Raw query attributes.
	 * @return WP_Query
	 */
	public static function get_posts_query( array $query = [] ) : WP_Query {
		$args = self::build_args( $query );
		return new WP_Query( $args );
	}
}
