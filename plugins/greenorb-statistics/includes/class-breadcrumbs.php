<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * GreenOrbStatistics_Breadcrumbs
 *
 * Builds and renders a context-aware breadcrumb trail across all GreenOrb Statistics
 * admin pages. The trail is encoded as a URL-encoded JSON array in the greenorb_crumbs
 * URL parameter, so each page knows the full path the user navigated through.
 *
 * Usage in a render method:
 *   $crumbs    = GreenOrbStatistics_Breadcrumbs::get_incoming();          // decode trail from $_GET
 *   $out_trail = GreenOrbStatistics_Breadcrumbs::append( $crumbs, 'greenorb-slug', 'Label' );
 *   $link      = GreenOrbStatistics_Breadcrumbs::stamp( $link, $out_trail ); // attach to outgoing URLs
 *   // pass 'breadcrumbs' => $crumbs, 'breadcrumb_title' => 'Label' to GreenOrbStatistics_View::render
 *
 * Usage in a template:
 *   <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['breadcrumb_title'] ); ?>
 *
 * CSS classes use BEM naming so themes can override any part:
 *   .greenorb-breadcrumbs, .greenorb-breadcrumbs__list, .greenorb-breadcrumbs__item,
 *   .greenorb-breadcrumbs__item--current, .greenorb-breadcrumbs__link, .greenorb-breadcrumbs__sep
 */
class GreenOrbStatistics_Breadcrumbs {

    /**
     * Decode a greenorb_crumbs parameter value into an array of crumb items.
     * Each item: [ 's' => slug, 'l' => label, 'u' => url ]
     *
     * The parameter is a URL-encoded JSON array (produced by encode()).
     * PHP already URL-decodes $_GET values, so $param arrives as raw JSON.
     */
    public static function decode( string $param ): array {
        if ( $param === '' ) return [];
        $items = json_decode( $param, true );
        if ( ! is_array( $items ) ) return [];
        $out = [];
        foreach ( $items as $item ) {
            if ( ! is_array( $item ) || empty( $item['s'] ) || empty( $item['l'] ) ) continue;
            $out[] = [
                's' => sanitize_key( $item['s'] ),
                'l' => sanitize_text_field( $item['l'] ),
                'u' => ! empty( $item['u'] )
                        ? esc_url_raw( $item['u'] )
                        : admin_url( 'admin.php?page=' . sanitize_key( $item['s'] ) ),
            ];
        }
        return $out;
    }

    /**
     * Read and decode the incoming crumb trail from the current request.
     */
    public static function get_incoming(): array {
        // Do NOT run the raw value through sanitize_text_field(): it strips %XX
        // octets and corrupts crumb URLs that carry encoded params (e.g. a journey
        // route=…%3A…%2C…). decode() sanitises each field individually instead
        // (sanitize_key slug · sanitize_text_field label · esc_url_raw URL).
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only nav state; decode() sanitises each field (sanitize_key/sanitize_text_field/esc_url_raw). sanitize_text_field here would corrupt %XX-encoded crumb URLs.
        $raw = isset( $_GET['greenorb_crumbs'] ) ? wp_unslash( $_GET['greenorb_crumbs'] ) : '';
        return self::decode( is_string( $raw ) ? $raw : '' );
    }

    /**
     * Append the current page to a trail, returning the extended array.
     * Use the returned array when stamping outgoing links.
     *
     * Deduplication: if the slug already exists in the trail, the trail is
     * truncated at that point before appending, preventing loops.
     * Length cap: the trail is capped at 5 items (Overview preserved at index 0)
     * to stop URLs growing unbounded on deep navigation.
     */
    public static function append( array $trail, string $slug, string $label, string $url = '' ): array {
        // Truncate at any existing occurrence of this slug to prevent loops.
        foreach ( $trail as $i => $crumb ) {
            if ( $crumb['s'] === $slug ) {
                $trail = array_slice( $trail, 0, $i );
                break;
            }
        }

        $trail[] = [
            's' => $slug,
            'l' => $label,
            'u' => $url ?: admin_url( 'admin.php?page=' . $slug ),
        ];

        // Cap at 5 items: keep index 0 (Overview) and the 4 most recent items.
        if ( count( $trail ) > 5 ) {
            $trail = array_merge(
                array_slice( $trail, 0, 1 ),
                array_slice( $trail, -4 )
            );
        }

        return $trail;
    }

    /**
     * Encode a trail array into the string used as the greenorb_crumbs parameter.
     * Returns plain JSON; add_query_arg / http_build_query handles URL-encoding.
     */
    public static function encode( array $trail ): string {
        return wp_json_encode( $trail ) ?: '';
    }

    /**
     * Append the greenorb_crumbs parameter to an existing admin URL.
     *
     * The JSON must be rawurlencode()'d here: WordPress's add_query_arg() does
     * NOT URL-encode its values (build_query() calls _http_build_query() with
     * urlencode disabled). Without encoding, the trail JSON — which embeds full
     * admin URLs containing &from=…&to=… — leaks its inner '&' separators into
     * the top-level query string, clobbering the page's own range params (e.g.
     * 'to' ends up as '2026-01-31]'), and its '{}"' get mangled by esc_url() in
     * templates. Encoding exactly once is correct: the browser decodes it back
     * to raw JSON in $_GET before get_incoming() reads it.
     */
    public static function stamp( string $url, array $trail ): string {
        if ( empty( $trail ) ) return $url;
        return add_query_arg( 'greenorb_crumbs', rawurlencode( self::encode( $trail ) ), $url );
    }

    /**
     * Render the breadcrumb nav HTML.
     *
     * @param array  $trail   Ancestor crumb items (everything BEFORE the current page).
     * @param string $current Display name for the current page (shown as non-linked text).
     */
    public static function render( array $trail, string $current ): void {
        // Always guarantee Overview as the root.
        if ( empty( $trail ) || $trail[0]['s'] !== 'greenorb-statistics' ) {
            array_unshift( $trail, [
                's' => 'greenorb-statistics',
                'l' => 'Overview',
                'u' => admin_url( 'admin.php?page=greenorb-statistics' ),
            ] );
        }
        ?>
        <nav class="greenorb-breadcrumbs" aria-label="GreenOrb Statistics navigation">
            <ol class="greenorb-breadcrumbs__list">
                <?php foreach ( $trail as $crumb ) : ?>
                <li class="greenorb-breadcrumbs__item">
                    <a class="greenorb-breadcrumbs__link" href="<?php echo esc_url( $crumb['u'] ); ?>">
                        <?php echo esc_html( $crumb['l'] ); ?>
                    </a>
                    <span class="greenorb-breadcrumbs__sep" aria-hidden="true">›</span>
                </li>
                <?php endforeach; ?>
                <li class="greenorb-breadcrumbs__item greenorb-breadcrumbs__item--current" aria-current="page">
                    <?php echo esc_html( $current ); ?>
                </li>
            </ol>
        </nav>
        <?php
    }
}
