<?php
/**
 * Tabelele custom ale plugin-ului, cu versiune de schemă pentru migrări (PRD §7).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Install;

defined( 'ABSPATH' ) || exit;

/**
 * Creează / actualizează tabelele.
 */
class Schema {

	/**
	 * Versiunea curentă a schemei. Se mărește la fiecare modificare a tabelelor.
	 */
	const VERSION = 2;

	/**
	 * Opțiunea în care se salvează versiunea instalată.
	 */
	const OPTION = 'smie_db_version';

	/**
	 * Numele tabelelor (cu prefix).
	 *
	 * @return array{jobs: string, log: string, templates: string}
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'jobs'      => $wpdb->prefix . 'smie_jobs',
			'log'       => $wpdb->prefix . 'smie_log',
			'templates' => $wpdb->prefix . 'smie_templates',
		);
	}

	/**
	 * Hook-ul de activare.
	 */
	public static function activate() {
		self::install();
	}

	/**
	 * Rulează migrarea dacă versiunea instalată e mai veche.
	 */
	public static function maybe_upgrade() {
		if ( (int) get_option( self::OPTION, 0 ) < self::VERSION ) {
			self::install();
		}
	}

	/**
	 * Creează sau actualizează tabelele (dbDelta).
	 *
	 * Notă: coloana PRD `row_number` se numește `file_row`, pentru că ROW_NUMBER este cuvânt rezervat în MySQL 8.
	 * Versiunea 2 (M7): coloana `kind` (import | export) pe job-uri și șabloane; rândurile existente rămân „import”.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$t       = self::tables();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$t['jobs']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid varchar(64) NOT NULL,
  kind varchar(10) NOT NULL DEFAULT 'import',
  status varchar(20) NOT NULL DEFAULT 'draft',
  file_path varchar(255) NOT NULL DEFAULT '',
  file_name varchar(255) NOT NULL DEFAULT '',
  file_type varchar(10) NOT NULL DEFAULT '',
  sheet varchar(191) NOT NULL DEFAULT '',
  header_row int(10) unsigned NOT NULL DEFAULT 1,
  mapping longtext NULL,
  options longtext NULL,
  stats longtext NULL,
  total_groups int(10) unsigned NOT NULL DEFAULT 0,
  pos int(10) unsigned NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  started_at datetime NULL DEFAULT NULL,
  finished_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY status (status),
  KEY kind (kind),
  KEY created_at (created_at)
) $charset;
CREATE TABLE {$t['log']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  job_id bigint(20) unsigned NOT NULL,
  file_row int(10) unsigned NOT NULL DEFAULT 0,
  sku varchar(191) NOT NULL DEFAULT '',
  level varchar(10) NOT NULL DEFAULT 'info',
  message text NOT NULL,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY job_id (job_id)
) $charset;
CREATE TABLE {$t['templates']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(10) NOT NULL DEFAULT 'import',
  name varchar(191) NOT NULL,
  mapping longtext NULL,
  options longtext NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id)
) $charset;";

		dbDelta( $sql );
		update_option( self::OPTION, self::VERSION, false );
	}

	/**
	 * Șterge tabelele și opțiunile (doar din uninstall.php, dacă e bifată setarea).
	 */
	public static function drop() {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		delete_option( self::OPTION );
	}
}
