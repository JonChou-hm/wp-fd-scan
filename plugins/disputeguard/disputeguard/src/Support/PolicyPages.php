<?php
/**
 * WooCommerce terms and refund policy pages.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves and extracts text from the store's policy pages.
 */
class PolicyPages {

	/**
	 * Terms and conditions page id (0 when not configured).
	 */
	public function terms_page_id(): int {
		if ( function_exists( 'wc_terms_and_conditions_page_id' ) ) {
			return (int) wc_terms_and_conditions_page_id();
		}
		return (int) get_option( 'woocommerce_terms_page_id', 0 );
	}

	/**
	 * Refund and returns policy page id (0 when not configured).
	 */
	public function refund_page_id(): int {
		return (int) get_option( 'woocommerce_refund_returns_page_id', 0 );
	}

	/**
	 * Published page or null.
	 *
	 * @param int $page_id Page id.
	 * @return \WP_Post|object|null
	 */
	public function page( int $page_id ) {
		if ( $page_id <= 0 ) {
			return null;
		}
		$post = get_post( $page_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return null;
		}
		return $post;
	}

	/**
	 * Permalink of a published page.
	 *
	 * @param int $page_id Page id.
	 */
	public function url( int $page_id ): ?string {
		if ( null === $this->page( $page_id ) ) {
			return null;
		}
		$url = get_permalink( $page_id );
		return is_string( $url ) && '' !== $url ? $url : null;
	}

	/**
	 * Version marker for a page: its last-modified time (UTC ISO-8601).
	 *
	 * @param int $page_id Page id.
	 */
	public function version( int $page_id ): ?string {
		$page = $this->page( $page_id );
		return null === $page ? null : Dates::iso( (string) $page->post_modified_gmt );
	}

	/**
	 * Plain-text page content, truncated at a word boundary with a link to the full page.
	 *
	 * @param int $page_id Page id.
	 * @param int $max     Maximum characters.
	 */
	public function text( int $page_id, int $max ): ?string {
		$page = $this->page( $page_id );
		if ( null === $page ) {
			return null;
		}

		$text = Text::plain( (string) $page->post_content );
		if ( '' === $text ) {
			return null;
		}

		$url    = $this->url( $page_id );
		$footer = null !== $url ? "\n\n" . sprintf( 'Full policy: %s', $url ) : '';

		if ( Text::length( $text ) > $max - Text::length( $footer ) ) {
			$text = Text::truncate( $text, max( 200, $max - Text::length( $footer ) ), ' […]' );
		}

		return $text . $footer;
	}
}
