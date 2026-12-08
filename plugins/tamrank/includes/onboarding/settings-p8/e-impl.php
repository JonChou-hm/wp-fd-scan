<?php
/**
 * TamRank settings takeover, P8e (1.3.16): the crawl cleanup card and the
 * takeover from Yoast SEO and All in One SEO. Loaded by TamRank_Settings_P8e
 * only when one of these is needed, not on every admin request.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class TamRank_Settings_P8e_Impl {

    /**
     * Group => [ title, hint, [ switch => label ] ].
     * @return array
     */
    private static function groups() {
        return array(
            'head' => array(
                tamrank__( 'p8e_group_head', 'Links and headers' ),
                '',
                array(
                    'shortlinks'        => tamrank__( 'p8e_shortlinks', 'Shortlink (?p=123)' ),
                    'rest_api_links'    => tamrank__( 'p8e_rest_api_links', 'Links to the REST API' ),
                    'rsd_wlw_links'     => tamrank__( 'p8e_rsd_wlw_links', 'RSD and Windows Live Writer links' ),
                    'oembed_links'      => tamrank__( 'p8e_oembed_links', 'oEmbed links' ),
                    'generator'         => tamrank__( 'p8e_generator', 'WordPress version (generator tag)' ),
                    'emoji_scripts'     => tamrank__( 'p8e_emoji_scripts', 'Emoji script and styles' ),
                    'powered_by_header' => tamrank__( 'p8e_powered_by_header', 'X-Powered-By header' ),
                    'pingback_header'   => tamrank__( 'p8e_pingback_header', 'X-Pingback header' ),
                ),
            ),
            'feeds' => array(
                tamrank__( 'p8e_group_feeds', 'Feeds' ),
                tamrank__( 'p8e_feeds_hint', 'A removed feed loses its link in the page head and sends readers to the page it belongs to (301).' ),
                array(
                    'feed_global'            => tamrank__( 'p8e_feed_global', 'Main posts feed' ),
                    'feed_global_comments'   => tamrank__( 'p8e_feed_global_comments', 'Main comments feed (and with it the comment feeds of posts)' ),
                    'feed_post_comments'     => tamrank__( 'p8e_feed_post_comments', 'Comment feeds of posts and pages' ),
                    'feed_authors'           => tamrank__( 'p8e_feed_authors', 'Author feeds' ),
                    'feed_categories'        => tamrank__( 'p8e_feed_categories', 'Category feeds' ),
                    'feed_tags'              => tamrank__( 'p8e_feed_tags', 'Tag feeds' ),
                    'feed_custom_taxonomies' => tamrank__( 'p8e_feed_custom_taxonomies', 'Feeds of other taxonomies' ),
                    'feed_post_types'        => tamrank__( 'p8e_feed_post_types', 'Post type archive feeds' ),
                    'feed_search'            => tamrank__( 'p8e_feed_search', 'Search result feeds' ),
                    'feed_atom_rdf'          => tamrank__( 'p8e_feed_atom_rdf', 'Atom and RDF feeds' ),
                ),
            ),
            'search' => array(
                tamrank__( 'p8e_group_search', 'Internal search' ),
                tamrank__( 'p8e_search_hint', 'Spam searches go to the home page (301). Search results stay noindex either way.' ),
                array(
                    'search_cleanup'     => tamrank__( 'p8e_search_cleanup', 'Shorten long search terms' ),
                    'search_limit'       => array( 'number', tamrank__( 'p8e_search_limit', 'Maximum number of characters' ) ),
                    'search_emoji'       => tamrank__( 'p8e_search_emoji', 'Send searches with emoji or special characters to the home page' ),
                    'search_patterns'    => tamrank__( 'p8e_search_patterns', 'Send searches with common spam patterns to the home page' ),
                    'search_pretty_urls' => tamrank__( 'p8e_search_pretty_urls', 'Redirect /search/term/ to /?s=term' ),
                ),
            ),
        );
    }

    /**
     * tamrank_settings_technical_cards: the crawl cleanup card.
     * @return void
     */
    public static function render_card() {
        $s    = TamRank_Crawl_Cleanup::get_settings();
        $name = TamRank_Crawl_Cleanup::OPTION;
        ?>
        <div class="tr-card" id="tr-crawl-cleanup">
            <div class="tr-card-header">
                <div>
                    <h2 class="tr-card-title"><?php tamrank_e( 'p8e_card_title', 'Crawl cleanup' ); ?></h2>
                    <p class="tr-card-subtitle"><?php tamrank_e( 'p8e_card_intro', 'Leave out what WordPress adds to every page and nobody needs. Everything stays as it is until you switch it on.' ); ?></p>
                </div>
            </div>
            <div class="tr-card-body">
                <?php foreach ( self::groups() as $group => $info ) : ?>
                    <?php
                    $on = count( array_keys( array_intersect_key( $s, $info[2] ), true, true ) );
                    ?>
                    <details class="tr-advanced-details tr-tpl-group">
                        <summary class="tr-advanced-toggle">
                            <?php echo esc_html( $info[0] ); ?>
                            <span class="tr-tpl-status<?php echo $on ? ' tr-tpl-status--changed' : ''; ?>"><?php
                            if ( $on ) {
                                /* translators: %d: number of switches that are on. */
                                echo esc_html( sprintf( tamrank__( 'p8e_group_on', '%d on' ), $on ) );
                            } else {
                                tamrank_e( 'p8e_group_off', 'off' );
                            }
                            ?></span>
                            <i class="tr-advanced-toggle__icon">&#9662;</i>
                        </summary>
                        <?php if ( '' !== $info[1] ) : ?>
                            <p class="tr-field-hint"><?php echo esc_html( $info[1] ); ?></p>
                        <?php endif; ?>
                        <?php foreach ( $info[2] as $key => $label ) : ?>
                            <?php if ( is_array( $label ) ) : ?>
                            <div class="tr-toggle-row">
                                <div class="tr-toggle-row__info">
                                    <label class="tr-toggle-row__label" for="<?php echo esc_attr( 'tr-cc-' . $key ); ?>"><?php echo esc_html( $label[1] ); ?></label>
                                </div>
                                <input type="number" class="tam-input tr-cc-number" id="<?php echo esc_attr( 'tr-cc-' . $key ); ?>" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>"
                                    min="1" max="500" step="1" value="<?php echo esc_attr( (string) $s[ $key ] ); ?>">
                            </div>
                                <?php continue; ?>
                            <?php endif; ?>
                            <div class="tr-toggle-row">
                                <div class="tr-toggle-row__info">
                                    <p class="tr-toggle-row__label"><?php echo esc_html( $label ); ?></p>
                                </div>
                                <label class="tr-toggle-switch">
                                    <input type="hidden" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" value="0">
                                    <input type="checkbox" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" value="1"
                                        aria-label="<?php echo esc_attr( $label ); ?>" <?php checked( ! empty( $s[ $key ] ) ); ?>>
                                    <span class="tr-toggle-track"></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </details>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    /**
     * The source's switches as $seo['crawl_cleanup'], plus skip keys.
     * @param array  $seo
     * @param string $plugin
     * @return array
     */
    public static function read_seo( array $seo, $plugin ) {
        if ( 'yoast' === $plugin ) {
            $found = self::read_yoast();
        } elseif ( 'aioseo' === $plugin ) {
            $found = self::read_aioseo();
        } else {
            return $seo;
        }

        $seo['crawl_cleanup'] = $found['settings'];
        $seo['skipped']       = array_merge( isset( $seo['skipped'] ) ? (array) $seo['skipped'] : array(), $found['unmapped'] );

        return $seo;
    }

    /**
     * Yoast SEO (wpseo): the same switches under remove_*.
     * @return array { settings: array, unmapped: string[] }
     */
    private static function read_yoast() {
        $w = get_option( 'wpseo', array() );
        $w = is_array( $w ) ? $w : array();
        $on = function ( $key ) use ( $w ) {
            return isset( $w[ $key ] ) && true === filter_var( $w[ $key ], FILTER_VALIDATE_BOOLEAN );
        };

        $settings = array();
        foreach ( array_merge( TamRank_Crawl_Cleanup::HEAD, TamRank_Crawl_Cleanup::FEEDS ) as $key ) {
            $settings[ $key ] = $on( 'remove_' . $key );
        }
        $settings['feed_atom_rdf'] = $on( 'remove_atom_rdf_feeds' );
        // Yoast only applies emoji and patterns inside its search cleanup.
        $search                         = $on( 'search_cleanup' );
        $settings['search_cleanup']     = $search;
        $settings['search_emoji']       = $search && $on( 'search_cleanup_emoji' );
        $settings['search_patterns']    = $search && $on( 'search_cleanup_patterns' );
        $settings['search_limit']       = $search && isset( $w['search_character_limit'] ) ? $w['search_character_limit'] : 50;
        $settings['search_pretty_urls'] = $on( 'redirect_search_pretty_urls' ) && '' !== (string) get_option( 'permalink_structure' );

        $unmapped = array();
        if ( $on( 'clean_campaign_tracking_urls' ) || $on( 'clean_permalinks' ) ) {
            $unmapped[] = 'crawl_url_params';
        }
        // deny_search/wp_json/adsbot: robots.txt takeover.
        if ( $on( 'deny_ccbot_crawling' ) || $on( 'deny_gptbot_crawling' ) || $on( 'deny_google_extended_crawling' ) ) {
            $unmapped[] = 'crawl_robots';
        }

        return array( 'settings' => $settings, 'unmapped' => $unmapped );
    }

    /**
     * AIOSEO (searchAppearance.advanced): no head links; feeds/search only with crawlCleanup.enable.
     * @return array { settings: array, unmapped: string[] }
     */
    private static function read_aioseo() {
        $o   = TamRank_Settings_P8::aioseo_blob( get_option( 'aioseo_options' ) );
        $adv = isset( $o['searchAppearance']['advanced'] ) && is_array( $o['searchAppearance']['advanced'] ) ? $o['searchAppearance']['advanced'] : array();

        $unmapped = array();
        if ( ! empty( $adv['blockArgs']['enable'] ) ) {
            $unmapped[] = 'crawl_url_params';
        }
        $settings = array();
        $cc       = isset( $adv['crawlCleanup'] ) && is_array( $adv['crawlCleanup'] ) ? $adv['crawlCleanup'] : array();
        if ( ! empty( $cc['enable'] ) ) {
            list( $settings, $partial ) = self::read_aioseo_feeds( isset( $cc['feeds'] ) && is_array( $cc['feeds'] ) ? $cc['feeds'] : array() );
            if ( $partial ) {
                $unmapped[] = 'crawl_feeds_partial';
            }
            $sc  = isset( $adv['searchCleanup'] ) && is_array( $adv['searchCleanup'] ) ? $adv['searchCleanup'] : array();
            $set = isset( $sc['settings'] ) && is_array( $sc['settings'] ) ? $sc['settings'] : array();
            if ( ! empty( $sc['enable'] ) ) {
                $settings['search_cleanup']  = true;
                $settings['search_limit']    = isset( $set['maxAllowedNumberOfChars'] ) ? $set['maxAllowedNumberOfChars'] : 50;
                $settings['search_emoji']    = ! empty( $set['emojisAndSymbols'] );
                $settings['search_patterns'] = ! empty( $set['commonPatterns'] );
            }
            // AIOSEO runs the pretty-URL redirect without its search cleanup switch.
            $settings['search_pretty_urls'] = ! empty( $set['redirectPrettyUrls'] );
            // preventCrawling: in tools.robots.rules (robots.txt takeover).
        }

        return array( 'settings' => $settings, 'unmapped' => $unmapped );
    }

    /**
     * AIOSEO crawlCleanup.feeds (true = keep; a missing key is AIOSEO's default)
     * as TamRank switches, and whether a choice TamRank cannot make was lost.
     * @param array $f
     * @return array { 0: array, 1: bool }
     */
    private static function read_aioseo_feeds( array $f ) {
        $keep = function ( $key, $default ) use ( $f ) {
            return array_key_exists( $key, $f ) ? ! empty( $f[ $key ] ) : $default;
        };
        $group = function ( $key, array $included ) use ( $f ) {
            $g = isset( $f[ $key ] ) && is_array( $f[ $key ] ) ? $f[ $key ] : array();
            return array(
                ! empty( $g['all'] ),
                isset( $g['included'] ) && is_array( $g['included'] ) ? array_map( 'strval', $g['included'] ) : $included,
            );
        };

        $global   = $keep( 'global', true );
        $comments = $keep( 'postComments', false );
        $atom     = $keep( 'atom', false );
        $rdf      = $keep( 'rdf', false );
        list( $pt_all, $pt_in )   = $group( 'archives', array() );
        list( $tax_all, $tax_in ) = $group( 'taxonomies', array( 'category' ) );
        $custom    = array_values( get_taxonomies( array( 'public' => true, '_builtin' => false ) ) );
        $custom_in = array_intersect( $custom, $tax_in );

        $settings = array(
            'feed_global'            => ! $global,
            // TamRank's main comments switch also takes the post comment feeds: only when AIOSEO drops both.
            'feed_global_comments'   => ! $keep( 'globalComments', false ) && ! $comments,
            'feed_post_comments'     => ! $comments,
            'feed_authors'           => ! $keep( 'authors', true ),
            'feed_categories'        => ! $tax_all && ! in_array( 'category', $tax_in, true ),
            'feed_tags'              => ! $tax_all && ! in_array( 'post_tag', $tax_in, true ),
            'feed_custom_taxonomies' => ! $tax_all && ! $custom_in,
            'feed_post_types'        => ! $pt_all && ! $pt_in,
            'feed_search'            => ! $keep( 'search', false ),
            'feed_atom_rdf'          => ! $atom && ! $rdf,
        );

        $blog    = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' );
        $partial = ! $keep( 'paginated', false )
            || ( $blog && $keep( 'staticBlogPage', true ) !== $global )
            || $keep( 'attachments', false ) !== $comments
            || ( ! $pt_all && $pt_in )
            || ( ! $tax_all && $custom_in && count( $custom_in ) < count( $custom ) )
            || $atom !== $rdf
            || ( ! $keep( 'globalComments', false ) && $comments );

        return array( $settings, $partial );
    }

    /**
     * Write the source's switches, unless TamRank already has some on: then they stay.
     * @param array  $plan
     * @param array  $seo
     * @param string $plugin
     * @return array
     */
    public static function plan_seo( array $plan, array $seo, $plugin ) {
        if ( empty( $seo['crawl_cleanup'] ) || ! is_array( $seo['crawl_cleanup'] ) ) {
            return $plan;
        }

        $defaults = TamRank_Crawl_Cleanup::settings_defaults();
        $want     = TamRank_Crawl_Cleanup::sanitize_settings( $seo['crawl_cleanup'] );
        if ( $want === $defaults ) {
            return $plan;
        }

        $have = TamRank_Crawl_Cleanup::get_settings();
        if ( $have === $want ) {
            return $plan;
        }
        if ( in_array( true, $have, true ) ) {
            $plan['kept'][] = 'crawl_cleanup';
            return $plan;
        }

        $plan['writes'][ TamRank_Crawl_Cleanup::OPTION ] = $want;
        $plan['taken'][]                  = 'crawl_cleanup';
        $plan['details']['crawl_cleanup'] = count( array_keys( $want, true, true ) );

        return $plan;
    }

    /**
     * "the crawl cleanup (3 switches on)" in the taken-over line; without the count in the kept line.
     * @param string $label
     * @param string $key
     * @param array  $details
     * @return string
     */
    public static function seo_item_label( $label, $key, array $details ) {
        if ( 'crawl_cleanup' !== $key ) {
            return $label;
        }

        return isset( $details['crawl_cleanup'] )
            ? sprintf( tamrank__( 'p8e_item', 'the crawl cleanup (%d switches on)' ), (int) $details['crawl_cleanup'] )
            : tamrank__( 'p8e_item_plain', 'the crawl cleanup' );
    }

    /**
     * The parts of the source's crawl cleanup TamRank has no equivalent for.
     * @param array $labels
     * @return array
     */
    public static function skip_labels( array $labels ) {
        $labels['crawl_url_params']    = tamrank__( 'p8e_skip_params', 'removing URL parameters (TamRank leaves URLs as they are)' );
        $labels['crawl_robots']        = tamrank__( 'p8e_skip_robots', 'blocking AI crawlers in robots.txt (TamRank does not add these rules itself; check your robots.txt)' );
        $labels['crawl_feeds_partial'] = tamrank__( 'p8e_skip_feeds_partial', 'some feed choices (TamRank removes a kind of feed everywhere or nowhere, and keeps paginated feeds)' );

        return $labels;
    }
}
