<?php

namespace DaftPlug\Rankify\Features\Redirects;

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The 404 monitor.
 *
 * Unbounded growth is the single most common failure mode of this feature, and
 * there are three defences here: repeated hits on the same URL increment a
 * counter rather than inserting rows (enforced by a unique index), an ignore
 * list keeps known noise out entirely, and a scheduled cleanup enforces the
 * retention window.
 */
class Log
{
  const CLEANUP_HOOK = 'rankify_cleanup_404_log';

  /**
   * Paths that are noise on every WordPress site. Logging these fills the table
   * with things nobody will ever fix — they are probes, not broken links.
   */
  const DEFAULT_IGNORE = ['/wp-login.php', '/xmlrpc.php', '/wp-admin', '/favicon.ico', '/apple-touch-icon', '/robots.txt', '/ads.txt', '/.env', '/.git', '/wp-content/uploads', '/feed'];

  public function __construct()
  {
    add_action('template_redirect', [$this, 'maybeLog'], 20);
    add_action(self::CLEANUP_HOOK, [self::class, 'cleanup']);

    if (!wp_next_scheduled(self::CLEANUP_HOOK)) {
      wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK);
    }
  }

  /**
   * Runs at priority 20 — after Redirector at 5, so a 404 that was successfully
   * redirected never reaches here. Only genuinely unresolved URLs are logged.
   */
  public function maybeLog()
  {
    if (!is_404() || is_admin()) {
      return;
    }

    if ('on' !== Utils::getSetting('redirects404Monitor')) {
      return;
    }

    // A 410 or 451 rule marks the query as 404 because that is the only way to
    // render an error page, but the URL was handled deliberately — logging it
    // would put a URL someone chose to retire into the list of things to fix,
    // permanently.
    if (Redirector::handledRequest()) {
      return;
    }

    // Logged-in editors browsing the site generate 404s that are not the
    // public's experience, and a logged-in hit is usually someone testing.
    if (is_user_logged_in() && current_user_can('edit_posts')) {
      return;
    }

    $url = Database::normalize(isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '');
    if ('' === $url || '/' === $url || self::isIgnored($url)) {
      return;
    }

    self::record($url);
  }

  public static function isIgnored($url)
  {
    $ignore = self::DEFAULT_IGNORE;

    $custom = Utils::getSetting('redirects404Ignore');
    if (is_string($custom) && '' !== trim($custom)) {
      foreach (preg_split('/\R/', $custom) as $line) {
        $line = trim($line);
        if ('' !== $line) {
          $ignore[] = $line;
        }
      }
    }

    foreach (apply_filters('rankify_404_ignore_list', $ignore) as $pattern) {
      if (0 === stripos($url, $pattern)) {
        return true;
      }
    }

    return false;
  }

  /**
   * Insert or bump.
   *
   * ON DUPLICATE KEY UPDATE against the unique url_hash index, so a crawler
   * hammering one bad URL costs one row and one counter, not a row per request.
   */
  protected static function record($url)
  {
    global $wpdb;

    $table = Database::logTable();

    $referrer = isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '';
    $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom 404 table. Upsert, must not be cached.
    $wpdb->query(
      $wpdb->prepare(
        'INSERT INTO %i (url, url_hash, referrer, user_agent, hits, last_seen)
         VALUES (%s, %s, %s, %s, 1, %s)
         ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = VALUES(referrer)',
        $table,
        mb_substr($url, 0, 500),
        Database::hash($url),
        mb_substr($referrer, 0, 500),
        mb_substr($userAgent, 0, 255),
        current_time('mysql', true),
      ),
    );
  }

  public static function all($limit = 50, $offset = 0)
  {
    global $wpdb;

    $table = Database::logTable();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom 404 table.
    return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d', $table, (int) $limit, (int) $offset), ARRAY_A) ?: [];
  }

  public static function get($id)
  {
    global $wpdb;

    $table = Database::logTable();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom 404 table.
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $table, (int) $id), ARRAY_A) ?: null;
  }

  public static function count()
  {
    global $wpdb;

    $table = Database::logTable();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom 404 table.
    return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table));
  }

  public static function delete($id)
  {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom 404 table.
    return false !== $wpdb->delete(Database::logTable(), ['id' => (int) $id]);
  }

  public static function clear()
  {
    global $wpdb;

    $table = Database::logTable();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom 404 table.
    return false !== $wpdb->query($wpdb->prepare('TRUNCATE TABLE %i', $table));
  }

  /**
   * Drop entries older than the retention window.
   *
   * A hard row cap runs alongside the date window: a site that gets scanned
   * heavily can accumulate hundreds of thousands of distinct URLs well inside
   * 30 days, and the date rule alone would not save it.
   */
  public static function cleanup()
  {
    global $wpdb;

    $table = Database::logTable();
    $days = (int) Utils::getSetting('redirects404Retention');
    $days = $days > 0 ? $days : 30;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom 404 table.
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE last_seen < %s', $table, gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS)));

    $maxRows = (int) apply_filters('rankify_404_log_max_rows', 10000);

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom 404 table.
    $total = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table));

    if ($total > $maxRows) {
      // Keep the most-hit and most-recent; those are the ones worth fixing.
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom 404 table.
      $wpdb->query($wpdb->prepare('DELETE FROM %i ORDER BY hits ASC, last_seen ASC LIMIT %d', $table, $total - $maxRows));
    }
  }

  public static function unschedule()
  {
    wp_clear_scheduled_hook(self::CLEANUP_HOOK);
  }
}
