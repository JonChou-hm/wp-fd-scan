<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- read-only size statistics that must be live, not cached.

/**
 * "What takes up space?" — measures folders, the largest files and database tables,
 * and explains what is (not) included in backups.
 *
 * The folder walk runs in short resumable steps (like a backup), so it also works on
 * very large sites and hosts with short PHP time limits.
 */
final class SWPB_Size_Report
{
    public const REPORT_OPTION = 'swpb_size_report';
    private const STATE_OPTION = 'swpb_size_scan';
    private const MAX_DEPTH = 4;
    private const TOP_FILES = 15;

    private SWPB_Settings $settings;
    private SWPB_Fs $fs;

    public function __construct(SWPB_Settings $settings, SWPB_Fs $fs)
    {
        $this->settings = $settings;
        $this->fs = $fs;
    }

    /**
     * The last finished report, with exclusion status recalculated for the current settings.
     */
    public function report(): ?array
    {
        $report = get_option(self::REPORT_OPTION, null);
        if (!is_array($report)) {
            return null;
        }
        return $this->decorate($report);
    }

    /**
     * Start (or continue) the analysis for up to $seconds. Returns progress, and the report when done.
     */
    public function run(bool $restart, int $seconds = 8): array
    {
        wp_cache_delete(self::STATE_OPTION, 'options');
        $state = get_option(self::STATE_OPTION, null);
        if ($restart || !is_array($state)) {
            $state = $this->new_state();
        }

        $deadline = microtime(true) + $seconds;
        while ($state['stack'] && microtime(true) < $deadline) {
            [$dir, $rel] = array_pop($state['stack']);
            $this->scan_dir($state, (string)$dir, (string)$rel);
        }

        if ($state['stack']) {
            update_option(self::STATE_OPTION, $state, false);
            return ['done' => false, 'files' => $state['files'], 'bytes' => $state['bytes']];
        }

        delete_option(self::STATE_OPTION);
        $report = [
            'generated' => time(),
            'files' => $state['files'],
            'bytes' => $state['bytes'],
            'folders' => $state['folders'],
            'top_files' => $state['top'],
            'unreadable' => $state['unreadable'],
            'tables' => $this->tables(),
            'db_stats' => $this->db_stats(),
        ];
        update_option(self::REPORT_OPTION, $report, false);
        return ['done' => true, 'files' => $state['files'], 'bytes' => $state['bytes'], 'report' => $this->decorate($report)];
    }

    private function new_state(): array
    {
        $abspath = untrailingslashit(SWPB_Fs::normalize(ABSPATH));
        $content = untrailingslashit(SWPB_Fs::normalize(WP_CONTENT_DIR));
        $stack = [[$abspath, '']];
        if (strpos($content . '/', $abspath . '/') !== 0) {
            $stack[] = [$content, 'wp-content'];
        }
        return [
            'stack' => $stack,
            'folders' => ['' => [0, 0]],
            'top' => [],
            'files' => 0,
            'bytes' => 0,
            'unreadable' => 0,
        ];
    }

    private function scan_dir(array &$state, string $dir, string $rel): void
    {
        $handle = @opendir($dir);
        if (!$handle) {
            $state['unreadable']++;
            return;
        }
        while (($name = readdir($handle)) !== false) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $abs = $dir . '/' . $name;
            $path = $rel === '' ? $name : $rel . '/' . $name;
            if (is_dir($abs)) {
                if (!is_link($abs)) {
                    $state['stack'][] = [$abs, $path];
                    if (substr_count($path, '/') < self::MAX_DEPTH && !isset($state['folders'][$path])) {
                        $state['folders'][$path] = [0, 0];
                    }
                }
                continue;
            }
            $size = (int)@filesize($abs);
            $state['files']++;
            $state['bytes'] += $size;
            $this->add_to_folders($state, $rel, $size);
            $this->track_top_file($state, $path, $size);
        }
        closedir($handle);
    }

    /**
     * Add a file's size to its folder and every parent folder (down to MAX_DEPTH levels).
     */
    private function add_to_folders(array &$state, string $rel, int $size): void
    {
        $state['folders'][''][0] += $size;
        $state['folders'][''][1]++;
        if ($rel === '') {
            return;
        }
        $parts = explode('/', $rel);
        $prefix = '';
        foreach (array_slice($parts, 0, self::MAX_DEPTH) as $part) {
            $prefix = $prefix === '' ? $part : $prefix . '/' . $part;
            if (!isset($state['folders'][$prefix])) {
                $state['folders'][$prefix] = [0, 0];
            }
            $state['folders'][$prefix][0] += $size;
            $state['folders'][$prefix][1]++;
        }
    }

    private function track_top_file(array &$state, string $path, int $size): void
    {
        if (count($state['top']) >= self::TOP_FILES && $size <= (int)end($state['top'])[1]) {
            return;
        }
        $state['top'][] = [$path, $size];
        usort($state['top'], static function ($a, $b) {
            return $b[1] <=> $a[1];
        });
        $state['top'] = array_slice($state['top'], 0, self::TOP_FILES);
    }

    private function tables(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT TABLE_NAME AS name, TABLE_ROWS AS row_count, DATA_LENGTH + INDEX_LENGTH AS size FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s ORDER BY size DESC LIMIT 15',
            DB_NAME
        ), ARRAY_A);
        $out = [];
        foreach ((array)$rows as $row) {
            $out[] = ['name' => (string)$row['name'], 'rows' => (int)$row['row_count'], 'size' => (int)$row['size']];
        }
        return $out;
    }

    private function db_stats(): array
    {
        global $wpdb;
        return [
            'revisions' => (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'"),
            'expired_transients' => (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
                $wpdb->esc_like('_transient_timeout_') . '%',
                time()
            )),
            'db_size' => (int)$wpdb->get_var($wpdb->prepare(
                'SELECT SUM(DATA_LENGTH + INDEX_LENGTH) FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s',
                DB_NAME
            )),
        ];
    }

    /**
     * Add current exclusion status and tips. Done at read time so they follow settings changes.
     */
    private function decorate(array $report): array
    {
        global $wpdb;
        $settings = $this->settings->all();

        $folders = [];
        $reasons = [];
        foreach ((array)$report['folders'] as $path => [$bytes, $files]) {
            $path = (string)$path;
            $reason = $path === '' ? '' : SWPB_File_Scanner::exclusion_reason($settings, $path);
            $reasons[$path] = $reason;
            $folders[] = ['path' => $path, 'bytes' => (int)$bytes, 'files' => (int)$files, 'reason' => $reason];
        }

        // Estimated size of a files backup (before compression): everything minus each excluded
        // folder whose parent is included, minus loose files in the main folder when only
        // wp-content is backed up.
        $excluded = 0;
        $top_level_total = 0;
        foreach ($folders as $folder) {
            if ($folder['path'] === '') {
                continue;
            }
            $slash = strrpos($folder['path'], '/');
            $parent = $slash === false ? '' : substr($folder['path'], 0, $slash);
            if ($slash === false) {
                $top_level_total += $folder['bytes'];
            }
            if ($folder['reason'] !== '' && ($reasons[$parent] ?? '') === '') {
                $excluded += $folder['bytes'];
            }
        }
        if ($settings['file_scope'] !== 'full') {
            $excluded += max(0, (int)$report['bytes'] - $top_level_total);
        }
        $backup_bytes = max(0, (int)$report['bytes'] - $excluded);

        $top_files = [];
        foreach ((array)$report['top_files'] as [$path, $size]) {
            $top_files[] = ['path' => (string)$path, 'bytes' => (int)$size, 'reason' => SWPB_File_Scanner::exclusion_reason($settings, (string)$path)];
        }

        $core = ['posts', 'postmeta', 'comments', 'commentmeta', 'options', 'users', 'usermeta', 'terms', 'termmeta', 'term_taxonomy', 'term_relationships', 'links'];
        $excluded_tables = $this->settings->lines('exclude_tables');
        $tables = [];
        foreach ((array)$report['tables'] as $table) {
            $name = (string)$table['name'];
            $unprefixed = strpos($name, $wpdb->prefix) === 0 ? substr($name, strlen($wpdb->prefix)) : '';
            $reason = '';
            if (empty($settings['db_all_tables']) && strpos($name, $wpdb->base_prefix) !== 0) {
                $reason = 'other_app';
            } elseif (in_array($name, $excluded_tables, true)) {
                $reason = 'custom';
            }
            $table['core'] = in_array($unprefixed, $core, true);
            $table['reason'] = $reason;
            $tables[] = $table;
        }

        $report['folders'] = $folders;
        $report['top_files'] = $top_files;
        $report['tables'] = $tables;
        $report['backup_bytes'] = $backup_bytes;
        $report['content_prefix'] = SWPB_File_Scanner::content_prefix();
        $report['custom_paths'] = array_values(array_map(static function ($line) {
            return trim(SWPB_Fs::normalize($line), '/');
        }, $this->settings->lines('exclude_custom')));
        $report['file_scope'] = (string)$settings['file_scope'];
        $report['tips'] = $this->tips($report);
        return $report;
    }

    private function tips(array $report): array
    {
        $tips = [];
        $stats = (array)($report['db_stats'] ?? []);
        $content = (string)$report['content_prefix'];
        $by_path = [];
        foreach ($report['folders'] as $folder) {
            $by_path[$folder['path']] = $folder;
        }

        $other_backups = 0;
        foreach ($report['folders'] as $folder) {
            if ($folder['reason'] === 'default' && substr_count($folder['path'], '/') === 1
                && preg_match('#/(updraft|ai1wm-backups|backups-dup-lite|backups-dup-pro|duplicator-backups|wpvividbackups|backup-db|backwpup-)#', $folder['path'])) {
                $other_backups += $folder['bytes'];
            }
        }
        if ($other_backups > 100 * MB_IN_BYTES) {
            $tips[] = sprintf(
                /* translators: %s: size */
                __('Other backup plugins keep %s of old backups on this server. seljeBackup already skips them, but they still use disk space — delete them from within that plugin if you no longer need them.', 'seljebackup'),
                size_format($other_backups)
            );
        }

        $mine = 0;
        foreach ($report['folders'] as $folder) {
            if ($folder['reason'] === 'self' && substr_count($folder['path'], '/') === 1) {
                $mine += $folder['bytes'];
            }
        }
        if ($mine > 500 * MB_IN_BYTES) {
            $tips[] = sprintf(
                /* translators: %s: size */
                __('seljeBackup\'s own backups use %s on this server. With cloud storage connected, you can lower "Keep on this server" (Settings) to save space.', 'seljebackup'),
                size_format($mine)
            );
        }

        foreach ([$content . '/cache', $content . '/litespeed', $content . '/et-cache'] as $cache) {
            if (isset($by_path[$cache]) && $by_path[$cache]['bytes'] > 500 * MB_IN_BYTES) {
                $tips[] = sprintf(
                    /* translators: 1: folder, 2: size */
                    __('The cache folder %1$s is %2$s. It is skipped in backups; clearing it in your cache plugin frees disk space.', 'seljebackup'),
                    $cache,
                    size_format($by_path[$cache]['bytes'])
                );
            }
        }

        foreach ((array)$report['top_files'] as $file) {
            if (substr($file['path'], -9) === 'debug.log' && $file['bytes'] > 50 * MB_IN_BYTES) {
                $tips[] = sprintf(
                    /* translators: 1: file, 2: size */
                    __('The log file %1$s is %2$s. It is not needed in backups; turn off WP_DEBUG_LOG when you are not debugging and delete the file.', 'seljebackup'),
                    $file['path'],
                    size_format($file['bytes'])
                );
            }
        }

        if (!empty($stats['revisions']) && $stats['revisions'] > 2000) {
            $tips[] = sprintf(
                /* translators: %s: number of revisions */
                __('The database holds %s old post revisions. Adding define(\'WP_POST_REVISIONS\', 10); to wp-config.php limits how many are kept per post from now on.', 'seljebackup'),
                number_format_i18n((int)$stats['revisions'])
            );
        }
        if (!empty($stats['expired_transients']) && $stats['expired_transients'] > 1000) {
            $tips[] = sprintf(
                /* translators: %s: number */
                __('%s expired temporary entries (transients) are still in the database. A database cleanup plugin can remove them safely.', 'seljebackup'),
                number_format_i18n((int)$stats['expired_transients'])
            );
        }
        foreach ((array)$report['tables'] as $table) {
            if (preg_match('/actionscheduler_logs$/', $table['name']) && $table['size'] > 50 * MB_IN_BYTES) {
                $tips[] = sprintf(
                    /* translators: 1: table name, 2: size */
                    __('The table %1$s (WooCommerce / Action Scheduler logs) is %2$s. You can exclude it from backups below; old entries can be cleaned under Tools → Scheduled Actions.', 'seljebackup'),
                    $table['name'],
                    size_format($table['size'])
                );
            }
        }

        $uploads = $content . '/uploads';
        if (isset($by_path[$uploads]) && $report['backup_bytes'] > 0 && $by_path[$uploads]['bytes'] > $report['backup_bytes'] * 0.7) {
            $tips[] = __('Most of the size is in your media library (uploads). WordPress stores several resized copies of every uploaded image; a media cleanup or image-optimisation plugin can reduce this. Uploads are irreplaceable, so keep them in backups.', 'seljebackup');
        }

        return $tips;
    }

    /**
     * Add or remove a folder/file path from "Also skip" (exclude_custom).
     */
    public function set_path_excluded(string $path, bool $exclude): void
    {
        $path = trim(SWPB_Fs::normalize(sanitize_text_field($path)), '/');
        if ($path === '' || strpos($path, '..') !== false) {
            throw new SWPB_Exception(esc_html__('Invalid path.', 'seljebackup'));
        }
        $lines = $this->settings->lines('exclude_custom');
        $lines = array_values(array_filter($lines, static function ($line) use ($path) {
            return trim(SWPB_Fs::normalize($line), '/') !== $path;
        }));
        if ($exclude) {
            $lines[] = $path;
        }
        $this->settings->save(['exclude_custom' => implode("\n", $lines)]);
    }

    public function set_table_excluded(string $table, bool $exclude): void
    {
        $table = preg_replace('/[^A-Za-z0-9_$]/', '', $table);
        if ($table === '') {
            throw new SWPB_Exception(esc_html__('Invalid table name.', 'seljebackup'));
        }
        $lines = array_values(array_diff($this->settings->lines('exclude_tables'), [$table]));
        if ($exclude) {
            $lines[] = $table;
        }
        $this->settings->save(['exclude_tables' => implode("\n", $lines)]);
    }

    public static function clear(): void
    {
        delete_option(self::REPORT_OPTION);
        delete_option(self::STATE_OPTION);
    }
}
