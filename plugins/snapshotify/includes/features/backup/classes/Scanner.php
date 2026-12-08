<?php

namespace DaftPlug\Snapshotify\Features\Backup;

use DaftPlug\Snapshotify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * File scanner.
 *
 * Walks the WordPress install and writes a list of file paths (one per line,
 * relative to ABSPATH) to an output file. Honors exclusion flags:
 *   - excludeCore:         skip WP core / root files (see scope note below)
 *   - excludeMediaLibrary: skip wp-content/uploads
 *   - excludePlugins:      skip wp-content/plugins
 *   - excludeThemes:       skip wp-content/themes
 *
 * excludeCore picks the walk scope — it's the one exclusion that changes
 * *where* we walk rather than what we prune out of the walk:
 *   - excludeCore ON:  wp-content only. Core is re-downloadable, so a partial
 *                      backup restored onto a live WordPress can skip it.
 *                      This is the default for a non-full-site backup.
 *   - excludeCore OFF: the whole ABSPATH tree — core, root drop-ins,
 *                      mu-plugins, and any loose files vendors or hosts left
 *                      at the root. The "snapshot the entire site" mode, so
 *                      the restore lands a working site on a host that has
 *                      nothing on it yet.
 *
 * The other exclusions apply identically in both scopes, so "full site but
 * skip my 40GB media library" is expressible.
 *
 * Always skips: the snapshotify backup directory itself, common cache dirs,
 * .git, node_modules, and dotfiles in the root.
 *
 * Resumable via state:
 *   {
 *     'queue'     => ['/abs/path/dir', ...]  // dirs left to scan
 *     'count'     => 1234                    // files written so far
 *     'completed' => false
 *   }
 */
class Scanner
{
  // Directory basenames skipped anywhere in the tree (cache, dev artifacts).
  const SKIP_DIR_NAMES = [
    // Dev / VCS
    '.git',
    '.svn',
    '.hg',
    '.idea',
    '.vscode',
    'node_modules',
    'bower_components',
    // OS junk
    '.Trashes',
    '.Spotlight-V100',
    '.fseventsd',
  ];

  // File basenames skipped anywhere.
  const SKIP_FILE_NAMES = ['.DS_Store', 'Thumbs.db', 'desktop.ini', 'error_log', 'debug.log', '.htpasswd'];

  // File extensions skipped anywhere.
  const SKIP_EXTENSIONS = ['log', 'tmp', 'temp', 'swp', 'swo'];

  // Absolute (or wp-content-relative) paths always skipped.
  // Covers caches, other backup plugins, transient dirs.
  const SKIP_CONTENT_REL = [
    // Caches
    'cache',
    'w3tc-cache',
    'w3tc-config',
    'wp-rocket-config',
    'wp-fastest-cache',
    'autoptimize_cache',
    'breeze',
    'cache-enabler',
    'litespeed',
    'lscache',
    'sg-cachepress',
    'et-cache',
    'hyper-cache',
    'cachify',
    'object-cache',
    'cml',
    // Other backup plugins
    'ai1wm-backups',
    'wp-staging',
    'updraft',
    'updraftplus',
    'backups-dup-pro',
    'backupbuddy_backups',
    'backwpup',
    'wpvividbackups',
    'backup-guard',
    'smush-webp',
    'smush-avif',
    'backup',
    'backups',
    'duplicator',
    // Upgrade / temp
    'upgrade',
    'upgrade-temp-backup',
    // Elementor's compiled CSS. Regenerated on demand, and every file embeds
    // absolute URLs for the site it was built on — so carrying it to another
    // domain ships stale stylesheets that override the migrated content until
    // each page is re-saved. The restore clears the matching post meta.
    'uploads/elementor/css',
  ];

  // Drop-ins at the wp-content root that are bound to the host environment and
  // must never travel between sites. object-cache.php / db.php load on EVERY
  // request before plugins; advanced-cache.php loads when WP_CACHE is on;
  // sunrise.php on multisite. They expect server services (Redis/Memcached) and
  // wp-config constants the target doesn't have — restoring one from another
  // site takes the whole site down (e.g. "Error establishing a Redis
  // connection"). Treated like wp-config.php: the target keeps its own.
  const SKIP_CONTENT_FILES = ['object-cache.php', 'advanced-cache.php', 'db.php', 'sunrise.php'];

  // Files at the WordPress ROOT that belong to the server, not the site. Only
  // reachable in full-site scope (the wp-content walk never sees them).
  //
  // These are the reason a "complete" backup can be less restorable than a
  // narrower one. .user.ini is the worst offender: security plugins write an
  // auto_prepend_file line into it pointing at an ABSOLUTE path on the source
  // host (Wordfence → wordfence-waf.php). Carry that to another server and PHP
  // tries to require a path that doesn't exist on EVERY request, before
  // WordPress boots — the whole site is a fatal error with no admin to fix it
  // from. Same story for php.ini and web.config.
  //
  // .maintenance would drop the target into maintenance mode on arrival.
  //
  // This is what All-in-One WP Migration gets right by construction: it
  // enumerates WP_CONTENT_DIR only, so no root file ever enters the archive.
  // wp-config.php is here for the same reason, plus it holds DB credentials.
  // Root .htaccess is deliberately NOT in this list — it stays in the archive
  // for manual reference, and the restore already refuses to write it.
  const SKIP_ROOT_FILES = ['wp-config.php', '.user.ini', 'php.ini', '.php.ini', 'web.config', 'wordfence-waf.php', '.maintenance'];

  protected $listPath;
  protected $exclusions;
  protected $fullSite;
  protected $skipPaths;

  public function __construct($listPath, array $exclusions = [])
  {
    $this->listPath = $listPath;
    $this->exclusions = $exclusions;
    // Scope is derived from the exclusions rather than passed separately, so
    // there is exactly one source of truth for "does this archive hold core".
    $this->fullSite = empty($exclusions['excludeCore']);

    $contentDir = wp_normalize_path(WP_CONTENT_DIR);
    $skip = [wp_normalize_path(rtrim(SNAPSHOTIFY_UPLOAD_DIR, '/\\'))];
    if (class_exists(Storage::class)) {
      $storageRoot = Storage::root();
      if ($storageRoot !== '') {
        $skip[] = wp_normalize_path(rtrim($storageRoot, '/\\'));
      }
    }

    // Full-site walks the WP root, so server-owned files now sit in the
    // scanner's path. Keep them out by name — see SKIP_ROOT_FILES for why each
    // one would break the site it's restored onto.
    if ($this->fullSite) {
      $absRoot = wp_normalize_path(untrailingslashit(ABSPATH));
      foreach (self::SKIP_ROOT_FILES as $file) {
        $skip[] = $absRoot . '/' . $file;
      }
    }

    foreach (self::SKIP_CONTENT_REL as $rel) {
      $skip[] = $contentDir . '/' . $rel;
    }

    // Skip host-bound drop-ins, but only at the wp-content root (exact path),
    // so a plugin/theme that legitimately ships a file named db.php deeper in
    // the tree is still backed up.
    foreach (self::SKIP_CONTENT_FILES as $file) {
      $skip[] = $contentDir . '/' . $file;
    }

    if (!empty($exclusions['excludeMediaLibrary'])) {
      // Skip both the conventional location and the real (possibly relocated)
      // uploads basedir — sites using the UPLOADS constant or upload_path
      // option keep media somewhere else.
      $skip[] = $contentDir . '/uploads';
      $uploadsDir = self::uploadsBaseDir();
      if ($uploadsDir !== '') {
        $skip[] = $uploadsDir;
      }
    }
    if (!empty($exclusions['excludePlugins'])) {
      $skip[] = $contentDir . '/plugins';
    }
    if (!empty($exclusions['excludeThemes'])) {
      $skip[] = $contentDir . '/themes';
    }

    $this->skipPaths = array_map('strtolower', $skip);
  }

  public function initState()
  {
    $absRoot = wp_normalize_path(untrailingslashit(ABSPATH));
    $contentDir = wp_normalize_path(untrailingslashit(WP_CONTENT_DIR));

    if (!Utils::ensureDir(dirname($this->listPath))) {
      throw new \RuntimeException('Cannot create scanner list directory: ' . esc_html(dirname($this->listPath)));
    }

    if ($this->fullSite) {
      // Walk the WP root itself: core, root drop-ins, and whatever else lives
      // there all end up in the list, wp-content included (it's a child). No
      // singleton pre-pass here — the walk finds .htaccess on its own, and
      // writing it twice would duplicate the entry in the archive.
      Storage::writeGuarded($this->listPath, '');

      $queue = [];
      if (is_dir($absRoot) && !$this->shouldSkip($absRoot)) {
        $queue[] = $absRoot;
      }
      // Installs that move wp-content outside the WP root aren't covered by
      // the root walk — queue it the same way the wp-content-only scope does.
      if (is_dir($contentDir) && strpos($contentDir . '/', $absRoot . '/') !== 0 && !$this->shouldSkip($contentDir)) {
        $queue[] = $contentDir;
      }

      return [
        'queue' => $queue,
        'count' => 0,
        'completed' => empty($queue),
      ];
    }

    // Singleton files at the WP root we include when present. These get written
    // straight to the list now so we don't need to walk ABSPATH.
    //
    // wp-config.php is deliberately NOT backed up: it holds the DB credentials
    // and secret salts, so shipping it inside a downloadable archive is a
    // needless secret-leak risk — and the restore never uses it anyway
    // (Restorer skips wp-config.php / root .htaccess as host-specific). The
    // target site keeps its own wp-config.php across a restore.
    $singletons = [];
    foreach (['.htaccess'] as $name) {
      $candidate = $absRoot . '/' . $name;
      if (is_file($candidate)) {
        $singletons[] = $name . "\n";
      }
    }
    Storage::writeGuarded($this->listPath, implode('', $singletons));

    // Only walk wp-content (subject to exclusions). WP core lives outside it
    // and is re-downloadable, so backing it up wastes space.
    $queue = [];
    if (is_dir($contentDir) && !$this->shouldSkip($contentDir)) {
      $queue[] = $contentDir;
    }

    // Sites using the UPLOADS constant / upload_path option keep the media
    // library OUTSIDE wp-content — walking only wp-content would silently
    // drop every upload from the backup. Queue the real basedir separately
    // when it isn't already covered by the wp-content walk. It must live
    // under ABSPATH: paths in the archive are ABSPATH-relative, so anything
    // outside the WP root can't be represented (or restored) portably.
    $uploadsDir = self::uploadsBaseDir();
    $absRootSlash = $absRoot . '/';
    if ($uploadsDir !== '' && is_dir($uploadsDir) && strpos($uploadsDir . '/', $contentDir . '/') !== 0 && strpos($uploadsDir, $absRootSlash) === 0 && !$this->shouldSkip($uploadsDir)) {
      $queue[] = $uploadsDir;
    }

    return [
      'queue' => $queue,
      'count' => count($singletons),
      'completed' => empty($queue),
    ];
  }

  /**
   * Real uploads basedir (honours UPLOADS / upload_path relocation),
   * normalized, no trailing slash. Empty string when unresolvable.
   */
  protected static function uploadsBaseDir()
  {
    $uploads = wp_get_upload_dir();
    if (empty($uploads['basedir'])) {
      return '';
    }
    return wp_normalize_path(untrailingslashit($uploads['basedir']));
  }

  public function tick(array $state, $deadlineEpoch)
  {
    if (!empty($state['completed'])) {
      return $state;
    }

    $buffer = '';
    $bufferLen = 0;

    while (!empty($state['queue']) && microtime(true) < $deadlineEpoch) {
      $dir = array_shift($state['queue']);
      $handle = @opendir($dir);
      if (!$handle) {
        continue;
      }

      while (($entry = readdir($handle)) !== false) {
        if ($entry === '.' || $entry === '..') {
          continue;
        }
        $full = $dir . '/' . $entry;
        $normalized = wp_normalize_path($full);

        if ($this->shouldSkip($normalized)) {
          continue;
        }

        if (is_dir($full)) {
          $state['queue'][] = $normalized;
        } elseif (is_file($full)) {
          $rel = ltrim(substr($normalized, strlen(wp_normalize_path(untrailingslashit(ABSPATH)))), '/');
          $buffer .= $rel . "\n";
          $bufferLen++;
          $state['count']++;
        }
      }
      closedir($handle);

      if ($bufferLen >= 500) {
        Utils::appendContent($this->listPath, $buffer);
        $buffer = '';
        $bufferLen = 0;
      }
    }

    if ($bufferLen > 0) {
      Utils::appendContent($this->listPath, $buffer);
    }

    if (empty($state['queue'])) {
      $state['completed'] = true;
    }

    return $state;
  }

  protected function shouldSkip($normalizedPath)
  {
    $lower = strtolower($normalizedPath);
    foreach ($this->skipPaths as $skip) {
      if ($lower === $skip || strpos($lower, $skip . '/') === 0) {
        return true;
      }
    }

    $patterns = Backuper::parseExclusionList($this->exclusions['excludePaths'] ?? []);
    if ($patterns && self::pathIsCustomExcluded($normalizedPath, $patterns)) {
      return true;
    }

    $base = basename($normalizedPath);
    if (in_array($base, self::SKIP_DIR_NAMES, true) || in_array($base, self::SKIP_FILE_NAMES, true)) {
      return true;
    }

    $dot = strrpos($base, '.');
    if ($dot !== false) {
      $ext = strtolower(substr($base, $dot + 1));
      if (in_array($ext, self::SKIP_EXTENSIONS, true)) {
        return true;
      }
    }

    return false;
  }

  /**
   * Folder or glob exclusion relative to the WordPress root. A pattern with
   * no wildcard also excludes everything inside that folder. Absolute paths
   * are only honoured when they sit inside ABSPATH.
   *
   * @param string   $normalizedPath Absolute, normalized path.
   * @param string[] $patterns
   */
  public static function pathIsCustomExcluded($normalizedPath, array $patterns)
  {
    $root = wp_normalize_path(untrailingslashit(ABSPATH));
    $normalizedPath = wp_normalize_path($normalizedPath);
    if ($normalizedPath !== $root && strpos($normalizedPath, $root . '/') !== 0) {
      return false;
    }
    $relative = ltrim(substr($normalizedPath, strlen($root)), '/');
    foreach ($patterns as $pattern) {
      $pattern = self::relativePattern($pattern, $root);
      if ($pattern === '') {
        continue;
      }
      if (self::globMatches($pattern, $relative)) {
        return true;
      }
      if (!preg_match('/[*?\\[]/', $pattern)) {
        $dir = rtrim($pattern, '/');
        if ($dir !== '' && ($relative === $dir || strpos($relative, $dir . '/') === 0)) {
          return true;
        }
      }
    }
    return false;
  }

  /**
   * `**` crosses directories, `*` and `?` stay inside one.
   */
  public static function globMatches($pattern, $value)
  {
    $pattern = ltrim(wp_normalize_path((string) $pattern), '/');
    $value = ltrim(wp_normalize_path((string) $value), '/');
    if ($pattern === '' || $value === '') {
      return false;
    }
    $quoted = str_replace(['\\*\\*', '\\*', '\\?'], ['.*', '[^/]*', '[^/]'], preg_quote($pattern, '#'));
    return preg_match('#^' . $quoted . '$#i', $value) === 1;
  }

  protected static function relativePattern($pattern, $root)
  {
    $pattern = trim((string) $pattern);
    if ($pattern === '') {
      return '';
    }
    $normalized = wp_normalize_path($pattern);
    $root = wp_normalize_path(untrailingslashit($root));
    if ($normalized === $root || strpos($normalized, $root . '/') === 0) {
      return ltrim(substr($normalized, strlen($root)), '/');
    }
    // A filesystem path that is not inside this site cannot be matched.
    if (strpos($normalized, '/') === 0 || preg_match('#^[A-Za-z]:/#', $normalized)) {
      return '';
    }
    return ltrim($normalized, '/');
  }
}