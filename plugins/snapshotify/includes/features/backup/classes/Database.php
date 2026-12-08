<?php

namespace DaftPlug\Snapshotify\Features\Backup;

use DaftPlug\Snapshotify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Chunked database dumper.
 *
 * Writes a portable SQL dump (DROP TABLE / CREATE TABLE / INSERT) to an output
 * file. Resumable via a state array of the form:
 *   {
 *     'tables'        => ['wp_posts', ...],   // queue of remaining tables
 *     'current'       => 'wp_posts',          // table currently being dumped
 *     'rows_done'     => 0,                   // rows written so far for current
 *     'schema_done'   => false,               // CREATE statement written?
 *     'key_ready'     => false,               // order key chosen for current?
 *     'key_cols'      => ['id'],              // primary/unique key, or every column
 *     'key_fallback'  => false,               // true when the table has no unique key
 *     'last_key'      => null|array,          // JSON-safe values of the last written row
 *     'tie_skip'      => 0,                   // identical fallback rows already written
 *     'row_counts'    => ['wp_posts' => 12],  // exact rows written per table
 *     'completed'     => false,               // dump fully written
 *   }
 *
 * Batches use keyset pagination (`WHERE key > last ORDER BY key LIMIT n`) so a
 * row inserted or deleted between ticks cannot shift the window, and deep
 * batches stay indexed. Tables with no primary or non-null unique key fall
 * back to a NULL-safe order over every column, with a tie cursor so identical
 * rows are neither skipped nor repeated.
 */
class Database
{
  const ROW_BATCH = 200;

  protected $outputPath;
  protected $exclusions;

  public function __construct($outputPath, array $exclusions = [])
  {
    $this->outputPath = $outputPath;
    $this->exclusions = $exclusions;
  }

  public function initState()
  {
    global $wpdb;
    $prefix = $wpdb->prefix;
    $like = $wpdb->esc_like($prefix) . '%';
    // FULL so we can tell base tables from views — a view must be dumped as
    // CREATE VIEW (no rows), and only after every base table it references
    // exists, or the import breaks.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Backup exporter enumerates site tables by prefix.
    $rows = $wpdb->get_results($wpdb->prepare('SHOW FULL TABLES LIKE %s', $like), ARRAY_N) ?: [];

    $tables = [];
    $views = [];
    foreach ($rows as $row) {
      if (($row[1] ?? '') === 'VIEW') {
        $views[] = $row[0];
      } else {
        $tables[] = $row[0];
      }
    }

    // Don't back up our own state. The snapshotify_backups row for the
    // backup currently being created has size=0 at this point (Builder
    // sets the real size in finalize, which runs AFTER dump_db). If we
    // included it, restoring this archive would reset the row to 0 and
    // wipe other backups' metadata too.
    $tables = array_values(array_diff($tables, self::excludedTables()));
    $tables = array_values(array_filter($tables, function ($table) {
      return !$this->isCustomExcludedTable($table);
    }));
    $views = array_values(array_filter($views, function ($table) {
      return !$this->isCustomExcludedTable($table);
    }));

    $this->writeHeader();

    return [
      // Views go last so their underlying tables are already imported.
      'tables' => array_merge($tables, $views),
      'views' => $views,
      'current' => null,
      'rows_done' => 0,
      'schema_done' => false,
      'key_ready' => false,
      'key_cols' => [],
      'key_fallback' => false,
      'last_key' => null,
      'tie_skip' => 0,
      'row_counts' => [],
      'completed' => empty($tables) && empty($views),
    ];
  }

  /**
   * True when the operator listed this table (with or without the prefix) or
   * a glob that matches it.
   */
  protected function isCustomExcludedTable($table)
  {
    global $wpdb;
    $patterns = Backuper::parseExclusionList($this->exclusions['excludeTables'] ?? []);
    if (!$patterns) {
      return false;
    }
    $suffix = strpos((string) $table, (string) $wpdb->prefix) === 0 ? substr((string) $table, strlen((string) $wpdb->prefix)) : (string) $table;
    foreach ($patterns as $pattern) {
      if ($pattern === $table || $pattern === $suffix) {
        return true;
      }
      if (Scanner::globMatches($pattern, (string) $table) || Scanner::globMatches($pattern, $suffix)) {
        return true;
      }
    }
    return false;
  }

  public static function excludedTables()
  {
    global $wpdb;
    return [$wpdb->prefix . Backuper::TABLE, $wpdb->prefix . Storage::TABLE];
  }

  /**
   * Process a slice of work. Returns updated state. When state['completed'] is
   * true, the dump file is finalized.
   *
   * @param array  $state          Current state.
   * @param float  $deadlineEpoch  Stop processing when microtime(true) >= this.
   * @return array
   */
  public function tick(array $state, $deadlineEpoch)
  {
    if (!empty($state['completed'])) {
      return $state;
    }

    while (microtime(true) < $deadlineEpoch) {
      if (empty($state['current'])) {
        if (empty($state['tables'])) {
          $this->writeFooter();
          $state['completed'] = true;
          return $state;
        }

        $state['current'] = array_shift($state['tables']);
        $state['rows_done'] = 0;
        $state['schema_done'] = false;
        $state['key_ready'] = false;
        $state['key_cols'] = [];
        $state['key_fallback'] = false;
        $state['last_key'] = null;
        $state['tie_skip'] = 0;
      }

      $table = $state['current'];

      // Views: definition only, no rows (their data lives in the base tables).
      if (in_array($table, (array) ($state['views'] ?? []), true)) {
        $this->writeViewSchema($table);
        $this->append("\n");
        $state['current'] = null;
        continue;
      }

      if (empty($state['schema_done'])) {
        $this->writeSchema($table);
        $state['schema_done'] = true;
      }

      if (empty($state['key_ready'])) {
        $order = $this->detectOrderKey($table);
        $state['key_cols'] = $order['cols'];
        $state['key_fallback'] = $order['fallback'];
        $state['key_ready'] = true;
        $state['last_key'] = null;
        $state['tie_skip'] = 0;
      }

      if (empty($state['key_cols'])) {
        $state['row_counts'][$table] = 0;
        $this->append("\n");
        $state['current'] = null;
        continue;
      }

      $rows = $this->fetchKeysetRows($table, $state);

      if (!$rows) {
        $state['row_counts'][$table] = (int) $state['rows_done'];
        $this->append("\n");
        $state['current'] = null;
        continue;
      }

      $this->writeInserts($table, $rows);
      $state['rows_done'] += count($rows);
      $this->advanceCursor($state, $rows);

      if (count($rows) < self::ROW_BATCH) {
        $state['row_counts'][$table] = (int) $state['rows_done'];
        $this->append("\n");
        $state['current'] = null;
      }
    }

    return $state;
  }

  /**
   * Primary key, else the first UNIQUE index whose columns are all NOT NULL.
   * Anything else orders by every column (NULL-safe) so the sequence cannot
   * change between batches.
   *
   * @return array{cols:string[],fallback:bool}
   */
  protected function detectOrderKey($table)
  {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Backup exporter reads index metadata for the table it is dumping.
    $columns = $wpdb->get_results($wpdb->prepare('SHOW COLUMNS FROM %i', $table), ARRAY_A) ?: [];
    $nullable = [];
    $all = [];
    foreach ($columns as $column) {
      $name = (string) ($column['Field'] ?? '');
      if ($name === '') {
        continue;
      }
      $all[] = $name;
      $nullable[$name] = strtoupper((string) ($column['Null'] ?? '')) === 'YES';
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Backup exporter reads index metadata for the table it is dumping.
    $indexes = $wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i', $table), ARRAY_A) ?: [];
    $groups = [];
    foreach ($indexes as $index) {
      $keyName = (string) ($index['Key_name'] ?? '');
      $column = (string) ($index['Column_name'] ?? '');
      if ($keyName === '' || $column === '') {
        continue;
      }
      $seq = (int) ($index['Seq_in_index'] ?? 0);
      $groups[$keyName]['unique'] = (int) ($index['Non_unique'] ?? 1) === 0;
      $groups[$keyName]['cols'][$seq] = $column;
    }

    $usable = function ($keyName) use ($groups, $nullable) {
      if (empty($groups[$keyName]['unique']) || empty($groups[$keyName]['cols'])) {
        return null;
      }
      ksort($groups[$keyName]['cols']);
      $cols = array_values($groups[$keyName]['cols']);
      foreach ($cols as $col) {
        // A nullable unique index can hold many NULLs, so it is not a cursor.
        if (!empty($nullable[$col])) {
          return null;
        }
      }
      return $cols;
    };

    $primary = $usable('PRIMARY');
    if ($primary) {
      return ['cols' => $primary, 'fallback' => false];
    }
    foreach (array_keys($groups) as $keyName) {
      if ($keyName === 'PRIMARY') {
        continue;
      }
      $cols = $usable($keyName);
      if ($cols) {
        return ['cols' => $cols, 'fallback' => false];
      }
    }

    return ['cols' => $all, 'fallback' => true];
  }

  /**
   * Next batch after the cursor. Unique keys seek with a tuple comparison so
   * MySQL can walk the index. The fallback includes rows equal to the cursor
   * and skips the ones already written.
   *
   * @return array<int,array<string,mixed>>
   */
  protected function fetchKeysetRows($table, array $state)
  {
    global $wpdb;

    $cols = (array) $state['key_cols'];
    $fallback = !empty($state['key_fallback']);
    $order = $this->orderSql($cols, $fallback);
    $limit = (int) self::ROW_BATCH;
    $from = $this->quoteIdent($table);
    $last = $state['last_key'] ?? null;

    $wpdb->last_error = '';
    if (!is_array($last)) {
      $sql = "SELECT * FROM {$from} ORDER BY {$order} LIMIT {$limit}";
      $args = [];
    } elseif (!$fallback) {
      $where = $this->tupleGreaterSql($cols, $last);
      $sql = "SELECT * FROM {$from} WHERE {$where['sql']} ORDER BY {$order} LIMIT {$limit}";
      $args = $where['args'];
    } else {
      $where = $this->fallbackAfterSql($cols, $last);
      $offset = max(0, (int) ($state['tie_skip'] ?? 0));
      $sql = "SELECT * FROM {$from} WHERE {$where['sql']} ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}";
      $args = $where['args'];
    }

    if ($args) {
      // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are built with the cursor; identifiers are backtick-quoted.
      $sql = $wpdb->prepare($sql, $args);
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Backup exporter reads arbitrary site tables in keyset batches.
    $rows = $wpdb->get_results($sql, ARRAY_A);

    if (!is_array($rows) || $wpdb->last_error) {
      throw new \RuntimeException(esc_html('Database export failed for ' . $table . ': ' . $wpdb->last_error));
    }

    return $rows;
  }

  /**
   * Move the cursor to the last row of this batch.
   *
   * @param array<int,array<string,mixed>> $rows
   */
  protected function advanceCursor(array &$state, array $rows)
  {
    $cols = (array) $state['key_cols'];
    $previous = is_array($state['last_key'] ?? null) ? $state['last_key'] : null;
    $lastRow = $rows[count($rows) - 1];
    $encoded = $this->encodeKey($cols, $lastRow);
    $state['last_key'] = $encoded;

    if (empty($state['key_fallback'])) {
      $state['tie_skip'] = 0;
      return;
    }

    $continuing = $previous !== null && $this->rowMatchesKey($rows[0], $cols, $previous);
    if ($continuing && $this->rowMatchesKey($lastRow, $cols, $previous)) {
      $state['last_key'] = $previous;
      $state['tie_skip'] = (int) ($state['tie_skip'] ?? 0) + count($rows);
      return;
    }

    $tie = 0;
    for ($i = count($rows) - 1; $i >= 0; $i--) {
      if (!$this->rowsEqualOn($rows[$i], $lastRow, $cols)) {
        break;
      }
      $tie++;
    }
    $state['tie_skip'] = $tie;
  }

  protected function orderSql(array $cols, $fallback)
  {
    $parts = [];
    foreach ($cols as $col) {
      $quoted = $this->quoteIdent($col);
      if ($fallback) {
        // NULLS LAST, matching fallbackAfterSql().
        $parts[] = $quoted . ' IS NULL';
      }
      $parts[] = $quoted;
    }
    return implode(', ', $parts);
  }

  /**
   * (k1, k2) > (v1, v2) for a non-null unique key.
   *
   * @param array<string,mixed> $last Encoded cursor.
   * @return array{sql:string,args:array<int,string>}
   */
  protected function tupleGreaterSql(array $cols, array $last)
  {
    $quoted = [];
    $args = [];
    foreach ($cols as $i => $col) {
      $quoted[] = $this->quoteIdent($col);
      $args[] = (string) $this->decodeKeyValue($last[$i] ?? null);
    }
    $placeholders = implode(', ', array_fill(0, count($cols), '%s'));
    return [
      'sql' => '(' . implode(', ', $quoted) . ') > (' . $placeholders . ')',
      'args' => $args,
    ];
  }

  /**
   * Rows strictly after the cursor in NULLS-LAST column order, plus rows equal
   * to the cursor (the caller skips those with OFFSET / tie_skip).
   *
   * @param array<int,mixed> $last Encoded cursor, parallel to $cols.
   * @return array{sql:string,args:array<int,mixed>}
   */
  protected function fallbackAfterSql(array $cols, array $last)
  {
    $decoded = [];
    foreach ($cols as $i => $col) {
      $decoded[$col] = $this->decodeKeyValue($last[$i] ?? null);
    }

    $or = [];
    $args = [];
    $count = count($cols);
    for ($i = 0; $i < $count; $i++) {
      $value = $decoded[$cols[$i]];
      // NULL sorts last, so a NULL cursor value is not less than anything on this column.
      if ($value === null) {
        continue;
      }
      $ands = [];
      for ($j = 0; $j < $i; $j++) {
        $piece = $this->nullSafeEqual($cols[$j], $decoded[$cols[$j]]);
        $ands[] = $piece['sql'];
        $args = array_merge($args, $piece['args']);
      }
      $quoted = $this->quoteIdent($cols[$i]);
      $ands[] = '(%s IS NOT NULL AND (' . $quoted . ' > %s OR ' . $quoted . ' IS NULL))';
      $args[] = (string) $value;
      $args[] = (string) $value;
      $or[] = '(' . implode(' AND ', $ands) . ')';
    }

    $eq = [];
    foreach ($cols as $col) {
      $piece = $this->nullSafeEqual($col, $decoded[$col]);
      $eq[] = $piece['sql'];
      $args = array_merge($args, $piece['args']);
    }
    $or[] = '(' . implode(' AND ', $eq) . ')';

    return ['sql' => '(' . implode(' OR ', $or) . ')', 'args' => $args];
  }

  /**
   * @return array{sql:string,args:array<int,string>}
   */
  protected function nullSafeEqual($col, $value)
  {
    $quoted = $this->quoteIdent($col);
    if ($value === null) {
      return ['sql' => $quoted . ' IS NULL', 'args' => []];
    }
    return ['sql' => $quoted . ' <=> %s', 'args' => [(string) $value]];
  }

  protected function quoteIdent($name)
  {
    return '`' . str_replace('`', '``', (string) $name) . '`';
  }

  /**
   * @param array<string,mixed> $row
   * @return array<int,mixed>
   */
  protected function encodeKey(array $cols, array $row)
  {
    $encoded = [];
    foreach ($cols as $col) {
      $encoded[] = $this->encodeKeyValue($row[$col] ?? null);
    }
    return $encoded;
  }

  protected function encodeKeyValue($value)
  {
    if ($value === null) {
      return null;
    }
    $value = (string) $value;
    if (preg_match('//u', $value)) {
      return $value;
    }
    return ['b64' => base64_encode($value)];
  }

  protected function decodeKeyValue($stored)
  {
    if (is_array($stored) && isset($stored['b64'])) {
      $decoded = base64_decode((string) $stored['b64'], true);
      return $decoded === false ? '' : $decoded;
    }
    return $stored;
  }

  /**
   * @param array<string,mixed> $row
   * @param array<int,mixed>    $encoded
   */
  protected function rowMatchesKey(array $row, array $cols, array $encoded)
  {
    foreach ($cols as $i => $col) {
      $current = $row[$col] ?? null;
      $expected = $this->decodeKeyValue($encoded[$i] ?? null);
      if ($current === null || $expected === null) {
        if ($current !== $expected) {
          return false;
        }
        continue;
      }
      if ((string) $current !== (string) $expected) {
        return false;
      }
    }
    return true;
  }

  /**
   * @param array<string,mixed> $left
   * @param array<string,mixed> $right
   */
  protected function rowsEqualOn(array $left, array $right, array $cols)
  {
    foreach ($cols as $col) {
      $a = $left[$col] ?? null;
      $b = $right[$col] ?? null;
      if ($a === null || $b === null) {
        if ($a !== $b) {
          return false;
        }
        continue;
      }
      if ((string) $a !== (string) $b) {
        return false;
      }
    }
    return true;
  }

  protected function writeHeader()
  {
    if (!Utils::ensureDir(dirname($this->outputPath))) {
      throw new \RuntimeException(esc_html('Cannot create SQL dump directory: ' . dirname($this->outputPath)));
    }
    $home = home_url();
    $now = gmdate('Y-m-d H:i:s');
    $header = "-- Snapshotify SQL dump\n-- Site: {$home}\n-- Generated: {$now} UTC\n\nSET FOREIGN_KEY_CHECKS = 0;\nSET NAMES utf8mb4;\n\n";
    Storage::writeGuarded($this->outputPath, $header);
  }

  protected function writeFooter()
  {
    $this->append("\nSET FOREIGN_KEY_CHECKS = 1;\n");
  }

  protected function writeSchema($table)
  {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Backup exporter must read source table DDL.
    $row = $wpdb->get_row($wpdb->prepare('SHOW CREATE TABLE %i', $table), ARRAY_N);
    if (!$row || empty($row[1])) {
      return;
    }

    $this->append("\n--\n-- Table: {$table}\n--\nDROP TABLE IF EXISTS `{$table}`;\n{$row[1]};\n\n");
  }

  protected function writeViewSchema($view)
  {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Backup exporter must read source view DDL.
    $row = $wpdb->get_row($wpdb->prepare('SHOW CREATE TABLE %i', $view), ARRAY_N);
    if (!$row || empty($row[1])) {
      return;
    }

    // Strip the DEFINER clause: the definer user usually doesn't exist on the
    // restore target, and CREATE VIEW would fail with "unknown user".
    $create = preg_replace('/DEFINER=`[^`]*`@`[^`]*`\s*/', '', $row[1]);

    $this->append("\n--\n-- View: {$view}\n--\nDROP VIEW IF EXISTS `{$view}`;\n{$create};\n");
  }

  protected function writeInserts($table, array $rows)
  {
    global $wpdb;

    $columns = array_keys($rows[0]);
    $columnList = '`' . implode('`,`', $columns) . '`';

    $valuesList = [];
    foreach ($rows as $row) {
      $values = [];
      foreach ($columns as $col) {
        $val = $row[$col];
        if ($val === null) {
          $values[] = 'NULL';
        } elseif ($this->isSafeNumericLiteral($val)) {
          // Emit as a bare numeric literal only for plain integers/decimals.
          // Anything else — leading zeros ("007"), exponents ("1e3"), hex
          // ("0x1A"), whitespace, signs — stays quoted so MySQL stores the
          // exact original string instead of silently casting it.
          $values[] = (string) $val;
        } else {
          // esc_sql() runs the value through wpdb's placeholder escaping, which
          // swaps every literal "%" for a random {hash} token. That token is
          // normally stripped again by prepare()/query() *within the same
          // process*. Here we're writing to a dump file, and the token is
          // non-deterministic across processes (hash_hmac over uniqid()), so it
          // could never be stripped on import — it would permanently corrupt any
          // value containing "%": permalink_structure (%category%/%postname%),
          // URL-encoded paths (%20), etc. Strip it back to a literal "%" now,
          // while we still hold the matching token, so the dump carries real %.
          $values[] = "'" . $wpdb->remove_placeholder_escape(esc_sql((string) $val)) . "'";
        }
      }
      $valuesList[] = '(' . implode(',', $values) . ')';
    }

    $sql = "INSERT INTO `{$table}` ({$columnList}) VALUES\n" . implode(",\n", $valuesList) . ";\n";
    $this->append($sql);
  }

  /**
   * True only for values that are safe to emit as a bare SQL numeric literal,
   * i.e. a plain integer or fixed-point decimal with no leading zeros (other
   * than a lone "0"), no sign-less ambiguity, no exponent, no hex. Everything
   * else must be quoted so the dump round-trips the exact original string.
   */
  protected function isSafeNumericLiteral($val)
  {
    if (is_int($val) || is_float($val)) {
      return is_finite($val + 0);
    }
    if (!is_string($val)) {
      return false;
    }
    return preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/', $val) === 1;
  }

  protected function append($content)
  {
    Utils::appendContent($this->outputPath, $content);
  }
}
