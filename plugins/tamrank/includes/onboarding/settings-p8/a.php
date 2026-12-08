<?php
/** TamRank settings takeover, P8a: title and description templates (1.3.14). */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class TamRank_Settings_P8a {

    /**
     * Register tam_rank_title_templates in the tam_rank_settings group (format: TamRank_Title_Templates, includes/class-tamrank-title-templates...
     * @return void
     */
    public static function register_settings() {
        register_setting( 'tam_rank_settings', TamRank_Title_Templates::OPTION, array(
            'type'              => 'array',
            'sanitize_callback' => array( 'TamRank_Title_Templates', 'sanitize' ),
            'default'           => array(),
        ) );
    }

    /**
     * Add the source's templates to the search settings, translated to TamRank's variables.
     * @param array  $seo
     * @param string $plugin
     * @return array
     */
    public static function read_seo( array $seo, $plugin ) {
        if ( ! class_exists( 'TamRank_Title_Templates' ) || ! in_array( $plugin, array( 'yoast', 'rankmath', 'aioseo' ), true ) ) {
            return $seo;
        }

        $read = self::read_templates( $plugin );

        $seo['title_templates']     = $read['templates'];
        $seo['title_template_vars'] = $read['unmapped'];
        if ( $read['unusable'] ) {
            $seo['skipped'][] = 'title_templates_unusable';
        }
        if ( self::has_social_templates( $plugin ) ) {
            $seo['skipped'][] = 'social_templates';
        }

        return $seo;
    }

    /**
     * The source's templates of the user's own, translated.
     * @param string $plugin yoast|rankmath|aioseo.
     * @return array { templates, unmapped, unusable }
     */
    private static function read_templates( $plugin ) {
        $out = array( 'templates' => array(), 'unmapped' => array(), 'unusable' => false );

        foreach ( self::source_templates( $plugin ) as $key => $pair ) {
            foreach ( TamRank_Title_Templates::fields() as $field ) {
                if ( ! isset( $pair[ $field ] ) ) {
                    continue;
                }
                $raw = self::squash( $pair[ $field ]['raw'] );
                if ( '' === $raw || ! self::is_own( $raw, $pair[ $field ], $plugin ) ) {
                    continue;
                }

                $unmapped = array();
                $text     = self::translate( $raw, $plugin, $unmapped );
                if ( 'aioseo' === $plugin && 'title' === $field && '' !== $text && false === stripos( $raw, '#page_number' ) ) {
                    $text .= ' %sep% %page%';
                }
                foreach ( $unmapped as $token ) {
                    $out['unmapped'][ $token ][] = $key;
                }

                $clean = TamRank_Title_Templates::normalize( array( $key => array( $field => $text ) ) );
                $text  = isset( $clean[ $key ][ $field ] ) ? $clean[ $key ][ $field ] : '';
                if ( ! self::has_content( $text ) ) {
                    $out['unusable'] = true;
                    continue;
                }

                if ( ! isset( $out['templates'][ $key ] ) ) {
                    $out['templates'][ $key ] = array( 'title' => '', 'description' => '' );
                }
                $out['templates'][ $key ][ $field ] = $text;
            }
        }

        foreach ( $out['unmapped'] as $token => $keys ) {
            $out['unmapped'][ $token ] = array_values( array_unique( $keys ) );
        }

        return $out;
    }

    /**
     * Per TamRank key, the source's raw template and its shipped defaults.
     * @param string $plugin
     * @return array key => field => array( 'raw' => string, 'defaults' => string[], 'pt' => bool )
     */
    private static function source_templates( $plugin ) {
        $keys = TamRank_Title_Templates::keys();
        $out  = array();

        $add = function ( $key, $field, $raw, array $defaults, $pt = false ) use ( &$out ) {
            if ( ! is_string( $raw ) && ! is_numeric( $raw ) ) {
                return;
            }
            $out[ $key ][ $field ] = array( 'raw' => (string) $raw, 'defaults' => $defaults, 'pt' => (bool) $pt );
        };

        switch ( $plugin ) {
            case 'yoast':
                $t = get_option( 'wpseo_titles', array() );
                $t = is_array( $t ) ? $t : array();
                $v = function ( $name ) use ( $t ) {
                    return isset( $t[ $name ] ) ? $t[ $name ] : null;
                };
                $yd = function ( $msgid, array $args, $tail ) {
                    $out = array();
                    foreach ( TamRank_Settings_P8::source_defaults( 'wordpress-seo', $msgid, $args ) as $text ) {
                        $out[] = $text . $tail;
                    }
                    return $out;
                };
                foreach ( $keys as $key => $info ) {
                    $o = $info['object'];
                    switch ( $info['group'] ) {
                        case 'pt':
                            $add( $key, 'title', $v( 'title-' . $o ), array( '%%title%% %%page%% %%sep%% %%sitename%%' ), true );
                            $add( $key, 'description', $v( 'metadesc-' . $o ), array() );
                            break;
                        case 'tax':
                            $add( $key, 'title', $v( 'title-tax-' . $o ), $yd( '%s Archives', array( '%%term_title%%' ), ' %%page%% %%sep%% %%sitename%%' ) );
                            $add( $key, 'description', $v( 'metadesc-tax-' . $o ), array() );
                            break;
                        case 'pta':
                            $add( $key, 'title', $v( 'title-ptarchive-' . $o ), $yd( '%s Archive', array( '%%pt_plural%%' ), ' %%page%% %%sep%% %%sitename%%' ) );
                            $add( $key, 'description', $v( 'metadesc-ptarchive-' . $o ), array() );
                            break;
                    }
                }
                $add( 'author', 'title', $v( 'title-author-wpseo' ), $yd( '%1$s, Author at %2$s', array( '%%name%%', '%%sitename%%' ), ' %%page%%' ) );
                $add( 'author', 'description', $v( 'metadesc-author-wpseo' ), array() );
                $add( 'date', 'title', $v( 'title-archive-wpseo' ), array( '%%date%% %%page%% %%sep%% %%sitename%%' ) );
                $add( 'date', 'description', $v( 'metadesc-archive-wpseo' ), array() );
                $add( 'search', 'title', $v( 'title-search-wpseo' ), $yd( 'You searched for %s', array( '%%searchphrase%%' ), ' %%page%% %%sep%% %%sitename%%' ) );
                $add( '404', 'title', $v( 'title-404-wpseo' ), $yd( 'Page not found', array(), ' %%sep%% %%sitename%%' ) );
                break;

            case 'rankmath':
                $t = get_option( 'rank-math-options-titles', array() );
                $t = is_array( $t ) ? $t : array();
                $v = function ( $name ) use ( $t ) {
                    return isset( $t[ $name ] ) ? $t[ $name ] : null;
                };
                foreach ( $keys as $key => $info ) {
                    $o = $info['object'];
                    switch ( $info['group'] ) {
                        case 'pt':
                            $add( $key, 'title', $v( 'pt_' . $o . '_title' ), array( '%title% %sep% %sitename%' ), true );
                            $add( $key, 'description', $v( 'pt_' . $o . '_description' ), array( '%excerpt%' ) );
                            break;
                        case 'tax':
                            $add( $key, 'title', $v( 'tax_' . $o . '_title' ), array( '%term% %sep% %sitename%' ) );
                            $add( $key, 'description', $v( 'tax_' . $o . '_description' ), array( '%term_description%' ) );
                            break;
                        case 'pta':
                            $arch = array( '%title% %page% %sep% %sitename%', '%pt_plural% Archive %page% %sep% %sitename%' );
                            $add( $key, 'title', $v( 'pt_' . $o . '_archive_title' ), $arch );
                            $add( $key, 'description', $v( 'pt_' . $o . '_archive_description' ), $arch );
                            break;
                    }
                }
                $add( 'author', 'title', $v( 'author_archive_title' ), array( '%name% %sep% %sitename% %page%' ) );
                $add( 'author', 'description', $v( 'author_archive_description' ), array() );
                $add( 'date', 'title', $v( 'date_archive_title' ), array( '%date% %page% %sep% %sitename%' ) );
                $add( 'date', 'description', $v( 'date_archive_description' ), array() );
                $add( 'search', 'title', $v( 'search_title' ), array( '%search_query% %page% %sep% %sitename%' ) );
                $add( '404', 'title', $v( '404_title' ), array( 'Page Not Found %sep% %sitename%' ) );
                break;

            case 'aioseo':
                $o_raw = json_decode( (string) get_option( 'aioseo_options', '' ), true );
                $d_raw = json_decode( (string) get_option( 'aioseo_options_dynamic', '' ), true );
                $sa    = isset( $o_raw['searchAppearance'] ) && is_array( $o_raw['searchAppearance'] ) ? $o_raw['searchAppearance'] : array();
                $dsa   = isset( $d_raw['searchAppearance'] ) && is_array( $d_raw['searchAppearance'] ) ? $d_raw['searchAppearance'] : array();
                $node  = function ( array $root, $group, $slug ) {
                    return isset( $root[ $group ][ $slug ] ) && is_array( $root[ $group ][ $slug ] ) ? $root[ $group ][ $slug ] : array();
                };
                $f = function ( array $n, $field ) {
                    return isset( $n[ $field ] ) ? $n[ $field ] : null;
                };
                foreach ( $keys as $key => $info ) {
                    $o = $info['object'];
                    switch ( $info['group'] ) {
                        case 'pt':
                            $n = $node( $dsa, 'postTypes', $o );
                            $add( $key, 'title', $f( $n, 'title' ), array( '#post_title #separator_sa #site_title' ), true );
                            $add( $key, 'description', $f( $n, 'metaDescription' ), array( '#post_excerpt', '#post_content', '#attachment_caption' ) );
                            break;
                        case 'tax':
                            // Taken over even at AIOSEO's default: AIOSEO Lite keeps no
                            // per-term SEO data, so this template is all a term has,
                            // and TamRank's own fallback is the bare term name without
                            // a description (1.3.15).
                            $n = $node( $dsa, 'taxonomies', $o );
                            $add( $key, 'title', $f( $n, 'title' ), array() );
                            $add( $key, 'description', $f( $n, 'metaDescription' ), array() );
                            break;
                        case 'pta':
                            $n = $node( $dsa, 'archives', $o );
                            $add( $key, 'title', $f( $n, 'title' ), array( '#archive_title #separator_sa #site_title' ) );
                            $add( $key, 'description', $f( $n, 'metaDescription' ), array() );
                            break;
                    }
                }
                $author = $node( $sa, 'archives', 'author' );
                $date   = $node( $sa, 'archives', 'date' );
                $search = $node( $sa, 'archives', 'search' );
                $add( 'author', 'title', $f( $author, 'title' ), array( '#author_name #separator_sa #site_title' ) );
                $add( 'author', 'description', $f( $author, 'metaDescription' ), array( '#author_bio' ) );
                $add( 'date', 'title', $f( $date, 'title' ), array( '#archive_date #separator_sa #site_title' ) );
                $add( 'date', 'description', $f( $date, 'metaDescription' ), array() );
                $add( 'search', 'title', $f( $search, 'title' ), array( '#search_term #separator_sa #site_title' ) );
                $add( 'search', 'description', $f( $search, 'metaDescription' ), array() );
                break;
        }

        return $out;
    }

    /**
     * Entities decoded, tags out, runs of white space as one space.
     * @param string $raw
     * @return string
     */
    private static function squash( $raw ) {
        $text = html_entity_decode( (string) $raw, ENT_QUOTES, 'UTF-8' );

        return trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
    }

    /**
     * Is this source template the user's own, not the source's default?
     * @param string $raw    Squashed template.
     * @param array  $spec   raw, defaults, pt.
     * @param string $plugin
     * @return bool
     */
    private static function is_own( $raw, array $spec, $plugin ) {
        if ( ! empty( $spec['pt'] ) ) {
            switch ( $plugin ) {
                case 'yoast':
                    $strip = array( '%%sitename%%', '%%sep%%', '%%page%%' );
                    $bare  = '%%title%%';
                    break;
                case 'rankmath':
                    $strip = array( '%sitename%', '%sep%', '%page%' );
                    $bare  = '%title%';
                    break;
                default:
                    $strip = array( '#site_title', '#separator_sa' );
                    $bare  = '#post_title';
            }
            $reduced = trim( (string) preg_replace( '/\s+/', ' ', str_ireplace( $strip, '', $raw ) ) );

            return $bare !== $reduced;
        }

        foreach ( (array) $spec['defaults'] as $default ) {
            if ( $raw === self::squash( $default ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Does a translated template have anything besides separators?
     * @param string $text
     * @return bool
     */
    private static function has_content( $text ) {
        $rest = str_replace( '%sep%', '', (string) $text );

        return '' !== (string) preg_replace( '/[\s\p{P}\p{S}]+/u', '', $rest );
    }

    /**
     * The source variables and what they become in TamRank.
     * @param string $plugin
     * @return array name => '%var%'|'tagline'|null (name without the source's markers)
     */
    public static function variable_map( $plugin ) {
        switch ( $plugin ) {
            case 'yoast':
                return array(
                    'title'                => '%title%',
                    'sitename'             => '%sitename%',
                    'sep'                  => '%sep%',
                    'page'                 => '%page%',
                    'sitedesc'             => 'tagline',
                    'term_title'           => '%term%',
                    'category'             => '%category%',
                    'primary_category'     => '%category%',
                    'tag'                  => '%tag%',
                    'excerpt'              => '%excerpt%',
                    'excerpt_only'         => '%excerpt%',
                    'term_description'     => '%excerpt%',
                    'category_description' => '%excerpt%',
                    'tag_description'      => '%excerpt%',
                    'date'                 => '%date%',
                    'name'                 => '%author%',
                    'searchphrase'         => '%searchphrase%',
                    'pt_plural'            => '%pt_plural%',
                    'archive_title'        => '%archive_title%',
                );
            case 'rankmath':
                return array(
                    'title'            => '%title%',
                    'sitename'         => '%sitename%',
                    'sep'              => '%sep%',
                    'page'             => '%page%',
                    'sitedesc'         => 'tagline',
                    'term'             => '%term%',
                    'category'         => '%category%',
                    'tag'              => '%tag%',
                    'excerpt'          => '%excerpt%',
                    'excerpt_only'     => '%excerpt%',
                    'term_description' => '%excerpt%',
                    'date'             => '%date%',
                    'name'             => '%author%',
                    'search_query'     => '%searchphrase%',
                    'pt_plural'        => '%pt_plural%',
                );
        }

        $map = array(
            'post_title'           => '%title%',
            'site_title'           => '%sitename%',
            'blog_title'           => '%sitename%',
            'separator_sa'         => '%sep%',
            'tagline'              => 'tagline',
            'site_description'     => 'tagline',
            'taxonomy_title'       => '%term%',
            'category'             => '%category%',
            'post_excerpt'         => '%excerpt%',
            'post_excerpt_only'    => '%excerpt%',
            'post_content'         => '%excerpt%',
            'taxonomy_description' => '%excerpt%',
            'post_date'            => '%date%',
            'archive_date'         => '%date%',
            'author_name'          => '%author%',
            'archive_title'        => '%archive_title%',
            'search_term'          => '%searchphrase%',
        );
        $none = array(
            'alt_tag', 'attachment_caption', 'attachment_description', 'author_link', 'author_link_alt', 'author_bio',
            'author_first_name', 'author_last_name', 'author_url', 'blog_link', 'categories', 'category_link',
            'category_link_alt', 'current_date', 'current_day', 'current_month', 'current_year', 'custom_field',
            'description', 'featured_image', 'featured_image_url', 'page_number', 'parent_title', 'permalink',
            'post_date_w3c', 'post_modified_date', 'post_modified_date_w3c', 'post_day', 'post_month', 'post_year',
            'post_link', 'post_link_alt', 'site_link', 'site_link_alt', 'tax_name', 'tax_parent_name',
            'event_start_date', 'event_end_date',
        );
        foreach ( $none as $tag ) {
            $map[ $tag ] = null;
        }

        return $map;
    }

    /**
     * Translate one source template to TamRank's variables.
     * @param string   $raw      Squashed source template.
     * @param string   $plugin
     * @param string[] $unmapped Collects the variables taken out, as written in the source.
     * @return string
     */
    public static function translate( $raw, $plugin, array &$unmapped ) {
        $map     = self::variable_map( $plugin );
        $tagline = trim( (string) get_bloginfo( 'description' ) );

        switch ( $plugin ) {
            case 'yoast':
                $pattern = '/%%([a-z0-9_]+)%%/i';
                break;
            case 'rankmath':
                $pattern = '/%([a-z0-9_]+)(?:\([^)%]*\))?%/i';
                break;
            default:
                $pattern = '/#([a-z_]+)(?:-[a-z0-9_-]+)?(?![a-z0-9_])/i';
        }

        $text = preg_replace_callback(
            $pattern,
            function ( $m ) use ( $map, $tagline, $plugin, &$unmapped ) {
                $name = strtolower( $m[1] );
                if ( 'aioseo' === $plugin && ! array_key_exists( $name, $map ) ) {
                    return $m[0];
                }
                if ( 'aioseo' === $plugin && strlen( $m[0] ) > strlen( $m[1] ) + 1 && ! in_array( $name, array( 'custom_field', 'tax_name', 'tax_parent_name' ), true ) ) {
                    $tail = substr( $m[0], strlen( $m[1] ) + 1 );
                    $head = isset( $map[ $name ] ) ? $map[ $name ] : null;
                    if ( null === $head ) {
                        $unmapped[] = '#' . $m[1];
                        return $tail;
                    }
                    return ( 'tagline' === $head ? $tagline : $head ) . $tail;
                }
                $to = isset( $map[ $name ] ) ? $map[ $name ] : null;
                if ( null === $to ) {
                    $unmapped[] = $m[0];
                    return '';
                }
                return 'tagline' === $to ? $tagline : $to;
            },
            (string) $raw
        );

        $unmapped = array_values( array_unique( $unmapped ) );

        return trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
    }

    /**
     * Does the source have social (Open Graph / X) templates of its own?
     * @param string $plugin
     * @return bool
     */
    private static function has_social_templates( $plugin ) {
        switch ( $plugin ) {
            case 'yoast':
                $t = get_option( 'wpseo_titles', array() );
                foreach ( is_array( $t ) ? $t : array() as $name => $value ) {
                    if ( ! is_string( $name ) || ! preg_match( '/^social-(title|description)-(.+)$/', $name, $m ) || ! is_scalar( $value ) ) {
                        continue;
                    }
                    $value   = self::squash( $value );
                    $default = '';
                    if ( 'title' === $m[1] ) {
                        if ( 0 === strpos( $m[2], 'tax-' ) ) {
                            $default = '%%term_title%% Archives';
                        } elseif ( 0 === strpos( $m[2], 'ptarchive-' ) ) {
                            $default = '%%pt_plural%% Archive';
                        } elseif ( 'author-wpseo' === $m[2] ) {
                            $default = '%%name%%';
                        } elseif ( 'archive-wpseo' === $m[2] ) {
                            $default = '%%date%%';
                        } else {
                            $default = '%%title%%';
                        }
                    }
                    if ( '' !== $value && $default !== $value ) {
                        return true;
                    }
                }
                return false;

            case 'rankmath':
                $t = get_option( 'rank-math-options-titles', array() );
                $t = is_array( $t ) ? $t : array();
                foreach ( array( 'homepage_facebook_title', 'homepage_facebook_description' ) as $name ) {
                    if ( isset( $t[ $name ] ) && is_scalar( $t[ $name ] ) && '' !== self::squash( $t[ $name ] ) ) {
                        return true;
                    }
                }
                return false;

            case 'aioseo':
                $o = json_decode( (string) get_option( 'aioseo_options', '' ), true );
                foreach ( array( 'facebook', 'twitter' ) as $network ) {
                    $home = isset( $o['social'][ $network ]['homePage'] ) && is_array( $o['social'][ $network ]['homePage'] ) ? $o['social'][ $network ]['homePage'] : array();
                    foreach ( array( 'title', 'description' ) as $field ) {
                        if ( isset( $home[ $field ] ) && is_scalar( $home[ $field ] ) && '' !== self::squash( $home[ $field ] ) ) {
                            return true;
                        }
                    }
                }
                return false;
        }

        return false;
    }

    /**
     * Plan the template write: a field TamRank has no template for gets the source's; a field it has one for keeps it (the report says so), so...
     * @param array  $plan
     * @param array  $seo
     * @param string $plugin
     * @return array
     */
    public static function plan_seo( array $plan, array $seo, $plugin ) {
        if ( ! class_exists( 'TamRank_Title_Templates' ) ) {
            return $plan;
        }

        $source = isset( $seo['title_templates'] ) && is_array( $seo['title_templates'] ) ? $seo['title_templates'] : array();
        $stored = TamRank_Title_Templates::all();
        $merged = $stored;
        $taken  = array();
        $kept   = array();

        foreach ( $source as $key => $pair ) {
            if ( ! TamRank_Title_Templates::is_valid_key( $key ) || ! is_array( $pair ) ) {
                continue;
            }
            foreach ( TamRank_Title_Templates::fields() as $field ) {
                $text = isset( $pair[ $field ] ) ? (string) $pair[ $field ] : '';
                if ( '' === $text ) {
                    continue;
                }
                $have = isset( $stored[ $key ][ $field ] ) ? (string) $stored[ $key ][ $field ] : '';
                if ( '' === $have ) {
                    if ( ! isset( $merged[ $key ] ) ) {
                        $merged[ $key ] = array( 'title' => '', 'description' => '' );
                    }
                    $merged[ $key ][ $field ] = $text;
                    $taken[ $key ]            = true;
                } elseif ( $have !== $text ) {
                    $kept[ $key ] = true;
                }
            }
        }

        $merged = TamRank_Title_Templates::normalize( $merged );
        if ( $taken && $merged !== $stored ) {
            $plan['writes'][ TamRank_Title_Templates::OPTION ] = $merged;
            $plan['taken'][]                     = 'title_templates';
            $plan['details']['title_templates'] = implode( ',', array_keys( $taken ) );
        }
        if ( $kept ) {
            $plan['kept'][]                          = 'title_templates_kept';
            $plan['details']['title_templates_kept'] = implode( ',', array_keys( $kept ) );
        }
        if ( ! empty( $seo['title_template_vars'] ) && is_array( $seo['title_template_vars'] ) ) {
            $plan['details']['title_template_vars'] = $seo['title_template_vars'];
        }

        return $plan;
    }

    /**
     * The name of a context key for the report and the card.
     * @param string $key
     * @return string
     */
    public static function key_label( $key ) {
        static $keys = null;
        if ( null === $keys ) {
            $keys = class_exists( 'TamRank_Title_Templates' ) ? TamRank_Title_Templates::keys() : array();
        }
        $key = (string) $key;
        if ( isset( $keys[ $key ] ) ) {
            $label = $keys[ $key ]['label'];
            return 'pta' === $keys[ $key ]['group']
                /* translators: %s: plural name of a content type, e.g. Products. */
                ? sprintf( tamrank__( 'p8a_key_pta', '%s archive' ), $label )
                : $label;
        }
        $parts = explode( ':', $key, 2 );

        return 2 === count( $parts ) ? ( 'pta' === $parts[0] ? sprintf( tamrank__( 'p8a_key_pta', '%s archive' ), $parts[1] ) : $parts[1] ) : $key;
    }

    /**
     * Names of a comma-separated list of keys.
     * @param mixed $list
     * @return string
     */
    private static function key_labels( $list ) {
        $keys = is_array( $list ) ? $list : array_filter( explode( ',', (string) $list ), 'strlen' );

        return implode( ', ', array_map( array( __CLASS__, 'key_label' ), $keys ) );
    }

    /**
     * @param string $label
     * @param string $key
     * @param array  $details
     * @return string
     */
    public static function seo_item_label( $label, $key, array $details ) {
        if ( '' !== $label ) {
            return $label;
        }
        if ( 'title_templates' === $key || 'title_templates_kept' === $key ) {
            $names = self::key_labels( isset( $details[ $key ] ) ? $details[ $key ] : '' );
            return '' !== $names
                /* translators: %s: list of content types and archives, e.g. Posts, Categories. */
                ? sprintf( tamrank__( 'p8a_item_templates', 'title and description templates (%s)' ), $names )
                : tamrank__( 'p8a_item_templates_plain', 'title and description templates' );
        }

        return $label;
    }

    /**
     * @param array $labels
     * @return array
     */
    public static function skip_labels( array $labels ) {
        $labels['social_templates']         = tamrank__( 'p8a_skip_social', 'social title and description templates (TamRank uses the page title and description on social media, unless a page has its own social title)' );
        $labels['title_templates_unusable'] = tamrank__( 'p8a_skip_unusable', 'title or description templates made only of variables TamRank does not have' );

        return $labels;
    }

    /**
     * One line per source variable TamRank has no counterpart for.
     * @param string[] $lines
     * @param array    $seo
     * @return string[]
     */
    public static function seo_report_lines( array $lines, array $seo ) {
        $vars = isset( $seo['details']['title_template_vars'] ) && is_array( $seo['details']['title_template_vars'] )
            ? $seo['details']['title_template_vars']
            : array();

        foreach ( $vars as $token => $keys ) {
            $lines[] = sprintf(
                /* translators: 1: a variable of the old SEO plugin, e.g. %%currentyear%%; 2: list of content types and archives. */
                tamrank__( 'p8a_report_unmapped', 'Template variable %1$s left out (in %2$s): TamRank has no such variable.' ),
                (string) $token,
                self::key_labels( (array) $keys )
            );
        }

        return $lines;
    }

    /**
     * Render the card: per content type, taxonomy, archive and fixed page a title and a description field, with the variables.
     * @return void
     */
    public static function render_card() {
        if ( ! class_exists( 'TamRank_Title_Templates' ) ) {
            return;
        }

        $keys   = TamRank_Title_Templates::keys();
        $stored = TamRank_Title_Templates::all();
        $name   = TamRank_Title_Templates::OPTION;
        $groups = array(
            'pt'    => tamrank__( 'p8a_group_pt', 'Content types' ),
            'tax'   => tamrank__( 'p8a_group_tax', 'Categories, tags and taxonomies' ),
            'pta'   => tamrank__( 'p8a_group_pta', 'Content type archives' ),
            'fixed' => tamrank__( 'p8a_group_fixed', 'Other pages' ),
        );
        ?>
        <div class="tr-card" id="tr-search-appearance">
            <div class="tr-card-header">
                <div>
                    <h2 class="tr-card-title"><?php tamrank_e( 'p8a_card_title', 'Search appearance' ); ?><?php echo tamrank_render_info_tooltip( tamrank__( 'p8a_card_empty', 'Leave a field empty and TamRank keeps doing what it does now: the page title with the separator and site name, and your default description. A title or description set on the page itself always wins.' ), array( 'size' => 'lg' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped, plugin-generated tooltip markup (helper escapes text + attributes internally) ?></h2>
                    <p class="tr-card-subtitle"><?php tamrank_e( 'p8a_card_intro', 'Templates for the title and description Google shows, per content type and archive. Leave a field empty and TamRank uses its own default; a title or description set on the page itself always wins.' ); ?></p>
                </div>
            </div>
            <div class="tr-card-body">
                <?php
                $filled_total = count( array_intersect_key( $stored, $keys ) );
                if ( 0 === $filled_total ) :
                    ?>
                    <p class="tr-default-note"><span class="tr-default-note__dot" aria-hidden="true"></span><?php tamrank_e( 'p8a_all_default', 'You are using TamRank\'s default. There is nothing you need to do here.' ); ?></p>
                <?php endif; ?>

                <?php foreach ( $groups as $group => $group_label ) : ?>
                    <?php
                    $rows = array_filter(
                        $keys,
                        function ( $info ) use ( $group ) {
                            return $group === $info['group'];
                        }
                    );
                    if ( ! $rows ) {
                        continue;
                    }
                    $filled = count( array_intersect_key( $stored, $rows ) );
                    ?>
                    <details class="tr-advanced-details tr-tpl-group">
                        <summary class="tr-advanced-toggle">
                            <?php echo esc_html( $group_label ); ?>
                            <span class="tr-tpl-status<?php echo $filled ? ' tr-tpl-status--changed' : ''; ?>"><?php
                            if ( $filled ) {
                                /* translators: %d: number of content types or archives with a template. */
                                echo esc_html( sprintf( tamrank__( 'p8a_group_changed', '%d customized' ), $filled ) );
                            } else {
                                tamrank_e( 'p8a_group_default', 'default' );
                            }
                            ?></span>
                            <i class="tr-advanced-toggle__icon">&#9662;</i>
                        </summary>
                        <?php foreach ( $rows as $key => $info ) : ?>
                            <?php
                            $id    = 'tr-tpl-' . preg_replace( '/[^a-z0-9_-]/', '-', $key );
                            $title = isset( $stored[ $key ]['title'] ) ? $stored[ $key ]['title'] : '';
                            $desc  = isset( $stored[ $key ]['description'] ) ? $stored[ $key ]['description'] : '';
                            $label = 'pta' === $group ? self::key_label( $key ) : $info['label'];
                            ?>
                            <div class="tr-field-row tr-tpl-row" data-tr-tpl-key="<?php echo esc_attr( $key ); ?>">
                                <p class="tr-label"><strong><?php echo esc_html( $label ); ?></strong></p>
                                <label class="tr-label" for="<?php echo esc_attr( $id ); ?>-title"><?php tamrank_e( 'p8a_field_title', 'Title template' ); ?></label>
                                <input type="text" class="tr-input" id="<?php echo esc_attr( $id ); ?>-title"
                                    name="<?php echo esc_attr( $name . '[' . $key . '][title]' ); ?>"
                                    value="<?php echo esc_attr( $title ); ?>" maxlength="<?php echo (int) TamRank_Title_Templates::MAX_LENGTH; ?>">
                                <label class="tr-label" for="<?php echo esc_attr( $id ); ?>-description"><?php tamrank_e( 'p8a_field_description', 'Description template' ); ?></label>
                                <textarea class="tr-textarea" rows="2" id="<?php echo esc_attr( $id ); ?>-description"
                                    name="<?php echo esc_attr( $name . '[' . $key . '][description]' ); ?>"
                                    maxlength="<?php echo (int) TamRank_Title_Templates::MAX_LENGTH; ?>"><?php echo esc_textarea( $desc ); ?></textarea>
                            </div>
                        <?php endforeach; ?>
                    </details>
                <?php endforeach; ?>

                <?php
                ?>
                <div class="tamrank-variable-wrapper tr-tpl-vars-wrap" id="tr-tpl-vars">
                    <button type="button" class="tamrank-vars-toggle" aria-expanded="false" aria-controls="tr-tpl-vars-panel">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="4 7 4 4 20 4 20 7"></polyline>
                            <line x1="9" y1="20" x2="15" y2="20"></line>
                            <line x1="12" y1="4" x2="12" y2="20"></line>
                        </svg>
                        <span><?php tamrank_e( 'insert_variables', 'Insert variables' ); ?></span>
                    </button>
                    <div id="tr-tpl-vars-panel" class="tamrank-vars-container">
                        <p class="tr-tpl-vars-hint"><?php tamrank_e( 'p8a_vars_hint', 'Click to insert into the field you used last.' ); ?></p>
                        <div class="tamrank-vars-grid">
                            <?php foreach ( TamRank_Title_Templates::variables() as $token => $label ) : ?>
                                <?php
                                $short = preg_replace( '/\s*[(（].*$/u', '', $label );
                                $short = '' !== $short ? $short : $label;
                                ?>
                                <span class="tr-tpl-var">
                                    <button type="button" class="tamrank-var-btn" data-var="<?php echo esc_attr( $token ); ?>"
                                        data-tr-tooltip="<?php echo esc_attr( $label ); ?>"><?php echo esc_html( $token ); ?></button>
                                    <span class="tr-tpl-var__label"><?php echo esc_html( $short ); ?></span>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
        ob_start();
        ?>
        (function () {
            var card = document.getElementById('tr-search-appearance');
            var wrap = document.getElementById('tr-tpl-vars');
            if (!card || !wrap) { return; }
            var toggle = wrap.querySelector('.tamrank-vars-toggle');
            var panel = wrap.querySelector('.tamrank-vars-container');
            var last = null;
            toggle.addEventListener('click', function (e) {
                e.preventDefault();
                var open = panel.classList.toggle('tamrank-vars-container--open');
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
            card.addEventListener('focusin', function (e) {
                var t = e.target;
                if (t && t.closest && t.closest('.tr-tpl-row') && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA')) {
                    last = t;
                }
            });
            wrap.querySelectorAll('.tamrank-var-btn').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    if (!last || !document.body.contains(last)) { return; }
                    var v = btn.getAttribute('data-var');
                    var start = last.selectionStart, end = last.selectionEnd, text = last.value;
                    if (typeof start !== 'number') { start = end = text.length; }
                    last.value = text.substring(0, start) + v + text.substring(end);
                    last.focus();
                    last.selectionStart = last.selectionEnd = start + v.length;
                    last.dispatchEvent(new Event('input', { bubbles: true }));
                });
            });
        })();
        <?php
        wp_add_inline_script( 'tam-rank-admin', ob_get_clean() );
    }
}

add_action( 'tamrank_settings_register', array( 'TamRank_Settings_P8a', 'register_settings' ) );
add_action( 'tamrank_settings_search_appearance_cards', array( 'TamRank_Settings_P8a', 'render_card' ) );
