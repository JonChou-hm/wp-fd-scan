<?php

namespace DaftPlug\Snapshotify\Features\Backup;

use DaftPlug\Snapshotify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Where archives and in-progress job files live.
 *
 * Directory choice, first match that is writable and whose real path sits
 * outside ABSPATH and outside the uploads basedir:
 *   1. SNAPSHOTIFY_STORAGE_DIR, or the snapshotify_storage_dir filter
 *   2. a private_html directory next to ABSPATH
 *   3. the parent of ABSPATH
 *   4. uploads/snapshotify-{secret}/
 *
 * The secret is 48 characters, stored in an option and in the
 * snapshotify_storage table. That table is left out of backup dumps so a
 * restore keeps the pointer after wp_options is replaced.
 *
 * Finished archives are stored as {label}-{random}.zip.php and begin with
 * a PHP exit line, then __halt_compiler() so the following bytes are not
 * parsed. Job state files use the same suffix. Download, restore, and
 * remote upload read the bytes after that line. A remote copy is a plain .zip.
 *
 * Job directories are random names, not the backup id. Each directory also
 * gets a deny-all .htaccess (Apache 2.2 and 2.4), a web.config for IIS,
 * index.php and index.html.
 */
class Storage
{
  const SECRET_OPTION = 'snapshotify_storage_secret';
  const LAYOUT_OPTION = 'snapshotify_storage_layout';
  const LAYOUT_VERSION = '1.3.7';
  const TABLE = 'snapshotify_storage';
  const MIN_RANDOM_CHARS = 32;
  const SECRET_LENGTH = 48;
  const GUARD = "<?php exit; ?>\n<?php __halt_compiler();\n";
  const STATE_BASENAME = 'state.php';
  const RELOGIN_BASENAME = 'relogin.php';
  const MAINTENANCE_BASENAME = 'restore.maintenance.php';

  /** @var string|null */
  protected static $cachedRoot = null;

  /** @var bool */
  protected static $tableReady = false;

  public static function denyAllHtaccess()
  {
    return implode("\n", [
      'Options -Indexes',
      '',
      '<IfModule mod_authz_core.c>',
      'Require all denied',
      '</IfModule>',
      '',
      '<IfModule !mod_authz_core.c>',
      'Order deny,allow',
      'Deny from all',
      '</IfModule>',
      '',
    ]);
  }

  public static function denyAllWebConfig()
  {
    return implode("\n", [
      '<?xml version="1.0" encoding="UTF-8"?>',
      '<configuration>',
      '  <system.webServer>',
      '    <authorization>',
      '      <remove users="*" roles="" verbs="" />',
      '      <add accessType="Deny" users="*" />',
      '    </authorization>',
      '  </system.webServer>',
      '</configuration>',
      '',
    ]);
  }

  public static function indexPhp()
  {
    return "<?php\nhttp_response_code(403);\nexit;\n";
  }

  public static function indexHtml()
  {
    return "<!DOCTYPE html>\n<html><head><meta charset=\"utf-8\"><title></title></head><body></body></html>\n";
  }

  /**
   * @return array<string,string> filename => contents
   */
  public static function guardFiles()
  {
    return [
      '.htaccess' => self::denyAllHtaccess(),
      'web.config' => self::denyAllWebConfig(),
      'index.php' => self::indexPhp(),
      'index.html' => self::indexHtml(),
    ];
  }

  public static function normalizePath($path)
  {
    $path = str_replace('\\', '/', (string) $path);
    $path = preg_replace('#/{2,}#', '/', $path);
    return $path === null ? '' : $path;
  }

  /**
   * True when $path is the same as $root or a descendant of it.
   */
  public static function isInsideRoot($path, $root)
  {
    $path = rtrim(self::normalizePath($path), '/');
    $root = rtrim(self::normalizePath($root), '/');
    if ($path === '' || $root === '' || $root === '.') {
      return false;
    }
    return $path === $root || strpos($path, $root . '/') === 0;
  }

  /**
   * @param string[] $webRoots
   */
  public static function isWebServedPath($path, array $webRoots)
  {
    foreach ($webRoots as $root) {
      if (self::isInsideRoot($path, $root)) {
        return true;
      }
    }
    return false;
  }

  /**
   * Storage directories to try, in order, each already including the secret
   * subdirectory. The uploads fallback is not included here.
   *
   * @param string[] $configuredDirs SNAPSHOTIFY_STORAGE_DIR and/or the filter value.
   * @return string[]
   */
  public static function orderedStorageCandidates($abspath, $secret, array $configuredDirs = [])
  {
    if (!self::isValidSecret($secret)) {
      return [];
    }
    $candidates = [];
    foreach ($configuredDirs as $dir) {
      $dir = rtrim(self::normalizePath((string) $dir), '/');
      if ($dir === '' || $dir === '.' || $dir === '/') {
        continue;
      }
      $candidates[] = $dir . '/snapshotify-' . $secret;
    }

    $abs = rtrim(self::normalizePath((string) $abspath), '/');
    if ($abs !== '' && $abs !== '.' && $abs !== '/') {
      $parent = rtrim(self::normalizePath(dirname($abs)), '/');
      if ($parent !== '' && $parent !== '.' && $parent !== '/' && $parent !== $abs) {
        $candidates[] = $parent . '/private_html/snapshotify-' . $secret;
        $candidates[] = $parent . '/snapshotify-' . $secret;
      }
    }

    return array_values(array_unique($candidates));
  }

  /**
   * @param string[] $webRoots
   * @return string[]
   */
  public static function outsideStorageCandidates(array $webRoots, $secret)
  {
    $candidates = [];
    foreach ($webRoots as $root) {
      foreach (self::orderedStorageCandidates($root, $secret) as $candidate) {
        $candidates[] = $candidate;
      }
    }
    return array_values(array_unique($candidates));
  }

  /**
   * True when a resolved directory is outside ABSPATH and outside the uploads basedir.
   */
  public static function isAcceptableStorageReal($realPath, $abspathReal, $uploadsReal)
  {
    $realPath = rtrim(self::normalizePath((string) $realPath), '/');
    if ($realPath === '' || $realPath === '.' || $realPath === '/') {
      return false;
    }
    $abspathReal = rtrim(self::normalizePath((string) $abspathReal), '/');
    $uploadsReal = rtrim(self::normalizePath((string) $uploadsReal), '/');
    if ($abspathReal !== '' && $abspathReal !== '/' && self::isInsideRoot($realPath, $abspathReal)) {
      return false;
    }
    if ($uploadsReal !== '' && $uploadsReal !== '/' && self::isInsideRoot($realPath, $uploadsReal)) {
      return false;
    }
    return true;
  }

  /**
   * First writable candidate whose real path is acceptable, otherwise the fallback.
   *
   * @param array<int,array{writable?:bool,real?:string}> $candidates
   */
  public static function chooseStorageDir(array $candidates, $abspathReal, $uploadsReal, $fallbackDir)
  {
    foreach ($candidates as $candidate) {
      if (empty($candidate['writable'])) {
        continue;
      }
      $real = isset($candidate['real']) ? (string) $candidate['real'] : '';
      if (self::isAcceptableStorageReal($real, $abspathReal, $uploadsReal)) {
        return self::withSlash($real);
      }
    }
    return self::withSlash($fallbackDir);
  }

  /**
   * Random directory directly under the uploads basedir.
   * Not the historical uploads/snapshotify/tmp/{id} path.
   */
  public static function uploadsFallbackDir($uploadsBasedir, $secret)
  {
    if (!self::isValidSecret($secret)) {
      throw new \InvalidArgumentException('Storage directory secret must be at least ' . self::MIN_RANDOM_CHARS . ' characters.');
    }
    $base = rtrim(self::normalizePath($uploadsBasedir), '/');
    return $base . '/snapshotify-' . $secret . '/';
  }

  /**
   * First outside candidate that is not web-served, otherwise the fallback.
   *
   * @param string[] $outsideCandidates
   * @param string[] $webRoots
   */
  public static function selectStorageDir(array $outsideCandidates, array $webRoots, $fallbackDir)
  {
    foreach ($outsideCandidates as $candidate) {
      $candidate = (string) $candidate;
      if ($candidate === '') {
        continue;
      }
      if (!self::isWebServedPath($candidate, $webRoots)) {
        return self::withSlash($candidate);
      }
    }
    return self::withSlash($fallbackDir);
  }

  public static function withSlash($path)
  {
    $path = rtrim(self::normalizePath($path), '/');
    if ($path === '') {
      return '/';
    }
    return $path . '/';
  }

  public static function isValidSecret($secret)
  {
    return is_string($secret) && (bool) preg_match('/^[A-Za-z0-9]{32,128}$/', $secret);
  }

  public static function randomToken($length = self::MIN_RANDOM_CHARS)
  {
    $length = max(self::MIN_RANDOM_CHARS, (int) $length);
    $bytes = (int) ceil($length / 2);
    try {
      $raw = random_bytes($bytes);
    } catch (\Throwable $e) {
      $raw = openssl_random_pseudo_bytes($bytes);
    }
    return substr(bin2hex($raw), 0, $length);
  }

  /**
   * @param string $label  Human label, already roughly cleaned.
   * @param string $random At least 32 alphanumeric characters.
   */
  public static function buildArchiveFileName($label, $random)
  {
    $random = (string) $random;
    if (strlen($random) < self::MIN_RANDOM_CHARS || !preg_match('/^[A-Za-z0-9]+$/', $random)) {
      throw new \InvalidArgumentException('Archive names need at least ' . self::MIN_RANDOM_CHARS . ' random characters.');
    }
    $clean = strtolower((string) $label);
    $clean = preg_replace('/[^a-z0-9_-]+/', '-', $clean);
    $clean = trim((string) $clean, '-_');
    if ($clean === '') {
      $clean = 'snapshot';
    }
    if (strlen($clean) > 40) {
      $clean = rtrim(substr($clean, 0, 40), '-_');
    }
    if ($clean === '') {
      $clean = 'snapshot';
    }
    return $clean . '-' . $random . '.zip.php';
  }

  /**
   * Working copy used while ZipArchive has the archive open.
   * The stored file is the .zip.php name returned by buildArchiveFileName().
   */
  public static function partialArchiveName($archiveName)
  {
    $name = (string) $archiveName;
    if (substr($name, -8) === '.zip.php') {
      return substr($name, 0, -8) . '.bin.php';
    }
    if (substr($name, -4) === '.zip') {
      return substr($name, 0, -4) . '.bin.php';
    }
    return $name . '.bin.php';
  }

  /**
   * Remote providers receive a plain zip name and the bytes after the guard.
   */
  public static function remoteArchiveName($fileName)
  {
    $name = self::safeBasename($fileName);
    if ($name === '') {
      return 'snapshot.zip';
    }
    if (substr($name, -8) === '.zip.php') {
      return substr($name, 0, -4);
    }
    if (substr($name, -4) !== '.zip') {
      return $name . '.zip';
    }
    return $name;
  }

  public static function isStoredArchiveName($fileName)
  {
    return (bool) preg_match('/\.zip(\.php)?$/i', (string) $fileName);
  }

  public static function generateArchiveFileName($label)
  {
    if (function_exists('sanitize_file_name')) {
      $label = sanitize_file_name((string) $label);
    }
    return self::buildArchiveFileName($label, self::randomToken(self::MIN_RANDOM_CHARS));
  }

  public static function downloadDisplayName($name)
  {
    $clean = function_exists('sanitize_file_name') ? sanitize_file_name((string) $name) : (string) preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $name);
    $clean = trim((string) $clean, '.-');
    if ($clean === '') {
      $clean = 'snapshot';
    }
    if (strlen($clean) > 80) {
      $clean = rtrim(substr($clean, 0, 80), '.-');
    }
    if (strtolower(substr($clean, -4)) !== '.zip') {
      $clean .= '.zip';
    }
    return $clean;
  }

  /**
   * Capability + nonce gate for the archive download route.
   *
   * @return array{code:string,status:int}|null Null when the request may proceed.
   */
  public static function downloadAuthFailure($canManageOptions, $nonceValid)
  {
    if (!$canManageOptions) {
      return [
        'code' => 'rest_forbidden',
        'status' => 403,
      ];
    }
    if (!$nonceValid) {
      return [
        'code' => 'invalid_nonce',
        'status' => 403,
      ];
    }
    return null;
  }

  public static function guardPrefix()
  {
    return self::GUARD;
  }

  /**
   * Longest match first. The short line is a prefix of the full guard.
   *
   * @return string[]
   */
  public static function guardPrefixes()
  {
    return [
      self::GUARD,
      "<?php exit; ?>\n",
    ];
  }

  public static function matchedGuardLength($path)
  {
    if (!is_file($path)) {
      return 0;
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Prefix check has to read the leading bytes only.
    $fh = @fopen($path, 'rb');
    if (!$fh) {
      return 0;
    }
    $prefix = fread($fh, strlen(self::GUARD));
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the prefix read above.
    fclose($fh);
    foreach (self::guardPrefixes() as $guard) {
      if (strncmp((string) $prefix, $guard, strlen($guard)) === 0) {
        return strlen($guard);
      }
    }
    return 0;
  }

  public static function hasGuardPrefix($path)
  {
    return self::matchedGuardLength($path) > 0;
  }

  public static function payloadOffset($path)
  {
    return self::matchedGuardLength($path);
  }

  public static function payloadSize($path)
  {
    if (!is_file($path)) {
      return 0;
    }
    clearstatcache(true, $path);
    $size = (int) filesize($path);
    return max(0, $size - self::matchedGuardLength($path));
  }

  /**
   * @return resource|false
   */
  public static function openPayload($path)
  {
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Callers stream archive and list bytes from an offset.
    $fh = @fopen($path, 'rb');
    if (!$fh) {
      return false;
    }
    $prefix = fread($fh, strlen(self::GUARD));
    foreach (self::guardPrefixes() as $guard) {
      if (strncmp((string) $prefix, $guard, strlen($guard)) === 0) {
        fseek($fh, strlen($guard));
        return $fh;
      }
    }
    fseek($fh, 0);
    return $fh;
  }

  public static function readPayload($path)
  {
    if (!is_file($path)) {
      return '';
    }
    $fh = self::openPayload($path);
    if (!$fh) {
      return '';
    }
    $data = stream_get_contents($fh);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for openPayload().
    fclose($fh);
    return $data === false ? '' : $data;
  }

  /**
   * @param callable $write function (string $chunk): void
   */
  public static function streamPayload($path, callable $write)
  {
    $fh = self::openPayload($path);
    if (!$fh) {
      return 0;
    }
    $sent = 0;
    $size = self::payloadSize($path);
    while ($sent < $size && !feof($fh)) {
      $chunk = fread($fh, 1048576);
      if ($chunk === false || $chunk === '') {
        break;
      }
      if ($sent + strlen($chunk) > $size) {
        $chunk = substr($chunk, 0, $size - $sent);
      }
      $write($chunk);
      $sent += strlen($chunk);
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for openPayload().
    fclose($fh);
    return $sent;
  }

  public static function writeGuarded($path, $payload)
  {
    $parent = dirname($path);
    if (!is_dir($parent)) {
      if (function_exists('wp_mkdir_p')) {
        wp_mkdir_p($parent);
      } else {
        @mkdir($parent, 0755, true);
      }
    }
    $data = self::GUARD . (string) $payload;
    if (class_exists(Utils::class)) {
      return (bool) Utils::putContent($path, $data);
    }
    return file_put_contents($path, $data) !== false;
  }

  public static function writeJsonFile($path, array $data)
  {
    $json = function_exists('wp_json_encode') ? wp_json_encode($data) : json_encode($data);
    return self::writeGuarded($path, $json === false ? '{}' : $json);
  }

  public static function readJsonFile($path)
  {
    if (!is_file($path)) {
      return null;
    }
    $decoded = json_decode(self::readPayload($path), true);
    return is_array($decoded) ? $decoded : null;
  }

  /**
   * Copy zip bytes, without the guard line, to a path ZipArchive can open.
   */
  public static function writeCleanZip($storedPath, $cleanPath)
  {
    $in = self::openPayload($storedPath);
    if (!$in) {
      return false;
    }
    $parent = dirname($cleanPath);
    if (!is_dir($parent)) {
      if (function_exists('wp_mkdir_p')) {
        wp_mkdir_p($parent);
      } else {
        @mkdir($parent, 0755, true);
      }
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writes a temporary plain zip for ZipArchive.
    $out = @fopen($cleanPath, 'wb');
    if (!$out) {
      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for openPayload().
      fclose($in);
      return false;
    }
    while (!feof($in)) {
      $buf = fread($in, 1048576);
      if ($buf === false || $buf === '') {
        break;
      }
      fwrite($out, $buf);
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for openPayload().
    fclose($in);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the plain zip above.
    fclose($out);
    return is_file($cleanPath);
  }

  /**
   * Store a plain zip as a guarded .zip.php file. The source is left in place.
   */
  public static function copyAsGuarded($rawZipPath, $destPath)
  {
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads the plain zip ZipArchive just closed.
    $in = @fopen($rawZipPath, 'rb');
    if (!$in) {
      return false;
    }
    $parent = dirname($destPath);
    if (!is_dir($parent)) {
      if (function_exists('wp_mkdir_p')) {
        wp_mkdir_p($parent);
      } else {
        @mkdir($parent, 0755, true);
      }
    }
    $tmp = $destPath . '.writing-' . self::randomToken(self::MIN_RANDOM_CHARS);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writes the guarded archive next to its final name.
    $out = @fopen($tmp, 'wb');
    if (!$out) {
      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the plain zip read above.
      fclose($in);
      return false;
    }
    fwrite($out, self::GUARD);
    while (!feof($in)) {
      $buf = fread($in, 1048576);
      if ($buf === false || $buf === '') {
        break;
      }
      fwrite($out, $buf);
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the plain zip read above.
    fclose($in);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the guarded archive write above.
    fclose($out);
    if (is_file($destPath)) {
      @unlink($destPath);
    }
    if (!@rename($tmp, $destPath)) {
      @unlink($tmp);
      return false;
    }
    return is_file($destPath) && self::hasGuardPrefix($destPath);
  }

  /**
   * @param string[] $relativeFiles Paths relative to a storage root.
   * @return array{moves:array<int,array{from:string,to:string,guard:bool,kind:string}>,db_updates:array<int,array{file_name:string,new_file_name:string}>}
   */
  public static function planGuardedMigration(array $relativeFiles)
  {
    $moves = [];
    $db = [];
    $seen = [];
    foreach ($relativeFiles as $relative) {
      $relative = ltrim(str_replace('\\', '/', (string) $relative), '/');
      if ($relative === '' || strpos($relative, '..') !== false || isset($seen[$relative])) {
        continue;
      }
      if (preg_match('#(^|/)extracted/#', $relative)) {
        continue;
      }
      $base = basename($relative);
      if (in_array($base, ['.htaccess', 'web.config', 'index.php', 'index.html'], true)) {
        continue;
      }
      $dir = dirname($relative);
      $prefix = $dir === '.' ? '' : $dir . '/';
      $mapped = self::guardedRelativeName($base);
      if ($mapped === null) {
        continue;
      }
      $seen[$relative] = true;
      $to = $prefix . $mapped['name'];
      $moves[] = [
        'from' => $relative,
        'to' => $to,
        'guard' => $mapped['guard'],
        'kind' => $mapped['kind'],
      ];
      if ($mapped['kind'] === 'archive' && $base !== $mapped['name'] && substr($base, -4) === '.zip') {
        $db[] = [
          'file_name' => $base,
          'new_file_name' => $mapped['name'],
        ];
      }
    }
    return [
      'moves' => $moves,
      'db_updates' => $db,
    ];
  }

  /**
   * Move a storage tree when the destination differs, then rename archives
   * and state files into the guarded form.
   *
   * @return array{moves:array,db_updates:array}|false
   */
  public static function migrateDirectory($sourceRoot, $destRoot)
  {
    $source = rtrim(self::normalizePath($sourceRoot), '/');
    $dest = rtrim(self::normalizePath($destRoot), '/');
    if ($source === '' || $dest === '' || !is_dir($source)) {
      return [
        'moves' => [],
        'db_updates' => [],
      ];
    }
    if ($source !== $dest) {
      if (!is_dir($dest) && function_exists('wp_mkdir_p')) {
        wp_mkdir_p($dest);
      } elseif (!is_dir($dest)) {
        @mkdir($dest, 0755, true);
      }
      if (!self::moveStorageTree($source, $dest)) {
        return false;
      }
    }
    $files = self::listRelativeFiles($dest);
    $plan = self::planGuardedMigration($files);
    if (!self::applyGuardedMigration($dest, $plan, $source)) {
      return false;
    }
    if ($source !== $dest) {
      @rmdir($source);
    }
    return $plan;
  }

  /**
   * @param string[] $relativeFiles
   */
  public static function listRelativeFiles($root)
  {
    $root = rtrim(self::normalizePath($root), '/');
    $out = [];
    if (!is_dir($root)) {
      return $out;
    }
    $walk = function ($dir, $prefix) use (&$walk, &$out) {
      foreach (scandir($dir) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
          continue;
        }
        $path = $dir . '/' . $name;
        if (is_link($path)) {
          continue;
        }
        $rel = $prefix === '' ? $name : $prefix . '/' . $name;
        if (is_dir($path)) {
          $walk($path, $rel);
        } elseif (is_file($path)) {
          $out[] = $rel;
        }
      }
    };
    $walk($root, '');
    sort($out);
    return $out;
  }

  /**
   * @param array{moves:array,db_updates:array} $plan
   * @param string $pathSource Root that absolute paths inside state files still use.
   */
  public static function applyGuardedMigration($destRoot, array $plan, $pathSource = null)
  {
    $dest = rtrim(self::normalizePath($destRoot), '/');
    $source = rtrim(self::normalizePath($pathSource === null ? $dest : $pathSource), '/');
    $pathMap = [];
    $fileRename = [];
    if ($source !== $dest) {
      $pathMap[$source . '/'] = $dest . '/';
    }
    foreach ($plan['moves'] as $move) {
      $fromRel = (string) $move['from'];
      $toRel = (string) $move['to'];
      $from = $dest . '/' . $fromRel;
      $to = $dest . '/' . $toRel;
      if (!is_file($from)) {
        continue;
      }
      $pathMap[$source . '/' . $fromRel] = $to;
      $fileRename[basename($fromRel)] = basename($toRel);
      if (!empty($move['guard'])) {
        if (!self::moveWithGuard($from, $to)) {
          return false;
        }
      } elseif ($from !== $to && !self::movePath($from, $to)) {
        return false;
      }
    }
    self::rewriteGuardedStateFiles($dest, $pathMap, $fileRename);
    return true;
  }

  /**
   * @return array{name:string,guard:bool,kind:string}|null
   */
  protected static function guardedRelativeName($base)
  {
    if (preg_match('/\.zip\.php$/i', $base)) {
      return ['name' => $base, 'guard' => true, 'kind' => 'archive'];
    }
    if (preg_match('/\.zip$/i', $base)) {
      return ['name' => $base . '.php', 'guard' => true, 'kind' => 'archive'];
    }
    if (substr($base, -8) === '.zip.tmp') {
      return ['name' => substr($base, 0, -8) . '.bin.php', 'guard' => false, 'kind' => 'partial'];
    }
    $map = [
      'state.json' => ['state.php', true, 'state'],
      'state.php' => ['state.php', true, 'state'],
      'relogin.json' => ['relogin.php', true, 'state'],
      'relogin.php' => ['relogin.php', true, 'state'],
      'restore.maintenance' => ['restore.maintenance.php', true, 'state'],
      'restore.maintenance.php' => ['restore.maintenance.php', true, 'state'],
      'tick.lock' => ['tick.php', true, 'state'],
      'tick.php' => ['tick.php', true, 'state'],
      'cancel.flag' => ['cancel.flag.php', true, 'state'],
      'cancel.flag.php' => ['cancel.flag.php', true, 'state'],
      'database.sql' => ['database.sql.php', true, 'state'],
      'database.sql.php' => ['database.sql.php', true, 'state'],
      'files.list' => ['files.list.php', true, 'state'],
      'files.list.php' => ['files.list.php', true, 'state'],
      'manifest.json' => ['manifest.json.php', true, 'state'],
      'manifest.json.php' => ['manifest.json.php', true, 'state'],
      'upload.partial' => ['upload.partial.php', false, 'partial'],
      'upload.partial.php' => ['upload.partial.php', false, 'partial'],
      'archive.part' => ['archive.part.php', false, 'partial'],
      'archive.part.php' => ['archive.part.php', false, 'partial'],
      'archive.zip.tmp' => ['archive.bin.php', false, 'partial'],
      'archive.bin.php' => ['archive.bin.php', false, 'partial'],
    ];
    if (!isset($map[$base])) {
      return null;
    }
    return [
      'name' => $map[$base][0],
      'guard' => $map[$base][1],
      'kind' => $map[$base][2],
    ];
  }

  protected static function moveWithGuard($from, $to)
  {
    $in = self::openPayload($from);
    if (!$in) {
      return false;
    }
    $parent = dirname($to);
    if (!is_dir($parent)) {
      if (function_exists('wp_mkdir_p')) {
        wp_mkdir_p($parent);
      } else {
        @mkdir($parent, 0755, true);
      }
    }
    $tmp = $to . '.migrate-' . self::randomToken(self::MIN_RANDOM_CHARS);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writes a guarded copy before replacing the original.
    $out = @fopen($tmp, 'wb');
    if (!$out) {
      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for openPayload().
      fclose($in);
      return false;
    }
    fwrite($out, self::GUARD);
    while (!feof($in)) {
      $buf = fread($in, 1048576);
      if ($buf === false || $buf === '') {
        break;
      }
      fwrite($out, $buf);
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for openPayload().
    fclose($in);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired close for the guarded copy above.
    fclose($out);
    if ($from !== $to && is_file($from)) {
      @unlink($from);
    }
    if (is_file($to)) {
      @unlink($to);
    }
    if (!@rename($tmp, $to)) {
      @unlink($tmp);
      return false;
    }
    return true;
  }

  protected static function moveStorageTree($from, $to)
  {
    if (!is_dir($to)) {
      if (function_exists('wp_mkdir_p')) {
        wp_mkdir_p($to);
      } else {
        @mkdir($to, 0755, true);
      }
    }
    foreach (scandir($from) ?: [] as $name) {
      if ($name === '.' || $name === '..') {
        continue;
      }
      if (!self::movePath($from . '/' . $name, $to . '/' . $name)) {
        return false;
      }
    }
    return true;
  }

  /**
   * @param array<string,string> $pathMap
   * @param array<string,string> $fileRename
   */
  protected static function rewriteGuardedStateFiles($destRoot, array $pathMap, array $fileRename)
  {
    foreach (self::listRelativeFiles($destRoot) as $rel) {
      $base = basename($rel);
      if (!in_array($base, ['state.php', 'state.json', 'relogin.php', 'relogin.json'], true)) {
        continue;
      }
      $path = rtrim(self::normalizePath($destRoot), '/') . '/' . $rel;
      $decoded = self::readJsonFile($path);
      if (!is_array($decoded)) {
        continue;
      }
      self::writeJsonFile($path, self::rewriteState($decoded, $pathMap, $fileRename));
    }
  }

  /**
   * @param string[] $legacyFiles     Top-level file names in the old directory.
   * @param string[] $tmpChildren     Names directly inside the old tmp/ directory.
   * @param array<int,array{id:int,name:string,file_name:string}> $rows
   * @return array{archive_moves:array,work_moves:array,db_updates:array,delete_relative:array,sidecars:array}
   */
  public static function planMigration(array $legacyFiles, array $tmpChildren, array $rows, callable $archiveRandom, callable $workToken)
  {
    $rowsByFile = [];
    foreach ($rows as $row) {
      if (!isset($row['file_name'], $row['id'])) {
        continue;
      }
      $rowsByFile[(string) $row['file_name']] = $row;
    }

    $zipBases = [];
    foreach ($legacyFiles as $name) {
      $name = (string) $name;
      if (substr($name, -8) === '.zip.tmp') {
        $zipBases[substr($name, 0, -4)] = true;
      } elseif (substr($name, -4) === '.zip') {
        $zipBases[$name] = true;
      }
    }

    $archiveMoves = [];
    $db = [];
    foreach (array_keys($zipBases) as $zipName) {
      $random = (string) call_user_func($archiveRandom);
      $row = isset($rowsByFile[$zipName]) ? $rowsByFile[$zipName] : null;
      $label = $row && isset($row['name']) && $row['name'] !== '' ? (string) $row['name'] : (string) pathinfo($zipName, PATHINFO_FILENAME);
      $newName = self::buildArchiveFileName($label, $random);
      $backupId = $row ? (int) $row['id'] : 0;

      if (in_array($zipName, $legacyFiles, true)) {
        $archiveMoves[] = [
          'from' => $zipName,
          'to' => $newName,
          'backup_id' => $backupId,
          'old_file_name' => $zipName,
        ];
      }
      $tmpName = $zipName . '.tmp';
      if (in_array($tmpName, $legacyFiles, true)) {
        $archiveMoves[] = [
          'from' => $tmpName,
          'to' => self::partialArchiveName($newName),
          'backup_id' => $backupId,
          'old_file_name' => $zipName,
        ];
      }
      if ($backupId > 0) {
        $db[$backupId] = [
          'id' => $backupId,
          'file_name' => $newName,
        ];
      }
    }

    $grouped = [];
    $delete = [];
    foreach ($tmpChildren as $child) {
      $child = (string) $child;
      if (preg_match('/^restore_(\d+)$/', $child, $matches)) {
        $grouped[(int) $matches[1]]['restore'] = $child;
      } elseif (preg_match('/^\d+$/', $child)) {
        $grouped[(int) $child]['backup'] = $child;
      } else {
        $delete[] = 'tmp/' . $child;
      }
    }

    $workMoves = [];
    foreach ($grouped as $id => $kinds) {
      if (isset($kinds['backup']) && isset($kinds['restore'])) {
        // The numbered directory is the finished job's leftover state.
        $delete[] = 'tmp/' . $kinds['backup'];
        unset($kinds['backup']);
      }
      $child = isset($kinds['restore']) ? $kinds['restore'] : $kinds['backup'];
      $token = (string) call_user_func($workToken);
      if (strlen($token) < self::MIN_RANDOM_CHARS || !preg_match('/^[A-Za-z0-9]+$/', $token)) {
        throw new \InvalidArgumentException('Work directory names need at least ' . self::MIN_RANDOM_CHARS . ' random characters.');
      }
      if ($token === (string) $id || $token === $child) {
        throw new \InvalidArgumentException('Work directory name must not be the backup id.');
      }
      $workMoves[] = [
        'from' => 'tmp/' . $child,
        'token' => $token,
        'backup_id' => (int) $id,
      ];
      if (!isset($db[$id])) {
        $db[$id] = ['id' => (int) $id];
      }
      $db[$id]['work_token'] = $token;
    }

    $sidecars = [];
    foreach (['relogin.json', 'restore.maintenance'] as $sidecar) {
      if (in_array($sidecar, $legacyFiles, true)) {
        $sidecars[] = $sidecar;
      }
    }

    return [
      'archive_moves' => $archiveMoves,
      'work_moves' => $workMoves,
      'db_updates' => array_values($db),
      'delete_relative' => $delete,
      'sidecars' => $sidecars,
    ];
  }

  /**
   * Rewrite absolute paths and archive names stored inside a job state file.
   *
   * @param array<string,string> $pathMap    old path prefix or full path => new
   * @param array<string,string> $fileRename exact string => replacement (basenames)
   */
  public static function rewriteState(array $state, array $pathMap, array $fileRename)
  {
    $out = [];
    foreach ($state as $key => $value) {
      if (is_array($value)) {
        $out[$key] = self::rewriteState($value, $pathMap, $fileRename);
        continue;
      }
      if (!is_string($value)) {
        $out[$key] = $value;
        continue;
      }
      if (isset($fileRename[$value])) {
        $out[$key] = $fileRename[$value];
        continue;
      }
      $out[$key] = $pathMap ? strtr($value, $pathMap) : $value;
    }
    return $out;
  }

  public static function safeBasename($fileName)
  {
    $name = basename(str_replace('\\', '/', (string) $fileName));
    if ($name === '' || $name === '.' || $name === '..') {
      return '';
    }
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $name)) {
      return '';
    }
    return $name;
  }

  /**
   * Create the storage directory (and its guards) and return it with a trailing slash.
   */
  public static function ensure()
  {
    $root = self::root();
    self::protectDirectory($root);
    self::protectDirectory($root . 'archives');
    self::protectDirectory($root . 'tmp');
    if (defined('SNAPSHOTIFY_UPLOAD_DIR')) {
      $legacy = trailingslashit(self::normalizePath(SNAPSHOTIFY_UPLOAD_DIR));
      if (rtrim($legacy, '/') !== rtrim(self::normalizePath($root), '/')) {
        self::protectDirectory(SNAPSHOTIFY_UPLOAD_DIR);
      }
    }
    return $root;
  }

  public static function root()
  {
    if (self::$cachedRoot !== null && is_dir(self::$cachedRoot)) {
      return self::$cachedRoot;
    }

    self::createTable();
    $secret = self::currentSecret();
    $row = self::readLocator();
    // Reuse the saved directory when this request can read it. A later request
    // may run as a different user than the one that created the directory
    // (wp-cli versus the web server) and only needs to read archives.
    if ($row && is_string($row->directory) && $row->directory !== '' && is_dir($row->directory) && is_readable($row->directory)) {
      $saved = trailingslashit(self::normalizePath($row->directory));
      $webServed = self::isWebServedPath($saved, self::webRoots());
      if (!$webServed || strpos(rtrim($saved, '/'), $secret) !== false) {
        self::$cachedRoot = $saved;
        return $saved;
      }
    }

    $dir = self::resolveDirectory($secret);
    self::writeLocator($secret, untrailingslashit($dir));
    self::$cachedRoot = $dir;
    return $dir;
  }

  public static function archivesDir()
  {
    return self::root() . 'archives/';
  }

  public static function tmpRoot()
  {
    return self::root() . 'tmp/';
  }

  public static function archivePath($fileName)
  {
    $name = self::safeBasename($fileName);
    if ($name === '') {
      return self::archivesDir();
    }
    return self::archivesDir() . $name;
  }

  /**
   * Real path of a finished archive, or null when it is missing or outside the archives directory.
   */
  public static function resolveArchivePath($fileName)
  {
    $name = self::safeBasename($fileName);
    if ($name === '' || !self::isStoredArchiveName($name)) {
      return null;
    }
    $dir = self::archivesDir();
    if (!is_dir($dir)) {
      return null;
    }
    $base = realpath($dir);
    $path = realpath($dir . $name);
    if ($base === false || $path === false || !is_file($path) || !is_readable($path)) {
      return null;
    }
    $baseNorm = rtrim(self::normalizePath($base), '/');
    $pathNorm = self::normalizePath($path);
    if (strpos($pathNorm, $baseNorm . '/') !== 0) {
      return null;
    }
    return $path;
  }

  public static function assignWorkDir($backupId)
  {
    self::ensure();
    $token = self::randomToken(self::MIN_RANDOM_CHARS);
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Stores the random job directory on the plugin's backup row.
    $wpdb->update(Backuper::tableName(), ['work_token' => $token], ['id' => (int) $backupId], ['%s'], ['%d']);
    $dir = self::tmpRoot() . $token . '/';
    wp_mkdir_p($dir);
    return $dir;
  }

  public static function workTokenFor($backupId)
  {
    global $wpdb;
    $table = Backuper::tableName();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the random job directory token from the plugin's backup row.
    $token = $wpdb->get_var($wpdb->prepare('SELECT work_token FROM %i WHERE id = %d', $table, (int) $backupId));
    $token = is_string($token) ? $token : '';
    if ($token === '' || !preg_match('/^[A-Za-z0-9]{32,}$/', $token)) {
      return '';
    }
    return $token;
  }

  public static function workDir($backupId)
  {
    $token = self::workTokenFor($backupId);
    if ($token === '') {
      return self::tmpRoot();
    }
    return self::tmpRoot() . $token . '/';
  }

  public static function statePath($backupId)
  {
    $token = self::workTokenFor($backupId);
    if ($token === '') {
      return '';
    }
    $dir = self::tmpRoot() . $token . '/';
    if (is_file($dir . self::STATE_BASENAME) || !is_file($dir . 'state.json')) {
      return $dir . self::STATE_BASENAME;
    }
    return $dir . 'state.json';
  }

  /**
   * Move archives and job state out of the historical public directory, then
   * into a directory outside the web root when one is writable, and rename
   * stored files to the guarded form. Runs once per layout version.
   */
  public static function maybeMigrate()
  {
    if (get_option(self::LAYOUT_OPTION) === self::LAYOUT_VERSION) {
      return;
    }
    if (get_transient('snapshotify_storage_migrating')) {
      return;
    }
    set_transient('snapshotify_storage_migrating', 1, 2 * MINUTE_IN_SECONDS);

    try {
      self::ensure();
      if (defined('SNAPSHOTIFY_UPLOAD_DIR') && is_dir(SNAPSHOTIFY_UPLOAD_DIR)) {
        $legacy = rtrim(self::normalizePath(SNAPSHOTIFY_UPLOAD_DIR), '/');
        $current = rtrim(self::normalizePath(self::root()), '/');
        if ($legacy !== $current) {
          $moved = self::migrateLegacyDirectory(SNAPSHOTIFY_UPLOAD_DIR);
          if (!$moved) {
            return;
          }
        }
        self::protectDirectory(SNAPSHOTIFY_UPLOAD_DIR);
      }
      if (!self::relocateUploadsFallback()) {
        $plan = self::migrateDirectory(self::root(), self::root());
        if ($plan === false) {
          return;
        }
        self::renameBackupFileNames($plan['db_updates']);
      }
      update_option(self::LAYOUT_OPTION, self::LAYOUT_VERSION);
    } finally {
      delete_transient('snapshotify_storage_migrating');
    }
  }

  /**
   * When the saved directory is the uploads fallback and a directory outside
   * ABSPATH and the uploads basedir is writable, move archives and state there.
   *
   * @return bool True when a move was performed.
   */
  protected static function relocateUploadsFallback()
  {
    $current = self::root();
    $secret = self::currentSecret();
    $preferred = self::resolveDirectory($secret);
    $currentReal = realpath(rtrim($current, '/'));
    $preferredReal = realpath(rtrim($preferred, '/'));
    $currentNorm = rtrim(self::normalizePath($currentReal ?: $current), '/');
    $preferredNorm = rtrim(self::normalizePath($preferredReal ?: $preferred), '/');
    $uploadsNorm = self::uploadsBaseReal();
    $inUploads = $uploadsNorm !== '' && self::isInsideRoot($currentNorm, $uploadsNorm);
    $preferredOutside = $preferredNorm !== '' && !self::isInsideRoot($preferredNorm, $uploadsNorm) && self::isAcceptableStorageReal($preferredNorm, self::abspathReal(), $uploadsNorm);
    if (!$inUploads || !$preferredOutside || $preferredNorm === $currentNorm) {
      return false;
    }
    $plan = self::migrateDirectory($currentNorm, $preferredNorm);
    if ($plan === false) {
      return false;
    }
    self::writeLocator($secret, $preferredNorm);
    self::$cachedRoot = self::withSlash($preferredNorm);
    self::renameBackupFileNames($plan['db_updates']);
    self::protectDirectory(self::$cachedRoot);
    self::protectDirectory(self::$cachedRoot . 'archives');
    self::protectDirectory(self::$cachedRoot . 'tmp');
    return true;
  }

  public static function resetRuntimeCache()
  {
    self::$cachedRoot = null;
    self::$tableReady = false;
  }

  /**
   * @param string[] $webRoots
   */
  public static function webRoots()
  {
    $roots = [];
    if (defined('ABSPATH')) {
      $roots[] = ABSPATH;
    }
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
      $roots[] = (string) $_SERVER['DOCUMENT_ROOT'];
    }
    $normalized = [];
    foreach ($roots as $root) {
      $real = realpath($root);
      $normalized[] = rtrim(self::normalizePath($real ?: $root), '/');
    }
    return array_values(array_unique(array_filter($normalized)));
  }

  protected static function resolveDirectory($secret)
  {
    $abspath = defined('ABSPATH') ? ABSPATH : '';
    $basedir = self::uploadsBasedir();
    $candidates = self::orderedStorageCandidates($abspath, $secret, self::configuredStorageDirs());
    $abspathReal = self::abspathReal();
    $uploadsReal = self::uploadsBaseReal();
    $fallback = $basedir !== '' ? self::uploadsFallbackDir($basedir, $secret) : '';
    foreach ($candidates as $candidate) {
      $logical = rtrim(self::normalizePath($candidate), '/');
      if ($logical === '' || self::isInsideRoot($logical, rtrim(self::normalizePath($abspath), '/')) || ($uploadsReal !== '' && self::isInsideRoot($logical, $uploadsReal))) {
        continue;
      }
      $existed = is_dir($logical);
      if (!self::canUseDirectory($logical)) {
        continue;
      }
      $real = realpath($logical);
      $realNorm = $real ? rtrim(self::normalizePath($real), '/') : '';
      $chosen = self::chooseStorageDir([['writable' => true, 'real' => $realNorm]], $abspathReal, $uploadsReal, '');
      if ($realNorm !== '' && rtrim($chosen, '/') === $realNorm) {
        return self::withSlash($realNorm);
      }
      if (!$existed) {
        self::deleteTree($logical);
      }
    }

    $chosen = $fallback;
    $chosenDir = rtrim($chosen, '/');
    if ($chosenDir === '' || !self::canUseDirectory($chosenDir)) {
      throw new \RuntimeException('Cannot create backup storage directory.');
    }
    $real = realpath($chosenDir);
    return trailingslashit(self::normalizePath($real ?: $chosen));
  }

  /**
   * @return string[]
   */
  public static function configuredStorageDirs()
  {
    $dirs = [];
    if (defined('SNAPSHOTIFY_STORAGE_DIR')) {
      $value = constant('SNAPSHOTIFY_STORAGE_DIR');
      if (is_string($value) && $value !== '') {
        $dirs[] = $value;
      }
    }
    if (function_exists('apply_filters')) {
      $filtered = apply_filters('snapshotify_storage_dir', '');
      if (is_string($filtered) && $filtered !== '' && !in_array($filtered, $dirs, true)) {
        $dirs[] = $filtered;
      }
    }
    return $dirs;
  }

  protected static function uploadsBasedir()
  {
    if (!function_exists('wp_upload_dir')) {
      return '';
    }
    $uploads = wp_upload_dir();
    return isset($uploads['basedir']) ? (string) $uploads['basedir'] : '';
  }

  protected static function abspathReal()
  {
    if (!defined('ABSPATH')) {
      return '';
    }
    $real = realpath(ABSPATH);
    return rtrim(self::normalizePath($real ?: ABSPATH), '/');
  }

  protected static function uploadsBaseReal()
  {
    $basedir = self::uploadsBasedir();
    if ($basedir === '') {
      return '';
    }
    $real = realpath($basedir);
    return rtrim(self::normalizePath($real ?: $basedir), '/');
  }

  protected static function canUseDirectory($dir)
  {
    $dir = rtrim(self::normalizePath($dir), '/');
    if ($dir === '' || $dir === '.' || $dir === '/') {
      return false;
    }
    if (function_exists('wp_mkdir_p')) {
      if (!wp_mkdir_p($dir)) {
        return false;
      }
    } elseif (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
      return false;
    }
    $probe = $dir . '/.probe-' . self::randomToken(self::MIN_RANDOM_CHARS);
    $written = @file_put_contents($probe, '1');
    if ($written === false) {
      return false;
    }
    @unlink($probe);
    return is_writable($dir);
  }

  public static function protectDirectory($dir)
  {
    $dir = trailingslashit(self::normalizePath($dir));
    if (function_exists('wp_mkdir_p')) {
      if (!wp_mkdir_p($dir)) {
        return false;
      }
    } elseif (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
      return false;
    }
    foreach (self::guardFiles() as $name => $contents) {
      self::writeGuardFile($dir . $name, $contents);
    }
    return true;
  }

  protected static function writeGuardFile($path, $contents)
  {
    $current = is_file($path) ? (string) @file_get_contents($path) : null;
    if ($current === $contents) {
      return true;
    }
    if (class_exists(Utils::class)) {
      if (Utils::putContent($path, $contents)) {
        return true;
      }
    }
    return @file_put_contents($path, $contents) !== false;
  }

  public static function createTable()
  {
    if (self::$tableReady) {
      return;
    }
    global $wpdb;
    $table = $wpdb->prefix . self::TABLE;
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE $table (
      id TINYINT UNSIGNED NOT NULL,
      secret VARCHAR(128) NOT NULL DEFAULT '',
      directory TEXT NOT NULL,
      PRIMARY KEY  (id)
    ) $charset;";

    $upgrade = path_join(ABSPATH, 'wp-admin/includes/upgrade.php');
    if (file_exists($upgrade)) {
      require_once $upgrade;
    }
    if (function_exists('dbDelta')) {
      dbDelta($sql);
    }
    self::$tableReady = true;
  }

  protected static function readLocator()
  {
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb)) {
      return null;
    }
    $table = $wpdb->prefix . self::TABLE;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin storage locator table.
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
    if ($found !== $table) {
      return null;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single-row storage locator.
    return $wpdb->get_row($wpdb->prepare('SELECT secret, directory FROM %i WHERE id = %d', $table, 1));
  }

  protected static function writeLocator($secret, $directory)
  {
    global $wpdb;
    $table = $wpdb->prefix . self::TABLE;
    self::createTable();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes the single storage locator row.
    $wpdb->replace(
      $table,
      [
        'id' => 1,
        'secret' => $secret,
        'directory' => $directory,
      ],
      ['%d', '%s', '%s'],
    );
    if (function_exists('update_option') && get_option(self::SECRET_OPTION) !== $secret) {
      update_option(self::SECRET_OPTION, $secret);
    }
  }

  protected static function currentSecret()
  {
    $row = self::readLocator();
    if ($row && self::isValidSecret($row->secret)) {
      if (function_exists('get_option') && get_option(self::SECRET_OPTION) !== $row->secret) {
        update_option(self::SECRET_OPTION, $row->secret);
      }
      return $row->secret;
    }
    $opt = function_exists('get_option') ? get_option(self::SECRET_OPTION, '') : '';
    if (self::isValidSecret($opt)) {
      return $opt;
    }
    $secret = self::randomToken(self::SECRET_LENGTH);
    if (function_exists('update_option')) {
      update_option(self::SECRET_OPTION, $secret);
    }
    return $secret;
  }

  /**
   * @return bool False when a file could not be moved and the caller should retry.
   */
  public static function migrateLegacyDirectory($legacyDir)
  {
    $legacyDir = trailingslashit(self::normalizePath($legacyDir));
    if (!is_dir($legacyDir)) {
      return true;
    }

    $files = [];
    $tmpChildren = [];
    foreach (scandir($legacyDir) ?: [] as $name) {
      if ($name === '.' || $name === '..') {
        continue;
      }
      if ($name === 'tmp' && is_dir($legacyDir . 'tmp')) {
        foreach (scandir($legacyDir . 'tmp') ?: [] as $child) {
          if ($child === '.' || $child === '..') {
            continue;
          }
          $tmpChildren[] = $child;
        }
        continue;
      }
      if (is_file($legacyDir . $name)) {
        $files[] = $name;
      }
    }

    $rows = self::backupRows();
    $plan = self::planMigration($files, $tmpChildren, $rows, [__CLASS__, 'randomToken'], [__CLASS__, 'randomToken']);
    return self::applyMigrationPlan($legacyDir, $plan);
  }

  /**
   * @return array<int,array{id:int,name:string,file_name:string}>
   */
  protected static function backupRows()
  {
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb)) {
      return [];
    }
    $table = Backuper::tableName();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads backup rows so migrated archives keep their records.
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
    if ($found !== $table) {
      return [];
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads backup rows so migrated archives keep their records.
    $dbRows = $wpdb->get_results($wpdb->prepare('SELECT id, name, file_name FROM %i', $table), ARRAY_A);
    $rows = [];
    foreach ($dbRows ?: [] as $row) {
      $rows[] = [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'file_name' => (string) $row['file_name'],
      ];
    }
    return $rows;
  }

  /**
   * @param array{archive_moves:array,work_moves:array,db_updates:array,delete_relative:array,sidecars:array} $plan
   */
  protected static function applyMigrationPlan($legacyDir, array $plan)
  {
    $root = self::root();
    $archives = $root . 'archives/';
    wp_mkdir_p($archives);
    wp_mkdir_p($root . 'tmp');

    $newNameById = [];
    $oldNameById = [];
    $failed = false;

    foreach ($plan['archive_moves'] as $move) {
      $from = $legacyDir . $move['from'];
      $to = $archives . $move['to'];
      if (!is_file($from)) {
        continue;
      }
      if (!self::movePath($from, $to)) {
        $failed = true;
        continue;
      }
      $id = (int) $move['backup_id'];
      $finalTo = (string) $move['to'];
      if (substr($finalTo, -8) === '.bin.php') {
        continue;
      }
      if (substr($finalTo, -8) === '.zip.tmp') {
        $finalTo = substr($finalTo, 0, -4);
      }
      if ($id > 0 && (substr($finalTo, -8) === '.zip.php' || substr($finalTo, -4) === '.zip')) {
        $newNameById[$id] = $finalTo;
        $oldNameById[$id] = (string) $move['old_file_name'];
        self::updateBackupRow($id, ['file_name' => $finalTo]);
      }
    }

    foreach ($plan['work_moves'] as $move) {
      $from = $legacyDir . $move['from'];
      if (!file_exists($from)) {
        continue;
      }
      $dest = $root . 'tmp/' . $move['token'];
      if (!self::movePath($from, $dest)) {
        $failed = true;
        continue;
      }
      $id = (int) $move['backup_id'];
      if (!isset($newNameById[$id])) {
        $renamed = self::renameFromState($dest);
        if ($renamed) {
          $oldNameById[$id] = $renamed['old'];
          $newNameById[$id] = $renamed['new'];
          self::updateBackupRow($id, ['file_name' => $renamed['new']]);
        }
      }
      self::updateBackupRow($id, ['work_token' => $move['token']]);
      self::rewriteMovedState(
        $legacyDir,
        $from,
        $dest,
        isset($oldNameById[$id]) ? $oldNameById[$id] : '',
        isset($newNameById[$id]) ? $newNameById[$id] : '',
        $archives,
      );
    }

    if ($failed) {
      return false;
    }

    foreach ($plan['delete_relative'] as $relative) {
      $path = $legacyDir . $relative;
      if (is_dir($path) && !is_link($path)) {
        self::deleteTree($path);
      } elseif (is_file($path)) {
        @unlink($path);
      }
    }

    if (is_dir($legacyDir . 'tmp')) {
      self::deleteTree($legacyDir . 'tmp');
    }

    foreach ($plan['sidecars'] as $name) {
      $from = $legacyDir . $name;
      if (is_file($from)) {
        self::movePath($from, $root . $name);
      }
    }

    foreach (scandir($legacyDir) ?: [] as $name) {
      if ($name === '.' || $name === '..') {
        continue;
      }
      if (!is_file($legacyDir . $name)) {
        continue;
      }
      if (preg_match('/\.(sql|json|tmp)$/i', $name)) {
        @unlink($legacyDir . $name);
      }
    }

    return true;
  }

  /**
   * When a job has not written its zip yet, the name still lives only in state.json.
   *
   * @return array{old:string,new:string}|null
   */
  protected static function renameFromState($dest)
  {
    $statePath = self::existingStateFile($dest);
    if ($statePath === '' || !is_file($statePath)) {
      return null;
    }
    $state = self::readJsonFile($statePath);
    if (!is_array($state) || empty($state['file_name']) || !is_string($state['file_name'])) {
      return null;
    }
    $old = $state['file_name'];
    if (preg_match('/-[A-Za-z0-9]{32,}\.zip(\.php)?$/', $old)) {
      if (substr($old, -8) === '.zip.php') {
        return null;
      }
      return [
        'old' => $old,
        'new' => $old . '.php',
      ];
    }
    $label = isset($state['name']) ? (string) $state['name'] : (string) pathinfo($old, PATHINFO_FILENAME);
    return [
      'old' => $old,
      'new' => self::generateArchiveFileName($label),
    ];
  }

  /**
   * @param array<string,string> $data
   */
  protected static function updateBackupRow($id, array $data)
  {
    if ($id < 1 || !$data) {
      return;
    }
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb)) {
      return;
    }
    $format = array_fill(0, count($data), '%s');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Points a backup record at its moved archive or job directory.
    $wpdb->update(Backuper::tableName(), $data, ['id' => (int) $id], $format, ['%d']);
  }

  protected static function rewriteMovedState($legacyDir, $fromLogical, $dest, $oldFileName, $newFileName, $archives)
  {
    $statePath = self::existingStateFile($dest);
    if ($statePath === '' || !is_file($statePath)) {
      return;
    }
    $decoded = self::readJsonFile($statePath);
    if (!is_array($decoded)) {
      return;
    }

    $pathMap = [];
    $oldWork = trailingslashit(self::normalizePath($fromLogical));
    $newWork = trailingslashit(self::normalizePath($dest));
    if ($oldWork !== '/' && $oldWork !== $newWork) {
      $pathMap[$oldWork] = $newWork;
    }
    $fileRename = [];
    if ($oldFileName !== '' && $newFileName !== '') {
      $fileRename[$oldFileName] = $newFileName;
      $legacy = trailingslashit(self::normalizePath($legacyDir));
      $pathMap[$legacy . $oldFileName . '.tmp'] = $archives . self::partialArchiveName($newFileName);
      $pathMap[$legacy . $oldFileName] = $archives . $newFileName;
    }

    $rewritten = self::rewriteState($decoded, $pathMap, $fileRename);
    self::writeJsonFile($statePath, $rewritten);
  }

  protected static function existingStateFile($dir)
  {
    $dir = rtrim(self::normalizePath($dir), '/');
    if (is_file($dir . '/' . self::STATE_BASENAME)) {
      return $dir . '/' . self::STATE_BASENAME;
    }
    if (is_file($dir . '/state.json')) {
      return $dir . '/state.json';
    }
    return '';
  }

  /**
   * @param array<int,array{file_name:string,new_file_name:string}> $updates
   */
  protected static function renameBackupFileNames(array $updates)
  {
    foreach ($updates as $update) {
      $old = isset($update['file_name']) ? (string) $update['file_name'] : '';
      $new = isset($update['new_file_name']) ? (string) $update['new_file_name'] : '';
      if ($old === '' || $new === '' || $old === $new) {
        continue;
      }
      self::updateBackupFileName($old, $new);
    }
  }

  protected static function updateBackupFileName($old, $new)
  {
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb)) {
      return;
    }
    $table = Backuper::tableName();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Points backup rows at renamed archive files.
    $wpdb->update($table, ['file_name' => $new], ['file_name' => $old], ['%s'], ['%s']);
  }

  protected static function movePath($from, $to)
  {
    $parent = dirname($to);
    if (!is_dir($parent)) {
      if (function_exists('wp_mkdir_p')) {
        wp_mkdir_p($parent);
      } else {
        @mkdir($parent, 0755, true);
      }
    }
    if (@rename($from, $to)) {
      return true;
    }
    if (is_dir($from)) {
      self::copyTree($from, $to);
      if (!is_dir($to)) {
        return false;
      }
      self::deleteTree($from);
      return true;
    }
    if (@copy($from, $to)) {
      @unlink($from);
      return true;
    }
    return false;
  }

  protected static function copyTree($from, $to)
  {
    if (!is_dir($to)) {
      @mkdir($to, 0755, true);
    }
    foreach (scandir($from) ?: [] as $item) {
      if ($item === '.' || $item === '..') {
        continue;
      }
      $src = $from . '/' . $item;
      $dst = $to . '/' . $item;
      if (is_dir($src) && !is_link($src)) {
        self::copyTree($src, $dst);
      } else {
        @copy($src, $dst);
      }
    }
  }

  public static function deleteTree($dir)
  {
    if (is_file($dir) || is_link($dir)) {
      @unlink($dir);
      return;
    }
    if (!is_dir($dir)) {
      return;
    }
    foreach (scandir($dir) ?: [] as $item) {
      if ($item === '.' || $item === '..') {
        continue;
      }
      $path = $dir . '/' . $item;
      if (is_dir($path) && !is_link($path)) {
        self::deleteTree($path);
      } else {
        @unlink($path);
      }
    }
    @rmdir($dir);
  }
}
