<?php
/**
 * Lesuto Chameleon Commerce - hreflang alternates for catalog URLs (sitemaps and page heads)
 *
 * Translated sites serve every catalog URL once per language (/product/oak/ and /th/product/oak/).
 * Search engines learn the pairs from xhtml:link alternates in the sitemap and <link hreflang> in
 * the page head. The language plugin builds each language's URL through its own API. Only
 * TranslatePress is auto-detected: it translates every URL the site serves, the plugin's own routes
 * included, so /th/product/oak/ exists. Polylang is not: in directory mode it prefixes only core
 * rewrite groups (PLL_Links_Directory::rewrite_rules leaves add_rewrite_rule() rules alone), so
 * /th/product/oak/ would 404. WPML is not either: whether it serves add_rewrite_rule() routes under
 * a language prefix is unverified (its source is not public), and advertising a URL that 404s is
 * worse than advertising none. Sites on those plugins can supply their own alternates through the
 * lesuto_sitemap_alternates filter. Sites with one language get no alternates, so their sitemaps
 * do not change.
 *
 * A language URL existing is not the same as it having content. Catalog pages (products,
 * collections, brands, store blog articles) show the catalog's own copy, which the SDK renders in
 * the store's language whatever the page language is, so /th/product/oak/ is the English page under
 * a Thai label. Advertised, Google treats the pair as duplicates and may keep the /th/ copy (Thai
 * prices for US searchers). So a catalog URL lists only the languages that carry its content: the
 * site default, plus locales the site names in lesuto_catalog_content_locales (for a site that
 * translates catalog pages, for example with TranslatePress machine translation). On a catalog page
 * in any other language, canonical and og:url point at the default-language URL and the language
 * plugin's own hreflang tags give way to these. The page keeps its language for the shopper.
 *
 * Filters:
 *   lesuto_sitemap_hreflang_autodetect (bool, default true): set false to skip auto-detection.
 *   lesuto_catalog_content_locales (string[] WordPress locales, default []): languages besides the
 *     default whose catalog pages are translated. Listed ones get alternates and keep their own
 *     canonical.
 *   lesuto_sitemap_alternates (array hreflang => URL, string $loc, string $kind): add, change or
 *     remove alternates for one URL. Return [] for none. The result is cached with the sitemap.
 *     $kind is the sitemap kind, or 'page' for the page head.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Sitemap_Hreflang {

    /** @var array<int, array{locale: string, hreflang: string, convert: callable, default: bool}>|null */
    private static $languages = null;

    public static function init(): void {
        // After TranslatePress (99999), which turns these URLs into the current language's.
        foreach ( [ 'wpseo_canonical', 'rank_math/frontend/canonical', 'get_canonical_url', 'wpseo_opengraph_url', 'rank_math/opengraph/facebook/og_url', 'rank_math/opengraph/url' ] as $tag ) {
            add_filter( $tag, [ __CLASS__, 'filter_catalog_url' ], PHP_INT_MAX );
        }
        add_filter( 'trp-exclude-hreflang', [ __CLASS__, 'exclude_language_plugin_hreflang' ] );
        add_action( 'wp_head', [ __CLASS__, 'render_page_hreflang' ], 2 );
    }

    /**
     * hreflang => absolute URL for one sitemap URL, x-default last. Empty unless at least two
     * languages remain after the filter.
     *
     * @return array<string, string>
     */
    public static function alternates( string $loc, string $kind ): array {
        $detected = [];
        if ( apply_filters( 'lesuto_sitemap_hreflang_autodetect', true ) ) {
            foreach ( self::content_languages() as $lang ) {
                $href = self::convert( $lang['convert'], $loc );
                if ( $href === '' ) {
                    continue;
                }
                $detected[ $lang['hreflang'] ] = $href;
                if ( $lang['default'] ) {
                    $detected['x-default'] = $href;
                }
            }
        }
        $filtered = apply_filters( 'lesuto_sitemap_alternates', $detected, $loc, $kind );
        return self::clean( is_array( $filtered ) ? $filtered : [] );
    }

    /**
     * Changes when the site's language setup changes, so cached sitemaps rebuild.
     */
    public static function signature(): string {
        if ( ! apply_filters( 'lesuto_sitemap_hreflang_autodetect', true ) ) {
            return 'off';
        }
        $parts = [];
        foreach ( self::languages() as $lang ) {
            $parts[] = $lang['hreflang'] . ( $lang['default'] ? '*' : '' ) . ( self::has_content( $lang ) ? '' : '-' );
        }
        return $parts ? implode( ',', $parts ) : 'none';
    }

    /**
     * Canonical and og:url on a catalog page in a language without its content: the
     * default-language URL. Other pages, and translated catalog pages, keep theirs.
     *
     * @param mixed $url
     * @return mixed
     */
    public static function filter_catalog_url( $url ) {
        // No language plugin: nothing to convert, and no product lookup (memoized anyway) runs.
        if ( ! is_string( $url ) || $url === '' || ! self::languages() || self::catalog_page_url() === '' ) {
            return $url;
        }
        $current = self::current_language();
        if ( $current === null || self::has_content( $current ) ) {
            return $url;
        }
        $default = self::default_language();
        $href    = $default ? self::convert( $default['convert'], $url ) : '';
        return $href !== '' ? $href : $url;
    }

    /** Catalog pages print their own hreflang (render_page_hreflang) in place of TranslatePress's. */
    public static function exclude_language_plugin_hreflang( $exclude ) {
        return self::catalog_page_url() !== '' ? true : $exclude;
    }

    public static function render_page_hreflang(): void {
        $url = self::catalog_page_url();
        if ( $url === '' || ! self::languages() ) {
            return;
        }
        $default = self::default_language();
        $loc     = $default ? self::convert( $default['convert'], $url ) : '';
        foreach ( self::alternates( $loc !== '' ? $loc : $url, 'page' ) as $hreflang => $href ) {
            echo '<link rel="alternate" hreflang="' . esc_attr( (string) $hreflang ) . '" href="' . esc_url( (string) $href ) . '" />' . "\n";
        }
    }

    /** This request's catalog URL (product, collection, store blog article), or '' off catalog pages. */
    private static function catalog_page_url(): string {
        return class_exists( 'Lesuto_SEO' ) ? Lesuto_SEO::instance()->catalog_page_url() : '';
    }

    /**
     * Languages whose catalog pages carry content: the default and the site's listed locales.
     *
     * @return array<int, array{locale: string, hreflang: string, convert: callable, default: bool}>
     */
    private static function content_languages(): array {
        return array_values( array_filter( self::languages(), [ __CLASS__, 'has_content' ] ) );
    }

    /** @param array{locale: string, default: bool} $lang */
    private static function has_content( array $lang ): bool {
        if ( $lang['default'] ) {
            return true;
        }
        $listed = apply_filters( 'lesuto_catalog_content_locales', [] );
        return is_array( $listed ) && in_array( $lang['locale'], array_map( 'strval', $listed ), true );
    }

    /** @return array{locale: string, hreflang: string, convert: callable, default: bool}|null */
    private static function default_language(): ?array {
        foreach ( self::languages() as $lang ) {
            if ( $lang['default'] ) {
                return $lang;
            }
        }
        return null;
    }

    /**
     * The language this request is served in, or null when no language plugin says.
     *
     * @return array{locale: string, hreflang: string, convert: callable, default: bool}|null
     */
    private static function current_language(): ?array {
        $locale = isset( $GLOBALS['TRP_LANGUAGE'] ) ? (string) $GLOBALS['TRP_LANGUAGE'] : '';
        foreach ( self::languages() as $lang ) {
            if ( $locale !== '' && $lang['locale'] === $locale ) {
                return $lang;
            }
        }
        return null;
    }

    /**
     * @param array<mixed, mixed> $alternates
     * @return array<string, string>
     */
    public static function clean( array $alternates ): array {
        $out     = [];
        $default = '';
        foreach ( $alternates as $code => $href ) {
            $code = trim( (string) $code );
            $href = trim( (string) $href );
            if ( ! preg_match( '/^(x-default|[a-z]{2,3}(-[a-z0-9]{2,8})*)$/i', $code ) ) {
                continue;
            }
            if ( ! preg_match( '#^https?://[^\s<>"\']+$#i', $href ) ) {
                continue;
            }
            if ( strtolower( $code ) === 'x-default' ) {
                $default = $href;
                continue;
            }
            $out[ $code ] = $href;
        }
        if ( count( $out ) < 2 ) {
            return [];
        }
        if ( $default !== '' ) {
            $out['x-default'] = $default;
        }
        return $out;
    }

    /**
     * @return array<int, array{locale: string, hreflang: string, convert: callable, default: bool}>
     */
    private static function languages(): array {
        if ( self::$languages === null ) {
            try {
                self::$languages = self::translatepress();
            } catch ( \Throwable $e ) {
                self::$languages = [];
            }
        }
        return self::$languages;
    }

    private static function convert( callable $convert, string $loc ): string {
        try {
            $href = $convert( $loc );
        } catch ( \Throwable $e ) {
            return '';
        }
        return is_string( $href ) ? $href : '';
    }

    /** WordPress locale (pt_BR, de_DE_formal) to a BCP 47 hreflang (pt-BR, de-DE). */
    public static function locale_to_hreflang( string $locale ): string {
        $locale = (string) preg_replace( '/_(formal|informal)$/i', '', trim( $locale ) );
        return str_replace( '_', '-', $locale );
    }

    /**
     * TranslatePress: published languages from its settings, URLs from its URL converter.
     *
     * @return array<int, array{locale: string, hreflang: string, convert: callable, default: bool}>
     */
    private static function translatepress(): array {
        if ( ! class_exists( 'TRP_Translate_Press' ) || ! method_exists( 'TRP_Translate_Press', 'get_trp_instance' ) ) {
            return [];
        }
        $trp       = \TRP_Translate_Press::get_trp_instance();
        $settings  = $trp->get_component( 'settings' );
        $converter = $trp->get_component( 'url_converter' );
        if ( ! is_object( $settings ) || ! is_object( $converter ) || ! method_exists( $converter, 'get_url_for_language' ) ) {
            return [];
        }
        $config    = (array) $settings->get_settings();
        $published = (array) ( $config['publish-languages'] ?? [] );
        $default   = (string) ( $config['default-language'] ?? '' );
        $out       = [];
        foreach ( $published as $locale ) {
            $locale = (string) $locale;
            if ( $locale === '' ) {
                continue;
            }
            $out[] = [
                'locale'   => $locale,
                'hreflang' => self::locale_to_hreflang( $locale ),
                'convert'  => static function ( string $loc ) use ( $converter, $locale ) {
                    return $converter->get_url_for_language( $locale, $loc, '' );
                },
                'default'  => $locale === $default,
            ];
        }
        return $out;
    }
}
