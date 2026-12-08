<?php
/**
 * Tables, schedule, cleanup on deactivation.
 *
 * @package CatcodeMia
 */

namespace CatcodeMia\Core;

defined( 'ABSPATH' ) || exit;

class Installer {

	public const VERSION_OPTION = 'catcode_mia_version';

	/** Scan state (running / done, cursor, counters). */
	public const SCAN_OPTION = 'catcode_mia_scan';

	public static function activate(): void {
		self::create_tables();
		update_option( self::VERSION_OPTION, self::schema(), false );
	}

	/**
	 * What the tables were last built for: the version plus the build mark, so that a
	 * different build uploaded over this one (no activation hook runs then) still
	 * triggers the upgrade check.
	 */
	public static function schema(): string {
		$schema = CATCODE_MIA_VERSION;
		return $schema;
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'catcode_mia_scan_step' );
	}

	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate = $wpdb->get_charset_collate();

		// One row per image slot of a product or variation: main image, gallery image, variation image.
		dbDelta(
			'CREATE TABLE ' . Store::images_table() . " (
  id bigint(20) unsigned NOT NULL auto_increment,
  product_id bigint(20) unsigned NOT NULL default 0,
  parent_id bigint(20) unsigned NOT NULL default 0,
  attachment_id bigint(20) unsigned NOT NULL default 0,
  role varchar(10) NOT NULL default '',
  pos smallint(5) unsigned NOT NULL default 0,
  width int(10) unsigned NOT NULL default 0,
  height int(10) unsigned NOT NULL default 0,
  bytes bigint(20) unsigned NOT NULL default 0,
  mime varchar(50) NOT NULL default '',
  status varchar(12) NOT NULL default '',
  below_rec tinyint(1) unsigned NOT NULL default 0,
  better_id bigint(20) unsigned NOT NULL default 0,
  better_w int(10) unsigned NOT NULL default 0,
  better_h int(10) unsigned NOT NULL default 0,
  better_kind varchar(10) NOT NULL default '',
  better_file varchar(255) NOT NULL default '',
  PRIMARY KEY  (id),
  KEY product_id (product_id),
  KEY parent_id (parent_id),
  KEY attachment_id (attachment_id),
  KEY status (status)
) $collate;"
		);

		// One row per product or variation: what Google would get as image_link.
		dbDelta(
			'CREATE TABLE ' . Store::products_table() . " (
  product_id bigint(20) unsigned NOT NULL,
  parent_id bigint(20) unsigned NOT NULL default 0,
  ptype varchar(20) NOT NULL default '',
  verdict varchar(10) NOT NULL default '',
  main_id bigint(20) unsigned NOT NULL default 0,
  main_w int(10) unsigned NOT NULL default 0,
  main_h int(10) unsigned NOT NULL default 0,
  best_id bigint(20) unsigned NOT NULL default 0,
  images smallint(5) unsigned NOT NULL default 0,
  bad_extra smallint(5) unsigned NOT NULL default 0,
  library_fix smallint(5) unsigned NOT NULL default 0,
  scanned int(10) unsigned NOT NULL default 0,
  PRIMARY KEY  (product_id),
  KEY parent_id (parent_id),
  KEY verdict (verdict)
) $collate;"
		);
	}
}
