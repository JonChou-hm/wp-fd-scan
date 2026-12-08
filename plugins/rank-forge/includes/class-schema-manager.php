<?php
/**
 * Centralised database schema manager for Rank Forge.
 *
 * Owns the per-table dbDelta DDL and the version-pin pattern that was
 * previously baked only into RANKFORGE_Redirects::maybe_create_table.
 * Each table has its own option flag so a schema bump on one table never
 * forces a no-op rebuild of unrelated tables.
 *
 * Pattern (per table):
 * 1. RANKFORGE_DB_VERSION constant in rankforge.php is the GLOBAL ceiling
 * that triggers the upgrade pass on plugins_loaded.
 * 2. self::TABLE_VERSIONS[$table] is the per-table ceiling — bump THIS
 * when you change a CREATE TABLE block in this file.
 * 3. self::TABLE_FLAGS[$table] holds the wp_options key that pins the
 * table to a specific version. dbDelta is skipped if the flag matches.
 *
 * NOTE on existing installs: the redirects table previously stored its
 * version under 'rankforge_redirects_table_ver'. We keep that exact key so
 * sites that already shipped 1.0.0 don't run dbDelta a second time.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class RANKFORGE_Schema_Manager {
    /**
 * Per-table version ceiling. Bump the value when the corresponding
 * CREATE TABLE block in this file changes shape (added column, new
 * index, modified type). dbDelta handles the actual ALTER TABLE work.
 *
 * Logical name => version string.
 */
    const TABLE_VERSIONS = [
        'analysis'  => '1',
        // '3' since 2026-09-04, and the bump is the whole fix.

        // `allow_external` entered the declaration in 945bd73 (2026-04-17) with
        // this pin already at '2', and every statement in this file said
        // CREATE TABLE IF NOT EXISTS until today — so dbDelta compared nothing,
        // added nothing, and the pin was stamped '2' on sites that had never
        // received the column. maybe_upgrade then `continue`s past
        // create_redirects for ever, which means repairing the guard alone
        // reaches every site EXCEPT the ones that need it.

        // Measured 2026-09-04 across the twelve installs on this machine: ten

        // and no `allow_external`, all twelve pinned at '2'. On those two,
        // class-redirects.php:203 SELECTs a column that is not there, so the
        // redirect lookup has been failing outright for about five months.
        // A read-only dbDelta( $sql, false ) against `recipes` reports exactly
        // one statement — "Added column wp_rankforge_redirects.allow_external"
        // — and nothing at all against a healthy install.

        // Bumping RANKFORGE_DB_VERSION does NOT do this: a mismatch there only
        // defeats the fast path, the per-table loop still `continue`s, and the
        // global version is stamped as though the migration had succeeded.
        'redirects' => '3',
    ];

    /**
 * wp_options key that records the version currently installed on disk
 * for each table. These names are kept verbatim from the legacy code so
 * existing 1.0.0 installs don't get a redundant first upgrade pass.
 */
    const TABLE_FLAGS = [
        'analysis'  => 'rankforge_analysis_table_ver',
        'redirects' => 'rankforge_redirects_table_ver', // pre-existing key
    ];

    /**
 * Run on plugins_loaded (priority 5, before RANKFORGE_Redirects @20).
 * Idempotent — each table check is a single get_option comparison
 * after the first successful pass.
 */
    public static function maybe_upgrade() {
        // Cheap global guard: if every per-table flag matches the ceiling
        // and the global RANKFORGE_DB_VERSION hasn't moved, return without
        // touching the DB at all.
        $installed_db_ver = get_option( 'rankforge_db_version', '' );
        if (
            $installed_db_ver === RANKFORGE_DB_VERSION
            && self::all_tables_current()
        ) {
            return;
        }

        foreach ( self::TABLE_VERSIONS as $logical => $target_ver ) {
            $flag    = self::TABLE_FLAGS[ $logical ] ?? null;
            if ( ! $flag ) continue;

            $current = get_option( $flag, '' );
            if ( (string) $current === (string) $target_ver ) {
                continue; // table already at target version
            }

            $method = 'create_' . $logical;
            if ( method_exists( __CLASS__, $method ) ) {
                self::$method();
                update_option( $flag, $target_ver, false );
            }
        }

        update_option( 'rankforge_db_version', RANKFORGE_DB_VERSION, false );
    }

    /**
 * Quick check used by maybe_upgrade's fast-path.
 */
    private static function all_tables_current() {
        foreach ( self::TABLE_VERSIONS as $logical => $target_ver ) {
            $flag = self::TABLE_FLAGS[ $logical ] ?? null;
            if ( ! $flag ) return false;
            if ( (string) get_option( $flag, '' ) !== (string) $target_ver ) {
                return false;
            }
        }
        return true;
    }

    /**
 * wp_rankforge_analysis — per-post analysis cache (score, issues,
 * suggestions, generated meta).
 *
 * Mirrors the RANKFORGE_Core::activate DDL verbatim so the migration
 * path from the old activation-only flow is a no-op for existing rows.
 */
    public static function create_analysis() {
        global $wpdb;
        $table   = $wpdb->prefix . 'rankforge_analysis';
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint(20) unsigned NOT NULL,
            score int(3) NOT NULL DEFAULT 0,
            issues text,
            suggestions text,
            meta_title varchar(255) DEFAULT '',
            meta_description text,
            schema_json text,
            internal_links text,
            analyzed_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY post_id (post_id)
        ) $charset;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    /**
 * wp_rankforge_redirects — 301/302/307 redirect rules with hit counts
 * and 404 auto-redirect provenance.
 *
 * Identical to RANKFORGE_Redirects::create_table — that method now
 * delegates here so there's a single source of truth.
 */
    public static function create_redirects() {
        global $wpdb;
        $table   = $wpdb->prefix . 'rankforge_redirects';
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source_url varchar(500) NOT NULL,
            target_url varchar(500) NOT NULL DEFAULT '',
            redirect_type int(3) NOT NULL DEFAULT 301,
            hits int(11) NOT NULL DEFAULT 0,
            last_hit datetime DEFAULT NULL,
            auto_created tinyint(1) NOT NULL DEFAULT 0,
            allow_external tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY source_url (source_url(191)),
            KEY redirect_type (redirect_type)
        ) $charset;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }
}
