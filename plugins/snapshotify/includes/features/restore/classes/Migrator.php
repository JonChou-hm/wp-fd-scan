<?php

namespace DaftPlug\Snapshotify\Features\Restore;

use DaftPlug\Snapshotify\Features\Backup\Backuper;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Cross-site migration helper.
 *
 * After the SQL dump is imported, this walks every row of every table and
 * replaces source-site values (URL, abspath, content dir) with the target's
 * equivalents.
 *
 * The tricky part is PHP serialization: the format encodes string lengths
 * (`s:11:"hello world"`), so a naive str_replace inside a longer/shorter
 * substring corrupts everything that uses that option. We deserialize,
 * recursively walk arrays/objects, then reserialize with correct lengths.
 *
 * State shape:
 *   {
 *     'pairs'      => [[from, to], ...],
 *     'tables'     => [tableName, ...],   // remaining queue
 *     'current'    => tableName | null,
 *     'columns'    => [colName, ...],     // text-like columns of current
 *     'pk'         => colName | null,     // primary-key col for UPDATE WHERE
 *     'offset'     => int,                // batched scan offset within current
 *     'rows_total' => int,                // for progress %
 *     'rows_done'  => int,
 *     'changes'    => int,                // rows actually updated
 *     'completed'  => bool,
 *   }
 */
class Migrator
{
  const ROW_BATCH = 200;

  protected $pairs;

  /**
   * @param array $pairs Map of source => target strings, longest keys first
   *                     (so https://old.com gets matched before old.com).
   */
  public function __construct(array $pairs)
  {
    // Sort by source length DESC so we never replace a substring of a longer
    // pair first (https://old.com → https://new.com must beat old.com → new.com).
    uksort($pairs, function ($a, $b) {
      return strlen($b) - strlen($a);
    });
    $this->pairs = $pairs;
  }

  public function pairs()
  {
    return $this->pairs;
  }

  public function initState()
  {
    global $wpdb;
    $like = $wpdb->esc_like($wpdb->prefix) . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration enumerates imported target tables by prefix.
    $tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like)) ?: [];

    // Don't migrate our own table — its rows reference local file paths and
    // are about backups themselves, not site content.
    $tables = array_values(array_diff($tables, [$wpdb->prefix . Backuper::TABLE]));

    return [
      'pairs' => $this->pairs,
      'tables' => $tables,
      'current' => null,
      'columns' => [],
      'pk' => null,
      'offset' => 0,
      'rows_total' => 0,
      'rows_done' => 0,
      'changes' => 0,
      'completed' => empty($tables),
    ];
  }

  public function tick(array $state, $deadlineEpoch)
  {
    if (!empty($state['completed'])) {
      return $state;
    }

    global $wpdb;

    while (microtime(true) < $deadlineEpoch) {
      // Pop next table if needed.
      if (empty($state['current'])) {
        if (empty($state['tables'])) {
          $state['completed'] = true;
          return $state;
        }
        $state['current'] = array_shift($state['tables']);
        $state['columns'] = $this->describeColumns($state['current']);
        $state['pk'] = $this->primaryKey($state['current']);
        $state['offset'] = 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration scans imported custom/user tables directly.
        $state['rows_total'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $state['current']));
        // Tables without a usable primary key get skipped — we have no
        // safe WHERE clause for the UPDATE. Vanilla WP core tables all
        // have one; this only bites obscure custom tables.
        if (!$state['pk'] || empty($state['columns'])) {
          $state['current'] = null;
          continue;
        }
      }

      // Process one batch of rows.
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration scans imported custom/user tables directly.
      $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i LIMIT %d OFFSET %d', $state['current'], self::ROW_BATCH, $state['offset']), ARRAY_A);

      if (!$rows) {
        // Done with this table.
        $state['current'] = null;
        continue;
      }

      foreach ($rows as $row) {
        $changes = [];
        foreach ($state['columns'] as $col) {
          $original = $row[$col] ?? null;
          if ($original === null) {
            continue;
          }
          $replaced = $this->recursiveReplace($original);
          if ($replaced !== $original) {
            $changes[$col] = $replaced;
          }
        }
        if ($changes) {
          // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration writes adjusted values back to imported user tables.
          $wpdb->update($state['current'], $changes, [$state['pk'] => $row[$state['pk']]]);
          $state['changes']++;
        }
      }

      $state['offset'] += count($rows);
      $state['rows_done'] += count($rows);

      if (count($rows) < self::ROW_BATCH) {
        $state['current'] = null;
      }
    }

    return $state;
  }

  /**
   * Serialization-aware replacer.
   *
   * DB column values are always strings. For plain strings we strtr; for
   * serialized PHP we rewrite the serialized string *in place* via a
   * byte-accurate parser (see replaceSerialized) rather than unserializing.
   *
   * We deliberately do NOT unserialize → walk → reserialize. Doing so forces a
   * choice between two broken options:
   *   - unserialize with allowed_classes=false turns every object into a
   *     __PHP_Incomplete_Class. Iterating its props with get_object_vars()
   *     exposes the NUL-mangled names of private/protected properties
   *     (\0Class\0prop, \0*\0prop), and writing them back via $obj->$name
   *     fatals with "Cannot access property starting with \0". Even if it
   *     didn't, reserializing an incomplete class writes back garbage.
   *   - unserialize with classes allowed risks PHP object injection on
   *     attacker-influenced backup data and fatals when a class is absent.
   * Parsing the serialized string sidesteps both: object structure (including
   * private/protected property names) is preserved verbatim and nothing is
   * ever instantiated.
   */
  protected function recursiveReplace($value)
  {
    if (!is_string($value)) {
      return $value;
    }

    // is_serialized() also flags 'b:0;' (serialized false), which the parser
    // handles too. If the parse fails (truncated/exotic data) we leave the
    // value untouched rather than risk a length-corrupting blind strtr.
    if (is_serialized($value)) {
      $rewritten = $this->replaceSerialized($value);
      return $rewritten === null ? $value : $rewritten;
    }

    return strtr($value, $this->pairs);
  }

  /**
   * Rewrite a serialized string, applying the replacement pairs to every
   * string payload and recomputing the byte-length prefixes so the result
   * stays valid. Returns null if the input can't be fully parsed as serialized
   * data (so the caller can leave it untouched).
   */
  protected function replaceSerialized($value)
  {
    $pos = 0;
    $out = $this->parseNode($value, $pos);
    if ($out === null) {
      return null;
    }
    // The whole string must be consumed (trailing whitespace tolerated);
    // anything left over means our parse diverged from the real structure.
    if (rtrim(substr($value, $pos)) !== '') {
      return null;
    }
    return $out;
  }

  /**
   * Parse a single serialized node starting at $pos, advancing $pos past it.
   * Returns the (possibly rewritten) serialized text for that node, or null on
   * a malformed token.
   */
  protected function parseNode($s, &$pos)
  {
    $type = $s[$pos] ?? '';
    switch ($type) {
      case 'N': // null: "N;"
        if (substr($s, $pos, 2) !== 'N;') {
          return null;
        }
        $pos += 2;
        return 'N;';

      case 'b': // bool: "b:0;" / "b:1;"
        if (!preg_match('/\Gb:[01];/', $s, $m, 0, $pos)) {
          return null;
        }
        $pos += strlen($m[0]);
        return $m[0];

      case 'i': // int: "i:-123;"
        if (!preg_match('/\Gi:-?\d+;/', $s, $m, 0, $pos)) {
          return null;
        }
        $pos += strlen($m[0]);
        return $m[0];

      case 'd': // double: "d:1.5;", "d:INF;", "d:NAN;", "d:1.0E+15;"
        if (!preg_match('/\Gd:[^;]*;/', $s, $m, 0, $pos)) {
          return null;
        }
        $pos += strlen($m[0]);
        return $m[0];

      case 's': // string: s:LEN:"....";
        return $this->parseString($s, $pos);

      case 'a': // array: a:COUNT:{ key value ... }
        return $this->parseArray($s, $pos);

      case 'O': // object: O:LEN:"Class":COUNT:{ propName value ... }
        return $this->parseObject($s, $pos);

      case 'C': // custom (Serializable): C:LEN:"Class":DATALEN:{raw}
        return $this->parseCustom($s, $pos);

      default:
        return null;
    }
  }

  /**
   * s:LEN:"<payload>"; — payload is exactly LEN bytes (may itself contain
   * quotes/semicolons/braces, which is why we slice by length, not regex).
   * The payload is the only place replacements are applied.
   */
  protected function parseString($s, &$pos)
  {
    if (!preg_match('/\Gs:(\d+):"/', $s, $m, 0, $pos)) {
      return null;
    }
    $len = (int) $m[1];
    $start = $pos + strlen($m[0]);
    $payload = substr($s, $start, $len);
    if (strlen($payload) !== $len) {
      return null; // truncated
    }
    if (substr($s, $start + $len, 2) !== '";') {
      return null; // missing terminator → not really this length
    }
    $pos = $start + $len + 2;
    $replaced = strtr($payload, $this->pairs);
    return 's:' . strlen($replaced) . ':"' . $replaced . '";';
  }

  /**
   * a:COUNT:{ key value key value ... } — keys and values are each nodes.
   */
  protected function parseArray($s, &$pos)
  {
    if (!preg_match('/\Ga:(\d+):\{/', $s, $m, 0, $pos)) {
      return null;
    }
    $count = (int) $m[1];
    $pos += strlen($m[0]);
    $out = 'a:' . $count . ':{';
    for ($i = 0; $i < $count; $i++) {
      $key = $this->parseNode($s, $pos);
      if ($key === null) {
        return null;
      }
      $val = $this->parseNode($s, $pos);
      if ($val === null) {
        return null;
      }
      $out .= $key . $val;
    }
    if (($s[$pos] ?? '') !== '}') {
      return null;
    }
    $pos++;
    return $out . '}';
  }

  /**
   * O:LEN:"Class":COUNT:{ propName value ... } — the class name is preserved
   * verbatim; property-name nodes flow through parseNode (their NUL-mangled
   * private/protected forms never match URL/path pairs, so they pass through
   * unchanged while their length prefixes are recomputed harmlessly).
   */
  protected function parseObject($s, &$pos)
  {
    if (!preg_match('/\GO:(\d+):"/', $s, $m, 0, $pos)) {
      return null;
    }
    $nameLen = (int) $m[1];
    $start = $pos + strlen($m[0]);
    $className = substr($s, $start, $nameLen);
    if (strlen($className) !== $nameLen) {
      return null;
    }
    if (substr($s, $start + $nameLen, 2) !== '":') {
      return null;
    }
    $rest = $start + $nameLen + 2;
    if (!preg_match('/\G(\d+):\{/', $s, $m2, 0, $rest)) {
      return null;
    }
    $count = (int) $m2[1];
    $pos = $rest + strlen($m2[0]);
    $out = 'O:' . $nameLen . ':"' . $className . '":' . $count . ':{';
    for ($i = 0; $i < $count; $i++) {
      $key = $this->parseNode($s, $pos);
      if ($key === null) {
        return null;
      }
      $val = $this->parseNode($s, $pos);
      if ($val === null) {
        return null;
      }
      $out .= $key . $val;
    }
    if (($s[$pos] ?? '') !== '}') {
      return null;
    }
    $pos++;
    return $out . '}';
  }

  /**
   * C:LEN:"Class":DATALEN:{<raw>} — Serializable objects whose payload is an
   * opaque blob we can't safely introspect. Emit it verbatim (no replacement)
   * so we never corrupt its byte length.
   */
  protected function parseCustom($s, &$pos)
  {
    if (!preg_match('/\GC:(\d+):"/', $s, $m, 0, $pos)) {
      return null;
    }
    $nameLen = (int) $m[1];
    $start = $pos + strlen($m[0]);
    $className = substr($s, $start, $nameLen);
    if (strlen($className) !== $nameLen) {
      return null;
    }
    if (substr($s, $start + $nameLen, 2) !== '":') {
      return null;
    }
    $rest = $start + $nameLen + 2;
    if (!preg_match('/\G(\d+):\{/', $s, $m2, 0, $rest)) {
      return null;
    }
    $dataLen = (int) $m2[1];
    $dataStart = $rest + strlen($m2[0]);
    $data = substr($s, $dataStart, $dataLen);
    if (strlen($data) !== $dataLen) {
      return null;
    }
    if (($s[$dataStart + $dataLen] ?? '') !== '}') {
      return null;
    }
    $pos = $dataStart + $dataLen + 1;
    return 'C:' . $nameLen . ':"' . $className . '":' . $dataLen . ':{' . $data . '}';
  }

  /**
   * Names of text-like columns we should scan. We skip numeric/date columns
   * because they can't contain URL/path strings.
   */
  protected function describeColumns($table)
  {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration needs table metadata to find text-like columns.
    $cols = $wpdb->get_results($wpdb->prepare('SHOW COLUMNS FROM %i', $table));
    $names = [];
    foreach ($cols ?: [] as $c) {
      $type = strtolower($c->Type ?? '');
      if (strpos($type, 'char') !== false || strpos($type, 'text') !== false || strpos($type, 'blob') !== false || strpos($type, 'json') !== false || strpos($type, 'enum') !== false) {
        $names[] = $c->Field;
      }
    }
    return $names;
  }

  protected function primaryKey($table)
  {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration needs the primary key for row-specific updates.
    $row = $wpdb->get_row($wpdb->prepare("SHOW KEYS FROM %i WHERE Key_name = 'PRIMARY'", $table));
    return $row->Column_name ?? null;
  }
}
