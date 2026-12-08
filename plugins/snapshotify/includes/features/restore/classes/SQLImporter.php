<?php

namespace DaftPlug\Snapshotify\Features\Restore;

use DaftPlug\Snapshotify\Features\Backup\Backuper;
use DaftPlug\Snapshotify\Features\Backup\Storage;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Chunked SQL dump importer.
 *
 * Reads a SQL dump line-by-line, accumulates statements until a terminating
 * unquoted semicolon, and executes them via $wpdb->query. Resumable via state
 * carrying the file byte offset so subsequent ticks pick back up after a
 * timeout / loopback.
 *
 * State shape:
 *   {
 *     'phase'      => 'drop' | 'execute',
 *     'drop_queue' => [tableName, ...]   // remaining tables to drop
 *     'offset'     => int,               // byte offset into sql file
 *     'total_size' => int,               // file size for progress %
 *     'statements' => int,               // executed counter
 *     'completed'  => bool,
 *   }
 */
class SQLImporter
{
  protected $sqlPath;
  protected $tablePrefix;
  protected $sourcePrefix;

  /**
   * @param string      $sqlPath       Path to the dump.
   * @param string      $tablePrefix   The TARGET site's prefix (e.g. xyz_).
   * @param string|null $sourcePrefix  The prefix the dump was made with.
   *                                   When different from $tablePrefix, all
   *                                   backtick-quoted table names in each
   *                                   statement get rewritten before
   *                                   execution, so the imported tables
   *                                   land where wp-config.php expects them.
   */
  public function __construct($sqlPath, $tablePrefix, $sourcePrefix = null)
  {
    $this->sqlPath = $sqlPath;
    $this->tablePrefix = $tablePrefix;
    $this->sourcePrefix = $sourcePrefix !== null && $sourcePrefix !== '' ? $sourcePrefix : $tablePrefix;
  }

  public function initState()
  {
    global $wpdb;

    if (!file_exists($this->sqlPath)) {
      throw new \RuntimeException('SQL dump not found in archive');
    }

    // Drop only tables already using the import prefix. The caller passes a
    // temporary prefix here, so a failed import never touches the live site.
    $like = $wpdb->esc_like($this->tablePrefix) . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore enumerates target tables by prefix before dropping/importing.
    $tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like)) ?: [];

    // Symmetric to Database::excludedTables — never drop our own state.
    // The dump doesn't contain it either (we excluded it during backup),
    // so dropping here would leave the user with no plugin metadata at all.
    $tables = array_values(array_diff($tables, [$this->tablePrefix . Backuper::TABLE, $this->tablePrefix . Storage::TABLE]));

    return [
      'phase' => 'drop',
      'drop_queue' => $tables,
      'offset' => 0,
      'total_size' => (int) filesize($this->sqlPath),
      'statements' => 0,
      'completed' => false,
    ];
  }

  public function tick(array $state, $deadlineEpoch)
  {
    if (!empty($state['completed'])) {
      return $state;
    }

    global $wpdb;

    // Each tick runs on a fresh DB connection (separate HTTP request), and
    // SET FOREIGN_KEY_CHECKS is session-scoped — so it has to be re-applied at
    // the top of *every* tick, not just the drop phase. Otherwise the import
    // phase runs with FK checks back ON and fails on any table whose rows
    // reference a table imported later in the dump (WooCommerce, custom tables).
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore disables FK/unique checks for the duration of the dump import.
    $wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore disables FK/unique checks for the duration of the dump import.
    $wpdb->query('SET UNIQUE_CHECKS = 0');

    if ($state['phase'] === 'drop') {
      while (!empty($state['drop_queue']) && microtime(true) < $deadlineEpoch) {
        $table = array_shift($state['drop_queue']);
        $this->dropImportRelation($table);
      }
      if (empty($state['drop_queue'])) {
        $state['phase'] = 'execute';
      }
      if (microtime(true) >= $deadlineEpoch) {
        return $state;
      }
    }

    // Execute statements from the dump.
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- SQL import streams from a byte offset; WP_Filesystem has no seekable stream abstraction.
    $fp = @fopen($this->sqlPath, 'rb');
    if (!$fp) {
      throw new \RuntimeException('Cannot read SQL dump');
    }
    if ($state['offset'] > 0) {
      fseek($fp, $state['offset']);
    }

    // Incremental statement splitter. We carry the quote/escape state across
    // line reads and only scan the *newly appended* bytes each iteration
    // (tracked by $scanned), so accumulating a large multi-row INSERT stays
    // O(n) overall instead of re-scanning the whole buffer per line — O(n²) —
    // which is what stalled big dumps before.
    $buffer = '';
    $scanned = 0;
    $inSingle = false;
    $inDouble = false;
    $inBack = false;
    $escaped = false;
    try {
      while (microtime(true) < $deadlineEpoch) {
        $line = fgets($fp);
        if ($line === false) {
          // EOF — flush any pending buffer (no trailing semicolon).
          $trimmed = trim($buffer);
          if ($trimmed !== '') {
            $this->executeStatement($this->rewritePrefix($trimmed));
            $state['statements']++;
          }
          $state['completed'] = true;
          $state['offset'] = ftell($fp);
          break;
        }

        // Skip dump comments and empty lines outside of statements.
        if ($buffer === '' && (substr($line, 0, 2) === '--' || trim($line) === '')) {
          $state['offset'] = ftell($fp);
          continue;
        }

        $buffer .= $line;

        // Pull every complete statement the buffer now holds. The big-INSERT
        // case has exactly one terminator at its tail, after which the
        // remainder is just a trailing newline and the inner loop exits cheaply.
        while (true) {
          $len = strlen($buffer);
          $stmtEnd = -1;
          for ($i = $scanned; $i < $len; $i++) {
            $c = $buffer[$i];
            if ($escaped) {
              $escaped = false;
              continue;
            }
            if ($c === '\\' && ($inSingle || $inDouble)) {
              $escaped = true;
              continue;
            }
            if ($c === "'" && !$inDouble && !$inBack) {
              $inSingle = !$inSingle;
            } elseif ($c === '"' && !$inSingle && !$inBack) {
              $inDouble = !$inDouble;
            } elseif ($c === '`' && !$inSingle && !$inDouble) {
              $inBack = !$inBack;
            } elseif ($c === ';' && !$inSingle && !$inDouble && !$inBack) {
              $stmtEnd = $i;
              break;
            }
          }

          if ($stmtEnd < 0) {
            // No terminator yet; remember how far we scanned and read more.
            $scanned = $len;
            break;
          }

          $sql = trim(substr($buffer, 0, $stmtEnd));
          if ($sql !== '') {
            $this->executeStatement($this->rewritePrefix($sql));
            $state['statements']++;
          }

          // Drop the consumed statement (and its terminator). At a top-level
          // boundary all quotes are closed, so reset the scan/quote carry.
          $buffer = (string) substr($buffer, $stmtEnd + 1);
          $scanned = 0;
          $inSingle = $inDouble = $inBack = $escaped = false;
          $state['offset'] = ftell($fp);

          if (trim($buffer) === '') {
            // Only trailing whitespace left — clear it so the next comment/
            // blank line is skipped cleanly and offset can keep advancing.
            $buffer = '';
            break;
          }
        }
      }

      // Loop exited due to deadline — persist offset so next tick resumes.
      if (!$state['completed']) {
        // If buffer holds a partial statement, rewind so we re-read it next
        // time (cheap — statements are bounded by the row-batch dump size).
        if ($buffer !== '') {
          fseek($fp, $state['offset']);
        }
      }
    } finally {
      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the seekable SQL dump stream opened above.
      fclose($fp);
    }

    if ($state['completed']) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore re-enables FK checks after the SQL dump import completes.
      $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    return $state;
  }

  /**
   * Run one dump statement. A failure aborts the import so the caller can
   * drop the temporary tables and leave the live site alone.
   */
  protected function executeStatement($sql)
  {
    global $wpdb;
    $wpdb->last_error = '';
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Restore executes SQL generated by Snapshotify's own backup exporter after prefix rewriting.
    $result = $wpdb->query($sql);
    if ($result === false || $wpdb->last_error) {
      $detail = $wpdb->last_error !== '' ? $wpdb->last_error : 'query failed';
      throw new \RuntimeException('SQL import failed: ' . $detail);
    }
  }

  /**
   * Remove a leftover import-prefix relation. Views and base tables need
   * different statements; either may be left behind by an earlier attempt.
   */
  protected function dropImportRelation($name)
  {
    global $wpdb;
    $type = $this->relationType($name);
    if ($type === 'VIEW') {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Drops a temporary import view only.
      $wpdb->query($wpdb->prepare('DROP VIEW IF EXISTS %i', $name));
      return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Drops a temporary import table only.
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $name));
  }

  protected function relationType($name)
  {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the type of one temporary import relation.
    $rows = $wpdb->get_results($wpdb->prepare('SHOW FULL TABLES LIKE %s', $name), ARRAY_N) ?: [];
    foreach ($rows as $row) {
      if (($row[0] ?? '') === $name) {
        return (string) ($row[1] ?? 'BASE TABLE');
      }
    }
    return 'BASE TABLE';
  }

  /**
   * Swap the source prefix for the target prefix in backtick-quoted table
   * names. We anchor on the leading backtick so we never accidentally hit
   * the prefix inside a row value or column name.
   */
  protected function rewritePrefix($sql)
  {
    if ($this->sourcePrefix === $this->tablePrefix) {
      return $sql;
    }
    return str_replace('`' . $this->sourcePrefix, '`' . $this->tablePrefix, $sql);
  }
}
