<?php
/**
 * Crawl cleanup (1.3.16), the part that runs: loaded by
 * TamRank_Crawl_Cleanup::init() only when a switch is on.
 *
 * @package TamRank
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class TamRank_Crawl_Cleanup_Run {

    /** feed_links_* filter per feed switch (feed_atom_rdf has no head link). */
    const FEED_LINKS = array(
        'feed_global'            => 'feed_links_show_posts_feed',
        'feed_global_comments'   => 'feed_links_show_comments_feed',
        'feed_post_comments'     => 'feed_links_extra_show_post_comments_feed',
        'feed_authors'           => 'feed_links_extra_show_author_feed',
        'feed_categories'        => 'feed_links_extra_show_category_feed',
        'feed_tags'              => 'feed_links_extra_show_tag_feed',
        'feed_custom_taxonomies' => 'feed_links_extra_show_tax_feed',
        'feed_post_types'        => 'feed_links_extra_show_post_type_archive_feed',
        'feed_search'            => 'feed_links_extra_show_search_feed',
    );

    /** Search spam patterns (as Yoast and AIOSEO). */
    const SPAM = array( '/[：（）【】［］]+/u', '/(TALK|QQ)\:/iu' );

    /**
     * search_emoji: any non-ASCII character that is not a letter, combining
     * mark (Hindi, Thai and Bengali vowel signs), number, punctuation (curly
     * quotes), currency sign (euro) or space counts as emoji or special
     * character. Emoji and other symbols (\p{S} without \p{Sc}) still match.
     */
    const EMOJI = '/[^-\p{L}\p{M}\p{N}\p{P}\p{Sc}\p{Z}\x00-\x7F]/u';

    /**
     * Set for a day when another handler sends ?s=x to /search/x/ while
     * search_pretty_urls sends /search/x/ to ?s=x: the pretty redirect then
     * stands down instead of looping.
     */
    const PRETTY_LOOP = 'tamrank_cc_pretty_search_loop';

    /**
     * Hook the switches that are on.
     * @param array $s TamRank_Crawl_Cleanup::get_settings()
     * @return void
     */
    public static function hook( array $s ) {
        if ( $s['shortlinks'] ) {
            remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
            remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
        }
        if ( $s['rest_api_links'] ) {
            remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
            remove_action( 'template_redirect', 'rest_output_link_header', 11 );
        }
        if ( $s['rsd_wlw_links'] ) {
            remove_action( 'wp_head', 'rsd_link' );
            remove_action( 'wp_head', 'wlwmanifest_link' );
            remove_action( 'xmlrpc_rsd_apis', 'rest_output_rsd' );
        }
        if ( $s['oembed_links'] ) {
            remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
        }
        if ( $s['generator'] ) {
            remove_action( 'wp_head', 'wp_generator' );
        }
        if ( $s['emoji_scripts'] ) {
            remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
            remove_action( 'embed_head', 'print_emoji_detection_script' );
            remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
            remove_action( 'enqueue_embed_scripts', 'wp_enqueue_emoji_styles' );
            remove_action( 'wp_print_styles', 'print_emoji_styles' );
        }
        if ( $s['pingback_header'] ) {
            add_filter( 'wp_headers', array( __CLASS__, 'drop_pingback_header' ) );
        }
        if ( $s['powered_by_header'] ) {
            add_action( 'wp', array( __CLASS__, 'drop_powered_by_header' ), 0 );
        }

        $feeds = false;
        foreach ( TamRank_Crawl_Cleanup::FEEDS as $key ) {
            if ( ! $s[ $key ] ) {
                continue;
            }
            $feeds = true;
            if ( isset( self::FEED_LINKS[ $key ] ) ) {
                add_filter( self::FEED_LINKS[ $key ], '__return_false' );
            }
        }
        if ( $feeds ) {
            add_action( 'wp', array( __CLASS__, 'maybe_redirect_feed' ), 0 );
        }

        if ( $s['search_cleanup'] || $s['search_emoji'] || $s['search_patterns'] ) {
            add_action( 'pre_get_posts', array( __CLASS__, 'clean_search' ) );
        }
        if ( $s['search_pretty_urls'] ) {
            add_action( 'template_redirect', array( __CLASS__, 'redirect_pretty_search' ), 2 );
            add_filter( 'wp_redirect', array( __CLASS__, 'detect_pretty_search_loop' ), 10, 1 );
        }
    }

    /**
     * pre_get_posts, front-end main search only: emoji or spam patterns 301 to
     * the home page; a longer term is cut to search_limit characters.
     * @param WP_Query $query
     * @return void
     */
    public static function clean_search( $query ) {
        if ( is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() || ! $query->is_search() ) {
            return;
        }
        $s = TamRank_Crawl_Cleanup::get_settings();
        // A /search/x/ term is still encoded here; WP_Query decodes it later the same way.
        $encoded = empty( $_GET['s'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only, as WP_Query::parse_search.
        $term    = wp_unslash( (string) $query->get( 's' ) );
        $term    = $encoded ? urldecode( $term ) : $term;

        $spam = $s['search_emoji'] && preg_match( self::EMOJI, $term );
        foreach ( $s['search_patterns'] ? self::SPAM : array() as $pattern ) {
            $spam = $spam || preg_match( $pattern, $term );
        }
        if ( $spam ) {
            nocache_headers();
            self::redirect( home_url( '/' ) );
        }

        if ( $s['search_cleanup'] && mb_strlen( $term, 'UTF-8' ) > $s['search_limit'] ) {
            $term = mb_substr( $term, 0, $s['search_limit'], 'UTF-8' );
            $query->set( 's', wp_slash( $encoded ? rawurlencode( $term ) : $term ) );
        }
    }

    /**
     * template_redirect: /search/x/ (and /search/x/page/2/) 301 to /?s=x, other
     * query arguments kept. Search feeds are left alone. With PATHINFO
     * permalinks both sit behind the rewrite root (/index.php/search/x/).
     * @return void
     */
    public static function redirect_pretty_search() {
        global $wp_rewrite;
        if ( ! is_search() || is_feed() || ! $wp_rewrite instanceof WP_Rewrite || ! $wp_rewrite->using_permalinks() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
            return;
        }
        $uri  = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
        $path = (string) wp_parse_url( $uri, PHP_URL_PATH );
        if ( ! self::is_pretty_search_path( $path ) || get_transient( self::PRETTY_LOOP ) ) {
            return;
        }

        $args = array();
        wp_parse_str( (string) wp_parse_url( $uri, PHP_URL_QUERY ), $args );
        unset( $args['paged'] );
        $args['s'] = (string) get_query_var( 's' );
        $paged     = (int) get_query_var( 'paged' );
        // Built with home_url( $path ) so a home URL with a query string
        // (WPML language as a parameter: /?lang=nl) keeps the page in the path.
        $target = $paged > 1
            ? home_url( '/' . $wp_rewrite->root . $wp_rewrite->pagination_base . '/' . $paged . '/' )
            : home_url( '/' );

        nocache_headers();
        self::redirect( add_query_arg( array_map( 'rawurlencode_deep', $args ), $target ) );
    }

    /**
     * Whether a request path is a pretty search URL (/search/x/), PATHINFO
     * permalinks included (/index.php/search/x/).
     * @param string $path
     * @return bool
     */
    private static function is_pretty_search_path( $path ) {
        global $wp_rewrite;
        if ( ! $wp_rewrite instanceof WP_Rewrite ) {
            return false;
        }
        $prefix = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) . $wp_rewrite->root . $wp_rewrite->search_base . '/';

        return 0 === stripos( (string) $path, $prefix );
    }

    /**
     * wp_redirect, only with search_pretty_urls on: another handler (a theme
     * or plugin with "nice search") sends a ?s= search to /search/x/. That
     * would loop with redirect_pretty_search, so the pretty redirect stands
     * down for a day; the other redirect itself is left alone.
     *
     * Only a redirect that could close that loop counts: from the page our
     * redirect lands on (the home page, or /page/N/ on search page two and
     * further) to /search/<the same term>/. Any other redirect into /search/
     * (a redirect rule carrying a visitor's path, /blog/search/x?s=x to
     * /search/x) would otherwise let a visitor switch the pretty redirect
     * off. Set once, not again on every search while it holds.
     * @param string $location
     * @return string
     */
    public static function detect_pretty_search_loop( $location ) {
        if ( is_admin() || ! is_string( $location ) || '' === $location || ! is_search() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
            return $location;
        }
        $current = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
        $target  = (string) wp_parse_url( $location, PHP_URL_PATH );
        if ( self::is_pretty_search_landing_path( $current )
            && self::pretty_search_term( $target ) === self::normalize_search_term( (string) get_query_var( 's' ) )
            && ! get_transient( self::PRETTY_LOOP ) ) {
            set_transient( self::PRETTY_LOOP, 1, DAY_IN_SECONDS );
        }

        return $location;
    }

    /**
     * Whether a path is where redirect_pretty_search sends a search: the home
     * page, or /page/N/ for search page two and further.
     * @param string $path
     * @return bool
     */
    private static function is_pretty_search_landing_path( $path ) {
        global $wp_rewrite;
        if ( ! $wp_rewrite instanceof WP_Rewrite ) {
            return false;
        }
        $home = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
        $path = (string) $path;
        if ( $path === $home || $path === $home . 'index.php' || $path === $home . $wp_rewrite->root ) {
            return true;
        }

        return 1 === preg_match( '#^' . preg_quote( $home . $wp_rewrite->root . $wp_rewrite->pagination_base . '/', '#' ) . '\d+/?$#', $path );
    }

    /**
     * The search term in a pretty search path (/search/x/ or
     * /search/x/page/2/), normalized; null when the path is not one.
     * @param string $path
     * @return string|null
     */
    private static function pretty_search_term( $path ) {
        global $wp_rewrite;
        if ( ! self::is_pretty_search_path( $path ) ) {
            return null;
        }
        $prefix = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) . $wp_rewrite->root . $wp_rewrite->search_base . '/';
        $rest   = (string) substr( (string) $path, strlen( $prefix ) );
        $rest   = (string) preg_replace( '#/' . preg_quote( $wp_rewrite->pagination_base, '#' ) . '/\d+/?$#', '', $rest );

        return self::normalize_search_term( rawurldecode( str_replace( '+', ' ', untrailingslashit( $rest ) ) ) );
    }

    /**
     * A search term as compared between ?s= and /search/x/: trimmed,
     * lower case, runs of white space as one space.
     * @param string $term
     * @return string
     */
    private static function normalize_search_term( $term ) {
        $term = trim( (string) preg_replace( '/\s+/u', ' ', (string) $term ) );

        return function_exists( 'mb_strtolower' ) ? mb_strtolower( $term, 'UTF-8' ) : strtolower( $term );
    }

    /**
     * 301 that leaves the site public: wp_safe_redirect() would swap a target
     * on a host outside allowed_redirect_hosts (a front-end domain filtered
     * into permalinks or term links) for admin_url(), the login screen. Here
     * that target becomes the home page instead. Exits.
     * @param string $target
     * @return void
     */
    private static function redirect( $target ) {
        $target = wp_validate_redirect( $target, home_url( '/' ) );
        wp_safe_redirect( $target, 301, 'TamRank' );
        exit;
    }

    /**
     * wp: a removed feed 301s to the page it belongs to. Not cacheable, so a
     * browser stops following it once the switch is off again.
     * @return void
     */
    public static function maybe_redirect_feed() {
        if ( ! is_feed() ) {
            return;
        }
        $s = TamRank_Crawl_Cleanup::get_settings();
        list( $key, $target ) = self::feed_parent();
        $atom_rdf = in_array( get_query_var( 'feed' ), array( 'atom', 'rdf' ), true );
        // As in core's head links: no main comments feed means no post comment feeds either.
        $comments = 'feed_post_comments' === $key && $s['feed_global_comments'];
        if ( ! $key || ( ! ( $atom_rdf && $s['feed_atom_rdf'] ) && empty( $s[ $key ] ) && ! $comments ) ) {
            return;
        }

        header_remove( 'Content-Type' );
        header_remove( 'Last-Modified' );
        nocache_headers();
        self::redirect( $target );
    }

    /**
     * The switch that covers the current feed and the page it belongs to.
     * null: the feed is never touched. 'feed_date' has no switch of its own:
     * a date archive feed only goes with feed_atom_rdf (its Atom and RDF).
     * @return array { 0: string|null, 1: string }
     */
    private static function feed_parent() {
        $home = home_url( '/' );
        // Feeds added with add_feed() (podcasts, product feeds) are never touched.
        if ( ! in_array( get_query_var( 'feed' ), array( 'feed', 'rss', 'rss2', 'rdf', 'atom' ), true ) ) {
            return array( null, $home );
        }
        if ( is_comment_feed() && is_singular() ) {
            // No post behind it (an orphan /x/feed/): left to TamRank_Url_Bases.
            if ( ! get_queried_object() instanceof WP_Post ) {
                return array( null, $home );
            }
            return array( 'feed_post_comments', get_permalink( get_queried_object() ) );
        }
        if ( is_comment_feed() ) {
            return array( 'feed_global_comments', $home );
        }
        if ( is_author() ) {
            return array( 'feed_authors', get_author_posts_url( (int) get_query_var( 'author' ) ) );
        }
        if ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            $link = $term instanceof WP_Term ? get_term_link( $term ) : '';
            $key  = is_category() ? 'feed_categories' : ( is_tag() ? 'feed_tags' : 'feed_custom_taxonomies' );
            return array( $key, is_string( $link ) && '' !== $link ? $link : $home );
        }
        if ( is_post_type_archive() ) {
            $type = get_query_var( 'post_type' );
            $link = get_post_type_archive_link( is_array( $type ) ? reset( $type ) : $type );
            return array( 'feed_post_types', $link ? $link : $home );
        }
        if ( is_search() ) {
            return array( 'feed_search', add_query_arg( 's', rawurlencode( wp_unslash( (string) get_query_var( 's' ) ) ), $home ) );
        }
        if ( is_date() ) {
            return array( 'feed_date', self::date_link() );
        }
        if ( is_archive() || is_singular() ) {
            return array( null, $home );
        }
        $blog = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
        $link = $blog ? get_permalink( $blog ) : '';

        return array( 'feed_global', $link ? $link : $home );
    }

    /**
     * The date archive behind a date feed: day, month or year from the query
     * var m (?m=202601), else from year, monthnum and day (/2026/01/).
     * @return string
     */
    private static function date_link() {
        $m = get_query_var( 'm' );
        $m = is_scalar( $m ) ? preg_replace( '/[^0-9]/', '', (string) $m ) : '';
        if ( strlen( $m ) > 3 ) {
            $year  = (int) substr( $m, 0, 4 );
            // As WP_Query reads m: a month from six digits on, a day from eight.
            $month = strlen( $m ) > 5 ? (int) substr( $m, 4, 2 ) : 0;
            $day   = strlen( $m ) > 7 ? (int) substr( $m, 6, 2 ) : 0;
        } else {
            $year  = (int) get_query_var( 'year' );
            $month = (int) get_query_var( 'monthnum' );
            $day   = (int) get_query_var( 'day' );
        }
        if ( $year < 1 ) {
            return home_url( '/' );
        }
        if ( $month < 1 || $month > 12 ) {
            return get_year_link( $year );
        }
        if ( $day < 1 || $day > 31 ) {
            return get_month_link( $year, $month );
        }

        return get_day_link( $year, $month, $day );
    }

    /**
     * wp_headers: no X-Pingback.
     * @param array $headers
     * @return array
     */
    public static function drop_pingback_header( $headers ) {
        unset( $headers['X-Pingback'] );

        return $headers;
    }

    /**
     * wp: no X-Powered-By from PHP.
     * @return void
     */
    public static function drop_powered_by_header() {
        if ( ! headers_sent() ) {
            header_remove( 'X-Powered-By' );
        }
    }
}
