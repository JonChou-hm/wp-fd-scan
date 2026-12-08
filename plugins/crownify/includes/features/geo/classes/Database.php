<?php

namespace DaftPlug\Rankify\Features\Geo;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Storage for the GEO measurement layer.
 *
 * One table for both AI crawler hits and AI referral visits. They differ only
 * in where the row came from, and every query the reports need — group by
 * source, group by URL, trend by day — is identical for both, so two tables
 * would mean writing the same aggregation twice.
 *
 * The important decision is that a row is **one source, one URL, one day**, not
 * one request. A crawler that fetches a page a thousand times in a day adds one
 * row with `hits = 1000`. Without that, a site under heavy crawling would have
 * a multi-million-row table within a month, which is how this feature normally
 * ends up being switched off.
 */
class Database
{
  const VERSION = 2;
  const VERSION_OPTION = 'rankify_geo_db_version';

  const KIND_CRAWLER = 'crawler';
  const KIND_REFERRAL = 'referral';

  /** Verification states for a crawler row. */
  const UNVERIFIED = 0;
  const VERIFIED = 1;
  const PENDING = 2;
  const UNVERIFIABLE = 3;

  public static function table()
  {
    global $wpdb;

    return $wpdb->prefix . 'rankify_geo_hits';
  }

  public static function maybeInstall()
  {
    if ((int) get_option(self::VERSION_OPTION) === self::VERSION) {
      return;
    }

    self::install();
    update_option(self::VERSION_OPTION, self::VERSION, false);
  }

  public static function install()
  {
    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $table = self::table();
    $charset = $wpdb->get_charset_collate();

    // `url_hash` rather than `url` in the unique key: MySQL cannot index a
    // 500-character column usefully, and the hot path is an upsert keyed on
    // exactly this tuple on every crawler request.
    $sql = "CREATE TABLE {$table} (
      id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
      kind varchar(16) NOT NULL DEFAULT 'crawler',
      source varchar(64) NOT NULL DEFAULT '',
      url varchar(500) NOT NULL DEFAULT '',
      url_hash char(32) NOT NULL DEFAULT '',
      post_id bigint(20) unsigned NOT NULL DEFAULT 0,
      day date NOT NULL DEFAULT '1970-01-01',
      hits bigint(20) unsigned NOT NULL DEFAULT 1,
      verified tinyint(1) NOT NULL DEFAULT 2,
      last_ip varchar(45) NOT NULL DEFAULT '',
      last_seen datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
      PRIMARY KEY (id),
      UNIQUE KEY hit (kind, source, url_hash, day),
      KEY day (day),
      KEY kind_source (kind, source),
      KEY verified (verified)
    ) {$charset};";

    dbDelta($sql);
  }

  public static function drop()
  {
    global $wpdb;

    $table = self::table();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall of this plugin's crawler table.
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
    delete_option(self::VERSION_OPTION);
  }

  public static function hash($value)
  {
    return md5((string) $value);
  }

  /**
   * How long rows are kept.
   *
   * Seven days free, ninety on Pro. The free window is deliberately enough to
   * answer "is anything reading my site" and not enough to answer "is it
   * reading more than last month", which is the question Pro sells on.
   */
  public static function retentionDays()
  {
    $days = \DaftPlug\Rankify\Helpers\Utils::hasActivePro() ? 90 : 7;

    return (int) apply_filters('rankify_geo_retention_days', $days);
  }
}
