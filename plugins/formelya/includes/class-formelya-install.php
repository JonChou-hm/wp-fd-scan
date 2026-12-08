<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Formelya_Install {

    public static function activate() {

        if (!self::install_tables()) {

            wp_die(
                esc_html__(
                    'Formelya n’a pas pu créer ses tables de données. Vérifiez les droits de la base de données puis réessayez.',
                    'formelya'
                ),
                esc_html__(
                    'Installation de Formelya interrompue',
                    'formelya'
                ),
                [
                    'back_link' => true,
                ]
            );
        }

        self::defaults();

        /*
         * La classe Frontend est chargée avant l’activation
         * depuis le fichier principal de l’extension.
         */
        if (class_exists('Formelya_Frontend')) {
            Formelya_Frontend::add_rewrite_rules();
        }

        flush_rewrite_rules();
    }

    public static function deactivate() {
        flush_rewrite_rules();
    }

    /**
     * Vérification légère au chargement.
     *
     * La version seule ne suffit pas :
     * une installation interrompue pourrait avoir enregistré
     * une version alors qu’une table n’existe pas réellement.
     */
    public static function maybe_upgrade() {

        $version_ok =
            get_option('formelya_db_version') ===
            FORMELYA_DB_VERSION;

        $tables_ok =
            self::tables_exist();

        if (
            !$version_ok ||
            !$tables_ok
        ) {
            self::install_tables();
        }

        self::defaults();
    }

    private static function defaults() {

        $defaults = [
            'brand_name' => get_bloginfo('name'),
            'accent' => '#5b5ff5',
            'background' => '#f5f7fb',
            'card' => '#ffffff',
            'text' => '#111827',
            'notification_email' => get_option('admin_email'),
            'notify_admin' => 'yes',
            'confirmation_email' => 'no',
            'privacy_text' => '',
            'max_upload_mb' => 8,
            'delete_data_on_uninstall' => 'no',
        ];

        $current =
            get_option(
                'formelya_settings'
            );

        if (!is_array($current)) {

            add_option(
                'formelya_settings',
                $defaults,
                '',
                false
            );

            return;
        }

        update_option(
            'formelya_settings',
            wp_parse_args(
                $current,
                $defaults
            ),
            false
        );
    }

    /**
     * Vérifie physiquement l’existence des deux tables Formelya.
     */
    public static function tables_exist() {

        global $wpdb;

        $forms =
            $wpdb->prefix .
            'formelya_forms';

        $entries =
            $wpdb->prefix .
            'formelya_entries';

        $forms_found =
            $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $forms
                )
            );

        $entries_found =
            $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $entries
                )
            );

        return (
            $forms_found === $forms &&
            $entries_found === $entries
        );
    }

    /**
     * Crée ou met à niveau les tables.
     *
     * La version BDD n’est enregistrée qu’après vérification
     * réelle de l’existence des deux tables.
     */
    public static function install_tables() {

        global $wpdb;

        require_once
            ABSPATH .
            'wp-admin/includes/upgrade.php';

        $charset =
            $wpdb->get_charset_collate();

        $forms =
            $wpdb->prefix .
            'formelya_forms';

        $entries =
            $wpdb->prefix .
            'formelya_entries';

        $sql_forms = "CREATE TABLE {$forms} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(190) NOT NULL,
            slug varchar(190) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'draft',
            description text NULL,
            `schema` longtext NULL,
            settings longtext NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY status (status)
        ) {$charset};";

        $sql_entries = "CREATE TABLE {$entries} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            form_id bigint(20) unsigned NOT NULL,
            token char(64) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            respondent_email varchar(190) NOT NULL DEFAULT '',
            answers longtext NULL,
            files longtext NULL,
            schema_snapshot longtext NULL,
            started_at datetime NULL,
            completed_at datetime NULL,
            notification_sent_at datetime NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            ip_hash char(64) NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token (token),
            KEY form_id (form_id),
            KEY status (status),
            KEY respondent_email (respondent_email)
        ) {$charset};";

        dbDelta(
            $sql_forms
        );

        dbDelta(
            $sql_entries
        );

        if (!self::tables_exist()) {

            delete_option(
                'formelya_db_version'
            );

            return false;
        }

        update_option(
            'formelya_db_version',
            FORMELYA_DB_VERSION,
            false
        );

        return true;
    }
}
