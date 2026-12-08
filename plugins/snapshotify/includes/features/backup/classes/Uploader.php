<?php

namespace DaftPlug\Snapshotify\Features\Backup;

use DaftPlug\Snapshotify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Chunked upload session.
 *
 * Mirrors the Builder shape so the existing list / progress / logs / cancel
 * pipeline works on uploads with no special-casing on the JS side. Each
 * upload session is a row in the snapshotify_backups table with
 * status='in_progress' and a state file describing chunk progress.
 *
 * State steps: uploading → validating → done | failed | cancelled.
 *
 * Cancel is synchronous — the JS driving the chunks aborts its in-flight
 * request and the server tears down the partial + DB row in one shot. There
 * is no per-tick cancel flag like in Builder because uploads aren't driven
 * server-side.
 */
class Uploader
{
  const FILE_EXTENSION = 'zip';
  const MAX_LOG_ENTRIES = 200;

  protected $backupId;
  protected $tempDir;
  protected $statePath;
  protected $state;

  public function __construct($backupId)
  {
    $this->backupId = (int) $backupId;
    $this->tempDir = Storage::workDir($this->backupId);
    $this->statePath = $this->tempDir . Storage::STATE_BASENAME;
  }

  public static function start($displayName, $originalName, $totalSize, $totalChunks)
  {
    if (!class_exists('\ZipArchive')) {
      throw new \RuntimeException(esc_html(__('PHP ZipArchive extension is required to upload backups.', 'snapshotify')));
    }

    Backuper::ensureBackupDir();

    $sanitizedDisplay = sanitize_text_field($displayName);
    if ($sanitizedDisplay === '') {
      $sanitizedDisplay = pathinfo($originalName, PATHINFO_FILENAME) ?: 'uploaded-backup';
    }

    $fileBase = sanitize_file_name(pathinfo($originalName, PATHINFO_FILENAME));
    if ($fileBase === '') {
      $fileBase = 'uploaded-backup';
    }
    $fileName = Storage::generateArchiveFileName($fileBase . '-uploaded');

    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inserts a new row into the plugin's custom backup table for the upload session.
    $wpdb->insert(
      Backuper::tableName(),
      [
        'name' => $sanitizedDisplay,
        'file_name' => $fileName,
        'size' => 0,
        'contents' => wp_json_encode(['unknown']),
        'location' => 'local',
        'exclusions' => wp_json_encode([]),
        'kind' => Backuper::KIND_UPLOADED,
        'status' => 'in_progress',
        'created_at' => current_time('mysql', true),
      ],
      ['%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s'],
    );

    $backupId = (int) $wpdb->insert_id;
    Storage::assignWorkDir($backupId);

    $uploader = new self($backupId);
    $uploader->initialize($sanitizedDisplay, $fileName, $originalName, (int) $totalSize, (int) $totalChunks);
    return $uploader;
  }

  public function backupId()
  {
    return $this->backupId;
  }

  public function loadState()
  {
    if (!is_file($this->statePath) && is_file($this->tempDir . 'state.json')) {
      $this->statePath = $this->tempDir . 'state.json';
    }
    if (!is_file($this->statePath)) {
      return null;
    }
    $this->state = Storage::readJsonFile($this->statePath) ?: [];
    return $this->state;
  }

  public function logs()
  {
    $this->loadState();
    return (array) ($this->state['logs'] ?? []);
  }

  public function payload()
  {
    return [
      'kind' => 'upload',
      'backup_id' => $this->backupId,
      'step' => $this->state['step'] ?? 'unknown',
      'progress' => (int) ($this->state['progress'] ?? 0),
      'message' => $this->state['message'] ?? '',
      'received_chunks' => (int) ($this->state['received_chunks'] ?? 0),
      'total_chunks' => (int) ($this->state['total_chunks'] ?? 0),
      'received_bytes' => (int) ($this->state['received_bytes'] ?? 0),
      'total_size' => (int) ($this->state['total_size'] ?? 0),
      'last_tick_at' => (int) ($this->state['last_tick_at'] ?? 0),
      'done' => in_array($this->state['step'] ?? '', ['done', 'failed', 'cancelled'], true),
      'failed' => ($this->state['step'] ?? '') === 'failed',
      'cancelled' => ($this->state['step'] ?? '') === 'cancelled',
    ];
  }

  protected function initialize($displayName, $fileName, $originalName, $totalSize, $totalChunks)
  {
    if (!Utils::ensureDir($this->tempDir)) {
      throw new \RuntimeException(esc_html('Cannot create upload temp directory: ' . $this->tempDir));
    }

    $this->state = [
      'kind' => 'upload',
      'backup_id' => $this->backupId,
      'name' => $displayName,
      'original_name' => $originalName,
      'file_name' => $fileName,
      'partial_path' => $this->tempDir . 'upload.partial.php',
      'final_path' => Storage::archivePath($fileName),
      'total_size' => max(0, (int) $totalSize),
      'total_chunks' => max(1, (int) $totalChunks),
      'received_chunks' => 0,
      'received_bytes' => 0,
      'step' => 'uploading',
      'progress' => 0,
      'message' => __('Receiving upload…', 'snapshotify'),
      'last_tick_at' => time(),
      'logs' => [],
    ];
    // Make sure no leftover from a previous failed upload.
    Utils::deleteFile($this->state['partial_path']);
    // translators: %1$d: number of chunks, %2$s: formatted total file size.
    $this->log(sprintf(__('Upload started (%1$d chunks, %2$s)', 'snapshotify'), $this->state['total_chunks'], size_format($this->state['total_size'], 1)));
    $this->saveState();
  }

  /**
   * Append a chunk file to the partial upload. Returns the public payload
   * for the JS side. When the final chunk arrives this also runs validation
   * + finalization in one shot.
   */
  public function appendChunk($chunkIndex, $chunkTmpPath)
  {
    if ($this->loadState() === null) {
      throw new \RuntimeException(esc_html(__('Upload session not found.', 'snapshotify')));
    }

    $expected = (int) $this->state['received_chunks'];
    if ($chunkIndex !== $expected) {
      // translators: %1$d: received chunk index, %2$d: expected chunk index.
      throw new \RuntimeException(esc_html(sprintf(__('Out-of-order chunk (got %1$d, expected %2$d).', 'snapshotify'), $chunkIndex, $expected)));
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Chunked upload assembly streams bytes; WP_Filesystem has no safe append-stream equivalent.
    $in = @fopen($chunkTmpPath, 'rb');
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Chunked upload assembly streams bytes; WP_Filesystem has no safe append-stream equivalent.
    $out = @fopen($this->state['partial_path'], $chunkIndex === 0 ? 'wb' : 'ab');
    if (!$in || !$out) {
      if ($in) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the validated upload stream opened above.
        fclose($in);
      }
      if ($out) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the partial archive stream opened above.
        fclose($out);
      }
      throw new \RuntimeException(esc_html(__('Cannot write upload chunk.', 'snapshotify')));
    }

    $bytesThisChunk = 0;
    while (!feof($in)) {
      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Streams uploaded chunks in bounded memory.
      $buf = fread($in, 1048576);
      if ($buf === false || $buf === '') {
        break;
      }
      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streams uploaded chunks in bounded memory.
      fwrite($out, $buf);
      $bytesThisChunk += strlen($buf);
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the validated upload stream opened above.
    fclose($in);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the partial archive stream opened above.
    fclose($out);

    $this->state['received_chunks'] = $chunkIndex + 1;
    $this->state['received_bytes'] += $bytesThisChunk;
    $this->state['last_tick_at'] = time();

    if ($this->state['received_chunks'] >= $this->state['total_chunks']) {
      // Final chunk — validate and finalize. Reserve the last 5% for that
      // step so the user sees a beat between "uploading" and "complete".
      $this->state['progress'] = 95;
      $this->state['step'] = 'validating';
      $this->state['message'] = __('Validating archive…', 'snapshotify');
      $this->log($this->state['message']);
      $this->saveState();
      $this->finalize();
    } else {
      // 0–95% during upload, last 5% reserved for validation.
      $this->state['progress'] = (int) min(95, ($this->state['received_chunks'] / $this->state['total_chunks']) * 95);
      // translators: %1$s: amount of data received so far (formatted size), %2$s: total file size (formatted size).
      $this->state['message'] = sprintf(__('Uploading… %1$s of %2$s', 'snapshotify'), size_format($this->state['received_bytes'], 1), size_format($this->state['total_size'], 1));
      $this->saveState();
    }

    return $this->payload();
  }

  protected function finalize()
  {
    $partial = $this->state['partial_path'];

    $zip = new \ZipArchive();
    $opened = $zip->open($partial, \ZipArchive::CHECKCONS);
    if ($opened !== true) {
      $opened = $zip->open($partial);
    }
    if ($opened !== true) {
      $this->fail(__('Uploaded file is not a valid archive.', 'snapshotify'));
      return;
    }

    $manifestRaw = $zip->getFromName('manifest.json');
    $zip->close();

    if ($manifestRaw === false) {
      $this->fail(__('Not a Snapshotify backup (missing manifest).', 'snapshotify'));
      return;
    }

    $manifest = json_decode($manifestRaw, true);
    if (!is_array($manifest) || ($manifest['plugin'] ?? '') !== 'snapshotify') {
      $this->fail(__('Not a Snapshotify backup (manifest is invalid).', 'snapshotify'));
      return;
    }

    if (!Storage::copyAsGuarded($partial, $this->state['final_path'])) {
      $this->fail(__('Could not move uploaded file to backup directory.', 'snapshotify'));
      return;
    }

    $contents = isset($manifest['contents']) && is_array($manifest['contents']) ? array_map('sanitize_text_field', $manifest['contents']) : ['unknown'];
    $exclusions = isset($manifest['exclusions']) && is_array($manifest['exclusions']) ? $manifest['exclusions'] : [];
    $expectsDatabase = empty($exclusions['excludeDatabase']);
    if (isset($manifest['contents']) && is_array($manifest['contents'])) {
      $expectsDatabase = in_array('database', $manifest['contents'], true);
    }
    try {
      $verification = Verifier::verifyStoredArchive($this->state['final_path'], null, $expectsDatabase);
    } catch (\Throwable $e) {
      $verification = [
        'status' => 'failed',
        'archive_opens' => false,
        'file_count' => 0,
        'files_match' => false,
        'database' => 'missing',
        'message' => $e->getMessage(),
      ];
    }
    $this->log($verification['message']);

    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Marks the plugin's custom upload row complete.
    $wpdb->update(
      Backuper::tableName(),
      [
        'status' => 'completed',
        'size' => Storage::payloadSize($this->state['final_path']),
        'contents' => wp_json_encode($contents),
        'exclusions' => wp_json_encode($exclusions),
        'verification' => wp_json_encode($verification),
      ],
      ['id' => $this->backupId],
      ['%s', '%d', '%s', '%s', '%s'],
      ['%d'],
    );

    $this->state['step'] = 'done';
    $this->state['progress'] = 100;
    $this->state['message'] = __('Upload complete', 'snapshotify');
    $this->log($this->state['message']);
    $this->saveState();
    $this->cleanupTemp();
  }

  protected function fail($message)
  {
    $this->state['step'] = 'failed';
    $this->state['message'] = $message;
    $this->log('ERROR: ' . $message);

    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Records upload failure in the plugin's custom backup table.
    $wpdb->update(Backuper::tableName(), ['status' => 'failed', 'error' => $message], ['id' => $this->backupId], ['%s', '%s'], ['%d']);

    Utils::deleteFile($this->state['partial_path']);
    $this->saveState();
  }

  /**
   * Tear down a partial upload (called by the cancel REST endpoint).
   */
  public function cancel()
  {
    if ($this->loadState() === null) {
      // No state — best effort: drop any matching DB row.
      global $wpdb;
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cancelling a missing upload state removes the matching custom backup row.
      $wpdb->delete(Backuper::tableName(), ['id' => $this->backupId, 'status' => 'in_progress'], ['%d', '%s']);
      return;
    }

    Utils::deleteFile($this->state['partial_path'] ?? '');

    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cancelling deletes the upload row from the plugin's custom backup table.
    $wpdb->delete(Backuper::tableName(), ['id' => $this->backupId], ['%d']);

    $this->state['step'] = 'cancelled';
    $this->state['message'] = __('Upload cancelled', 'snapshotify');
    $this->log(__('Upload cancelled by user', 'snapshotify'));
    $this->saveState();
    $this->cleanupTemp();
  }

  protected function cleanupTemp()
  {
    foreach (glob($this->tempDir . '*') ?: [] as $f) {
      Utils::deleteFile($f);
    }
    Utils::deleteDir($this->tempDir);
  }

  protected function saveState()
  {
    if (!Utils::ensureDir($this->tempDir)) {
      throw new \RuntimeException(esc_html('Cannot create upload temp directory: ' . $this->tempDir));
    }
    Storage::writeJsonFile($this->statePath, is_array($this->state) ? $this->state : []);
  }

  protected function log($message)
  {
    $this->state['logs'][] = ['t' => time(), 'm' => $message];
    if (count($this->state['logs']) > self::MAX_LOG_ENTRIES) {
      $this->state['logs'] = array_slice($this->state['logs'], -self::MAX_LOG_ENTRIES);
    }
  }

  /**
   * Detects whether job state for the given backupId belongs to an
   * upload session (vs a Builder backup). Used by Handler to dispatch
   * cancel/progress/logs requests to the right class.
   */
  public static function isUploadState($backupId)
  {
    $path = Storage::statePath((int) $backupId);
    if ($path === '' || !file_exists($path)) {
      return false;
    }
    $state = Storage::readJsonFile($path);
    return is_array($state) && ($state['kind'] ?? '') === 'upload';
  }
}
