<?php

class LSD_Plugin_Hooks
{
    protected static ?LSD_Plugin_Hooks $instance = null;

    protected LSD_Main $main;
    protected LSD_db $db;

    /**
     * Listdom Plugin Hooks Instance.
     *
     * @return LSD_Plugin_Hooks
     * @since 1.0.0
     * @static
     */
    public static function instance(): LSD_Plugin_Hooks
    {
        // Get an instance of Class
        if (is_null(self::$instance)) self::$instance = new self();

        // Return the instance
        return self::$instance;
    }

    protected function __construct()
    {
        register_activation_hook(LSD_BASENAME, [$this, 'activate']);
        register_deactivation_hook(LSD_BASENAME, [$this, 'deactivate']);
        register_uninstall_hook(LSD_BASENAME, ['LSD_Plugin_Hooks', 'uninstall']);

        // Main Class
        $this->main = new LSD_Main();

        // DB Class
        $this->db = new LSD_db();
    }

    /**
     * Runs on plugin activation
     * @param bool $network
     */
    public function activate(bool $network = false)
    {
        // Redirect user to Listdom Dashboard
        add_option('lsd_activation_redirect', true);

        $current_blog_id = get_current_blog_id();

        // Plugin activated only for one blog
        if (!function_exists('is_multisite') || !is_multisite()) $network = false;
        if (!$network)
        {
            $this->install($current_blog_id);

            // Add WordPress flush rewrite rules in to do list
            LSD_RewriteRules::todo();

            // Don't run rest of the function
            return;
        }

        // Plugin activated for all blogs
        $blogs = $this->db->select("SELECT `blog_id` FROM `#__blogs`", 'loadColumn');
        foreach ($blogs as $blog_id)
        {
            switch_to_blog($blog_id);

            try { $this->install($blog_id); }
            finally { restore_current_blog(); }
        }

        // Add WordPress flush rewrite rules in to do list
        LSD_RewriteRules::todo();
    }

    /**
     * Install the plugin on s certain blog
     * @param int $blog_id
     */
    public function install(int $blog_id = 1)
    {
        $stored_settings = get_option('lsd_settings');

        // Mark new installations before settings are seeded; upgrades keep legacy registration.
        if (!$stored_settings) LSD_Security::upgrade();

        if ($stored_settings === false && !get_option('lsd_installed_at') && !get_option('lsd_version'))
        {
            foreach (LSD_Options::installation_defaults() as $option => $defaults) add_option($option, $defaults);
            LSD_Options::clear_settings_cache();
            LSD_Payments_Engine::clear_cache();
        }
        else add_option('lsd_settings', LSD_Options::defaults());

        // Installed Version
        add_option('lsd_version', LSD_VERSION);

        // Default Social Networks
        $socials = LSD_Options::defaults('socials');
        add_option('lsd_socials', $socials);

        // Default Styles
        $styles = LSD_Options::defaults('styles');
        add_option('lsd_styles', $styles);

        // Default Page Details Options
        $details_page = LSD_Options::defaults('details_page');
        add_option('lsd_details_page', $details_page);

        // Default Page Details Pattern
        $details_page_pattern = LSD_Options::defaults('details_page_pattern');
        add_option('lsd_details_page_pattern', $details_page_pattern);

        // DB Update
        if ($this->main->is_db_update_required())
        {
            LSD_Plugin_Hooks::db_update();
        }

        // Default Customizer
        update_option('lsd_customizer', LSD_Options::customizer());

        // Generate personalized CSS File
        LSD_Personalize::generate();

        // Ensure Listdom user roles exist on every activation path.
        LSD_Roles::add();

        // Save Installation Time
        add_option('lsd_installed_at', current_time('timestamp'));
    }

    public static function db_update()
    {
        global $wpdb;

        $table_name = $wpdb->prefix . 'lsd_data';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE `$table_name` (
            `id` mediumint(9) NOT NULL AUTO_INCREMENT,
            `latitude` decimal(10,8) NOT NULL DEFAULT '0.00000000',
            `longitude` decimal(11,8) NOT NULL DEFAULT '0.00000000',
            `point` point DEFAULT NULL,
            PRIMARY KEY (id),
            INDEX `latitude` (`latitude`,`longitude`)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        $table_name = $wpdb->prefix . 'lsd_jobs';
        $sql = "CREATE TABLE `$table_name` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `type` varchar(20) NOT NULL,
            `sub_type` varchar(20) NULL,
            `data` text NULL,
            `priority` tinyint(1) NOT NULL DEFAULT '1',
            `runs` tinyint(3) NOT NULL DEFAULT '0',
            `run_at` datetime DEFAULT NULL,
            `created_at` datetime DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY `run_at` (`run_at`)
        ) $charset_collate;";

        dbDelta($sql);

        $table_name = $wpdb->prefix . 'lsd_ai_embeddings';
        $sql = "CREATE TABLE `$table_name` (
            `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `object_type` varchar(20) NOT NULL DEFAULT 'listing',
            `object_id` bigint(20) unsigned NOT NULL,
            `usage` varchar(50) NOT NULL DEFAULT 'semantic-search',
            `profile_id` varchar(100) NOT NULL DEFAULT '',
            `model` varchar(100) NOT NULL DEFAULT '',
            `config_hash` char(32) NOT NULL DEFAULT '',
            `content_hash` char(32) NOT NULL DEFAULT '',
            `document` longtext NULL,
            `embedding` longtext NULL,
            `dimensions` smallint(5) unsigned NOT NULL DEFAULT '0',
            `indexed_at` datetime NULL,
            `updated_at` datetime NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `object_usage_profile` (`object_type`, `object_id`, `usage`, `profile_id`),
            KEY `usage_config` (`usage`, `config_hash`),
            KEY `object_type_object_id` (`object_type`, `object_id`)
        ) $charset_collate;";

        dbDelta($sql);

        LSD_Auth_Store::install();
        LSD_Notifications_Logs::install();
        update_option('lsd_db_version', LSD_Base::DB_VERSION);
    }

    /**
     * Runs on plugin deactivation
     * @param bool $network
     */
    public function deactivate(bool $network = false)
    {
        // Clear Scheduled Hook
        if ($network && is_multisite())
        {
            $db = new LSD_db();
            $blogs = $db->select("SELECT `blog_id` FROM `#__blogs`", 'loadColumn');

            foreach ($blogs as $blog_id)
            {
                switch_to_blog($blog_id);

                try { self::clear_scheduled_hooks(); }
                finally { restore_current_blog(); }
            }
        }
        else self::clear_scheduled_hooks();

        /**
         * Refresh WordPress rewrite rules
         * We cannot use LSD_RewriteRules here because plugin is deactivated and it won't run
         */
        flush_rewrite_rules();
    }

    protected static function clear_scheduled_hooks(): void
    {
        wp_clear_scheduled_hook('lsd_jobs_run');
        wp_clear_scheduled_hook(LSD_Announcements::CRON_HOOK);
    }

    /**
     * Runs on plugin uninstallation
     */
    public static function uninstall()
    {
        // DB Class
        $db = new LSD_db();

        // Getting current blog
        $current_blog_id = get_current_blog_id();

        // Single WordPress Installation
        if (!function_exists('is_multisite') || !is_multisite())
        {
            self::purge($current_blog_id);

            /**
             * Refresh WordPress rewrite rules
             * We cannot use LSD_RewriteRules here because plugin is removed and it won't run
             */
            flush_rewrite_rules();

            // Don't run rest of the function
            return;
        }

        // WordPress is multisite, so we should purge the plugin from all blogs
        $blogs = $db->select("SELECT `blog_id` FROM `#__blogs`", 'loadColumn');
        foreach ($blogs as $blog_id)
        {
            switch_to_blog($blog_id);

            try { self::purge($blog_id); }
            finally { restore_current_blog(); }
        }

        /**
         * Refresh WordPress rewrite rules
         * We cannot use LSD_RewriteRules here because plugin is removed and it won't run
         */
        flush_rewrite_rules();
    }

    /**
     * Remove Listdom from a blog
     * @param int $blog_id
     */
    public static function purge(int $blog_id = 1)
    {
        // Delete the data or not!
        $delete = apply_filters('lsd_purge_options', true);

        // Listdom Deleted
        if ($delete)
        {
            delete_option('lsd_activation_redirect');
            delete_option('lsd_settings');
            delete_option('lsd_socials');
            delete_option('lsd_styles');
            delete_option('lsd_addons');
            delete_option('lsd_todo_flush');
            delete_option('lsd_installed_at');
            delete_option('lsd_purchase_code');
            delete_option('lsd_activation_id');
            delete_option('lsd_version');
            delete_option('lsd_default_notifications_seeded');
            delete_option(LSD_Announcements::OPTION_KEY);
            LSD_Announcements::instance()->purge_private();
        }
    }
}
