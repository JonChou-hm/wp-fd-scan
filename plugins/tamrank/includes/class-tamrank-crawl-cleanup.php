<?php
/**
 * Crawl cleanup (1.3.16): leave out what WordPress adds to every page and
 * nobody needs. All switches off = nothing hooked. tam-rank.php loads and
 * inits it on the front end; in the admin settings-p8/e.php loads it.
 *
 * @package TamRank
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class TamRank_Crawl_Cleanup {

    const OPTION = 'tam_rank_crawl_cleanup';

    /** Head links and response headers. */
    const HEAD = array( 'shortlinks', 'rest_api_links', 'rsd_wlw_links', 'oembed_links', 'generator', 'emoji_scripts', 'powered_by_header', 'pingback_header' );

    /** Feeds: a removed feed loses its head link and 301s to the page it belongs to. */
    const FEEDS = array( 'feed_global', 'feed_global_comments', 'feed_post_comments', 'feed_authors', 'feed_categories', 'feed_tags', 'feed_custom_taxonomies', 'feed_post_types', 'feed_search', 'feed_atom_rdf' );

    /** Search: length limit (search_limit characters), emoji and spam patterns to home, /search/x/ to ?s=x. */
    const SEARCH = array( 'search_cleanup', 'search_emoji', 'search_patterns', 'search_pretty_urls' );

    /** Every switch, off. @return array */
    public static function settings_defaults() {
        return array_fill_keys( array_merge( self::HEAD, self::FEEDS, self::SEARCH ), false ) + array( 'search_limit' => 50 );
    }

    /** Only the known switches, as booleans. @param mixed $input @return array */
    public static function sanitize_settings( $input ) {
        $input = is_array( $input ) ? $input : array();
        $clean = self::settings_defaults();
        foreach ( $clean as $key => $default ) {
            $clean[ $key ] = ! empty( $input[ $key ] );
        }
        $limit                 = isset( $input['search_limit'] ) && is_numeric( $input['search_limit'] ) ? (int) $input['search_limit'] : 0;
        $clean['search_limit'] = $limit > 0 ? min( 500, $limit ) : 50;

        return $clean;
    }

    /** The stored settings, defaults filled in. @return array */
    public static function get_settings() {
        return self::sanitize_settings( get_option( self::OPTION, array() ) );
    }

    /** Hook what is switched on. @return void */
    public static function init() {
        $s = self::get_settings();
        if ( in_array( true, $s, true ) ) {
            require_once __DIR__ . '/class-tamrank-crawl-cleanup-run.php';
            TamRank_Crawl_Cleanup_Run::hook( $s );
        }
    }
}
