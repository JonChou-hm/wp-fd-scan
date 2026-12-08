<?php
/** TamRank settings source readers Reads robots.txt and sitemap configuration out of Yoast, Rank Math and AIOSEO. */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/settings-p8/class-tamrank-settings-p8.php';

class TamRank_Settings_Source {

    /** */
    private $plugin;

    /**
     * @param string $plugin Source plugin slug.
     */
    public function __construct( $plugin ) {
        $this->plugin = (string) $plugin;
    }

    /**
     * Reconstruct the source plugin's robots.txt from its options.
     * @return array {
     */
    public function read_robots_from_options() {
        switch ( $this->plugin ) {
            case 'yoast':
                return $this->read_robots_yoast();
            case 'rankmath':
                return $this->read_robots_rankmath();
            case 'aioseo':
                return $this->read_robots_aioseo();
        }

        return array( 'content' => '', 'notes' => array() );
    }

    /**
     * Yoast has no robots.txt option at all - it only writes a physical file.
     * @return array
     */
    private function read_robots_yoast() {
        $options = get_option( 'wpseo', array() );
        $options = is_array( $options ) ? $options : array();
        $notes   = array();

        $group = array();
        if ( ! empty( $options['deny_search_crawling'] ) && ! is_multisite() ) {
            $group[] = 'Disallow: /?s=';
            $group[] = 'Disallow: /page/*/?s=';
            $group[] = 'Disallow: /search/';
        }
        if ( ! empty( $options['deny_wp_json_crawling'] ) && ! is_multisite() ) {
            $group[] = 'Disallow: /wp-json/';
            $group[] = 'Disallow: /?rest_route=';
        }

        $lines = array( 'User-agent: *' );
        $lines = array_merge( $lines, $group ?: array( 'Disallow:' ) );

        if ( ! empty( $options['deny_adsbot_crawling'] ) && ! is_multisite() ) {
            $lines[] = '';
            $lines[] = 'User-agent: AdsBot';
            $lines[] = 'Disallow: /';
        }

        if ( ! isset( $options['enable_xml_sitemap'] ) || ! empty( $options['enable_xml_sitemap'] ) ) {
            $lines[] = '';
            $lines[] = 'Sitemap: ' . home_url( '/sitemap_index.xml' );
        }

        if ( is_multisite() ) {
            $notes[] = 'yoast_multisite_deny_skipped';
        }

        return array( 'content' => implode( "\n", $lines ), 'notes' => $notes );
    }

    /**
     * Rank Math keeps one flat string.
     * @return array
     */
    private function read_robots_rankmath() {
        $general = get_option( 'rank-math-options-general', array() );
        $general = is_array( $general ) ? $general : array();
        $content = isset( $general['robots_txt_content'] ) ? (string) $general['robots_txt_content'] : '';

        return array(
            'content' => trim( str_replace( array( "\r\n", "\r" ), "\n", $content ) ),
            'notes'   => array(),
        );
    }

    /**
     * AIOSEO stores structured rules, each one itself a JSON string, inside an option that is a JSON string with HTML-entity encoded values.
     * @return array
     */
    private function read_robots_aioseo() {
        $decoded = $this->aioseo_options();
        $notes   = array();

        $enabled = ! empty( $decoded['tools']['robots']['enable'] );
        $rules   = isset( $decoded['tools']['robots']['rules'] ) && is_array( $decoded['tools']['robots']['rules'] )
            ? $decoded['tools']['robots']['rules']
            : array();

        $own_rules = array();
        $sa_rules  = array();

        foreach ( $rules as $raw ) {
            $rule = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
            if ( ! is_array( $rule ) ) {
                continue;
            }

            $agent     = isset( $rule['userAgent'] ) ? html_entity_decode( (string) $rule['userAgent'], ENT_QUOTES, 'UTF-8' ) : '';
            $directive = isset( $rule['directive'] ) ? (string) $rule['directive'] : ( isset( $rule['rule'] ) ? (string) $rule['rule'] : '' );
            $value     = isset( $rule['fieldValue'] ) ? (string) $rule['fieldValue'] : ( isset( $rule['directoryPath'] ) ? (string) $rule['directoryPath'] : '' );
            $value     = html_entity_decode( $value, ENT_QUOTES, 'UTF-8' );

            if ( '' === $agent || '' === $directive || '' === $value ) {
                continue;
            }

            $is_sa = ! empty( $rule['bot'] ) || ! empty( $rule['preventCrawling'] );
            $entry = array(
                'agent'     => $agent,
                'directive' => strtolower( $directive ),
                'value'     => $value,
            );

            if ( $is_sa ) {
                $sa_rules[] = $entry;
            } elseif ( $enabled ) {
                $own_rules[] = $entry;
            }
        }

        if ( ! $enabled && ! empty( $rules ) ) {
            $notes[] = 'aioseo_own_rules_disabled';
        }
        if ( ! empty( $sa_rules ) ) {
            $notes[] = 'aioseo_search_appearance_rules';
        }

        $content = $this->stringify_rules( array_merge( $own_rules, $sa_rules ) );

        return array(
            'content'             => $content,
            'notes'               => $notes,
            'search_appearance'   => $this->stringify_rules( $sa_rules ),
        );
    }

    /**
     * Group rules by user agent and render them as robots.txt text.
     * @param array $rules List of ['agent','directive','value'].
     * @return string
     */
    private function stringify_rules( array $rules ) {
        if ( empty( $rules ) ) {
            return '';
        }

        $grouped = array();
        foreach ( $rules as $rule ) {
            $grouped[ $rule['agent'] ][] = ucfirst( $rule['directive'] ) . ': ' . $rule['value'];
        }

        $blocks = array();
        foreach ( $grouped as $agent => $lines ) {
            $blocks[] = 'User-agent: ' . $agent . "\n" . implode( "\n", array_unique( $lines ) );
        }

        return implode( "\n\n", $blocks );
    }

    /**
     * Read the source plugin's sitemap configuration.
     * @return array {
     */
    public function read_sitemap_config() {
        switch ( $this->plugin ) {
            case 'yoast':
                $config = $this->read_sitemap_yoast();
                break;
            case 'rankmath':
                $config = $this->read_sitemap_rankmath();
                break;
            case 'aioseo':
                $config = $this->read_sitemap_aioseo();
                break;
            default:
                $config = array( 'enabled' => true, 'post_types' => array(), 'taxonomies' => array(), 'include_images' => null, 'notes' => array(), 'unmappable' => array() );
        }

        return TamRank_Settings_P8::read_sitemap( $config, $this->plugin );
    }

    /**
     * Yoast: a post type is in the sitemap when it is not disabled AND not noindexed.
     * @return array
     */
    private function read_sitemap_yoast() {
        $wpseo  = get_option( 'wpseo', array() );
        $titles = get_option( 'wpseo_titles', array() );
        $wpseo  = is_array( $wpseo ) ? $wpseo : array();
        $titles = is_array( $titles ) ? $titles : array();

        $post_types = array();
        foreach ( self::public_post_types() as $slug ) {
            $disabled = ! empty( $titles[ 'disable-' . $slug ] );
            $noindex  = ! empty( $titles[ 'noindex-' . $slug ] );
            $post_types[ $slug ] = ! ( $disabled || $noindex );
        }

        $taxonomies = array();
        foreach ( self::public_taxonomies() as $slug ) {
            $taxonomies[ $slug ] = empty( $titles[ 'noindex-tax-' . $slug ] );
        }

        return array(
            'enabled'        => ! isset( $wpseo['enable_xml_sitemap'] ) || ! empty( $wpseo['enable_xml_sitemap'] ),
            'post_types'     => $post_types,
            'taxonomies'     => $taxonomies,
            'include_images' => null,
            'notes'          => array(),
            'unmappable'     => $this->collect_unmappable( array(
                'attachment' => empty( $titles['disable-attachment'] ) && empty( $titles['noindex-attachment'] ),
                'author'     => empty( $titles['disable-author'] ) && empty( $titles['noindex-author-wpseo'] ),
            ) ),
        );
    }

    /**
     * Rank Math: pt_<pt>_sitemap / tax_<tax>_sitemap hold 'on' or 'off'.
     * @return array
     */
    private function read_sitemap_rankmath() {
        $settings = get_option( 'rank-math-options-sitemap', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $modules  = get_option( 'rank_math_modules', array() );

        $post_types = array();
        foreach ( self::public_post_types() as $slug ) {
            $key = 'pt_' . $slug . '_sitemap';
            if ( isset( $settings[ $key ] ) ) {
                $post_types[ $slug ] = ( 'on' === $settings[ $key ] || true === $settings[ $key ] || '1' === (string) $settings[ $key ] );
            }
        }

        $taxonomies = array();
        foreach ( self::public_taxonomies() as $slug ) {
            $key = 'tax_' . $slug . '_sitemap';
            if ( isset( $settings[ $key ] ) ) {
                $taxonomies[ $slug ] = ( 'on' === $settings[ $key ] || true === $settings[ $key ] || '1' === (string) $settings[ $key ] );
            }
        }

        $include_images = isset( $settings['include_images'] )
            ? TamRank_Settings_P8::rm_on( $settings['include_images'] )
            : null;

        return array(
            'enabled'        => in_array( 'sitemap', (array) $modules, true ),
            'post_types'     => $post_types,
            'taxonomies'     => $taxonomies,
            'include_images' => $include_images,
            'notes'          => array(),
            'unmappable'     => $this->collect_unmappable( array(
                'attachment' => isset( $settings['pt_attachment_sitemap'] ) && TamRank_Settings_P8::rm_on( $settings['pt_attachment_sitemap'] ),
                'author'     => ! empty( $settings['authors_sitemap'] ) && TamRank_Settings_P8::rm_on( $settings['authors_sitemap'] ) && ! $this->rankmath_author_noindex(),
                'exclusions' => ! empty( $settings['exclude_posts'] ) || ! empty( $settings['exclude_terms'] ),
            ) ),
        );
    }

    /**
     * Are Rank Math's author archives off or noindex?
     * @return bool
     */
    private function rankmath_author_noindex() {
        $titles = get_option( 'rank-math-options-titles', array() );
        $titles = is_array( $titles ) ? $titles : array();

        if ( isset( $titles['disable_author_archives'] ) && TamRank_Settings_P8::rm_on( $titles['disable_author_archives'] ) ) {
            return true;
        }

        return $this->rankmath_robots_noindex( $titles, 'author_custom_robots', 'author_robots' );
    }

    /**
     * Rank Math robots for one group: its own list when custom robots is on, otherwise the global list (robots_global).
     * @param array  $titles     rank-math-options-titles.
     * @param string $custom_key e.g. pt_post_custom_robots.
     * @param string $robots_key e.g. pt_post_robots.
     * @return bool True when the answer contains noindex.
     */
    private function rankmath_robots_noindex( array $titles, $custom_key, $robots_key ) {
        if ( isset( $titles[ $custom_key ] ) && TamRank_Settings_P8::rm_on( $titles[ $custom_key ] ) ) {
            $robots = isset( $titles[ $robots_key ] ) ? (array) $titles[ $robots_key ] : array();
        } else {
            $robots = isset( $titles['robots_global'] ) ? (array) $titles['robots_global'] : array();
        }

        return in_array( 'noindex', $robots, true );
    }

    /**
     * AIOSEO: an 'all' flag plus an 'included' list.
     * @return array
     */
    private function read_sitemap_aioseo() {
        $decoded = $this->aioseo_options();
        $general = isset( $decoded['sitemap']['general'] ) && is_array( $decoded['sitemap']['general'] )
            ? $decoded['sitemap']['general']
            : array();

        $pt_all      = ! isset( $general['postTypes']['all'] ) || ! empty( $general['postTypes']['all'] );
        $pt_included = isset( $general['postTypes']['included'] ) ? (array) $general['postTypes']['included'] : array();
        $tax_all      = ! isset( $general['taxonomies']['all'] ) || ! empty( $general['taxonomies']['all'] );
        $tax_included = isset( $general['taxonomies']['included'] ) ? (array) $general['taxonomies']['included'] : array();

        $dynamic = $this->aioseo_dynamic_options();
        $global  = $this->aioseo_global_robots( $decoded );

        $post_types = array();
        foreach ( self::public_post_types() as $slug ) {
            $listed = $pt_all ? true : in_array( $slug, $pt_included, true );
            $post_types[ $slug ] = $listed && ! $this->aioseo_node_noindex( $dynamic, 'postTypes', $slug, $global );
        }

        $taxonomies = array();
        foreach ( self::public_taxonomies() as $slug ) {
            $listed = $tax_all ? true : in_array( $slug, $tax_included, true );
            $taxonomies[ $slug ] = $listed && ! $this->aioseo_node_noindex( $dynamic, 'taxonomies', $slug, $global );
        }

        $advanced = isset( $general['advancedSettings'] ) && is_array( $general['advancedSettings'] ) ? $general['advancedSettings'] : array();
        $include_images = ! empty( $advanced['enable'] ) ? empty( $advanced['excludeImages'] ) : null;

        $archives = isset( $decoded['searchAppearance']['archives'] ) && is_array( $decoded['searchAppearance']['archives'] )
            ? $decoded['searchAppearance']['archives']
            : array();

        $attachment_listed = $pt_all || in_array( 'attachment', $pt_included, true );
        $attachment_redirect = isset( $dynamic['searchAppearance']['postTypes']['attachment']['redirectAttachmentUrls'] )
            ? (string) $dynamic['searchAppearance']['postTypes']['attachment']['redirectAttachmentUrls']
            : 'attachment';

        return array(
            'enabled'        => ! isset( $general['enable'] ) || ! empty( $general['enable'] ),
            'post_types'     => $post_types,
            'taxonomies'     => $taxonomies,
            'include_images' => $include_images,
            'notes'          => array(),
            'unmappable'     => $this->collect_unmappable( array(
                'attachment' => $attachment_listed && 'disabled' === $attachment_redirect
                    && ! $this->aioseo_node_noindex( $dynamic, 'postTypes', 'attachment', $global ),
                'author'     => ! empty( $general['author'] ) && ! self::aioseo_robots_noindex( isset( $archives['author'] ) ? $archives['author'] : array(), $global ),
                'date'       => ! empty( $general['date'] ) && ! self::aioseo_robots_noindex( isset( $archives['date'] ) ? $archives['date'] : array(), $global ),
                'exclusions' => ! empty( $advanced['excludePosts'] ) || ! empty( $advanced['excludeTerms'] ),
            ) ),
        );
    }

    /**
     * Decode aioseo_options_dynamic (same storage as aioseo_options).
     * @return array
     */
    private function aioseo_dynamic_options() {
        return TamRank_Settings_P8::aioseo_blob( get_option( 'aioseo_options_dynamic' ) );
    }

    /**
     * The AIOSEO version on this site, '' when unknown.
     * @return string
     */
    private function aioseo_version() {
        if ( defined( 'AIOSEO_VERSION' ) && is_scalar( AIOSEO_VERSION ) ) {
            return (string) AIOSEO_VERSION;
        }
        $internal = TamRank_Settings_P8::aioseo_blob( get_option( 'aioseo_options_internal' ) );

        return isset( $internal['internal']['lastActiveVersion'] ) && is_scalar( $internal['internal']['lastActiveVersion'] )
            ? (string) $internal['internal']['lastActiveVersion']
            : '';
    }

    /**
     * Does this AIOSEO version act on noIndexEmptyCat?
     * @param string $version AIOSEO version, '' when unknown (treated as no).
     * @return bool
     */
    private static function aioseo_reads_empty_cat( $version ) {
        return '' !== $version && version_compare( $version, '5.0.4', '>=' );
    }

    /**
     * AIOSEO's global robots noindex (Search Appearance > Advanced).
     * @param array $decoded aioseo_options.
     * @return bool
     */
    private function aioseo_global_robots( array $decoded ) {
        return ! empty( $decoded['searchAppearance']['advanced']['globalRobotsMeta']['noindex'] );
    }

    /**
     * Is a post type or taxonomy noindex in AIOSEO's dynamic options?
     * @param array  $dynamic aioseo_options_dynamic.
     * @param string $group   postTypes|taxonomies.
     * @param string $slug
     * @param bool   $global  Global noindex.
     * @return bool
     */
    private function aioseo_node_noindex( array $dynamic, $group, $slug, $global ) {
        if ( ! isset( $dynamic['searchAppearance'][ $group ][ $slug ] ) || ! is_array( $dynamic['searchAppearance'][ $group ][ $slug ] ) ) {
            return false;
        }

        return self::aioseo_robots_noindex( $dynamic['searchAppearance'][ $group ][ $slug ], $global );
    }

    /**
     * AIOSEO's robots rule for one node (Meta/Robots.php): hidden from search means noindex; with "use default settings" on the global value co...
     * @param array $node   Node with show and advanced.robotsMeta.
     * @param bool  $global Global noindex.
     * @return bool
     */
    private static function aioseo_robots_noindex( $node, $global ) {
        if ( ! is_array( $node ) ) {
            return false;
        }
        if ( isset( $node['show'] ) && false === (bool) $node['show'] ) {
            return true;
        }
        $robots = isset( $node['advanced']['robotsMeta'] ) && is_array( $node['advanced']['robotsMeta'] ) ? $node['advanced']['robotsMeta'] : array();
        if ( ! isset( $robots['default'] ) || ! empty( $robots['default'] ) ) {
            return (bool) $global;
        }

        return ! empty( $robots['noindex'] );
    }

    /**
     * Which source settings exist but have no counterpart in TamRank.
     * @param array $flags key => bool, true when the source actually has that setting on.
     * @return string[] Keys that apply.
     */
    private function collect_unmappable( array $flags ) {
        return array_values( array_keys( array_filter( $flags ) ) );
    }

    /**
     * Decode the AIOSEO options blob.
     * @return array
     */
    private function aioseo_options() {
        return TamRank_Settings_P8::aioseo_blob( get_option( 'aioseo_options' ) );
    }

    /**
     * Read the source plugin's site identity.
     * @return array {
     */
    public function read_site_identity() {
        switch ( $this->plugin ) {
            case 'yoast':
                return $this->read_identity_yoast();
            case 'rankmath':
                return $this->read_identity_rankmath();
            case 'aioseo':
                return $this->read_identity_aioseo();
        }

        return self::empty_identity();
    }

    /**
     * The shape read_site_identity() returns, with nothing in it.
     * @return array
     */
    private static function empty_identity() {
        return array(
            'entity'          => '',
            'name'            => '',
            'logo'            => '',
            'logo_id'         => 0,
            'profiles'        => array(),
            'social_image'    => '',
            'social_image_id' => 0,
            'email'           => '',
            'telephone'       => '',
            'address'         => array(),
            'website_name'    => '',
            'website_alt'     => '',
            'brand_taxonomy'  => '',
            'notes'           => array(),
        );
    }

    /**
     * Yoast: identity lives in wpseo_titles, the social side in wpseo_social.
     * @return array
     */
    private function read_identity_yoast() {
        $titles = get_option( 'wpseo_titles', array() );
        $social = get_option( 'wpseo_social', array() );
        $titles = is_array( $titles ) ? $titles : array();
        $social = is_array( $social ) ? $social : array();

        $identity = self::empty_identity();
        $is_person = isset( $titles['company_or_person'] ) && 'person' === $titles['company_or_person'];
        $identity['entity'] = $is_person ? 'person' : ( isset( $titles['company_or_person'] ) ? 'organization' : '' );

        if ( $is_person ) {
            $identity['name']    = isset( $titles['person_name'] ) ? trim( (string) $titles['person_name'] ) : '';
            $identity['logo']    = isset( $titles['person_logo'] ) ? trim( (string) $titles['person_logo'] ) : '';
            $identity['logo_id'] = isset( $titles['person_logo_id'] ) ? (int) $titles['person_logo_id'] : 0;

            if ( '' === $identity['name'] && ! empty( $titles['company_or_person_user_id'] ) ) {
                $identity['name'] = self::user_display_name( $titles['company_or_person_user_id'] );
            }
        } else {
            $identity['name']    = isset( $titles['company_name'] ) ? trim( (string) $titles['company_name'] ) : '';
            $identity['logo']    = isset( $titles['company_logo'] ) ? trim( (string) $titles['company_logo'] ) : '';
            $identity['logo_id'] = isset( $titles['company_logo_id'] ) ? (int) $titles['company_logo_id'] : 0;
        }

        $profiles = array();
        if ( ! empty( $social['facebook_site'] ) ) {
            $profiles[] = (string) $social['facebook_site'];
        }
        if ( ! empty( $social['twitter_site'] ) ) {
            $profiles[] = self::handle_to_url( $social['twitter_site'] );
        }
        foreach ( (array) ( isset( $social['other_social_urls'] ) ? $social['other_social_urls'] : array() ) as $url ) {
            $profiles[] = (string) $url;
        }
        $identity['profiles'] = self::clean_profiles( $profiles );

        $identity['social_image']    = isset( $social['og_default_image'] ) ? trim( (string) $social['og_default_image'] ) : '';
        $identity['social_image_id'] = isset( $social['og_default_image_id'] ) ? (int) $social['og_default_image_id'] : 0;

        $identity['email']        = isset( $titles['org-email'] ) ? sanitize_email( (string) $titles['org-email'] ) : '';
        $identity['telephone']    = isset( $titles['org-phone'] ) ? trim( (string) $titles['org-phone'] ) : '';
        $identity['website_name'] = isset( $titles['website_name'] ) ? trim( (string) $titles['website_name'] ) : '';
        $identity['website_alt']  = isset( $titles['alternate_website_name'] ) ? trim( (string) $titles['alternate_website_name'] ) : '';

        return $identity;
    }

    /**
     * Rank Math: everything sits in one option, rank-math-options-titles.
     * @return array
     */
    private function read_identity_rankmath() {
        $titles = get_option( 'rank-math-options-titles', array() );
        $titles = is_array( $titles ) ? $titles : array();

        $identity  = self::empty_identity();
        $is_person = isset( $titles['knowledgegraph_type'] ) && 'person' === $titles['knowledgegraph_type'];
        $identity['entity'] = $is_person ? 'person' : ( isset( $titles['knowledgegraph_type'] ) ? 'organization' : '' );

        $name = isset( $titles['knowledgegraph_name'] ) ? trim( (string) $titles['knowledgegraph_name'] ) : '';
        if ( '' !== $name && $name === trim( (string) get_bloginfo( 'name' ) ) ) {
            $identity['notes'][] = 'rankmath_name_is_install_default';
            $name = '';
        }
        $identity['name'] = $name;

        $identity['logo']    = isset( $titles['knowledgegraph_logo'] ) ? trim( (string) $titles['knowledgegraph_logo'] ) : '';
        $identity['logo_id'] = isset( $titles['knowledgegraph_logo_id'] ) ? (int) $titles['knowledgegraph_logo_id'] : 0;

        $profiles = array();
        if ( ! empty( $titles['social_url_facebook'] ) ) {
            $profiles[] = (string) $titles['social_url_facebook'];
        }
        if ( ! empty( $titles['twitter_author_names'] ) ) {
            $profiles[] = self::handle_to_url( $titles['twitter_author_names'] );
        }
        foreach ( self::split_lines( isset( $titles['social_additional_profiles'] ) ? $titles['social_additional_profiles'] : '' ) as $url ) {
            $profiles[] = $url;
        }
        $identity['profiles'] = self::clean_profiles( $profiles );

        $identity['social_image']    = isset( $titles['open_graph_image'] ) ? trim( (string) $titles['open_graph_image'] ) : '';
        $identity['social_image_id'] = isset( $titles['open_graph_image_id'] ) ? (int) $titles['open_graph_image_id'] : 0;

        $identity['email']     = isset( $titles['email'] ) ? sanitize_email( (string) $titles['email'] ) : '';
        $identity['telephone'] = isset( $titles['phone'] ) ? trim( (string) $titles['phone'] ) : '';

        $address = isset( $titles['local_address'] ) && is_array( $titles['local_address'] ) ? $titles['local_address'] : array();
        $mapped  = array(
            'street'      => isset( $address['streetAddress'] ) ? trim( (string) $address['streetAddress'] ) : '',
            'postal_code' => isset( $address['postalCode'] ) ? trim( (string) $address['postalCode'] ) : '',
            'city'        => isset( $address['addressLocality'] ) ? trim( (string) $address['addressLocality'] ) : '',
            'country'     => isset( $address['addressCountry'] ) ? strtoupper( trim( (string) $address['addressCountry'] ) ) : '',
        );
        if ( ! preg_match( '/^[A-Z]{2}$/', $mapped['country'] ) ) {
            $mapped['country'] = '';
        }
        if ( '' !== $mapped['street'] || '' !== $mapped['city'] || '' !== $mapped['postal_code'] ) {
            $identity['address'] = $mapped;
        }

        $website = isset( $titles['website_name'] ) ? trim( (string) $titles['website_name'] ) : '';
        $identity['website_name'] = ( $website !== trim( (string) get_bloginfo( 'name' ) ) ) ? $website : '';
        $identity['website_alt']  = isset( $titles['website_alternate_name'] ) ? trim( (string) $titles['website_alternate_name'] ) : '';

        // The taxonomy the shop kept its brand in (1.3.15). A category or a tag
        // is what the select falls on when nobody chose, not a brand.
        $general = get_option( 'rank-math-options-general', array() );
        $brand   = is_array( $general ) && isset( $general['product_brand'] ) ? sanitize_key( $general['product_brand'] ) : '';
        if ( ! in_array( $brand, array( 'product_brand', 'product_cat', 'product_tag' ), true ) ) {
            $identity['brand_taxonomy'] = $brand;
        }

        return $identity;
    }

    /**
     * AIOSEO: one JSON blob, and the defaults in it are template tags.
     * @return array
     */
    private function read_identity_aioseo() {
        $decoded = $this->aioseo_options();

        $schema = isset( $decoded['searchAppearance']['global']['schema'] ) && is_array( $decoded['searchAppearance']['global']['schema'] )
            ? $decoded['searchAppearance']['global']['schema']
            : array();
        $social = isset( $decoded['social'] ) && is_array( $decoded['social'] ) ? $decoded['social'] : array();

        $identity  = self::empty_identity();
        $represents = isset( $schema['siteRepresents'] ) ? (string) $schema['siteRepresents'] : '';
        $is_person  = 'person' === $represents;
        $identity['entity'] = $is_person ? 'person' : ( '' !== $represents ? 'organization' : '' );

        if ( $is_person ) {
            $person = isset( $schema['person'] ) ? (string) $schema['person'] : '';
            if ( 'manual' === $person ) {
                $identity['name'] = self::strip_template_tags( isset( $schema['personName'] ) ? $schema['personName'] : '' );
            } elseif ( '' !== $person ) {
                $identity['name'] = self::user_display_name( $person );
            }
            $identity['logo'] = self::strip_template_tags( isset( $schema['personLogo'] ) ? $schema['personLogo'] : '' );
        } else {
            $identity['name'] = self::strip_template_tags( isset( $schema['organizationName'] ) ? $schema['organizationName'] : '' );
            $identity['logo'] = self::strip_template_tags( isset( $schema['organizationLogo'] ) ? $schema['organizationLogo'] : '' );
        }

        $urls     = isset( $social['profiles']['urls'] ) && is_array( $social['profiles']['urls'] ) ? $social['profiles']['urls'] : array();
        $profiles = array();
        foreach ( $urls as $url ) {
            if ( is_string( $url ) && '' !== trim( $url ) ) {
                $profiles[] = trim( $url );
            }
        }
        foreach ( self::split_lines( isset( $social['profiles']['additionalUrls'] ) ? $social['profiles']['additionalUrls'] : '' ) as $url ) {
            $profiles[] = $url;
        }
        $same = isset( $social['profiles']['sameUsername'] ) && is_array( $social['profiles']['sameUsername'] ) ? $social['profiles']['sameUsername'] : array();
        if ( ! empty( $same['enable'] ) && ! empty( $same['username'] ) ) {
            $username = trim( (string) $same['username'] );
            foreach ( (array) ( isset( $same['included'] ) ? $same['included'] : array() ) as $network ) {
                $base = self::aioseo_profile_base( (string) $network );
                if ( '' !== $base && '' !== $username ) {
                    $profiles[] = $base . rawurlencode( ltrim( $username, '@' ) );
                }
            }
        }
        $identity['profiles'] = self::clean_profiles( $profiles );

        $identity['social_image'] = isset( $social['facebook']['general']['defaultImagePosts'] )
            ? self::strip_template_tags( $social['facebook']['general']['defaultImagePosts'] )
            : '';

        $identity['email']        = isset( $schema['email'] ) ? sanitize_email( (string) $schema['email'] ) : '';
        $identity['telephone']    = isset( $schema['phone'] ) ? trim( (string) $schema['phone'] ) : '';
        $identity['website_name'] = self::strip_template_tags( isset( $schema['websiteName'] ) ? $schema['websiteName'] : '' );
        $identity['website_alt']  = self::strip_template_tags( isset( $schema['websiteAlternateName'] ) ? $schema['websiteAlternateName'] : '' );

        return $identity;
    }

    /**
     * AIOSEO's base URL per social network (SocialProfiles.php).
     * @param string $network AIOSEO key, e.g. facebookPageUrl.
     * @return string '' when unknown.
     */
    private static function aioseo_profile_base( $network ) {
        $bases = array(
            'facebookPageUrl' => 'https://facebook.com/',
            'twitterUrl'      => 'https://x.com/',
            'instagramUrl'    => 'https://instagram.com/',
            'tiktokUrl'       => 'https://tiktok.com/@',
            'pinterestUrl'    => 'https://pinterest.com/',
            'youtubeUrl'      => 'https://youtube.com/',
            'linkedinUrl'     => 'https://linkedin.com/in/',
            'tumblrUrl'       => 'https://tumblr.com/',
            'yelpPageUrl'     => 'https://yelp.com/biz/',
            'soundCloudUrl'   => 'https://soundcloud.com/',
            'wikipediaUrl'    => 'https://en.wikipedia.org/wiki/',
            'myspaceUrl'      => 'https://myspace.com/',
            'wordPressUrl'    => 'https://profiles.wordpress.org/',
            'blueskyUrl'      => 'https://bsky.app/profile/',
            'threadsUrl'      => 'https://threads.com/@',
        );

        return isset( $bases[ $network ] ) ? $bases[ $network ] : '';
    }

    /**
     * Display name of a WP user, '' when the user is gone.
     * @param int|string $user_id
     * @return string
     */
    private static function user_display_name( $user_id ) {
        $user = get_userdata( (int) $user_id );

        return ( $user && ! empty( $user->display_name ) ) ? (string) $user->display_name : '';
    }

    /**
     * A Twitter/X username as a URL.
     * @param string $handle
     * @return string
     */
    private static function handle_to_url( $handle ) {
        $handle = trim( (string) $handle );

        if ( '' === $handle ) {
            return '';
        }
        if ( 0 === stripos( $handle, 'http://' ) || 0 === stripos( $handle, 'https://' ) ) {
            return $handle;
        }

        $handle = ltrim( $handle, '@' );
        if ( false !== strpos( $handle, ',' ) ) {
            $parts  = array_filter( array_map( 'trim', explode( ',', $handle ) ) );
            $handle = $parts ? ltrim( reset( $parts ), '@' ) : '';
        }
        if ( '' === $handle ) {
            return '';
        }

        return 'https://x.com/' . rawurlencode( $handle );
    }

    /**
     * Split a textarea value into trimmed, non-empty lines.
     * @param string $value
     * @return string[]
     */
    private static function split_lines( $value ) {
        $value = trim( (string) $value );
        if ( '' === $value ) {
            return array();
        }

        $lines = preg_split( '/[\r\n]+/', $value );

        return array_values( array_filter( array_map( 'trim', (array) $lines ) ) );
    }

    /**
     * Drop empties, drop anything that is not an http(s) URL, and de-duplicate.
     * @param array $profiles
     * @return string[]
     */
    private static function clean_profiles( array $profiles ) {
        $clean = array();

        foreach ( $profiles as $url ) {
            $url = trim( (string) $url );
            if ( '' === $url ) {
                continue;
            }
            if ( 0 !== stripos( $url, 'http://' ) && 0 !== stripos( $url, 'https://' ) ) {
                continue;
            }
            $clean[] = $url;
        }

        return array_values( array_unique( $clean ) );
    }

    /**
     * A value that still contains an AIOSEO template tag is a placeholder.
     * @param string $value
     * @return string
     */
    private static function strip_template_tags( $value ) {
        $value = trim( (string) $value );

        if ( '' === $value || preg_match( '/#[a-z_]+/i', $value ) ) {
            return '';
        }

        return $value;
    }

    /** AIOSEO's default homepage title template (Options.php, global.siteTitle). */
    const AIOSEO_DEFAULT_HOME_TITLE = '#site_title #separator_sa #tagline';

    /**
     * The homepage title the source plugin shows, as literal text.
     * @return array { @type string $title '' when there is nothing to take over, @type array $notes }
     */
    public function read_home_title() {
        $out = array( 'title' => '', 'notes' => array() );

        if ( 'page' === get_option( 'show_on_front' ) ) {
            return $out;
        }

        switch ( $this->plugin ) {
            case 'aioseo':
                $decoded = $this->aioseo_options();
                $global  = isset( $decoded['searchAppearance']['global'] ) && is_array( $decoded['searchAppearance']['global'] )
                    ? $decoded['searchAppearance']['global']
                    : array();
                $raw     = isset( $global['siteTitle'] ) && is_string( $global['siteTitle'] ) ? trim( $global['siteTitle'] ) : '';
                $default = self::AIOSEO_DEFAULT_HOME_TITLE;
                break;
            case 'yoast':
                $titles  = get_option( 'wpseo_titles', array() );
                $raw     = is_array( $titles ) && isset( $titles['title-home-wpseo'] ) && is_string( $titles['title-home-wpseo'] ) ? trim( $titles['title-home-wpseo'] ) : '';
                $default = '%%sitename%% %%page%% %%sep%% %%sitedesc%%';
                break;
            case 'rankmath':
                $titles  = get_option( 'rank-math-options-titles', array() );
                $raw     = is_array( $titles ) && isset( $titles['homepage_title'] ) && is_string( $titles['homepage_title'] ) ? trim( $titles['homepage_title'] ) : '';
                $default = '%sitename% %page% %sep% %sitedesc%';
                break;
            default:
                return $out;
        }

        if ( '' === $raw || $default === $raw ) {
            return $out;
        }

        $resolved = $this->resolve_home_template( $raw );
        if ( null === $resolved ) {
            $out['notes'][] = 'home_title_unresolved_tag';
            return $out;
        }

        $out['title'] = $resolved;

        return $out;
    }

    /**
     * The source's own title separator as literal text ('' when unknown).
     * @return string
     */
    public function read_separator() {
        $raw = '';

        switch ( $this->plugin ) {
            case 'yoast':
                $titles = get_option( 'wpseo_titles', array() );
                $key    = is_array( $titles ) && isset( $titles['separator'] ) ? (string) $titles['separator'] : 'sc-dash';
                $map    = array(
                    'sc-dash'   => '-',
                    'sc-ndash'  => '&#8211;',
                    'sc-mdash'  => '&#8212;',
                    'sc-colon'  => ':',
                    'sc-middot' => '&#183;',
                    'sc-bull'   => '&#8226;',
                    'sc-star'   => '*',
                    'sc-smstar' => '&#8902;',
                    'sc-pipe'   => '|',
                    'sc-tilde'  => '~',
                    'sc-laquo'  => '&#171;',
                    'sc-raquo'  => '&#187;',
                    'sc-lt'     => '&#062;',
                    'sc-gt'     => '&#060;',
                );
                $raw = isset( $map[ $key ] ) ? $map[ $key ] : '-';
                break;
            case 'rankmath':
                $titles = get_option( 'rank-math-options-titles', array() );
                $raw    = is_array( $titles ) && isset( $titles['title_separator'] ) ? (string) $titles['title_separator'] : '-';
                break;
            case 'aioseo':
                $decoded = $this->aioseo_options();
                $raw     = isset( $decoded['searchAppearance']['global']['separator'] ) ? (string) $decoded['searchAppearance']['global']['separator'] : '-';
                break;
        }

        $sep = trim( wp_strip_all_tags( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ) ) );
        $len = function_exists( 'mb_strlen' ) ? mb_strlen( $sep, 'UTF-8' ) : strlen( $sep );

        return ( '' === $sep || $len > 3 ) ? '' : $sep;
    }

    /**
     * Resolve a homepage title or description template to literal text.
     * @param string $raw Template.
     * @return string|null Null when a variable cannot be resolved.
     */
    private function resolve_home_template( $raw ) {
        $site_name = (string) get_bloginfo( 'name' );
        $tagline   = (string) get_bloginfo( 'description' );
        $separator = $this->read_separator();
        if ( '' === $separator ) {
            $separator = '-';
        }

        $text = (string) $raw;

        switch ( $this->plugin ) {
            case 'yoast':
                $text = str_ireplace(
                    array( '%%sitename%%', '%%sitedesc%%', '%%sep%%', '%%page%%' ),
                    array( $site_name, $tagline, $separator, '' ),
                    $text
                );
                $leftover = '/%%[a-z0-9_-]+%%/i';
                break;
            case 'rankmath':
                $text = str_ireplace(
                    array( '%sitename%', '%sitedesc%', '%sep%', '%page%' ),
                    array( $site_name, $tagline, $separator, '' ),
                    $text
                );
                $leftover = '/%[a-z0-9_()-]+%/i';
                break;
            default:
                $tags = array(
                    'site_title'       => $site_name,
                    'blog_title'       => $site_name,
                    'tagline'          => $tagline,
                    'site_description' => $tagline,
                    'separator_sa'     => $separator,
                );
                foreach ( $tags as $tag => $value ) {
                    $text = preg_replace(
                        '/#' . $tag . '(?![a-zA-Z0-9_])/i',
                        strtr( $value, array( '\\' => '\\\\', '$' => '\\$' ) ),
                        $text
                    );
                }
                $leftover = '/#[a-z_]+/i';
        }

        if ( preg_match( $leftover, $text ) ) {
            return null;
        }

        $text = trim( preg_replace( '/\s{2,}/', ' ', wp_strip_all_tags( $text ) ) );
        if ( ! preg_match( '/[\p{L}\p{N}]|\.\./u', $separator ) ) {
            $text = trim( $text, " \t" . $separator );
        }

        return sanitize_text_field( $text );
    }

    /**
     * Which URL bases the source plugin takes out of URLs.
     * @return array<string,bool> category|product_cat|product|product_cat_parents => stripped
     */
    public function read_url_bases() {
        $out = array( 'category' => false, 'product_cat' => false, 'product' => false, 'product_cat_parents' => false );

        if ( 'yoast' === $this->plugin ) {
            $titles = get_option( 'wpseo_titles', array() );
            $out['category'] = is_array( $titles ) && ! empty( $titles['stripcategorybase'] );
            return $out;
        }
        if ( 'aioseo' === $this->plugin ) {
            $decoded = $this->aioseo_options();
            $out['category'] = ! empty( $decoded['searchAppearance']['advanced']['removeCategoryBase'] );
            return $out;
        }
        if ( 'rankmath' !== $this->plugin ) {
            return $out;
        }

        $general = get_option( 'rank-math-options-general', array() );
        $general = is_array( $general ) ? $general : array();
        $on      = function ( $key ) use ( $general ) {
            return isset( $general[ $key ] ) && in_array( $general[ $key ], array( 'on', true, 1, '1' ), true );
        };

        $modules   = get_option( 'rank_math_modules', array() );
        $wc_module = is_array( $modules ) && in_array( 'woocommerce', $modules, true );

        $out['category']    = $on( 'strip_category_base' );
        $out['product_cat'] = $wc_module && $on( 'wc_remove_category_base' );
        $out['product']     = $wc_module && $on( 'wc_remove_product_base' );

        $out['product_cat_parents'] = $wc_module && $on( 'wc_remove_category_parent_slugs' );

        return $out;
    }

    /**
     * The site-wide search settings of the source, in TamRank's terms.
     * @return array {
     */
    public function read_seo_settings() {
        switch ( $this->plugin ) {
            case 'yoast':
                $seo = $this->read_seo_yoast();
                break;
            case 'rankmath':
                $seo = $this->read_seo_rankmath();
                break;
            case 'aioseo':
                $seo = $this->read_seo_aioseo();
                break;
            default:
                $seo = self::empty_seo();
        }

        return TamRank_Settings_P8::read_seo( $seo, $this->plugin );
    }

    /**
     * The shape read_seo_settings() returns, with nothing in it.
     * @return array
     */
    private static function empty_seo() {
        return array(
            'archives'         => array(),
            'noindex'          => array( 'post_types' => array(), 'taxonomies' => array() ),
            'rss'              => array( 'before' => '', 'after' => '', 'unmapped' => array() ),
            'verification'     => array(),
            'home_description' => '',
            'alt_template'     => '',
            'alt_unmapped'     => array(),
            'indexnow'         => null,
            'append_sitename'  => null,
            'attachments'      => '',
            'empty_tax_scope'  => '',
            'skipped'          => array(),
            'notes'            => array(),
        );
    }

    /**
     * One archive switch for the result.
     * @param bool $value          Noindex on the source.
     * @param bool $source_default What the source does out of the box.
     * @return array
     */
    private static function archive_flag( $value, $source_default ) {
        return array( 'value' => (bool) $value, 'is_default' => (bool) $value === (bool) $source_default );
    }

    /**
     * Translate feed-text variables into TamRank's own (%POSTLINK% etc.).
     * @param string $text     Source text.
     * @param array  $map      Source variable => TamRank variable.
     * @param string $leftover Regex matching any other source variable.
     * @param array  $unmapped Collects what was taken out.
     * @return string
     */
    private static function map_feed_text( $text, array $map, $leftover, array &$unmapped ) {
        $text = (string) $text;
        if ( '' === trim( $text ) ) {
            return '';
        }

        foreach ( $map as $from => $to ) {
            $text = preg_replace( '/' . preg_quote( $from, '/' ) . '(?![a-zA-Z0-9_])/i', $to, $text );
        }

        if ( preg_match_all( $leftover, $text, $m ) ) {
            foreach ( $m[0] as $token ) {
                $unmapped[] = $token;
            }
            $text = preg_replace( $leftover, '', $text );
        }

        $text = preg_replace( '/[ \t]{2,}/', ' ', $text );
        $text = trim( preg_replace( '/[ \t]+(<\/[a-z]+>)/i', '$1', $text ) );

        return $text;
    }

    /**
     * #11: false when every public post type title drops the site name, true when every one has it, null when they disagree or nothing is known.
     * @param array $has Post type => bool (title has the site name).
     * @return bool|null
     */
    private static function sitename_verdict( array $has ) {
        if ( empty( $has ) ) {
            return null;
        }
        $values = array_unique( array_values( $has ) );

        return 1 === count( $values ) ? (bool) reset( $values ) : null;
    }

    /**
     * Yoast SEO: wpseo, wpseo_titles, wpseo_social.
     * @return array
     */
    private function read_seo_yoast() {
        $wpseo  = get_option( 'wpseo', array() );
        $titles = get_option( 'wpseo_titles', array() );
        $social = get_option( 'wpseo_social', array() );
        $wpseo  = is_array( $wpseo ) ? $wpseo : array();
        $titles = is_array( $titles ) ? $titles : array();
        $social = is_array( $social ) ? $social : array();
        $out    = self::empty_seo();

        $out['archives']['noindex_author_archives'] = self::archive_flag(
            ! empty( $titles['noindex-author-wpseo'] ) || ! empty( $titles['disable-author'] ),
            false
        );
        $out['archives']['noindex_date_archives'] = self::archive_flag(
            ( ! isset( $titles['noindex-archive-wpseo'] ) || ! empty( $titles['noindex-archive-wpseo'] ) ) || ! empty( $titles['disable-date'] ),
            true
        );

        foreach ( self::public_post_types() as $slug ) {
            if ( isset( $titles[ 'noindex-' . $slug ] ) ) {
                $out['noindex']['post_types'][ $slug ] = ! empty( $titles[ 'noindex-' . $slug ] );
            }
        }
        foreach ( self::public_taxonomies() as $slug ) {
            if ( isset( $titles[ 'noindex-tax-' . $slug ] ) ) {
                $out['noindex']['taxonomies'][ $slug ] = ! empty( $titles[ 'noindex-tax-' . $slug ] );
            }
        }

        $before = isset( $titles['rssbefore'] ) ? (string) $titles['rssbefore'] : '';
        $after  = isset( $titles['rssafter'] ) ? (string) $titles['rssafter'] : '';
        if ( '' !== trim( $before ) || 'The post %%POSTLINK%% appeared first on %%BLOGLINK%%.' !== trim( $after ) ) {
            $map = array( '%%POSTLINK%%' => '%POSTLINK%', '%%BLOGLINK%%' => '%SITELINK%', '%%AUTHORLINK%%' => '%AUTHORLINK%' );
            $out['rss']['before'] = self::map_feed_text( $before, $map, '/%%[A-Za-z0-9_]+%%/', $out['rss']['unmapped'] );
            $out['rss']['after']  = self::map_feed_text( $after, $map, '/%%[A-Za-z0-9_]+%%/', $out['rss']['unmapped'] );
        }

        $codes = array(
            'google' => isset( $wpseo['googleverify'] ) ? $wpseo['googleverify'] : '',
            'bing'   => isset( $wpseo['msverify'] ) ? $wpseo['msverify'] : '',
            'yandex' => isset( $wpseo['yandexverify'] ) ? $wpseo['yandexverify'] : '',
            'baidu'  => isset( $wpseo['baiduverify'] ) ? $wpseo['baiduverify'] : '',
            'ahrefs' => isset( $wpseo['ahrefsverify'] ) ? $wpseo['ahrefsverify'] : '',
            'pinterest' => isset( $social['pinterestverify'] ) ? $social['pinterestverify'] : '',
        );
        $out['verification'] = array_filter( array_map( 'strval', $codes ), 'strlen' );

        $out['home_description'] = $this->home_description_from( isset( $titles['metadesc-home-wpseo'] ) ? $titles['metadesc-home-wpseo'] : '' );

        $has = array();
        foreach ( self::public_post_types() as $slug ) {
            if ( ! isset( $titles[ 'title-' . $slug ] ) ) {
                continue;
            }
            $tpl          = (string) $titles[ 'title-' . $slug ];
            $has[ $slug ] = false !== stripos( $tpl, '%%sitename%%' );
        }
        $out['append_sitename'] = self::sitename_verdict( $has );

        if ( ! isset( $titles['disable-attachment'] ) || ! empty( $titles['disable-attachment'] ) ) {
            $out['attachments'] = 'file';
        }

        $skipped = array(
            'llms_txt'        => ! empty( $wpseo['enable_llms_txt'] ),
            'schema_types'    => self::yoast_schema_type_left_behind( $titles, 'post', 'WebPage', 'Article' )
                || self::yoast_schema_type_left_behind( $titles, 'page', 'WebPage', 'None' ),
            'og_disabled'     => isset( $social['opengraph'] ) && empty( $social['opengraph'] ),
        );
        $out['skipped'] = array_keys( array_filter( $skipped ) );

        return $out;
    }

    /**
     * Does a changed Yoast schema type for this content type stay behind?
     * @param array  $titles       wpseo_titles.
     * @param string $post_type    Post type slug.
     * @param string $page_default Yoast's default page type.
     * @param string $art_default  Yoast's default article type.
     * @return bool
     */
    private static function yoast_schema_type_left_behind( array $titles, $post_type, $page_default, $art_default ) {
        $page    = isset( $titles[ 'schema-page-type-' . $post_type ] ) ? (string) $titles[ 'schema-page-type-' . $post_type ] : '';
        $article = isset( $titles[ 'schema-article-type-' . $post_type ] ) ? (string) $titles[ 'schema-article-type-' . $post_type ] : '';
        $changed = ( '' !== $page && $page_default !== $page ) || ( '' !== $article && $art_default !== $article );
        if ( ! $changed ) {
            return false;
        }
        if ( '' !== $article && 'None' !== $article ) {
            return false;
        }
        return in_array( $page, array( 'FAQPage', 'QAPage' ), true );
    }

    /**
     * Rank Math: rank-math-options-general / -titles and rank_math_modules.
     * @return array
     */
    private function read_seo_rankmath() {
        $general = get_option( 'rank-math-options-general', array() );
        $titles  = get_option( 'rank-math-options-titles', array() );
        $modules = get_option( 'rank_math_modules', array() );
        $general = is_array( $general ) ? $general : array();
        $titles  = is_array( $titles ) ? $titles : array();
        $modules = is_array( $modules ) ? $modules : array();
        $out     = self::empty_seo();

        $out['archives']['noindex_author_archives'] = self::archive_flag( $this->rankmath_author_noindex(), true );

        $date_noindex = ( isset( $titles['disable_date_archives'] ) && TamRank_Settings_P8::rm_on( $titles['disable_date_archives'] ) )
            || in_array( 'noindex', isset( $titles['date_archive_robots'] ) ? (array) $titles['date_archive_robots'] : array(), true );
        $out['archives']['noindex_date_archives'] = self::archive_flag( $date_noindex, true );

        if ( isset( $titles['noindex_empty_taxonomies'] ) ) {
            $out['archives']['noindex_empty_taxonomies'] = self::archive_flag( TamRank_Settings_P8::rm_on( $titles['noindex_empty_taxonomies'] ), true );
        }
        if ( isset( $titles['noindex_password_protected'] ) ) {
            $out['archives']['noindex_password_protected'] = self::archive_flag( TamRank_Settings_P8::rm_on( $titles['noindex_password_protected'] ), false );
        }

        foreach ( self::public_post_types() as $slug ) {
            if ( isset( $titles[ 'pt_' . $slug . '_custom_robots' ] ) || isset( $titles['robots_global'] ) ) {
                $out['noindex']['post_types'][ $slug ] = $this->rankmath_robots_noindex( $titles, 'pt_' . $slug . '_custom_robots', 'pt_' . $slug . '_robots' );
            }
        }
        foreach ( self::public_taxonomies() as $slug ) {
            if ( isset( $titles[ 'tax_' . $slug . '_custom_robots' ] ) || isset( $titles['robots_global'] ) ) {
                $out['noindex']['taxonomies'][ $slug ] = $this->rankmath_robots_noindex( $titles, 'tax_' . $slug . '_custom_robots', 'tax_' . $slug . '_robots' );
            }
        }

        $park    = array( '%POSTLINK%' => "\x01P", '%BLOGLINK%' => "\x01S", '%AUTHORLINK%' => "\x01A" );
        $restore = array( "\x01P" => '%POSTLINK%', "\x01S" => '%SITELINK%', "\x01A" => '%AUTHORLINK%' );
        foreach ( array( 'before' => 'rss_before_content', 'after' => 'rss_after_content' ) as $field => $key ) {
            $text = strtr( isset( $general[ $key ] ) ? (string) $general[ $key ] : '', $park );
            $text = self::map_feed_text( $text, array(), '/%[A-Za-z0-9_]+%/', $out['rss']['unmapped'] );
            $out['rss'][ $field ] = strtr( $text, $restore );
        }

        $codes = array(
            'google'    => isset( $general['google_verify'] ) ? $general['google_verify'] : '',
            'bing'      => isset( $general['bing_verify'] ) ? $general['bing_verify'] : '',
            'yandex'    => isset( $general['yandex_verify'] ) ? $general['yandex_verify'] : '',
            'baidu'     => isset( $general['baidu_verify'] ) ? $general['baidu_verify'] : '',
            'pinterest' => isset( $general['pinterest_verify'] ) ? $general['pinterest_verify'] : '',
            'norton'    => isset( $general['norton_verify'] ) ? $general['norton_verify'] : '',
        );
        $out['verification'] = array_filter( array_map( 'strval', $codes ), 'strlen' );

        $out['home_description'] = $this->home_description_from( isset( $titles['homepage_description'] ) ? $titles['homepage_description'] : '' );

        if ( in_array( 'image-seo', $modules, true ) && isset( $general['add_img_alt'] ) && TamRank_Settings_P8::rm_on( $general['add_img_alt'] ) ) {
            $format = isset( $general['img_alt_format'] ) ? trim( (string) $general['img_alt_format'] ) : '';
            $format = strtr( $format, array( '%filename%' => '{filename}', '%title%' => '{post_title}', '%sitename%' => '{site_name}', '%category%' => '{category}' ) );
            if ( preg_match_all( '/%[A-Za-z0-9_()]+%/', $format, $m ) ) {
                $out['alt_unmapped'] = array_values( array_unique( $m[0] ) );
            } elseif ( '' !== $format ) {
                $out['alt_template'] = $format;
            }
        }

        $out['indexnow'] = in_array( 'instant-indexing', $modules, true );

        $has = array();
        foreach ( self::public_post_types() as $slug ) {
            if ( ! isset( $titles[ 'pt_' . $slug . '_title' ] ) ) {
                continue;
            }
            $tpl          = (string) $titles[ 'pt_' . $slug . '_title' ];
            $has[ $slug ] = false !== stripos( $tpl, '%sitename%' );
        }
        $out['append_sitename'] = self::sitename_verdict( $has );

        if ( ! isset( $general['attachment_redirect_urls'] ) || TamRank_Settings_P8::rm_on( $general['attachment_redirect_urls'] ) ) {
            $out['attachments'] = 'parent';
        }

        $author_base = isset( $titles['url_author_base'] ) ? trim( (string) $titles['url_author_base'], '/ ' ) : '';
        $skipped = array(
            'author_base'         => '' !== $author_base && 'author' !== $author_base,
            'monitor_404'         => in_array( '404-monitor', $modules, true ),
            'llms_txt'            => in_array( 'llms-txt', $modules, true ),
            'schema_types'        => ( isset( $titles['pt_post_default_rich_snippet'] ) && 'article' !== $titles['pt_post_default_rich_snippet'] )
                || ( isset( $titles['pt_post_default_article_type'] ) && 'BlogPosting' !== $titles['pt_post_default_article_type'] )
                || ( isset( $titles['pt_page_default_rich_snippet'] ) && 'article' !== $titles['pt_page_default_rich_snippet'] ),
            'custom_verification' => ! empty( $general['custom_webmaster_tags'] ),
            'local_details'       => ! empty( $titles['price_range'] ) || ! empty( $titles['geo'] ) || ! empty( $titles['local_seo_contact_page'] ),
        );
        $out['skipped'] = array_keys( array_filter( $skipped ) );

        return $out;
    }

    /**
     * All in One SEO: aioseo_options and aioseo_options_dynamic.
     * @return array
     */
    private function read_seo_aioseo() {
        $decoded  = $this->aioseo_options();
        $dynamic  = $this->aioseo_dynamic_options();
        $global   = $this->aioseo_global_robots( $decoded );
        $sa       = isset( $decoded['searchAppearance'] ) && is_array( $decoded['searchAppearance'] ) ? $decoded['searchAppearance'] : array();
        $archives = isset( $sa['archives'] ) && is_array( $sa['archives'] ) ? $sa['archives'] : array();
        $out      = self::empty_seo();

        $out['archives']['noindex_author_archives'] = self::archive_flag( self::aioseo_robots_noindex( isset( $archives['author'] ) ? $archives['author'] : array(), $global ), false );
        $out['archives']['noindex_date_archives']   = self::archive_flag( self::aioseo_robots_noindex( isset( $archives['date'] ) ? $archives['date'] : array(), $global ), false );

        if ( isset( $sa['advanced']['noIndexEmptyCat'] ) && self::aioseo_reads_empty_cat( $this->aioseo_version() ) ) {
            $out['archives']['noindex_empty_taxonomies'] = self::archive_flag( ! empty( $sa['advanced']['noIndexEmptyCat'] ), true );
            $out['empty_tax_scope']                      = 'category';
        }
        $out['archives']['noindex_password_protected'] = self::archive_flag( true, true );

        foreach ( self::public_post_types() as $slug ) {
            if ( isset( $dynamic['searchAppearance']['postTypes'][ $slug ] ) ) {
                $out['noindex']['post_types'][ $slug ] = $this->aioseo_node_noindex( $dynamic, 'postTypes', $slug, $global );
            }
        }
        foreach ( self::public_taxonomies() as $slug ) {
            if ( isset( $dynamic['searchAppearance']['taxonomies'][ $slug ] ) ) {
                $out['noindex']['taxonomies'][ $slug ] = $this->aioseo_node_noindex( $dynamic, 'taxonomies', $slug, $global );
            }
        }

        $rss    = isset( $decoded['rssContent'] ) && is_array( $decoded['rssContent'] ) ? $decoded['rssContent'] : array();
        $before = html_entity_decode( (string) ( isset( $rss['before'] ) ? $rss['before'] : '' ), ENT_QUOTES, 'UTF-8' );
        $after  = html_entity_decode( (string) ( isset( $rss['after'] ) ? $rss['after'] : '' ), ENT_QUOTES, 'UTF-8' );
        if ( '' !== trim( $before ) || '<p>The post #post_link first appeared on #site_link.</p>' !== trim( $after ) ) {
            $map = array( '#post_link' => '%POSTLINK%', '#site_link' => '%SITELINK%', '#author_link' => '%AUTHORLINK%', '#post_title' => '%POSTTITLE%' );
            $out['rss']['before'] = self::map_feed_text( $before, $map, '/#[a-z_]+/i', $out['rss']['unmapped'] );
            $out['rss']['after']  = self::map_feed_text( $after, $map, '/#[a-z_]+/i', $out['rss']['unmapped'] );
        }

        $tools = isset( $decoded['webmasterTools'] ) && is_array( $decoded['webmasterTools'] ) ? $decoded['webmasterTools'] : array();
        foreach ( array( 'google', 'bing', 'yandex', 'baidu', 'pinterest', 'norton' ) as $engine ) {
            if ( isset( $tools[ $engine ] ) && is_scalar( $tools[ $engine ] ) && '' !== trim( (string) $tools[ $engine ] ) ) {
                $out['verification'][ $engine ] = (string) $tools[ $engine ];
            }
        }

        $desc = isset( $sa['global']['metaDescription'] ) ? (string) $sa['global']['metaDescription'] : '';
        if ( '#tagline' !== trim( $desc ) ) {
            $out['home_description'] = $this->home_description_from( $desc );
        }

        $has = array();
        foreach ( self::public_post_types() as $slug ) {
            if ( ! isset( $dynamic['searchAppearance']['postTypes'][ $slug ]['title'] ) ) {
                continue;
            }
            $tpl          = (string) $dynamic['searchAppearance']['postTypes'][ $slug ]['title'];
            $has[ $slug ] = (bool) preg_match( '/#site_title(?![a-z_])/i', $tpl );
        }
        $out['append_sitename'] = self::sitename_verdict( $has );

        $redirect = isset( $dynamic['searchAppearance']['postTypes']['attachment']['redirectAttachmentUrls'] )
            ? (string) $dynamic['searchAppearance']['postTypes']['attachment']['redirectAttachmentUrls']
            : 'attachment';
        if ( 'attachment' === $redirect ) {
            $out['attachments'] = 'file';
        } elseif ( 'attachment_parent' === $redirect ) {
            $out['attachments'] = 'parent';
        }

        $post   = isset( $dynamic['searchAppearance']['postTypes']['post'] ) ? $dynamic['searchAppearance']['postTypes']['post'] : array();
        $skipped = array(
            'global_noindex'      => $global,
            'schema_types'        => ( isset( $post['schemaType'] ) && 'Article' !== $post['schemaType'] )
                || ( isset( $post['articleType'] ) && 'BlogPosting' !== $post['articleType'] ),
            'og_disabled'         => isset( $decoded['social']['facebook']['general']['enable'] ) && empty( $decoded['social']['facebook']['general']['enable'] ),
            'custom_verification' => ! empty( $tools['miscellaneousVerification'] ),
        );
        $out['skipped'] = array_keys( array_filter( $skipped ) );

        return $out;
    }

    /**
     * The homepage description as literal text, '' when there is none or it holds a variable that has no fixed meaning on the homepage.
     * @param mixed $raw
     * @return string
     */
    private function home_description_from( $raw ) {
        $raw = is_string( $raw ) ? trim( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ) ) : '';
        if ( '' === $raw || 'page' === get_option( 'show_on_front' ) ) {
            return '';
        }

        $text = $this->resolve_home_template( $raw );

        return null === $text ? '' : sanitize_textarea_field( $text );
    }

    /**
     * Public post types TamRank writes sitemap booleans for.
     * @return string[]
     */
    public static function public_post_types() {
        $internal = tam_rank_internal_post_types();
        $slugs    = array();

        foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $slug => $pt ) {
            if ( 'attachment' === $slug ) {
                continue;
            }
            if ( in_array( $slug, $internal, true ) ) {
                continue;
            }
            if ( false === $pt->publicly_queryable && 'page' !== $slug ) {
                continue;
            }
            $slugs[] = $slug;
        }

        return $slugs;
    }

    /**
     * Public taxonomies TamRank writes sitemap booleans for.
     * @return string[]
     */
    public static function public_taxonomies() {
        $internal = array( 'post_format', 'nav_menu', 'link_category', 'wp_theme', 'wp_template_part_area' );
        $slugs    = array();

        foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $slug => $tax ) {
            if ( in_array( $slug, $internal, true ) ) {
                continue;
            }
            if ( false === $tax->publicly_queryable ) {
                continue;
            }
            $slugs[] = $slug;
        }

        return $slugs;
    }

}
