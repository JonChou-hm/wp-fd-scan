<?php
/**
 * TamRank Term Migration — shared contract
 *
 * Category, tag and product-category SEO is term data, not post data. The
 * three source readers (Yoast / Rank Math / AIOSEO) each know their own
 * storage, but they all write through this one contract so the promise the
 * wizard makes — "we never overwrite, and you can go back" — means the same
 * thing for a term as it does for a post:
 *
 *   - never overwrite an existing TamRank term value;
 *   - record the original in _tamrank_migration_backup TERM meta, merging
 *     into a backup from an earlier run so the first-recorded original wins;
 *   - restore is the mirror image (TamRank_Rollback drains the same key).
 *
 * It also owns the two things the readers must agree on: which taxonomies
 * are in scope, and how a source template variable is resolved.
 *
 * On variables, deliberately unlike the post path: TamRank resolves %title%
 * and friends only for singular views (tamrank_replace_dynamic_variables()
 * takes a post ID and returns the text untouched without one), and the term
 * output path in tam-rank.php prints _tam_rank_meta_title / -description
 * verbatim. A token written into a term field would therefore be indexed as
 * literal text. So term migration RESOLVES the source variable to real text
 * at import time, and a field carrying a variable it cannot resolve is
 * handed back to the user instead of migrated.
 *
 * @since 1.3.10
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TamRank_Term_Migration {

    /** @var string Backup key — same name as the post backup, in term meta. */
    const BACKUP_KEY = '_tamrank_migration_backup';

    /** @var array|null Cached taxonomy scope (per request) */
    private static $taxonomies = null;

    /* ------------------------------------------------------------------
     * Scope
     * ----------------------------------------------------------------*/

    /**
     * Taxonomies a migration may write to.
     *
     * Exactly the set TamRank_Taxonomy_Meta::register_taxonomy_hooks()
     * renders its term fields on. Importing into a taxonomy TamRank cannot
     * even show would inflate the card count with rows nobody can see or
     * correct.
     *
     * @return string[]
     */
    public static function taxonomies() {
        if ( self::$taxonomies !== null ) {
            return self::$taxonomies;
        }

        $taxonomies = get_taxonomies( array( 'public' => true ) );
        if ( ! is_array( $taxonomies ) ) {
            $taxonomies = array();
        }

        self::$taxonomies = array_values( array_map( 'strval', $taxonomies ) );

        return self::$taxonomies;
    }

    /**
     * The taxonomy half of a term WHERE clause, against a term_taxonomy alias.
     *
     * Both the card count and the batch selection build their query from this
     * one call, so the two can never drift apart.
     *
     * @param string $alias SQL alias of the term_taxonomy table.
     * @return array|null { @type string $where, @type array $params } or null when nothing is in scope.
     */
    public static function taxonomy_clause( $alias = 'tt' ) {
        $taxonomies = self::taxonomies();
        if ( empty( $taxonomies ) ) {
            return null;
        }

        return array(
            'where'  => $alias . '.taxonomy IN ( ' . implode( ', ', array_fill( 0, count( $taxonomies ), '%s' ) ) . ' )',
            'params' => $taxonomies,
        );
    }

    /* ------------------------------------------------------------------
     * Write contract
     * ----------------------------------------------------------------*/

    /**
     * Write one text value to a TamRank term meta key.
     *
     * Mirrors TamRank_AIOSEO_Migrator::migrate_text_field() line for line:
     * strict emptiness (never empty(): a literal '0' is data), never
     * overwrite, record the original.
     *
     * @param int    $term_id
     * @param string $value      Already-resolved text.
     * @param string $target_key TamRank term meta key.
     * @param array  $migrated   Collected written keys (by reference).
     * @param array  $backup     Collected originals (by reference).
     * @return bool Whether a value was written.
     */
    public static function write_text( $term_id, $value, $target_key, &$migrated, &$backup ) {
        $value = (string) $value;
        if ( '' === trim( $value ) ) {
            return false;
        }

        $existing = get_term_meta( $term_id, $target_key, true );
        if ( ! empty( $existing ) ) {
            return false;
        }

        $backup[ $target_key ] = $existing;
        update_term_meta( $term_id, $target_key, $value );
        $migrated[] = $target_key;

        return true;
    }

    /**
     * Write a robots flag (mirrors the post path's migrate_flag()).
     *
     * @param int    $term_id
     * @param string $target_key
     * @param array  $migrated
     * @param array  $backup
     * @return bool
     */
    public static function write_flag( $term_id, $target_key, &$migrated, &$backup ) {
        $existing = get_term_meta( $term_id, $target_key, true );
        if ( ! empty( $existing ) ) {
            return false;
        }

        $backup[ $target_key ] = $existing;
        update_term_meta( $term_id, $target_key, 1 );
        $migrated[] = $target_key;

        return true;
    }

    /**
     * Persist the backup for one term, merging an earlier run's entries in.
     *
     * Existing keys win, exactly like the post migrators do: the value that
     * was there before the FIRST migration is the one a rollback must give
     * back, not the one the second run happened to find.
     *
     * @param int   $term_id
     * @param array $migrated
     * @param array $backup
     * @return void
     */
    public static function save_backup( $term_id, array $migrated, array $backup ) {
        if ( empty( $migrated ) ) {
            return;
        }

        $existing_backup = get_term_meta( $term_id, self::BACKUP_KEY, true );
        if ( is_array( $existing_backup ) ) {
            $backup = array_merge( $backup, $existing_backup );
        }

        update_term_meta( $term_id, self::BACKUP_KEY, $backup );
    }

    /**
     * Does this site still hold a term backup to roll back to?
     *
     * Read by the dashboard's rollback offer, which asked the postmeta table
     * only — a terms-only migration would otherwise leave the user without a
     * way back on the very screen that promises one.
     *
     * @return bool
     */
    public static function has_backups() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- existence check on core termmeta; only the table identifier is interpolated; admin-context read, caching not applicable
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key = %s LIMIT 1",
            self::BACKUP_KEY
        ) );
    }

    /* ------------------------------------------------------------------
     * Variable resolution helpers
     * ----------------------------------------------------------------*/

    /**
     * The term behind a source row, exactly as stored.
     *
     * Not get_term(): WPML hooks its 'get_term' filter (auto_adjust_ids) and
     * hands back the translation in the current language, so a German category
     * would resolve #taxonomy_title to its Dutch name. WP_Term::get_instance()
     * is the lookup get_term() itself starts with, minus those filters.
     *
     * @param int $term_id
     * @return WP_Term|false
     */
    public static function source_term( $term_id ) {
        $term = WP_Term::get_instance( (int) $term_id );
        return ( $term instanceof WP_Term ) ? $term : false;
    }

    /**
     * A term's description as plain text, for a %term_description% style tag.
     *
     * @param WP_Term $term
     * @return string
     */
    public static function term_description( $term ) {
        if ( ! isset( $term->description ) ) {
            return '';
        }

        return trim( wp_strip_all_tags( (string) $term->description ) );
    }

    /**
     * Make a value safe to use as a preg_replace REPLACEMENT.
     *
     * Separators and term names are free text and land in the replacement
     * slot: an unescaped '$1' or '\1' would act as a backreference and
     * silently eat or leak the token it was supposed to replace.
     *
     * @param string $value
     * @return string
     */
    public static function esc_replacement( $value ) {
        return strtr( (string) $value, array( '\\' => '\\\\', '$' => '\\$' ) );
    }

    /**
     * Collapse double spaces and trim — the tail of every resolver.
     *
     * @param string $value
     * @return string
     */
    public static function tidy( $value ) {
        return trim( preg_replace( '/\s{2,}/', ' ', (string) $value ) );
    }

    /* ------------------------------------------------------------------
     * Reporting
     * ----------------------------------------------------------------*/

    /**
     * The one report line the term phase adds, or '' when there is no news.
     *
     * Only says something when fields were left behind; a run in which
     * everything came over needs no remark, and adding one would cost the
     * wizard its zero-remarks result card for no reason.
     *
     * @param int $terms   Terms the batch walked.
     * @param int $skipped Fields handed back to the user.
     * @return string
     */
    public static function report_line( $terms, $skipped ) {
        if ( $skipped < 1 ) {
            return '';
        }

        return sprintf(
            // translators: %1$d = number of terms migrated, %2$d = number of fields left behind.
            __( 'Category and tag SEO: %1$d terms moved over, %2$d fields left behind because they use a variable that does not work on a category page.', 'tam-rank' ),
            (int) $terms,
            (int) $skipped
        );
    }
}
