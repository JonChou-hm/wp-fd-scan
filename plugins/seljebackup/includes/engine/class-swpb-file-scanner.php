<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Backups stream multi-gigabyte files with seek/append/resume, which WP_Filesystem does not support. All paths are inside the plugin's protected backup folder or files being backed up.

/**
 * Walks the site folders and writes the list of files to back up to a text file,
 * one "zipPath<TAB>absolutePath<TAB>size<TAB>mtime" line per file. Resumable: the
 * directory stack lives in the job state between requests.
 */
final class SWPB_File_Scanner
{
    /**
     * Folders inside wp-content that should never be in a backup (caches, other backup plugins).
     */
    public const DEFAULT_EXCLUDES = [
        'wp-content/cache',
        'wp-content/et-cache',
        'wp-content/litespeed',
        'wp-content/upgrade',
        'wp-content/upgrade-temp-backup',
        'wp-content/wflogs',
        'wp-content/debug.log',
        'wp-content/updraft',
        'wp-content/ai1wm-backups',
        'wp-content/backups-dup-lite',
        'wp-content/backups-dup-pro',
        'wp-content/duplicator-backups',
        'wp-content/wpvividbackups',
        'wp-content/backup-db',
        'wp-content/backwpup-*',
        'wp-content/uploads/backwpup-*',
        'wp-content/uploads/backup-guard',
        'wp-content/uploads/wp-migrate-db',
        'wp-content/uploads/cache',
        'wp-content/seljebackup-*',
    ];

    public const VCS_DIRS = ['.git', '.svn', '.hg', 'node_modules'];

    /** Fifth field on a file list line: add the file with its keys and salts removed (see add_config_copy). */
    public const CONFIG_FLAG = 'config';

    /**
     * @param array  $settings   Plugin settings (file_scope, exclude_* and max_file_mb).
     * @param string $backup_dir The plugin's backup folder (never scanned).
     */
    public static function init_state(array $settings, string $backup_dir): array
    {
        $abspath = untrailingslashit(SWPB_Fs::normalize(ABSPATH));
        $content = untrailingslashit(SWPB_Fs::normalize(WP_CONTENT_DIR));
        $content_zip = self::content_zip_prefix($abspath, $content);

        $roots = [];
        $single_files = [];

        if ($settings['file_scope'] === 'full') {
            $roots[] = [$abspath, ''];
            if (strpos($content . '/', $abspath . '/') !== 0) {
                $roots[] = [$content, $content_zip];
            }
        } else {
            $roots[] = [$content, $content_zip];
            foreach (['.htaccess', '.user.ini', 'php.ini', 'robots.txt', 'web.config', 'wp-config.php'] as $name) {
                if (is_file($abspath . '/' . $name)) {
                    $single_files[] = [$abspath . '/' . $name, $name];
                }
            }
        }

        // wp-config.php may live one folder above WordPress.
        $parent_config = dirname($abspath) . '/wp-config.php';
        if (!is_file($abspath . '/wp-config.php') && is_file($parent_config) && !is_file(dirname($abspath) . '/wp-settings.php')) {
            $single_files[] = [$parent_config, 'wp-config.php'];
        }

        $excludes = [];
        if (!empty($settings['exclude_default'])) {
            foreach (self::DEFAULT_EXCLUDES as $pattern) {
                $excludes[] = $content_zip . substr($pattern, strlen('wp-content'));
            }
        }
        foreach (array_filter(array_map('trim', explode("\n", (string)$settings['exclude_custom']))) as $pattern) {
            $excludes[] = trim(SWPB_Fs::normalize($pattern), '/');
        }

        return [
            'stack' => array_reverse($roots),
            'single' => $single_files,
            'excludes' => array_values(array_unique($excludes)),
            'exclude_abs' => [SWPB_Fs::normalize($backup_dir)],
            'exclude_vcs' => !empty($settings['exclude_vcs']),
            'max_bytes' => max(0, (int)$settings['max_file_mb']) * 1024 * 1024,
            // Plugin and theme code may have files named wp-config-*.php; they never hold a
            // site's keys, so they are copied as they are.
            'code_dirs' => [$content_zip . '/plugins/', $content_zip . '/mu-plugins/', $content_zip . '/themes/'],
            'list_size' => 0,
            'count' => 0,
            'bytes' => 0,
            'skipped' => 0,
            'done' => false,
        ];
    }

    /**
     * Continue scanning until finished or the deadline passes. Returns true when done.
     */
    public static function run(array &$state, string $list_path, float $deadline, SWPB_Log $log): bool
    {
        // Discard lines written by a request that died before its progress was saved.
        $out = fopen($list_path, 'c+b');
        if ($out) {
            ftruncate($out, (int)($state['list_size'] ?? 0));
            fseek($out, 0, SEEK_END);
        }
        if (!$out) {
            throw new SWPB_Exception(esc_html(__('Could not write the temporary file list. Check that the backup folder is writable.', 'seljebackup')));
        }

        try {
            foreach ($state['single'] as $single) {
                self::add_file($out, $state, (string)$single[0], (string)$single[1], $log);
            }
            $state['single'] = [];

            while ($state['stack']) {
                if (microtime(true) >= $deadline) {
                    return false;
                }
                [$dir, $zip_dir] = array_pop($state['stack']);
                self::scan_dir($out, $state, (string)$dir, (string)$zip_dir, $log);
            }

            $state['done'] = true;
            return true;
        } finally {
            fflush($out);
            $state['list_size'] = (int)ftell($out);
            fclose($out);
        }
    }

    private static function scan_dir($out, array &$state, string $dir, string $zip_dir, SWPB_Log $log): void
    {
        $handle = @opendir($dir);
        if (!$handle) {
            $log->line('Warning: cannot read folder ' . $dir . ' (skipped)');
            $state['skipped']++;
            return;
        }

        $subdirs = [];
        while (($name = readdir($handle)) !== false) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $abs = $dir . '/' . $name;
            $zip = $zip_dir === '' ? $name : $zip_dir . '/' . $name;

            if (self::is_excluded($state, $abs, $zip, $name)) {
                continue;
            }

            if (is_dir($abs)) {
                if (is_link($abs)) {
                    $log->line('Skipped symlinked folder ' . $zip);
                    continue;
                }
                $subdirs[] = [$abs, $zip];
            } else {
                self::add_file($out, $state, $abs, $zip, $log);
            }
        }
        closedir($handle);

        // Push in reverse so folders are processed in natural order.
        foreach (array_reverse($subdirs) as $sub) {
            $state['stack'][] = $sub;
        }
    }

    private static function add_file($out, array &$state, string $abs, string $zip, SWPB_Log $log): void
    {
        if (strpbrk($zip, "\t\n\r") !== false) {
            $log->line('Skipped file with an unsupported name: ' . $zip);
            $state['skipped']++;
            return;
        }
        if (!is_readable($abs)) {
            $log->line('Warning: cannot read file ' . $zip . ' (skipped)');
            $state['skipped']++;
            return;
        }
        if (SWPB_Config_Sanitizer::is_config_file(basename($abs)) && !self::in_code_dir($state, $zip)) {
            self::add_config_copy($out, $state, $abs, $zip, $log);
            return;
        }
        $size = (int)@filesize($abs);
        if ($state['max_bytes'] > 0 && $size > $state['max_bytes']) {
            $log->line(sprintf('Skipped large file %s (%s)', $zip, size_format($size)));
            $state['skipped']++;
            return;
        }
        fwrite($out, $zip . "\t" . $abs . "\t" . $size . "\t" . (int)@filemtime($abs) . "\n");
        $state['count']++;
        $state['bytes'] += $size;
    }

    /**
     * wp-config.php (and copies of it) holds the authentication keys and salts, which must
     * never leave the server. The backup gets a copy with those values replaced by
     * placeholders (see SWPB_Config_Sanitizer); the original is never added to the archive.
     * If the file cannot be cleaned with certainty it is left out.
     *
     * Nothing is written to disk: the list line is flagged and the zip step cleans the file
     * again in memory and writes the result straight into the archive.
     */
    private static function add_config_copy($out, array &$state, string $abs, string $zip, SWPB_Log $log): void
    {
        $size = (int)@filesize($abs);
        $source = $size <= SWPB_Config_Sanitizer::MAX_BYTES ? file_get_contents($abs) : false;
        $clean = is_string($source) ? SWPB_Config_Sanitizer::sanitize($source) : null;
        if ($clean === null) {
            $log->line('Warning: left out ' . $zip . ' because its security keys and salts could not be removed safely. Keep your own copy of this file.');
            $state['skipped']++;
            return;
        }

        $log->line('Added ' . $zip . ' without its security keys and salts (replaced with placeholders)');
        fwrite($out, $zip . "\t" . $abs . "\t" . strlen($clean) . "\t" . (int)@filemtime($abs) . "\t" . self::CONFIG_FLAG . "\n");
        $state['count']++;
        $state['bytes'] += strlen($clean);
    }

    private static function in_code_dir(array $state, string $zip): bool
    {
        foreach ((array)($state['code_dirs'] ?? []) as $dir) {
            if (strpos($zip, $dir) === 0) {
                return true;
            }
        }
        return false;
    }

    private static function is_excluded(array $state, string $abs, string $zip, string $name): bool
    {
        if ($state['exclude_vcs'] && in_array($name, self::VCS_DIRS, true)) {
            return true;
        }
        foreach ($state['exclude_abs'] as $excluded) {
            if ($abs === $excluded || strpos($abs . '/', $excluded . '/') === 0) {
                return true;
            }
        }
        foreach ($state['excludes'] as $pattern) {
            if (self::matches($pattern, $zip)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Why a path (relative to the WordPress folder, as in the zip) is left out of backups with
     * the given settings, checking the path and all its parent folders:
     * '' (included), 'self' (seljeBackup's own backups), 'default', 'vcs', 'custom' or 'scope'.
     */
    public static function exclusion_reason(array $settings, string $path): string
    {
        $path = trim(SWPB_Fs::normalize($path), '/');
        $content_zip = self::content_prefix();
        $custom = array_filter(array_map(static function ($line) {
            return trim(SWPB_Fs::normalize(trim($line)), '/');
        }, explode("\n", (string)$settings['exclude_custom'])));

        $parts = explode('/', $path);
        $prefix = '';
        foreach ($parts as $part) {
            $prefix = $prefix === '' ? $part : $prefix . '/' . $part;
            if (self::matches($content_zip . '/seljebackup-*', $prefix)) {
                return 'self';
            }
            if (!empty($settings['exclude_default'])) {
                foreach (self::DEFAULT_EXCLUDES as $pattern) {
                    if (self::matches($content_zip . substr($pattern, strlen('wp-content')), $prefix)) {
                        return 'default';
                    }
                }
            }
            if (!empty($settings['exclude_vcs']) && in_array($part, self::VCS_DIRS, true)) {
                return 'vcs';
            }
            foreach ($custom as $pattern) {
                if (self::matches($pattern, $prefix)) {
                    return 'custom';
                }
            }
        }

        if ($settings['file_scope'] !== 'full') {
            $in_content = $path === $content_zip || strpos($path . '/', $content_zip . '/') === 0;
            if (!$in_content && !in_array($path, ['.htaccess', '.user.ini', 'php.ini', 'robots.txt', 'web.config', 'wp-config.php'], true)) {
                return 'scope';
            }
        }
        return '';
    }

    private static function matches(string $pattern, string $zip): bool
    {
        if ($pattern === '') {
            return false;
        }
        if ($zip === $pattern || strpos($zip, $pattern . '/') === 0) {
            return true;
        }
        return strpbrk($pattern, '*?[') !== false && fnmatch($pattern, $zip, FNM_PATHNAME);
    }

    /**
     * Zip folder name for wp-content of this site.
     */
    public static function content_prefix(): string
    {
        return self::content_zip_prefix(untrailingslashit(SWPB_Fs::normalize(ABSPATH)), untrailingslashit(SWPB_Fs::normalize(WP_CONTENT_DIR)));
    }

    /**
     * Zip folder name for wp-content: its path relative to the WordPress root, or "wp-content"
     * when it lives outside of it.
     */
    private static function content_zip_prefix(string $abspath, string $content): string
    {
        if (strpos($content . '/', $abspath . '/') === 0) {
            return ltrim(substr($content, strlen($abspath)), '/');
        }
        return 'wp-content';
    }
}
