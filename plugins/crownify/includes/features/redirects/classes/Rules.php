<?php

namespace DaftPlug\Rankify\Features\Redirects;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CRUD for redirect rules, plus the validation that stops a site redirecting
 * itself in circles.
 */
class Rules
{
  const TYPES = ['exact', 'wildcard', 'regex'];

  public static function all($limit = 100, $offset = 0, $search = '')
  {
    global $wpdb;

    $table = Database::redirectsTable();

    if ('' !== $search) {
      $like = '%' . $wpdb->esc_like($search) . '%';

      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table. The rows depend on the search just typed.
      $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE source LIKE %s OR target LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $like, $like, (int) $limit, (int) $offset), ARRAY_A);
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table.
      $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, (int) $limit, (int) $offset), ARRAY_A);
    }

    return $rows ?: [];
  }

  public static function count($search = '')
  {
    global $wpdb;

    $table = Database::redirectsTable();

    if ('' === $search) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table.
      return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table));
    }

    $like = '%' . $wpdb->esc_like($search) . '%';

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table.
    return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE source LIKE %s OR target LIKE %s', $table, $like, $like));
  }

  /**
   * @return int|\WP_Error The rule ID, or the reason it was rejected.
   */
  public static function save(array $data, $id = 0)
  {
    global $wpdb;

    $source = Database::normalize($data['source'] ?? '');
    $target = trim((string) ($data['target'] ?? ''));
    $type = in_array($data['type'] ?? '', self::TYPES, true) ? $data['type'] : 'exact';
    $code = (int) ($data['code'] ?? 301);
    $enabled = !empty($data['enabled']) ? 1 : 0;
    // Off unless the editor opted in. Existing rows migrated as 0, and a save
    // that omits the key must not start redirecting a live page.
    $matchExisting = !empty($data['match_existing']) ? 1 : 0;

    if ('' === $source) {
      return new \WP_Error('rankify_redirect_no_source', __('A redirect needs a source URL.', 'crownify'));
    }

    // 410 and 451 declare a URL gone; they are the only codes with no target.
    $needsTarget = !in_array($code, [410, 451], true);
    if ($needsTarget && '' === $target) {
      return new \WP_Error('rankify_redirect_no_target', __('A redirect needs somewhere to point.', 'crownify'));
    }

    if (!in_array($code, Redirector::CODES, true)) {
      return new \WP_Error('rankify_redirect_bad_code', __('That is not a redirect status code Crownify supports.', 'crownify'));
    }

    if ('regex' === $type && !self::isValidRegex($source)) {
      return new \WP_Error('rankify_redirect_bad_regex', __('That regular expression is not valid.', 'crownify'));
    }

    $loop = self::detectLoop($source, $target, $type, $needsTarget, (int) $id);
    if (is_wp_error($loop)) {
      return $loop;
    }

    $row = [
      'source' => $source,
      'source_hash' => 'exact' === $type ? Database::hash($source) : '',
      'target' => $target,
      'type' => $type,
      'code' => $code,
      'enabled' => $enabled,
      'match_existing' => $matchExisting,
    ];

    $table = Database::redirectsTable();

    if ($id) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table. The row just saved must not be served from a cache.
      $wpdb->update($table, $row, ['id' => (int) $id]);
      $savedId = (int) $id;
    } else {
      $row['created'] = current_time('mysql', true);
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table.
      $wpdb->insert($table, $row);
      $savedId = (int) $wpdb->insert_id;
    }

    do_action('rankify_redirects_changed');

    return $savedId;
  }

  /**
   * Refuse rules that would send a visitor round in circles.
   *
   * Three cases: a rule pointing at itself, a rule whose target is another
   * rule's source (a two-hop loop), and a rule shadowing an existing one. The
   * check is deliberately done at save time — detecting a loop at request time
   * means the visitor has already experienced it.
   */
  protected static function detectLoop($source, $target, $type, $needsTarget, $id)
  {
    if (!$needsTarget) {
      return true;
    }

    $normalizedTarget = Database::normalize($target);

    if ('exact' === $type && $normalizedTarget === $source) {
      return new \WP_Error('rankify_redirect_self', __('That rule points at itself, which would loop forever.', 'crownify'));
    }

    // An external target cannot loop back into this site's rules.
    if (preg_match('#^https?://#i', $target) && false === strpos($target, wp_parse_url(home_url(), PHP_URL_HOST))) {
      return true;
    }

    global $wpdb;
    $table = Database::redirectsTable();

    // Does anything already redirect away from where this one points?
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table. The check has to see the row just written.
    $existing = $wpdb->get_row($wpdb->prepare('SELECT id, source, target FROM %i WHERE source_hash = %s AND enabled = 1 AND id != %d LIMIT 1', $table, Database::hash($normalizedTarget), (int) $id), ARRAY_A);

    if ($existing) {
      return new \WP_Error(
        'rankify_redirect_chain',
        sprintf(
          /* translators: 1: target URL, 2: the URL the existing rule points to. */
          __('This would create a chain: %1$s is already redirected to %2$s. Point this rule at the final destination instead.', 'crownify'),
          $normalizedTarget,
          $existing['target'],
        ),
      );
    }

    // Is there already a rule for this source?
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table.
    $duplicate = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE source_hash = %s AND id != %d LIMIT 1', $table, Database::hash($source), (int) $id));

    if ($duplicate && 'exact' === $type) {
      return new \WP_Error('rankify_redirect_duplicate', __('A rule for that source URL already exists.', 'crownify'));
    }

    return true;
  }

  protected static function isValidRegex($pattern)
  {
    return false !== @preg_match('#' . str_replace('#', '\#', $pattern) . '#', '');
  }

  public static function delete($id)
  {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table.
    $result = $wpdb->delete(Database::redirectsTable(), ['id' => (int) $id]);
    do_action('rankify_redirects_changed');

    return false !== $result;
  }

  /**
   * Repoint every rule that currently targets $from so it targets $to instead.
   *
   * This is what keeps a URL that moves twice from turning into a chain. Rename
   * a post from /a to /b and a rule /a → /b is written; rename it again to /c
   * and, without this, /b → /c would be rejected as a chain and /a would still
   * land on a dead URL. Rewriting the existing target first means every old URL
   * points straight at the current one, which is also what search engines want.
   *
   * @return int Rules updated.
   */
  public static function retarget($from, $to)
  {
    global $wpdb;

    $from = Database::normalize($from);
    $to = Database::normalize($to);

    if ('' === $from || $from === $to) {
      return 0;
    }

    $table = Database::redirectsTable();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table. Rewriting targets has to hit the rows just saved.
    $updated = (int) $wpdb->query($wpdb->prepare('UPDATE %i SET target = %s WHERE target = %s', $table, $to, $from));

    if ($updated) {
      do_action('rankify_redirects_changed');
    }

    return $updated;
  }

  /**
   * Create a redirect straight from a logged 404, and clear the log row —
   * the whole point of the monitor is that fixing a 404 removes it from the
   * list rather than leaving the user to tidy up twice.
   */
  public static function createFromLog($logId, $target, $code = 301)
  {
    $entry = Log::get((int) $logId);
    if (!$entry) {
      return new \WP_Error('rankify_log_missing', __('That 404 entry no longer exists.', 'crownify'));
    }

    $result = self::save(['source' => $entry['url'], 'target' => $target, 'type' => 'exact', 'code' => $code, 'enabled' => 1]);

    if (is_wp_error($result)) {
      return $result;
    }

    Log::delete((int) $logId);

    return $result;
  }

  /**
   * CSV export. Streams nothing — the caller decides what to do with the rows.
   */
  public static function toCsv()
  {
    $rows = [['source', 'target', 'type', 'code', 'enabled', 'match_existing', 'hits']];

    foreach (self::all(10000) as $rule) {
      $rows[] = [$rule['source'], $rule['target'], $rule['type'], $rule['code'], $rule['enabled'], $rule['match_existing'] ?? 0, $rule['hits']];
    }

    // php://temp is an in-memory stream. WP_Filesystem has no equivalent, and fputcsv is what keeps the export stable.
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
    $out = fopen('php://temp', 'r+');
    foreach ($rows as $row) {
      fputcsv($out, $row);
    }
    rewind($out);
    $csv = stream_get_contents($out);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
    fclose($out);

    return $csv;
  }

  /**
   * @return array{imported:int,skipped:array<int,string>}
   */
  public static function fromCsv($csv)
  {
    $lines = preg_split('/\R/', (string) $csv);
    $imported = 0;
    $skipped = [];
    $map = null;

    foreach ($lines as $line) {
      $line = trim($line);
      if ('' === $line) {
        continue;
      }

      $fields = str_getcsv($line);

      // Tolerate a header row rather than importing it as a broken rule.
      // Named columns keep an older file (no match_existing) importing as off.
      if (null === $map && isset($fields[0]) && 'source' === strtolower(trim($fields[0]))) {
        $map = [];
        foreach ($fields as $position => $name) {
          $map[strtolower(trim($name))] = $position;
        }
        continue;
      }

      if (count($fields) < 2) {
        $skipped[] = $line;
        continue;
      }

      $type = self::csvField($fields, $map, 'type', 2);
      $matchExisting = self::csvField($fields, $map, 'match_existing', null);
      if (null === $matchExisting) {
        // Positional files from before this column are six fields ending in
        // hits. Seven fields means the new order, with the flag before hits.
        $matchExisting = null === $map && count($fields) >= 7 ? $fields[5] ?? 0 : 0;
      }

      $result = self::save([
        'source' => self::csvField($fields, $map, 'source', 0),
        'target' => self::csvField($fields, $map, 'target', 1),
        'type' => in_array($type, self::TYPES, true) ? $type : 'exact',
        'code' => (int) (self::csvField($fields, $map, 'code', 3) ?? 301),
        'enabled' => (int) (self::csvField($fields, $map, 'enabled', 4) ?? 1),
        'match_existing' => (int) $matchExisting,
      ]);

      if (is_wp_error($result)) {
        $skipped[] = $fields[0] . ': ' . $result->get_error_message();
        continue;
      }

      $imported++;
    }

    return ['imported' => $imported, 'skipped' => $skipped];
  }

  /**
   * A named column when the file has a header, otherwise a fixed position.
   * Null position means "absent" rather than a default, so the caller can
   * tell a missing match_existing column from an explicit 0.
   */
  protected static function csvField(array $fields, $map, $name, $position)
  {
    if (is_array($map) && isset($map[$name], $fields[$map[$name]])) {
      return $fields[$map[$name]];
    }

    if (null === $position || !isset($fields[$position])) {
      return null;
    }

    return $fields[$position];
  }
}
