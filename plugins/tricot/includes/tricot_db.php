<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_DB')) {
    /**
     * Class of the Tricot plugin.
     */
    class Tricot_DB
    {
        /** @var Tricot father class */
        private $tricot;
        
        public $table_translations;
        public $table_locations;
        public $table_sources;
        public $table_glossary;
        
        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {
            global $wpdb;
            
            $this->tricot = &$tricot;
            
            $this->table_translations = $wpdb->prefix . "tricot_translations";
            $this->table_locations = $wpdb->prefix . "tricot_locations";
            $this->table_sources = $wpdb->prefix . "tricot_sources";
            $this->table_glossary = $wpdb->prefix . "tricot_glossary";
        }
        
        
        public function create_tables($force = false)
        {
            
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            $tricot_db_version = get_option("tricot_db_version");
            
            if ($tricot_db_version != TRICOT_VERSION || $force) {
                
                global $wpdb;
                
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $this->table_locations)) != $this->table_locations) {
                    
                    // phpcs:ignore
                    $sql = "CREATE TABLE {$this->table_locations}(
             `translation_id` bigint(20) NOT NULL,
             `source_id` bigint(20) NOT NULL,
             `timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
             PRIMARY KEY (`translation_id`,`source_id`),
             KEY `translation_id` (`translation_id`,`source_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci";
                    
                    dbDelta($sql);
                }
                
                
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $this->table_sources)) != $this->table_sources) {
                    // phpcs:ignore
                    $sql = "CREATE TABLE  {$this->table_sources} (
             `source_id` bigint(20) NOT NULL AUTO_INCREMENT,
             `element` varchar(64) NOT NULL,
             `item_id` bigint(20) NOT NULL DEFAULT 0,
             `type` varchar(64) NOT NULL DEFAULT '',
             `lang` varchar(5) NOT NULL,
             `slug` varchar(128) DEFAULT NULL,
             `timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
             PRIMARY KEY (`source_id`),
             KEY `item_id` (`item_id`,`type`,`lang`,`slug`),
             KEY `element` (`element`)
            ) ENGINE=InnoDB AUTO_INCREMENT=31 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci";
                    
                    dbDelta($sql);
                }
                
                
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $this->table_translations)) != $this->table_translations) {
                    // phpcs:ignore
                    $sql = "CREATE TABLE {$this->table_translations} (
             `id` bigint(20) NOT NULL AUTO_INCREMENT,
             `hash` varchar(128) NOT NULL,
             `lang` varchar(5) NOT NULL,
             `original` text NOT NULL,
             `translated` text DEFAULT NULL,
             `suggested` text DEFAULT NULL,
             `type` varchar(32) NOT NULL,
             `validated` tinyint(1) NOT NULL,
             `timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
             PRIMARY KEY (`id`),
             KEY `hash` (`hash`,`lang`,`type`,`validated`)
            ) ENGINE=InnoDB AUTO_INCREMENT=41 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci";
                    
                    
                    dbDelta($sql);
                }

                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $this->table_glossary)) != $this->table_glossary) {
                    // phpcs:ignore
                    $sql = "CREATE TABLE {$this->table_glossary} (
             `id` bigint(20) NOT NULL AUTO_INCREMENT,
             `source_lang` varchar(5) NOT NULL,
             `target_lang` varchar(5) NOT NULL,
             `source_term` varchar(255) NOT NULL,
             `target_term` varchar(255) NOT NULL,
             `notes` text DEFAULT NULL,
             `case_sensitive` tinyint(1) NOT NULL DEFAULT 0,
             `status` varchar(20) NOT NULL DEFAULT 'active',
             `timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
             PRIMARY KEY (`id`),
             KEY `langs` (`source_lang`,`target_lang`,`status`),
             KEY `source_term` (`source_term`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci";

                    dbDelta($sql);
                }

                // Add fuzzy match columns for translation memory
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $column = $wpdb->get_results("SHOW COLUMNS FROM {$this->table_translations} LIKE 'fuzzy_match_id'");
                if (empty($column)) {
                    // phpcs:ignore
                    $wpdb->query("ALTER TABLE {$this->table_translations} ADD COLUMN `fuzzy_match_id` bigint(20) DEFAULT NULL");
                    // phpcs:ignore
                    $wpdb->query("ALTER TABLE {$this->table_translations} ADD COLUMN `fuzzy_match_score` tinyint DEFAULT NULL");
                }

                // Add trial_flagged column for preview mode
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $column = $wpdb->get_results("SHOW COLUMNS FROM {$this->table_translations} LIKE 'trial_flagged'");
                if (empty($column)) {
                    // phpcs:ignore
                    $wpdb->query("ALTER TABLE {$this->table_translations} ADD COLUMN `trial_flagged` tinyint(1) NOT NULL DEFAULT 0");
                    // phpcs:ignore
                    $wpdb->query("ALTER TABLE {$this->table_translations} ADD KEY `trial_flagged` (`trial_flagged`)");
                }

                // Per-page display position on locations, so exports can be
                // ordered by display order and translators can see where a
                // string sits on the page. NULL until the page is (re)detected.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $column = $wpdb->get_results("SHOW COLUMNS FROM {$this->table_locations} LIKE 'position'");
                if (empty($column)) {
                    // phpcs:ignore
                    $wpdb->query("ALTER TABLE {$this->table_locations} ADD COLUMN `position` int DEFAULT NULL");
                }
            }
            update_option("tricot_db_version", TRICOT_VERSION);
        }

    }

}
