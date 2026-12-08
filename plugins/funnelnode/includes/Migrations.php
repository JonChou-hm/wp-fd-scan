<?php

declare (strict_types = 1);
namespace FunnelNode;

defined( 'ABSPATH' ) || exit;
final class Migrations {
    private const OPTION_VERSION = 'funnelnode_db_version';

    private const OPTION_SCHEMA_PATCH = 'funnelnode_schema_last_seen_step';

    private const OPTION_SCHEMA_PATCH_PAGE = 'funnelnode_schema_page_url';

    public const TABLE_SUBMISSIONS = 'fbuilder_submissions';

    public const TABLE_MAIL_LOG = 'fbuilder_mail_log';

    public const TABLE_VIEWS = 'fbuilder_views';

    private static function steps() : array {
        return [
            '0.1.0' => [self::class, 'install'],
            '0.1.1' => [self::class, 'install_mail_log'],
            '0.1.2' => [self::class, 'install_views'],
        ];
    }

    private static function ensure_schema() : void {
        if ( !get_option( self::OPTION_SCHEMA_PATCH ) ) {
            self::add_last_seen_step();
            update_option( self::OPTION_SCHEMA_PATCH, '1' );
        }
        if ( !get_option( self::OPTION_SCHEMA_PATCH_PAGE ) ) {
            self::add_page_url();
            update_option( self::OPTION_SCHEMA_PATCH_PAGE, '1' );
        }
    }

    public static function add_page_url() : void {
        global $wpdb;
        $table = self::table( self::TABLE_SUBMISSIONS );
        $exists = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'page_url' ) );
        if ( empty( $exists ) ) {
            // phpcs:ignore
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN page_url VARCHAR(500) NOT NULL DEFAULT '' AFTER referrer" );
        }
    }

    public static function add_last_seen_step() : void {
        global $wpdb;
        $table = self::table( self::TABLE_SUBMISSIONS );
        $exists = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'last_seen_step' ) );
        if ( empty( $exists ) ) {
            // phpcs:ignore
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN last_seen_step VARCHAR(64) NOT NULL DEFAULT '' AFTER current_step" );
        }
    }

    public static function maybe_run() : void {
        self::ensure_schema();
        $current = (string) get_option( self::OPTION_VERSION, '0.0.0' );
        if ( version_compare( $current, FUNNELNODE_VERSION, '>=' ) ) {
            return;
        }
        foreach ( self::steps() as $version => $step ) {
            if ( version_compare( $current, $version, '<' ) ) {
                $step();
            }
        }
        update_option( self::OPTION_VERSION, FUNNELNODE_VERSION );
    }

    public static function install() : void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();
        $submissions = self::table( self::TABLE_SUBMISSIONS );
        $submissions_sql = "CREATE TABLE {$submissions} (\n            id              BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n            funnel_id       BIGINT(20) UNSIGNED NOT NULL,\n            session_id      VARCHAR(64)         NOT NULL,\n            current_step    VARCHAR(64)         NOT NULL DEFAULT '',\n            last_seen_step  VARCHAR(64)         NOT NULL DEFAULT '',\n            step_data       LONGTEXT            NOT NULL,\n            completed       TINYINT(1)          NOT NULL DEFAULT 0,\n            ip_address      VARCHAR(64)         NOT NULL DEFAULT '',\n            user_agent      VARCHAR(255)        NOT NULL DEFAULT '',\n            referrer        VARCHAR(500)        NOT NULL DEFAULT '',\n            page_url        VARCHAR(500)        NOT NULL DEFAULT '',\n            consent_given   TINYINT(1)          NOT NULL DEFAULT 0,\n            consent_text    TEXT                NULL,\n            consent_version VARCHAR(20)         NOT NULL DEFAULT '',\n            consent_at      DATETIME            NULL,\n            completion_time INT                 NULL,\n            created_at      DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,\n            updated_at      DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n            PRIMARY KEY  (id),\n            KEY funnel_id (funnel_id),\n            KEY session_id (session_id),\n            KEY completed (completed),\n            KEY created_at (created_at)\n        ) {$charset_collate};";
        dbDelta( $submissions_sql );
        self::install_mail_log();
        self::install_views();
    }

    public static function install_views() : void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table( self::TABLE_VIEWS );
        dbDelta( "CREATE TABLE {$table} (\n            id        BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n            funnel_id BIGINT(20) UNSIGNED NOT NULL,\n            day       DATE                NOT NULL,\n            views     INT UNSIGNED        NOT NULL DEFAULT 0,\n            PRIMARY KEY  (id),\n            UNIQUE KEY funnel_day (funnel_id,day)\n        ) {$wpdb->get_charset_collate()};" );
    }

    public static function install_mail_log() : void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table( self::TABLE_MAIL_LOG );
        dbDelta( "CREATE TABLE {$table} (\n            id            BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n            recipient     VARCHAR(500)        NOT NULL DEFAULT '',\n            subject       VARCHAR(255)        NOT NULL DEFAULT '',\n            status        VARCHAR(10)         NOT NULL DEFAULT 'sent',\n            error         TEXT                NULL,\n            funnel_id     BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,\n            submission_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,\n            created_at    DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,\n            PRIMARY KEY  (id),\n            KEY status (status),\n            KEY created_at (created_at)\n        ) {$wpdb->get_charset_collate()};" );
    }

    public static function table( string $name ) : string {
        global $wpdb;
        return $wpdb->prefix . $name;
    }

}
