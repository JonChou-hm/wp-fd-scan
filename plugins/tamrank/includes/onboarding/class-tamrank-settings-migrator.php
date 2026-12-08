<?php
/**
 * TamRank settings migrator
 *
 * Migrates the site-wide SEO settings the per-post migrators do not cover:
 * the robots.txt body, the XML sitemap configuration and the site identity
 * (brand name, logo, social profiles and the fallback share image).
 *
 * Both are single, site-wide values, so this runs once per migration (first batch)
 * rather than per post. The option backup is written by the manager before this class
 * touches anything.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// P8 seam (1.3.14): the title template, sitemap exclusion and breadcrumb
// packages plan, write and report through this dispatcher.
require_once __DIR__ . '/settings-p8/class-tamrank-settings-p8.php';

class TamRank_Settings_Migrator {

    /** @var string Category key for the robots.txt import. */
    const CATEGORY_ROBOTS = 'robots_txt';

    /** @var string Category key for the sitemap configuration import. */
    const CATEGORY_SITEMAP = 'sitemap_config';

    /** @var string Category key for the site identity import. */
    const CATEGORY_IDENTITY = 'site_identity';

    /** @var string Category key for the homepage title import. */
    const CATEGORY_HOME = 'home_title';

    /** @var string Category key for the URL bases (strip /category/ etc.). */
    const CATEGORY_URL_BASES = 'url_bases';

    /**
     * @var string Category key for the search settings (1.3.14 P6): archive and
     * per-type noindex, RSS text, verification codes, homepage description,
     * title separator, alt template, IndexNow, site name in titles and the
     * attachment page redirect.
     */
    const CATEGORY_SEO = 'seo_settings';

    /** @var string Option the homepage title is written into. */
    const HOME_OPTION = 'tam_rank_home_title';

    /** @var string Option the site identity is written into. */
    const IDENTITY_OPTION = 'tamrank_schema_global_settings';

    /** @var string Option holding the human-readable report of the last run. */
    const REPORT_OPTION = 'tamrank_migration_settings_report';

    /** @var string Source plugin slug. */
    private $plugin;

    /** @var TamRank_Settings_Source */
    private $source;

    /**
     * @param string $plugin Source plugin slug: yoast|rankmath|aioseo.
     */
    public function __construct( $plugin ) {
        $this->plugin = (string) $plugin;

        if ( ! class_exists( 'TamRank_Settings_Source' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-settings-source.php';
        }
        if ( ! class_exists( 'TamRank_Robots_Capture' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-robots-capture.php';
        }
        if ( ! class_exists( 'TamRank_Physical_Robots' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/class-tamrank-physical-robots.php';
        }

        if ( ! class_exists( 'TAMRANK_Schema_Settings' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/schema/class-schema-settings.php';
        }

        $this->source = new TamRank_Settings_Source( $this->plugin );
    }

    /* ---------------------------------------------------------------------
     * Reading / preview
     * ------------------------------------------------------------------ */

    /**
     * The robots.txt body TamRank would import, with provenance.
     *
     * Primary source is the live loopback capture; the option reading is the fallback
     * and is also the primary source when the capture cannot be representative
     * (non-public site, Rank Math with an unfinished setup - both measured).
     *
     * @return array {
     *     @type string $content    Body to import ('' when there is nothing).
     *     @type string $origin     'physical_file' | 'loopback' | 'options'
     *     @type string $fail_reason Why the capture was not used, '' when it was.
     *     @type array  $notes      Machine-readable note keys.
     *     @type string $search_appearance AIOSEO search-appearance block, for labelling.
     * }
     */
    public function read_robots() {
        $from_options = $this->source->read_robots_from_options();
        $notes        = isset( $from_options['notes'] ) ? (array) $from_options['notes'] : array();

        // A physical file beats everything: it is literally what the web server hands
        // out, and it is also what the loopback capture would return.
        $physical = TamRank_Physical_Robots::read();
        if ( '' !== trim( $physical ) ) {
            $notes[] = 'physical_file_detected';
            return array(
                'content'           => trim( $physical ),
                'origin'            => 'physical_file',
                'fail_reason'       => '',
                'notes'             => $notes,
                'search_appearance' => isset( $from_options['search_appearance'] ) ? $from_options['search_appearance'] : '',
            );
        }

        if ( TamRank_Robots_Capture::is_representative( $this->plugin ) ) {
            $capture = TamRank_Robots_Capture::fetch();
            if ( $capture['ok'] ) {
                return array(
                    'content'           => trim( $capture['body'] ),
                    'origin'            => 'loopback',
                    'fail_reason'       => '',
                    'notes'             => $notes,
                    'search_appearance' => isset( $from_options['search_appearance'] ) ? $from_options['search_appearance'] : '',
                );
            }
            $notes[]     = 'capture_failed';
            $fail_reason = $capture['message'];
        } else {
            $notes[]     = get_option( 'blog_public' ) ? 'capture_not_representative_rankmath' : 'capture_not_representative_nonpublic';
            $fail_reason = '';
        }

        return array(
            'content'           => trim( (string) $from_options['content'] ),
            'origin'            => 'options',
            'fail_reason'       => $fail_reason,
            'notes'             => $notes,
            'search_appearance' => isset( $from_options['search_appearance'] ) ? $from_options['search_appearance'] : '',
        );
    }

    /**
     * The exact value plugin activation seeds into tam_rank_robots_txt.
     *
     * Recomputed with the same expression as the activation routine, so "the user never
     * touched this" can be recognised instead of guessed.
     *
     * @return string
     */
    public static function seeded_robots_default() {
        return "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nSitemap: " . home_url( '/sitemap.xml' );
    }

    /**
     * Whether the stored robots.txt is safe to overwrite without asking.
     *
     * Safe means: empty, or byte-equal to the seeded default after normalising line
     * endings and trimming. Anything else is something the user typed.
     *
     * @return bool
     */
    public static function stored_robots_is_untouched() {
        $stored = (string) get_option( 'tam_rank_robots_txt', '' );
        $stored = trim( str_replace( array( "\r\n", "\r" ), "\n", $stored ) );

        if ( '' === $stored ) {
            return true;
        }

        return $stored === trim( self::seeded_robots_default() );
    }

    /**
     * Everything the wizard needs to show before writing anything.
     *
     * @return array
     */
    public function preview() {
        $robots  = $this->read_robots();
        $sitemap = $this->source->read_sitemap_config();
        $target  = $this->build_robots_target( $robots['content'], (bool) $sitemap['enabled'] );

        return array(
            'robots'           => array(
                'origin'            => $robots['origin'],
                'fail_reason'       => $robots['fail_reason'],
                'notes'             => array_values( array_unique( $robots['notes'] ) ),
                'source_content'    => $robots['content'],
                'target_content'    => $target['content'],
                'sitemap_rewritten' => $target['rewritten'],
                'sitemap_removed'   => $target['removed'],
                'search_appearance' => $robots['search_appearance'],
                'current_content'   => (string) get_option( 'tam_rank_robots_txt', '' ),
                'is_untouched'      => self::stored_robots_is_untouched(),
                'physical_file'     => TamRank_Physical_Robots::find(),
            ),
            'sitemap'          => array(
                'enabled'    => (bool) $sitemap['enabled'],
                'post_types' => $sitemap['post_types'],
                'taxonomies' => $sitemap['taxonomies'],
                'excluded'   => $this->count_excluded( $sitemap ),
                'notes'      => array_values( array_unique( (array) $sitemap['notes'] ) ),
            ),
        );
    }

    /**
     * How many types the source excludes from its sitemap - the number the wizard card
     * shows, so the count means something concrete.
     *
     * @param array $sitemap Source sitemap config.
     * @return int
     */
    private function count_excluded( array $sitemap ) {
        $excluded = 0;
        foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
            foreach ( (array) $sitemap[ $group ] as $value ) {
                if ( ! $value ) {
                    $excluded++;
                }
            }
        }

        return $excluded;
    }

    /**
     * Counts for the two wizard cards.
     *
     * Deliberately reads options only, never the loopback capture: this runs on every
     * scan and a card count is not worth an HTTP request with a ten second timeout. The
     * capture happens once, at migration time.
     *
     * @return array { @type int robots_txt, @type int sitemap_config }
     */
    public function category_counts() {
        $from_options = $this->source->read_robots_from_options();
        $has_robots   = '' !== trim( (string) $from_options['content'] ) || TamRank_Physical_Robots::exists();

        $sitemap = $this->source->read_sitemap_config();
        $changes = $this->count_excluded( $sitemap ) + ( $sitemap['enabled'] ? 0 : 1 );

        $counts = array(
            self::CATEGORY_ROBOTS   => $has_robots ? 1 : 0,
            self::CATEGORY_SITEMAP  => $changes,
            self::CATEGORY_IDENTITY => $this->count_identity_fields(),
            // One field. Counted when the source has one, even if TamRank
            // already has its own: the run then reports it as kept, the same
            // way the identity card counts.
            self::CATEGORY_HOME     => '' !== $this->source->read_home_title()['title'] ? 1 : 0,
            // One per base the source strips and TamRank can strip here too.
            self::CATEGORY_URL_BASES => count( $this->url_bases_to_import() ),
            // One per search setting that would change in TamRank or that
            // TamRank keeps because it has its own; a site whose settings
            // already match counts nothing.
            self::CATEGORY_SEO       => $this->count_seo_settings(),
        );

        return TamRank_Settings_P8::category_counts( $counts, $this->plugin );
    }

    /**
     * How many identity fields the source really carries.
     *
     * Counts fields, not the single import: the card says what was found in the
     * old plugin, the same way the sitemap card counts exclusions. The batch API
     * reports one item for the whole category, which is the documented
     * scanner-versus-batch unit difference, not a bug.
     *
     * The person case is left out of the count, so the card never offers an
     * organisation-only field on a site that presents itself as a person. A
     * field that TamRank already has filled in is still counted: it was found
     * in the old plugin, and the run reports it as kept.
     *
     * @return int
     */
    private function count_identity_fields() {
        $identity = $this->source->read_site_identity();
        $count    = 0;

        if ( 'person' !== $identity['entity'] ) {
            if ( '' !== $identity['name'] ) {
                $count++;
            }
            if ( '' !== $identity['logo'] ) {
                $count++;
            }
        }

        $count += count( $identity['profiles'] );

        if ( '' !== $identity['social_image'] ) {
            $count++;
        }

        foreach ( array( 'email', 'telephone', 'website_name', 'website_alt' ) as $field ) {
            if ( '' !== $identity[ $field ] ) {
                $count++;
            }
        }
        if ( ! empty( $identity['address'] ) ) {
            $count++;
        }

        return $count;
    }

    /* ---------------------------------------------------------------------
     * Writing
     * ------------------------------------------------------------------ */

    /**
     * Run the settings part of a migration.
     *
     * @param array $categories       Selected category keys.
     * @param array $options          Wizard options; 'robots_conflict' => 'keep'|'replace'.
     * @return array { @type int $imported, @type int $changed, @type array $errors, @type array $notes }
     */
    public function run( array $categories, array $options = array() ) {
        $wants_robots   = in_array( self::CATEGORY_ROBOTS, $categories, true );
        $wants_sitemap  = in_array( self::CATEGORY_SITEMAP, $categories, true );
        $wants_identity = in_array( self::CATEGORY_IDENTITY, $categories, true );
        $wants_home     = in_array( self::CATEGORY_HOME, $categories, true );
        $wants_bases    = in_array( self::CATEGORY_URL_BASES, $categories, true );
        $wants_seo      = in_array( self::CATEGORY_SEO, $categories, true );

        if ( ! $wants_robots && ! $wants_sitemap && ! $wants_identity && ! $wants_home && ! $wants_bases && ! $wants_seo ) {
            return array( 'imported' => 0, 'changed' => 0, 'errors' => array(), 'notes' => array() );
        }

        $report   = array(
            'plugin'     => $this->plugin,
            'created_at' => current_time( 'mysql' ),
            'robots'     => array(),
            'sitemap'    => array(),
            'identity'   => array(),
            'home'       => array(),
            'url_bases'  => array(),
            'seo'        => array(),
        );
        $imported = 0;
        $changed  = 0;
        $errors   = array();

        $source_sitemap = $this->source->read_sitemap_config();

        // 'changed' is counted here and then dropped from the fragment: it is a
        // fact about this run, for this response, and the stored report keeps
        // exactly the shape it had - changing a persisted structure that nothing
        // reads is a silent schema break for no gain.
        $tally = function ( array $result ) use ( &$imported, &$changed ) {
            if ( ! empty( $result['written'] ) ) {
                $imported++;
            }
            if ( ! empty( $result['changed'] ) ) {
                $changed++;
            }
            unset( $result['changed'] );
            return $result;
        };

        if ( $wants_robots ) {
            $result = $this->write_robots( $options, (bool) $source_sitemap['enabled'] );
            if ( ! empty( $result['error'] ) ) {
                $errors[] = $result['error'];
            }
            $report['robots'] = $tally( $result );
        }

        if ( $wants_sitemap ) {
            $report['sitemap'] = $tally( $this->write_sitemap_config( $source_sitemap ) );
        }

        if ( $wants_identity ) {
            $report['identity'] = $tally( $this->write_site_identity() );
        }

        if ( $wants_home ) {
            $report['home'] = $tally( $this->write_home_title() );
        }

        if ( $wants_bases ) {
            $report['url_bases'] = $tally( $this->write_url_bases() );
        }

        if ( $wants_seo ) {
            $report['seo'] = $tally( $this->write_seo_settings() );
        }

        update_option( self::REPORT_OPTION, $report, false );

        return array(
            'imported' => $imported,
            'changed'  => $changed,
            'errors'   => $errors,
            'notes'    => self::report_lines( $report ),
            // The URL guard kept the URL structure out: the list for the done screen.
            'url_guard' => isset( $report['url_bases']['guard'] ) ? $report['url_bases']['guard'] : null,
        );
    }

    /**
     * Turn a report into plain-language lines for the wizard summary.
     *
     * Says what was taken over, what was skipped and why, what was replaced, what could
     * not be mapped, which rules came from AIOSEO's Search Appearance, and whether the
     * sitemap was switched off on the source.
     *
     * @param array $report Report as stored by run().
     * @return string[]
     */
    public static function report_lines( array $report ) {
        $lines = array();

        if ( ! empty( $report['robots'] ) ) {
            $robots = $report['robots'];
            $notes  = isset( $robots['notes'] ) ? (array) $robots['notes'] : array();

            if ( ! empty( $robots['written'] ) ) {
                $lines[] = tamrank__( 'report_robots_written', 'robots.txt imported.' );
            } elseif ( 'kept_user_value' === ( $robots['skipped_reason'] ?? '' ) ) {
                $lines[] = tamrank__( 'report_robots_kept', 'robots.txt skipped: your own version was kept.' );
            } elseif ( 'nothing_to_import' === ( $robots['skipped_reason'] ?? '' ) ) {
                $lines[] = tamrank__( 'report_robots_nothing', 'robots.txt skipped: there was nothing to import.' );
            }

            if ( ! empty( $robots['written'] ) && 'options' === ( $robots['origin'] ?? '' ) ) {
                if ( in_array( 'capture_not_representative_nonpublic', $notes, true ) ) {
                    $lines[] = tamrank__( 'robots_origin_nonpublic', 'Your site is set to discourage search engines, which makes the live robots.txt unrepresentative. This version comes from your old plugin\'s settings.' );
                } elseif ( in_array( 'capture_not_representative_rankmath', $notes, true ) ) {
                    $lines[] = tamrank__( 'robots_origin_rankmath', 'Rank Math has not finished its setup, so it is not serving its own robots.txt yet. This version comes straight from its settings.' );
                } else {
                    $lines[] = sprintf(
                        tamrank__( 'robots_origin_options', 'We could not fetch the live robots.txt (%s), so this version is reconstructed from your old plugin\'s settings. Check it before you import.' ),
                        (string) ( $robots['fail_reason'] ?? '' )
                    );
                }
            }

            if ( ! empty( $robots['written'] ) && ! empty( $robots['sitemap_rewritten'] ) ) {
                $lines[] = tamrank__( 'robots_sitemap_rewritten', 'The Sitemap: line now points at TamRank\'s sitemap. A Sitemap: line pointing at another website is left alone.' );
            }

            if ( in_array( 'aioseo_search_appearance_rules', $notes, true ) ) {
                $lines[] = tamrank__( 'robots_search_appearance', 'These rules come from All in One SEO\'s Search Appearance / crawl cleanup, not from its robots.txt editor:' );
            }

            if ( ! empty( $robots['physical_file'] ) ) {
                $lines[] = sprintf(
                    tamrank__( 'robots_physical_file', 'There is a robots.txt file in your site root (%s). As long as that file is there it beats anything you set in TamRank, so changes here have no effect. We import its contents, but we do not delete the file - remove it yourself over FTP or through your hosting panel if you want TamRank to manage your robots.txt.' ),
                    (string) $robots['physical_file']
                );
            }
        }

        if ( ! empty( $report['sitemap']['written'] ) ) {
            $sitemap = $report['sitemap'];
            $lines[] = sprintf(
                tamrank__( 'report_sitemap_written', 'Sitemap settings imported for %d content types.' ),
                (int) $sitemap['types_written']
            );
            if ( ! empty( $sitemap['excluded'] ) ) {
                $lines[] = sprintf(
                    tamrank__( 'report_sitemap_excluded', 'Kept out of the sitemap: %s' ),
                    implode( ', ', (array) $sitemap['excluded'] )
                );
            }
            if ( empty( $sitemap['sitemap_enabled'] ) ) {
                $lines[] = tamrank__( 'report_sitemap_disabled', 'Your sitemap was switched off in your old plugin, so it is switched off in TamRank too.' );
            }
            // Images are in by default on both sides; only "off" is news.
            if ( isset( $sitemap['include_images'] ) && false === $sitemap['include_images'] ) {
                $lines[] = tamrank__( 'report_sitemap_images_off', 'Images stay out of the sitemap, as in your old plugin.' );
            }
            if ( ! empty( $sitemap['unmappable'] ) ) {
                // Only reported when the old plugin really had it in its
                // sitemap (TamRank_Settings_Source decides), so a source on
                // its defaults does not get a gap it never had.
                $labels = array(
                    'attachment' => tamrank__( 'unmappable_attachment', 'attachments in the sitemap (your old plugin listed them; TamRank always keeps them out)' ),
                    'author'     => tamrank__( 'unmappable_author', 'the author sitemap (your old plugin listed your author pages; TamRank has no author sitemap)' ),
                    'date'       => tamrank__( 'unmappable_date', 'the date archive (TamRank has no date sitemap)' ),
                );
                $named  = array();
                foreach ( (array) $sitemap['unmappable'] as $key ) {
                    if ( isset( $labels[ $key ] ) ) {
                        $named[] = $labels[ $key ];
                    }
                }
                if ( $named ) {
                    $lines[] = sprintf(
                        tamrank__( 'report_sitemap_unmappable', 'Not taken over, because TamRank has no setting for it: %s' ),
                        implode( '; ', $named )
                    );
                }
            }
            $lines = TamRank_Settings_P8::sitemap_report_lines( $lines, $sitemap );
        }

        if ( ! empty( $report['identity'] ) ) {
            $lines = array_merge( $lines, self::identity_report_lines( (array) $report['identity'] ) );
        }

        if ( ! empty( $report['home'] ) ) {
            if ( ! empty( $report['home']['written'] ) ) {
                $lines[] = tamrank__( 'report_home_title_written', 'Homepage title taken over.' );
            } elseif ( 'kept_user_value' === ( $report['home']['skipped_reason'] ?? '' ) ) {
                $lines[] = tamrank__( 'report_home_title_kept', 'Homepage title skipped: your own TamRank title was kept.' );
            } else {
                $lines[] = tamrank__( 'report_home_title_nothing', 'Homepage title skipped: there was nothing to take over.' );
            }
        }

        if ( ! empty( $report['url_bases']['written'] ) ) {
            $named = self::url_base_names( (array) $report['url_bases']['keys'] );
            if ( $named ) {
                $lines[] = sprintf(
                    tamrank__( 'report_url_bases_written', 'URL structure taken over: %s removed from your URLs, as in your old plugin, so every address stays the same.' ),
                    $named
                );
            }
            foreach ( (array) ( $report['url_bases']['shared'] ?? array() ) as $item ) {
                $lines[] = $item;
            }
        }
        if ( 'url_guard' === ( $report['url_bases']['skipped_reason'] ?? '' ) && ! empty( $report['url_bases']['guard'] ) ) {
            $guard   = (array) $report['url_bases']['guard'];
            $lines[] = sprintf(
                /* translators: %s: number of addresses */
                tamrank__( 'url_guard_held_lead', 'We did not take over your URL structure. It would change %s existing addresses, and that can cost you your positions in Google. Nothing was changed: your site still works exactly as before.' ),
                number_format_i18n( (int) $guard['changed'] )
            );
            $lines[] = sprintf(
                /* translators: %s: name of the old SEO plugin */
                tamrank__( 'url_guard_held_source_off_named', 'Leave %s switched on until this is solved: switching it off changes these addresses after all.' ),
                (string) ( $guard['source_name'] ?? '' )
            );
        }
        if ( ! empty( $report['url_bases']['held'] ) ) {
            $lines[] = self::held_url_bases_line();
        }
        if ( in_array( 'product', (array) ( $report['url_bases']['unsupported'] ?? array() ), true ) ) {
            $lines[] = tamrank__( 'report_url_bases_unsupported', 'Rank Math removes the product base, but your permalink settings leave no base to remove (the product base is only %product_cat%). TamRank leaves these URLs as WooCommerce makes them.' );
        }

        if ( ! empty( $report['seo'] ) ) {
            $lines = array_merge( $lines, self::seo_report_lines( (array) $report['seo'] ) );
        }

        return $lines;
    }

    /**
     * The URL parts behind these switches, for a sentence: "/category/, /product/".
     *
     * @param string[] $keys Keys of TamRank_Url_Bases::get_defaults().
     * @return string Empty when none is known.
     */
    public static function url_base_names( array $keys ) {
        $base   = function ( $key, $fallback ) {
            $slug = class_exists( 'TamRank_Url_Bases' ) ? TamRank_Url_Bases::base( $key ) : '';
            return '/' . ( '' !== $slug ? $slug : $fallback ) . '/';
        };
        $labels = array(
            'category'            => $base( 'category', 'category' ),
            'product_cat'         => $base( 'product_cat', 'product-category' ),
            'product'             => $base( 'product', 'product' ),
            'product_cat_parents' => tamrank__( 'report_url_bases_parents', 'the parent categories of product categories' ),
        );
        $named  = array();
        foreach ( $keys as $key ) {
            if ( isset( $labels[ $key ] ) ) {
                $named[] = $labels[ $key ];
            }
        }
        return implode( ', ', $named );
    }

    /**
     * Plain-language lines for the site identity import.
     *
     * Split out of report_lines() because this category has four outcomes that
     * can occur together: something written, something deliberately kept,
     * the person case skipped, and a source value that turned out to be an
     * install default.
     *
     * @param array $identity Report fragment as stored by write_site_identity().
     * @return string[]
     */
    private static function identity_report_lines( array $identity ) {
        $lines  = array();
        $labels = array(
            'name'         => tamrank__( 'identity_field_name', 'the organization name' ),
            'logo'         => tamrank__( 'identity_field_logo', 'the logo' ),
            'profiles'     => tamrank__( 'identity_field_profiles', 'the social profiles' ),
            'social_image' => tamrank__( 'identity_field_social_image', 'the fallback share image' ),
            'email'        => tamrank__( 'identity_field_email', 'the email address' ),
            'telephone'    => tamrank__( 'identity_field_telephone', 'the phone number' ),
            'address'      => tamrank__( 'identity_field_address', 'the address' ),
            'website_name' => tamrank__( 'identity_field_website_name', 'the website name' ),
            'website_alt'  => tamrank__( 'identity_field_website_alt', 'the other website name' ),
            'brand_taxonomy' => tamrank__( 'identity_field_brand_taxonomy', 'the brand source' ),
        );

        $named = function ( $keys ) use ( $labels ) {
            $out = array();
            foreach ( (array) $keys as $key ) {
                if ( isset( $labels[ $key ] ) ) {
                    $out[] = $labels[ $key ];
                }
            }
            return $out;
        };

        $written = $named( isset( $identity['fields'] ) ? $identity['fields'] : array() );
        if ( $written ) {
            $lines[] = sprintf(
                tamrank__( 'report_identity_written', 'Brand details taken over: %s. You will find them under Schema, in the global settings.' ),
                implode( ', ', $written )
            );
        }

        $kept = $named( isset( $identity['kept'] ) ? $identity['kept'] : array() );
        if ( $kept ) {
            $lines[] = sprintf(
                tamrank__( 'report_identity_kept', 'Left as it was, because TamRank already had something there: %s.' ),
                implode( ', ', $kept )
            );
        }

        if ( ! empty( $identity['brand_gone'] ) ) {
            $lines[] = sprintf(
                tamrank__( 'report_identity_brand_gone', 'Your old plugin took the brand from %s, which no longer exists here. Pick another source under Schema, in the Webshop listing card.' ),
                $identity['brand_gone']
            );
        }

        if ( ! empty( $identity['person_skipped'] ) ) {
            $lines[] = tamrank__( 'report_identity_person', 'Your old plugin says this site stands for a person. TamRank only knows an organization, so the name and the picture behind it were not taken over; your social profiles and fallback image were. You can fill in the rest yourself under Schema.' );
        }

        if ( in_array( 'rankmath_name_is_install_default', (array) ( isset( $identity['notes'] ) ? $identity['notes'] : array() ), true ) ) {
            $lines[] = tamrank__( 'report_identity_rm_default_name', 'Rank Math still held the site name it fills in by itself on install, so there was no brand name of your own to take over.' );
        }

        if ( empty( $written ) && empty( $kept ) && empty( $identity['person_skipped'] ) ) {
            $lines[] = tamrank__( 'report_identity_nothing', 'Brand details skipped: there was nothing to take over.' );
        }

        return $lines;
    }

    /**
     * Import the robots.txt body.
     *
     * @param array $options        Wizard options.
     * @param bool  $source_enabled Source sitemap master switch.
     * @return array Report fragment.
     */
    private function write_robots( array $options, $source_enabled ) {
        $robots = $this->read_robots();
        $target = $this->build_robots_target( $robots['content'], $source_enabled );

        $report = array(
            'origin'            => $robots['origin'],
            'fail_reason'       => $robots['fail_reason'],
            'notes'             => array_values( array_unique( $robots['notes'] ) ),
            'sitemap_rewritten' => $target['rewritten'],
            'sitemap_removed'   => $target['removed'],
            'physical_file'     => TamRank_Physical_Robots::find(),
            'written'           => false,
            'skipped_reason'    => '',
        );

        if ( '' === trim( $target['content'] ) ) {
            $report['skipped_reason'] = 'nothing_to_import';
            return $report;
        }

        $choice = isset( $options['robots_conflict'] ) ? (string) $options['robots_conflict'] : '';

        if ( ! self::stored_robots_is_untouched() && 'replace' !== $choice ) {
            // The user edited this field themselves. Keeping it is the default and is
            // counted as skipped-with-a-reason, exactly like an existing redirect:
            // existing TamRank data is never overwritten.
            $report['skipped_reason'] = 'kept_user_value';
            return $report;
        }

        // update_option() answers "was this different from what was stored?", and
        // that is the only honest answer to "did anything move on this run?" -
        // 'written' stays what it was (the run did write), 'changed' is what the
        // wizard's result card is allowed to call a move.
        $changed = tam_rank_write_option_raw( 'tam_rank_robots_txt', $target['content'] );

        $report['written'] = true;
        $report['changed'] = (bool) $changed;

        return $report;
    }

    /**
     * Turn a captured robots.txt into the body TamRank should store.
     *
     * Sitemap: directives pointing at this host are replaced by exactly one line for our
     * own sitemap - otherwise the imported file keeps advertising /sitemap_index.xml,
     * which 404s the moment the old plugin is switched off. Directives pointing at an
     * external host (a news sitemap from another tool) are left alone.
     *
     * With the sitemap switched off on the source, the own directive is removed and not
     * replaced.
     *
     * @param string $content        Captured/reconstructed body.
     * @param bool   $sitemap_enabled Whether the sitemap is on after migration.
     * @return array { @type string $content, @type bool $rewritten, @type bool $removed }
     */
    private function build_robots_target( $content, $sitemap_enabled ) {
        $content = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $content ) );
        if ( '' === $content ) {
            return array( 'content' => '', 'rewritten' => false, 'removed' => false );
        }

        $own_host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        $lines     = explode( "\n", $content );
        $kept      = array();
        $found_own = false;

        foreach ( $lines as $line ) {
            if ( preg_match( '/^\s*sitemap\s*:\s*(\S+)/i', $line, $m ) ) {
                $host = strtolower( (string) wp_parse_url( $m[1], PHP_URL_HOST ) );
                if ( '' === $host || $host === $own_host ) {
                    $found_own = true;
                    continue; // Dropped here; re-added once below when the sitemap is on.
                }
            }
            $kept[] = $line;
        }

        $body = rtrim( implode( "\n", $kept ) );

        if ( $sitemap_enabled ) {
            $body .= "\n\nSitemap: " . home_url( '/sitemap.xml' );
        }

        // Removing a directive from the middle of a block can leave a double blank
        // line behind; collapse runs of blank lines to a single one.
        $body = preg_replace( "/\n{3,}/", "\n\n", $body );

        return array(
            'content'   => trim( $body ),
            'rewritten' => $found_own && $sitemap_enabled,
            'removed'   => $found_own && ! $sitemap_enabled,
        );
    }

    /**
     * Import the sitemap configuration.
     *
     * Writes an explicit boolean for EVERY public post type and taxonomy, including the
     * ones that stay on. That is the whole point: TamRank's default is "missing = on",
     * and a deliberately excluded tag archive would otherwise quietly come back. The
     * default itself is left exactly as it is - flipping it would empty the sitemap on
     * every install that never saved this tab.
     *
     * Read-merge-write: every other key already in the option is kept. The flat
     * activation keys are not all dead (posts_priority/pages_priority are read), and
     * dropping keys is a behaviour change this migration has no business making. The
     * write goes through tam_rank_write_option_raw() because the register_setting
     * sanitizer would drop those keys and reshape the rest.
     *
     * @param array $source_config Source sitemap config.
     * @return array Report fragment.
     */
    private function write_sitemap_config( array $source_config ) {
        $current = get_option( 'tam_rank_sitemap_settings', array() );
        $current = is_array( $current ) ? $current : array();

        $existing_ct = isset( $current['content_types'] ) && is_array( $current['content_types'] )
            ? $current['content_types']
            : array();

        $post_types = array();
        foreach ( TamRank_Settings_Source::public_post_types() as $slug ) {
            $post_types[ $slug ] = array_key_exists( $slug, (array) $source_config['post_types'] )
                ? (bool) $source_config['post_types'][ $slug ]
                : true; // Source says nothing about it: keep TamRank's own default.
        }

        $taxonomies = array();
        foreach ( TamRank_Settings_Source::public_taxonomies() as $slug ) {
            $taxonomies[ $slug ] = array_key_exists( $slug, (array) $source_config['taxonomies'] )
                ? (bool) $source_config['taxonomies'][ $slug ]
                : true;
        }

        // Keep explicit values for types that are stored but not registered right now.
        foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
            if ( empty( $existing_ct[ $group ] ) || ! is_array( $existing_ct[ $group ] ) ) {
                continue;
            }
            foreach ( $existing_ct[ $group ] as $slug => $value ) {
                if ( 'post_types' === $group && ! array_key_exists( $slug, $post_types ) ) {
                    $post_types[ $slug ] = (bool) $value;
                } elseif ( 'taxonomies' === $group && ! array_key_exists( $slug, $taxonomies ) ) {
                    $taxonomies[ $slug ] = (bool) $value;
                }
            }
        }

        $new = $current;
        $new['sitemap_enabled'] = (bool) $source_config['enabled'];
        // #7: the source's own images switch, only when it has one.
        $images = array_key_exists( 'include_images', $source_config ) ? $source_config['include_images'] : null;
        if ( null !== $images ) {
            $new['include_images'] = (bool) $images;
        }
        $new['content_types']   = array(
            'post_types' => $post_types,
            'taxonomies' => $taxonomies,
        );

        // A dead key that must never be read again; drop it while we are here.
        unset( $new['auto_generate'] );

        // Unconditional write: this option is rewritten on every run, with the same
        // values on a re-run. 'changed' is what separates the two.
        $changed = tam_rank_write_option_raw( 'tam_rank_sitemap_settings', $new );

        // Without this the router keeps serving the cached pre-migration sitemap until
        // the transient expires, so an excluded tag archive would still show up.
        tam_rank_flush_sitemap_transients();

        $excluded = array();
        foreach ( $post_types as $slug => $on ) {
            if ( ! $on ) {
                $excluded[] = $slug;
            }
        }
        foreach ( $taxonomies as $slug => $on ) {
            if ( ! $on ) {
                $excluded[] = $slug;
            }
        }

        $report = array(
            'written'         => true,
            'changed'         => (bool) $changed,
            'sitemap_enabled' => (bool) $source_config['enabled'],
            'excluded'        => $excluded,
            'types_written'   => count( $post_types ) + count( $taxonomies ),
            'include_images'  => null === $images ? null : (bool) $images,
            'notes'           => array_values( array_unique( (array) $source_config['notes'] ) ),
            'unmappable'      => isset( $source_config['unmappable'] ) ? (array) $source_config['unmappable'] : array(),
        );

        return TamRank_Settings_P8::write_sitemap( $report, $source_config, $this->plugin );
    }

    /**
     * Import the site identity into the schema settings.
     *
     * Writes into the option the Schema tab already owns, so everything this
     * migration takes over stays visible and editable in the one place the user
     * would look for it. Four deliberate limits:
     *
     *  - entity_type is NEVER written. TamRank offers Organization,
     *    LocalBusiness and Custom on the Schema tab and has no Person card, so
     *    writing 'Person' would put a value in the option that the UI cannot
     *    show or edit. Writing 'Organization' would be just as wrong the other
     *    way round: it would flatten a LocalBusiness or Custom choice the user
     *    made in TamRank back to the source's opinion.
     *  - In the person case the name and the logo are skipped as well. A person
     *    name on TamRank's Organization node is a claim about the site that is
     *    simply not true, and the report says so instead of quietly doing it.
     *    The social profiles and the fallback share image do come along: those
     *    are the site's own URLs and its own image either way.
     *  - Existing TamRank data always wins, per field. Same promise as
     *    migrate_post() makes for post meta and write_robots() for robots.txt.
     *  - The write goes through tam_rank_write_option_raw(), because the
     *    register_setting sanitizer for this option rebuilds the array from a
     *    whitelist and would drop every key this migration did not touch.
     *
     * @return array Report fragment.
     */
    private function write_site_identity() {
        $identity = $this->source->read_site_identity();

        $report = array(
            'entity'         => $identity['entity'],
            'notes'          => array_values( array_unique( (array) $identity['notes'] ) ),
            'written'        => false,
            'fields'         => array(),
            'kept'           => array(),
            'person_skipped' => false,
        );

        $stored = get_option( self::IDENTITY_OPTION, array() );
        $stored = is_array( $stored ) ? $stored : array();
        $new    = $stored;

        $is_person = ( 'person' === $identity['entity'] );

        if ( $is_person ) {
            if ( '' !== $identity['name'] || '' !== $identity['logo'] ) {
                $report['person_skipped'] = true;
            }
        } else {
            if ( '' !== $identity['name'] ) {
                if ( '' === trim( (string) ( isset( $stored['organization_name'] ) ? $stored['organization_name'] : '' ) ) ) {
                    $new['organization_name'] = sanitize_text_field( $identity['name'] );
                    $report['fields'][]       = 'name';
                } else {
                    $report['kept'][] = 'name';
                }
            }

            if ( '' !== $identity['logo'] ) {
                if ( '' === trim( (string) ( isset( $stored['logo_url'] ) ? $stored['logo_url'] : '' ) ) ) {
                    $new['logo_url']    = esc_url_raw( $identity['logo'] );
                    $report['fields'][] = 'logo';
                } else {
                    $report['kept'][] = 'logo';
                }
            }
        }

        if ( ! empty( $identity['profiles'] ) ) {
            $current = isset( $stored['social_profiles'] ) && is_array( $stored['social_profiles'] )
                ? TAMRANK_Schema_Settings::filter_profiles( $stored['social_profiles'] )
                : array();

            if ( empty( $current ) ) {
                $new['social_profiles'] = TAMRANK_Schema_Settings::filter_profiles(
                    array_map( 'esc_url_raw', $identity['profiles'] )
                );
                $report['fields'][]     = 'profiles';
                $report['profile_count'] = count( $new['social_profiles'] );
            } else {
                $report['kept'][] = 'profiles';
            }
        }

        if ( '' !== $identity['social_image'] ) {
            if ( '' === trim( (string) ( isset( $stored['default_social_image'] ) ? $stored['default_social_image'] : '' ) ) ) {
                $new['default_social_image']    = esc_url_raw( $identity['social_image'] );
                $new['default_social_image_id'] = absint( $identity['social_image_id'] );
                $report['fields'][]             = 'social_image';
            } else {
                $report['kept'][] = 'social_image';
            }
        }

        // Contact details and the WebSite node's names (1.3.14, #6 and #20):
        // plain text fields, so only filled where TamRank is still empty.
        $text_fields = array(
            'email'        => array( 'email', 'sanitize_email' ),
            'telephone'    => array( 'telephone', 'sanitize_text_field' ),
            'website_name' => array( 'website_name', 'sanitize_text_field' ),
            'website_alt'  => array( 'website_alternate_name', 'sanitize_text_field' ),
        );
        foreach ( $text_fields as $field => $target ) {
            // Unlike the name and logo, contact details are the site's own
            // either way (Rank Math even defaults to "person"), so they come
            // along in the person case too.
            if ( '' === $identity[ $field ] ) {
                continue;
            }
            if ( '' === trim( (string) ( isset( $stored[ $target[0] ] ) ? $stored[ $target[0] ] : '' ) ) ) {
                $new[ $target[0] ]  = call_user_func( $target[1], $identity[ $field ] );
                $report['fields'][] = $field;
            } else {
                $report['kept'][] = $field;
            }
        }

        if ( ! empty( $identity['address'] ) ) {
            $current = isset( $stored['address'] ) && is_array( $stored['address'] ) ? $stored['address'] : array();
            $filled  = '' !== trim( (string) ( $current['street'] ?? '' ) ) || '' !== trim( (string) ( $current['city'] ?? '' ) ) || '' !== trim( (string) ( $current['postal_code'] ?? '' ) );
            if ( ! $filled ) {
                $address = array();
                foreach ( array( 'street', 'postal_code', 'city', 'country' ) as $key ) {
                    $address[ $key ] = sanitize_text_field( (string) ( $identity['address'][ $key ] ?? '' ) );
                }
                // No country in the source: keep TamRank's own.
                if ( '' === $address['country'] && isset( $current['country'] ) ) {
                    $address['country'] = sanitize_text_field( (string) $current['country'] );
                }
                $new['address']     = $address;
                $report['fields'][] = 'address';
            } else {
                $report['kept'][] = 'address';
            }
        }

        if ( '' !== $identity['brand_taxonomy'] ) {
            $merchant = isset( $stored['merchant'] ) && is_array( $stored['merchant'] ) ? $stored['merchant'] : array();
            if ( ! taxonomy_exists( $identity['brand_taxonomy'] ) ) {
                $report['brand_gone'] = $identity['brand_taxonomy'];
            } elseif ( ! empty( $merchant['brand_taxonomy'] ) ) {
                $report['kept'][] = 'brand_taxonomy';
            } else {
                $merchant['brand_taxonomy'] = $identity['brand_taxonomy'];
                $new['merchant']            = $merchant;
                $report['fields'][]         = 'brand_taxonomy';
            }
        }

        if ( empty( $report['fields'] ) ) {
            // Nothing to write. Not an error: it means the source carried
            // nothing we could use, or TamRank already had everything.
            return $report;
        }

        $changed = tam_rank_write_option_raw( self::IDENTITY_OPTION, $new );

        $report['written'] = true;
        $report['changed'] = (bool) $changed;

        return $report;
    }

    /**
     * Import the homepage title (TamRank_Settings_Source::read_home_title()).
     *
     * Never overwrites a homepage title TamRank already has. The option is in
     * TamRank_Option_Backup's category map, so the manager captured it before
     * this runs and the rollback puts it back (or deletes it).
     *
     * @return array Report fragment.
     */
    private function write_home_title() {
        $source = $this->source->read_home_title();

        $report = array(
            'written'        => false,
            'skipped_reason' => '',
            'notes'          => array_values( array_unique( (array) $source['notes'] ) ),
        );

        if ( '' === $source['title'] ) {
            $report['skipped_reason'] = 'nothing_to_import';
            return $report;
        }

        if ( '' !== trim( (string) get_option( self::HOME_OPTION, '' ) ) ) {
            $report['skipped_reason'] = 'kept_user_value';
            return $report;
        }

        $report['written'] = true;
        $report['changed'] = (bool) tam_rank_write_option_raw( self::HOME_OPTION, $source['title'] );

        return $report;
    }

    /**
     * The bases the source strips that TamRank can strip on this site.
     *
     * @return string[] Keys of TamRank_Url_Bases::get_defaults().
     */
    private function url_bases_to_import() {
        if ( ! class_exists( 'TamRank_Url_Bases' ) ) {
            return array();
        }
        $keys = array();
        $held = $this->held_url_bases();
        foreach ( $this->source->read_url_bases() as $key => $stripped ) {
            if ( $stripped && TamRank_Url_Bases::is_supported( $key ) && ! in_array( $key, $held, true ) ) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    /**
     * The bases the source strips that TamRank leaves alone on this site.
     *
     * With WPML or Polylang active, TamRank's product category links lose
     * their language directory when parent categories are removed, so
     * "remove parent categories" is not taken over there. The full fix
     * follows in a later release.
     *
     * @return string[] Keys of TamRank_Url_Bases::get_defaults().
     */
    public function held_url_bases() {
        if ( ! class_exists( 'TamRank_Url_Bases' ) || ! self::translation_plugin_active() ) {
            return array();
        }
        $bases = $this->source->read_url_bases();
        if ( empty( $bases['product_cat_parents'] ) || ! TamRank_Url_Bases::is_supported( 'product_cat_parents' ) ) {
            return array();
        }
        return array( 'product_cat_parents' );
    }

    /**
     * Whether WPML or Polylang runs on this site.
     *
     * @return bool
     */
    public static function translation_plugin_active() {
        return defined( 'ICL_SITEPRESS_VERSION' ) || class_exists( 'SitePress', false )
            || defined( 'POLYLANG_VERSION' ) || function_exists( 'pll_languages_list' );
    }

    /**
     * The sentence that says why parent categories stay, for the wizard
     * report and the settings screen.
     *
     * @return string
     */
    public static function held_url_bases_line() {
        return tamrank__( 'report_url_bases_parents_held', 'Parent categories stay in product category URLs because a translation plugin (WPML or Polylang) is active.' );
    }

    /**
     * The bases the source strips that are still off in TamRank. A site that
     * ran the wizard before TamRank could take these over (or before the
     * source stripped them) gets them from the settings screen.
     *
     * @return string[]
     */
    public function pending_url_bases() {
        if ( ! class_exists( 'TamRank_Url_Bases' ) ) {
            return array();
        }
        $settings = TamRank_Url_Bases::get_settings();
        $keys     = array();
        foreach ( $this->url_bases_to_import() as $key ) {
            if ( empty( $settings[ $key ] ) ) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    /**
     * Take the URL structure over outside the wizard: the same write, with
     * the option captured first like a migration does, so the rollback
     * puts these switches back as well. Leaves the wizard report alone.
     *
     * @return string[] The switches that were turned on.
     */
    public function adopt_url_bases() {
        $keys = $this->pending_url_bases();
        if ( ! $keys ) {
            return array();
        }
        if ( ! class_exists( 'TamRank_Option_Backup' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-option-backup.php';
        }
        TamRank_Option_Backup::capture( array( TamRank_Url_Bases::OPTION ) );
        $this->write_url_bases();
        return $keys;
    }

    /**
     * Does the source take anything out of its URLs? If not, a takeover
     * leaves every address alone and there is nothing to measure.
     *
     * @return bool
     */
    public function url_bases_in_use() {
        return (bool) array_filter( $this->source->read_url_bases() );
    }

    /**
     * @return array<string,bool> read_url_bases() of the source.
     */
    public function source_url_bases() {
        return $this->source->read_url_bases();
    }

    /**
     * The switches as they would be after this takeover.
     *
     * @return array<string,bool>
     */
    public function url_bases_target() {
        $settings = TamRank_Url_Bases::get_settings();
        foreach ( $this->url_bases_to_import() as $key ) {
            $settings[ $key ] = true;
        }
        // Shared addresses go to whoever had them in Rank Math, so no indexed
        // URL starts showing something else.
        if ( 'rankmath' === $this->plugin ) {
            $settings['rank_math_order'] = true;
        }
        return $settings;
    }

    /**
     * Switch on the URL bases the source plugin stripped, so every category
     * and product keeps the address it had. Only switches on, never off: a
     * switch the user already turned on stays on.
     *
     * The option is in TamRank_Option_Backup's category map, so the manager
     * captured it before this runs and the rollback restores it (or deletes
     * it, which puts every switch back off). TamRank_Url_Bases flushes the
     * rewrite rules on both writes.
     *
     * @return array Report fragment.
     */
    private function write_url_bases() {
        $keys   = $this->url_bases_to_import();
        $report = array( 'written' => false, 'keys' => $keys, 'skipped_reason' => '', 'unsupported' => array(), 'held' => $this->held_url_bases() );
        // Switched on in the source but impossible here (a product base that
        // is only %product_cat%, no WooCommerce): said, not silently dropped.
        foreach ( $this->source->read_url_bases() as $key => $stripped ) {
            if ( $stripped && ! in_array( $key, $keys, true ) && 'product_cat_parents' !== $key ) {
                $report['unsupported'][] = $key;
            }
        }

        // Measured before this batch (TamRank_Url_Guard): an address that would
        // change keeps the whole structure out, so nothing moves.
        $verdict = null;
        if ( class_exists( 'TamRank_Url_Guard' ) ) {
            $verdict = TamRank_Url_Guard::verdict( $this->url_bases_target(), $this->plugin );
            TamRank_Url_Guard::clear();
        }
        if ( $verdict && $verdict['changed'] > 0 ) {
            $names                    = array( 'rankmath' => 'Rank Math', 'yoast' => 'Yoast SEO', 'aioseo' => 'All in One SEO' );
            $report['keys']           = array();
            $report['guard']          = $verdict;
            $report['guard']['source_name'] = isset( $names[ $this->plugin ] ) ? $names[ $this->plugin ] : $this->plugin;
            $report['skipped_reason'] = 'url_guard';
            return $report;
        }

        if ( ! $keys ) {
            $report['skipped_reason'] = 'nothing_to_import';
            return $report;
        }

        $settings = $this->url_bases_target();

        $report['written'] = true;
        $report['changed'] = (bool) tam_rank_write_option_raw( TamRank_Url_Bases::OPTION, $settings );
        // The rules are built at the end of the request; what they will hold
        // is computed now so the report can name every shared address.
        $report['shared'] = array();
        foreach ( TamRank_Url_Bases::collision_items( TamRank_Url_Bases::preview() ) as $item ) {
            $report['shared'][] = $item['text'] . ( '' !== $item['edit'] ? ' ' . sprintf( tamrank__( 'url_bases_edit_at', '(edit: %s)' ), $item['edit'] ) : '' );
        }

        return $report;
    }

    /* ---------------------------------------------------------------------
     * Search settings (1.3.14 P6)
     * ------------------------------------------------------------------ */

    /**
     * What taking over the search settings would do, without writing.
     *
     * One decision function for the card count and the run, so the two can
     * never disagree. Two rules, the same as the other categories:
     *
     *  - A boolean from the source wins, both ways, because it is what the
     *    site really did. Only the date archive is the exception: TamRank
     *    noindexes it by default, and a source that was simply left on its
     *    own default (AIOSEO indexes them) does not undo that.
     *  - A text field (RSS text, verification code, homepage description,
     *    separator, alt template) is only filled where TamRank is still
     *    empty; otherwise it is kept and the report says so.
     *
     * A value that already matches what TamRank does is left out of both
     * lists, so a site whose settings agree gets no report noise.
     *
     * @return array {
     *     @type array    $writes  option name => new value.
     *     @type string[] $taken   Item keys, see seo_item_labels().
     *     @type array    $details Item key => detail text for the label.
     *     @type string[] $kept    Item keys TamRank keeps its own value for.
     *     @type string[] $skipped Deliberately-not keys (source had them set).
     *     @type string[] $rss_unmapped, $alt_unmapped
     *     @type bool     $date_default_kept
     *     @type string   $attachments 'parent' when the source sent attachment pages to the post.
     * }
     */
    public function plan_seo_settings() {
        $seo = $this->source->read_seo_settings();

        $plan = array(
            'writes'            => array(),
            'taken'             => array(),
            'details'           => array(),
            'kept'              => array(),
            'skipped'           => array_values( array_unique( (array) $seo['skipped'] ) ),
            'rss_unmapped'      => array(),
            'alt_unmapped'      => array_values( array_unique( (array) $seo['alt_unmapped'] ) ),
            'date_default_kept' => false,
            'attachments'       => '',
        );

        $general = get_option( 'tam_rank_general_settings', array() );
        $general = is_array( $general ) ? $general : array();
        $new_gen = $general;

        // Archive switches (#4, #5, #17, #19).
        $archive_items = array(
            'noindex_author_archives'    => 'author',
            'noindex_date_archives'      => 'date',
            'noindex_empty_taxonomies'   => 'empty_tax',
            'noindex_password_protected' => 'password',
        );
        $defaults = function_exists( 'tam_rank_archive_noindex_defaults' ) ? tam_rank_archive_noindex_defaults() : array();
        foreach ( $archive_items as $key => $item ) {
            if ( empty( $seo['archives'][ $key ] ) ) {
                continue;
            }
            $flag    = $seo['archives'][ $key ];
            $current = array_key_exists( $key, $general ) ? (bool) $general[ $key ] : ! empty( $defaults[ $key ] );
            // The empty-taxonomies switch also has a scope
            // (tam_rank_empty_taxonomies_scope()): AIOSEO 5.0.4+ noindexes
            // empty categories only ('category'), Rank Math every empty term
            // (''). When the source switches it on, its scope wins too.
            $want_scope = null;
            $cur_scope  = '';
            if ( 'noindex_empty_taxonomies' === $key && $flag['value'] ) {
                $want_scope = isset( $seo['empty_tax_scope'] ) ? (string) $seo['empty_tax_scope'] : '';
                $cur_scope  = function_exists( 'tam_rank_empty_taxonomies_scope' ) ? tam_rank_empty_taxonomies_scope() : '';
            }
            if ( $flag['value'] === $current && ( null === $want_scope || $want_scope === $cur_scope ) ) {
                continue;
            }
            if ( 'noindex_date_archives' === $key && $flag['is_default'] ) {
                $plan['date_default_kept'] = true;
                continue;
            }
            if ( null !== $want_scope ) {
                if ( $want_scope !== $cur_scope ) {
                    // '' widens a category-only rule back to every taxonomy.
                    $plan['writes']['tam_rank_empty_tax_scope'] = $want_scope;
                }
                if ( 'category' === $want_scope ) {
                    $item = 'empty_cat';
                }
            }
            $new_gen[ $key ]          = $flag['value'];
            $plan['taken'][]          = $item;
            $plan['details'][ $item ] = $flag['value'] ? 'noindex' : 'index';
        }

        // Noindex per content type (#16), into the Content Types rows. A row
        // that does not exist yet gets the other flags at their defaults
        // (on), the same as the settings sanitizer: a row with only
        // 'noindex' in it would read as "audit off".
        $row_defaults = array(
            'post_types' => array( 'audit' => true ),
            'taxonomies' => array( 'seo_fields' => true, 'audit' => true ),
        );
        $on  = array();
        $off = array();
        foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
            foreach ( (array) $seo['noindex'][ $group ] as $slug => $noindex ) {
                $row     = isset( $general['content_types'][ $group ][ $slug ] ) && is_array( $general['content_types'][ $group ][ $slug ] )
                    ? $general['content_types'][ $group ][ $slug ]
                    : null;
                $current = is_array( $row ) && ! empty( $row['noindex'] );
                if ( (bool) $noindex === $current ) {
                    continue;
                }
                $row = is_array( $row ) ? $row : $row_defaults[ $group ];
                $row['noindex'] = (bool) $noindex;
                $new_gen['content_types'][ $group ][ $slug ] = $row;
                if ( $noindex ) {
                    $on[] = $slug;
                } else {
                    $off[] = $slug;
                }
            }
        }
        if ( $on ) {
            $plan['taken'][]                  = 'noindex_types';
            $plan['details']['noindex_types'] = implode( ', ', $on );
        }
        if ( $off ) {
            $plan['taken'][]                = 'index_types';
            $plan['details']['index_types'] = implode( ', ', $off );
        }

        // IndexNow (#10).
        if ( null !== $seo['indexnow'] && (bool) $seo['indexnow'] !== ! empty( $general['enable_indexnow'] ) ) {
            $new_gen['enable_indexnow']  = (bool) $seo['indexnow'];
            $plan['taken'][]             = 'indexnow';
            $plan['details']['indexnow'] = $seo['indexnow'] ? 'on' : 'off';
        }

        if ( $new_gen !== $general ) {
            $plan['writes']['tam_rank_general_settings'] = $new_gen;
        }

        // RSS text (#3).
        if ( '' !== $seo['rss']['before'] || '' !== $seo['rss']['after'] ) {
            $rss = get_option( 'tam_rank_rss_settings', array() );
            $rss = is_array( $rss ) ? $rss : array();
            $own = ! empty( $rss['enabled'] ) || '' !== trim( (string) ( $rss['before'] ?? '' ) ) || '' !== trim( (string) ( $rss['after'] ?? '' ) );
            if ( $own ) {
                $plan['kept'][] = 'rss';
            } else {
                // Same cleaning as the settings form (sanitize_rss_settings()).
                $plan['writes']['tam_rank_rss_settings'] = array(
                    'enabled' => true,
                    'before'  => wp_kses_post( trim( $seo['rss']['before'] ) ),
                    'after'   => wp_kses_post( trim( $seo['rss']['after'] ) ),
                );
                $plan['taken'][]      = 'rss';
                $plan['rss_unmapped'] = array_values( array_unique( (array) $seo['rss']['unmapped'] ) );
            }
        }

        // Verification codes (#12), per engine.
        if ( ! empty( $seo['verification'] ) && class_exists( 'TamRank_Source_Compat' ) ) {
            $stored  = get_option( TamRank_Source_Compat::VERIFICATION_OPTION, array() );
            $stored  = is_array( $stored ) ? $stored : array();
            $merged  = $stored;
            $added   = array();
            $kept    = false;
            foreach ( $seo['verification'] as $engine => $raw ) {
                $code = TamRank_Source_Compat::sanitize_code( $raw );
                if ( '' === $code || ! array_key_exists( $engine, TamRank_Source_Compat::verification_engines() ) ) {
                    continue;
                }
                $have = isset( $stored[ $engine ] ) ? TamRank_Source_Compat::sanitize_code( $stored[ $engine ] ) : '';
                if ( '' === $have ) {
                    $merged[ $engine ] = $code;
                    $added[]           = $engine;
                } elseif ( $have !== $code ) {
                    $kept = true;
                }
            }
            if ( $added ) {
                $plan['writes'][ TamRank_Source_Compat::VERIFICATION_OPTION ] = TamRank_Source_Compat::sanitize_verification( $merged );
                $plan['taken'][]                 = 'verification';
                $plan['details']['verification'] = implode( ', ', array_map( array( __CLASS__, 'engine_name' ), $added ) );
            }
            if ( $kept ) {
                $plan['kept'][] = 'verification';
            }
        }

        // Homepage description (#14).
        if ( '' !== $seo['home_description'] ) {
            $have = trim( (string) get_option( 'tam_rank_home_description', '' ) );
            if ( '' === $have ) {
                $plan['writes']['tam_rank_home_description'] = $seo['home_description'];
                $plan['taken'][] = 'home_description';
            } elseif ( $have !== $seo['home_description'] ) {
                $plan['kept'][] = 'home_description';
            }
        }

        // Title separator (#15): only while TamRank has none stored. Missing
        // means "|", the separator TamRank always used.
        $separator = $this->source->read_separator();
        if ( '' !== $separator ) {
            $have = get_option( 'tam_rank_title_separator', null );
            if ( null === $have ) {
                $plan['writes']['tam_rank_title_separator'] = $separator;
                $plan['taken'][]              = 'separator';
                $plan['details']['separator'] = $separator;
            } elseif ( function_exists( 'tam_rank_get_title_separator' ) && tam_rank_get_title_separator() !== $separator ) {
                $plan['kept'][] = 'separator';
            }
        }

        // Alt text template for new uploads (#9).
        if ( '' !== $seo['alt_template'] ) {
            $alt = get_option( 'tam_rank_alt_template_settings', array() );
            $alt = is_array( $alt ) ? $alt : array();
            if ( ! empty( $alt['enabled'] ) ) {
                $plan['kept'][] = 'alt_template';
            } elseif ( class_exists( 'TamRank_Alt_Templates' ) ) {
                $alt['enabled']      = true;
                $alt['alt_template'] = $seo['alt_template'];
                $plan['writes']['tam_rank_alt_template_settings'] = TamRank_Alt_Templates::sanitize_settings( $alt );
                $plan['taken'][] = 'alt_template';
            }
        }

        // Site name behind page titles (#11).
        if ( null !== $seo['append_sitename'] && (bool) $seo['append_sitename'] !== (bool) get_option( 'tam_rank_append_sitename', true ) ) {
            // 1/0, not true/false: update_option() refuses to add an option
            // whose new value is false (it equals its "missing" default).
            $plan['writes']['tam_rank_append_sitename'] = $seo['append_sitename'] ? 1 : 0;
            $plan['taken'][]             = 'sitename';
            $plan['details']['sitename'] = $seo['append_sitename'] ? 'on' : 'off';
        }

        // Attachment pages (#13): WordPress' own switch (6.4+). Off sends an
        // attachment URL to the file; Rank Math and AIOSEO can send it to the
        // post instead, which WordPress cannot, so the report says so.
        $pages_on = '0' !== (string) get_option( 'wp_attachment_pages_enabled', '1' );
        if ( '' !== $seo['attachments'] && $pages_on ) {
            $plan['writes']['wp_attachment_pages_enabled'] = '0';
            $plan['taken'][]   = 'attachments';
            $plan['attachments'] = $seo['attachments'];
        } elseif ( '' === $seo['attachments'] && ! $pages_on && in_array( $this->plugin, array( 'yoast', 'rankmath', 'aioseo' ), true ) ) {
            $plan['writes']['wp_attachment_pages_enabled'] = '1';
            $plan['taken'][] = 'attachments_on';
        }

        return TamRank_Settings_P8::plan_seo( $plan, $seo, $this->plugin );
    }

    /**
     * Card count for the search settings.
     *
     * @return int
     */
    private function count_seo_settings() {
        $plan = $this->plan_seo_settings();

        return count( $plan['taken'] ) + count( $plan['kept'] );
    }

    /**
     * Take the search settings over.
     *
     * Every option written here is in TamRank_Option_Backup's seo_settings
     * category, so the manager captured it before and the rollback restores
     * it (or deletes it). The writes go through tam_rank_write_option_raw(),
     * because the register_setting sanitizers rebuild their arrays from what
     * a form posts; the values were cleaned with those same sanitizers in
     * plan_seo_settings(). update_option hooks still fire, so switching
     * IndexNow on mints its key exactly as the settings form does.
     *
     * @return array Report fragment.
     */
    private function write_seo_settings() {
        $plan   = $this->plan_seo_settings();
        $report = array(
            'written'           => false,
            'taken'             => $plan['taken'],
            'details'           => $plan['details'],
            'kept'              => $plan['kept'],
            'skipped'           => $plan['skipped'],
            'rss_unmapped'      => $plan['rss_unmapped'],
            'alt_unmapped'      => $plan['alt_unmapped'],
            'date_default_kept' => $plan['date_default_kept'],
            'attachments'       => $plan['attachments'],
            'plugin'            => $this->plugin,
        );

        if ( empty( $plan['writes'] ) ) {
            return $report;
        }

        $changed = false;
        foreach ( $plan['writes'] as $option => $value ) {
            if ( tam_rank_write_option_raw( $option, $value ) ) {
                $changed = true;
            }
        }

        $report['written'] = true;
        $report['changed'] = $changed;

        return $report;
    }

    /**
     * Display name of a verification engine.
     *
     * @param string $engine
     * @return string
     */
    public static function engine_name( $engine ) {
        $names = array(
            'google'    => 'Google',
            'bing'      => 'Bing',
            'yandex'    => 'Yandex',
            'baidu'     => 'Baidu',
            'pinterest' => 'Pinterest',
            'ahrefs'    => 'Ahrefs',
            'norton'    => 'Norton',
        );

        return isset( $names[ $engine ] ) ? $names[ $engine ] : (string) $engine;
    }

    /**
     * Plain-language lines for the search settings.
     *
     * @param array $seo Report fragment as stored by write_seo_settings().
     * @return string[]
     */
    private static function seo_report_lines( array $seo ) {
        $lines   = array();
        $details = isset( $seo['details'] ) ? (array) $seo['details'] : array();
        $value   = function ( $key ) use ( $details ) {
            $raw = isset( $details[ $key ] ) ? (string) $details[ $key ] : '';
            if ( 'on' === $raw ) {
                return tamrank__( 'seo_value_on', 'on' );
            }
            if ( 'off' === $raw ) {
                return tamrank__( 'seo_value_off', 'off' );
            }
            return $raw;
        };

        $item = function ( $key ) use ( $value, $details ) {
            switch ( $key ) {
                case 'author':
                    return sprintf( tamrank__( 'seo_item_author', 'author archives: %s' ), $value( $key ) );
                case 'date':
                    return sprintf( tamrank__( 'seo_item_date', 'date archives: %s' ), $value( $key ) );
                case 'empty_tax':
                    return sprintf( tamrank__( 'seo_item_empty_tax', 'empty categories and tags: %s' ), $value( $key ) );
                case 'empty_cat':
                    return sprintf( tamrank__( 'seo_item_empty_cat', 'empty categories: %s' ), $value( $key ) );
                case 'password':
                    return sprintf( tamrank__( 'seo_item_password', 'password-protected pages: %s' ), $value( $key ) );
                case 'noindex_types':
                    return sprintf( tamrank__( 'seo_item_noindex_types', 'noindex for %s' ), $value( $key ) );
                case 'index_types':
                    return sprintf( tamrank__( 'seo_item_index_types', 'indexable again: %s' ), $value( $key ) );
                case 'indexnow':
                    return sprintf( tamrank__( 'seo_item_indexnow', 'IndexNow: %s' ), $value( $key ) );
                case 'rss':
                    return tamrank__( 'seo_item_rss', 'the RSS feed text' );
                case 'verification':
                    return '' !== $value( $key )
                        ? sprintf( tamrank__( 'seo_item_verification', 'verification codes (%s)' ), $value( $key ) )
                        : tamrank__( 'seo_item_verification_kept', 'verification codes' );
                case 'home_description':
                    return tamrank__( 'seo_item_home_description', 'the homepage description' );
                case 'separator':
                    return '' !== $value( $key )
                        ? sprintf( tamrank__( 'seo_item_separator', 'the title separator (%s)' ), $value( $key ) )
                        : tamrank__( 'seo_item_separator_kept', 'the title separator' );
                case 'alt_template':
                    return tamrank__( 'seo_item_alt_template', 'the alt text template for new images' );
                case 'sitename':
                    return sprintf( tamrank__( 'seo_item_sitename', 'the site name behind page titles: %s' ), $value( $key ) );
                case 'attachments':
                    return tamrank__( 'seo_item_attachments', 'attachment pages now redirect to the file' );
                case 'attachments_on':
                    return tamrank__( 'seo_item_attachments_on', 'attachment pages switched back on' );
            }
            return TamRank_Settings_P8::seo_item_label( '', $key, $details );
        };

        $taken = array_filter( array_map( $item, (array) ( $seo['taken'] ?? array() ) ) );
        if ( $taken ) {
            $lines[] = sprintf(
                tamrank__( 'report_seo_written', 'Search settings taken over: %s.' ),
                implode( ', ', $taken )
            );
        }

        // Kept items name the setting only, without the source's value.
        $kept_item = function ( $key ) use ( $item ) {
            switch ( $key ) {
                case 'verification':
                    return tamrank__( 'seo_item_verification_kept', 'verification codes' );
                case 'separator':
                    return tamrank__( 'seo_item_separator_kept', 'the title separator' );
            }
            return $item( $key );
        };
        $kept = array_filter( array_map( $kept_item, (array) ( $seo['kept'] ?? array() ) ) );
        if ( $kept ) {
            $lines[] = sprintf(
                tamrank__( 'report_identity_kept', 'Left as it was, because TamRank already had something there: %s.' ),
                implode( ', ', $kept )
            );
        }

        if ( ! empty( $seo['date_default_kept'] ) ) {
            $lines[] = tamrank__( 'report_seo_date_kept', 'Your old plugin lets date archives into Google, as it does out of the box. TamRank keeps them on noindex, because they only repeat your posts. You can change this under Technical SEO.' );
        }

        if ( 'parent' === ( $seo['attachments'] ?? '' ) ) {
            $lines[] = tamrank__( 'report_seo_attachments_parent', 'Your old plugin sent attachment pages to the post they belong to. WordPress sends them to the file itself, so that is what happens now.' );
        }

        if ( ! empty( $seo['rss_unmapped'] ) ) {
            $lines[] = sprintf(
                tamrank__( 'report_seo_rss_unmapped', 'RSS text taken over without %s: TamRank has no equivalent for that.' ),
                implode( ', ', (array) $seo['rss_unmapped'] )
            );
        }

        if ( ! empty( $seo['alt_unmapped'] ) ) {
            $lines[] = sprintf(
                tamrank__( 'report_seo_alt_unmapped', 'Alt text template not taken over: it uses %s, which TamRank does not have.' ),
                implode( ', ', (array) $seo['alt_unmapped'] )
            );
        }

        $skip_labels = array(
            'llms_txt'            => tamrank__( 'seo_skip_llms_txt', 'llms.txt (TamRank does not make one)' ),
            'monitor_404'         => tamrank__( 'seo_skip_monitor_404', 'the 404 monitor settings (TamRank has no setting for these)' ),
            'author_base'         => tamrank__( 'seo_skip_author_base', 'a custom author base (TamRank keeps /author/, so old author addresses need a redirect)' ),
            'schema_types'        => tamrank__( 'seo_skip_schema_types', 'schema types per content type (TamRank picks the type per page)' ),
            'og_disabled'         => tamrank__( 'seo_skip_og_disabled', 'Open Graph switched off (TamRank always adds Open Graph tags)' ),
            'global_noindex'      => tamrank__( 'seo_skip_global_noindex', 'noindex for the whole site (TamRank never takes the whole site out of Google; use Settings > Reading for that)' ),
            'custom_verification' => tamrank__( 'seo_skip_custom_verification', 'other verification tags (only the codes TamRank knows were taken over)' ),
            'local_details'       => tamrank__( 'seo_skip_local_details', 'price range, coordinates and contact page from Local SEO (TamRank has no fields for these)' ),
        );
        $skip_labels = TamRank_Settings_P8::skip_labels( $skip_labels );
        $skipped     = array();
        foreach ( (array) ( $seo['skipped'] ?? array() ) as $key ) {
            if ( isset( $skip_labels[ $key ] ) ) {
                $skipped[] = $skip_labels[ $key ];
            }
        }
        if ( $skipped ) {
            $lines[] = sprintf(
                tamrank__( 'report_seo_skipped', 'Deliberately not taken over: %s.' ),
                implode( '; ', $skipped )
            );
        }

        $lines = TamRank_Settings_P8::seo_report_lines( $lines, $seo );

        if ( ! $taken && ! $kept && ! $skipped && empty( $seo['date_default_kept'] ) && empty( $seo['alt_unmapped'] ) ) {
            $lines[] = tamrank__( 'report_seo_nothing', 'Search settings skipped: they already match TamRank.' );
        }

        return $lines;
    }

    /**
     * The report of the last settings migration, for the wizard summary.
     *
     * @return array
     */
    public static function get_report() {
        $report = get_option( self::REPORT_OPTION, array() );

        return is_array( $report ) ? $report : array();
    }

}
