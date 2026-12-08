<?php

/**
 * Counts an AI crawler hit from inside a page-cache drop-in.
 *
 * The drop-in runs before plugins load, so this file does not load WordPress
 * and does not print anything. It appends one line when the user agent is in
 * the token list Crownify last wrote to uploads/rankify/crawler-tokens.json.
 * That file is refreshed only when the list changes. If it is missing or
 * cannot be read, this returns without a warning. Crownify reads the queue
 * later. The cached response is unchanged.
 *
 * Lightify, in assets/advanced-cache.php, on the branch that is about to send
 * a cached page (do not skip the cache, and do not change its headers):
 *
 *   $crownifyBeacon = WP_PLUGIN_DIR . '/crownify/includes/features/geo/cache-beacon.php';
 *   if (!is_file($crownifyBeacon)) {
 *     $crownifyBeacon = WP_PLUGIN_DIR . '/rankify-pro/includes/features/geo/cache-beacon.php';
 *   }
 *   if (!is_file($crownifyBeacon)) {
 *     $crownifyBeacon = WP_PLUGIN_DIR . '/rankify/includes/features/geo/cache-beacon.php';
 *   }
 *   if (is_file($crownifyBeacon)) {
 *     require_once $crownifyBeacon;
 *     if (function_exists('rankify_cache_crawler_beacon')) {
 *       rankify_cache_crawler_beacon(
 *         isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '',
 *         isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : ''
 *       );
 *     }
 *   }
 *
 * A cache that would rather make an HTTP call can request
 * /wp-json/crownify/v1/crawler-beacon?path=/the/page with the original
 * User-Agent. /wp-json/rankify/v1/crawler-beacon is the same route. The
 * include above does not depend on loopback.
 */

// advanced-cache.php includes this after ABSPATH is defined and before any
// WordPress function exists. A direct request has neither.
if (!defined('ABSPATH')) {
  exit();
}

if (!function_exists('rankify_cache_crawler_beacon')) {
  function rankify_cache_crawler_beacon($userAgent, $requestUri)
  {
    if (!defined('WP_CONTENT_DIR')) {
      return;
    }

    $dir = WP_CONTENT_DIR . '/uploads/rankify';
    $tokens = json_decode((string) @file_get_contents($dir . '/crawler-tokens.json'), true);
    if (!is_array($tokens)) {
      return;
    }

    $userAgent = (string) $userAgent;
    $matched = '';
    foreach ($tokens as $token) {
      if (!is_string($token) || '' === $token) {
        continue;
      }

      if (false !== stripos($userAgent, $token)) {
        $matched = $token;
        break;
      }
    }

    if ('' === $matched) {
      return;
    }

    // wp_parse_url() lives in wp-includes, which has not loaded yet.
    // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
    $path = parse_url((string) $requestUri, PHP_URL_PATH);
    if (!is_string($path) || '' === $path) {
      return;
    }

    $path = '/' . ltrim($path, '/');
    if (false !== strpos($path, '..') || false !== stripos($path, 'crawler-beacon')) {
      return;
    }

    if (strlen($path) > 500) {
      $path = substr($path, 0, 500);
    }

    // wp_mkdir_p() is not available before WordPress loads.
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
      return;
    }

    // Sanitizers such as wp_unslash() are not loaded yet. FILTER_VALIDATE_IP below drops anything that is not an IP.
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
      $ip = '';
    }

    $line = json_encode(
      [
        'token' => $matched,
        'path' => $path,
        'ip' => $ip,
      ],
      JSON_UNESCAPED_SLASHES,
    );

    if (!is_string($line)) {
      return;
    }

    // WP_Filesystem cannot append a line with a lock, and it is not loaded yet.
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
    $handle = @fopen($dir . '/crawler-queue.log', 'ab');
    if (!$handle) {
      return;
    }

    if (flock($handle, LOCK_EX)) {
      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
      fwrite($handle, $line . "\n");
      fflush($handle);
      flock($handle, LOCK_UN);
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
    fclose($handle);
  }
}

if (!function_exists('crownify_cache_crawler_beacon')) {
  /**
   * Alias of rankify_cache_crawler_beacon().
   *
   * Lightify and any drop-in already deployed call the old name. New copies
   * of the snippet can call either.
   */
  function crownify_cache_crawler_beacon($userAgent, $requestUri)
  {
    rankify_cache_crawler_beacon($userAgent, $requestUri);
  }
}
