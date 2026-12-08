<?php

namespace DaftPlug\Snapshotify\Features\Backup;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Checks a finished archive before it is trusted.
 *
 * Confirms the zip opens, manifest.json is present, the archived file count
 * matches what the builder recorded, and database.sql is present when the
 * backup included the database. A failed check does not delete the archive.
 * The backups list shows the result as a badge.
 */
class Verifier
{
  /**
   * @param int|null $expectedFiles Archived files, excluding manifest.json and database.sql. Null skips the comparison.
   * @param bool     $expectsDatabase
   * @return array{status:string,archive_opens:bool,file_count:int,files_match:bool,database:string,message:string}
   */
  public static function verifyStoredArchive($path, $expectedFiles, $expectsDatabase)
  {
    if (!is_string($path) || !is_file($path)) {
      return self::result(false, false, 0, false, 'missing', self::text('The archive file is missing.'));
    }

    $tmp = self::tempPath();
    if ($tmp === '' || !Storage::writeCleanZip($path, $tmp)) {
      self::deleteTemp($tmp);
      return self::result(false, false, 0, false, 'missing', self::text('The archive could not be opened for checking.'));
    }

    try {
      return self::verifyPlainZip($tmp, $expectedFiles, $expectsDatabase);
    } finally {
      self::deleteTemp($tmp);
    }
  }

  /**
   * @param int|null $expectedFiles
   * @param bool     $expectsDatabase
   * @return array{status:string,archive_opens:bool,file_count:int,files_match:bool,database:string,message:string}
   */
  public static function verifyPlainZip($path, $expectedFiles, $expectsDatabase)
  {
    if (!class_exists('\ZipArchive')) {
      return self::result(false, false, 0, false, 'missing', self::text('PHP ZipArchive is not available, so the backup could not be checked.'));
    }

    $zip = new \ZipArchive();
    $opened = $zip->open($path, \ZipArchive::CHECKCONS);
    if ($opened !== true) {
      $opened = $zip->open($path);
    }
    if ($opened !== true) {
      return self::result(false, false, 0, false, 'missing', self::text('The archive does not open.'));
    }

    $manifestRaw = $zip->getFromName('manifest.json');
    $manifestStat = $zip->statName('manifest.json');
    $databaseStat = $zip->statName('database.sql');
    $fileCount = (int) $zip->numFiles;
    $zip->close();

    $manifestOk = is_string($manifestRaw) && $manifestRaw !== '';
    $manifest = $manifestOk ? json_decode($manifestRaw, true) : null;
    if (!is_array($manifest) || ($manifest['plugin'] ?? '') !== 'snapshotify') {
      $manifestOk = false;
    }

    $database = 'absent';
    if (is_array($databaseStat) && (int) ($databaseStat['size'] ?? 0) > 0) {
      $database = 'present';
    } elseif (!$expectsDatabase) {
      $database = 'skipped';
    }

    $payloadCount = $fileCount;
    if (is_array($manifestStat)) {
      $payloadCount--;
    }
    if ($database === 'present') {
      $payloadCount--;
    }
    if ($payloadCount < 0) {
      $payloadCount = 0;
    }

    $filesMatch = $expectedFiles === null || (int) $expectedFiles === $payloadCount;
    $databaseOk = !$expectsDatabase || $database === 'present';
    $ok = $manifestOk && $filesMatch && $databaseOk;

    $problems = [];
    if (!$manifestOk) {
      $problems[] = self::text('manifest.json is missing or invalid');
    }
    if ($expectsDatabase && $database !== 'present') {
      $problems[] = self::text('database.sql is missing');
    }
    if (!$filesMatch) {
      $problems[] = sprintf(
        /* translators: 1: expected file count, 2: file count found in the archive. */
        self::text('file count does not match (expected %1$d, found %2$d)'),
        (int) $expectedFiles,
        $payloadCount
      );
    }

    if ($ok && $expectsDatabase) {
      $message = sprintf(
        /* translators: %d: number of files in the archive besides the manifest and database dump. */
        self::text('Archive opens. %d files and the database dump were checked.'),
        $payloadCount
      );
    } elseif ($ok) {
      $message = sprintf(
        /* translators: %d: number of files in the archive besides the manifest. */
        self::text('Archive opens. %d files were checked. The database was not part of this backup.'),
        $payloadCount
      );
    } else {
      $message = implode('; ', $problems);
    }

    return self::result($ok, true, $payloadCount, $filesMatch, $database, $message);
  }

  /**
   * Badge payload for the backups list. Unknown or empty stored values are
   * "Not checked" so backups created before this check stay honest.
   *
   * @param mixed $stored JSON string or the decoded result array.
   * @return array{status:string,label:string,detail:string}
   */
  public static function present($stored)
  {
    $decoded = null;
    if (is_string($stored) && $stored !== '') {
      $decoded = json_decode($stored, true);
    } elseif (is_array($stored)) {
      $decoded = $stored;
    }

    if (!is_array($decoded) || empty($decoded['status'])) {
      return [
        'status' => 'unchecked',
        'label' => self::text('Not checked'),
        'detail' => self::text('This backup was created before archive checks were added.'),
      ];
    }

    $passed = $decoded['status'] === 'passed';
    return [
      'status' => $passed ? 'passed' : 'failed',
      'label' => $passed ? self::text('Verified') : self::text('Check failed'),
      'detail' => isset($decoded['message']) ? (string) $decoded['message'] : '',
    ];
  }

  /**
   * @return array{status:string,archive_opens:bool,file_count:int,files_match:bool,database:string,message:string}
   */
  protected static function result($ok, $archiveOpens, $fileCount, $filesMatch, $database, $message)
  {
    return [
      'status' => $ok ? 'passed' : 'failed',
      'archive_opens' => (bool) $archiveOpens,
      'file_count' => (int) $fileCount,
      'files_match' => (bool) $filesMatch,
      'database' => (string) $database,
      'message' => (string) $message,
    ];
  }

  protected static function text($text)
  {
    if (!function_exists('__')) {
      return $text;
    }

    switch ($text) {
      case 'The archive file is missing.':
        return __('The archive file is missing.', 'snapshotify');
      case 'The archive could not be opened for checking.':
        return __('The archive could not be opened for checking.', 'snapshotify');
      case 'PHP ZipArchive is not available, so the backup could not be checked.':
        return __('PHP ZipArchive is not available, so the backup could not be checked.', 'snapshotify');
      case 'The archive does not open.':
        return __('The archive does not open.', 'snapshotify');
      case 'manifest.json is missing or invalid':
        return __('manifest.json is missing or invalid', 'snapshotify');
      case 'database.sql is missing':
        return __('database.sql is missing', 'snapshotify');
      case 'file count does not match (expected %1$d, found %2$d)':
        /* translators: 1: expected file count, 2: file count found in the archive. */
        return __('file count does not match (expected %1$d, found %2$d)', 'snapshotify');
      case 'Archive opens. %d files and the database dump were checked.':
        /* translators: %d: number of files in the archive besides the manifest and database dump. */
        return __('Archive opens. %d files and the database dump were checked.', 'snapshotify');
      case 'Archive opens. %d files were checked. The database was not part of this backup.':
        /* translators: %d: number of files in the archive besides the manifest. */
        return __('Archive opens. %d files were checked. The database was not part of this backup.', 'snapshotify');
      case 'Not checked':
        return __('Not checked', 'snapshotify');
      case 'This backup was created before archive checks were added.':
        return __('This backup was created before archive checks were added.', 'snapshotify');
      case 'Verified':
        return __('Verified', 'snapshotify');
      case 'Check failed':
        return __('Check failed', 'snapshotify');
      default:
        return $text;
    }
  }

  protected static function tempPath()
  {
    if (function_exists('wp_tempnam')) {
      $path = wp_tempnam('snapshotify-verify');
      return is_string($path) ? $path : '';
    }
    $path = tempnam(sys_get_temp_dir(), 'snapshotify-verify');
    return is_string($path) ? $path : '';
  }

  protected static function deleteTemp($path)
  {
    if (!is_string($path) || $path === '' || !is_file($path)) {
      return;
    }
    if (function_exists('wp_delete_file')) {
      wp_delete_file($path);
      return;
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Fallback when WordPress file helpers are not loaded.
    unlink($path);
  }
}
