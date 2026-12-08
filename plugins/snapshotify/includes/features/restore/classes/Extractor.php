<?php

namespace DaftPlug\Snapshotify\Features\Restore;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Chunked zip extractor.
 *
 * Extracts entries from a zip into a target directory across multiple ticks.
 * Each tick extracts entries until the deadline is hit, then yields. State
 * tracks the next entry index and total count so subsequent ticks resume
 * exactly where they left off.
 *
 * State shape:
 *   {
 *     'next_index'   => int,  // entry index to extract next
 *     'total'        => int,  // total entries in the zip
 *     'uncompressed' => int,  // sum of uncompressed entry sizes, in bytes
 *     'completed'    => bool,
 *   }
 */
class Extractor
{
  protected $zipPath;
  protected $targetDir;

  public function __construct($zipPath, $targetDir)
  {
    $this->zipPath = $zipPath;
    $this->targetDir = rtrim($targetDir, '/\\') . '/';
  }

  public function initState()
  {
    if (!class_exists('\ZipArchive')) {
      throw new \RuntimeException('PHP ZipArchive extension is required');
    }
    if (!file_exists($this->zipPath)) {
      throw new \RuntimeException(esc_html('Backup archive not found: ' . $this->zipPath));
    }
    if (!file_exists($this->targetDir)) {
      wp_mkdir_p($this->targetDir);
    }

    $zip = new \ZipArchive();
    if ($zip->open($this->zipPath) !== true) {
      throw new \RuntimeException('Cannot open backup archive');
    }
    $total = $zip->numFiles;
    // Sum the uncompressed sizes so the caller can check free space before
    // committing to the extraction. This reads central-directory metadata
    // only — no decompression — so it's cheap even on huge archives.
    $uncompressed = 0;
    for ($i = 0; $i < $total; $i++) {
      $stat = $zip->statIndex($i);
      if (is_array($stat)) {
        $uncompressed += (int) ($stat['size'] ?? 0);
      }
    }
    $zip->close();

    return [
      'next_index' => 0,
      'total' => (int) $total,
      'uncompressed' => $uncompressed,
      'completed' => $total === 0,
    ];
  }

  public function tick(array $state, $deadlineEpoch)
  {
    if (!empty($state['completed'])) {
      return $state;
    }

    $zip = new \ZipArchive();
    if ($zip->open($this->zipPath) !== true) {
      throw new \RuntimeException('Cannot open backup archive');
    }

    try {
      while ($state['next_index'] < $state['total'] && microtime(true) < $deadlineEpoch) {
        $name = $zip->getNameIndex($state['next_index']);
        if ($name === false) {
          $state['next_index']++;
          continue;
        }

        // Defence against zip-slip: refuse anything that escapes the target.
        if ($this->isUnsafePath($name)) {
          $state['next_index']++;
          continue;
        }

        $zip->extractTo($this->targetDir, $name);
        $state['next_index']++;
      }
    } finally {
      $zip->close();
    }

    if ($state['next_index'] >= $state['total']) {
      $state['completed'] = true;
    }

    return $state;
  }

  protected function isUnsafePath($name)
  {
    if ($name === '' || strpos($name, "\0") !== false) {
      return true;
    }
    $normalized = str_replace('\\', '/', $name);
    if (strpos($normalized, '../') !== false || strpos($normalized, '/..') !== false) {
      return true;
    }
    if (substr($normalized, 0, 1) === '/' || preg_match('#^[A-Za-z]:/#', $normalized)) {
      return true;
    }
    return false;
  }
}
