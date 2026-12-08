<?php
/**
 * Keeps a plain copy of builder pages in post_content.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Seo;

use Hosturia\Builder\Document\Document;
use Hosturia\Builder\Rendering\Renderer;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Builder pages are stored in their own table, so WordPress itself would see
 * an empty post. After every save, a simple HTML copy (headings,
 * paragraphs, links, images, lists) goes into post_content:
 * - SEO plugins (Yoast, Rank Math) analyse the real text;
 * - WordPress search finds the page;
 * - the page still reads well if the builder is ever deactivated.
 *
 * Visitors never see this copy while the builder is active.
 */
final class PlainContent {

	private const ALLOWED = array(
		'h1'         => array(),
		'h2'         => array(),
		'h3'         => array(),
		'h4'         => array(),
		'h5'         => array(),
		'h6'         => array(),
		'p'          => array(),
		'br'         => array(),
		'strong'     => array(),
		'em'         => array(),
		'ul'         => array(),
		'ol'         => array(),
		'li'         => array(),
		'blockquote' => array(),
		'figure'     => array(),
		'figcaption' => array(),
		'a'          => array( 'href' => true ),
		'img'        => array(
			'src'    => true,
			'alt'    => true,
			'width'  => true,
			'height' => true,
		),
	);

	/**
	 * Constructor.
	 *
	 * @param \Closure $renderer Returns the Renderer.
	 */
	public function __construct( private readonly \Closure $renderer ) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'hosturia_builder/document/saved', array( $this, 'update' ), 10, 2 );
	}

	/**
	 * Write the plain copy of a saved page (not for templates).
	 *
	 * @param int      $post_id  Post id.
	 * @param Document $document Saved document.
	 */
	public function update( int $post_id, Document $document ): void {
		if ( get_post_type( $post_id ) === TemplatePostType::name() || self::is_protected_page( $post_id ) ) {
			return;
		}

		$plain = self::from_html( ( $this->renderer )()->render_document( $document, $post_id ) );

		/**
		 * Change the plain copy written to post_content.
		 *
		 * @param string $plain   Plain HTML.
		 * @param int    $post_id Post id.
		 */
		$plain = (string) apply_filters( 'hosturia_builder/plain_content', $plain, $post_id );

		global $wpdb;
		// A direct update: no revision, no save hooks running again, no change to the modified date.
		$wpdb->update( $wpdb->posts, array( 'post_content' => $plain ), array( 'ID' => $post_id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Cleared below.
		clean_post_cache( $post_id );
	}

	/**
	 * WooCommerce reads the content of its shop, cart, checkout and account
	 * pages (for example to know whether the cart block is used), so those
	 * pages keep their content. The filter can protect more pages.
	 *
	 * @param int $post_id Post id.
	 */
	private static function is_protected_page( int $post_id ): bool {
		$protected = array();
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
				$protected[] = (int) wc_get_page_id( $page );
			}
		}

		/**
		 * Whether a builder page keeps its own post_content (no plain copy).
		 *
		 * @param bool $keep    Default: true for WooCommerce's special pages.
		 * @param int  $post_id Post id.
		 */
		return (bool) apply_filters( 'hosturia_builder/keep_post_content', in_array( $post_id, $protected, true ), $post_id );
	}

	/**
	 * Simple, clean HTML from rendered builder HTML.
	 *
	 * @param string $html Rendered HTML.
	 */
	public static function from_html( string $html ): string {
		// Scripts, styles, icons, forms and navigation (menus, breadcrumbs) are not page content.
		$html = (string) preg_replace( '#<(script|style|svg|template|noscript|form|select|button|iframe|nav)\b[^>]*>.*?</\1>#is', '', $html );
		$html = wp_kses( $html, self::ALLOWED );

		// One block element per line, no empty paragraphs.
		$html = (string) preg_replace( '#<p>\s*</p>#', '', $html );
		$html = (string) preg_replace( '#\s*(</(?:h[1-6]|p|li|ul|ol|blockquote|figure)>)\s*#', "$1\n", $html );
		$html = (string) preg_replace( "/[ \t]+/", ' ', $html );
		$html = (string) preg_replace( "/\n{2,}/", "\n", $html );

		return trim( $html );
	}
}
