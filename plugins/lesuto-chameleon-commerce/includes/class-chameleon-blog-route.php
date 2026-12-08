<?php
/**
 * Article URLs under the store blog page: /<blog page>/<slug>/.
 *
 * The [lesuto_blog] feed links every card to <blog page>/<slug>. WordPress had no page
 * there, so each card link was a 404. This route serves the blog page itself with the
 * article slug, and render_blog() hands that slug to the SDK, which renders the article.
 *
 * Owns: which page is the store blog, the rewrite rule, the "a real page wins" request
 * filter, and the feed path handed to the SDK as blog_url.
 *  - No published blog page with the Lesuto blog on it: no route.
 *  - Post permalinks already live under the blog page (/blog/%postname%/): WordPress keeps
 *    those URLs for its own posts, so the plugin adds no rule.
 *  - A published WordPress page at <blog page>/<slug> always wins.
 *
 * @package Lesuto_Chameleon_Commerce
 */

defined( 'ABSPATH' ) || exit;

final class Lesuto_Blog_Route {

    public const QUERY_VAR = 'lesuto_blog_slug';

    /** Pages tab key and shortcode of the store blog page. */
    public const PAGE_KEY  = 'blog';
    public const SHORTCODE = 'lesuto_blog';

    private const LANDING_TRANSIENT = 'lesuto_blog_landing';

    /**
     * Single segments under the blog page that WordPress or the feed itself use: pagination,
     * feeds in every format WordPress serves (/blog/rss2/, /blog/atom/), embeds, trackbacks.
     * Numeric segments (/blog/2/) and comment pages (/blog/comment-page-2/) are reserved too.
     */
    private const RESERVED = [ 'page', 'tag', 'feed', 'rss', 'rss2', 'rdf', 'atom', 'embed', 'trackback', 'amp' ];

    public static function init(): void {
        add_filter( 'request', [ __CLASS__, 'filter_request' ], 5 );
        add_action( 'template_redirect', [ __CLASS__, 'maybe_404_article' ], 1 );
        add_action( 'save_post_page', [ __CLASS__, 'bust_landing_cache' ] );
        add_action( 'deleted_post', [ __CLASS__, 'bust_landing_cache' ] );
        add_action( 'trashed_post', [ __CLASS__, 'bust_landing_cache' ] );
        add_action( 'updated_post_meta', [ __CLASS__, 'bust_landing_cache_on_meta' ], 10, 3 );
        add_action( 'added_post_meta', [ __CLASS__, 'bust_landing_cache_on_meta' ], 10, 3 );
        add_action( 'update_option_permalink_structure', [ __CLASS__, 'bust_landing_cache' ] );
    }

    /**
     * Page URI of the published store blog page, or '' when the site has none. The page the
     * Pages tab assigned to Blog wins, else a page at /blog that carries the Lesuto blog.
     */
    public static function landing(): string {
        $cached = get_transient( self::LANDING_TRANSIENT );
        if ( is_string( $cached ) ) {
            return $cached;
        }
        $landing = self::resolve_landing();
        set_transient( self::LANDING_TRANSIENT, $landing, HOUR_IN_SECONDS );
        return $landing;
    }

    private static function resolve_landing(): string {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        // One answer for every language: the transient (and the rewrite signature built from it)
        // must not flip with the request language. Polylang reads lang, WPML suppress_filters.
        $assigned = get_posts( [
            'post_type'        => 'page',
            'post_status'      => 'publish',
            'meta_key'         => '_lesuto_page_type',
            'meta_value'       => self::PAGE_KEY,
            'posts_per_page'   => 1,
            'no_found_rows'    => true,
            'lang'             => '',
            'suppress_filters' => true,
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        if ( ! empty( $assigned ) && $assigned[0] instanceof \WP_Post ) {
            $uri = get_page_uri( $assigned[0] );
            if ( is_string( $uri ) && $uri !== '' ) {
                return $uri;
            }
        }
        $page = get_page_by_path( self::PAGE_KEY );
        if (
            $page instanceof \WP_Post
            && $page->post_status === 'publish'
            && class_exists( 'Lesuto_Page_State' )
            && Lesuto_Page_State::has_module( $page, [ 'shortcode' => self::SHORTCODE ] )
        ) {
            return self::PAGE_KEY;
        }
        return '';
    }

    /** True when WordPress post permalinks already sit under the blog page. */
    private static function posts_live_under( string $landing ): bool {
        $structure = trim( (string) get_option( 'permalink_structure', '' ), '/' );
        return $structure !== '' && strpos( $structure . '/', $landing . '/' ) === 0;
    }

    /** The blog page this plugin serves articles under, or '' when it serves none. */
    public static function served_landing(): string {
        $landing = self::landing();
        if ( $landing === '' || self::posts_live_under( $landing ) ) {
            return '';
        }
        return $landing;
    }

    public static function register_rewrites(): void {
        add_rewrite_tag( '%' . self::QUERY_VAR . '%', '([^/]+)' );
        $landing = self::served_landing();
        if ( $landing === '' ) {
            return;
        }
        add_rewrite_rule(
            '^' . self::landing_pattern( $landing ) . '/(?!(?:' . implode( '|', self::RESERVED ) . ')/?$|[0-9]+/?$|comment-page-[0-9]+/?$)([^/]+)/?$',
            'index.php?pagename=' . $landing . '&' . self::QUERY_VAR . '=$matches[1]',
            'top'
        );
    }

    /**
     * Regex for the blog page path. WordPress stores non-ASCII page slugs percent-encoded in
     * lower case, browsers send upper case, and WP::parse_request() tries the raw path and the
     * decoded one. Match both spellings of every encoded byte, and the decoded path too.
     */
    public static function landing_pattern( string $landing ): string {
        if ( strpos( $landing, '%' ) === false ) {
            return preg_quote( $landing, '#' );
        }
        $encoded = '';
        foreach ( preg_split( '/(%[0-9a-fA-F]{2})/', $landing, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) as $part ) {
            if ( preg_match( '/^%([0-9a-fA-F])([0-9a-fA-F])$/', $part, $hex ) ) {
                $encoded .= '%' . self::hex_class( $hex[1] ) . self::hex_class( $hex[2] );
            } else {
                $encoded .= preg_quote( $part, '#' );
            }
        }
        return '(?:' . $encoded . '|' . preg_quote( rawurldecode( $landing ), '#' ) . ')';
    }

    private static function hex_class( string $digit ): string {
        return ctype_alpha( $digit ) ? '[' . strtolower( $digit ) . strtoupper( $digit ) . ']' : $digit;
    }

    /**
     * A published WordPress page at <blog page>/<slug> wins over the article route.
     *
     * @param array<string, mixed> $query_vars
     * @return array<string, mixed>
     */
    public static function filter_request( $query_vars ) {
        if ( ! is_array( $query_vars ) || empty( $query_vars[ self::QUERY_VAR ] ) || ! is_string( $query_vars[ self::QUERY_VAR ] ) ) {
            return $query_vars;
        }
        $slug    = sanitize_title( $query_vars[ self::QUERY_VAR ] );
        $landing = self::landing();
        $path    = $landing . '/' . $slug;
        if ( $slug === '' || $landing === '' ) {
            unset( $query_vars[ self::QUERY_VAR ] );
            return $query_vars;
        }
        $page = get_page_by_path( $path );
        if ( $page instanceof \WP_Post && $page->post_status === 'publish' ) {
            unset( $query_vars[ self::QUERY_VAR ] );
            $query_vars['pagename'] = $path;
            return $query_vars;
        }
        // Any other WordPress content at exactly this URL wins too: a post under
        // /%category%/%postname%/ in a "blog" category, an attachment of the blog page.
        $own = self::wordpress_content_at( $path, $slug );
        if ( $own !== null ) {
            unset( $query_vars[ self::QUERY_VAR ], $query_vars['pagename'] );
            $query_vars['p']         = $own->ID;
            $query_vars['post_type'] = $own->post_type;
            return $query_vars;
        }
        $query_vars[ self::QUERY_VAR ] = $slug;
        return $query_vars;
    }

    /**
     * Published WordPress content whose permalink is exactly /<path>/, or null.
     * url_to_postid() cannot answer this: the article rule sits at the top of the rewrite
     * rules, so it would always resolve the URL to the blog page itself.
     */
    private static function wordpress_content_at( string $path, string $slug ): ?\WP_Post {
        $types = array_values( array_diff( get_post_types( [ 'public' => true ] ), [ 'page' ] ) );
        if ( ! $types ) {
            return null;
        }
        $found = get_posts( [
            'name'             => $slug,
            'post_type'        => $types,
            'post_status'      => [ 'publish', 'inherit' ],
            'posts_per_page'   => 10,
            'no_found_rows'    => true,
            'suppress_filters' => true,
        ] );
        $want = trim( rawurldecode( $path ), '/' );
        foreach ( $found as $post ) {
            if ( ! $post instanceof \WP_Post ) {
                continue;
            }
            $home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
            $have = trim( rawurldecode( (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH ) ), '/' );
            if ( $home !== '' && strpos( $have . '/', $home . '/' ) === 0 ) {
                $have = trim( substr( $have, strlen( $home ) ), '/' );
            }
            if ( $have === $want ) {
                return $post;
            }
        }
        return null;
    }

    /**
     * An article URL must name a real article. Found: the page renders it (current_post()).
     * Confirmed missing: a real 404, not a 200 "article" with a self canonical. The API could
     * not answer: 503 with Retry-After, so neither a 404 nor an empty page gets cached.
     */
    public static function maybe_404_article(): void {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return;
        }
        $slug = self::current_slug();
        if ( $slug === '' || ! class_exists( 'Lesuto_API' ) ) {
            return;
        }
        $lookup = Lesuto_API::lookup_blog_post( $slug );
        if ( $lookup['state'] === Lesuto_API::LOOKUP_FOUND ) {
            return;
        }
        if ( $lookup['state'] === Lesuto_API::LOOKUP_UNAVAILABLE ) {
            status_header( 503 );
            header( 'Retry-After: 120' );
            nocache_headers();
            return;
        }
        global $wp_query;
        $wp_query->set_404();
        status_header( 404 );
        nocache_headers();
        add_filter( 'do_redirect_guess_404_permalink', '__return_false' );
    }

    /** The article this request shows, or null (not an article URL, or not found). */
    public static function current_post(): ?array {
        $slug = self::current_slug();
        if ( $slug === '' || ! class_exists( 'Lesuto_API' ) ) {
            return null;
        }
        $post = Lesuto_API::lookup_blog_post( $slug )['post'];
        return is_array( $post ) ? $post : null;
    }

    /** Article slug of the current request, or ''. */
    public static function current_slug(): string {
        return sanitize_title( (string) get_query_var( self::QUERY_VAR, '' ) );
    }

    /** Feed path the SDK links cards under (`/blog`), or '' when the plugin serves no articles. */
    public static function feed_path(): string {
        $landing = self::served_landing();
        return $landing === '' ? '' : '/' . $landing;
    }

    /** Part of the rewrite signature: a new blog page or permalink change re-flushes rules. */
    public static function signature(): string {
        return 'blog=' . self::served_landing();
    }

    public static function bust_landing_cache(): void {
        delete_transient( self::LANDING_TRANSIENT );
    }

    /**
     * @param int    $meta_id    Unused.
     * @param int    $object_id  Unused.
     * @param string $meta_key
     */
    public static function bust_landing_cache_on_meta( $meta_id, $object_id, $meta_key ): void {
        if ( $meta_key === '_lesuto_page_type' ) {
            self::bust_landing_cache();
        }
    }
}
