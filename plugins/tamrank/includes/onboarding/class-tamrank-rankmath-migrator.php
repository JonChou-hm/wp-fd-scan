<?php
/**
 * TamRank Rank Math Migrator
 *
 * Maps Rank Math meta keys to TamRank equivalents
 * and transforms Rank Math template variables.
 * Handles serialized robots array.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TamRank_RankMath_Migrator {

    /**
     * Rank Math → TamRank meta key mapping (grouped by category).
     */
    private $key_map = array(
        'meta_titles' => array(
            'rank_math_title' => '_tam_rank_meta_title',
        ),
        'meta_descriptions' => array(
            'rank_math_description' => '_tam_rank_meta_description',
        ),
        'focus_keywords' => array(
            'rank_math_focus_keyword' => '_tam_rank_focus_keyword',
        ),
        'canonical' => array(
            'rank_math_canonical_url' => '_tam_rank_canonical',
        ),
        'social' => array(
            'rank_math_facebook_title'       => '_tam_rank_social_title',
            'rank_math_facebook_description' => '_tam_rank_social_description',
            'rank_math_facebook_image'       => '_tam_rank_social_image',
        ),
    );

    /**
     * Rank Math template variable → TamRank runtime variable transform map.
     *
     * TamRank runtime (see tamrank_replace_dynamic_variables in helpers.php)
     * only resolves these 6 placeholders: %title%, %sitename%, %excerpt%,
     * %date%, %category%, %tag%. Rank Math uses the same %xxx% syntax, so
     * supported tokens are left identical; unsupported tokens are stripped
     * to prevent raw leakage into page titles on the frontend.
     */
    private $variable_map = array(
        '%title%'             => '%title%',
        '%sitename%'          => '%sitename%',
        '%sep%'               => '|',
        '%category%'          => '%category%',
        '%tag%'               => '%tag%',
        '%excerpt%'           => '%excerpt%',
        '%date%'              => '%date%',
        '%modified%'          => '%date%',     // no separate modified var — fall back to date
        '%term%'              => '%title%',    // closest fallback
        '%term_description%'  => '%excerpt%',
        '%filename%'          => '%title%',
        '%org_name%'          => '%sitename%',
        // Unsupported at runtime — strip to prevent raw token leakage
        '%name%'              => '',
        '%search_query%'      => '',
        '%page%'              => '',
        '%pt_single%'         => '',
        '%pt_plural%'         => '',
        '%parent_title%'      => '',
        '%currentyear%'       => '',
        '%currentmonth%'      => '',
        '%currentday%'        => '',
        '%focuskw%'           => '',
        '%count(.*?)%'        => '',
        '%id%'                => '',
        '%url%'               => '',
    );

    /**
     * Rank Math rich snippet type → TamRank schema type mapping.
     *
     * Rank Math stores a single top-level type in `rank_math_rich_snippet`
     * (lowercase slug); for articles there's a subtype in
     * `rank_math_snippet_article_type`.
     *
     * TamRank splits schema into primair (1 per post) and extras (0-N).
     * FAQPage / HowTo / VideoObject are ALWAYS extras in TamRank's design
     * — even if Rank Math user picked them as top-level snippet. Migration
     * writes those to _tamrank_schema_auto_extras and derives the primary
     * type from post_type.
     *
     * Unlisted RM types (book, music, person, profilepage, webpage, website,
     * collectionpage, and all PRO types like movie/dataset/claimreview) are
     * intentionally skipped — they produce no Google rich results in 2026
     * and would lose specificity by forcing them to WebPage.
     */
    private $schema_snippet_map = array(
        'article'      => 'BlogPosting',  // refined by snippet_article_type
        'blogposting'  => 'BlogPosting',
        'newsarticle'  => 'NewsArticle',
        'course'       => 'Course',
        'event'        => 'Event',
        'jobposting'   => 'JobPosting',
        'local'        => 'LocalBusiness',
        'restaurant'   => 'LocalBusiness',
        'product'      => 'Product',
        'recipe'       => 'Recipe',
        'service'      => 'Service',
        'software'     => 'SoftwareApplication',
    );

    /**
     * Rank Math rich snippet types that map to TamRank extras.
     * Primary type is derived from post_type in migrate_schema().
     */
    private $schema_snippet_extras = array(
        'video' => 'VideoObject',
        'faq'   => 'FAQPage',
        'howto' => 'HowTo',
    );

    private $schema_article_subtype_map = array(
        'Article'      => 'BlogPosting',
        'BlogPosting'  => 'BlogPosting',
        'NewsArticle'  => 'NewsArticle',
    );

    /**
     * Get source meta keys for a given category.
     */
    public function get_source_keys( $category ) {
        if ( $category === 'robots' ) {
            return array( 'rank_math_robots' );
        }

        if ( $category === 'schema' ) {
            return array( 'rank_math_rich_snippet', 'rank_math_snippet_article_type' );
        }

        if ( ! isset( $this->key_map[ $category ] ) ) {
            return array();
        }

        return array_keys( $this->key_map[ $category ] );
    }

    /**
     * Get all source meta keys across all categories.
     */
    public function get_all_source_keys( $categories ) {
        $keys = array();
        foreach ( $categories as $cat ) {
            $keys = array_merge( $keys, $this->get_source_keys( $cat ) );
        }
        return array_unique( $keys );
    }

    /**
     * Migrate meta data for a single post.
     *
     * @param int   $post_id
     * @param array $categories
     * @return array
     */
    public function migrate_post( $post_id, $categories ) {
        $migrated = array();
        $backup   = array();

        foreach ( $categories as $category ) {
            if ( $category === 'robots' ) {
                $result = $this->migrate_robots( $post_id );
                if ( $result ) {
                    $migrated = array_merge( $migrated, $result['migrated'] );
                    $backup   = array_merge( $backup, $result['backup'] );
                }
                continue;
            }

            if ( $category === 'schema' ) {
                $result = $this->migrate_schema( $post_id );
                if ( $result ) {
                    $migrated = array_merge( $migrated, $result['migrated'] );
                    $backup   = array_merge( $backup, $result['backup'] );
                }
                continue;
            }

            if ( ! isset( $this->key_map[ $category ] ) ) {
                continue;
            }

            foreach ( $this->key_map[ $category ] as $source_key => $target_key ) {
                $source_value = get_post_meta( $post_id, $source_key, true );
                if ( empty( $source_value ) ) {
                    continue;
                }

                // Rank Math focus_keyword can contain multiple keywords separated by comma
                // Only take the first one as primary
                if ( $category === 'focus_keywords' && strpos( $source_value, ',' ) !== false ) {
                    $source_value = trim( explode( ',', $source_value )[0] );
                }

                // Don't overwrite existing TamRank data
                $existing = get_post_meta( $post_id, $target_key, true );
                if ( ! empty( $existing ) ) {
                    continue;
                }

                // Transform variables in title/description
                if ( in_array( $category, array( 'meta_titles', 'meta_descriptions' ), true ) ) {
                    $source_value = $this->transform_variables( $source_value );
                }

                $backup[ $target_key ] = $existing;
                update_post_meta( $post_id, $target_key, $source_value );
                $migrated[] = $target_key;
            }
        }

        // Save backup
        if ( ! empty( $migrated ) ) {
            // Merge into any backup from a prior run so earlier-recorded keys are
            // not lost on a second migration (preserves rollback fidelity).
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
     * Migrate Rank Math robots meta.
     *
     * Rank Math stores robots as a serialized array: ['index', 'follow']
     * or ['noindex', 'nofollow', 'noarchive', etc.]
     */
    private function migrate_robots( $post_id ) {
        $migrated = array();
        $backup   = array();

        // get_post_meta() already ran maybe_unserialize() once. A verbatim
        // double-serialised value therefore arrives here as a serialised
        // string, and a second maybe_unserialize() would instantiate whatever
        // object it describes — core implements it as a bare @unserialize(),
        // so __wakeup()/__destruct() fire before the is_array() check below
        // ever sees the result. rank_math_robots is not protected meta, so a
        // contributor can plant those bytes. Same hardening as the redirect
        // sources below: is_serialized() keeps maybe_unserialize()'s exact
        // behaviour for plain and single-serialised values, allowed_classes
        // => false turns any object into __PHP_Incomplete_Class without
        // constructing it.
        $robots = get_post_meta( $post_id, 'rank_math_robots', true );
        if ( is_serialized( $robots ) ) {
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- third-party data; object instantiation is explicitly disabled via allowed_classes
            $robots = @unserialize( trim( $robots ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- malformed third-party payload must not emit a notice; the is_array() check below rejects it
        }

        if ( ! is_array( $robots ) || empty( $robots ) ) {
            return null;
        }

        // Noindex
        if ( in_array( 'noindex', $robots, true ) ) {
            $existing = get_post_meta( $post_id, '_tam_rank_noindex', true );
            if ( empty( $existing ) ) {
                $backup['_tam_rank_noindex'] = $existing;
                update_post_meta( $post_id, '_tam_rank_noindex', 1 );
                $migrated[] = '_tam_rank_noindex';
            }
        }

        // Nofollow
        if ( in_array( 'nofollow', $robots, true ) ) {
            $existing = get_post_meta( $post_id, '_tam_rank_nofollow', true );
            if ( empty( $existing ) ) {
                $backup['_tam_rank_nofollow'] = $existing;
                update_post_meta( $post_id, '_tam_rank_nofollow', 1 );
                $migrated[] = '_tam_rank_nofollow';
            }
        }

        if ( empty( $migrated ) ) {
            return null;
        }

        return array(
            'migrated' => $migrated,
            'backup'   => $backup,
        );
    }

    /**
     * Migrate Rank Math rich snippet → TamRank schema meta.
     *
     * Rank Math stores:
     *   - rank_math_rich_snippet          (article, product, event, faq, howto, video, …, or 'off')
     *   - rank_math_snippet_article_type  (Article, BlogPosting, NewsArticle)
     *
     * Primary (schema_snippet_map) → tamrank_schema_type
     * Extra   (schema_snippet_extras) → _tamrank_schema_auto_extras,
     *           primary derived from post_type.
     *
     * 'off', unknown, and unsupported types (book/music/person/profilepage/
     * webpage/website/collectionpage/PRO-only types) are skipped.
     *
     * Target meta:
     *   - tamrank_schema_type          : mapped primary type
     *   - tamrank_schema_enabled       : '1'
     *   - tamrank_schema_bron          : 'automatisch'
     *   - _tamrank_schema_auto_extras  : array (only when applicable)
     */
    private function migrate_schema( $post_id ) {
        $migrated = array();
        $backup   = array();

        $snippet = get_post_meta( $post_id, 'rank_math_rich_snippet', true );
        if ( empty( $snippet ) || $snippet === 'off' ) {
            return null;
        }

        $post = get_post( $post_id );
        if ( ! $post ) {
            return null;
        }

        $snippet_key  = strtolower( $snippet );
        $tamrank_type = '';
        $extras       = array();

        if ( $snippet_key === 'article' ) {
            $article_sub = get_post_meta( $post_id, 'rank_math_snippet_article_type', true );
            if ( ! empty( $article_sub ) && isset( $this->schema_article_subtype_map[ $article_sub ] ) ) {
                $tamrank_type = $this->schema_article_subtype_map[ $article_sub ];
            } else {
                $tamrank_type = 'BlogPosting';
            }
        } elseif ( isset( $this->schema_snippet_map[ $snippet_key ] ) ) {
            $tamrank_type = $this->schema_snippet_map[ $snippet_key ];
        } elseif ( isset( $this->schema_snippet_extras[ $snippet_key ] ) ) {
            $extras[]     = $this->schema_snippet_extras[ $snippet_key ];
            $tamrank_type = $this->default_primary_for_post( $post );
        }

        if ( empty( $tamrank_type ) ) {
            return null;
        }

        // Don't overwrite existing TamRank schema config.
        $existing_type    = get_post_meta( $post_id, 'tamrank_schema_type', true );
        $existing_enabled = get_post_meta( $post_id, 'tamrank_schema_enabled', true );

        if ( ! empty( $existing_type ) || $existing_enabled === '1' ) {
            return null;
        }

        $backup['tamrank_schema_type']         = $existing_type;
        $backup['tamrank_schema_enabled']      = $existing_enabled;
        $backup['tamrank_schema_bron']         = get_post_meta( $post_id, 'tamrank_schema_bron', true );
        $backup['_tamrank_schema_auto_extras'] = get_post_meta( $post_id, '_tamrank_schema_auto_extras', true );

        update_post_meta( $post_id, 'tamrank_schema_type', $tamrank_type );
        update_post_meta( $post_id, 'tamrank_schema_enabled', '1' );
        update_post_meta( $post_id, 'tamrank_schema_bron', 'automatisch' );

        $migrated[] = 'tamrank_schema_type';
        $migrated[] = 'tamrank_schema_enabled';
        $migrated[] = 'tamrank_schema_bron';

        if ( ! empty( $extras ) ) {
            update_post_meta( $post_id, '_tamrank_schema_auto_extras', $extras );
            $migrated[] = '_tamrank_schema_auto_extras';
        }

        return array(
            'migrated' => $migrated,
            'backup'   => $backup,
        );
    }

    /**
     * Derive TamRank primary schema type from WordPress post_type.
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

    /**
     * Transform Rank Math template variables to TamRank format.
     *
     * @param string $value
     * @return string
     */
    public function transform_variables( $value ) {
        foreach ( $this->variable_map as $rm_var => $tamrank_var ) {
            // The separator the visitor saw: Rank Math's setting, not a fixed bar.
            if ( '%sep%' === $rm_var ) {
                $tamrank_var = $this->get_separator();
            }
            if ( strpos( $rm_var, '(' ) !== false ) {
                $value = preg_replace( '/' . $rm_var . '/', $tamrank_var, $value );
            } else {
                $value = str_replace( $rm_var, $tamrank_var, $value );
            }
        }

        $value = preg_replace( '/\s{2,}/', ' ', $value );
        return trim( $value );
    }

    /* ------------------------------------------------------------------
     * Redirects (Rank Math Redirections module)
     * ----------------------------------------------------------------*/

    /**
     * Collect importable redirects from Rank Math.
     *
     * Rank Math stores redirects in the {$wpdb->prefix}rank_math_redirections
     * table: `sources` is a serialized array of
     * array( 'pattern' => string, 'comparison' => 'exact'|'contains'|'start'|'end'|'regex' );
     * one row can hold multiple sources (each importable source becomes its
     * own TamRank redirect towards the same url_to). Only active rows with a
     * status TamRank serves are importable; the rest is skipped. An exact
     * source stays an exact rule; the other four comparisons become a TamRank
     * pattern that matches what Rank Math matched (pattern_for()), and a
     * pattern TamRank_Redirect_Regex::validate() refuses is skipped and named
     * in 'refused'. The table only exists when the Redirections module was
     * ever enabled.
     *
     * Rank Math clears url_to itself the moment a rule is set to 410 or 451,
     * so those rows arrive here with an empty target. TamRank serves both
     * statuses without one, so the target requirement is applied per status
     * instead of to every row — otherwise every Gone rule a Rank Math user
     * built would be dropped on the way over.
     *
     * @return array {
     *     @type array $import  List of array( 'source' => string, 'target' => string, 'type' => string ),
     *                          plus 'match_type' => 'regex' for a pattern.
     *     @type int   $skipped Number of source patterns not importable.
     *     @type array $refused Patterns validate() refused: array( 'pattern' => string, 'reason' => string ).
     * }
     */
    public function get_redirects_to_import() {
        global $wpdb;

        $import  = array();
        $skipped = 0;
        $refused = array();

        $table = $wpdb->prefix . 'rank_math_redirections';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- existence check for a third-party table during admin-context migration; caching not applicable
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( $exists !== $table ) {
            return array( 'import' => array(), 'skipped' => 0 );
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read-only migration query on a third-party table; only the table identifier is interpolated, no user values; admin-context, caching not applicable
        $rows = $wpdb->get_results( "SELECT sources, url_to, header_code, status FROM {$table}" );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( empty( $rows ) ) {
            return array( 'import' => array(), 'skipped' => 0 );
        }

        // Same list create_redirect() validates against, filter included, so a
        // status an add-on allows migrates instead of being silently dropped.
        $allowed_types = apply_filters( 'tamrank_redirect_types', array( '301', '302', '307', '410', '451' ) );

        foreach ( $rows as $row ) {
            // Deliberately NOT maybe_unserialize(): core implements that as a
            // bare @unserialize(), so a serialised object in this third-party
            // column would be instantiated and its __wakeup()/__destruct() would
            // run. The is_array() check below cannot prevent that — it only sees
            // the result, long after the magic methods fired. allowed_classes
            // => false turns any object into __PHP_Incomplete_Class without
            // constructing it. The is_serialized() guard keeps the rest of the
            // behaviour identical to maybe_unserialize(): a plain (unserialised)
            // value is passed through untouched.
            $sources = $row->sources;
            if ( is_serialized( $sources ) ) {
                // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- third-party data; object instantiation is explicitly disabled via allowed_classes
                $sources = @unserialize( trim( $sources ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- malformed third-party payload must not emit a notice; the is_array() check below rejects it
            }
            if ( ! is_array( $sources ) ) {
                $skipped++;
                continue;
            }

            $type         = (string) (int) $row->header_code;
            $target       = (string) $row->url_to;
            $needs_target = self::status_needs_target( $type );

            // The server never reads the target of a 410 or a 451, so a leftover
            // url_to on such a row is noise in the redirect table, not data.
            if ( ! $needs_target ) {
                $target = '';
            }

            $row_usable = ( $row->status === 'active' )
                && in_array( $type, $allowed_types, true )
                && ( ! $needs_target || $target !== '' );

            foreach ( $sources as $source ) {
                if ( ! $row_usable || ! is_array( $source ) || empty( $source['pattern'] ) ) {
                    $skipped++;
                    continue;
                }
                // Rank Math itself reads an empty comparison as exact (Redirection::add_sources()).
                $comparison = empty( $source['comparison'] ) ? 'exact' : (string) $source['comparison'];
                if ( 'exact' === $comparison ) {
                    $import[] = array(
                        'source' => (string) $source['pattern'],
                        'target' => $target,
                        'type'   => $type,
                    );
                    continue;
                }

                $pattern = self::pattern_for( $comparison, (string) $source['pattern'] );
                if ( null === $pattern || ! class_exists( 'TamRank_Redirect_Regex' ) ) {
                    $skipped++;
                    continue;
                }
                $guard = TamRank_Redirect_Regex::validate( $pattern );
                if ( is_wp_error( $guard ) ) {
                    $skipped++;
                    $refused[] = array(
                        'pattern' => (string) $source['pattern'],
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
        }

        return array( 'import' => $import, 'skipped' => $skipped, 'refused' => $refused );
    }

    /**
     * A Rank Math comparison as a TamRank pattern that matches the same requests.
     *
     * What Rank Math does (DB::compare_sources(), Str::comparison() and the
     * Redirector, 1.0.280): it compares against the request path without the
     * query string and without its leading and trailing slashes ('blog/post'),
     * case-sensitively for every comparison but exact (the "ignore case" flag
     * is only ever read for exact), contains/start/end against the pattern with
     * its trailing slash cut off, and a regex as '@' . stripslashes( $pattern )
     * . '@' with no modifiers. TamRank matches a pattern case-insensitively
     * against '/blog/post/?query', so the pattern is rebased onto that: see
     * rebase_pattern().
     *
     * @param string $comparison contains, start, end or regex.
     * @param string $pattern    Pattern as Rank Math stored it.
     * @return string|null TamRank pattern, or null when Rank Math never matches
     *                     this source (or, for an empty start/end, would match
     *                     every URL: not something to bring over unasked).
     */
    private static function pattern_for( $comparison, $pattern ) {
        if ( 'regex' === $comparison ) {
            $regex = stripslashes( $pattern );
            // A pattern Rank Math cannot compile between its own '@' delimiters
            // never matched there either. An '@' inside the pattern always ends
            // up that way.
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an uncompilable third-party pattern is answered with null, not a warning.
            if ( '' === $regex || false === @preg_match( '@' . $regex . '@', '' ) ) {
                return null;
            }
            return self::rebase_pattern( $regex );
        }

        if ( ! in_array( $comparison, array( 'contains', 'start', 'end' ), true ) ) {
            return null;
        }

        $needle = untrailingslashit( $pattern );
        if ( '' === $needle ) {
            return null;
        }
        $quoted = preg_quote( $needle, '#' );

        if ( 'start' === $comparison ) {
            return self::rebase_pattern( '^' . $quoted );
        }
        if ( 'end' === $comparison ) {
            return self::rebase_pattern( $quoted . '$' );
        }
        return self::rebase_pattern( $quoted );
    }

    /**
     * Move a Rank Math regex from its subject ('blog/post') onto TamRank's
     * ('/blog/post/?query').
     *
     * Per top-level alternative: a leading ^ becomes ^/ (the start of the
     * path), an unanchored branch may start anywhere in the path but not in
     * the leading slash or the query, and a trailing $ (the end of the path)
     * also allows the trailing slash and a query after it. (?-i) puts back
     * the case-sensitivity TamRank otherwise adds. Only non-capturing groups
     * are added, so $1..$9 in the target keep pointing at the same captures.
     *
     * What stays different: a capture that runs to the end also takes the
     * trailing slash and the query (TamRank's own regex rules do the same),
     * and Rank Math's preg_replace() keeps any part of the path the pattern
     * did not match in the target, where TamRank uses the target as written.
     *
     * @param string $regex Pattern in Rank Math's terms, delimiters stripped.
     * @return string
     */
    private static function rebase_pattern( $regex ) {
        $branches = array();
        $start    = 0;
        $depth    = 0;
        $in_class = false;
        $length   = strlen( $regex );

        for ( $i = 0; $i < $length; $i++ ) {
            $char = $regex[ $i ];
            if ( '\\' === $char ) {
                $i++;
            } elseif ( $in_class ) {
                $in_class = ( ']' !== $char );
            } elseif ( '[' === $char ) {
                $in_class = true;
                // A ']' straight after '[' or '[^' is a literal, as PCRE reads it.
                if ( isset( $regex[ $i + 1 ] ) && '^' === $regex[ $i + 1 ] ) {
                    $i++;
                }
                if ( isset( $regex[ $i + 1 ] ) && ']' === $regex[ $i + 1 ] ) {
                    $i++;
                }
            } elseif ( '(' === $char ) {
                $depth++;
            } elseif ( ')' === $char ) {
                $depth--;
            } elseif ( '|' === $char && 0 === $depth ) {
                $branches[] = substr( $regex, $start, $i - $start );
                $start      = $i + 1;
            }
        }
        $branches[] = substr( $regex, $start );

        foreach ( $branches as $n => $branch ) {
            $head = '^/[^?]*?';
            if ( '' !== $branch && '^' === $branch[0] ) {
                $head   = '^/';
                $branch = substr( $branch, 1 );
            }
            $tail = '';
            if ( '$' === substr( $branch, -1 ) && 0 === strspn( strrev( substr( $branch, 0, -1 ) ), '\\' ) % 2 ) {
                $tail   = '/?(?:\\?.*)?$';
                $branch = substr( $branch, 0, -1 );
            }
            $branches[ $n ] = $head . '(?:' . $branch . ')' . $tail;
        }

        return '(?-i)' . implode( '|', $branches );
    }

    /**
     * Does a rule with this status code need a target URL?
     *
     * Asks TamRank_Redirect_Manager so the import cannot drift apart from the
     * form, the AJAX handler and the CSV import. The inline fallback mirrors
     * that method exactly and only exists so a missing class is never a fatal
     * — same defensive seam the scanner uses around count_creatable_redirects().
     *
     * @param string|int $status Status code.
     * @return bool True when a target URL is mandatory.
     */
    private static function status_needs_target( $status ) {
        if ( class_exists( 'TamRank_Redirect_Manager' ) ) {
            return TamRank_Redirect_Manager::status_needs_target( $status );
        }

        $code = (int) $status;

        return ( $code >= 300 && $code <= 399 );
    }

    /* ==================================================================
     * Term SEO — plain term meta
     *
     * Rank Math stores term SEO under the same key names it uses for posts
     * (confirmed against its own Yoast importer, which writes exactly these
     * keys with update_term_meta): rank_math_title, rank_math_description,
     * rank_math_focus_keyword, rank_math_canonical_url,
     * rank_math_facebook_*, and rank_math_robots as a serialised list. So
     * the term reader is the postmeta path pointed at termmeta, with the
     * same predicate-is-the-count discipline as the AIOSEO migrator.
     * ================================================================*/

    /** Term source key → TamRank term meta key. */
    private $term_key_map = array(
        'rank_math_title'                => '_tam_rank_meta_title',
        'rank_math_description'          => '_tam_rank_meta_description',
        'rank_math_focus_keyword'        => '_tam_rank_focus_keyword',
        'rank_math_canonical_url'        => '_tam_rank_canonical',
        'rank_math_facebook_title'       => '_tam_rank_social_title',
        'rank_math_facebook_description' => '_tam_rank_social_description',
        'rank_math_facebook_image'       => '_tam_rank_social_image',
    );

    /** Fields whose text is run through the term variable resolver. */
    private $term_resolved_keys = array(
        'rank_math_title',
        'rank_math_description',
        'rank_math_facebook_title',
        'rank_math_facebook_description',
    );

    /** @var string|null Cached resolved title separator */
    private $separator = null;

    /**
     * The WHERE + params shared by count_terms() and get_term_ids().
     *
     * Single source of truth: the card count and the batch selection are the
     * same query with a different SELECT. Robots is quoted in the LIKE so
     * 'noimageindex' cannot match 'noindex' — same guard the post card uses.
     *
     * @return array|null
     */
    private function term_query_parts() {
        global $wpdb;

        $tax = TamRank_Term_Migration::taxonomy_clause( 'tt' );
        if ( ! $tax ) {
            return null;
        }

        $text_keys    = array_keys( $this->term_key_map );
        $placeholders = implode( ', ', array_fill( 0, count( $text_keys ), '%s' ) );

        $params = $tax['params'];
        $params = array_merge( $params, $text_keys );
        $params[] = '%' . $wpdb->esc_like( '"noindex"' ) . '%';
        $params[] = '%' . $wpdb->esc_like( '"nofollow"' ) . '%';

        return array(
            'where'  => $tax['where'] . " AND (
                ( tm.meta_key IN ( {$placeholders} ) AND tm.meta_value <> '' )
                OR ( tm.meta_key = 'rank_math_robots' AND ( tm.meta_value LIKE %s OR tm.meta_value LIKE %s ) )
            )",
            'params' => $params,
        );
    }

    /**
     * Term IDs with importable Rank Math term data.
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

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only table identifiers and a runtime-built %s placeholder list are interpolated; every value goes through prepare(); read-only admin-context migration query, caching not applicable
        return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT tm.term_id
             FROM {$wpdb->termmeta} tm
             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
             WHERE " . $parts['where'] . "
             ORDER BY tm.term_id ASC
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

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only table identifiers and a runtime-built %s placeholder list are interpolated; every value goes through prepare(); read-only admin-context count, caching not applicable
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT tm.term_id)
             FROM {$wpdb->termmeta} tm
             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
             WHERE " . $parts['where'],
            ...$parts['params']
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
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

        $term_id = (int) $term_id;
        $term    = TamRank_Term_Migration::source_term( $term_id );
        if ( ! $term || is_wp_error( $term ) ) {
            return array( 'success' => true, 'migrated' => array(), 'skipped' => 0 );
        }

        foreach ( $this->term_key_map as $source_key => $target_key ) {
            $value = (string) get_term_meta( $term_id, $source_key, true );
            if ( '' === trim( $value ) ) {
                continue;
            }

            // Rank Math allows several focus keywords, comma separated; only
            // the first is the primary one (same rule as migrate_post()).
            if ( $source_key === 'rank_math_focus_keyword' && strpos( $value, ',' ) !== false ) {
                $value = trim( explode( ',', $value )[0] );
            }

            if ( in_array( $source_key, $this->term_resolved_keys, true ) ) {
                $value = $this->resolve_term_variables( $value, $term );
                if ( $value === null ) {
                    // A variable with no meaning on a term archive. TamRank
                    // prints term titles verbatim, so writing it would put a
                    // raw '%token%' in an indexed title.
                    $skipped++;
                    continue;
                }
            }

            TamRank_Term_Migration::write_text( $term_id, $value, $target_key, $migrated, $backup );
        }

        $this->migrate_term_robots( $term_id, $migrated, $backup );

        TamRank_Term_Migration::save_backup( $term_id, $migrated, $backup );

        return array(
            'success'  => true,
            'migrated' => $migrated,
            'skipped'  => $skipped,
        );
    }

    /**
     * rank_math_robots on a term — same serialised list, same hardening.
     *
     * The double-serialised guard is the one from migrate_robots(): term meta
     * is no more protected than post meta, and a bare maybe_unserialize()
     * would construct whatever object the bytes describe before the is_array()
     * check ever runs.
     */
    private function migrate_term_robots( $term_id, &$migrated, &$backup ) {
        $robots = get_term_meta( $term_id, 'rank_math_robots', true );
        if ( is_serialized( $robots ) ) {
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- third-party data; object instantiation is explicitly disabled via allowed_classes
            $robots = @unserialize( trim( $robots ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- malformed third-party payload must not emit a notice; the is_array() check below rejects it
        }

        if ( ! is_array( $robots ) || empty( $robots ) ) {
            return;
        }

        if ( in_array( 'noindex', $robots, true ) ) {
            TamRank_Term_Migration::write_flag( $term_id, '_tam_rank_noindex', $migrated, $backup );
        }
        if ( in_array( 'nofollow', $robots, true ) ) {
            TamRank_Term_Migration::write_flag( $term_id, '_tam_rank_nofollow', $migrated, $backup );
        }
    }

    /**
     * Resolve Rank Math term variables to literal text, or null when one is left.
     *
     * Deliberately not transform_variables(): that keeps TamRank tokens, and
     * TamRank resolves tokens for singular views only. On a term archive the
     * stored text is printed as it stands.
     *
     * The leftover check looks for Rank Math's own %word% / %word(args)%
     * shape, not for a bare '%': plain copy is full of percentages ('50%
     * korting') and dropping those fields would be worse than useless.
     *
     * @param string  $value
     * @param WP_Term $term
     * @return string|null
     */
    public function resolve_term_variables( $value, $term ) {
        $value = (string) $value;
        if ( strpos( $value, '%' ) === false ) {
            return $value;
        }

        $name        = (string) $term->name;
        $description = TamRank_Term_Migration::term_description( $term );

        $replacements = array(
            '%term%'             => $name,
            '%title%'            => $name,
            '%category%'         => $name,
            '%tag%'              => $name,
            '%term_description%' => $description,
            '%category_description%' => $description,
            '%tag_description%'  => $description,
            '%sitename%'         => get_bloginfo( 'name' ),
            '%sitedesc%'         => get_bloginfo( 'description' ),
            '%org_name%'         => get_bloginfo( 'name' ),
            '%sep%'              => $this->get_separator(),
            '%page%'             => '',
        );

        $value = str_replace( array_keys( $replacements ), array_values( $replacements ), $value );

        // Anything left in Rank Math's variable shape is one this migration
        // cannot stand behind (an author, a counter, the current year).
        if ( preg_match( '/%[a-z_]{2,}(\([^)]*\))?%/i', $value ) ) {
            return null;
        }

        return TamRank_Term_Migration::tidy( $value );
    }

    /**
     * Rank Math's title separator as real text.
     *
     * One plain character in rank-math-options-titles['title_separator']
     * (Helper::get_settings('titles.title_separator')); its own default is
     * the dash.
     *
     * @return string
     */
    private function get_separator() {
        if ( $this->separator !== null ) {
            return $this->separator;
        }

        $this->separator = '-';

        $titles = get_option( 'rank-math-options-titles', array() );
        if ( is_array( $titles ) && isset( $titles['title_separator'] ) ) {
            $decoded = trim( html_entity_decode( (string) $titles['title_separator'], ENT_QUOTES ) );
            if ( '' !== $decoded ) {
                $this->separator = $decoded;
            }
        }

        return $this->separator;
    }
}
