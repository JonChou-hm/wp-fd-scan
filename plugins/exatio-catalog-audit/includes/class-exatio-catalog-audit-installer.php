<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and upgrades plugin DB schema.
 */
class Exatio_Catalog_Audit_Installer {

	/**
	 * Config service.
	 *
	 * @var Exatio_Catalog_Audit_Config
	 */
	private $config;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->config = new Exatio_Catalog_Audit_Config();
	}

	/**
	 * Creates or upgrades custom tables.
	 *
	 * @return void
	 */
	public function install_or_upgrade() {
		$current_version = get_option( EXATIO_CATALOG_AUDIT_DB_VERSION_OPTION, '' );

		if ( EXATIO_CATALOG_AUDIT_DB_VERSION === $current_version ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$runs_table      = $this->config->get_runs_table();
		$issues_table    = $this->config->get_issues_table();
		$items_table     = $this->config->get_issue_items_table();

		$sql_runs = "
		CREATE TABLE {$runs_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			status VARCHAR(20) NOT NULL,
			started_at DATETIME NULL,
			finished_at DATETIME NULL,
			processed_items BIGINT UNSIGNED NOT NULL DEFAULT 0,
			total_items BIGINT UNSIGNED NOT NULL DEFAULT 0,
			progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
			current_step VARCHAR(255) NOT NULL DEFAULT '',
			health_score DECIMAL(5,2) NOT NULL DEFAULT 0,
			summary_json LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset_collate};
		";

		$sql_issues = "
		CREATE TABLE {$issues_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			run_id BIGINT UNSIGNED NOT NULL,
			issue_key VARCHAR(120) NOT NULL,
			severity VARCHAR(20) NOT NULL,
			affected_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
			priority_score DECIMAL(10,2) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY run_issue (run_id, issue_key),
			KEY run_id (run_id),
			KEY priority_score (priority_score)
		) {$charset_collate};
		";

		$sql_items = "
		CREATE TABLE {$items_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			issue_id BIGINT UNSIGNED NOT NULL,
			product_id BIGINT UNSIGNED NOT NULL,
			variation_id BIGINT UNSIGNED NULL,
			context_json LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY issue_id (issue_id),
			KEY product_id (product_id),
			KEY variation_id (variation_id)
		) {$charset_collate};
		";

		dbDelta( $sql_runs );
		dbDelta( $sql_issues );
		dbDelta( $sql_items );

		update_option( EXATIO_CATALOG_AUDIT_DB_VERSION_OPTION, EXATIO_CATALOG_AUDIT_DB_VERSION, false );
	}
}
