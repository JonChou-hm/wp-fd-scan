<?php
/**
 * DS Mobile Menu — Navigation Bar HTML Renderer
 *
 * Fetches stored menu items, resolves dynamic URL tokens, sorts and filters
 * items, then loads the active layout template to produce the final HTML.
 * All output is strictly escaped per WordPress coding standards.
 *
 * Template override: themes may place custom templates at
 * {theme}/devstack-mobile-menu/frontend/nav-bar.php
 * {theme}/devstack-mobile-menu/frontend/menu-item.php
 *
 * @package DSMobileMenu\Core
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Core;

defined( 'ABSPATH' ) || exit;

use DSMobileMenu\Contracts\RendererInterface;

/**
 * HTML renderer for the navigation bar.
 *
 * @package DSMobileMenu\Core
 * @since   1.0.0
 */
class Renderer implements RendererInterface {

	/**
	 * Visibility evaluator.
	 *
	 * @since 1.0.0
	 * @var   Visibility
	 */
	private Visibility $visibility;

	/**
	 * Style generator.
	 *
	 * @since 1.0.0
	 * @var   StyleGenerator
	 */
	private StyleGenerator $style_gen;

	/**
	 * Allowed layout slugs.
	 *
	 * @since 1.0.0
	 * @var   string[]
	 */
	private const ALLOWED_LAYOUTS = array(
		'minimal',
		'modern',
		'glassmorphism',
		'floating',
		'center-fab',
		'premium-app',
	);

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Visibility     $visibility Visibility evaluator.
	 * @param StyleGenerator $style_gen  Style generator.
	 */
	public function __construct( Visibility $visibility, StyleGenerator $style_gen ) {
		$this->visibility = $visibility;
		$this->style_gen  = $style_gen;
	}

	/**
	 * {@inheritdoc}
	 *
	 * @since  1.0.0
	 * @return string Rendered HTML, or empty string when nothing should be output.
	 */
	public function render(): string {
		$items  = $this->get_menu_items();
		$layout = $this->get_active_layout();

		if ( empty( $items ) ) {
			return '';
		}

		ob_start();
		$this->load_template( $items, $layout );
		return (string) ob_get_clean();
	}

	// ---------------------------------------------------------------------------
	// Menu item helpers
	// ---------------------------------------------------------------------------

	/**
	 * Retrieve, filter, sort, and resolve the menu items for the current context.
	 *
	 * @since  1.0.0
	 * @return array<int, array<string, mixed>>
	 */
	private function get_menu_items(): array {
		$raw_items = (array) get_option( 'dsmm_menu_items', array() );

		// Keep only enabled items.
		$items = array_filter(
			$raw_items,
			static fn( array $item ): bool => ! empty( $item['enabled'] )
		);

		// Sort by the `order` field ascending.
		usort(
			$items,
			static fn( array $a, array $b ): int => ( (int) ( $a['order'] ?? 0 ) ) <=> ( (int) ( $b['order'] ?? 0 ) )
		);

		// Resolve dynamic URL tokens.
		$items = array_map( array( $this, 'resolve_item_urls' ), $items );

		/**
		 * Filter the menu items array before rendering.
		 *
		 * Allows third-party code to add, remove, or modify items.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int, array<string, mixed>> $items Prepared menu items.
		 */
		return (array) apply_filters( 'dsmm_menu_items', array_values( $items ) );
	}

	/**
	 * Replace URL token placeholders with real resolved URLs.
	 *
	 * Tokens are resolved at render time so URLs are always correct after
	 * domain migrations or WooCommerce page changes.
	 *
	 * @since  1.0.0
	 *
	 * @param  array<string, mixed> $item Raw menu item.
	 * @return array<string, mixed> Item with resolved URL.
	 */
	private function resolve_item_urls( array $item ): array {
		$url_type = (string) ( $item['url_type'] ?? 'custom' );
		$url      = (string) ( $item['url'] ?? '' );

		// Clean up broken tokens caused by esc_url_raw() on legacy saves.
		if ( str_contains( $url, 'http://{' ) ) {
			$url = str_replace( 'http://{', '{', $url );
		}
		
		$legacy_tokens = array( 'home_url', 'search_url', 'blog_url', 'account_url', 'cart_url', 'shop_url', 'checkout_url', 'wishlist_url' );
		foreach ( $legacy_tokens as $token ) {
			if ( $url === "http://$token" || $url === "https://$token" || $url === $token ) {
				$url = "{{$token}}";
			}
		}

		// If URL is empty, or it's just a blank scheme, fetch based on url_type.
		if ( empty( $url ) || $url === 'http://' || $url === 'https://' ) {
			$blog_page_id = (int) get_option( 'page_for_posts' );
			$blog_url     = $blog_page_id ? get_permalink( $blog_page_id ) : home_url( '/blog/' );

			switch ( $url_type ) {
				case 'home':
					$url = home_url( '/' );
					break;
				case 'blog':
					$url = (string) $blog_url;
					break;
				case 'search':
					$url = home_url( '/?s=' );
					break;
				case 'account':
				case 'wc-account':
					$url = class_exists( 'WooCommerce' ) ? (string) wc_get_page_permalink( 'myaccount' ) : $this->get_page_url_by_title( 'My Account', 'Account' );
					break;
				case 'wc-shop':
					$url = class_exists( 'WooCommerce' ) ? (string) wc_get_page_permalink( 'shop' ) : $this->get_page_url_by_title( 'Shop', 'Store' );
					break;
				case 'wc-cart':
					$url = class_exists( 'WooCommerce' ) ? wc_get_cart_url() : $this->get_page_url_by_title( 'Cart' );
					break;
				case 'wc-checkout':
					$url = class_exists( 'WooCommerce' ) ? wc_get_checkout_url() : $this->get_page_url_by_title( 'Checkout' );
					break;
				case 'wc-wishlist':
					$url = class_exists( 'YITH_WCWL' ) ? YITH_WCWL()->get_wishlist_url() : $this->get_page_url_by_title( 'Wishlist' );
					break;
				default:
					break;
			}
		}

		// Resolve legacy {} tokens in the manually provided URL.
		if ( str_contains( $url, '{' ) ) {
			$blog_page_id = (int) get_option( 'page_for_posts' );
			$blog_url     = $blog_page_id ? get_permalink( $blog_page_id ) : home_url( '/blog/' );

			$tokens = array(
				'{home_url}'     => home_url( '/' ),
				'{search_url}'   => home_url( '/?s=' ),
				'{blog_url}'     => (string) $blog_url,
				'{account_url}'  => class_exists( 'WooCommerce' ) ? (string) wc_get_page_permalink( 'myaccount' ) : $this->get_page_url_by_title( 'My Account', 'Account' ),
				'{cart_url}'     => class_exists( 'WooCommerce' ) ? wc_get_cart_url() : $this->get_page_url_by_title( 'Cart' ),
				'{shop_url}'     => class_exists( 'WooCommerce' ) ? (string) wc_get_page_permalink( 'shop' ) : $this->get_page_url_by_title( 'Shop', 'Store' ),
				'{checkout_url}' => class_exists( 'WooCommerce' ) ? wc_get_checkout_url() : $this->get_page_url_by_title( 'Checkout' ),
				'{wishlist_url}' => class_exists( 'YITH_WCWL' ) ? YITH_WCWL()->get_wishlist_url() : $this->get_page_url_by_title( 'Wishlist' ),
			);
			$url = str_replace( array_keys( $tokens ), array_values( $tokens ), $url );
			
			// Clean up doubled schemas (e.g. if token resolved to https:// inside an http:// wrapper).
			$url = str_replace( array( 'http://https://', 'http://http://', 'https://https://' ), array( 'https://', 'http://', 'https://' ), $url );
		}

		$item['url'] = $url;
		return $item;
	}

	/**
	 * Attempt to find a page URL by its title. Fallback to slug.
	 *
	 * @since  1.0.0
	 *
	 * @param  string ...$titles Page titles to look for.
	 * @return string Resolved URL.
	 */
	private function get_page_url_by_title( string ...$titles ): string {
		foreach ( $titles as $title ) {
			$query = new \WP_Query(
				array(
					'post_type'              => 'page',
					'title'                  => $title,
					'posts_per_page'         => 1,
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'update_post_meta_cache' => false,
					'orderby'                => 'post_date',
					'order'                  => 'ASC',
				)
			);

			if ( $query->have_posts() ) {
				$permalink = get_permalink( $query->posts[0]->ID );
				if ( $permalink ) {
					return $permalink;
				}
			}
		}

		// Fallback to home url with slugified first title.
		return home_url( '/' . sanitize_title( $titles[0] ) . '/' );
	}

	/**
	 * Retrieve the active layout slug (validated against the allowed list).
	 *
	 * @since  1.0.0
	 * @return string
	 */
	private function get_active_layout(): string {
		$layout = sanitize_key( (string) get_option( 'dsmm_active_layout', 'modern' ) );

		if ( ! in_array( $layout, self::ALLOWED_LAYOUTS, true ) ) {
			$layout = 'modern';
		}

		/**
		 * Filter the active layout slug.
		 *
		 * @since 1.0.0
		 *
		 * @param string $layout The active layout slug.
		 */
		return (string) apply_filters( 'dsmm_layout', $layout );
	}

	// ---------------------------------------------------------------------------
	// Template loading
	// ---------------------------------------------------------------------------

	/**
	 * Load the nav bar template for the current layout.
	 *
	 * Checks for a theme override first; falls back to the plugin template.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $items  Prepared menu items.
	 * @param string                           $layout Active layout slug.
	 */
	private function load_template( array $items, string $layout ): void {
		$renderer = $this; // Make $this accessible inside the template.

		$theme_tpl  = locate_template( 'devstack-mobile-menu/frontend/nav-bar.php' );
		$plugin_tpl = DSMM_TEMPLATES_PATH . 'frontend/nav-bar.php';
		$template   = $theme_tpl ?: $plugin_tpl;

		if ( file_exists( $template ) ) {
			include $template;
		}
	}

	/**
	 * Render a single menu item partial.
	 *
	 * Called from within the nav-bar.php template for each item.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $item      Menu item data.
	 * @param bool                 $is_active Whether this item represents the current page.
	 */
	public function render_item( array $item, bool $is_active = false ): void {
		$renderer   = $this;
		$theme_tpl  = locate_template( 'devstack-mobile-menu/frontend/menu-item.php' );
		$plugin_tpl = DSMM_TEMPLATES_PATH . 'frontend/menu-item.php';
		$template   = $theme_tpl ?: $plugin_tpl;

		if ( file_exists( $template ) ) {
			include $template;
		}
	}

	// ---------------------------------------------------------------------------
	// Public helpers (used by templates)
	// ---------------------------------------------------------------------------

	/**
	 * Determine whether a given URL matches the current page URL.
	 *
	 * @since  1.0.0
	 *
	 * @param  string $url The URL to check.
	 * @return bool
	 */
	public function is_current_url( string $url ): bool {
		if ( empty( $url ) ) {
			return false;
		}

		global $wp;
		$current = trailingslashit( home_url( add_query_arg( array(), $wp->request ) ) );

		return trailingslashit( $url ) === $current;
	}

	/**
	 * Build the space-separated CSS class string for the nav wrapper.
	 *
	 * @since  1.0.0
	 *
	 * @param  string $layout Active layout slug.
	 * @return string
	 */
	public function get_nav_classes( string $layout ): string {
		$classes = array(
			'dsmm-nav',
			'dsmm-layout-' . sanitize_html_class( $layout ),
		);

		if ( is_rtl() ) {
			$classes[] = 'dsmm-rtl';
		}

		/**
		 * Filter the nav wrapper CSS classes.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $classes Array of class names.
		 */
		$classes = (array) apply_filters( 'dsmm_nav_classes', $classes );

		return implode( ' ', array_map( 'sanitize_html_class', $classes ) );
	}

	/**
	 * Build the escaped HTML for a menu item's icon.
	 *
	 * Supports Dashicons, Font Awesome, and inline SVG.
	 * All output is escaped before being returned.
	 *
	 * @since  1.0.0
	 *
	 * @param  array<string, mixed> $item Menu item data.
	 * @return string Escaped icon HTML.
	 */
	public function get_icon_html( array $item ): string {
		$icon_type = sanitize_key( (string) ( $item['icon_type'] ?? 'dashicons' ) );
		$icon_size = absint( $item['icon_size'] ?? 24 );

		switch ( $icon_type ) {

			case 'dashicons':
				$icon_class = sanitize_html_class( (string) ( $item['icon'] ?? 'dashicons-star-filled' ) );
				return sprintf(
					'<span class="dsmm-icon dashicons %s" aria-hidden="true" style="font-size:%2$dpx;width:%2$dpx;height:%2$dpx;line-height:%2$dpx;"></span>',
					esc_attr( $icon_class ),
					$icon_size
				);

			case 'fontawesome':
				$fa_class = sanitize_text_field( (string) ( $item['icon'] ?? 'fas fa-home' ) );
				return sprintf(
					'<span class="dsmm-icon %s" aria-hidden="true" style="font-size:%dpx;"></span>',
					esc_attr( $fa_class ),
					$icon_size
				);

			case 'svg':
				$svg_tags = $this->get_svg_allowed_tags();
				$svg      = wp_kses( (string) ( $item['custom_svg'] ?? '' ), $svg_tags );
				return '<span class="dsmm-icon dsmm-icon--svg" aria-hidden="true">' . $svg . '</span>';

			default:
				return '';
		}
	}

	/**
	 * Allowed HTML tags/attributes for SVG sanitization (wp_kses).
	 *
	 * @since  1.0.0
	 * @return array<string, array<string, bool>>
	 */
	private function get_svg_allowed_tags(): array {
		return array(
			'svg'      => array( 'xmlns' => true, 'viewBox' => true, 'width' => true, 'height' => true, 'fill' => true, 'class' => true, 'aria-hidden' => true, 'focusable' => true, 'role' => true ),
			'path'     => array( 'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'fill-rule' => true, 'clip-rule' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true ),
			'circle'   => array( 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ),
			'rect'     => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true ),
			'line'     => array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true, 'stroke-width' => true ),
			'polyline' => array( 'points' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ),
			'polygon'  => array( 'points' => true, 'fill' => true, 'stroke' => true ),
			'g'        => array( 'fill' => true, 'stroke' => true, 'transform' => true ),
			'defs'     => array(),
			'title'    => array(),
		);
	}
}

