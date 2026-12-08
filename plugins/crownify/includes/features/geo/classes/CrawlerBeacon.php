<?php

namespace DaftPlug\Rankify\Features\Geo;

use DaftPlug\Rankify\Features\Robots\AiCrawlers;
use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Lets a page cache report AI crawler hits without serving an uncached page.
 *
 * The cache drop-in includes cache-beacon.php, which only writes a line for a
 * known crawler user agent. This class drains that file on shutdown and on the
 * daily cleanup, and also accepts the same report over REST for a cache that
 * would rather call a URL. Ordinary visitors are ignored: identification is
 * the same list CrawlerLog already uses.
 */
class CrawlerBeacon
{
  const SEEN_OPTION = 'rankify_crawler_beacon_seen';

  /**
   * Token list for the cache drop-in. Autoload is off: a front-end request
   * should not pay to load it, and the file is only a copy for code that
   * runs before WordPress.
   */
  const TOKENS_OPTION = 'rankify_crawler_tokens';

  public static function boot()
  {
    add_action('rest_api_init', [self::class, 'registerRoute']);
    add_action('shutdown', [self::class, 'drain'], 4);
    add_action(CrawlerLog::CLEANUP_HOOK, [self::class, 'drain']);
    self::syncTokens();
  }

  public static function registerRoute()
  {
    \DaftPlug\Rankify\Helpers\Utils::registerRestRoute('/crawler-beacon', [
      'methods' => ['GET', 'POST'],
      'permission_callback' => '__return_true',
      'callback' => [self::class, 'ping'],
      'args' => [
        'path' => [
          'type' => 'string',
          'required' => false,
        ],
      ],
    ]);
  }

  /**
   * Uncached ping. The user agent is the request's own — a caller cannot name
   * a different bot than the one this request claims to be.
   */
  public static function ping(\WP_REST_Request $request)
  {
    nocache_headers();
    if (!headers_sent()) {
      header('X-Robots-Tag: noindex', false);
    }

    if ('on' !== Utils::getSetting('aeoCitationTracking')) {
      return new \WP_REST_Response(null, 204);
    }

    $agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
    $token = AiCrawlers::identify($agent);
    $path = self::pathFrom((string) $request->get_param('path'));

    if ('' === $token || '' === $path) {
      return new \WP_REST_Response(null, 204);
    }

    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    CrawlerLog::record(Database::KIND_CRAWLER, $token, $path, filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '', 0);
    update_option(self::SEEN_OPTION, 1, false);

    return new \WP_REST_Response(null, 204);
  }

  /**
   * True once a cache has actually delivered a hit through the beacon.
   * Until then the overview still has to say the numbers may be low.
   */
  public static function receiving()
  {
    return (bool) get_option(self::SEEN_OPTION, false);
  }

  public static function directory()
  {
    return trailingslashit(WP_CONTENT_DIR) . 'uploads/rankify/';
  }

  /**
   * Keep the token list available to a cache drop-in.
   *
   * The option is the copy that matters. The JSON file exists only because
   * Lightify's advanced-cache.php includes cache-beacon.php before WordPress
   * boots. Writing that file on every request is how a wp-cli run, as a
   * different user, left a file the web server could not replace and then
   * warned on for the rest of the day. Compare first, and write only when
   * the list is missing or has actually changed.
   */
  public static function syncTokens()
  {
    // Logged tokens only, longest first, so the cache drop-in matches the same
    // way identify() does. A robots.txt control token never appears in a
    // User-Agent, and a shorter token must not win over a more specific one.
    $tokens = AiCrawlers::loggedTokens();
    $stored = get_option(self::TOKENS_OPTION, null);
    if (!is_array($stored) || $stored !== $tokens) {
      update_option(self::TOKENS_OPTION, $tokens, false);
    }

    $encoded = wp_json_encode($tokens);
    if (!is_string($encoded)) {
      return;
    }

    $path = self::directory() . 'crawler-tokens.json';
    if (self::tokenFileMatches($path, $encoded)) {
      return;
    }

    // Present, but not something this process can replace. Leave it. The
    // option and the REST beacon still count visits.
    if (file_exists($path)) {
      $filesystem = self::filesystem();
      if (!$filesystem || !$filesystem->is_writable(self::directory())) {
        return;
      }
    }

    self::writeTokenFile($path, $encoded);
  }

  /**
   * Direct filesystem access for the token file and the queue.
   *
   * Relaxed ownership follows is_writable(): if this process can write the
   * uploads directory, use it. A failed init means skip the write rather than
   * fall back to raw PHP and warn.
   *
   * @return \WP_Filesystem_Base|null
   */
  protected static function filesystem()
  {
    global $wp_filesystem;

    if ($wp_filesystem instanceof \WP_Filesystem_Base) {
      return $wp_filesystem;
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';

    if (!WP_Filesystem(false, self::directory(), true)) {
      return null;
    }

    global $wp_filesystem;

    return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : null;
  }

  /**
   * True when the drop-in file already holds this exact list.
   *
   * Unreadable files are not a match and are not read: a permission failure
   * from file_get_contents would be the warning this method exists to avoid.
   */
  protected static function tokenFileMatches($path, $encoded)
  {
    if (!is_readable($path)) {
      return false;
    }

    $current = @file_get_contents($path);

    return is_string($current) && $current === $encoded;
  }

  /**
   * Replace the drop-in file in one rename, or do nothing if that fails.
   *
   * Errors are suppressed on purpose. A directory this user cannot write
   * must not log a warning on the next page view.
   */
  protected static function writeTokenFile($path, $encoded)
  {
    $directory = self::directory();
    if (!is_dir($directory) && !@wp_mkdir_p($directory)) {
      return;
    }

    $filesystem = self::filesystem();
    if (!$filesystem || !$filesystem->is_writable($directory)) {
      return;
    }

    $temporary = $directory . '.crawler-tokens-' . wp_generate_password(8, false, false) . '.tmp';
    if (!is_int(@file_put_contents($temporary, $encoded, LOCK_EX))) {
      if (file_exists($temporary)) {
        wp_delete_file($temporary);
      }

      return;
    }

    $filesystem->chmod($temporary, self::fileMode());

    // WP_Filesystem::move() deletes an existing destination before renaming.
    // Park the current file first so a failed replace does not leave the
    // drop-in with nothing to read.
    $backup = '';
    if ($filesystem->exists($path)) {
      $backup = $directory . '.crawler-tokens-' . wp_generate_password(8, false, false) . '.bak';
      if (!$filesystem->move($path, $backup)) {
        wp_delete_file($temporary);

        return;
      }
    }

    if (!$filesystem->move($temporary, $path)) {
      if ('' !== $backup) {
        $filesystem->move($backup, $path);
      }
      wp_delete_file($temporary);

      return;
    }

    if ('' !== $backup) {
      wp_delete_file($backup);
    }
  }

  /**
   * Same mode WordPress uses for files it creates, once FS_CHMOD_FILE exists.
   * Front-end requests have not loaded that admin file, so repeat its rule.
   */
  protected static function fileMode()
  {
    if (defined('FS_CHMOD_FILE')) {
      return (int) FS_CHMOD_FILE;
    }

    $perms = @fileperms(ABSPATH . 'index.php');
    if (!is_int($perms)) {
      return 0644;
    }

    return ($perms & 0777) | 0644;
  }

  /**
   * Move the queue aside and record it. New lines written while this runs land
   * in a fresh file, so a cache hit during drain is not lost.
   */
  public static function drain()
  {
    $file = self::directory() . 'crawler-queue.log';
    if (!is_file($file)) {
      return;
    }

    $processing = $file . '.' . wp_generate_password(8, false, false);
    $filesystem = self::filesystem();
    if (!$filesystem || !$filesystem->move($file, $processing)) {
      return;
    }

    $lines = @file($processing, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    wp_delete_file($processing);

    if (!is_array($lines) || empty($lines)) {
      return;
    }

    $limit = 500;
    if (count($lines) > $limit) {
      $rest = array_slice($lines, $limit);
      $lines = array_slice($lines, 0, $limit);
      @file_put_contents($file, implode("\n", $rest) . "\n", FILE_APPEND | LOCK_EX);
    }

    if ('on' !== Utils::getSetting('aeoCitationTracking')) {
      return;
    }

    $recorded = 0;
    foreach ($lines as $line) {
      $row = json_decode((string) $line, true);
      if (!is_array($row)) {
        continue;
      }

      $token = AiCrawlers::identify(isset($row['token']) ? (string) $row['token'] : '');
      $path = self::pathFrom(isset($row['path']) ? (string) $row['path'] : '');
      if ('' === $token || '' === $path) {
        continue;
      }

      $ip = isset($row['ip']) && filter_var($row['ip'], FILTER_VALIDATE_IP) ? $row['ip'] : '';
      CrawlerLog::record(Database::KIND_CRAWLER, $token, $path, $ip, 0);
      $recorded++;
    }

    if ($recorded > 0) {
      update_option(self::SEEN_OPTION, 1, false);
    }
  }

  public static function pathFrom($value)
  {
    $path = wp_parse_url((string) $value, PHP_URL_PATH);
    if (!is_string($path) || '' === $path) {
      return '';
    }

    $path = '/' . ltrim($path, '/');
    if (false !== strpos($path, '..') || false !== stripos($path, 'crawler-beacon')) {
      return '';
    }

    return mb_substr($path, 0, 500);
  }
}
