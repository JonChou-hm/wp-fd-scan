<?php
/**
 * GreenOrbStatistics_PageType
 *
 * Detects the current page type for tracking purposes and provides helpers
 * for converting page_type identifiers to human-readable labels and URLs.
 *
 * Singular content (posts, pages, CPTs) uses page_type = 'single' with a
 * real post_id.  Non-singular content (archives, search, blog index) uses
 * page_type = a descriptive identifier with post_id = 0.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_PageType {

    /**
     * Detect the current front-end page and return its tracking identifiers.
     *
     * @return array|null  ['post_id' => int, 'page_type' => string] or null for non-trackable pages.
     */
    public static function detect(): ?array {
        if ( is_admin() ) return null;

        if ( is_404() ) {
            return array( 'post_id' => 0, 'page_type' => '404' );
        }

        // Singular content — posts, pages, CPTs, static front page
        if ( is_singular() ) {
            $post_id = get_queried_object_id();
            return $post_id ? array( 'post_id' => $post_id, 'page_type' => 'single' ) : null;
        }

        // Blog posts index (or front page set to "Your latest posts")
        if ( is_home() ) {
            return array( 'post_id' => 0, 'page_type' => 'home' );
        }

        // Search results
        if ( is_search() ) {
            return array( 'post_id' => 0, 'page_type' => 'search' );
        }

        // Category archive
        if ( is_category() ) {
            return array( 'post_id' => 0, 'page_type' => 'archive_category_' . get_queried_object_id() );
        }

        // Tag archive
        if ( is_tag() ) {
            return array( 'post_id' => 0, 'page_type' => 'archive_tag_' . get_queried_object_id() );
        }

        // Author archive
        if ( is_author() ) {
            return array( 'post_id' => 0, 'page_type' => 'archive_author_' . get_queried_object_id() );
        }

        // Date archives — check most specific first
        if ( is_day() ) {
            return array( 'post_id' => 0, 'page_type' => 'archive_date_' . get_query_var( 'year' ) . '_' . zeroise( get_query_var( 'monthnum' ), 2 ) . '_' . zeroise( get_query_var( 'day' ), 2 ) );
        }
        if ( is_month() ) {
            return array( 'post_id' => 0, 'page_type' => 'archive_date_' . get_query_var( 'year' ) . '_' . zeroise( get_query_var( 'monthnum' ), 2 ) );
        }
        if ( is_year() ) {
            return array( 'post_id' => 0, 'page_type' => 'archive_date_' . get_query_var( 'year' ) );
        }

        // Custom taxonomy archive (WooCommerce product_cat, etc.)
        if ( is_tax() ) {
            $obj = get_queried_object();
            if ( $obj ) {
                return array( 'post_id' => 0, 'page_type' => 'archive_tax_' . $obj->taxonomy . '_' . $obj->term_id );
            }
        }

        // Post type archive (e.g. /shop/, /products/)
        if ( is_post_type_archive() ) {
            $pt = get_query_var( 'post_type' );
            if ( is_array( $pt ) ) $pt = reset( $pt );
            return array( 'post_id' => 0, 'page_type' => 'archive_posttype_' . sanitize_key( $pt ) );
        }

        return null;
    }

    /**
     * Convert a page_type identifier to a human-readable label.
     *
     * @param  string $page_type  The stored page_type value.
     * @return string             e.g. "Category: Music", "Search Results", "Blog Index"
     */
    public static function get_label( string $page_type ): string {
        if ( $page_type === 'single' ) return 'Single Post/Page';
        if ( $page_type === 'home' )   return 'Blog Index';
        if ( $page_type === 'search' ) return 'Search Results';
        if ( $page_type === '404' )    return '404 Not Found';

        // archive_category_N
        if ( preg_match( '/^archive_category_(\d+)$/', $page_type, $m ) ) {
            $term = get_term( (int) $m[1], 'category' );
            return $term && ! is_wp_error( $term )
                ? 'Category: ' . $term->name
                : 'Category Archive (ID ' . $m[1] . ')';
        }

        // archive_tag_N
        if ( preg_match( '/^archive_tag_(\d+)$/', $page_type, $m ) ) {
            $term = get_term( (int) $m[1], 'post_tag' );
            return $term && ! is_wp_error( $term )
                ? 'Tag: ' . $term->name
                : 'Tag Archive (ID ' . $m[1] . ')';
        }

        // archive_author_N
        if ( preg_match( '/^archive_author_(\d+)$/', $page_type, $m ) ) {
            $user = get_userdata( (int) $m[1] );
            return $user ? 'Author: ' . $user->display_name : 'Author Archive (ID ' . $m[1] . ')';
        }

        // archive_date_YYYY or archive_date_YYYY_MM or archive_date_YYYY_MM_DD
        if ( preg_match( '/^archive_date_(.+)$/', $page_type, $m ) ) {
            return 'Date Archive: ' . str_replace( '_', '-', $m[1] );
        }

        // archive_tax_TAXNAME_N
        if ( preg_match( '/^archive_tax_(\w+)_(\d+)$/', $page_type, $m ) ) {
            $term      = get_term( (int) $m[2], $m[1] );
            $tax_obj   = get_taxonomy( $m[1] );
            $tax_label = $tax_obj ? $tax_obj->labels->singular_name : $m[1];
            return $term && ! is_wp_error( $term )
                ? $tax_label . ': ' . $term->name
                : $tax_label . ' Archive (ID ' . $m[2] . ')';
        }

        // archive_posttype_NAME
        if ( preg_match( '/^archive_posttype_(\w+)$/', $page_type, $m ) ) {
            $pt = get_post_type_object( $m[1] );
            return $pt ? $pt->labels->name . ' Archive' : ucfirst( $m[1] ) . ' Archive';
        }

        return ucfirst( str_replace( '_', ' ', $page_type ) );
    }

    /**
     * Reconstruct the front-end URL for a page_type identifier.
     *
     * @param  string $page_type  The stored page_type value.
     * @return string|null        The URL, or null if it cannot be determined.
     */
    public static function get_archive_url( string $page_type ): ?string {
        if ( $page_type === 'home' ) {
            $page_for_posts = (int) get_option( 'page_for_posts' );
            return $page_for_posts ? ( get_permalink( $page_for_posts ) ?: null ) : home_url( '/' );
        }

        if ( $page_type === 'search' ) {
            return home_url( '/?s=' );
        }

        if ( preg_match( '/^archive_category_(\d+)$/', $page_type, $m ) ) {
            $url = get_category_link( (int) $m[1] );
            return $url && ! is_wp_error( $url ) ? $url : null;
        }

        if ( preg_match( '/^archive_tag_(\d+)$/', $page_type, $m ) ) {
            $url = get_tag_link( (int) $m[1] );
            return $url && ! is_wp_error( $url ) ? $url : null;
        }

        if ( preg_match( '/^archive_author_(\d+)$/', $page_type, $m ) ) {
            return get_author_posts_url( (int) $m[1] );
        }

        if ( preg_match( '/^archive_date_(\d{4})_(\d{2})_(\d{2})$/', $page_type, $m ) ) {
            return get_day_link( (int) $m[1], (int) $m[2], (int) $m[3] );
        }
        if ( preg_match( '/^archive_date_(\d{4})_(\d{2})$/', $page_type, $m ) ) {
            return get_month_link( (int) $m[1], (int) $m[2] );
        }
        if ( preg_match( '/^archive_date_(\d{4})$/', $page_type, $m ) ) {
            return get_year_link( (int) $m[1] );
        }

        if ( preg_match( '/^archive_tax_(\w+)_(\d+)$/', $page_type, $m ) ) {
            $url = get_term_link( (int) $m[2], $m[1] );
            return ! is_wp_error( $url ) ? $url : null;
        }

        if ( preg_match( '/^archive_posttype_(\w+)$/', $page_type, $m ) ) {
            return get_post_type_archive_link( $m[1] ) ?: null;
        }

        return null;
    }

    /**
     * Regex pattern for validating page_type values from untrusted input.
     */
    public static function is_valid_page_type( string $page_type ): bool {
        return $page_type === 'single'
            || $page_type === 'home'
            || $page_type === 'search'
            || $page_type === '404'
            || (bool) preg_match( '/^archive_(category|tag|author|date|tax_\w+|posttype_\w+)(_[\w]+)?$/', $page_type );
    }
}
