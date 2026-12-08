<?php

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- This plugin owns and manages its custom RSVP tables.

class ARIWEVIN_DB
{
    public static function activate()
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $events_table    = self::events_table();
        $invites_table   = self::invites_table();
        $responses_table = self::responses_table();
        $guests_table    = self::guests_table();

        $sql_events = "CREATE TABLE {$events_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            slug VARCHAR(190) NOT NULL,
            public_url TEXT NULL,
            description TEXT NULL,
            event_date DATETIME NULL,
            cutoff_datetime DATETIME NULL,
            close_days_before SMALLINT UNSIGNED NOT NULL DEFAULT 7,
            notification_emails TEXT NULL,
            default_max_guests TINYINT UNSIGNED NOT NULL DEFAULT 1,
            default_pdf_attachment_id BIGINT UNSIGNED NULL,
            require_invite_code TINYINT(1) NOT NULL DEFAULT 1,
            show_phone_field TINYINT(1) NOT NULL DEFAULT 1,
            show_message_field TINYINT(1) NOT NULL DEFAULT 1,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            success_message TEXT NULL,
            assigned_user_ids LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug)
        ) {$charset_collate};";

        $sql_invites = "CREATE TABLE {$invites_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id BIGINT UNSIGNED NOT NULL,
            code VARCHAR(100) NOT NULL,
            access_token VARCHAR(120) NULL,
            link_style VARCHAR(20) NOT NULL DEFAULT 'secure',
            distribution_mode VARCHAR(20) NOT NULL DEFAULT 'individual',
            usage_mode VARCHAR(20) NOT NULL DEFAULT 'reusable',
            form_language VARCHAR(10) NOT NULL DEFAULT 'auto',
            label VARCHAR(200) NULL,
            max_guests TINYINT UNSIGNED NOT NULL DEFAULT 1,
            show_assigned_guests TINYINT(1) NOT NULL DEFAULT 1,
            pdf_source VARCHAR(20) NOT NULL DEFAULT 'none',
            pdf_attachment_id BIGINT UNSIGNED NULL,
            notes TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY event_code (event_id, code),
            KEY event_id (event_id),
            KEY distribution_mode (distribution_mode),
            KEY link_style (link_style)
        ) {$charset_collate};";

        $sql_responses = "CREATE TABLE {$responses_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id BIGINT UNSIGNED NOT NULL,
            guest_id BIGINT UNSIGNED NULL,
            invite_id BIGINT UNSIGNED NULL,
            invite_code VARCHAR(100) NULL,
            name VARCHAR(200) NOT NULL,
            attendance_status VARCHAR(10) NOT NULL,
            guest_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
            attendee_details LONGTEXT NULL,
            phone VARCHAR(50) NULL,
            guest_message LONGTEXT NULL,
            phone_hash VARCHAR(64) NULL,
            ip_address VARCHAR(100) NULL,
            user_agent TEXT NULL,
            recaptcha_score DECIMAL(4,3) NULL,
            source_url TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY guest_id (guest_id),
            KEY invite_id (invite_id),
            KEY attendance_status (attendance_status),
            KEY invite_code (invite_code),
            KEY phone_hash (phone_hash),
            KEY created_at (created_at),
            UNIQUE KEY unique_invite_response (invite_id),
            UNIQUE KEY unique_shared_phone (event_id, invite_code, phone_hash)
        ) {$charset_collate};";

        $sql_guests = "CREATE TABLE {$guests_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id BIGINT UNSIGNED NOT NULL,
            invite_id BIGINT UNSIGNED NULL,
            is_invite_slot TINYINT(1) NOT NULL DEFAULT 0,
            slot_index TINYINT UNSIGNED NULL,
            name VARCHAR(200) NOT NULL,
            email VARCHAR(190) NULL,
            phone VARCHAR(50) NULL,
            invitation_sent TINYINT(1) NOT NULL DEFAULT 0,
            sent_at DATETIME NULL,
            response_status VARCHAR(10) NULL,
            responded_at DATETIME NULL,
            notes TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY invite_id (invite_id),
            KEY invite_slot (invite_id, is_invite_slot, slot_index),
            KEY invitation_sent (invitation_sent),
            KEY response_status (response_status)
        ) {$charset_collate};";

        dbDelta($sql_events);
        dbDelta($sql_invites);
        dbDelta($sql_responses);
        dbDelta($sql_guests);

        self::maybe_migrate_previous_prefix_data();
        self::maybe_fix_indexes($responses_table);
        self::maybe_backfill_invite_link_styles($invites_table);
        self::maybe_ensure_invite_display_column($invites_table);
        self::maybe_ensure_invite_language_column($invites_table);
        self::maybe_ensure_invite_usage_default($invites_table);
        self::maybe_ensure_invite_pdf_source_column($invites_table, $events_table);
        self::maybe_ensure_event_form_columns($events_table);
        self::maybe_ensure_response_message_column($responses_table);
        self::maybe_seed_defaults();
        self::register_roles_and_caps();
        self::schedule_cleanup();
        update_option('ariwevin_db_version', ARIWEVIN_DB_VERSION);
    }

    protected static function maybe_migrate_previous_prefix_data()
    {
        global $wpdb;

        $legacy_prefix = 'e' . 'er_';

        $table_pairs = [
            $wpdb->prefix . $legacy_prefix . 'events'    => self::events_table(),
            $wpdb->prefix . $legacy_prefix . 'invites'   => self::invites_table(),
            $wpdb->prefix . $legacy_prefix . 'responses' => self::responses_table(),
            $wpdb->prefix . $legacy_prefix . 'guests'    => self::guests_table(),
        ];

        foreach ($table_pairs as $legacy_table => $new_table) {
            self::copy_legacy_table_if_needed($legacy_table, $new_table);
        }

        $legacy_settings_key = $legacy_prefix . 'settings';
        if (false === get_option('ariwevin_settings')) {
            $legacy_settings = get_option($legacy_settings_key, null);
            if (null !== $legacy_settings) {
                add_option('ariwevin_settings', $legacy_settings);
            }
        }

        $legacy_meta_key = $legacy_prefix . 'assigned_event_ids';
        $user_ids = get_users([
            'fields'       => 'ID',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time legacy metadata migration during plugin upgrade.
            'meta_key'     => $legacy_meta_key,
            'meta_compare' => 'EXISTS',
        ]);

        foreach ($user_ids as $user_id) {
            if (metadata_exists('user', (int) $user_id, 'ariwevin_assigned_event_ids')) {
                continue;
            }

            $legacy_value = get_user_meta((int) $user_id, $legacy_meta_key, true);
            update_user_meta((int) $user_id, 'ariwevin_assigned_event_ids', ARIWEVIN_Utils::sanitize_event_ids($legacy_value));
        }
    }

    protected static function copy_legacy_table_if_needed($legacy_table, $new_table)
    {
        global $wpdb;

        $legacy_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $legacy_table));
        $new_exists    = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $new_table));

        if ($legacy_exists !== $legacy_table || $new_exists !== $new_table) {
            return;
        }

        $new_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $new_table));
        if ($new_count > 0) {
            return;
        }

        $legacy_columns = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $legacy_table), 0);
        $new_columns    = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $new_table), 0);
        $common_columns = array_values(array_intersect((array) $new_columns, (array) $legacy_columns));

        if (empty($common_columns)) {
            return;
        }

        $columns_sql = implode(', ', array_map(static function ($column) {
            return '`' . str_replace('`', '', (string) $column) . '`';
        }, $common_columns));

        $sql = sprintf(
            'INSERT IGNORE INTO `%s` (%s) SELECT %s FROM `%s`',
            str_replace('`', '', (string) $new_table),
            $columns_sql,
            $columns_sql,
            str_replace('`', '', (string) $legacy_table)
        );

        $wpdb->query($sql);
    }

    protected static function maybe_fix_indexes($responses_table)
    {
        global $wpdb;
        $legacy = $wpdb->get_results($wpdb->prepare("SHOW INDEX FROM %i WHERE Key_name = 'unique_event_invite'", $responses_table));
        if (! empty($legacy)) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i DROP INDEX unique_event_invite', $responses_table));
        }
    }

    protected static function maybe_backfill_invite_link_styles($invites_table)
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, link_style FROM %i WHERE link_style IS NULL OR link_style = ''",
                $invites_table
            ),
            ARRAY_A
        );

        if (empty($rows)) {
            return;
        }

        foreach ($rows as $row) {
            $wpdb->update(
                $invites_table,
                [
                    'link_style' => 'secure',
                ],
                [
                    'id' => (int) $row['id'],
                ]
            );
        }
    }

    protected static function maybe_ensure_invite_display_column($invites_table)
    {
        global $wpdb;

        $column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $invites_table, 'show_assigned_guests'));
        if (! $column) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD show_assigned_guests TINYINT(1) NOT NULL DEFAULT 1 AFTER max_guests', $invites_table));
        }

        $wpdb->query($wpdb->prepare('UPDATE %i SET show_assigned_guests = 1 WHERE show_assigned_guests IS NULL', $invites_table));
    }

    protected static function maybe_ensure_invite_language_column($invites_table)
    {
        global $wpdb;

        $column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $invites_table, 'form_language'));
        if (! $column) {
            $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD form_language VARCHAR(10) NOT NULL DEFAULT 'auto' AFTER usage_mode", $invites_table));
        }

        $wpdb->query($wpdb->prepare("UPDATE %i SET form_language = 'auto' WHERE form_language IS NULL OR form_language = ''", $invites_table));
    }

    protected static function maybe_ensure_invite_usage_default($invites_table)
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare("ALTER TABLE %i MODIFY usage_mode VARCHAR(20) NOT NULL DEFAULT 'reusable'", $invites_table));
    }

    protected static function maybe_ensure_invite_pdf_source_column($invites_table, $events_table)
    {
        global $wpdb;

        $column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $invites_table, 'pdf_source'));
        if (! $column) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD pdf_source VARCHAR(20) NULL AFTER show_assigned_guests', $invites_table));
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE %i i LEFT JOIN %i e ON e.id = i.event_id
                     SET i.pdf_source = CASE
                        WHEN i.pdf_attachment_id IS NULL OR i.pdf_attachment_id = 0 THEN 'none'
                        WHEN e.default_pdf_attachment_id IS NOT NULL AND e.default_pdf_attachment_id = i.pdf_attachment_id THEN 'event'
                        ELSE 'specific'
                     END
                     WHERE i.pdf_source IS NULL OR i.pdf_source = ''",
                    $invites_table,
                    $events_table
                )
            );
            $wpdb->query($wpdb->prepare("ALTER TABLE %i MODIFY pdf_source VARCHAR(20) NOT NULL DEFAULT 'none'", $invites_table));
            return;
        }

        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i i LEFT JOIN %i e ON e.id = i.event_id
                 SET i.pdf_source = CASE
                    WHEN i.pdf_attachment_id IS NULL OR i.pdf_attachment_id = 0 THEN 'none'
                    WHEN e.default_pdf_attachment_id IS NOT NULL AND e.default_pdf_attachment_id = i.pdf_attachment_id THEN 'event'
                    ELSE 'specific'
                 END
                 WHERE i.pdf_source IS NULL OR i.pdf_source = ''",
                $invites_table,
                $events_table
            )
        );
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i i LEFT JOIN %i e ON e.id = i.event_id
                 SET i.pdf_source = CASE
                    WHEN e.default_pdf_attachment_id IS NOT NULL AND e.default_pdf_attachment_id = i.pdf_attachment_id THEN 'event'
                    ELSE 'specific'
                 END
                 WHERE i.pdf_source = 'none' AND i.pdf_attachment_id IS NOT NULL AND i.pdf_attachment_id > 0",
                $invites_table,
                $events_table
            )
        );
        $wpdb->query($wpdb->prepare("UPDATE %i SET pdf_source = 'none' WHERE pdf_source NOT IN ('event', 'specific', 'none')", $invites_table));
    }

    protected static function maybe_ensure_event_form_columns($events_table)
    {
        global $wpdb;

        $phone_column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $events_table, 'show_phone_field'));
        if (! $phone_column) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD show_phone_field TINYINT(1) NOT NULL DEFAULT 1 AFTER require_invite_code', $events_table));
        }

        $message_column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $events_table, 'show_message_field'));
        if (! $message_column) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD show_message_field TINYINT(1) NOT NULL DEFAULT 1 AFTER show_phone_field', $events_table));
        }

        $wpdb->query($wpdb->prepare('UPDATE %i SET show_phone_field = 1 WHERE show_phone_field IS NULL', $events_table));
        $wpdb->query($wpdb->prepare('UPDATE %i SET show_message_field = 1 WHERE show_message_field IS NULL', $events_table));
    }

    protected static function maybe_ensure_response_message_column($responses_table)
    {
        global $wpdb;

        $column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $responses_table, 'guest_message'));
        if (! $column) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD guest_message LONGTEXT NULL AFTER phone', $responses_table));
        }
    }

    public static function deactivate()
    {
        wp_clear_scheduled_hook('ariwevin_cleanup_pdf_cache');
    }

    public static function register_roles_and_caps()
    {
        $role = get_role('administrator');
        if ($role && ! $role->has_cap('ariwevin_manage')) {
            $role->add_cap('ariwevin_manage');
        }

        add_role('ariwevin_event_manager', __('Administrador de boda', 'ariweb-event-invitations-rsvp'), [
            'read'       => true,
            'upload_files' => true,
            'ariwevin_manage' => true,
        ]);

        $legacy_prefix = 'e' . 'er_';
        $legacy_role = get_role($legacy_prefix . 'event_manager');
        if ($legacy_role && $legacy_role->has_cap($legacy_prefix . 'manage')) {
            $legacy_role->add_cap('ariwevin_manage');
        }
    }

    public static function schedule_cleanup()
    {
        if (! wp_next_scheduled('ariwevin_cleanup_pdf_cache')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'ariwevin_cleanup_pdf_cache');
        }
    }

    public static function maybe_upgrade()
    {
        $installed = (string) get_option('ariwevin_db_version', '0');
        if (version_compare($installed, ARIWEVIN_DB_VERSION, '<')) {
            self::activate();
        }
    }

    public static function maybe_seed_defaults()
    {
        $defaults = [
            'ariwevin_settings' => [
                'recaptcha_site_key'        => '',
                'recaptcha_secret_key'      => '',
                'recaptcha_score_threshold' => '0.5',
                'rate_limit_minutes'        => '30',
                'form_language'             => 'auto',
                'admin_language'            => 'auto',
                'email_from_name'           => get_bloginfo('name'),
                'email_from_address'        => get_option('admin_email'),
                'honeypot_field_name'       => 'website_url_confirm',
                'trust_proxy_headers'       => '0',
                'delete_data_on_uninstall'  => '0',
            ],
        ];

        foreach ($defaults as $key => $value) {
            if (false === get_option($key)) {
                add_option($key, $value);
            }
        }
    }

    public static function events_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'ariwevin_events';
    }

    public static function invites_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'ariwevin_invites';
    }

    public static function responses_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'ariwevin_responses';
    }

    public static function guests_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'ariwevin_guests';
    }
}
