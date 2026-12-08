<?php
/**
 * Heuristic WooCommerce visibility checks.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scans store-related content visibility signals.
 */
final class Content_Visibility_Scanner_WooCommerce implements Content_Visibility_Scanner_Provider_Interface {

	public function process_posts_batch( array $settings, array $posts, array &$carry ): void {
		if ( ! Content_Visibility_Scan_Signals::is_woocommerce_active() ) {
			return;
		}

		$threshold = absint( $settings['thin_product_word_threshold'] );

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post || 'product' !== $post->post_type ) {
				continue;
			}

			$content = strtolower( $post->post_content . ' ' . $post->post_excerpt );
			if ( str_contains( $content, 'faq' ) || str_contains( $content, 'frequently asked' ) ) {
				++$carry['store']['product_faq_count'];
				$carry['affected']['product_faqs_detected'][ $post->ID ] = true;
			}

			$words = str_word_count( wp_strip_all_tags( $post->post_content . ' ' . $post->post_excerpt ) );
			if ( $words < $threshold ) {
				++$carry['store']['thin_products'];
				$carry['affected']['store_content_gaps'][ $post->ID ] = true;
			}
		}
	}

	public function process_media_batch( array $settings, array $media, array &$carry ): void {
		unset( $settings, $media, $carry );
	}

	public function finalize( array $settings, array $carry ): array {
		unset( $settings );

		if ( ! Content_Visibility_Scan_Signals::is_woocommerce_active() ) {
			return array();
		}

		$findings = array();

		$product_count = self::count_published_products();
		if ( $product_count > 0 ) {
			$findings[] = self::finding(
				'product_pages_detected',
				'product_pages_detected',
				__( 'WooCommerce product pages detected', 'content-publicity' ),
				sprintf(
					/* translators: %d: number of published product pages */
					_n(
						'%d published product page is available to visitors and crawlers.',
						'%d published product pages are available to visitors and crawlers.',
						$product_count,
						'content-publicity'
					),
					$product_count
				),
				'info'
			);
		}

		if ( self::has_cart_page() ) {
			$findings[] = self::finding(
				'cart_pages_detected',
				'cart_pages_detected',
				__( 'Cart page detected', 'content-publicity' ),
				__( 'A WooCommerce cart page is configured on this site.', 'content-publicity' ),
				'info'
			);
		}

		if ( self::has_checkout_page() ) {
			$findings[] = self::finding(
				'checkout_content_detected',
				'checkout_content_detected',
				__( 'Checkout page detected', 'content-publicity' ),
				__( 'A WooCommerce checkout page is configured on this site.', 'content-publicity' ),
				'info'
			);
		}

		if ( $carry['store']['product_faq_count'] > 0 ) {
			$count      = (int) $carry['store']['product_faq_count'];
			$findings[] = self::finding(
				'product_faqs_detected',
				'product_faqs_detected',
				__( 'Product FAQ-style content detected', 'content-publicity' ),
				sprintf(
					/* translators: %d: number of products with FAQ-style content */
					_n(
						'%d product includes FAQ-style content.',
						'%d products include FAQ-style content.',
						$count,
						'content-publicity'
					),
					$count
				),
				'info'
			);
		}

		if ( $carry['store']['thin_products'] > 0 ) {
			$count      = (int) $carry['store']['thin_products'];
			$findings[] = self::finding(
				'store_content_gaps',
				'store_content_gaps',
				__( 'Some product pages have thin store content', 'content-publicity' ),
				sprintf(
					/* translators: %d: number of product pages with thin descriptions */
					_n(
						'%d product page has a short description that may not fully explain the item to visitors or crawlers.',
						'%d product pages have short descriptions that may not fully explain items to visitors or crawlers.',
						$count,
						'content-publicity'
					),
					$count
				),
				'medium',
				array( 'products_affected' => $count )
			);
		}

		return $findings;
	}

	private static function count_published_products(): int {
		$counts = wp_count_posts( 'product' );
		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	private static function has_cart_page(): bool {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return false;
		}

		$page_id = wc_get_page_id( 'cart' );
		return $page_id > 0 && 'publish' === get_post_status( $page_id );
	}

	private static function has_checkout_page(): bool {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return false;
		}

		$page_id = wc_get_page_id( 'checkout' );
		return $page_id > 0 && 'publish' === get_post_status( $page_id );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function finding(
		string $id,
		string $flag,
		string $title,
		string $description,
		string $severity,
		array $meta = array()
	): array {
		return array(
			'id'          => $id,
			'flag'        => $flag,
			'category'    => 'store',
			'title'       => $title,
			'description' => $description,
			'severity'    => $severity,
			'meta'        => $meta,
			'source'      => 'heuristic',
		);
	}
}
