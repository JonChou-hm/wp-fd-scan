<?php

namespace DaftPlug\Rankify\Features\Redirects;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Matches an incoming request against the redirect table and acts on it.
 *
 * The performance constraint drives the whole design: the common case is a
 * request that would otherwise 404, and a site with thousands of rules must
 * not pay for them on every hit. Rules that opt in to redirecting a URL that
 * still exists are the exception, and they are the only ones consulted on a
 * request that found a page.
 *
 * So matching is two-tier. An **exact** match is one indexed lookup on a hash,
 * regardless of how many rules exist. **Wildcard and regex** rules are the only
 * ones that have to be walked, and they are loaded from a cached list that is
 * usually empty — most sites never write one.
 */
class Redirector
{
  const PATTERN_CACHE_KEY = 'rankify_redirect_patterns';

  const EXISTING_COUNT_KEY = 'rankify_redirect_existing_count';

  const CODES = [301, 302, 307, 308, 410, 451];

  /**
   * Set once a rule has handled this request.
   *
   * A 410 rule sets a 404 query flag (there is no other way to make WordPress
   * render an error page), which would otherwise make the 404 monitor log it
   * as an unresolved broken link. It is the opposite: someone deliberately
   * declared that URL gone, and it must not keep reappearing in the list of
   * things to fix.
   */
  protected static $handled = false;

  public static function handledRequest()
  {
    return self::$handled;
  }

  public function __construct()
  {
    // Priority 1, still on template_redirect: the main query has decided
    // whether the URL exists, and redirect_canonical has not run yet (it is
    // priority 10). Only rules that opted in are considered here, so a normal
    // rule still cannot hide a page someone later published at that URL.
    add_action('template_redirect', [$this, 'maybeRedirectExisting'], 1);

    // 404s. Early enough to beat the 404 monitor at priority 20. Every enabled
    // rule is eligible, including the ones that also match an existing page —
    // a missing URL should still redirect.
    add_action('template_redirect', [$this, 'maybeRedirect'], 5);

    add_action('rankify_redirects_changed', [$this, 'flushPatternCache']);
  }

  public function maybeRedirectExisting()
  {
    if (!$this->requestIsRedirectable() || is_404() || !$this->hasExistingMatchers()) {
      return;
    }

    $this->attempt(true);
  }

  public function maybeRedirect()
  {
    if (!$this->requestIsRedirectable() || !is_404()) {
      return;
    }

    $this->attempt(false);
  }

  /**
   * Shared guards. Admin, cron and the editor preview are never redirected.
   */
  protected function requestIsRedirectable()
  {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST) || (defined('WP_CLI') && WP_CLI)) {
      return false;
    }

    if (is_preview() || is_customize_preview()) {
      return false;
    }

    return 'on' === \DaftPlug\Rankify\Helpers\Utils::getSetting('redirects');
  }

  /**
   * @param bool $existingOnly When true, ignore rules that did not opt in to
   *                           matching a URL that already resolves.
   */
  protected function attempt($existingOnly)
  {
    $path = Database::normalize($this->requestPath());
    if ('' === $path) {
      return;
    }

    $rule = $this->findExact($path, $existingOnly);
    if (!$rule) {
      $rule = $this->findPattern($path, $existingOnly);
    }

    if (!$rule) {
      return;
    }

    $this->recordHit((int) $rule['id']);
    $this->send($rule);
  }

  /**
   * One cached count. Sites that never opt a rule in — the default — pay a
   * transient read on a real page, not a redirect lookup.
   */
  protected function hasExistingMatchers()
  {
    $count = get_transient(self::EXISTING_COUNT_KEY);

    if (false === $count) {
      global $wpdb;
      $table = Database::redirectsTable();

      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table. The result is stored in a transient by the caller.
      $count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE match_existing = 1 AND enabled = 1', $table));
      set_transient(self::EXISTING_COUNT_KEY, $count, DAY_IN_SECONDS);
    }

    return (int) $count > 0;
  }

  protected function requestPath()
  {
    return isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
  }

  /**
   * One indexed lookup. This is the case that has to stay cheap.
   */
  protected function findExact($path, $existingOnly)
  {
    global $wpdb;

    $table = Database::redirectsTable();
    $hash = Database::hash($path);

    if ($existingOnly) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table. One indexed lookup per 404.
      $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE source_hash = %s AND type = 'exact' AND enabled = 1 AND match_existing = 1 LIMIT 1", $table, $hash), ARRAY_A);
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table. One indexed lookup per 404.
      $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE source_hash = %s AND type = 'exact' AND enabled = 1 LIMIT 1", $table, $hash), ARRAY_A);
    }

    return $row ?: null;
  }

  /**
   * Wildcard and regex rules, from a cached list.
   *
   * Cached because the common case is that there are none — a site with no
   * pattern rules should pay one cache read, not a query, on every 404.
   */
  protected function findPattern($path, $existingOnly)
  {
    $patterns = get_transient(self::PATTERN_CACHE_KEY);

    if (false === $patterns) {
      global $wpdb;
      $table = Database::redirectsTable();

      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table. The caller stores the list in a transient.
      $patterns = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE type IN ('wildcard','regex') AND enabled = 1 ORDER BY id ASC", $table), ARRAY_A);
      $patterns = is_array($patterns) ? $patterns : [];

      set_transient(self::PATTERN_CACHE_KEY, $patterns, DAY_IN_SECONDS);
    }

    foreach ($patterns as $rule) {
      // A cached row from before the column existed has no key, which is the
      // same as off: do not let it redirect a live URL.
      if ($existingOnly && empty($rule['match_existing'])) {
        continue;
      }

      $target = $this->matchPattern($rule, $path);
      if (null !== $target) {
        $rule['target'] = $target;

        return $rule;
      }
    }

    return null;
  }

  /**
   * @return string|null The resolved target, or null when the rule does not match.
   */
  protected function matchPattern(array $rule, $path)
  {
    $source = Database::normalize($rule['source']);

    if ('wildcard' === $rule['type']) {
      // A wildcard rule is a regex with exactly one metacharacter, so it is
      // compiled rather than interpreted — and quoting everything else means a
      // literal "." or "?" in a URL cannot behave as a pattern.
      $pattern = '#^' . str_replace('\*', '(.*)', preg_quote($source, '#')) . '$#i';
    } else {
      // A user-supplied regex is delimited here rather than trusted as written,
      // so a stray delimiter cannot change the modifiers or inject code via /e.
      $pattern = '#' . str_replace('#', '\#', $source) . '#i';
    }

    // A malformed pattern must not take the site down with a PHP warning on
    // every request, so failure is treated as "no match".
    $matched = @preg_match($pattern, $path, $matches);
    if (1 !== $matched) {
      return null;
    }

    $target = $rule['target'];

    // $1, $2 … from the pattern, so /blog/* can map to /articles/$1.
    foreach ($matches as $index => $value) {
      $target = str_replace('$' . $index, $value, $target);
    }

    return $target;
  }

  protected function recordHit($id)
  {
    global $wpdb;

    $table = Database::redirectsTable();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table. Hit counter, must not be cached.
    $wpdb->query($wpdb->prepare('UPDATE %i SET hits = hits + 1, last_accessed = %s WHERE id = %d', $table, current_time('mysql', true), (int) $id));
  }

  protected function send(array $rule)
  {
    $code = (int) $rule['code'];

    // 410 Gone and 451 say "this is not coming back" and have no destination —
    // sending a Location header with them is meaningless.
    if (in_array($code, [410, 451], true)) {
      status_header($code);
      nocache_headers();

      global $wp_query;
      $wp_query->set_404();

      self::$handled = true;

      return;
    }

    $target = trim((string) $rule['target']);
    if ('' === $target) {
      return;
    }

    // Relative targets resolve against the site; absolute ones are left alone
    // so a redirect to another domain still works.
    if (!preg_match('#^https?://#i', $target)) {
      $target = home_url('/' . ltrim($target, '/'));
    }

    if (!in_array($code, self::CODES, true)) {
      $code = 301;
    }

    nocache_headers();
    // wp_redirect rather than wp_safe_redirect: redirecting to an external
    // domain is a legitimate and common use for this feature, and the target
    // was entered by an administrator.
    wp_redirect($target, $code, 'Crownify');
    exit();
  }

  public function flushPatternCache()
  {
    delete_transient(self::PATTERN_CACHE_KEY);
    delete_transient(self::EXISTING_COUNT_KEY);
  }
}
