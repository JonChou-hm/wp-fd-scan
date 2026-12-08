<?php

namespace DaftPlug\Snapshotify\Features\Backup;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Backup archive writer.
 *
 * Thin wrapper around PHP's ZipArchive that supports the open/append/close
 * pattern needed for chunked writes. Each backup tick opens the zip, adds a
 * batch of files, then closes (which flushes the central directory). The next
 * tick reopens and continues appending.
 *
 * Layout written into the zip (all paths ABSPATH-relative):
 *   manifest.json                       (always)
 *   database.sql                        (if database included)
 *   wp-content/...                      (filtered by exclusions and the
 *                                        Scanner's skip lists)
 *   .htaccess                           (if it exists in WP root)
 *   wp-admin/…, wp-includes/…, index.php, wp-load.php, …
 *                                       (full-site backups only — everything
 *                                        else under the WP root)
 *
 * wp-config.php is intentionally excluded — it holds DB credentials/secret
 * salts and the restore never uses it (host-specific). See Scanner::initState.
 *
 * The zip extension makes the file portable: any unzip tool can open it,
 * partial restore is just copying the relevant subtree, and we identify our
 * backups on upload by reading manifest.json before accepting.
 */
class Archive
{
  protected $path;
  protected $zip;

  public function __construct($path)
  {
    $this->path = $path;
  }

  public function open()
  {
    if (!class_exists('\ZipArchive')) {
      throw new \RuntimeException('PHP ZipArchive extension is required');
    }

    $this->zip = new \ZipArchive();
    $flags = file_exists($this->path) ? 0 : \ZipArchive::CREATE;

    $result = $this->zip->open($this->path, $flags);
    if ($result !== true) {
      $this->zip = null;
      throw new \RuntimeException(esc_html('Cannot open archive (' . $this->path . '): ZipArchive code ' . (int) $result));
    }
  }

  public function close()
  {
    if ($this->zip) {
      @$this->zip->close();
      $this->zip = null;
    }
  }

  public function path()
  {
    return $this->path;
  }

  public function size()
  {
    clearstatcache(true, $this->path);
    return file_exists($this->path) ? (int) filesize($this->path) : 0;
  }

  /**
   * Add a file from disk at the given path inside the zip.
   * Returns the file's byte size (for tick-budget accounting).
   */
  public function addFile($absPath, $zipPath)
  {
    if (!is_file($absPath) || !is_readable($absPath)) {
      return 0;
    }
    $size = (int) @filesize($absPath);
    $this->zip->addFile($absPath, $zipPath);
    return $size;
  }

  /**
   * Add an in-memory blob at the given path inside the zip.
   * Used for manifest.json and database.sql.
   */
  public function addFromString($content, $zipPath)
  {
    $this->zip->addFromString($zipPath, $content);
    return strlen($content);
  }
}
