<?php
/**
 * Core plugin file
 *
 * @since      1.0
 * @package    post-page-reaction
 * @author     Hamid Azad
 */

/*
 * If this file is called directly, abort.
 */
if (!defined('ABSPATH')) {
	exit;
}

/**
 * Installer class
 */
class PPR_Installer
{

	/**
	 * Run the installer
	 *
	 * @return void
	 */
	public function ppr_install()
	{
		$this->ppr_create_tables();
		$this->ppr_upgrade_database();
		update_option('ppr_db_version', '1.2');
	}

	/**
	 * Check and update database version
	 *
	 * @return void
	 */
	public function ppr_check_database_version()
	{
		$current_version = get_option('ppr_db_version', '1.0');
		$new_version = '1.2';

		if (version_compare($current_version, $new_version, '<')) {
			$this->ppr_upgrade_database();
			update_option('ppr_db_version', $new_version);
		}
	}

	/**
	 * Upgrade database schema
	 *
	 * @return void
	 */
	public function ppr_upgrade_database()
	{
		global $wpdb;
		$table_name = $wpdb->prefix . 'ppr_post_page_reactions';

		// Check if table exists first
		$table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'");
		if (!$table_exists) {
			return; // Table doesn't exist yet, will be created by ppr_create_tables()
		}

		// Suppress errors temporarily to avoid warnings for existing columns
		$wpdb->hide_errors();

		// Check if guest_id column exists
		$column_exists = $wpdb->get_results($wpdb->prepare(
			"SHOW COLUMNS FROM `{$table_name}` LIKE %s",
			'guest_id'
		));

		// Add guest_id column if it doesn't exist
		if (empty($column_exists)) {
			$wpdb->query("ALTER TABLE `{$table_name}` ADD COLUMN `guest_id` varchar(255) NOT NULL DEFAULT '' AFTER `user_id`");
			// Add index for guest_id (check if it already exists first)
			$wpdb->query("ALTER TABLE `{$table_name}` ADD KEY `guest_id` (`guest_id`)");
		}

		// Update user_id to allow 0 (for guests)
		$wpdb->query("ALTER TABLE `{$table_name}` MODIFY `user_id` int(11) NOT NULL DEFAULT 0");

		// Add new reaction columns if they don't exist
		$new_reactions = array('shy_count', 'angry_count', 'boring_count', 'love_count', 'surprised_count');
		
		foreach ($new_reactions as $reaction_column) {
			$column_exists = $wpdb->get_results($wpdb->prepare(
				"SHOW COLUMNS FROM `{$table_name}` LIKE %s",
				$reaction_column
			));
			
			if (empty($column_exists)) {
				$wpdb->query("ALTER TABLE `{$table_name}` ADD COLUMN `{$reaction_column}` int(11) NOT NULL DEFAULT 0");
			}
		}

		// Re-enable error display
		$wpdb->show_errors();
	}

	/**
	 * Create necessary database tables
	 *
	 * @return void
	 */
	public function ppr_create_tables()
	{

		global $wpdb;

		if (!function_exists('dbDelta')) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset_collate = $wpdb->get_charset_collate();

		// SQL queries for table creation
		$schema = "CREATE TABLE IF NOT EXISTS `{$wpdb->prefix}ppr_post_page_reactions` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `user_id` int(11) NOT NULL DEFAULT 0,
            `guest_id` varchar(255) NOT NULL DEFAULT '',
            `post_type` varchar(100) NOT NULL,
            `post_or_page_id` int(11) NOT NULL,
            `straight_face_count` int(11) NOT NULL DEFAULT 0,
            `smiley_face_count` int(11) NOT NULL DEFAULT 0,
            `sad_face_count` int(11) NOT NULL DEFAULT 0,
            `shy_count` int(11) NOT NULL DEFAULT 0,
            `angry_count` int(11) NOT NULL DEFAULT 0,
            `boring_count` int(11) NOT NULL DEFAULT 0,
            `love_count` int(11) NOT NULL DEFAULT 0,
            `surprised_count` int(11) NOT NULL DEFAULT 0,
            `created_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `user_id` (`user_id`),
            KEY `guest_id` (`guest_id`)
        ) $charset_collate";

		// Add the CHARSET and COLLATE to the end of the query
		$schema .= " DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci";

		// dbDelta to create or update tables
		dbDelta($schema);
	}
}
