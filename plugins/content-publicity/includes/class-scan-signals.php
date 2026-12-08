<?php
/**
 * Scan signal API — stores and exposes normalized visibility flags.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalized scan flags consumed by the recommendations engine.
 */
final class Content_Visibility_Scan_Signals {

	public const OPTION_KEY = 'content_visibility_scan_signals';

	/**
	 * All supported signal identifiers.
	 *
	 * @return list<string>
	 */
	public static function supported_flags(): array {
		return array(
			'missing_faqs',
			'weak_support_content',
			'repeated_buyer_questions',
			'product_questions',
			'visitor_answer_gaps',
			'performance_visibility',
			'heavy_pages',
			'slow_content',
			'large_media',
			'render_blocking_assets',
			'crawl_accessibility_page_weight',
			'product_pages_detected',
			'checkout_content_detected',
			'cart_pages_detected',
			'product_faqs_detected',
			'store_content_gaps',
		);
	}

	/**
	 * Human-readable labels for admin UI.
	 *
	 * @return array<string, string>
	 */
	public static function get_flag_labels(): array {
		return array(
			'missing_faqs'                    => __( 'Missing FAQs', 'content-publicity' ),
			'weak_support_content'            => __( 'Weak support content', 'content-publicity' ),
			'repeated_buyer_questions'        => __( 'Repeated buyer questions', 'content-publicity' ),
			'product_questions'               => __( 'Product questions', 'content-publicity' ),
			'visitor_answer_gaps'             => __( 'Visitor answer gaps', 'content-publicity' ),
			'performance_visibility'          => __( 'Performance visibility issues', 'content-publicity' ),
			'heavy_pages'                     => __( 'Heavy pages', 'content-publicity' ),
			'slow_content'                    => __( 'Slow-loading content patterns', 'content-publicity' ),
			'large_media'                     => __( 'Large media files', 'content-publicity' ),
			'render_blocking_assets'          => __( 'Render-blocking assets', 'content-publicity' ),
			'crawl_accessibility_page_weight' => __( 'Crawl accessibility / page weight', 'content-publicity' ),
			'product_pages_detected'          => __( 'Product pages detected', 'content-publicity' ),
			'checkout_content_detected'       => __( 'Checkout content detected', 'content-publicity' ),
			'cart_pages_detected'             => __( 'Cart pages detected', 'content-publicity' ),
			'product_faqs_detected'           => __( 'Product FAQs detected', 'content-publicity' ),
			'store_content_gaps'              => __( 'Store content gaps', 'content-publicity' ),
		);
	}

	/**
	 * @return array<string, string>
	 */
	public static function get_category_labels(): array {
		return array(
			'content'     => __( 'Content & support', 'content-publicity' ),
			'performance' => __( 'Performance', 'content-publicity' ),
			'store'       => __( 'Store', 'content-publicity' ),
		);
	}

	/**
	 * Returns persisted scan flags from the most recent scan.
	 *
	 * @return list<string>
	 */
	public static function get_flags(): array {
		$stored = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		return self::sanitize_flags( $stored );
	}

	/**
	 * @param list<string> $flags Signal identifiers.
	 * @return list<string>
	 */
	public static function sanitize_flags( array $flags ): array {
		$allowed   = array_flip( self::supported_flags() );
		$sanitized = array();

		foreach ( $flags as $flag ) {
			if ( is_string( $flag ) && isset( $allowed[ $flag ] ) ) {
				$sanitized[] = $flag;
			}
		}

		return array_values( array_unique( $sanitized ) );
	}

	/**
	 * Persists scan flags.
	 *
	 * @param list<string> $flags Signal identifiers.
	 */
	public static function set_flags( array $flags ): void {
		update_option( self::OPTION_KEY, self::sanitize_flags( $flags ), false );
	}

	/**
	 * Whether WooCommerce is active on the site.
	 */
	public static function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Clears stored scan flags.
	 */
	public static function clear_flags(): void {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * @param string $flag Flag identifier.
	 */
	public static function get_flag_label( string $flag ): string {
		$labels = self::get_flag_labels();
		return $labels[ $flag ] ?? $flag;
	}
}
