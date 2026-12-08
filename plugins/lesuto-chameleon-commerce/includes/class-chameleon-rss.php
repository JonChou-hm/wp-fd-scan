<?php
/**
 * Product RSS for Pinterest pin autogen (and any RSS reader).
 *
 * Pinterest claims the merchant domain, so the feed must live on this site
 * (`/feed/lcc-pinterest/`, legacy `/feed/pinterest/`, and `/?feed=pinterest`), not only on api.lesuto.com.
 * Item shape follows RSS 2.0 + Media RSS + enclosure, which is what
 * Pinterest RSS-to-pin expects. The g: fields (brand, condition, identifier_exists,
 * product_type, shipping) make the same URL a valid Google Merchant Center and Pinterest
 * catalog source.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Rss {

    const FEED_SLUG = 'lcc-pinterest';
    const FEED_SLUG_LEGACY = 'pinterest';
    /** Products per catalog request. chameleonSearch returns at most 100 per page; the feed walks every page. */
    const PAGE_SIZE = 100;
    /** Pinterest allows 10,000 description characters, Google 5,000. */
    const DESCRIPTION_MAX = 5000;
    /** Google title limit (Pinterest allows 500). */
    const TITLE_MAX = 150;
    /** Google brand limit. */
    const BRAND_MAX = 70;
    /** Google product_type limit. */
    const PRODUCT_TYPE_MAX = 750;
    const RSS_XML_PATH = '/rss.xml';

    private static $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'init', [ $this, 'register_feed' ] );
        add_filter( 'feed_content_type', [ $this, 'content_type' ], 10, 2 );
        add_action( 'wp_head', [ $this, 'output_link_tag' ], 4 );
        add_action( 'init', [ $this, 'maybe_flush_rewrites' ], 20 );
        add_action( 'template_redirect', [ $this, 'maybe_serve_rss_xml' ], 0 );
    }

    public function register_feed(): void {
        add_feed( self::FEED_SLUG, [ $this, 'render' ] );
        add_rewrite_rule( '^feed/' . self::FEED_SLUG_LEGACY . '/?$', 'index.php?feed=' . self::FEED_SLUG, 'top' );
        add_rewrite_rule( '^rss\.xml$', 'index.php?feed=' . self::FEED_SLUG, 'top' );
        add_filter( 'request', [ $this, 'map_legacy_feed_query' ] );
    }

    /**
     * Keep historical Pinterest claim URLs (/feed/pinterest/ and ?feed=pinterest)
     * without registering an unprefixed add_feed() slug.
     *
     * @param array<string, mixed> $vars
     * @return array<string, mixed>
     */
    public function map_legacy_feed_query( array $vars ): array {
        if ( isset( $vars['feed'] ) && $vars['feed'] === self::FEED_SLUG_LEGACY ) {
            $vars['feed'] = self::FEED_SLUG;
        }
        return $vars;
    }

    /**
     * One-time rewrite flush so /feed/lcc-pinterest/ and /feed/pinterest/ exist after plugin update.
     */
    public function maybe_flush_rewrites(): void {
        $flag = 'lesuto_rss_rewrite_prefixed';
        if ( get_option( $flag ) ) {
            return;
        }
        $this->register_feed();
        flush_rewrite_rules( false );
        update_option( $flag, '1', false );
    }

    public function content_type( $ctype, $type ) {
        if ( $type === self::FEED_SLUG ) {
            return 'application/rss+xml';
        }
        return $ctype;
    }

    public static function feed_url(): string {
        $path = (string) apply_filters( 'lesuto_rss_feed_path', '/feed/' . self::FEED_SLUG . '/' );
        return home_url( $path );
    }

    public static function rss_xml_url(): string {
        return home_url( self::RSS_XML_PATH );
    }

    /**
     * Same catalog as /feed/lcc-pinterest/. Website Manager and historical Pinterest
     * claimed-domain setup use https://{merchant}/rss.xml.
     */
    public static function is_enabled(): bool {
        if ( ! class_exists( 'Lesuto_Settings' ) || ! Lesuto_Settings::is_connected() ) {
            return false;
        }
        return (bool) get_option( 'lesuto_enable_rss', true );
    }

    public function maybe_serve_rss_xml(): void {
        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        $path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
        $home_path   = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
        if ( ! self::is_rss_xml_path( $path, $home_path ) ) {
            return;
        }
        // WordPress already marked this request 404 when the rewrite rule was not flushed yet.
        status_header( 200 );
        $this->render();
    }

    /**
     * Only {home}/rss.xml is the catalog. /blog/rss.xml and other prefixes stay normal 404s,
     * otherwise every path ending in rss.xml served the feed with a 404 status.
     */
    public static function is_rss_xml_path( string $path, string $home_path ): bool {
        $expected = rtrim( $home_path, '/' ) . self::RSS_XML_PATH;
        return $path === $expected || $path === $expected . '/';
    }

    public function output_link_tag(): void {
        if ( ! self::is_enabled() ) {
            return;
        }
        echo '<link rel="alternate" type="application/rss+xml" title="'
            . esc_attr( get_bloginfo( 'name' ) . ' products' )
            . '" href="' . esc_url( self::feed_url() ) . '" />' . "\n";
        echo '<link rel="alternate" type="application/rss+xml" title="'
            . esc_attr( get_bloginfo( 'name' ) . ' product catalog' )
            . '" href="' . esc_url( self::rss_xml_url() ) . '" />' . "\n";
    }

    public function render(): void {
        if ( ! self::is_enabled() ) {
            status_header( 503 );
            echo 'Product feed unavailable';
            return;
        }

        $product_type = (string) apply_filters( 'lesuto_rss_product_type', '' );
        $country      = self::feed_country();
        if ( $country === '' ) {
            // With no country the catalog answers every country's rows in their own currencies.
            status_header( 503 );
            header( 'Retry-After: 300' );
            echo 'Product feed temporarily unavailable';
            return;
        }
        $first        = Lesuto_API::get_products( 1, self::PAGE_SIZE, null, '', 'newest', $product_type, $country );
        if ( ! is_array( $first ) ) {
            status_header( 503 );
            header( 'Retry-After: 300' );
            echo 'Product feed temporarily unavailable';
            return;
        }
        if ( function_exists( 'set_time_limit' ) ) {
            // Large catalogs need one catalog request per 100 products.
            @set_time_limit( 300 );
        }

        $site  = get_bloginfo( 'name' );
        $home  = home_url( '/' );
        $desc  = $site . ' product catalog for Pinterest';
        $built = gmdate( DATE_RSS );

        // Buffer the body: a catalog page that fails half way must not publish a partial
        // feed, because Pinterest and Google delete every product missing from a fetch.
        ob_start();
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/" xmlns:g="http://base.google.com/ns/1.0">' . "\n";
        echo "<channel>\n";
        echo '  <title>' . esc_xml( $site ) . "</title>\n";
        echo '  <link>' . esc_xml( $home ) . "</link>\n";
        echo '  <description>' . esc_xml( $desc ) . "</description>\n";
        echo "  <language>en-us</language>\n";
        echo '  <lastBuildDate>' . esc_xml( $built ) . "</lastBuildDate>\n";
        echo '  <atom:link href="' . esc_xml( self::feed_url() ) . '" rel="self" type="application/rss+xml" />' . "\n";

        $seen  = [];
        $total = isset( $first['totalItems'] ) ? (int) $first['totalItems'] : 0;
        $page  = 1;
        $read  = 0;
        $result = $first;
        $complete = true;
        while ( true ) {
            $raw_items = isset( $result['items'] ) && is_array( $result['items'] ) ? $result['items'] : [];
            if ( ! $raw_items ) {
                // An empty page before the total is reached is a short read, not the end.
                if ( $page > 1 && $read < $total ) {
                    $complete = false;
                }
                break;
            }
            $read += count( $raw_items );
            foreach ( $this->unique_catalog_items( $raw_items, $seen ) as $item ) {
                $this->render_item( $item, $country );
            }
            if ( $read >= $total ) {
                break;
            }
            $page++;
            $result = Lesuto_API::get_products( $page, self::PAGE_SIZE, null, '', 'newest', $product_type, $country );
            if ( ! is_array( $result ) ) {
                $complete = false;
                break;
            }
        }

        echo "</channel>\n</rss>";
        if ( ! $complete ) {
            ob_end_clean();
            status_header( 503 );
            header( 'Retry-After: 300' );
            echo 'Product feed temporarily unavailable';
            exit;
        }
        header( 'Content-Type: application/rss+xml; charset=UTF-8' );
        header( 'Cache-Control: public, max-age=900' );
        header( 'X-Content-Type-Options: nosniff' );
        ob_end_flush();
        exit;
    }

    /**
     * The one country the feed is priced and shipped for. A crawler document, so never the
     * fetching visitor's country: the site's shopper location, else the channel's own country.
     * '' only when neither is known.
     */
    private static function feed_country(): string {
        $country = class_exists( 'Lesuto_Country' ) ? Lesuto_Country::store_default() : '';
        if ( $country === '' && method_exists( 'Lesuto_API', 'channel_country' ) ) {
            $country = Lesuto_API::channel_country();
        }
        return $country;
    }

    /**
     * Plain text for a feed: tags stripped, entities decoded, whitespace collapsed,
     * characters XML 1.0 forbids removed, cut on a word boundary.
     */
    public static function feed_text( string $value, int $max ): string {
        $text = wp_strip_all_tags( self::mark_block_breaks( $value ) );
        $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $text = self::strip_invalid_xml_chars( $text );
        $text = self::join_lines( $text );
        $length = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
        if ( $length <= $max ) {
            return $text;
        }
        $cut  = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max - 3, 'UTF-8' ) : substr( $text, 0, $max - 3 );
        $last = strrpos( $cut, ' ' );
        if ( false !== $last && $last >= (int) floor( strlen( $cut ) * 0.6 ) ) {
            $cut = substr( $cut, 0, $last );
        }
        return rtrim( $cut, " ,;:.-" ) . '...';
    }

    /**
     * Catalog descriptions are block HTML with no whitespace between tags (plan specs are a
     * heading, a table and lists), so stripping tags alone runs words together
     * ("At a GlanceLiving Area1,734 sq ft"). Mark where each block ends first: a line per
     * block, "Label: value" per table row, and a colon after a heading.
     */
    private static function mark_block_breaks( string $html ): string {
        $html = (string) preg_replace( '#</t[dh]>\s*<t[dh](?:\s[^>]*)?>#i', ': ', $html );
        $html = (string) preg_replace( '#</h[1-6]>#i', ":\n", $html );
        $html = (string) preg_replace( '#<br\s*/?>#i', "\n", $html );
        return (string) preg_replace( '#</(?:p|div|li|tr|ul|ol|dl|dt|dd|table|thead|tbody|section|article|blockquote|figcaption)>#i', "\n", $html );
    }

    /**
     * One line of feed text from the marked lines: each line but the last ends as a
     * sentence, and a heading colon gives way to the heading's own ? or !.
     */
    private static function join_lines( string $text ): string {
        $lines = [];
        foreach ( preg_split( '/\R/u', $text ) ?: [] as $line ) {
            $line = trim( (string) preg_replace( '/\s+/u', ' ', $line ) );
            if ( $line !== '' ) {
                $lines[] = (string) preg_replace( '/([.!?:]):$/u', '$1', $line );
            }
        }
        $last = count( $lines ) - 1;
        foreach ( $lines as $i => $line ) {
            if ( $i < $last && ! preg_match( '/[.!?:;,]$/u', $line ) ) {
                $lines[ $i ] = $line . '.';
            }
        }
        return implode( ' ', $lines );
    }

    /** Remove characters XML 1.0 does not allow (control characters, lone surrogates, U+FFFE/U+FFFF). */
    public static function strip_invalid_xml_chars( string $value ): string {
        $clean = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value );
        return is_string( $clean ) ? $clean : '';
    }

    /**
     * One item per product across every page (a product never repeats).
     *
     * @param array<int, mixed>   $items
     * @param array<string, bool> $seen  Keys already written, shared across pages.
     * @return array<int, array<string, mixed>>
     */
    private function unique_catalog_items( array $items, array &$seen ): array {
        $out  = [];
        foreach ( $items as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $id   = isset( $item['productId'] ) ? (string) $item['productId'] : '';
            $slug = isset( $item['slug'] ) ? (string) $item['slug'] : '';
            $key  = $id !== '' ? $id : $slug;
            if ( $key === '' || isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            $out[]        = $item;
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $item
     * @param string               $country Store country (ISO 3166-1 alpha-2) or '' when unknown.
     */
    private function render_item( array $item, string $country ): void {
        $name = isset( $item['productName'] ) ? self::title_case_shouting( self::feed_text( (string) $item['productName'], self::TITLE_MAX ) ) : '';
        $name = $name === '' ? '' : self::feed_text( self::plan_title( $name, $item ), self::TITLE_MAX );
        if ( $name === '' ) {
            return;
        }
        $slug = isset( $item['slug'] ) ? (string) $item['slug'] : '';
        $id   = isset( $item['productId'] ) ? (string) $item['productId'] : $slug;
        $link = $slug !== '' ? Lesuto_Chameleon_Commerce::resolve_product_url( $slug ) : home_url( '/' );
        $text = isset( $item['description'] ) ? self::feed_text( (string) $item['description'], self::DESCRIPTION_MAX ) : '';
        if ( $text === '' ) {
            // Pinterest and Google both require a description.
            $text = $name;
        }
        $image = '';
        if ( isset( $item['productAsset']['preview'] ) ) {
            $image = esc_url_raw( (string) $item['productAsset']['preview'] );
            if ( strpos( $image, 'http://' ) === 0 ) {
                $image = 'https://' . substr( $image, 7 );
            }
        }
        if ( $image === '' ) {
            return;
        }
        $price        = $this->format_g_price( $item );
        $availability = $this->availability_for_item( $item );
        $mime  = self::mime_from_url( $image );

        echo "  <item>\n";
        echo '    <title>' . esc_xml( $name ) . "</title>\n";
        echo '    <link>' . esc_xml( $link ) . "</link>\n";
        echo '    <guid isPermaLink="true">' . esc_xml( $link ) . "</guid>\n";
        if ( $text !== '' ) {
            echo '    <description>' . esc_xml( $text ) . "</description>\n";
        }
        if ( $image !== '' ) {
            echo '    <enclosure url="' . esc_xml( $image ) . '" type="' . esc_xml( $mime ) . '" length="0" />' . "\n";
            echo '    <media:content url="' . esc_xml( $image ) . '" medium="image" type="' . esc_xml( $mime ) . '">' . "\n";
            echo '      <media:title>' . esc_xml( $name ) . "</media:title>\n";
            echo "    </media:content>\n";
            echo '    <g:image_link>' . esc_xml( $image ) . "</g:image_link>\n";
        }
        if ( $price !== '' ) {
            echo '    <g:price>' . esc_xml( $price ) . "</g:price>\n";
        }
        echo '    <g:availability>' . esc_xml( $availability ) . "</g:availability>\n";
        if ( $id !== '' ) {
            echo '    <g:id>' . esc_xml( $id ) . "</g:id>\n";
        }
        echo "    <g:condition>new</g:condition>\n";
        $brand = self::brand_for_item( $item );
        if ( $brand !== '' ) {
            echo '    <g:brand>' . esc_xml( $brand ) . "</g:brand>\n";
        }
        // Catalog rows carry no GTIN or MPN, so Google must not expect one.
        echo "    <g:identifier_exists>no</g:identifier_exists>\n";
        $type = self::product_type_for_item( $item );
        if ( $type !== '' ) {
            echo '    <g:product_type>' . esc_xml( $type ) . "</g:product_type>\n";
        }
        if ( $price !== '' && $country !== '' && self::ships_free( $item ) ) {
            $currency = substr( $price, (int) strrpos( $price, ' ' ) + 1 );
            echo "    <g:shipping>\n";
            echo '      <g:country>' . esc_xml( $country ) . "</g:country>\n";
            echo '      <g:price>' . esc_xml( '0.00 ' . $currency ) . "</g:price>\n";
            echo "    </g:shipping>\n";
        }
        echo "  </item>\n";
    }

    /**
     * Google and OpenAI require the real brand. The catalog brand first, then the plan
     * designer; never the store name, which is the seller, not the maker.
     *
     * @param array<string, mixed> $item
     */
    private static function brand_for_item( array $item ): string {
        $mappings = isset( $item['customProductMappings'] ) && is_array( $item['customProductMappings'] )
            ? $item['customProductMappings']
            : [];
        foreach ( [ $item['brandName'] ?? null, $mappings['planDesignerName'] ?? null ] as $candidate ) {
            $brand = is_string( $candidate ) ? self::feed_text( $candidate, self::BRAND_MAX ) : '';
            if ( $brand !== '' ) {
                return self::title_case_shouting( $brand );
            }
        }
        return '';
    }

    /**
     * "KEESEE ASSOCIATES" reads as "Keesee Associates" (Google rejects all-capital titles).
     * Only words of two or more capitals change, so a size's "x" and codes such as
     * "P18-01734-054A" stay as written; mixed case is the maker's own spelling.
     */
    private static function title_case_shouting( string $value ): string {
        if ( preg_match( '/[a-z]{2,}/', $value ) || ! preg_match( '/[A-Z]{3,}/', $value ) ) {
            return $value;
        }
        return (string) preg_replace_callback(
            '/\b[A-Z][A-Z]+\b/',
            static function ( array $word ): string {
                return ucfirst( strtolower( $word[0] ) );
            },
            $value
        );
    }

    /**
     * A house plan named only by its code or a one-word name ("3659", "Crowberry") says nothing
     * a shopper searches for. The strategy 3.1 title shape from the plan's own catalog data:
     * "3659: 3 Bed, 2.5 Bath, 1,694 Sq Ft Mountain House Plan", or "4234: 2,427 Sq Ft Garage
     * Plan" for a garage with no bedrooms. Names that already say
     * "plan" are kept, and baths under one (a lost full-bath count) are left out.
     *
     * @param array<string, mixed> $item
     */
    private static function plan_title( string $name, array $item ): string {
        $mappings = isset( $item['customProductMappings'] ) && is_array( $item['customProductMappings'] )
            ? $item['customProductMappings']
            : [];
        if ( ( $mappings['productType'] ?? '' ) !== 'home-plans' || stripos( $name, 'plan' ) !== false ) {
            return $name;
        }
        $attrs = json_decode( (string) ( $mappings['typeAttributes'] ?? '' ), true );
        if ( ! is_array( $attrs ) ) {
            return $name;
        }
        $parts = [];
        $beds  = (int) ( $attrs['beds'] ?? 0 );
        if ( $beds > 0 ) {
            $parts[] = $beds . ' Bed';
        }
        $baths = (int) ( $attrs['bathsFull'] ?? 0 ) + (int) ( $attrs['bathsThreeQuarter'] ?? 0 ) + 0.5 * (int) ( $attrs['bathsHalf'] ?? 0 );
        if ( $baths >= 1 ) {
            $parts[] = rtrim( rtrim( number_format( $baths, 1, '.', '' ), '0' ), '.' ) . ' Bath';
        }
        // Garages and shops have no finished living area; their total area is the size.
        $sqft = (int) ( $attrs['sqftFinished'] ?? 0 ) ?: ( $beds > 0 ? 0 : (int) ( $attrs['sqftTotal'] ?? 0 ) );
        if ( $sqft > 0 ) {
            $parts[] = number_format( $sqft ) . ' Sq Ft';
        }
        if ( ! $parts ) {
            return $name;
        }
        $styles = isset( $attrs['styles'] ) && is_array( $attrs['styles'] ) ? $attrs['styles'] : [];
        $style  = isset( $styles[0] ) && is_string( $styles[0] ) ? ucwords( trim( (string) preg_replace( '/[-_]+/', ' ', $styles[0] ) ) ) : '';
        $label  = ( $style === 'Garage' && $beds === 0 ) ? 'Garage Plan' : ltrim( $style . ' House Plan' );
        return $name . ': ' . implode( ', ', $parts ) . ' ' . $label;
    }

    /**
     * "furniture-seating" becomes "Furniture Seating".
     *
     * @param array<string, mixed> $item
     */
    private static function product_type_for_item( array $item ): string {
        $code = isset( $item['customProductMappings']['productType'] ) ? (string) $item['customProductMappings']['productType'] : '';
        $words = trim( (string) preg_replace( '/[\s_-]+/', ' ', $code ) );
        return $words === '' ? '' : ucwords( strtolower( self::feed_text( $words, self::PRODUCT_TYPE_MAX ) ) );
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function ships_free( array $item ): bool {
        return ! empty( $item['customProductMappings']['freeShipping'] );
    }

    /**
     * @param array<string, mixed> $item
     */
    private function availability_for_item( array $item ): string {
        $mappings = isset( $item['customProductMappings'] ) && is_array( $item['customProductMappings'] )
            ? $item['customProductMappings']
            : [];
        if ( array_key_exists( 'inStock', $mappings ) ) {
            return ! empty( $mappings['inStock'] ) ? 'in stock' : 'out of stock';
        }
        return 'in stock';
    }

    /**
     * @param array<string, mixed> $item
     */
    private function format_g_price( array $item ): string {
        $block = isset( $item['priceWithTax'] ) ? $item['priceWithTax'] : null;
        $cents = 0;
        if ( is_array( $block ) ) {
            if ( isset( $block['value'] ) ) {
                $cents = (int) $block['value'];
            } elseif ( isset( $block['min'] ) ) {
                $cents = (int) $block['min'];
            }
        }
        if ( $cents <= 0 ) {
            return '';
        }
        $code = isset( $item['currencyCode'] ) ? strtoupper( (string) $item['currencyCode'] ) : 'USD';
        return number_format( $cents / 100, 2, '.', '' ) . ' ' . $code;
    }

    private static function mime_from_url( string $url ): string {
        $path = strtolower( strtok( $url, '?' ) );
        if ( substr( $path, -4 ) === '.png' ) {
            return 'image/png';
        }
        if ( substr( $path, -5 ) === '.webp' ) {
            return 'image/webp';
        }
        if ( substr( $path, -4 ) === '.gif' ) {
            return 'image/gif';
        }
        return 'image/jpeg';
    }

}
