<?php
/**
 * Lesuto Chameleon Commerce - first paint before the SDK loads
 *
 * What a module container shows between the HTML arriving and chameleon.js mounting:
 *   - product rows, grids and catalogs: skeleton cards sized to the reserved box, so the box
 *     never changes height (zero layout shift) and shoppers see shape instead of a blank;
 *   - header search: a real GET form to the search page (?q=, the SDK's own search param);
 *   - cart trigger: a plain link to the cart page.
 * The account menu already prints its Login link (Lesuto_Shortcodes::sdk_container).
 *
 * Containers that carry this markup are marked data-chm-host-placeholder. The SDK clears
 * that markup once, right before the module's first render (chameleon-modules
 * shared/host-placeholder.ts), so nothing is ever shown twice. Without JavaScript the form and
 * links keep working; skeletons fade out after a few seconds instead of shimmering forever.
 * No full-page loader: everything here sits inside its own module box.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_First_Paint {

    /** Data attribute the SDK clears before its first render. */
    const PLACEHOLDER_ATTR = 'data-chm-host-placeholder';

    /** Skeleton cards printed per box; the box clips what does not fit. */
    const SKELETON_CARDS = 8;

    /**
     * First-paint markup for a module container, or '' when the module has none.
     *
     * @param array<string, mixed> $atts       Resolved shortcode attributes.
     * @param string               $reserve_css The container's first-paint CSS (min-height reserve).
     */
    public static function render( string $module, array $atts, string $reserve_css ): string {
        if ( $module === 'cart-trigger' ) {
            return self::cart_link();
        }
        if ( $module === 'search' && self::is_bar_search( $atts ) ) {
            return self::search_form( $atts );
        }
        if ( in_array( $module, [ 'product-grid', 'product-slider', 'search' ], true ) ) {
            return self::skeleton( $module, $atts, $reserve_css );
        }
        return '';
    }

    /** Header / compact search bar (not the catalog search). */
    public static function is_bar_search( array $atts ): bool {
        $layout = strtolower( (string) ( $atts['layout'] ?? '' ) );
        $header = strtolower( (string) ( $atts['header'] ?? '' ) );
        return in_array( $layout, [ 'compact', 'header' ], true ) || in_array( $header, [ 'true', '1', 'yes', 'inline' ], true );
    }

    private static function routing( string $key, string $fallback ): string {
        $routing = class_exists( 'Lesuto_Chameleon_Commerce' ) ? Lesuto_Chameleon_Commerce::sdk_routing() : [];
        $path    = (string) ( $routing[ $key ] ?? '' );
        return $path !== '' ? $path : $fallback;
    }

    private static function cart_link(): string {
        $href = self::routing( 'cart-page', '/cart' );
        return '<a class="lcc-cart-ssr" href="' . esc_url( user_trailingslashit( $href ) ) . '" aria-label="' . esc_attr__( 'Cart', 'lesuto-chameleon-commerce' ) . '">'
            . '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg></a>';
    }

    private static function search_form( array $atts ): string {
        $action = trim( (string) ( $atts['results_url'] ?? '' ) );
        if ( $action === '' || ! preg_match( '#^/(?!/)#', $action ) ) {
            $action = self::routing( 'search-page', '/search' );
        }
        // Site paths from sdk_routing() already carry any WordPress subdirectory.
        $action      = user_trailingslashit( (string) strtok( $action, '?#' ) );
        $placeholder = trim( (string) ( $atts['placeholder'] ?? '' ) );
        if ( $placeholder === '' ) {
            $placeholder = __( 'Search products', 'lesuto-chameleon-commerce' );
        }
        return '<form class="lcc-search-ssr" role="search" method="get" action="' . esc_url( $action ) . '">'
            . '<input type="search" name="q" placeholder="' . esc_attr( $placeholder ) . '" aria-label="' . esc_attr__( 'Search', 'lesuto-chameleon-commerce' ) . '" />'
            . '<button type="submit">' . esc_html__( 'Search', 'lesuto-chameleon-commerce' ) . '</button>'
            . '</form>';
    }

    /**
     * Skeleton cards inside the reserved box. Only when the box has a reserved height: the
     * skeleton takes exactly that height (per band, same CSS variables), so it can never push
     * the page.
     */
    private static function skeleton( string $module, array $atts, string $reserve_css ): string {
        if ( ! preg_match( '/(?:^|;)min-height:\s*([0-9.]+(?:px|vh|rem|em))\s*;/', $reserve_css, $m ) ) {
            return '';
        }
        $layout = strtolower( (string) ( $atts['layout'] ?? $atts['variant'] ?? '' ) );
        $row    = $module === 'product-slider' && ! in_array( $layout, [ 'grid', 'magazine-grid' ], true );
        $class  = 'lcc-skeleton ' . ( $row ? 'lcc-skeleton--row' : 'lcc-skeleton--grid' );
        $cards  = str_repeat( '<span class="lcc-skeleton-card"></span>', self::SKELETON_CARDS );
        return '<div class="' . esc_attr( $class ) . '" style="--lcc-skeleton-h:' . esc_attr( $m[1] ) . '" aria-hidden="true">' . $cards . '</div>';
    }
}
