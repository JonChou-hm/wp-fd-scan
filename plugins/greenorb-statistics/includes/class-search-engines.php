<?php
/**
 * GreenOrbStatistics_Search_Engines
 *
 * Central authority for search engine identification.
 * Maps referrer host names to canonical engine names and metadata.
 *
 * Used by:
 *   - page-views module (classify_referrer / resolve_referrer) to store engine name
 *   - database class (get_search_engine_breakdown) for reporting queries
 *   - referrers template for display labels and colours
 *
 * Design notes:
 *   - Exact host matches are tried first (highest precision, no false positives)
 *   - Pattern (substring) matches are tried second for engine families that
 *     appear on many ccTLDs (e.g. google.co.uk, google.de, yandex.ru)
 *   - Returns '' when no engine is identified (non-search referrer)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Search_Engines {

    /**
     * Exact host → engine name.
     * Use for engines with a small set of known domains to avoid false positives.
     */
    private static array $exact = array(
        // Google Ads (click-ID attribution — gclid is present, referrer absent)
        'googleads.g.doubleclick.net' => 'Google Ads',
        // DuckDuckGo
        'duckduckgo.com'        => 'DuckDuckGo',
        // Brave Search
        'search.brave.com'      => 'Brave Search',
        // Startpage (Google proxy)
        'startpage.com'         => 'Startpage',
        'www.startpage.com'     => 'Startpage',
        // Ecosia
        'ecosia.org'            => 'Ecosia',
        'www.ecosia.org'        => 'Ecosia',
        // Kagi
        'kagi.com'              => 'Kagi',
        // Qwant (France)
        'qwant.com'             => 'Qwant',
        'www.qwant.com'         => 'Qwant',
        // Swisscows
        'swisscows.com'         => 'Swisscows',
        'www.swisscows.com'     => 'Swisscows',
        // Mojeek (UK indie)
        'mojeek.com'            => 'Mojeek',
        'www.mojeek.com'        => 'Mojeek',
        // Presearch (Web3)
        'presearch.com'         => 'Presearch',
        'presearch.org'         => 'Presearch',
        // 360 Search (China)
        'so.com'                => '360 Search',
        'www.so.com'            => '360 Search',
        'haosou.com'            => '360 Search',
        // Seznam (Czech)
        'seznam.cz'             => 'Seznam',
        'www.seznam.cz'         => 'Seznam',
        // Nate (South Korea)
        'nate.com'              => 'Nate',
        'www.nate.com'          => 'Nate',
        // MetaGer (Germany, privacy)
        'metager.de'            => 'MetaGer',
        'metager.org'           => 'MetaGer',
        'www.metager.de'        => 'MetaGer',
        // Dogpile
        'dogpile.com'           => 'Dogpile',
        'www.dogpile.com'       => 'Dogpile',
        // WebCrawler
        'webcrawler.com'        => 'WebCrawler',
        'www.webcrawler.com'    => 'WebCrawler',
        // Gibiru (privacy)
        'gibiru.com'            => 'Gibiru',
        'www.gibiru.com'        => 'Gibiru',
        // Peekier
        'peekier.com'           => 'Peekier',
        // Infinity Search
        'infinitysearch.co'     => 'Infinity Search',
        // Search Encrypt
        'searchencrypt.com'     => 'Search Encrypt',
        'www.searchencrypt.com' => 'Search Encrypt',
        // Lukol
        'lukol.com'             => 'Lukol',
        // Disconnect Search
        'search.disconnect.me'  => 'Disconnect Search',
        // Oscobo (UK privacy)
        'oscobo.com'            => 'Oscobo',
        // Entireweb
        'entireweb.com'         => 'Entireweb',
        // Exalead
        'exalead.com'           => 'Exalead',
        'www.exalead.com'       => 'Exalead',
        // Yep (Ahrefs)
        'yep.com'               => 'Yep',
        'www.yep.com'           => 'Yep',
        // Whaleshark / Ixquick
        'ixquick.com'           => 'Ixquick',
        'www.ixquick.com'       => 'Ixquick',
    );

    /**
     * Substring patterns → engine name.
     * Matched against the full lowercased host string.
     * Order matters — more specific patterns first.
     *
     * Each entry: [ needle, engine_name ]
     */
    private static array $patterns = array(
        // Google (google.com, google.co.uk, google.de, … ~190 ccTLDs)
        array( 'google.',       'Google' ),
        // Bing (bing.com and ccTLD mirrors)
        array( 'bing.',         'Bing' ),
        // Yahoo (yahoo.com, yahoo.co.jp, yahoo.fr, …)
        array( 'yahoo.',        'Yahoo' ),
        // Yandex (yandex.com, yandex.ru, yandex.tr, …)
        array( 'yandex.',       'Yandex' ),
        // Baidu (baidu.com, wap.baidu.com, m.baidu.com)
        array( 'baidu.',        'Baidu' ),
        // Sogou (China)
        array( 'sogou.',        'Sogou' ),
        // Naver (South Korea — naver.com, search.naver.com)
        array( 'naver.',        'Naver' ),
        // Daum / Kakao Search (South Korea)
        array( 'daum.',         'Daum' ),
        // Ask (ask.com)
        array( 'ask.com',       'Ask' ),
        // AOL Search (aol.com search)
        array( 'aol.com',       'AOL Search' ),
        // Lycos
        array( 'lycos.',        'Lycos' ),
        // Searx / SearXNG (self-hosted instances share 'searx' in hostname)
        array( 'searx.',        'Searx' ),
        array( 'searxng.',      'SearXNG' ),
        // Lilo (French privacy)
        array( 'lilo.',         'Lilo' ),
        // Mwmbl (open source)
        array( 'mwmbl.',        'Mwmbl' ),
        // Stract
        array( 'stract.',       'Stract' ),
    );

    /**
     * Brand colours for charts and badges — keyed by engine name.
     * Falls back to a neutral grey for engines not listed here.
     */
    private static array $colors = array(
        'Google'            => '#4285F4',
        'Google Ads'        => '#FBBC04',   // Google Ads yellow
        'Bing'              => '#008373',
        'Yahoo'             => '#6001D2',
        'DuckDuckGo'        => '#DE5833',
        'Yandex'            => '#FC3F1D',
        'Baidu'             => '#2932E1',
        'Ecosia'            => '#3CB371',
        'Brave Search'      => '#FB542B',
        'Startpage'         => '#3366CC',
        'Kagi'              => '#f5a623',
        'Qwant'             => '#5C1B7A',
        'Swisscows'         => '#CE1C1C',
        'Mojeek'            => '#0D5C63',
        'Presearch'         => '#0057FF',
        'Sogou'             => '#FF6400',
        'Naver'             => '#03C75A',
        'Daum'              => '#FF5A00',
        '360 Search'        => '#009CDE',
        'Seznam'            => '#CC0000',
        'Ask'               => '#0095DD',
        'AOL Search'        => '#FF0B00',
        'Lycos'             => '#FFE600',
        'MetaGer'           => '#339966',
        'Gibiru'            => '#00B0F0',
        'Searx'             => '#3A3A3A',
        'SearXNG'           => '#3A3A3A',
        'Yep'               => '#1E90FF',
    );


    // ── Public API ────────────────────────────────────────────────────────

    /**
     * Return the canonical engine name for a referrer host, or '' if not a
     * recognised search engine.
     *
     * @param  string $host  Lowercased referrer hostname (e.g. 'www.google.co.uk')
     * @return string        Engine name ('Google', 'Bing', …) or ''
     */
    /**
     * Google subdomains that are AI products, not the search engine.
     * The 'google.' substring pattern would otherwise catch these.
     */
    private static array $google_ai_subdomains = array(
        'gemini.google.com',
        'bard.google.com',
        'aistudio.google.com',
    );

    public static function get_name( string $host ): string {
        $host = strtolower( trim( $host ) );
        if ( $host === '' ) return '';

        // 1. Exact match — highest precision
        if ( isset( self::$exact[ $host ] ) ) {
            return self::$exact[ $host ];
        }

        // 2. Exclude known Google AI subdomains before the broad 'google.' pattern
        //    fires — they are AI tools, not the search engine.
        if ( in_array( $host, self::$google_ai_subdomains, true ) ) {
            return '';
        }

        // 3. Substring patterns — handles ccTLD variants
        foreach ( self::$patterns as [ $needle, $name ] ) {
            if ( strpos( $host, $needle ) !== false ) {
                return $name;
            }
        }

        return '';
    }

    /**
     * Whether a host belongs to any known search engine.
     *
     * @param  string $host  Lowercased referrer hostname
     * @return bool
     */
    public static function is_search_engine( string $host ): bool {
        return self::get_name( $host ) !== '';
    }

    /**
     * Hex brand colour for an engine name.
     * Returns a neutral grey for unknown engines.
     *
     * @param  string $engine_name  Canonical engine name from get_name()
     * @return string               CSS hex colour
     */
    public static function get_color( string $engine_name ): string {
        return self::$colors[ $engine_name ] ?? '#888888';
    }

    /**
     * All engine names that have an assigned brand colour.
     * Useful for rendering legend keys in reports.
     *
     * @return string[]
     */
    public static function get_known_engine_names(): array {
        return array_keys( self::$colors );
    }
}
