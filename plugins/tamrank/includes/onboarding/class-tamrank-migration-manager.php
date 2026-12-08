<?php
/**
 * TamRank Migration Manager
 *
 * Orchestrates batch migration from Yoast/Rank Math to TamRank.
 * Processes 50 posts per AJAX call, tracks state in options.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TamRank_Migration_Manager {

    /** @var int Max posts per batch */
    const BATCH_SIZE = 50;

    /** @var string Option key for migration state */
    const STATE_OPTION = 'tamrank_migration_state';

    /**
     * Offset at which the term phase begins.
     *
     * Terms are not posts: they live in another table, are selected by
     * another predicate and need their own pagination. Rather than teach the
     * wizard's batch loop a second dimension, the phase is encoded in the one
     * number that loop already carries around. The post phase can never reach
     * this value (it advances 50 at a time over post rows), and because the
     * browser echoes next_offset back verbatim there is no second piece of
     * state that a cached tamrank-onboarding.js could get out of step with.
     */
    const TERM_OFFSET_BASE = 1000000000;

    /**
     * The URL guard runs before everything else, on its own offset space. It
     * hands the loop back to offset 0 when it is done.
     */
    const GUARD_OFFSET_BASE = 2000000000;

    /** @var string Option row used as the batch write lock (see acquire_lock) */
    const LOCK_OPTION = 'tamrank_migration_lock';

    /** @var int Seconds after which a lock left behind by a dead request is taken over */
    const LOCK_TIMEOUT = 30;

    /** @var int Microseconds to wait for a lock somebody else holds before giving up */
    const LOCK_WAIT_US = 500000;

    /** @var int Poll interval while waiting */
    const LOCK_POLL_US = 25000;

    public function __construct() {
        // Load dependencies
        if ( ! class_exists( 'TamRank_SEO_Scanner' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-seo-scanner.php';
        }
        if ( ! class_exists( 'TamRank_Yoast_Migrator' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-yoast-migrator.php';
        }
        if ( ! class_exists( 'TamRank_RankMath_Migrator' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-rankmath-migrator.php';
        }
        if ( ! class_exists( 'TamRank_AIOSEO_Migrator' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-aioseo-migrator.php';
        }
        if ( ! class_exists( 'TamRank_Term_Migration' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-term-migration.php';
        }
        if ( ! class_exists( 'TamRank_Option_Backup' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-option-backup.php';
        }
        if ( ! class_exists( 'TamRank_Settings_Migrator' ) ) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-settings-migrator.php';
        }
    }

    /**
     * Run a single batch of migration.
     *
     * @param array       $categories  Selected categories to migrate
     * @param int         $offset      Current offset
     * @param string|null $source      Explicit source plugin chosen in the
     *                                 wizard ('yoast'|'rankmath'|'aioseo');
     *                                 null = legacy auto-detect.
     * @param array       $options     Wizard choices that are not categories, currently
     *                                 'robots_conflict' => 'keep'|'replace'.
     * @return array {
     *     @type int    $processed     Items processed in this batch
     *     @type int    $next_offset   Offset for next batch
     *     @type bool   $done          Whether migration is complete
     *     @type array  $errors        Errors encountered in this batch
     *     @type array  $notes         Plain-language report lines for this batch
     *     @type int    $written       Values actually written in this batch
     *     @type int    $skipped_items Source items deliberately left behind
     * }
     */
    public function run_batch( $categories, $offset = 0, $source = null, $options = array() ) {
        // Prevent PHP timeout
        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- best-effort execution-time raise for batch processing; degrades gracefully if disabled
        }

        if ( is_string( $source ) && $source !== '' ) {
            // Explicit source from the wizard: never re-detect (re-detection
            // per batch could silently flip the source mid-migration).
            $plugin = $source;
        } else {
            // Legacy path: detect source plugin (bit-for-bit the old behaviour).
            $scanner   = new TamRank_SEO_Scanner();
            $detection = $scanner->detect_seo_plugin();

            if ( ! $detection['plugin'] ) {
                return array(
                    'processed'     => 0,
                    'next_offset'   => 0,
                    'done'          => true,
                    'errors'        => array(),
                    'notes'         => array(),
                    'written'       => 0,
                    'skipped_items' => 0,
                );
            }
            $plugin = $detection['plugin'];
        }

        // Get migrator
        $migrator = $this->get_migrator( $plugin );
        if ( ! $migrator ) {
            return array(
                'processed'     => 0,
                'next_offset'   => 0,
                'done'          => true,
                // translators: %s is the detected (but unsupported) SEO plugin identifier.
                'errors'        => array( sprintf( __('Unknown SEO plugin: %s', 'tam-rank'), $plugin ) ),
                'notes'         => array(),
                'written'       => 0,
                'skipped_items' => 0,
            );
        }

        $guard = $this->run_url_guard( $categories, $offset, $plugin );
        if ( $guard ) {
            return $guard;
        }

        // The term phase runs after the post phase, on its own offset space.
        // Everything the first batch does once (option backup, redirects,
        // settings) already happened by the time an offset gets here.
        if ( $offset >= self::TERM_OFFSET_BASE ) {
            return $this->run_term_batch( $migrator, $categories, $offset - self::TERM_OFFSET_BASE, $plugin );
        }

        // Back up the site-wide options this migration may touch, before anything is
        // written - and only those. Capturing an option whose category is not selected
        // would let a later rollback silently reset a robots.txt or sitemap
        // configuration the user changed himself after the migration. Idempotent per
        // option: an entry from an earlier run is kept, never replaced, and a later
        // migration that adds a new category captures that option at that moment.
        if ( $offset === 0 ) {
            TamRank_Option_Backup::capture(
                TamRank_Option_Backup::options_for_categories( $categories )
            );
        }

        // Redirects are not post-based: import them once, at the start of
        // the first batch, before the post loop. The category key itself is
        // harmless further down (migrate_post/get_source_keys ignore it).
        $redirect_processed = 0;
        $redirect_errors    = array();
        $redirect_notes     = array();
        $redirect_skipped   = 0;
        if ( $offset === 0 && in_array( 'redirects', $categories, true ) ) {
            $redirect_result    = $this->migrate_redirects( $migrator );
            $redirect_processed = $redirect_result['imported'];
            $redirect_errors    = $redirect_result['errors'];
            $redirect_notes     = $redirect_result['notes'];
            $redirect_skipped   = $redirect_result['skipped'];
        }

        // robots.txt and sitemap configuration are site-wide too: import them once, on
        // the first batch. Both categories are optional and independent of each other.
        $settings_processed = 0;
        $settings_changed   = 0;
        $settings_errors    = array();
        $settings_notes     = array();
        $url_guard          = null;
        if ( $offset === 0 ) {
            $settings_migrator  = new TamRank_Settings_Migrator( $plugin );
            $settings_result    = $settings_migrator->run( $categories, (array) $options );
            $settings_processed = $settings_result['imported'];
            $settings_changed   = $settings_result['changed'];
            $settings_errors    = $settings_result['errors'];
            $settings_notes     = $settings_result['notes'];
            $url_guard          = isset( $settings_result['url_guard'] ) ? $settings_result['url_guard'] : null;
        }

        // What this batch really put on disk. Separate from $processed on
        // purpose: $processed counts items handled (a post that turned out to
        // have nothing new counts, and should - it is progress), while $written
        // counts values that were not there before. A second migration on the
        // same site handles everything again and writes nothing, and only
        // $written can tell the report which of the two happened.
        $written = $redirect_processed + $settings_changed;

        // Get posts with source data
        $post_ids = $this->get_posts_with_data( $migrator, $categories, $offset );

        if ( empty( $post_ids ) ) {
            // Nothing left in posts is not the end of the run when terms are
            // still to come; hand the loop the first term offset instead.
            $terms_follow = $this->terms_follow( $migrator, $categories );
            $next_offset  = $terms_follow ? self::TERM_OFFSET_BASE : $offset;

            $this->save_state( $terms_follow ? 'in_progress' : 'completed', $categories, $next_offset, $plugin );

            return array(
                'processed'     => $redirect_processed + $settings_processed,
                'next_offset'   => $next_offset,
                'done'          => ! $terms_follow,
                'errors'        => array_merge( $redirect_errors, $settings_errors ),
                'notes'         => array_merge( $settings_notes, $redirect_notes ),
                'url_guard'     => $url_guard,
                'written'       => $written,
                'skipped_items' => $redirect_skipped,
            );
        }

        // Save state as in_progress
        $this->save_state( 'in_progress', $categories, $offset, $plugin );

        // Process batch
        $processed = $redirect_processed + $settings_processed;
        $errors    = array_merge( $redirect_errors, $settings_errors );
        // Posts that got a schema type written. The plan counts posts with a
        // schema choice in the source, also the ones the migrator leaves to
        // TamRank's own detection (an Article on a page) or where TamRank had
        // one already; the report shows this number instead.
        $schema_written = 0;

        foreach ( $post_ids as $post_id ) {
            try {
                $result = $migrator->migrate_post( $post_id, $categories );
                if ( $result['success'] ) {
                    $processed++;
                }
                // Every migrator fills 'migrated' with the target keys it actually
                // wrote, and leaves it empty when TamRank already had the value.
                if ( ! empty( $result['migrated'] ) ) {
                    $written += count( $result['migrated'] );
                    if ( in_array( 'tamrank_schema_type', $result['migrated'], true ) ) {
                        $schema_written++;
                    }
                }
            } catch ( \Exception $e ) {
                $errors[] = sprintf(
                    'Post %d (%s): %s',
                    $post_id,
                    get_the_title( $post_id ),
                    $e->getMessage()
                );
            }
        }

        $next_offset = $offset + self::BATCH_SIZE;
        $done = count( $post_ids ) < self::BATCH_SIZE;

        // The post phase ended, but the run has not: terms go next.
        if ( $done && $this->terms_follow( $migrator, $categories ) ) {
            $done        = false;
            $next_offset = self::TERM_OFFSET_BASE;
        }

        if ( $done ) {
            $this->save_state( 'completed', $categories, $next_offset, $plugin );
        } else {
            $this->save_state( 'in_progress', $categories, $next_offset, $plugin );
        }

        return array(
            'processed'      => $processed,
            'next_offset'    => $next_offset,
            'done'           => $done,
            'errors'         => $errors,
            'notes'          => array_merge( $settings_notes, $redirect_notes ),
            'url_guard'      => $url_guard,
            'written'        => $written,
            'skipped_items'  => $redirect_skipped,
            'schema_written' => $schema_written,
        );
    }

    /**
     * The URL guard's turn in the batch loop: every address measured before
     * the first write, one portion per call. Null once there is nothing left
     * to measure, so the migration proper can start.
     *
     * @param array  $categories
     * @param int    $offset
     * @param string $plugin
     * @return array|null A batch reply, or null.
     */
    private function run_url_guard( $categories, $offset, $plugin ) {
        if ( ! class_exists( 'TamRank_Url_Guard' ) || ! in_array( TamRank_Settings_Migrator::CATEGORY_URL_BASES, (array) $categories, true ) ) {
            return null;
        }
        if ( 0 !== $offset && $offset < self::GUARD_OFFSET_BASE ) {
            return null;
        }
        $settings_migrator = new TamRank_Settings_Migrator( $plugin );
        if ( ! $settings_migrator->url_bases_in_use() ) {
            return null;
        }
        if ( 0 === $offset ) {
            if ( null !== TamRank_Url_Guard::verdict( $settings_migrator->url_bases_target(), $plugin ) ) {
                return null;
            }
            // Begin alone: counting and the rules snapshot are the heaviest
            // part, the first portion goes in the next request.
            $progress = TamRank_Url_Guard::begin( $settings_migrator->url_bases_target(), $plugin, $settings_migrator->source_url_bases() );
        } else {
            $progress = TamRank_Url_Guard::step();
        }
        return array(
            'processed'     => 0,
            'next_offset'   => $progress['done'] ? 0 : self::GUARD_OFFSET_BASE + $progress['checked'],
            'done'          => false,
            'guard'         => true,
            'errors'        => array(),
            'notes'         => array(),
            'written'       => 0,
            'skipped_items' => 0,
        );
    }

    /**
     * Get the appropriate migrator instance.
     */
    private function get_migrator( $plugin ) {
        switch ( $plugin ) {
            case 'yoast':
                return new TamRank_Yoast_Migrator();
            case 'rankmath':
                return new TamRank_RankMath_Migrator();
            case 'aioseo':
                return new TamRank_AIOSEO_Migrator();
            default:
                return null;
        }
    }

    /**
     * Get post IDs that have source SEO data.
     */
    private function get_posts_with_data( $migrator, $categories, $offset ) {
        global $wpdb;

        // Table-backed sources (AIOSEO) select their own post IDs; the
        // method_exists seam mirrors the get_redirects_to_import precedent.
        if ( method_exists( $migrator, 'get_post_ids' ) ) {
            return $migrator->get_post_ids( $categories, $offset, self::BATCH_SIZE );
        }

        $source_keys = $migrator->get_all_source_keys( $categories );
        if ( empty( $source_keys ) ) {
            return array();
        }

        $placeholders = implode( ', ', array_fill( 0, count( $source_keys ), '%s' ) );
        $args = $source_keys;
        $args[] = $offset;
        $args[] = self::BATCH_SIZE;

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only table identifiers + a runtime-built %s,%s IN() placeholder string are interpolated; all user values use prepare() placeholders and the placeholder count matches the $args array; direct read on core postmeta/posts in admin migration context, caching not applicable
        return $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT pm.post_id
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
             WHERE pm.meta_key IN ($placeholders)
             AND pm.meta_value != ''
             AND p.post_status IN ('publish', 'draft', 'pending', 'future', 'private')
             ORDER BY pm.post_id ASC
             LIMIT %d, %d",
            ...$args
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * Save migration state to options.
     *
     * The source key is an audit trail of which plugin actually ran. The
     * Import/export screen reads status + updated_at for its "migration done"
     * card (admin/settings-page.php), and the rollback deletes the option.
     *
     * Deliberately NOT under the batch lock: this is a plain write, so
     * serialising it would not change which of two concurrent batches writes
     * last. A double-click can therefore have the duplicate first batch park
     * the card on in_progress right after the real chain wrote completed - and
     * it corrects itself, because that duplicate chain runs to its own end and
     * writes completed too. The lock exists for the read-modify-write next
     * door, where last-writer-wins destroys data instead of delaying a label.
     */
    private function save_state( $status, $categories, $offset, $source = null ) {
        update_option( self::STATE_OPTION, array(
            'status'     => $status,
            'categories' => $categories,
            'offset'     => $offset,
            'source'     => $source,
            'updated_at' => current_time( 'mysql' ),
        ) );
    }

    /**
     * Does a term phase follow the post phase for this run?
     *
     * Same method_exists seam the table-backed post selection uses: a source
     * without a term reader simply has no term phase, and the wizard never
     * offers the card for it either (the scanner asks the same question).
     *
     * @param object $migrator
     * @param array  $categories
     * @return bool
     */
    private function terms_follow( $migrator, $categories ) {
        return in_array( 'terms', (array) $categories, true )
            && method_exists( $migrator, 'get_term_ids' )
            && method_exists( $migrator, 'migrate_term' );
    }

    /**
     * One batch of the term phase.
     *
     * Reports in the same shape as the post phase so the wizard's loop, log
     * and result card need to know nothing about terms. 'processed' counts
     * terms handled (progress, including a term that turned out to have
     * nothing new), 'written' counts values that were not there before, and
     * 'skipped_items' counts source fields deliberately left behind because
     * they carry a variable TamRank cannot resolve on an archive page.
     *
     * @param object      $migrator
     * @param array       $categories
     * @param int         $term_offset Offset within the term phase.
     * @param string|null $plugin
     * @return array
     */
    private function run_term_batch( $migrator, $categories, $term_offset, $plugin ) {
        $term_ids  = $migrator->get_term_ids( $term_offset, self::BATCH_SIZE );
        $processed = 0;
        $written   = 0;
        $skipped   = 0;
        $errors    = array();

        foreach ( $term_ids as $term_id ) {
            try {
                $result = $migrator->migrate_term( (int) $term_id );
                if ( ! empty( $result['success'] ) ) {
                    $processed++;
                }
                if ( ! empty( $result['migrated'] ) ) {
                    $written += count( $result['migrated'] );
                }
                if ( ! empty( $result['skipped'] ) ) {
                    $skipped += (int) $result['skipped'];
                }
            } catch ( \Exception $e ) {
                $term     = TamRank_Term_Migration::source_term( $term_id );
                $errors[] = sprintf(
                    'Term %d (%s): %s',
                    (int) $term_id,
                    ( $term && ! is_wp_error( $term ) ) ? $term->name : '',
                    $e->getMessage()
                );
            }
        }

        $done        = count( $term_ids ) < self::BATCH_SIZE;
        $next_offset = self::TERM_OFFSET_BASE + $term_offset + self::BATCH_SIZE;

        $this->save_state( $done ? 'completed' : 'in_progress', $categories, $next_offset, $plugin );

        // One report line, and only when there is news: a field left behind
        // is something the user has to finish by hand.
        $notes = array();
        $note  = TamRank_Term_Migration::report_line( $processed, $skipped );
        if ( '' !== $note ) {
            $notes[] = $note;
        }

        return array(
            'processed'     => $processed,
            'next_offset'   => $next_offset,
            'done'          => $done,
            'errors'        => $errors,
            'notes'         => $notes,
            'written'       => $written,
            'skipped_items' => $skipped,
        );
    }

    /**
     * Import redirects from the source plugin into tam_rank_redirects.
     *
     * Runs once per migration (first batch). Reuses
     * TamRank_Redirect_Manager::create_redirect() so normalisation,
     * duplicate protection (UNIQUE source_url) and type validation are
     * identical to manually created redirects. Every created row ID is
     * recorded in the tamrank_migration_redirect_ids option so rollback
     * can delete exactly what the migration created — and nothing else.
     *
     * @param TamRank_Yoast_Migrator|TamRank_RankMath_Migrator|TamRank_AIOSEO_Migrator $migrator
     * @return array { @type int $imported, @type array $errors, @type array $notes, @type int $skipped }
     */
    private function migrate_redirects( $migrator ) {
        if ( ! method_exists( $migrator, 'get_redirects_to_import' ) ) {
            return array( 'imported' => 0, 'errors' => array(), 'notes' => array(), 'skipped' => 0 );
        }

        global $wpdb, $tam_rank_redirect_manager;
        if ( ! ( $tam_rank_redirect_manager instanceof TamRank_Redirect_Manager ) ) {
            return array(
                'imported' => 0,
                'errors'   => array( __( 'Redirects: redirect manager unavailable, category skipped.', 'tam-rank' ) ),
                'notes'    => array(),
                'skipped'  => 0,
            );
        }

        $result   = $migrator->get_redirects_to_import();
        $imported = 0;
        $skipped  = $result['skipped'];

        // Collected locally and merged in at the end (see append_redirect_ids).
        // Reading the stored list here and writing it back after the loop is
        // what let a double-click lose IDs: two batches both read the old list,
        // and the one that finished last wiped the other one's rows out of it.
        $new_ids  = array();

        foreach ( $result['import'] as $redirect ) {
            // A pattern goes in as a pattern: exact would run it through the
            // URL cleaner and refuse it as a pattern typed into the wrong field.
            $created = $tam_rank_redirect_manager->create_redirect(
                $redirect['source'],
                $redirect['target'],
                $redirect['type'],
                false,
                isset( $redirect['match_type'] ) ? $redirect['match_type'] : 'exact'
            );

            if ( is_wp_error( $created ) ) {
                // 'redirect_exists' = the safety promise (existing TamRank
                // data is never overwritten) — count as skipped, not error.
                $skipped++;
                continue;
            }

            $new_ids[] = (int) $created;
            $imported++;

            // Stamp the provenance AFTER the row exists, deliberately: this
            // must not touch how the row is created. create_redirect() is
            // called exactly as the Redirect Manager form calls it, so
            // normalisation, type validation and the UNIQUE source_url skip
            // behave identically — an imported redirect is still refused when
            // the user already has a rule for that source.
            //
            // Without this the row falls back on the column default 'manual'
            // and the Redirect Manager's Auto/Manual filter put a wizard import
            // on the same heap as something the user typed. Rollback always
            // knew better (it reads tamrank_migration_redirect_ids), so the
            // screen was the only place where the two were indistinguishable.
            //
            // Same shape as the suggestions path (class-redirect-suggestions.php:
            // create, then stamp), keyed on the returned id rather than the
            // source URL. A failing update means the created_by column is not
            // there yet on this install; the row is correct either way and the
            // filter falls back on the old two buckets.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- write operation on a custom plugin table (tam_rank_redirects); admin-context update, caching not applicable.
            $wpdb->update(
                $wpdb->prefix . 'tam_rank_redirects',
                array( 'created_by' => 'import' ),
                array( 'id' => (int) $created ),
                array( '%s' ),
                array( '%d' )
            );
        }

        $this->append_redirect_ids( $new_ids );

        // A skipped redirect is news, not a failure: a pattern TamRank refuses,
        // an inactive rule, or a source the user already has a rule for. Putting
        // that line in errors[] turned a run in which nothing went wrong into
        // "Migration complete with remarks" and cost it its zero-errors badge.
        // It belongs in the report, next to the robots.txt and sitemap lines.
        $notes = array();
        if ( $skipped > 0 ) {
            $notes[] = sprintf(
                // translators: %1$d = imported redirects, %2$d = skipped entries (regex/duplicate/unsupported).
                __( 'Redirects: %1$d imported, %2$d skipped (regex, duplicate or unsupported type).', 'tam-rank' ),
                $imported,
                $skipped
            );
        }

        // Each pattern the safety check refused is named, with the reason, so
        // it can be rebuilt by hand: the count above alone does not say which.
        foreach ( isset( $result['refused'] ) ? (array) $result['refused'] : array() as $refused ) {
            $notes[] = sprintf(
                // translators: %1$s = a redirect pattern from the old SEO plugin, %2$s = why TamRank does not accept it.
                __( 'Redirects: the pattern %1$s was not taken over. %2$s', 'tam-rank' ),
                $refused['pattern'],
                $refused['reason']
            );
        }

        return array(
            'imported' => $imported,
            'errors'   => array(),
            'notes'    => $notes,
            'skipped'  => $skipped,
        );
    }


    /**
     * Add redirect row IDs to the rollback list without losing another
     * batch's IDs.
     *
     * tamrank_migration_redirect_ids is what rollback deletes redirects by, so
     * an ID that falls out of it is a redirect the migration created and the
     * rollback will never remove. The list used to be read at the top of
     * migrate_redirects() and written back after the import loop; a double
     * click on the wizard fires two AJAX batches, the second reads the list
     * before the first writes it, and the last write wipes the other's rows.
     *
     * Two things fix it, in this order of importance: the merge (re-read the
     * stored list here and add to it, never replace it) and the lock (close
     * the remaining read-to-write window). The merge is what makes the write
     * lossless, which is why it still runs when the lock cannot be taken.
     *
     * @param array $new_ids Row IDs created by this batch.
     * @return void
     */
    private function append_redirect_ids( array $new_ids ) {
        if ( empty( $new_ids ) ) {
            return;
        }

        $locked = $this->acquire_lock();

        $ids = get_option( 'tamrank_migration_redirect_ids', array() );
        if ( ! is_array( $ids ) ) {
            $ids = array();
        }

        $ids = array_values( array_unique( array_map( 'absint', array_merge( $ids, $new_ids ) ) ) );
        update_option( 'tamrank_migration_redirect_ids', $ids, false );

        if ( $locked ) {
            $this->release_lock();
        }
    }

    /**
     * Claim the batch write lock.
     *
     * INSERT IGNORE against the options table's UNIQUE option_name index is the
     * one atomic claim that table offers: exactly one of two simultaneous
     * requests gets a row back. add_option() cannot do this - it is a read
     * followed by a write, and both requests pass the read. Same primitive
     * WP core uses in WP_Upgrader::create_lock().
     *
     * A request that dies mid-batch would hold the row forever, so a claim
     * older than LOCK_TIMEOUT is taken over instead of waited on. Waiting is
     * bounded by LOCK_WAIT_US; after that the caller proceeds without the lock
     * rather than dropping the batch on the floor.
     *
     * @return bool Whether the lock is held by this request.
     */
    private function acquire_lock() {
        global $wpdb;

        $deadline = microtime( true ) + ( self::LOCK_WAIT_US / 1000000 );

        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic lock claim; the return value of the INSERT is the lock, and no cache layer can answer "did I win it?"
            $claimed = $wpdb->query( $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )",
                self::LOCK_OPTION,
                (string) time()
            ) );

            if ( $claimed ) {
                return true;
            }

            // Read the holder's timestamp off the table rather than through
            // get_option(): the row was written behind the options cache, so
            // the cache can still be holding "this option does not exist".
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see above; a cached answer is exactly what must not be used here
            $held = $wpdb->get_var( $wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                self::LOCK_OPTION
            ) );

            if ( null === $held ) {
                // Released between the two queries; try to claim it.
                continue;
            }

            if ( ( time() - (int) $held ) > self::LOCK_TIMEOUT ) {
                $this->release_lock();
                continue;
            }

            usleep( self::LOCK_POLL_US ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged, WordPress.PHP.DevelopmentFunctions -- bounded poll on a lock that is held for a couple of option writes; the loop gives up after LOCK_WAIT_US
        } while ( microtime( true ) < $deadline );

        return false;
    }

    /**
     * Release the batch write lock.
     *
     * delete_option() and not a direct DELETE: it clears the options cache
     * entry the claim wrote behind its back.
     *
     * @return void
     */
    private function release_lock() {
        delete_option( self::LOCK_OPTION );
    }

}
