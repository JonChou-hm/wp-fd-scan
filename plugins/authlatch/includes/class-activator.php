<?php
/**
 * Activation and schema.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class Activator
{
    public static function activate(): void
    {
        self::create_tables();

        if (get_option(OPTION_NAME, null) === null) {
            add_option(OPTION_NAME, defaults(), '', false);
        }

        $role = get_role('administrator');
        if ($role && ! $role->has_cap(CAPABILITY)) {
            $role->add_cap(CAPABILITY);
        }

        if (! wp_next_scheduled('magic_login_cleanup')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'magic_login_cleanup');
        }
    }

    public static function deactivate(): void
    {
        wp_clear_scheduled_hook('magic_login_cleanup');
    }

    private static function create_tables(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $tokens = table('tokens');
        $passkeys = table('passkeys');
        $logs = table('audit_logs');

        dbDelta("CREATE TABLE {$tokens} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            selector varchar(64) NOT NULL,
            token_hash char(64) NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            expires_at datetime NOT NULL,
            used_at datetime DEFAULT NULL,
            ip_hash char(64) DEFAULT NULL,
            redirect_to text DEFAULT NULL,
            deny_menus longtext DEFAULT NULL,
            auto_logout_at datetime DEFAULT NULL,
            meta longtext DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY selector (selector),
            KEY user_id (user_id),
            KEY expires_at (expires_at),
            KEY used_at (used_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$passkeys} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            credential_id_hash char(64) NOT NULL,
            credential_id longtext NOT NULL,
            credential_public_key longtext NOT NULL,
            user_handle varchar(128) NOT NULL,
            name varchar(191) DEFAULT NULL,
            transports text DEFAULT NULL,
            attestation_format varchar(64) DEFAULT NULL,
            aaguid varchar(64) DEFAULT NULL,
            signature_counter bigint(20) unsigned NOT NULL DEFAULT 0,
            is_backup_eligible tinyint(1) NOT NULL DEFAULT 0,
            is_backed_up tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            last_used_at datetime DEFAULT NULL,
            revoked_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY credential_id_hash (credential_id_hash),
            KEY user_id (user_id),
            KEY revoked_at (revoked_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$logs} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event varchar(80) NOT NULL,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
            ip_hash char(64) DEFAULT NULL,
            created_at datetime NOT NULL,
            context longtext DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY event (event),
            KEY user_id (user_id),
            KEY actor_id (actor_id),
            KEY created_at (created_at)
        ) {$charset};");
    }
}
