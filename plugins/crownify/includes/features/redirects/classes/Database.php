<?php

namespace DaftPlug\Rankify\Features\Redirects;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Schema for the two tables this feature owns.
 *
 * Redirect rules and 404 hits get real tables rather than living in the
 * settings option. A site with 5,000 rules stored as one serialised array
 * would unserialise all of them on every single request; an indexed lookup
 * touches one row.
 */
class Database
{
  const VERSION = 2;
  const VERSION_OPTION = 'rankify_db_version';

  public static function redirectsTable()
  {
    global $wpdb;

    return $wpdb->prefix . 'rankify_redirects';
  }

  public static function logTable()
  {
    global $wpdb;

    return $wpdb->prefix . 'rankify_404_log';
  }

  /**
   * Create or migrate. Safe to call on every load — it returns immediately
   * unless the stored version is behind.
   */
  public static function maybeInstall()
  {
    if ((int) get_option(self::VERSION_OPTION) === self::VERSION) {
      return;
    }

    self::install();

    // Don't stamp the version if the new column is missing: the next request
    // retries, instead of treating a failed migration as done.
    if (!self::columnExists(self::redirectsTable(), 'match_existing')) {
      return;
    }

    update_option(self::VERSION_OPTION, self::VERSION);
  }

  public static function install()
  {
    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset = $wpdb->get_charset_collate();
    $redirects = self::redirectsTable();
    $log = self::logTable();

    // `source_hash` exists because MySQL cannot index a long URL usefully and
    // the hot path is an exact-match lookup on every 404. Hashing to a fixed
    // 32 chars makes that a single indexed equality test regardless of URL
    // length. `source` is still stored for display and for regex matching.
    $redirectsSql = "CREATE TABLE {$redirects} (
      id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
      source varchar(500) NOT NULL DEFAULT '',
      source_hash char(32) NOT NULL DEFAULT '',
      target varchar(500) NOT NULL DEFAULT '',
      type varchar(20) NOT NULL DEFAULT 'exact',
      code smallint(5) unsigned NOT NULL DEFAULT 301,
      enabled tinyint(1) NOT NULL DEFAULT 1,
      match_existing tinyint(1) NOT NULL DEFAULT 0,
      hits bigint(20) unsigned NOT NULL DEFAULT 0,
      last_accessed datetime DEFAULT NULL,
      created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
      PRIMARY KEY (id),
      KEY source_hash (source_hash),
      KEY type_enabled (type, enabled)
    ) {$charset};";

    // `url_hash` is unique so a repeated 404 increments a counter instead of
    // inserting a row. Without it a single crawler loop can add millions of
    // rows in an afternoon, which is the classic way this feature takes a site
    // down rather than helping it.
    $logSql = "CREATE TABLE {$log} (
      id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
      url varchar(500) NOT NULL DEFAULT '',
      url_hash char(32) NOT NULL DEFAULT '',
      referrer varchar(500) NOT NULL DEFAULT '',
      user_agent varchar(255) NOT NULL DEFAULT '',
      hits bigint(20) unsigned NOT NULL DEFAULT 1,
      last_seen datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
      PRIMARY KEY (id),
      UNIQUE KEY url_hash (url_hash),
      KEY last_seen (last_seen)
    ) {$charset};";

    dbDelta($redirectsSql);
    dbDelta($logSql);

    // dbDelta is particular about column diffs. The explicit add is what an
    // existing install actually runs; the column in the CREATE above is what a
    // fresh install gets, and what dbDelta compares against later.
    self::ensureMatchExistingColumn();

    delete_transient('rankify_redirect_patterns');
    delete_transient('rankify_redirect_existing_count');
  }

  /**
   * Whether a column is present. Used to confirm the migration, not on the
   * request path.
   */
  public static function columnExists($table, $column)
  {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check for the custom redirects table.
    $found = $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, $column));

    return !empty($found);
  }

  /**
   * Add match_existing when an older table does not have it yet.
   *
   * Default 0 keeps every existing rule on the 404-only behaviour it was
   * saved with. The flag is opt-in per rule.
   */
  protected static function ensureMatchExistingColumn()
  {
    global $wpdb;

    $table = self::redirectsTable();
    if (self::columnExists($table, 'match_existing')) {
      return;
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time migration of this plugin's redirects table.
    $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD COLUMN match_existing tinyint(1) NOT NULL DEFAULT 0 AFTER enabled', $table));
  }

  public static function drop()
  {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall of this plugin's redirects table.
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', self::redirectsTable()));
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall of this plugin's 404 table.
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', self::logTable()));

    delete_option(self::VERSION_OPTION);
  }

  /**
   * Normalize a URL or path to the form both tables store and compare.
   *
   * Everything becomes a root-relative path with no query string, no trailing
   * slash and no host. Without one canonical form, "/about", "/about/" and
   * "https://site.com/about" would be three different rules for one page.
   */
  public static function normalize($url)
  {
    $url = trim((string) $url);
    if ('' === $url) {
      return '';
    }

    // Strip the host when one is present so rules written either way match.
    $parsed = wp_parse_url($url);
    $path = isset($parsed['path']) ? $parsed['path'] : $url;

    $path = '/' . ltrim($path, '/');
    $path = rtrim($path, '/');

    // The site may live in a subdirectory; rules are stored relative to it.
    $home = wp_parse_url(home_url('/'), PHP_URL_PATH);
    if ($home && '/' !== $home) {
      $home = rtrim($home, '/');
      if (0 === strpos($path, $home)) {
        $path = substr($path, strlen($home));
      }
    }

    return '' === $path ? '/' : $path;
  }

  public static function hash($value)
  {
    return md5(self::normalize($value));
  }
}
