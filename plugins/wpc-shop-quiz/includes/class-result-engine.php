<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcsq_Result_Engine' ) ) {
	class Wpcsq_Result_Engine {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Calculate quiz results based on user answers.
		 *
		 * @param int $quiz_id Quiz post ID.
		 * @param array $answers Associative array [step_id => answer_id(s)].
		 *
		 * @return array Array of WooCommerce product IDs.
		 */
		public function get_results( $quiz_id, $answers ) {
			$rules       = Wpcsq_Quiz::get_result_rules( $quiz_id );
			$settings    = Wpcsq_Quiz::get_quiz_settings( $quiz_id );
			$max_results = absint( $settings['max_results'] ?: 5 );

			// Cache TTL from global settings (default 1 hour)
			$cache_ttl = absint( Wpcsq_Helper::get_setting( 'cache_ttl', 3600 ) );

			// Check transient cache if caching is enabled
			if ( $cache_ttl > 0 ) {
				$cache_key = 'wpcsq_res_' . md5( $quiz_id . wp_json_encode( $answers ) );
				$cached    = get_transient( $cache_key );

				if ( false !== $cached ) {
					return apply_filters( 'wpcsq_quiz_results', $cached, $quiz_id, $answers );
				}
			}

			$mode = $rules['mode'] ?? 'weighted';

			if ( $mode === 'direct' ) {
				$product_ids = $this->direct_mapping( $rules, $answers, $max_results );
			} else {
				$product_ids = $this->weighted_scoring( $quiz_id, $rules, $answers, $max_results );
			}

			// Filter: ensure products are visible and in stock
			$product_ids = $this->filter_valid_products( $product_ids, $quiz_id );

			// Limit results
			$product_ids = array_slice( $product_ids, 0, $max_results );

			// Cache results
			if ( $cache_ttl > 0 ) {
				set_transient( $cache_key, $product_ids, $cache_ttl );
			}

			return apply_filters( 'wpcsq_quiz_results', $product_ids, $quiz_id, $answers );
		}

		/**
		 * Direct mapping: match exact answer combinations to products.
		 */
		protected function direct_mapping( $rules, $answers, $max_results ) {
			$direct_rules = $rules['direct_rules'] ?? [];
			$product_ids  = [];

			foreach ( $direct_rules as $rule ) {
				$conditions = $rule['conditions'] ?? [];
				$combo      = $rule['combo'] ?? []; // Legacy fallback
				$products   = $rule['products'] ?? [];

				if ( ( empty( $conditions ) && empty( $combo ) ) || empty( $products ) ) {
					continue;
				}

				// Migrate legacy combo to conditions on the fly
				if ( empty( $conditions ) && ! empty( $combo ) ) {
					foreach ( $combo as $st => $an ) {
						$conditions[] = [
							'step'    => $st,
							'compare' => 'eq',
							'answer'  => $an,
						];
					}
				}

				$match = true;

				foreach ( $conditions as $cond ) {
					$step_id         = $cond['step'] ?? '';
					$compare         = $cond['compare'] ?? 'eq';
					$expected_answer = $cond['answer'] ?? '';

					$user_answer = $answers[ $step_id ] ?? '';

					$is_equal = false;
					if ( is_array( $user_answer ) ) {
						$is_equal = in_array( $expected_answer, $user_answer, true );
					} else {
						$is_equal = ( $user_answer === $expected_answer );
					}

					if ( $compare === 'eq' && ! $is_equal ) {
						$match = false;
						break;
					} elseif ( $compare === 'neq' && $is_equal ) {
						$match = false;
						break;
					}
				}

				if ( $match ) {
					$product_ids = array_merge( $product_ids, (array) $products );
				}
			}

			return array_unique( array_map( 'absint', $product_ids ) );
		}

		/**
		 * Weighted scoring: answers add scores to product tags/categories, products ranked by total.
		 */
		protected function weighted_scoring( $quiz_id, $rules, $answers, $max_results ) {
			$steps     = Wpcsq_Quiz::get_steps( $quiz_id );
			$score_map = []; // [product_id => total_score]

			foreach ( $steps as $step ) {
				$step_id     = $step['id'];
				$user_answer = $answers[ $step_id ] ?? null;

				if ( $user_answer === null ) {
					continue;
				}

				// Normalize to array for multi-choice
				$selected_ids = is_array( $user_answer ) ? $user_answer : [ $user_answer ];

				foreach ( $step['answers'] as $answer ) {
					if ( ! in_array( $answer['id'], $selected_ids, true ) ) {
						continue;
					}

					$scores = $answer['score'] ?? [];

					foreach ( $scores as $taxonomy_term => $score_value ) {
						$score_value = (float) $score_value;

						if ( $score_value === 0.0 ) {
							continue;
						}

						// Parse taxonomy:term format (e.g., "product_cat:clothing" or "product_tag:summer")
						$parts = explode( ':', $taxonomy_term, 2 );

						if ( count( $parts ) !== 2 ) {
							continue;
						}

						$taxonomy  = $parts[0];
						$term_slug = $parts[1];

						$product_ids = [];

						if ( $taxonomy === '_onsale' ) {
							$product_ids = wc_get_product_ids_on_sale();
						} elseif ( $taxonomy === '_stock_lt' ) {
							$product_ids = $this->get_products_by_stock_lt( (int) $term_slug );
						} elseif ( $taxonomy === '_stock_gt' ) {
							$product_ids = $this->get_products_by_stock_gt( (int) $term_slug );
						} elseif ( $taxonomy === '_price_lt' ) {
							$product_ids = $this->get_products_by_price_lt( (float) $term_slug );
						} elseif ( $taxonomy === '_price_gt' ) {
							$product_ids = $this->get_products_by_price_gt( (float) $term_slug );
						} elseif ( $taxonomy === '_rating' ) {
							$product_ids = $this->get_products_by_rating( (int) $term_slug );
						} elseif ( $taxonomy === '_keyword' ) {
							$product_ids = $this->get_products_by_keyword( sanitize_text_field( $term_slug ) );
						} else {
							// Standard taxonomy
							$product_ids = $this->get_products_by_term( $taxonomy, $term_slug );
						}

						foreach ( $product_ids as $pid ) {
							if ( ! isset( $score_map[ $pid ] ) ) {
								$score_map[ $pid ] = 0;
							}

							$score_map[ $pid ] += $score_value;
						}
					}
				}
			}

			// Sort by score descending
			arsort( $score_map );

			// Return top product IDs
			return array_keys( array_slice( $score_map, 0, $max_results * 2, true ) );
		}

		/**
		 * Get product IDs by taxonomy term (cached).
		 */
		protected function get_products_by_term( $taxonomy, $term_slug ) {
			$cache_key = 'wpcsq_term_products_' . md5( $taxonomy . $term_slug );
			$cached    = wp_cache_get( $cache_key, 'wpcsq' );

			if ( false !== $cached ) {
				return $cached;
			}

			$args = [
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'tax_query'      => [
					[
						'taxonomy' => $taxonomy,
						'field'    => 'slug',
						'terms'    => $term_slug,
					],
				],
			];

			$product_ids = get_posts( $args );
			wp_cache_set( $cache_key, $product_ids, 'wpcsq', HOUR_IN_SECONDS );

			return $product_ids;
		}

		/**
		 * Filter products to only include visible, in-stock items.
		 *
		 * @param array $product_ids Array of product IDs.
		 * @param int $quiz_id Quiz post ID.
		 *
		 * @return array Filtered product IDs.
		 */
		protected function filter_valid_products( $product_ids, $quiz_id = 0 ) {
			$valid         = [];
			$settings      = $quiz_id ? Wpcsq_Quiz::get_quiz_settings( $quiz_id ) : [];
			$exclude_oos   = ( $settings['exclude_oos'] ?? 'yes' ) === 'yes';
			$exclude_types = isset( $settings['exclude_types'] ) && is_array( $settings['exclude_types'] ) ? $settings['exclude_types'] : [];

			foreach ( $product_ids as $pid ) {
				$product = wc_get_product( $pid );

				if ( ! $product ) {
					continue;
				}

				if ( ! $product->is_visible() ) {
					continue;
				}

				if ( $exclude_oos && ! $product->is_in_stock() ) {
					continue;
				}

				// Exclude specific product types
				if ( ! empty( $exclude_types ) && in_array( $product->get_type(), $exclude_types, true ) ) {
					continue;
				}

				$valid[] = $pid;
			}

			return $valid;
		}

		/**
		 * Helper: Get products by stock quantity less than value
		 */
		protected function get_products_by_stock_lt( $qty ) {
			$cache_key = "wpcsq_stock_lt_{$qty}";
			$cached    = wp_cache_get( $cache_key, 'wpcsq' );

			if ( false !== $cached ) {
				return $cached;
			}

			$products = wc_get_products( [
				'limit'      => - 1,
				'return'     => 'ids',
				'status'     => 'publish',
				'meta_query' => [
					[
						'key'     => '_stock',
						'value'   => $qty,
						'compare' => '<',
						'type'    => 'NUMERIC',
					],
				],
			] );

			wp_cache_set( $cache_key, $products, 'wpcsq', 3600 );

			return $products;
		}

		/**
		 * Helper: Get products by stock quantity greater than value
		 */
		protected function get_products_by_stock_gt( $qty ) {
			$cache_key = "wpcsq_stock_gt_{$qty}";
			$cached    = wp_cache_get( $cache_key, 'wpcsq' );

			if ( false !== $cached ) {
				return $cached;
			}

			$products = wc_get_products( [
				'limit'      => - 1,
				'return'     => 'ids',
				'status'     => 'publish',
				'meta_query' => [
					[
						'key'     => '_stock',
						'value'   => $qty,
						'compare' => '>',
						'type'    => 'NUMERIC',
					],
				],
			] );

			wp_cache_set( $cache_key, $products, 'wpcsq', 3600 );

			return $products;
		}

		/**
		 * Helper: Get products by price less than value
		 */
		protected function get_products_by_price_lt( $price ) {
			$cache_key = "wpcsq_price_lt_{$price}";
			$cached    = wp_cache_get( $cache_key, 'wpcsq' );

			if ( false !== $cached ) {
				return $cached;
			}

			$products = wc_get_products( [
				'limit'      => - 1,
				'return'     => 'ids',
				'status'     => 'publish',
				'meta_query' => [
					[
						'key'     => '_price',
						'value'   => $price,
						'compare' => '<',
						'type'    => 'NUMERIC',
					],
				],
			] );

			wp_cache_set( $cache_key, $products, 'wpcsq', 3600 );

			return $products;
		}

		/**
		 * Helper: Get products by price greater than value
		 */
		protected function get_products_by_price_gt( $price ) {
			$cache_key = "wpcsq_price_gt_{$price}";
			$cached    = wp_cache_get( $cache_key, 'wpcsq' );

			if ( false !== $cached ) {
				return $cached;
			}

			$products = wc_get_products( [
				'limit'      => - 1,
				'return'     => 'ids',
				'status'     => 'publish',
				'meta_query' => [
					[
						'key'     => '_price',
						'value'   => $price,
						'compare' => '>',
						'type'    => 'NUMERIC',
					],
				],
			] );

			wp_cache_set( $cache_key, $products, 'wpcsq', 3600 );

			return $products;
		}

		/**
		 * Helper: Get products by star rating
		 */
		protected function get_products_by_rating( $stars ) {
			$cache_key = "wpcsq_rating_{$stars}";
			$cached    = wp_cache_get( $cache_key, 'wpcsq' );

			if ( false !== $cached ) {
				return $cached;
			}

			$products = wc_get_products( [
				'limit'      => - 1,
				'return'     => 'ids',
				'status'     => 'publish',
				'meta_query' => [
					[
						'key'     => '_wc_average_rating',
						'value'   => [ (float) $stars, (float) $stars + 0.99 ],
						'compare' => 'BETWEEN',
						'type'    => 'DECIMAL',
					],
				],
			] );

			wp_cache_set( $cache_key, $products, 'wpcsq', 3600 );

			return $products;
		}

		/**
		 * Helper: Get products by keyword search (title, content, excerpt)
		 */
		protected function get_products_by_keyword( $keyword ) {
			if ( empty( $keyword ) ) {
				return [];
			}

			$cache_key = 'wpcsq_keyword_' . md5( $keyword );
			$cached    = wp_cache_get( $cache_key, 'wpcsq' );

			if ( false !== $cached ) {
				return $cached;
			}

			$products = get_posts( [
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				's'              => $keyword,
			] );

			wp_cache_set( $cache_key, $products, 'wpcsq', 3600 );

			return $products;
		}
	}
}
