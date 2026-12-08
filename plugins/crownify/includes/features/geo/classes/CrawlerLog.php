<?php

namespace DaftPlug\Rankify\Features\Geo;

use DaftPlug\Rankify\Helpers\Utils;
use DaftPlug\Rankify\Features\Robots\AiCrawlers;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Records AI crawler visits.
 *
 * The whole design is shaped by one rule: **this must not cost a visitor
 * anything**. So the work happens on `shutdown`, after the response has already
 * been flushed to the client where the SAPI allows it, and amounts to a single
 * upsert. Identification is a substring match against a fixed list — no
 * lookups, no network, no regex compilation per request.
 *
 * Verification (is that user agent telling the truth?) is deliberately *not*
 * done here. A reverse DNS lookup takes tens of milliseconds and can hang, and
 * putting one on the request path would be a self-inflicted denial of service
 * the first time a resolver got slow. Rows are written as pending and verified
 * later by a scheduled job.
 */
class CrawlerLog
{
  const CLEANUP_HOOK = 'rankify_geo_cleanup';

  /**
   * Hard ceiling regardless of the retention window, in case cleanup has not
   * run — a cron that silently stopped must not turn into an unbounded table.
   */
  const MAX_ROWS = 50000;

  public function __construct()
  {
    // Priority 5 on shutdown: before anything that might exit, and late enough
    // that the page is done. `template_redirect` would be on the critical path.
    add_action('shutdown', [$this, 'maybeLog'], 5);

    // Drain cached-hit reports before this request's own log line, and publish
    // the crawler token list the page-cache drop-in matches against.
    CrawlerBeacon::boot();

    add_action(self::CLEANUP_HOOK, [__CLASS__, 'cleanup']);

    if (!wp_next_scheduled(self::CLEANUP_HOOK)) {
      wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK);
    }
  }

  public function maybeLog()
  {
    if ('on' !== Utils::getSetting('aeoCitationTracking')) {
      return;
    }

    // Only real front-end page views. Admin, cron, REST and AJAX are not what
    // anyone means by "which pages are AI crawlers reading".
    if (is_admin() || wp_doing_cron() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || (defined('WP_CLI') && WP_CLI)) {
      return;
    }

    if ('GET' !== ($_SERVER['REQUEST_METHOD'] ?? 'GET')) {
      return;
    }

    $bot = AiCrawlers::identify();
    if ('' === $bot) {
      return;
    }

    $url = $this->requestPath();
    if ('' === $url) {
      return;
    }

    self::record(Database::KIND_CRAWLER, $bot, $url, $this->clientIp(), $this->currentPostId());
  }

  /**
   * One upsert. Called by the referral tracker too, which needs exactly the
   * same write with a different kind.
   */
  public static function record($kind, $source, $url, $ip = '', $postId = 0)
  {
    global $wpdb;

    $table = Database::table();
    $now = current_time('mysql', true);

    // ON DUPLICATE KEY UPDATE is what makes this one statement instead of a
    // select-then-insert-or-update, and what makes concurrent crawler requests
    // safe without a lock.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom crawler table. Upsert, must not be cached.
    $wpdb->query(
      $wpdb->prepare(
        'INSERT INTO %i (kind, source, url, url_hash, post_id, day, hits, verified, last_ip, last_seen)
         VALUES (%s, %s, %s, %s, %d, %s, 1, %d, %s, %s)
         ON DUPLICATE KEY UPDATE hits = hits + 1, last_ip = VALUES(last_ip), last_seen = VALUES(last_seen)',
        $table,
        $kind,
        $source,
        $url,
        Database::hash($url),
        (int) $postId,
        gmdate('Y-m-d'),
        Database::KIND_CRAWLER === $kind ? Database::PENDING : Database::UNVERIFIABLE,
        $ip,
        $now,
      ),
    );
  }

  protected function requestPath()
  {
    $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    if ('' === $uri) {
      return '';
    }

    $path = (string) wp_parse_url($uri, PHP_URL_PATH);

    return '' === $path ? '/' : mb_substr($path, 0, 500);
  }

  protected function currentPostId()
  {
    // Recorded so the report can link to the post, and so deleting a post can
    // be reflected. Falls back to 0 for archives and the front page.
    return is_singular() ? (int) get_queried_object_id() : 0;
  }

  /**
   * The client IP, for later verification.
   *
   * Proxy headers are only trusted when the site says so, because
   * `X-Forwarded-For` is attacker-controlled on a site that is not behind a
   * proxy — and here a forged IP would let someone mark a spoofed crawler as
   * verified.
   */
  protected function clientIp()
  {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

    if (apply_filters('rankify_trust_proxy_headers', false) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
      $forwarded = explode(',', sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR'])));
      $candidate = trim($forwarded[0]);

      if (filter_var($candidate, FILTER_VALIDATE_IP)) {
        $ip = $candidate;
      }
    }

    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
  }

  // ────────────────────────────────────────────────────────────
  // Reporting
  // ────────────────────────────────────────────────────────────

  /**
   * Totals per bot over the window.
   *
   * @return array<int,array{source:string,vendor:string,hits:int,urls:int,verified:int,citation:bool}>
   */
  public static function byBot($days = null)
  {
    global $wpdb;

    $days = null === $days ? Database::retentionDays() : (int) $days;
    $table = Database::table();
    $crawlers = AiCrawlers::all();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom crawler table. Report query.
    $rows = $wpdb->get_results($wpdb->prepare('SELECT source, SUM(hits) hits, COUNT(DISTINCT url_hash) urls, SUM(CASE WHEN verified = %d THEN hits ELSE 0 END) verified FROM %i WHERE kind = %s AND day >= %s GROUP BY source ORDER BY hits DESC', Database::VERIFIED, $table, Database::KIND_CRAWLER, self::since($days)), ARRAY_A);

    $out = [];

    foreach (is_array($rows) ? $rows : [] as $row) {
      $meta = isset($crawlers[$row['source']]) ? $crawlers[$row['source']] : [];

      $out[] = [
        'source' => $row['source'],
        'vendor' => isset($meta['vendor']) ? $meta['vendor'] : __('Unknown', 'crownify'),
        'citation' => !empty($meta['citation']),
        'hits' => (int) $row['hits'],
        'urls' => (int) $row['urls'],
        'verified' => (int) $row['verified'],
      ];
    }

    return $out;
  }

  /**
   * The pages crawlers actually read.
   *
   * @return array<int,array{url:string,postId:int,hits:int,bots:int}>
   */
  public static function topUrls($limit = 10, $days = null, $kind = Database::KIND_CRAWLER)
  {
    global $wpdb;

    $days = null === $days ? Database::retentionDays() : (int) $days;
    $table = Database::table();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom crawler table. Report query.
    $rows = $wpdb->get_results($wpdb->prepare('SELECT url, MAX(post_id) post_id, SUM(hits) hits, COUNT(DISTINCT source) sources FROM %i WHERE kind = %s AND day >= %s GROUP BY url_hash, url ORDER BY hits DESC LIMIT %d', $table, $kind, self::since($days), (int) $limit), ARRAY_A);

    return array_map(
      static function ($row) {
        return [
          'url' => $row['url'],
          'postId' => (int) $row['post_id'],
          'hits' => (int) $row['hits'],
          'bots' => (int) $row['sources'],
        ];
      },
      is_array($rows) ? $rows : [],
    );
  }

  /**
   * Daily totals, with empty days filled in.
   *
   * A sparse series would draw a chart that silently omits the days nothing
   * happened, which reads as a flat line rather than a gap.
   *
   * @return array<int,array{day:string,hits:int}>
   */
  public static function trend($days = null, $kind = Database::KIND_CRAWLER)
  {
    global $wpdb;

    $days = null === $days ? Database::retentionDays() : (int) $days;
    $table = Database::table();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom crawler table. Report query.
    $rows = $wpdb->get_results($wpdb->prepare('SELECT day, SUM(hits) hits FROM %i WHERE kind = %s AND day >= %s GROUP BY day', $table, $kind, self::since($days)), ARRAY_A);

    $found = [];
    foreach (is_array($rows) ? $rows : [] as $row) {
      $found[$row['day']] = (int) $row['hits'];
    }

    $series = [];
    for ($offset = $days - 1; $offset >= 0; $offset--) {
      $day = gmdate('Y-m-d', strtotime("-{$offset} days"));
      $series[] = ['day' => $day, 'hits' => isset($found[$day]) ? $found[$day] : 0];
    }

    return $series;
  }

  public static function totals($days = null)
  {
    global $wpdb;

    $days = null === $days ? Database::retentionDays() : (int) $days;
    $table = Database::table();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom crawler table. Report query.
    $row = $wpdb->get_row($wpdb->prepare('SELECT SUM(hits) hits, COUNT(DISTINCT source) bots, COUNT(DISTINCT url_hash) urls FROM %i WHERE kind = %s AND day >= %s', $table, Database::KIND_CRAWLER, self::since($days)), ARRAY_A);

    return [
      'hits' => (int) ($row['hits'] ?? 0),
      'bots' => (int) ($row['bots'] ?? 0),
      'urls' => (int) ($row['urls'] ?? 0),
      'days' => $days,
    ];
  }

  protected static function since($days)
  {
    return gmdate('Y-m-d', strtotime('-' . max(0, (int) $days - 1) . ' days'));
  }

  /**
   * Whether a full-page cache is likely to be hiding hits.
   *
   * This matters more than it looks. A page cache serves from a drop-in that
   * runs *before* plugins load, so a crawler hitting a cached page never
   * reaches this class and is never counted. Verified against Lightify on a
   * live site: with the cache warm, only the first request of each URL was
   * logged.
   *
   * A drop-in can still report those hits without skipping the cache. It includes
   * includes/features/geo/cache-beacon.php (or calls the crawler-beacon REST
   * route) and this class drains the queue on shutdown. Until a cache actually
   * does that, the reports keep saying the figure is a floor.
   */
  public static function pageCacheActive()
  {
    if (defined('WP_CACHE') && WP_CACHE && file_exists(WP_CONTENT_DIR . '/advanced-cache.php')) {
      return true;
    }

    // Hosts and CDNs that cache in front of PHP entirely.
    foreach (['WPCOM_IS_VIP_ENV', 'KINSTA_CACHE_ZONE', 'WPE_APIKEY', 'PAGELYBIN', 'SPINUPWP_CACHE_PATH'] as $constant) {
      if (defined($constant)) {
        return true;
      }
    }

    return (bool) apply_filters('rankify_page_cache_active', false);
  }

  // ────────────────────────────────────────────────────────────
  // Housekeeping
  // ────────────────────────────────────────────────────────────

  public static function cleanup()
  {
    global $wpdb;

    $table = Database::table();
    $cutoff = gmdate('Y-m-d', strtotime('-' . Database::retentionDays() . ' days'));

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom crawler table.
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE day < %s', $table, $cutoff));

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom crawler table.
    $total = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table));

    if ($total > self::MAX_ROWS) {
      // Oldest first: recent data is the data anyone looks at.
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom crawler table.
      $wpdb->query($wpdb->prepare('DELETE FROM %i ORDER BY day ASC, id ASC LIMIT %d', $table, $total - self::MAX_ROWS));
    }
  }

  public static function clear()
  {
    global $wpdb;

    $table = Database::table();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom crawler table.
    return (int) $wpdb->query($wpdb->prepare('DELETE FROM %i', $table));
  }

  public static function unschedule()
  {
    $timestamp = wp_next_scheduled(self::CLEANUP_HOOK);

    if ($timestamp) {
      wp_unschedule_event($timestamp, self::CLEANUP_HOOK);
    }
  }
}
