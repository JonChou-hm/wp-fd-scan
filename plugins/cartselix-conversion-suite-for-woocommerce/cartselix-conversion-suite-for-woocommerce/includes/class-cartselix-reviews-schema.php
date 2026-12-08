<?php
/**
 * Product Schema.org JSON-LD & CSV Review Importer.
 *
 * @package Cartselix_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cartselix_Reviews_Schema {

	/**
	 * Register frontend schema and admin AJAX importer hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'render_product_jsonld' ), 30 );
		add_action( 'wp_ajax_cartselix_import_reviews_csv', array( __CLASS__, 'ajax_import_reviews_csv' ) );
	}

	/**
	 * Injects compliant Product Schema.org JSON-LD on WooCommerce product pages.
	 * Strictly emits AggregateRating ONLY when approved product reviews actually exist.
	 */
	public static function render_product_jsonld() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$settings = cartselix_get_settings();
		if ( empty( $settings['features']['jsonld_rich_snippets'] ) ) {
			return;
		}
		$cartselix_product = isset( $GLOBALS['product'] ) && is_a( $GLOBALS['product'], 'WC_Product' )
			? $GLOBALS['product']
			: ( function_exists( 'wc_get_product' ) ? wc_get_product( get_queried_object_id() ) : null );
		if ( ! is_a( $cartselix_product, 'WC_Product' ) ) {
			return;
		}

		$real_count = (int) $cartselix_product->get_review_count();
		$avg        = (float) $cartselix_product->get_average_rating();
		$img_url    = $cartselix_product->get_image_id() ? wp_get_attachment_image_url( $cartselix_product->get_image_id(), 'full' ) : '';

		$schema = array(
			'@context'    => 'https://schema.org/',
			'@type'       => 'Product',
			'name'        => wp_strip_all_tags( $cartselix_product->get_name() ),
			'sku'         => $cartselix_product->get_sku() ? $cartselix_product->get_sku() : (string) $cartselix_product->get_id(),
			'description' => wp_strip_all_tags( $cartselix_product->get_short_description() ? $cartselix_product->get_short_description() : $cartselix_product->get_name() ),
			'brand'       => array(
				'@type' => 'Brand',
				'name'  => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			),
			'offers'      => array(
				'@type'           => 'Offer',
				'url'             => esc_url_raw( get_permalink( $cartselix_product->get_id() ) ),
				'priceCurrency'   => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
				'price'           => (string) $cartselix_product->get_price(),
				'priceValidUntil' => gmdate( 'Y-m-d', time() + ( 180 * DAY_IN_SECONDS ) ),
				'availability'    => $cartselix_product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
			),
		);

		if ( $img_url ) {
			$schema['image'] = array( esc_url_raw( $img_url ) );
		}

		if ( $real_count > 0 && $avg > 0 ) {
			$schema['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => number_format( $avg, 2, '.', '' ),
				'reviewCount' => (string) $real_count,
				'bestRating'  => '5',
				'worstRating' => '1',
			);
		}

		$json_ld = wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES );
		if ( $json_ld && function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag(
				$json_ld,
				array(
					'id'   => 'cartselix-wp-jsonld',
					'type' => 'application/ld+json',
				)
			);
		}
	}

	/**
	 * Imports external CSV reviews onto a WooCommerce product post strictly as unverified reviews.
	 * Never assigns WooCommerce verified-purchase status because CSV import does not confirm a store order.
	 */
	public static function ajax_import_reviews_csv() {
		check_ajax_referer( 'cartselix_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized request.', 'cartselix-conversion-suite-for-woocommerce' ) ), 403 );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$csv_raw    = isset( $_POST['csv_data'] ) ? sanitize_textarea_field( wp_unslash( $_POST['csv_data'] ) ) : '';
		if ( ! $product_id || 'product' !== get_post_type( $product_id ) || '' === trim( $csv_raw ) ) {
			wp_send_json_error( array( 'message' => __( 'Select a valid WooCommerce product and provide CSV rows.', 'cartselix-conversion-suite-for-woocommerce' ) ), 400 );
		}
		if ( strlen( $csv_raw ) > 262144 ) {
			wp_send_json_error( array( 'message' => __( 'CSV payload exceeds 256 KB safety limit.', 'cartselix-conversion-suite-for-woocommerce' ) ), 413 );
		}

		$lines    = preg_split( '/\r\n|\r|\n/', trim( $csv_raw ) );
		$imported = 0;
		foreach ( $lines as $idx => $line ) {
			if ( $imported >= 200 ) {
				break;
			}
			if ( 0 === $idx && false !== stripos( $line, 'author' ) ) {
				continue;
			}
			$cols = str_getcsv( $line );
			if ( count( $cols ) < 4 ) {
				continue;
			}
			$author = sanitize_text_field( $cols[0] );
			$rating = max( 1, min( 5, absint( $cols[1] ) ) );
			$title  = sanitize_text_field( $cols[2] );
			$body   = sanitize_textarea_field( $cols[3] );

			$comment_id = wp_insert_comment(
				array(
					'comment_post_ID'  => $product_id,
					'comment_author'   => $author ? $author : __( 'Guest Reviewer', 'cartselix-conversion-suite-for-woocommerce' ),
					'comment_content'  => trim( $title . ' — ' . $body ),
					'comment_type'     => 'review',
					'comment_approved' => 1,
				)
			);
			if ( $comment_id ) {
				update_comment_meta( $comment_id, 'rating', $rating );
				update_comment_meta( $comment_id, 'verified', 0 );
				update_comment_meta( $comment_id, '_cartselix_imported_review', 1 );
				++$imported;
			}
		}

		if ( $imported > 0 && class_exists( 'WC_Comments' ) && method_exists( 'WC_Comments', 'clear_transients' ) ) {
			WC_Comments::clear_transients( $product_id );
		}

		wp_send_json_success(
			array(
				'imported'        => $imported,
				'verified_status' => 'unverified',
			)
		);
	}
}
