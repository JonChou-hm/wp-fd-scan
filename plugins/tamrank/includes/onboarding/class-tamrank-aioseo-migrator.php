<?php
/**
 * TamRank AIOSEO Migrator
 *
 * Reads All in One SEO (v4) post data from the {$wpdb->prefix}aioseo_posts
 * table and maps it to TamRank post meta. Unlike Yoast/Rank Math, AIOSEO
 * stores nothing in wp_postmeta, so this migrator implements its own
 * get_post_ids() / count_category() against the custom table. The
 * migration manager detects that capability via method_exists() and
 * delegates — the postmeta-based migrators are untouched.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TamRank_AIOSEO_Migrator {

    /** @var bool|null Cached table-existence check (cached per instance) */
    private $table_exists = null;

    /** @var bool|null Cached schema-column check (column added in AIOSEO 4.2.5) */
    private $schema_column = null;

    /** @var array|null Cached column list of the posts table */
    private $post_columns = null;

    /** @var string|null Cached resolved title separator */
    private $separator = null;

    /**
     * AIOSEO smart-tag ids that map onto a TamRank runtime variable.
     * TamRank resolves only %title% %sitename% %excerpt% %date%
     * %category% %tag% (tamrank_replace_dynamic_variables, helpers.php).
     */
    private $tag_map = array(
        'post_title'        => '%title%',
        'site_title'        => '%sitename%',
        'blog_title'        => '%sitename%',
        'post_excerpt'      => '%excerpt%',
        'post_excerpt_only' => '%excerpt%',
        'post_date'         => '%date%',
        'category'          => '%category%',
        'taxonomy_title'    => '%category%',
    );

    /**
     * Complete AIOSEO 4.9.10 smart-tag registry (app/Common/Utils/Tags.php).
     * Registered tags that are not in $tag_map are stripped so raw '#…'
     * tokens never leak into indexed frontend titles. Tokens NOT in this
     * registry (e.g. a real hashtag '#SEO') are left untouched — mirroring
     * AIOSEO's own behaviour of only resolving registered tags.
     * custom_field and tax_name take a '-suffix' and are stripped up front.
     */
    private $known_tags = array(
        'alt_tag', 'archive_date', 'archive_title', 'attachment_caption',
        'attachment_description', 'author_bio', 'author_first_name',
        'author_last_name', 'author_link', 'author_link_alt', 'author_name',
        'author_url', 'blog_link', 'blog_title', 'categories', 'category',
        'category_link', 'category_link_alt', 'current_date', 'current_day',
        'current_month', 'current_year', 'description', 'event_end_date',
        'event_start_date', 'featured_image', 'featured_image_url',
        'page_number', 'parent_title', 'permalink', 'post_content',
        'post_date', 'post_date_w3c', 'post_day', 'post_excerpt',
        'post_excerpt_only', 'post_link', 'post_link_alt',
        'post_modified_date', 'post_modified_date_w3c', 'post_month',
        'post_title', 'post_year', 'search_term', 'separator_sa',
        'site_description', 'site_link', 'site_link_alt', 'site_title',
        'tagline', 'tax_parent_name', 'taxonomy_description',
        'taxonomy_title',
    );

    /**
     * AIOSEO graph name → TamRank primary schema type. Conservative:
     * anything not listed here (Person, Movie, Dataset, ProductReview,
     * Car, site-level graphs, …) is skipped entirely — TamRank's own
     * auto-detection takes over later. 'Article' is not listed: the
     * detector's SCHEMA_TYPES whitelist has no 'Article'
     * (class-detection-result.php:29), so article_type() decides it per
     * post type and AIOSEO subtype.
     */
    private $schema_map = array(
        'WebPage'             => 'WebPage',
        'BlogPosting'         => 'BlogPosting',
        'NewsArticle'         => 'NewsArticle',
        'Product'             => 'Product',
        'Recipe'              => 'Recipe',
        'Course'              => 'Course',
        'Service'             => 'Service',
        'Event'               => 'Event',
        'JobPosting'          => 'JobPosting',
        'LocalBusiness'       => 'LocalBusiness',
        'SoftwareApplication' => 'SoftwareApplication',
    );

    /** AIOSEO graphs that become TamRank extras (never primary). */
    private $schema_extras_map = array(
        'FAQPage' => 'FAQPage',
    );

    /* ------------------------------------------------------------------
     * Table / option helpers
     * ----------------------------------------------------------------*/

    /**
     * Whether the aioseo_posts table exists. Cached per request; every
     * public entry point checks this first so non-AIOSEO sites never
     * run a query against a missing table (keeps $wpdb->last_error and
     * debug.log clean on every detect call).
     */
    public function table_exists() {
        if ( $this->table_exists !== null ) {
            return $this->table_exists;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'aioseo_posts';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- existence check for a third-party table during admin-context migration; caching not applicable
        $this->table_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );

        return $this->table_exists;
    }

    /**
     * Whether the `schema` column exists. It was only added in AIOSEO 4.2.5
     * (Aug 2022): a leftover table from an install deactivated before that
     * permanently lacks the column, and an unconditional predicate would
     * break EVERY count with an unknown-column error — silently hiding
     * AIOSEO as a source and polluting $wpdb->last_error on each detect.
     */
    private function schema_column_exists() {
        if ( $this->schema_column === null ) {
            $this->schema_column = $this->post_column( 'schema' );
        }

        return $this->schema_column;
    }

    /**
     * Whether the posts table carries a given column.
     *
     * Same reasoning as schema_column_exists(), for every column that did not
     * exist from the start: focus_keyword and additional_keywords only arrived
     * in AIOSEO 5.0, and a leftover table from an older install has to keep
     * counting instead of failing on an unknown column. One SHOW COLUMNS per
     * request, cached.
     *
     * @param string $column
     * @return bool
     */
    private function post_column( $column ) {
        if ( $this->post_columns === null ) {
            $this->post_columns = array();

            if ( $this->table_exists() ) {
                global $wpdb;
                // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- column introspection on a third-party table; only the table identifier is interpolated; admin-context migration, caching not applicable
                $columns            = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}aioseo_posts" );
                // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
                $this->post_columns = array_map( 'strval', (array) $columns );
            }
        }

        return in_array( $column, $this->post_columns, true );
    }

    /**
     * Resolve AIOSEO's title separator (smart tag #separator_sa).
     * Stored HTML-encoded in the aioseo_options JSON at
     * searchAppearance.global.separator (e.g. '&#45;'). Fallback '-'.
     */
    private function get_separator() {
        if ( $this->separator !== null ) {
            return $this->separator;
        }

        $this->separator = '-';

        $raw = get_option( 'aioseo_options' );
        if ( is_string( $raw ) && $raw !== '' ) {
            $options = json_decode( $raw );
            if ( isset( $options->searchAppearance->global->separator )
                && is_string( $options->searchAppearance->global->separator ) ) {
                $decoded = trim( html_entity_decode( $options->searchAppearance->global->separator, ENT_QUOTES ) );
                if ( $decoded !== '' ) {
                    $this->separator = $decoded;
                }
            }
        }

        return $this->separator;
    }

    /* ------------------------------------------------------------------
     * Category predicates — single source of truth
     * ----------------------------------------------------------------*/

    /**
     * SQL predicate for one migration category, against alias `ap`.
     *
     * This is THE single source of truth: count_category() (wizard card
     * counts) and get_post_ids() (batch selection) both consume it, so
     * the card count always equals the batch candidate set.
     *
     * Notes per category:
     * - focus_keywords: the '"focus":{"keyphrase":"' anchor matches only
     *   the focus keyphrase, never the additional[] entries (those lack
     *   the '"focus":{' prefix) and never escaped quotes inside values
     *   (JSON escapes '"' as '\"'). The NOT LIKE guard excludes the
     *   seeded-but-empty focus ('"keyphrase":""'). The 5.x focus_keyword
     *   and additional_keywords columns and the keyphrases additional[] list
     *   count too: they feed the same card (see keyword_predicate()).
     * - robots: a per-post override only exists when robots_default = 0;
     *   stale flags under robots_default = 1 are ignored by AIOSEO's own
     *   runtime and MUST NOT be counted or imported. Besides noindex and
     *   nofollow this covers the advanced directives (robots_predicate()).
     * - social: the Twitter fields count when twitter_use_og = 0; they are
     *   the fallback for empty OG fields (twitter_predicate()).
     * - social image: only og_image_type = 'custom_image' carries a
     *   user-chosen URL (og_image_custom_url); og_image_url is a stale
     *   cache, other og_image_type values resolve dynamically.
     * - schema: '"graphs":[{' requires a real (ex-Pro) graph entry; the
     *   Lite default blob contains '"graphs":[]' and can never match.
     *   The leading quote keeps blockGraphs/customGraphs from matching.
     *
     * @param string $category
     * @return array|null { @type string $where, @type array $params } or null for unknown categories.
     */
    public function get_category_predicate( $category ) {
        global $wpdb;

        switch ( $category ) {
            case 'meta_titles':
                return array( 'where' => "( ap.title IS NOT NULL AND ap.title <> '' )", 'params' => array() );
            case 'meta_descriptions':
                return array( 'where' => "( ap.description IS NOT NULL AND ap.description <> '' )", 'params' => array() );
            case 'focus_keywords':
                return $this->keyword_predicate( 'ap', $this->post_has() );
            case 'robots':
                $robots = $this->robots_predicate( 'ap', $this->post_has() );
                return $robots ? array( 'where' => $robots, 'params' => array() ) : null;
            case 'canonical':
                return array( 'where' => "( ap.canonical_url IS NOT NULL AND ap.canonical_url <> '' )", 'params' => array() );
            case 'social':
                $twitter = $this->twitter_predicate( 'ap', $this->post_has() );
                return array(
                    'where'  => "( ( ap.og_title IS NOT NULL AND ap.og_title <> '' )
                        OR ( ap.og_description IS NOT NULL AND ap.og_description <> '' )
                        OR ( ap.og_image_type = 'custom_image' AND ap.og_image_custom_url IS NOT NULL AND ap.og_image_custom_url <> '' )"
                        . ( $twitter ? ' OR ' . $twitter : '' ) . ' )',
                    'params' => array(),
                );
            case 'schema':
                // Pre-4.2.5 leftover tables have no `schema` column — the
                // category simply doesn't exist for them (counts to 0).
                if ( ! $this->schema_column_exists() ) {
                    return null;
                }
                return array(
                    'where'  => '( ap.`schema` LIKE %s )',
                    'params' => array( '%' . $wpdb->esc_like( '"graphs":[{' ) . '%' ),
                );
        }

        return null;
    }

    /**
     * Column check for the posts table, as a callable the shared predicate
     * builders below take (the terms table passes its own).
     *
     * @return Closure
     */
    private function post_has() {
        return function ( $column ) {
            return $this->post_column( $column );
        };
    }

    /**
     * Column check for the terms table.
     *
     * @return Closure
     */
    private function term_has() {
        return function ( $column ) {
            return $this->term_column( $column );
        };
    }

    /**
     * "Has a focus or additional keyword", shared by posts and terms.
     *
     * Four sources, mirroring how AIOSEO itself reads them
     * (Post::getKeywordColumnsWithLegacyFallback): the legacy keyphrases JSON
     * (focus and additional[]) and, since 5.0, the focus_keyword and
     * additional_keywords columns. '"additional":[{' only matches a non-empty
     * list; the seeded default is '"additional":[]'.
     *
     * @param string   $alias Table alias.
     * @param callable $has   Column check.
     * @return array|null { @type string $where, @type array $params }
     */
    private function keyword_predicate( $alias, $has ) {
        global $wpdb;

        $where  = array();
        $params = array();

        if ( $has( 'keyphrases' ) ) {
            $where[]  = "( {$alias}.keyphrases LIKE %s AND {$alias}.keyphrases NOT LIKE %s )";
            $params[] = '%' . $wpdb->esc_like( '"focus":{"keyphrase":"' ) . '%';
            $params[] = '%' . $wpdb->esc_like( '"focus":{"keyphrase":""' ) . '%';
            $where[]  = "( {$alias}.keyphrases LIKE %s )";
            $params[] = '%' . $wpdb->esc_like( '"additional":[{' ) . '%';
        }
        if ( $has( 'focus_keyword' ) ) {
            $where[] = "( {$alias}.focus_keyword IS NOT NULL AND {$alias}.focus_keyword <> '' )";
        }
        if ( $has( 'additional_keywords' ) ) {
            $where[]  = "( {$alias}.additional_keywords LIKE %s )";
            $params[] = '%' . $wpdb->esc_like( '"word":"' ) . '%';
        }

        if ( empty( $where ) ) {
            return null;
        }

        return array(
            'where'  => '( ' . implode( ' OR ', $where ) . ' )',
            'params' => $params,
        );
    }

    /**
     * "Has a robots override TamRank can store", shared by posts and terms.
     *
     * Only under robots_default = 0, like noindex/nofollow always were. The
     * advanced directives follow AIOSEO's own output rules (Meta/Robots.php
     * metaValues()): max-snippet is dropped under nosnippet, max-image-preview
     * under noimageindex. The "no limit" values (-1, and 'large', which is
     * also the column default and what WordPress core sends anyway) restrict
     * nothing, so they neither count nor migrate. noodp has no TamRank field.
     * Must stay in step with robots_directives_from_row().
     *
     * @param string   $alias Table alias.
     * @param callable $has   Column check.
     * @return string|null
     */
    private function robots_predicate( $alias, $has ) {
        if ( ! $has( 'robots_default' ) ) {
            return null;
        }

        $flags = array();
        foreach ( array( 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex', 'notranslate' ) as $flag ) {
            if ( $has( 'robots_' . $flag ) ) {
                $flags[] = "{$alias}.robots_{$flag} = 1";
            }
        }
        if ( $has( 'robots_max_snippet' ) ) {
            $flags[] = $has( 'robots_nosnippet' )
                ? "( {$alias}.robots_max_snippet >= 0 AND {$alias}.robots_nosnippet = 0 )"
                : "( {$alias}.robots_max_snippet >= 0 )";
        }
        if ( $has( 'robots_max_videopreview' ) ) {
            $flags[] = "( {$alias}.robots_max_videopreview >= 0 )";
        }
        if ( $has( 'robots_max_imagepreview' ) ) {
            $flags[] = $has( 'robots_noimageindex' )
                ? "( {$alias}.robots_max_imagepreview IN ('none', 'standard') AND {$alias}.robots_noimageindex = 0 )"
                : "( {$alias}.robots_max_imagepreview IN ('none', 'standard') )";
        }

        if ( empty( $flags ) ) {
            return null;
        }

        return "( {$alias}.robots_default = 0 AND ( " . implode( ' OR ', $flags ) . ' ) )';
    }

    /**
     * "Has Twitter fields to fall back on", shared by posts and terms.
     *
     * TamRank has one social set. With twitter_use_og = 0 AIOSEO shows its own
     * Twitter title/description/custom image, so those fill the TamRank social
     * fields wherever the OG counterpart is empty (twitter_fallback()). A row
     * whose OG side is filled is already selected by the OG predicate, so the
     * OR needs no "OG is empty" guard to describe the same set.
     *
     * @param string   $alias Table alias.
     * @param callable $has   Column check.
     * @return string|null
     */
    private function twitter_predicate( $alias, $has ) {
        if ( ! $has( 'twitter_use_og' ) ) {
            return null;
        }

        $fields = array();
        foreach ( array( 'twitter_title', 'twitter_description' ) as $column ) {
            if ( $has( $column ) ) {
                $fields[] = "( {$alias}.{$column} IS NOT NULL AND {$alias}.{$column} <> '' )";
            }
        }
        if ( $has( 'twitter_image_type' ) && $has( 'twitter_image_custom_url' ) ) {
            $fields[] = "( {$alias}.twitter_image_type = 'custom_image' AND {$alias}.twitter_image_custom_url IS NOT NULL AND {$alias}.twitter_image_custom_url <> '' )";
        }

        if ( empty( $fields ) ) {
            return null;
        }

        return "( {$alias}.twitter_use_og = 0 AND ( " . implode( ' OR ', $fields ) . ' ) )';
    }

    /* ------------------------------------------------------------------
     * Selection / counting (consumed by manager + scanner)
     * ----------------------------------------------------------------*/

    /**
     * Post IDs that have importable data for the selected categories.
     *
     * Contract (the manager's pagination + done-check depend on it):
     * ascending post_id, at most $limit rows, offset-based, and the same
     * post_status whitelist as the postmeta path (manager:178). The
     * wp_posts JOIN is mandatory: aioseo_posts has no post_status column
     * and holds rows for trashed posts and attachments ('inherit').
     * DISTINCT is mandatory: post_id is not unique in aioseo_posts.
     */
    public function get_post_ids( $categories, $offset, $limit ) {
        if ( ! $this->table_exists() ) {
            return array();
        }

        global $wpdb;

        $where  = array();
        $params = array();
        foreach ( $categories as $category ) {
            $pred = $this->get_category_predicate( $category );
            if ( $pred ) {
                $where[] = $pred['where'];
                $params  = array_merge( $params, $pred['params'] );
            }
        }

        if ( empty( $where ) ) {
            return array();
        }

        $params[] = $offset;
        $params[] = $limit;

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only table identifiers and predicate fragments built in get_category_predicate() are interpolated; all user values use prepare() placeholders; read-only migration query on a third-party table in admin context, caching not applicable
        return $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT ap.post_id
             FROM {$wpdb->prefix}aioseo_posts ap
             INNER JOIN {$wpdb->posts} p ON ap.post_id = p.ID
             WHERE p.post_status IN ('publish', 'draft', 'pending', 'future', 'private')
             AND ( " . implode( ' OR ', $where ) . " )
             ORDER BY ap.post_id ASC
             LIMIT %d, %d",
            ...$params
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * Count for one wizard category card. Same predicate + JOIN + status
     * whitelist as get_post_ids(), so card count == batch candidate set.
     * prepare() is only called when the predicate carries placeholders
     * (a zero-placeholder prepare() triggers _doing_it_wrong).
     */
    public function count_category( $category ) {
        if ( ! $this->table_exists() ) {
            return 0;
        }

        $pred = $this->get_category_predicate( $category );
        if ( ! $pred ) {
            return 0;
        }

        global $wpdb;

        $sql = "SELECT COUNT(DISTINCT ap.post_id)
             FROM {$wpdb->prefix}aioseo_posts ap
             INNER JOIN {$wpdb->posts} p ON ap.post_id = p.ID
             WHERE p.post_status IN ('publish', 'draft', 'pending', 'future', 'private')
             AND {$pred['where']}";

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only table identifiers and predicate fragments built in get_category_predicate() are interpolated; read-only admin-context count, caching not applicable
        if ( ! empty( $pred['params'] ) ) {
            return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$pred['params'] ) );
        }
        return (int) $wpdb->get_var( $sql );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * Number of posts with ANY importable data — the detection card's
     * data_count. Union of every category predicate, so the number shown
     * on the detect step equals what the wizard can actually reach.
     */
    public function get_data_count() {
        if ( ! $this->table_exists() ) {
            return 0;
        }

        global $wpdb;

        $categories = array( 'meta_titles', 'meta_descriptions', 'focus_keywords', 'robots', 'canonical', 'social', 'schema' );
        $where      = array();
        $params     = array();
        foreach ( $categories as $category ) {
            $pred = $this->get_category_predicate( $category );
            if ( $pred ) {
                $where[] = $pred['where'];
                $params  = array_merge( $params, $pred['params'] );
            }
        }

        $sql = "SELECT COUNT(DISTINCT ap.post_id)
             FROM {$wpdb->prefix}aioseo_posts ap
             INNER JOIN {$wpdb->posts} p ON ap.post_id = p.ID
             WHERE p.post_status IN ('publish', 'draft', 'pending', 'future', 'private')
             AND ( " . implode( ' OR ', $where ) . " )";

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only table identifiers and predicate fragments built in get_category_predicate() are interpolated; read-only admin-context count, caching not applicable
        return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$params ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /* ------------------------------------------------------------------
     * Migrator contract (informal) — parity with Yoast/RM migrators
     * ----------------------------------------------------------------*/

    /**
     * Postmeta source keys — AIOSEO has none. Documented stubs so any
     * generic caller of the informal migrator contract stays non-fatal;
     * unreachable in practice behind the method_exists(get_post_ids) seam.
     */
    public function get_source_keys( $category ) {
        return array();
    }

    public function get_all_source_keys( $categories ) {
        return array();
    }

    /**
     * Migrate one post. Mirrors the Yoast/RM write contract exactly:
     * never overwrite existing TamRank data, back up originals into
     * _tamrank_migration_backup (merge; earlier backup wins) so the
     * unchanged rollback restores everything.
     */
    public function migrate_post( $post_id, $categories ) {
        $migrated = array();
        $backup   = array();

        $row = $this->get_row( $post_id );
        if ( ! $row ) {
            return array( 'success' => true, 'migrated' => array() );
        }

        foreach ( $categories as $category ) {
            switch ( $category ) {
                case 'meta_titles':
                    $this->migrate_text_field( $post_id, (string) $row->title, '_tam_rank_meta_title', true, $migrated, $backup );
                    break;

                case 'meta_descriptions':
                    $this->migrate_text_field( $post_id, (string) $row->description, '_tam_rank_meta_description', true, $migrated, $backup );
                    break;

                case 'focus_keywords':
                    $keyphrases = json_decode( (string) $row->keyphrases );
                    $keyword    = $this->focus_keyword_from_row( $row, $keyphrases );
                    $this->migrate_text_field( $post_id, $keyword, '_tam_rank_focus_keyword', false, $migrated, $backup );
                    $this->migrate_secondary_keywords(
                        $post_id,
                        $this->additional_keywords_from_row( $row, $keyphrases ),
                        array( $keyword, (string) get_post_meta( $post_id, '_tam_rank_focus_keyword', true ) ),
                        $migrated,
                        $backup
                    );
                    break;

                case 'canonical':
                    $this->migrate_text_field( $post_id, (string) $row->canonical_url, '_tam_rank_canonical', false, $migrated, $backup );
                    break;

                case 'social':
                    $this->migrate_text_field( $post_id, (string) $row->og_title, '_tam_rank_social_title', true, $migrated, $backup );
                    $this->migrate_text_field( $post_id, (string) $row->og_description, '_tam_rank_social_description', true, $migrated, $backup );
                    if ( $row->og_image_type === 'custom_image' ) {
                        $this->migrate_text_field( $post_id, (string) $row->og_image_custom_url, '_tam_rank_social_image', false, $migrated, $backup );
                    }
                    $twitter = $this->twitter_fallback( $row );
                    $this->migrate_text_field( $post_id, $twitter['title'], '_tam_rank_social_title', true, $migrated, $backup );
                    $this->migrate_text_field( $post_id, $twitter['description'], '_tam_rank_social_description', true, $migrated, $backup );
                    $this->migrate_text_field( $post_id, $twitter['image'], '_tam_rank_social_image', false, $migrated, $backup );
                    break;

                case 'robots':
                    // Per-post robots overrides only exist when robots_default = 0.
                    // Stale flags under robots_default = 1 are ignored by AIOSEO's
                    // runtime and importing them would silently de-index pages.
                    if ( (int) $row->robots_default === 0 ) {
                        if ( (int) $row->robots_noindex === 1 ) {
                            $this->migrate_flag( $post_id, '_tam_rank_noindex', $migrated, $backup );
                        }
                        if ( (int) $row->robots_nofollow === 1 ) {
                            $this->migrate_flag( $post_id, '_tam_rank_nofollow', $migrated, $backup );
                        }
                    }
                    foreach ( $this->robots_directives_from_row( $row ) as $name => $value ) {
                        $this->write_directive( 'post', $post_id, $name, $value, $migrated, $backup );
                    }
                    break;

                case 'schema':
                    $this->migrate_schema( $post_id, $row, $migrated, $backup );
                    break;
            }
        }

        // Save backup — identical contract to the Yoast migrator: merge
        // into any backup from a prior run so earlier-recorded originals
        // are never lost (existing keys win).
        if ( ! empty( $migrated ) ) {
            $existing_backup = get_post_meta( $post_id, '_tamrank_migration_backup', true );
            if ( is_array( $existing_backup ) ) {
                $backup = array_merge( $backup, $existing_backup );
            }
            update_post_meta( $post_id, '_tamrank_migration_backup', $backup );
        }

        return array(
            'success'  => true,
            'migrated' => $migrated,
        );
    }

    /**
     * Read the aioseo_posts row for one post. post_id is not unique in
     * this table — read the newest row deterministically.
     */
    private function get_row( $post_id ) {
        if ( ! $this->table_exists() ) {
            return null;
        }

        global $wpdb;

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier is interpolated; read-only migration query in admin context, caching not applicable
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d ORDER BY id DESC LIMIT 1",
            $post_id
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * Write one text value to a TamRank meta key: strict emptiness checks
     * (never empty(): a literal '0' is valid data), optional smart-tag
     * transform, skip when the transform strips the value to nothing,
     * never overwrite existing TamRank data, record the original in the
     * backup exactly like the Yoast migrator does.
     */
    private function migrate_text_field( $post_id, $value, $target_key, $transform, &$migrated, &$backup ) {
        if ( '' === trim( $value ) ) {
            return;
        }

        if ( $transform ) {
            $value = $this->transform_smart_tags( $value );
            if ( '' === trim( $value ) ) {
                return;
            }
        }

        $existing = get_post_meta( $post_id, $target_key, true );
        if ( ! empty( $existing ) ) {
            return;
        }

        $backup[ $target_key ] = $existing;
        update_post_meta( $post_id, $target_key, $value );
        $migrated[] = $target_key;
    }

    /**
     * Write a robots flag (mirrors the Yoast migrate_robots contract).
     */
    private function migrate_flag( $post_id, $target_key, &$migrated, &$backup ) {
        $existing = get_post_meta( $post_id, $target_key, true );
        if ( ! empty( $existing ) ) {
            return;
        }

        $backup[ $target_key ] = $existing;
        update_post_meta( $post_id, $target_key, 1 );
        $migrated[] = $target_key;
    }

    /**
     * The focus keyword of a row: the keyphrases JSON first (what this
     * migration always read), the 5.x focus_keyword column when the JSON has
     * none. Shared by posts and terms; a missing column reads as empty.
     *
     * @param object      $row
     * @param object|null $keyphrases Decoded keyphrases JSON.
     * @return string
     */
    private function focus_keyword_from_row( $row, $keyphrases ) {
        $keyword = ( isset( $keyphrases->focus->keyphrase ) && is_scalar( $keyphrases->focus->keyphrase ) )
            ? (string) $keyphrases->focus->keyphrase
            : '';

        if ( '' === trim( $keyword ) && isset( $row->focus_keyword ) ) {
            $keyword = (string) $row->focus_keyword;
        }

        return $keyword;
    }

    /**
     * The additional keyphrases of a row, in AIOSEO's order: keyphrases
     * additional[].keyphrase, else the 5.x additional_keywords column
     * ([{"word":..,"score":..}]). Raw words; cleaned by the writer.
     *
     * @param object      $row
     * @param object|null $keyphrases Decoded keyphrases JSON.
     * @return string[]
     */
    private function additional_keywords_from_row( $row, $keyphrases ) {
        $words = array();

        if ( isset( $keyphrases->additional ) && is_array( $keyphrases->additional ) ) {
            foreach ( $keyphrases->additional as $entry ) {
                if ( isset( $entry->keyphrase ) && is_scalar( $entry->keyphrase ) && '' !== trim( (string) $entry->keyphrase ) ) {
                    $words[] = (string) $entry->keyphrase;
                }
            }
        }

        if ( empty( $words ) && isset( $row->additional_keywords ) ) {
            $column = json_decode( (string) $row->additional_keywords );
            if ( is_array( $column ) ) {
                foreach ( $column as $entry ) {
                    if ( isset( $entry->word ) && is_scalar( $entry->word ) && '' !== trim( (string) $entry->word ) ) {
                        $words[] = (string) $entry->word;
                    }
                }
            }
        }

        return $words;
    }

    /**
     * Write AIOSEO's additional keyphrases as TamRank secondary keywords.
     *
     * Same storage as the meta box and the CSV import: an array of at most
     * four sanitized words in _tamrank_secondary_keywords, and the enabled
     * flag switched on alongside it (the analyzer ignores the list without
     * it). A word equal to the focus keyword is dropped, so is a duplicate.
     * Never overwrites a list TamRank already has; both keys are backed up,
     * so the rollback puts the flag back too (a '0' included).
     *
     * @param int      $post_id
     * @param string[] $words
     * @param string[] $focus    Focus keywords to leave out.
     * @param array    $migrated
     * @param array    $backup
     * @return void
     */
    private function migrate_secondary_keywords( $post_id, array $words, array $focus, &$migrated, &$backup ) {
        $lower = function ( $value ) {
            return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
        };

        $seen = array();
        foreach ( $focus as $keyword ) {
            $keyword = trim( (string) $keyword );
            if ( '' !== $keyword ) {
                $seen[ $lower( $keyword ) ] = true;
            }
        }

        $clean = array();
        foreach ( $words as $word ) {
            $word = trim( sanitize_text_field( (string) $word ) );
            if ( '' === $word || isset( $seen[ $lower( $word ) ] ) ) {
                continue;
            }
            $seen[ $lower( $word ) ] = true;
            $clean[]                 = $word;
        }
        $clean = array_slice( $clean, 0, 4 );

        if ( empty( $clean ) ) {
            return;
        }

        $existing = get_post_meta( $post_id, '_tamrank_secondary_keywords', true );
        if ( ! empty( $existing ) ) {
            return;
        }

        $backup['_tamrank_secondary_keywords']         = $existing;
        $backup['_tamrank_secondary_keywords_enabled'] = get_post_meta( $post_id, '_tamrank_secondary_keywords_enabled', true );

        update_post_meta( $post_id, '_tamrank_secondary_keywords', wp_slash( $clean ) );
        update_post_meta( $post_id, '_tamrank_secondary_keywords_enabled', '1' );

        $migrated[] = '_tamrank_secondary_keywords';
        $migrated[] = '_tamrank_secondary_keywords_enabled';
    }

    /**
     * Twitter values to fall back on when the OG counterpart is empty.
     *
     * Only with twitter_use_og = 0: with 1 AIOSEO shows the OG values on
     * Twitter too, and the Twitter columns are leftovers. The image only
     * counts as twitter_image_type 'custom_image' (the other types resolve
     * dynamically, exactly like og_image_type). Shared by posts and terms;
     * missing columns read as empty.
     *
     * @param object $row
     * @return array { @type string $title, @type string $description, @type string $image }
     */
    private function twitter_fallback( $row ) {
        $out = array( 'title' => '', 'description' => '', 'image' => '' );

        if ( ! isset( $row->twitter_use_og ) || (int) $row->twitter_use_og !== 0 ) {
            return $out;
        }

        $empty = function ( $column ) use ( $row ) {
            return ! isset( $row->$column ) || '' === trim( (string) $row->$column );
        };

        if ( $empty( 'og_title' ) && ! $empty( 'twitter_title' ) ) {
            $out['title'] = (string) $row->twitter_title;
        }
        if ( $empty( 'og_description' ) && ! $empty( 'twitter_description' ) ) {
            $out['description'] = (string) $row->twitter_description;
        }

        $og_image = isset( $row->og_image_type ) && $row->og_image_type === 'custom_image' && ! $empty( 'og_image_custom_url' );
        if ( ! $og_image && isset( $row->twitter_image_type ) && $row->twitter_image_type === 'custom_image' && ! $empty( 'twitter_image_custom_url' ) ) {
            $out['image'] = (string) $row->twitter_image_custom_url;
        }

        return $out;
    }

    /**
     * The advanced robots directives of a row, as TamRank values.
     *
     * The PHP side of robots_predicate(): same gate (robots_default = 0),
     * same suppression rules, same "no limit" exclusions. Every value goes
     * through tamrank_sanitize_robots_value(), so only what TamRank's own
     * form would accept is ever stored. Missing columns read as unset.
     *
     * @param object $row
     * @return array<string,string> Directive name => value.
     */
    private function robots_directives_from_row( $row ) {
        $out = array();

        if ( ! isset( $row->robots_default ) || (int) $row->robots_default !== 0 ) {
            return $out;
        }

        $on = function ( $column ) use ( $row ) {
            return isset( $row->$column ) && (int) $row->$column === 1;
        };
        $limit = function ( $column ) use ( $row ) {
            return isset( $row->$column ) && is_numeric( $row->$column ) && (int) $row->$column >= 0;
        };

        foreach ( array( 'noarchive', 'nosnippet', 'noimageindex', 'notranslate' ) as $name ) {
            if ( $on( 'robots_' . $name ) ) {
                $out[ $name ] = '1';
            }
        }
        if ( $limit( 'robots_max_snippet' ) && ! $on( 'robots_nosnippet' ) ) {
            $out['max_snippet'] = (string) (int) $row->robots_max_snippet;
        }
        if ( $limit( 'robots_max_videopreview' ) ) {
            $out['max_video_preview'] = (string) (int) $row->robots_max_videopreview;
        }
        if ( isset( $row->robots_max_imagepreview )
            && in_array( (string) $row->robots_max_imagepreview, array( 'none', 'standard' ), true )
            && ! $on( 'robots_noimageindex' ) ) {
            $out['max_image_preview'] = (string) $row->robots_max_imagepreview;
        }

        foreach ( $out as $name => $value ) {
            $out[ $name ] = tamrank_sanitize_robots_value( $name, $value );
            if ( '' === $out[ $name ] ) {
                unset( $out[ $name ] );
            }
        }

        return $out;
    }

    /**
     * Write one advanced robots directive to post or term meta.
     *
     * Never overwrites: any stored value counts, '0' included (max-snippet:0
     * is a real setting). Records the original like every other field.
     *
     * @param string $meta_type 'post' or 'term'.
     * @param int    $object_id
     * @param string $name      Directive name from tamrank_robots_directive_defs().
     * @param string $value     Sanitized value.
     * @param array  $migrated
     * @param array  $backup
     * @return void
     */
    private function write_directive( $meta_type, $object_id, $name, $value, &$migrated, &$backup ) {
        $defs = tamrank_robots_directive_defs();
        if ( ! isset( $defs[ $name ] ) || '' === (string) $value ) {
            return;
        }

        $key      = $defs[ $name ]['key'];
        $existing = get_metadata( $meta_type, $object_id, $key, true );
        if ( '' !== (string) $existing ) {
            return;
        }

        $backup[ $key ] = $existing;
        update_metadata( $meta_type, $object_id, $key, $value );
        $migrated[] = $key;
    }

    /**
     * Migrate an explicit (ex-Pro) schema choice. Lite rows never match:
     * their graphs[] is always empty. Mirrors the Yoast migrate_schema
     * guard/backup contract; unknown graph names are skipped so TamRank's
     * own auto-detection takes over.
     */
    private function migrate_schema( $post_id, $row, &$migrated, &$backup ) {
        // Pre-4.2.5 rows have no schema column at all (see schema_column_exists).
        if ( ! isset( $row->schema ) ) {
            return;
        }

        $schema = json_decode( (string) $row->schema );
        if ( ! isset( $schema->graphs ) || ! is_array( $schema->graphs ) || empty( $schema->graphs ) ) {
            return;
        }

        $post = get_post( $post_id );
        if ( ! $post ) {
            return;
        }

        $tamrank_type = '';
        $extras       = array();

        foreach ( $schema->graphs as $graph ) {
            $name = isset( $graph->graphName ) ? (string) $graph->graphName : '';
            if ( $name === '' ) {
                continue;
            }
            if ( isset( $this->schema_extras_map[ $name ] ) ) {
                $extras[] = $this->schema_extras_map[ $name ];
                continue;
            }
            if ( $tamrank_type === '' && $name === 'Article' ) {
                $tamrank_type = $this->article_type( $post, $graph );
                continue;
            }
            if ( $tamrank_type === '' && isset( $this->schema_map[ $name ] ) ) {
                $tamrank_type = $this->schema_map[ $name ];
            }
        }

        if ( $tamrank_type === '' && ! empty( $extras ) ) {
            $tamrank_type = $this->default_primary_for_post( $post );
        }

        if ( $tamrank_type === '' ) {
            return;
        }

        // Don't overwrite existing TamRank schema config (Yoast parity).
        $existing_type    = get_post_meta( $post_id, 'tamrank_schema_type', true );
        $existing_enabled = get_post_meta( $post_id, 'tamrank_schema_enabled', true );

        if ( ! empty( $existing_type ) || $existing_enabled === '1' ) {
            return;
        }

        $backup['tamrank_schema_type']         = $existing_type;
        $backup['tamrank_schema_enabled']      = $existing_enabled;
        $backup['tamrank_schema_bron']         = get_post_meta( $post_id, 'tamrank_schema_bron', true );

        update_post_meta( $post_id, 'tamrank_schema_type', $tamrank_type );
        update_post_meta( $post_id, 'tamrank_schema_enabled', '1' );
        update_post_meta( $post_id, 'tamrank_schema_bron', 'automatisch' );

        $migrated[] = 'tamrank_schema_type';
        $migrated[] = 'tamrank_schema_enabled';
        $migrated[] = 'tamrank_schema_bron';

        // Only back up what this run overwrites: a backup of an untouched
        // key makes the rollback reset whatever the detector stored later.
        if ( ! empty( $extras ) ) {
            $backup['_tamrank_schema_auto_extras'] = get_post_meta( $post_id, '_tamrank_schema_auto_extras', true );
            update_post_meta( $post_id, '_tamrank_schema_auto_extras', array_values( array_unique( $extras ) ) );
            $migrated[] = '_tamrank_schema_auto_extras';
        }
    }

    /**
     * TamRank primary type for an AIOSEO 'Article' graph. AIOSEO Pro keeps
     * the chosen subtype in properties->type (Article, BlogPosting,
     * NewsArticle). A NewsArticle stays one on any post type; otherwise
     * only a post becomes BlogPosting. On a page or another post type ''
     * leaves the choice to TamRank's own detection (WebPage there), as a
     * blog posting is the wrong type for a page.
     */
    private function article_type( $post, $graph ) {
        $subtype = isset( $graph->properties->type ) && is_string( $graph->properties->type )
            ? $graph->properties->type
            : '';
        if ( $subtype === 'NewsArticle' ) {
            return 'NewsArticle';
        }
        return $post->post_type === 'post' ? 'BlogPosting' : '';
    }

    /**
     * Derive TamRank primary schema type from post_type (Yoast parity).
     */
    private function default_primary_for_post( $post ) {
        if ( $post->post_type === 'post' ) {
            return 'BlogPosting';
        }
        if ( $post->post_type === 'product' ) {
            return 'Product';
        }
        return 'WebPage';
    }

    /* ------------------------------------------------------------------
     * Smart-tag transform
     * ----------------------------------------------------------------*/

    /**
     * Transform AIOSEO smart tags to TamRank template variables.
     *
     * AIOSEO tags are '#'-prefixed with NO closing delimiter, matched
     * case-insensitively with the word boundary (?![a-zA-Z0-9_]) — the
     * boundary is what keeps '#category' from corrupting '#categories'
     * (naive str_replace would produce '%category%s'). Suffix tags
     * (#custom_field-x, #tax_name-x) are stripped first so no '-x'
     * residue survives. Registered tags without a TamRank equivalent are
     * stripped; unregistered '#tokens' (real hashtags) stay untouched.
     */
    public function transform_smart_tags( $value ) {
        if ( strpos( $value, '#' ) === false ) {
            return $value;
        }

        $value = preg_replace( '/#(custom_field|tax_name)-[a-zA-Z0-9_-]+/i', '', $value );

        // The separator is a user-configurable free-text option and lands in
        // a preg_replace REPLACEMENT: escape backslashes and dollars so a
        // pathological separator like '$1' or '\1' cannot act as a backref
        // (which would silently eat or leak the token).
        $separator = strtr( $this->get_separator(), array( '\\' => '\\\\', '$' => '\\$' ) );

        foreach ( $this->known_tags as $tag ) {
            if ( strpos( $value, '#' ) === false ) {
                break;
            }
            if ( $tag === 'separator_sa' ) {
                $replacement = $separator;
            } elseif ( isset( $this->tag_map[ $tag ] ) ) {
                $replacement = $this->tag_map[ $tag ];
            } else {
                $replacement = '';
            }
            $value = preg_replace( '/#' . $tag . '(?![a-zA-Z0-9_])/i', $replacement, $value );
        }

        // Clean up double spaces and trim (mirrors Yoast transform_variables).
        $value = preg_replace( '/\s{2,}/', ' ', $value );
        return trim( $value );
    }

    /* ==================================================================
     * Redirects — {$wpdb->prefix}aioseo_redirects (AIOSEO Pro add-on)
     * ================================================================*/

    /**
     * Collect importable redirects from the AIOSEO Pro Redirects add-on.
     *
     * Same shape as the Yoast and Rank Math readers, picked up by the
     * migration manager through the same method_exists() seam. Lite never
     * creates the table, so a Lite site simply has nothing to import.
     *
     * Per row:
     * - enabled = 0, a status TamRank does not serve, a redirection without a
     *   target, or custom_rules (conditions on login, role, referrer, agent,
     *   cookie, IP and the like, which TamRank cannot check) is skipped: brought
     *   over without its conditions it would fire for everyone.
     * - A 410 or 451 keeps no target; the server never reads it.
     * - A plain source becomes an exact rule. With query_param 'exact' its
     *   query string stays part of the source; with 'ignore', 'pass' and 'utm'
     *   AIOSEO matches the path whatever the query, so the query is cut off.
     *   TamRank's exact rules always ignore case and the trailing slash on a
     *   404 and pass the visitor's query on, so ignore_case = 0,
     *   ignore_slash = 0 and 'ignore' are a little wider than in AIOSEO.
     * - A regex source (AIOSEO matches it like TamRank: '^/blog/(.*)', the
     *   request path with its leading slash) is taken over as typed, with
     *   (?-i) in front when ignore_case = 0, and only when
     *   TamRank_Redirect_Regex::validate() accepts it; a refused pattern is
     *   skipped and named in 'refused'.
     *
     * @return array {
     *     @type array $import  List of array( 'source' => string, 'target' => string, 'type' => string ),
     *                          plus 'match_type' => 'regex' for a pattern.
     *     @type int   $skipped Number of rows not importable.
     *     @type array $refused Patterns validate() refused: array( 'pattern' => string, 'reason' => string ).
     * }
     */
    public function get_redirects_to_import() {
        global $wpdb;

        $import  = array();
        $skipped = 0;
        $refused = array();
        $table   = $wpdb->prefix . 'aioseo_redirects';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- existence check for a third-party add-on table during admin-context migration; caching not applicable
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return array( 'import' => $import, 'skipped' => 0, 'refused' => $refused );
        }

        // The add-on's schema is not something this plugin can see: read only
        // the columns that are there, so an older table imports what it has.
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read-only migration queries on a third-party table; only the table identifier and column names from SHOW COLUMNS (intersected with a fixed list) are interpolated, no user values; admin-context, caching not applicable
        $columns = array_intersect(
            array( 'source_url', 'target_url', 'type', 'regex', 'ignore_case', 'query_param', 'enabled', 'custom_rules' ),
            array_map( 'strval', (array) $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ) )
        );
        if ( ! in_array( 'source_url', $columns, true ) ) {
            return array( 'import' => $import, 'skipped' => 0, 'refused' => $refused );
        }
        $rows = $wpdb->get_results( 'SELECT `' . implode( '`, `', $columns ) . "` FROM {$table}" );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Same list create_redirect() validates against, filter included.
        $allowed_types = apply_filters( 'tamrank_redirect_types', array( '301', '302', '307', '410', '451' ) );

        foreach ( (array) $rows as $row ) {
            $source = isset( $row->source_url ) ? trim( (string) $row->source_url ) : '';
            $target = isset( $row->target_url ) ? trim( (string) $row->target_url ) : '';
            $type   = isset( $row->type ) ? (string) (int) $row->type : '301';

            if ( '' === $source
                || ( isset( $row->enabled ) && ! (int) $row->enabled )
                || ! in_array( $type, $allowed_types, true )
                || ( isset( $row->custom_rules ) && self::has_conditions( $row->custom_rules ) ) ) {
                $skipped++;
                continue;
            }

            if ( ! self::status_needs_target( $type ) ) {
                $target = '';
            } elseif ( '' === $target ) {
                $skipped++;
                continue;
            }

            if ( empty( $row->regex ) ) {
                $query = isset( $row->query_param ) ? (string) $row->query_param : 'ignore';
                $mark  = strpos( $source, '?' );
                if ( 'exact' !== $query && false !== $mark ) {
                    $source = substr( $source, 0, $mark );
                }
                if ( '' === $source ) {
                    $skipped++;
                    continue;
                }
                $import[] = array(
                    'source' => $source,
                    'target' => $target,
                    'type'   => $type,
                );
                continue;
            }

            if ( ! class_exists( 'TamRank_Redirect_Regex' ) ) {
                $skipped++;
                continue;
            }
            // AIOSEO's default is to ignore case, as TamRank always does.
            $pattern = ( isset( $row->ignore_case ) && ! (int) $row->ignore_case ) ? '(?-i)' . $source : $source;
            $guard   = TamRank_Redirect_Regex::validate( $pattern );
            if ( is_wp_error( $guard ) ) {
                $skipped++;
                $refused[] = array(
                    'pattern' => $source,
                    'reason'  => $guard->get_error_message(),
                );
                continue;
            }
            $import[] = array(
                'source'     => $pattern,
                'target'     => $target,
                'type'       => $type,
                'match_type' => 'regex',
            );
        }

        return array( 'import' => $import, 'skipped' => $skipped, 'refused' => $refused );
    }

    /**
     * Does custom_rules hold a condition? Empty, 'null', '[]' and '{}' do not;
     * anything else does, also when it is not readable JSON: a condition this
     * plugin cannot read is not one it may drop.
     *
     * @param string $raw custom_rules as stored.
     * @return bool
     */
    private static function has_conditions( $raw ) {
        $raw = trim( (string) $raw );
        if ( '' === $raw || 'null' === $raw ) {
            return false;
        }
        $rules = json_decode( $raw, true );

        return ! ( is_array( $rules ) && empty( $rules ) );
    }

    /**
     * Does a rule with this status code need a target URL?
     *
     * Same seam as the Yoast and Rank Math readers: asks the redirect manager,
     * with an inline fallback so a missing class is never a fatal.
     *
     * @param string|int $status Status code.
     * @return bool
     */
    private static function status_needs_target( $status ) {
        if ( class_exists( 'TamRank_Redirect_Manager' ) ) {
            return TamRank_Redirect_Manager::status_needs_target( $status );
        }

        $code = (int) $status;

        return ( $code >= 300 && $code <= 399 );
    }

    /* ==================================================================
     * Term SEO — {$wpdb->prefix}aioseo_terms
     *
     * The terms table is a mirror of aioseo_posts (same column names) and
     * is created by AIOSEO Pro only: Lite has no term SEO at all, so on a
     * Lite site term_table_exists() is false and the card never appears.
     * Because the Pro schema is not something this plugin can see, every
     * column is introspected before it is used — a table from an older Pro
     * version simply contributes fewer fields instead of failing the whole
     * count with an unknown-column error.
     * ================================================================*/

    /** @var bool|null Cached terms-table existence check */
    private $term_table = null;

    /** @var array|null Cached column list of the terms table */
    private $term_columns = null;

    /**
     * Whether {$wpdb->prefix}aioseo_terms exists (AIOSEO Pro only).
     */
    public function term_table_exists() {
        if ( $this->term_table !== null ) {
            return $this->term_table;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'aioseo_terms';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- existence check for a third-party table during admin-context migration; caching not applicable
        $this->term_table = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );

        return $this->term_table;
    }

    /**
     * Whether the terms table carries a given column.
     */
    private function term_column( $column ) {
        if ( $this->term_columns === null ) {
            $this->term_columns = array();

            if ( $this->term_table_exists() ) {
                global $wpdb;
                // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- column introspection on a third-party table; only the table identifier is interpolated; admin-context migration, caching not applicable
                $columns            = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}aioseo_terms" );
                // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
                $this->term_columns = array_map( 'strval', (array) $columns );
            }
        }

        return in_array( $column, $this->term_columns, true );
    }

    /**
     * SQL predicate for "this term has term SEO worth importing", alias `at`.
     *
     * The single source of truth for the term phase: count_terms() (the
     * wizard card) and get_term_ids() (the batch) both consume it, so the
     * number on the card is exactly the set the batch walks. Same reasoning
     * per field as get_category_predicate() on the post side, robots gate
     * included: a per-term override only exists when robots_default = 0, and
     * stale flags underneath a default are ignored by AIOSEO's own runtime.
     *
     * @return array|null { @type string $where, @type array $params } or null.
     */
    public function get_term_predicate() {
        if ( ! $this->term_table_exists() ) {
            return null;
        }

        global $wpdb;

        $where  = array();
        $params = array();

        foreach ( array( 'title', 'description', 'canonical_url', 'og_title', 'og_description' ) as $column ) {
            if ( $this->term_column( $column ) ) {
                $where[] = "( at.`{$column}` IS NOT NULL AND at.`{$column}` <> '' )";
            }
        }

        // Focus keyword only: TamRank keeps no secondary keywords on terms,
        // so additional keyphrases are not a reason to select a term.
        if ( $this->term_column( 'keyphrases' ) ) {
            $where[]  = '( at.keyphrases LIKE %s AND at.keyphrases NOT LIKE %s )';
            $params[] = '%' . $wpdb->esc_like( '"focus":{"keyphrase":"' ) . '%';
            $params[] = '%' . $wpdb->esc_like( '"focus":{"keyphrase":""' ) . '%';
        }
        if ( $this->term_column( 'focus_keyword' ) ) {
            $where[] = "( at.focus_keyword IS NOT NULL AND at.focus_keyword <> '' )";
        }

        if ( $this->term_column( 'og_image_type' ) && $this->term_column( 'og_image_custom_url' ) ) {
            $where[] = "( at.og_image_type = 'custom_image' AND at.og_image_custom_url IS NOT NULL AND at.og_image_custom_url <> '' )";
        }

        $twitter = $this->twitter_predicate( 'at', $this->term_has() );
        if ( $twitter ) {
            $where[] = $twitter;
        }

        $robots = $this->robots_predicate( 'at', $this->term_has() );
        if ( $robots ) {
            $where[] = $robots;
        }

        if ( empty( $where ) ) {
            return null;
        }

        return array(
            'where'  => '( ' . implode( ' OR ', $where ) . ' )',
            'params' => $params,
        );
    }

    /**
     * The WHERE + params shared by count_terms() and get_term_ids().
     *
     * @return array|null
     */
    private function term_query_parts() {
        $pred = $this->get_term_predicate();
        if ( ! $pred ) {
            return null;
        }

        $tax = TamRank_Term_Migration::taxonomy_clause( 'tt' );
        if ( ! $tax ) {
            return null;
        }

        return array(
            'where'  => $tax['where'] . ' AND ' . $pred['where'],
            'params' => array_merge( $tax['params'], $pred['params'] ),
        );
    }

    /**
     * Term IDs with importable AIOSEO term data.
     *
     * The term_taxonomy JOIN is what keeps a row for a deleted term or a
     * taxonomy TamRank does not render out of the batch; DISTINCT is
     * mandatory because term_id is no more unique here than post_id is in
     * aioseo_posts.
     *
     * @param int $offset
     * @param int $limit
     * @return int[]
     */
    public function get_term_ids( $offset, $limit ) {
        $parts = $this->term_query_parts();
        if ( ! $parts ) {
            return array();
        }

        global $wpdb;

        $params   = $parts['params'];
        $params[] = $offset;
        $params[] = $limit;

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only table identifiers and predicate fragments built above are interpolated; all values use prepare() placeholders; read-only migration query on a third-party table in admin context, caching not applicable
        return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT at.term_id
             FROM {$wpdb->prefix}aioseo_terms at
             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = at.term_id
             WHERE " . $parts['where'] . "
             ORDER BY at.term_id ASC
             LIMIT %d, %d",
            ...$params
        ) ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * Count for the "Category and tag SEO" card — same WHERE as the batch.
     *
     * @return int
     */
    public function count_terms() {
        $parts = $this->term_query_parts();
        if ( ! $parts ) {
            return 0;
        }

        global $wpdb;

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only table identifiers and predicate fragments built above are interpolated; all values use prepare() placeholders; read-only admin-context count, caching not applicable
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT at.term_id)
             FROM {$wpdb->prefix}aioseo_terms at
             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = at.term_id
             WHERE " . $parts['where'],
            ...$parts['params']
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * Read the aioseo_terms row for one term (highest id wins, like posts).
     */
    private function get_term_row( $term_id ) {
        if ( ! $this->term_table_exists() ) {
            return null;
        }

        global $wpdb;

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier is interpolated; read-only migration query in admin context, caching not applicable
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}aioseo_terms WHERE term_id = %d ORDER BY id DESC LIMIT 1",
            $term_id
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * Migrate one term. Same write contract as migrate_post().
     *
     * @param int $term_id
     * @return array { @type bool $success, @type array $migrated, @type int $skipped }
     */
    public function migrate_term( $term_id ) {
        $migrated = array();
        $backup   = array();
        $skipped  = 0;

        $term = TamRank_Term_Migration::source_term( $term_id );
        if ( ! $term || is_wp_error( $term ) ) {
            return array( 'success' => true, 'migrated' => array(), 'skipped' => 0 );
        }

        $row = $this->get_term_row( $term_id );
        if ( ! $row ) {
            return array( 'success' => true, 'migrated' => array(), 'skipped' => 0 );
        }

        $this->migrate_term_text( $term_id, $term, $row, 'title', '_tam_rank_meta_title', true, $migrated, $backup, $skipped );
        $this->migrate_term_text( $term_id, $term, $row, 'description', '_tam_rank_meta_description', true, $migrated, $backup, $skipped );
        $this->migrate_term_text( $term_id, $term, $row, 'canonical_url', '_tam_rank_canonical', false, $migrated, $backup, $skipped );
        $this->migrate_term_text( $term_id, $term, $row, 'og_title', '_tam_rank_social_title', true, $migrated, $backup, $skipped );
        $this->migrate_term_text( $term_id, $term, $row, 'og_description', '_tam_rank_social_description', true, $migrated, $backup, $skipped );

        $keyphrases = isset( $row->keyphrases ) ? json_decode( (string) $row->keyphrases ) : null;
        TamRank_Term_Migration::write_text( $term_id, $this->focus_keyword_from_row( $row, $keyphrases ), '_tam_rank_focus_keyword', $migrated, $backup );

        if ( isset( $row->og_image_type ) && $row->og_image_type === 'custom_image' && isset( $row->og_image_custom_url ) ) {
            TamRank_Term_Migration::write_text( $term_id, (string) $row->og_image_custom_url, '_tam_rank_social_image', $migrated, $backup );
        }

        // Twitter fields fill whatever OG left empty (see twitter_fallback()).
        // The text goes through the same term smart-tag resolver as OG.
        $twitter = $this->twitter_fallback( $row );
        foreach ( array( 'title' => '_tam_rank_social_title', 'description' => '_tam_rank_social_description' ) as $field => $target_key ) {
            if ( '' === $twitter[ $field ] ) {
                continue;
            }
            $value = $this->resolve_term_tags( $twitter[ $field ], $term );
            if ( $value === null ) {
                $skipped++;
                continue;
            }
            TamRank_Term_Migration::write_text( $term_id, $value, $target_key, $migrated, $backup );
        }
        TamRank_Term_Migration::write_text( $term_id, $twitter['image'], '_tam_rank_social_image', $migrated, $backup );

        // Robots: a per-term override only exists when robots_default = 0.
        // Stale flags under a default are ignored by AIOSEO itself, and
        // importing them would silently de-index a category page.
        if ( isset( $row->robots_default ) && (int) $row->robots_default === 0 ) {
            if ( isset( $row->robots_noindex ) && (int) $row->robots_noindex === 1 ) {
                TamRank_Term_Migration::write_flag( $term_id, '_tam_rank_noindex', $migrated, $backup );
            }
            if ( isset( $row->robots_nofollow ) && (int) $row->robots_nofollow === 1 ) {
                TamRank_Term_Migration::write_flag( $term_id, '_tam_rank_nofollow', $migrated, $backup );
            }
        }
        foreach ( $this->robots_directives_from_row( $row ) as $name => $value ) {
            $this->write_directive( 'term', $term_id, $name, $value, $migrated, $backup );
        }

        TamRank_Term_Migration::save_backup( $term_id, $migrated, $backup );

        return array(
            'success'  => true,
            'migrated' => $migrated,
            'skipped'  => $skipped,
        );
    }

    /**
     * One text column → one TamRank term meta key, resolving smart tags.
     */
    private function migrate_term_text( $term_id, $term, $row, $column, $target_key, $resolve, &$migrated, &$backup, &$skipped ) {
        if ( ! isset( $row->$column ) ) {
            return;
        }

        $value = (string) $row->$column;
        if ( '' === trim( $value ) ) {
            return;
        }

        if ( $resolve ) {
            $value = $this->resolve_term_tags( $value, $term );
            if ( $value === null ) {
                // A registered smart tag with no meaning on a term archive.
                // Writing it would put a raw '#token' in an indexed title.
                $skipped++;
                return;
            }
        }

        TamRank_Term_Migration::write_text( $term_id, $value, $target_key, $migrated, $backup );
    }

    /**
     * Resolve AIOSEO smart tags against a term, or null when one is left.
     *
     * Unlike transform_smart_tags() on the post side this produces literal
     * text, not TamRank tokens: TamRank has no variable resolver on the term
     * output path, so a token would be indexed as-is. Tags that are not in
     * AIOSEO's own registry (a real hashtag like '#SEO') stay untouched,
     * exactly as AIOSEO leaves them.
     *
     * @param string  $value
     * @param WP_Term $term
     * @return string|null Resolved text, or null when the field must be left behind.
     */
    public function resolve_term_tags( $value, $term ) {
        $value = (string) $value;
        if ( strpos( $value, '#' ) === false ) {
            return $value;
        }

        // Suffix tags read a custom field or a parent taxonomy name; neither
        // is something this migration can stand behind on a term archive.
        if ( preg_match( '/#(custom_field|tax_name)-[a-zA-Z0-9_-]+/i', $value ) ) {
            return null;
        }

        $replacements = array(
            'taxonomy_title'       => $term->name,
            'taxonomy_description' => TamRank_Term_Migration::term_description( $term ),
            'site_title'           => get_bloginfo( 'name' ),
            'blog_title'           => get_bloginfo( 'name' ),
            'site_description'     => get_bloginfo( 'description' ),
            'tagline'              => get_bloginfo( 'description' ),
            'separator_sa'         => $this->get_separator(),
        );

        foreach ( $this->known_tags as $tag ) {
            if ( strpos( $value, '#' ) === false ) {
                break;
            }
            if ( ! isset( $replacements[ $tag ] ) ) {
                continue;
            }
            $value = preg_replace(
                '/#' . $tag . '(?![a-zA-Z0-9_])/i',
                TamRank_Term_Migration::esc_replacement( $replacements[ $tag ] ),
                $value
            );
        }

        // Anything registered that is still standing has no term-archive
        // meaning (an author name, a page number, the current year). Freezing
        // one of those into stored text is worse than handing the field back.
        if ( strpos( $value, '#' ) !== false ) {
            foreach ( $this->known_tags as $tag ) {
                if ( preg_match( '/#' . $tag . '(?![a-zA-Z0-9_])/i', $value ) ) {
                    return null;
                }
            }
        }

        return TamRank_Term_Migration::tidy( $value );
    }
}
