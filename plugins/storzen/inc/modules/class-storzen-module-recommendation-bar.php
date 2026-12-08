<?php
/**
 * Storzen Module — Product Recommendation Bar
 *
 * Renders a "You might also like" product strip on single product pages.
 * Uses category-based recommendations (free tier).
 * Products are queried once per product page and cached via a short
 * transient to avoid repeat slow queries on high-traffic pages.
 *
 * @package storzen
 * @since   1.1.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Storzen_Module_Recommendation_Bar' ) ) {

	class Storzen_Module_Recommendation_Bar {

		public function __construct() {
			add_action( 'woocommerce_after_single_product_summary', array( $this, 'render' ), 25 );
		}

		private function s( $key ) {
			return storzen_module_setting( 'recommendation_bar', $key );
		}

		public function render() {
			global $product;
			if ( ! $product instanceof \WC_Product ) {
				return;
			}

			$limit     = max( 2, min( 12, (int) ( $this->s( 'limit' ) ?: 6 ) ) );
			$title     = $this->s( 'bar_title' ) ?: __( 'You Might Also Like', 'storzen' );
			$pid       = $product->get_id();
			$cache_key = 'storzen_rec_' . $pid . '_' . $limit;

			$ids = get_transient( $cache_key );
			if ( false === $ids ) {
				// Get product categories
				$cat_ids = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'ids' ) );

				if ( empty( $cat_ids ) || is_wp_error( $cat_ids ) ) {
					return;
				}

				// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				// Intentional: category-based recommendation requires tax_query; results cached via transient.
				$query = new \WC_Product_Query( array(
					'limit'      => $limit,
					'status'     => 'publish',
					'return'     => 'ids',
					'orderby'    => 'popularity',
					// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Single product exclusion; results cached via transient (CACHE_TTL).
			'exclude'    => array( $pid ),
					'tax_query'  => array(
						array(
							'taxonomy' => 'product_cat',
							'field'    => 'term_id',
							'terms'    => $cat_ids,
						),
					),
				) );
				// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_tax_query

				$ids = $query->get_products();
				set_transient( $cache_key, $ids, 6 * HOUR_IN_SECONDS );
			}

			if ( empty( $ids ) ) {
				return;
			}

			$products = wc_get_products( array(
				'include' => $ids,
				'limit'   => $limit,
				'status'  => 'publish',
				'return'  => 'objects',
			) );

			if ( empty( $products ) ) {
				return;
			}

			wp_enqueue_style(
				'storzen-recommendation-bar',
				STORZEN_ROOT_URL . 'assets/css/modules/recommendation-bar.css',
				array(),
				STORZEN_VERSION
			);

			echo '<section class="sz-recommendation-bar">';
			printf( '<h3 class="sz-rec-bar-title">%s</h3>', esc_html( $title ) );
			echo '<div class="sz-rec-bar-scroll">';

			foreach ( $products as $p ) {
				$img_id = $p->get_image_id();
				$img    = $img_id
					? wp_get_attachment_image( $img_id, 'woocommerce_thumbnail', false, array( 'loading' => 'lazy' ) )
					: wc_placeholder_img( 'woocommerce_thumbnail' );

				echo '<div class="sz-rec-bar-item">';
				printf( '<a href="%s">%s</a>', esc_url( get_permalink( $p->get_id() ) ), wp_kses_post( $img ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post() applied to attachment image HTML
				printf( '<a href="%s" class="sz-rec-bar-name">%s</a>', esc_url( get_permalink( $p->get_id() ) ), esc_html( $p->get_name() ) );
				printf( '<div class="sz-rec-bar-price">%s</div>', wp_kses_post( $p->get_price_html() ) );

				if ( $p->is_purchasable() && $p->is_in_stock() ) {
					printf(
						'<a href="%s" class="button sz-rec-bar-atc add_to_cart_button ajax_add_to_cart" data-product_id="%d" rel="nofollow">%s</a>',
						esc_url( $p->add_to_cart_url() ),
						(int) $p->get_id(),
						esc_html( $p->add_to_cart_text() )
					);
				}
				echo '</div>';
			}

			echo '</div></section>';
		}
	}
}
