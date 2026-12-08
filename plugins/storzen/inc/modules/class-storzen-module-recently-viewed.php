<?php
/**
 * Storzen Module — Recently Viewed Products
 *
 * Tracks recently viewed products in a browser cookie.
 * Optionally renders a sitewide "Recently Viewed" bar at the
 * bottom of product pages. Zero database writes.
 *
 * Cookie: storzen_recently_viewed
 * Format: comma-separated product IDs, most-recent first.
 *
 * @package storzen
 * @since   1.1.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Storzen_Module_Recently_Viewed' ) ) {

	class Storzen_Module_Recently_Viewed {

		const COOKIE = 'storzen_recently_viewed';

		public function __construct() {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
			add_action( 'woocommerce_after_single_product', array( $this, 'render_bar' ), 20 );
		}

		private function s( $key ) {
			return storzen_module_setting( 'recently_viewed', $key );
		}

		public function enqueue_assets() {
			if ( ! function_exists( 'is_product' ) || ! is_product() ) {
				return;
			}
			wp_enqueue_script(
				'storzen-recently-viewed',
				STORZEN_ROOT_URL . 'assets/js/modules/recently-viewed.js',
				array(),
				STORZEN_VERSION,
				true
			);
			wp_localize_script( 'storzen-recently-viewed', 'szRecentlyViewed', array(
				'productId'  => get_the_ID(),
				'cookieName' => self::COOKIE,
				'maxItems'   => (int) ( $this->s( 'max_items' ) ?: 12 ),
				'cookieDays' => (int) ( $this->s( 'cookie_days' ) ?: 30 ),
			) );
		}

		public function render_bar() {
			if ( 'yes' !== (string) $this->s( 'show_bar' ) ) {
				return;
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( ! isset( $_COOKIE[ self::COOKIE ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- boolean presence check; value not used here
				return;
			}

			$raw = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
			$ids = array_filter( array_map( 'absint', explode( ',', $raw ) ) );
			$ids = array_diff( $ids, array( (int) get_the_ID() ) );
			$ids = array_slice( array_values( $ids ), 0, (int) ( $this->s( 'max_items' ) ?: 6 ) );

			if ( empty( $ids ) ) {
				return;
			}

			$products = wc_get_products( array(
				'include' => $ids,
				'limit'   => count( $ids ),
				'status'  => 'publish',
				'return'  => 'objects',
			) );

			if ( empty( $products ) ) {
				return;
			}

			$title = $this->s( 'bar_title' ) ?: __( 'Recently Viewed', 'storzen' );

			wp_enqueue_style(
				'storzen-recently-viewed',
				STORZEN_ROOT_URL . 'assets/css/modules/recently-viewed.css',
				array(),
				STORZEN_VERSION
			);

			echo '<section class="sz-recently-viewed-bar">';
			printf( '<h3 class="sz-rv-bar-title">%s</h3>', esc_html( $title ) );
			echo '<div class="sz-rv-bar-scroll">';

			// Keep original view order
			$keyed = array();
			foreach ( $products as $p ) { $keyed[ $p->get_id() ] = $p; }
			foreach ( $ids as $id ) {
				if ( ! isset( $keyed[ $id ] ) ) { continue; }
				$p      = $keyed[ $id ];
				$img_id = $p->get_image_id();
				$img    = $img_id
					? wp_get_attachment_image( $img_id, 'woocommerce_thumbnail', false, array( 'loading' => 'lazy' ) )
					: wc_placeholder_img( 'woocommerce_thumbnail' );

				echo '<div class="sz-rv-bar-item">';
				printf( '<a href="%s">%s</a>', esc_url( get_permalink( $p->get_id() ) ), wp_kses_post( $img ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post() applied to attachment image HTML
				printf( '<a href="%s" class="sz-rv-bar-name">%s</a>', esc_url( get_permalink( $p->get_id() ) ), esc_html( $p->get_name() ) );
				printf( '<div class="sz-rv-bar-price">%s</div>', wp_kses_post( $p->get_price_html() ) );
				echo '</div>';
			}

			echo '</div></section>';
		}
	}
}
