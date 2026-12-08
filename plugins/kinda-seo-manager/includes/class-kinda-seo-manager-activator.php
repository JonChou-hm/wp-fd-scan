<?php
/**
 * Fired during plugin activation.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kinda_SEO_Manager_Activator {

	/**
	 * Runs on activation:
	 * - seeds default option values so the Settings tabs have sane defaults
	 * - flags that the admin menu/settings tab should be shown
	 */
	public static function activate() {

		$defaults = array(
			'general' => array(
				'title_separator'        => '-',
				'post_title_template'    => '%%title%% %%sep%% %%sitename%%',
				'post_desc_template'     => '%%excerpt%%',
				'page_title_template'    => '%%title%% %%sep%% %%sitename%%',
				'page_desc_template'     => '%%excerpt%%',
				'category_title_template'=> '%%term_title%% %%sep%% %%sitename%%',
				'category_desc_template' => '%%term_description%%',
				'post_tag_title_template'=> '%%term_title%% %%sep%% %%sitename%%',
				'post_tag_desc_template' => '%%term_description%%',
			),
			'general_submenu' => array(
				'website_name'         => get_bloginfo( 'name' ),
				'company_or_person'    => 'company',
				'company_name'         => get_bloginfo( 'name' ),
				'company_logo'         => '',
				'person_name'          => '',
				'person_logo'          => '',
				'facebook_url'         => '',
				'twitter_url'          => '',
				'default_social_image' => '',
			),
			'social'  => array(
				'facebook_url'         => '',
				'twitter_url'          => '',
				'default_social_image' => '',
			),
			'advanced' => array(
				'noindex_archives' => 0,
				'noindex_author'   => 0,
				'noindex_tags'     => 0,
			),
			'config' => array(
				'token' => '',
			),
		);

		// Seed options if they don't exist yet
		if ( false === get_option( 'kinda_seo_general_settings' ) ) {
			update_option( 'kinda_seo_general_settings', $defaults['general'] );
		}
		if ( false === get_option( 'kinda_seo_general_submenu_settings' ) ) {
			update_option( 'kinda_seo_general_submenu_settings', $defaults['general_submenu'] );
		}
		if ( false === get_option( 'kinda_seo_config_settings' ) ) {
			update_option( 'kinda_seo_config_settings', $defaults['config'] );
		}
		if ( false === get_option( 'kinda_seo_social_settings' ) ) {
			update_option( 'kinda_seo_social_settings', $defaults['social'] );
		}
		if ( false === get_option( 'kinda_seo_advanced_settings' ) ) {
			update_option( 'kinda_seo_advanced_settings', $defaults['advanced'] );
		}

		update_option( 'kinda_seo_activated', true );
		update_option( 'kinda_seo_version', KINDA_SEO_MANAGER_VERSION );

		// Create the applicable data database table.
		self::create_database_table();

		flush_rewrite_rules();
	}

	/**
	 * Creates the prefix_kinda_seo_applicable_data table.
	 */
	public static function create_database_table() {
		global $wpdb;
		$table_name      = $wpdb->prefix . 'kinda_seo_applicable_data';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table_name (
			id int(11) NOT NULL AUTO_INCREMENT,
			tool_id int(11) NOT NULL,
			url text NOT NULL,
			title text NOT NULL,
			description text NOT NULL,
			`schema` text NOT NULL,
			page_data longtext NOT NULL,
			is_applied enum('0','1') NOT NULL DEFAULT '0',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
