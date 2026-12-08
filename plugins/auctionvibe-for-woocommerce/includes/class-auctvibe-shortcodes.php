<?php
/**
 * Shortcodes for displaying auctions on any page or post.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/includes
 */

namespace Auctvibe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders AuctionVibe shortcodes.
 */
class AUCTVIBE_Shortcodes {

	/**
	 * Register the shortcodes.
	 */
	public function register() {
		add_shortcode( 'auctvibe_auctions', array( $this, 'render_auctions' ) );
	}

	/**
	 * Forward a caller-supplied `meta_query` into the WP_Query args that
	 * WC_Product_Data_Store_CPT actually executes.
	 *
	 * wc_get_products()/WC_Product_Query silently DISCARDS any custom
	 * `meta_query` passed to it — the data store builds its own internal
	 * meta_query array from a fixed set of supported filters (sku, featured,
	 * etc.) and never merges in the caller's. This is WooCommerce's documented
	 * extension point for exactly that case: it fires with the original
	 * $query_vars (which still has our meta_query) right before the final
	 * WP_Query args are used, so we can merge it in ourselves. Without this,
	 * status="active"/"ended" filtering above is silently ignored and every
	 * auction — including closed ones — is returned.
	 *
	 * @param  array $wp_query_args The WP_Query args WooCommerce built.
	 * @param  array $query_vars    The original wc_get_products() query vars.
	 * @return array
	 */
	public function forward_meta_query_to_product_query( $wp_query_args, $query_vars ) {
		if ( ! empty( $query_vars['meta_query'] ) ) {
			$wp_query_args['meta_query'] = $query_vars['meta_query']; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded auction listing query; caller-supplied filter is only applied when explicitly requested.
		}
		return $wp_query_args;
	}

	/**
	 * Render a grid of auctions.
	 *
	 * Usage: [auctvibe_auctions limit="12" columns="3" status="active" orderby="date" order="DESC" category="" ids=""]
	 *
	 * Renders through WooCommerce's own product loop so the cards inherit the
	 * active theme's styling and responsive grid, and the auction badge and
	 * current-bid price are added by the existing display filters.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string Rendered HTML.
	 */
	public function render_auctions( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit'    => 12,
				'columns'  => 3,
				'status'   => 'active', // active | ended | all.
				'orderby'  => 'date',   // date | title | ending | rand.
				'order'    => 'DESC',   // ASC | DESC.
				'category' => '',       // product_cat slug(s), comma-separated.
				'ids'      => '',       // specific product IDs, comma-separated.
			),
			$atts,
			'auctvibe_auctions'
		);

		if ( ! function_exists( 'wc_get_products' ) ) {
			return '';
		}

		// Sanitize and bound every attribute.
		$limit      = max( 1, min( 60, (int) $atts['limit'] ) );
		$columns    = max( 1, min( 6, (int) $atts['columns'] ) );
		$status     = in_array( $atts['status'], array( 'active', 'ended', 'all' ), true ) ? $atts['status'] : 'active';
		$order      = 'ASC' === strtoupper( (string) $atts['order'] ) ? 'ASC' : 'DESC';
		$orderby_in = strtolower( (string) $atts['orderby'] );
		$now        = time();

		$args = array(
			'type'   => 'auction',
			'status' => 'publish',
			'limit'  => $limit,
			'order'  => $order,
			'return' => 'objects',
		);

		// Ordering. "ending" sorts by the auction end time (soonest first when
		// order=ASC), which is the most useful default for live auctions.
		if ( 'ending' === $orderby_in ) {
			$args['orderby']  = 'meta_value_num';
			$args['meta_key'] = '_auctvibe_auction_end_timestamp'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded to <=60 auction products.
		} elseif ( in_array( $orderby_in, array( 'title', 'rand', 'date' ), true ) ) {
			$args['orderby'] = $orderby_in;
		} else {
			$args['orderby'] = 'date';
		}

		// Status filter via meta.
		if ( 'active' === $status ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded query for a display widget.
				'relation' => 'AND',
				array(
					'key'     => '_auctvibe_auction_end_timestamp',
					'value'   => $now,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => '_auctvibe_auction_closed',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_auctvibe_auction_closed',
						'value'   => 'yes',
						'compare' => '!=',
					),
				),
			);
		} elseif ( 'ended' === $status ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded query for a display widget.
				'relation' => 'OR',
				array(
					'key'     => '_auctvibe_auction_closed',
					'value'   => 'yes',
					'compare' => '=',
				),
				array(
					'key'     => '_auctvibe_auction_end_timestamp',
					'value'   => $now,
					'compare' => '<=',
					'type'    => 'NUMERIC',
				),
			);
		}

		// Optional category filter (accepts product_cat slugs).
		if ( '' !== trim( (string) $atts['category'] ) ) {
			$cats = array_filter( array_map( 'sanitize_title', explode( ',', $atts['category'] ) ) );
			if ( ! empty( $cats ) ) {
				$args['category'] = $cats;
			}
		}

		// Optional explicit product IDs.
		if ( '' !== trim( (string) $atts['ids'] ) ) {
			$ids = array_filter( array_map( 'absint', explode( ',', $atts['ids'] ) ) );
			if ( ! empty( $ids ) ) {
				$args['include'] = $ids;
			}
		}

		$products = wc_get_products( $args );

		if ( empty( $products ) ) {
			return '<p class="auctvibe-no-auctions">' . esc_html__( 'No auctions found.', 'auctionvibe-for-woocommerce' ) . '</p>';
		}

		// Ensure the badge/card styles and listing-timer script load even on a
		// plain page or post where auction cards would not normally appear.
		$public = new Public_Area\AUCTVIBE_Public_Product();
		$public->enqueue_public_styles();
		$public->enqueue_public_script();

		// Render through WooCommerce's loop for full theme + responsive support.
		wc_set_loop_prop( 'columns', $columns );
		wc_set_loop_prop( 'is_shortcode', true );
		wc_set_loop_prop( 'total', count( $products ) );

		ob_start();

		echo '<div class="auctvibe-auctions-shortcode woocommerce columns-' . esc_attr( (string) $columns ) . '">';
		woocommerce_product_loop_start();

		$original_post = $GLOBALS['post'];
		foreach ( $products as $product ) {
			$GLOBALS['post'] = get_post( $product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WooCommerce loop templates require the global post; restored below.
			setup_postdata( $GLOBALS['post'] );
			wc_get_template_part( 'content', 'product' );
		}
		$GLOBALS['post'] = $original_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the original global post after the loop.
		wp_reset_postdata();

		woocommerce_product_loop_end();
		echo '</div>';

		return ob_get_clean();
	}
}
