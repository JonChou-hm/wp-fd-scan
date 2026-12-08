<?php
/**
 * Chunked, resumable backup export for SBA Site Backup.
 *
 * A backup runs as a series of short AJAX steps. Each step works for up to
 * ~20 seconds, saves its state in an option, and returns. The browser polls
 * until the backup is done. Timeouts and disconnects never lose progress.
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIOB_Export {

    const STATE_OPTION = 'aiob_export_state';
    const STEP_BUDGET = 20; // seconds per AJAX step

    /**
     * Start a new backup. Returns state array or WP_Error.
     */
    public static function start($label = '') {
        $dir = aiob_ensure_backup_dir();
        if ($dir instanceof WP_Error) {
            return $dir;
        }
        if (get_option(self::STATE_OPTION)) {
            return new WP_Error('aiob_busy', __('A backup is already in progress.', 'sba-site-backup'));
        }

        // Pre-flight disk-space check: measure what this backup will
        // actually need (included files + database, plus slack) and
        // refuse to start when the disk cannot hold it. The Nov 2026
        // Dune Home failures were driven by a full disk quota that
        // nothing checked properly beforehand (errno 122 mid-archive).
        $estimate = self::estimate_required_space();
        $need = (int) ($estimate * 1.1) + 32 * 1024 * 1024;
        $free = disk_free_space($dir);
        if ($free !== false && $free < $need) {
            return new WP_Error('aiob_disk', sprintf(
                /* translators: 1: estimated backup size, 2: free disk space */
                __('Not enough free disk space to start a backup. This backup needs about %1$s but only %2$s is free. Free up space, then try again.', 'sba-site-backup'),
                size_format($need),
                size_format($free)
            ));
        }

        $backup_id = gmdate('Ymd-His') . '-' . wp_generate_password(20, false);
        $tmp = aiob_temp_dir() . '/' . $backup_id;
        if (!mkdir($tmp, 0755, true)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            return new WP_Error('aiob_mkdir', __('Could not create temp directory.', 'sba-site-backup'));
        }

        $state = array(
            'backup_id'  => $backup_id,
            'label'      => sanitize_text_field($label),
            'tmp'        => $tmp,
            'step'       => 'manifest',
            'table_idx'  => 0,
            'row_offset' => 0,
            'file_idx'   => 0,
            'writer'     => null, // serialized AIOB_Archive_Writer
            'warnings'   => array(),
            'started'    => time(),
            'updated'    => time(),
        );
        update_option(self::STATE_OPTION, $state, false);
        return $state;
    }

    /**
     * Run one step. Returns array('done'=>bool,'progress'=>0-100,'message'=>string)
     * or WP_Error.
     */
    public static function step() {
        $state = get_option(self::STATE_OPTION);
        if (!$state) {
            return new WP_Error('aiob_state', __('No backup in progress.', 'sba-site-backup'));
        }

        switch ($state['step']) {
            case 'manifest':
                $r = self::step_manifest($state);
                break;
            case 'db':
                $r = self::step_db($state);
                break;
            case 'files':
                $r = self::step_files($state);
                break;
            case 'finalize':
                $r = self::step_finalize($state);
                break;
            default:
                $r = new WP_Error('aiob_step', __('Unknown backup step.', 'sba-site-backup'));
        }

        if ($r instanceof WP_Error) {
            // Keep state so the user can retry; surface the error.
            return $r;
        }
        // A finished backup has already deleted its state; saving again
        // would resurrect it and block every later backup as "already
        // in progress".
        if (empty($r['done'])) {
            $state['updated'] = time();
            update_option(self::STATE_OPTION, $state, false);
        }
        return $r;
    }

    public static function cancel() {
        $state = get_option(self::STATE_OPTION);
        if ($state && !empty($state['tmp']) && is_dir($state['tmp'])) {
            self::rrmdir($state['tmp']);
        }
        delete_option(self::STATE_OPTION);
    }

    // ---------- steps ----------

    /** Is this file name a backup archive (ours or another plugin's)? */
    public static function is_backup_archive_name($basename) {
        if (preg_match('/\.(aiob|wpress|wpm)$/i', $basename)) {
            return true;
        }
        if (preg_match('/\.zip$/i', $basename)
            && preg_match('/(updraft|ai1wm|backwpup|duplicator|wpvivid|backup)/i', $basename)) {
            return true;
        }
        return false;
    }

    /**
     * Exclusion prefixes relative to one walked root: our backup dir
     * and the export temp dir, but ONLY when each really lives under
     * that root. Deriving a prefix from a path outside the root
     * produces a garbage string that can exclude unrelated files (or
     * silently exclude nothing).
     */
    private static function prefixes_under($root_real, $tmp = '') {
        $out = array();
        $cands = array(aiob_backup_dir());
        if ($tmp !== '') {
            $cands[] = $tmp;
        }
        foreach ($cands as $c) {
            $real = realpath($c);
            if ($real && $real !== $root_real && strpos($real, $root_real . '/') === 0) {
                $out[] = substr($real, strlen($root_real) + 1);
            }
        }
        return $out;
    }

    /**
     * The portable roots: WordPress directories whose location is a
     * configuration choice (content, plugins, uploads). Files under
     * them are ALWAYS stored in the archive under a marker prefix
     * (@content@ / @plugins@ / @uploads@), whether or not they happen
     * to sit inside ABSPATH on this site, because a restore can land
     * on a differently configured site and must map them back to that
     * site's configured locations. A root nested inside another root
     * (plugins inside content is the standard layout) is STILL listed
     * separately, and every parent walk excludes the nested roots'
     * subtrees: storing plugins as @content@/plugins/... would put
     * them back under the content directory on a site whose plugin
     * directory is configured somewhere else entirely.
     */
    public static function marked_roots() {
        $roots = array();
        $abs = realpath(ABSPATH);
        if ($abs === false) {
            return $roots;
        }
        $cdir = realpath(WP_CONTENT_DIR);
        if ($cdir && $cdir !== $abs) {
            $roots[] = array('prefix' => '@content@', 'dir' => $cdir);
        }
        $pdir = realpath(WP_PLUGIN_DIR);
        if ($pdir && $pdir !== $abs && (!$cdir || $pdir !== $cdir)) {
            $roots[] = array('prefix' => '@plugins@', 'dir' => $pdir);
        }
        $up = function_exists('wp_upload_dir') ? wp_upload_dir() : null;
        $udir = ($up && !empty($up['basedir'])) ? realpath($up['basedir']) : false;
        if ($udir && $udir !== $abs
            && (!$cdir || $udir !== $cdir)
            && (!$pdir || $udir !== $pdir)) {
            $roots[] = array('prefix' => '@uploads@', 'dir' => $udir);
        }
        return $roots;
    }

    /**
     * Exclusion prefixes for walking one root: the standard exclusions
     * plus every OTHER marked root nested inside it (those trees are
     * collected by their own marked walks, never twice, and never
     * under the parent root's marker).
     */
    private static function walk_prefixes($root_dir, $tmp = '') {
        $root_real = realpath($root_dir);
        if ($root_real === false) {
            return array();
        }
        $prefixes = self::prefixes_under($root_real, $tmp);
        foreach (self::marked_roots() as $root) {
            if ($root['dir'] !== $root_real && strpos($root['dir'], $root_real . '/') === 0) {
                $prefixes[] = substr($root['dir'], strlen($root_real) + 1);
            }
        }
        return $prefixes;
    }

    /** The configured base directory an archive-relative path maps to. */
    public static function base_for_rel($rel) {
        if (strpos($rel, '@content@/') === 0) {
            return WP_CONTENT_DIR;
        }
        if (strpos($rel, '@plugins@/') === 0) {
            return WP_PLUGIN_DIR;
        }
        if (strpos($rel, '@uploads@/') === 0) {
            $up = wp_upload_dir();
            return $up['basedir'];
        }
        return ABSPATH;
    }

    /** Absolute path for an archive-relative file path. */
    public static function path_for_rel($rel) {
        $base = self::base_for_rel($rel);
        if ($base === ABSPATH) {
            return ABSPATH . $rel;
        }
        $rest = substr($rel, strpos($rel, '/') + 1);
        return rtrim($base, '/') . '/' . $rest;
    }

    /**
     * Walk one root and append every included file to the export list.
     * $line_prefix is '' for ABSPATH, or the extra root's marker prefix.
     */
    private static function collect_root_files($root_dir, $line_prefix, $prefixes, $fh, &$not_captured, &$excluded_archives, &$n_files, &$files_bytes) {
        $root_real = realpath($root_dir);
        if ($root_real === false) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root_real, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $file) {
            $path = $file->getPathname();
            // Pathname-based relative path (keeps symlinks visible, so a
            // link pointing outside the root is reported instead of
            // silently vanishing from the backup).
            $rel_link = substr($path, strlen($root_real) + 1);
            $real = realpath($path);
            if ($real === false || strpos($real, $root_real) !== 0) {
                if ($file->isLink() || $real !== false) {
                    $not_captured[] = array('path' => ($line_prefix === '' ? $rel_link : $line_prefix . '/' . $rel_link), 'reason' => 'points outside the site root');
                }
                continue;
            }
            // Relative path: exclusions run against this, never the
            // absolute path (which may contain segments like /tmp/).
            $rel = substr($real, strlen($root_real) + 1);
            // Never back up our own working/staging areas.
            if (self::rel_is_excluded($rel, $prefixes)) {
                continue;
            }
            if ($file->isFile()) {
                // Never pack backup archives (ours or other plugins'):
                // dead weight that also breaks other tools' restores.
                if (self::is_backup_archive_name($file->getFilename())) {
                    $excluded_archives[] = ($line_prefix === '' ? $rel : $line_prefix . '/' . $rel);
                    continue;
                }
                $line = ($line_prefix === '' ? $rel : $line_prefix . '/' . $rel);
                if (fwrite($fh, $line . "\n") === false) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    continue; // unwritten lines are not counted as included
                }
                $n_files++;
                $sz = $file->getSize();
                if ($sz) {
                    $files_bytes += $sz;
                }
            }
        }
    }

    private static function rel_is_excluded($rel, $prefixes) {
        foreach ($prefixes as $pre) {
            if ($pre !== '' && ($rel === $pre || strpos($rel, $pre . '/') === 0)) {
                return true;
            }
        }
        // Skip regenerable cache dirs (matched as path segments).
        if (preg_match('#/(cache|w3tc|wp-rocket)/#', '/' . $rel . '/')) {
            return true;
        }
        return false;
    }

    /**
     * Estimate the bytes a new backup needs: every included file plus
     * the database, measured with the same exclusions the export uses.
     */
    public static function estimate_required_space() {
        $prefixes = self::walk_prefixes(ABSPATH);
        $abs = rtrim(ABSPATH, '/');
        $bytes = 0;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(ABSPATH, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $path = $file->getPathname();
            $rel = substr($path, strlen($abs) + 1);
            if (self::rel_is_excluded($rel, $prefixes)) {
                continue;
            }
            if (self::is_backup_archive_name($file->getFilename())) {
                continue;
            }
            $sz = $file->getSize();
            if ($sz) {
                $bytes += $sz;
            }
        }
        // The marked roots (content, plugins, uploads) are part of
        // the backup too (see marked_roots), so they count here as well.
        foreach (self::marked_roots() as $root) {
            $rprefixes = self::walk_prefixes($root['dir']);
            $rit = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root['dir'], FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($rit as $rfile) {
                if (!$rfile->isFile()) {
                    continue;
                }
                $rrel = substr($rfile->getPathname(), strlen($root['dir']) + 1);
                if (self::rel_is_excluded($rrel, $rprefixes)) {
                    continue;
                }
                if (self::is_backup_archive_name($rfile->getFilename())) {
                    continue;
                }
                $rsz = $rfile->getSize();
                if ($rsz) {
                    $bytes += $rsz;
                }
            }
        }
        // Database size (data + indexes).
        global $wpdb;
        $db_bytes = 0;
        if (isset($wpdb)) {
            $v = $wpdb->get_var("SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = DATABASE()");
            if ($v) {
                $db_bytes = (int) $v;
            }
        }
        if ($db_bytes <= 0) {
            $db_bytes = 20 * 1024 * 1024; // fallback guess
        }
        return $bytes + $db_bytes;
    }

    /** Content counts embedded in the manifest for post-restore verification. */
    public static function content_counts() {
        global $wpdb;
        $counts = array('posts' => 0, 'pages' => 0, 'media' => 0, 'products' => 0);
        $map = array('posts' => 'post', 'pages' => 'page', 'media' => 'attachment', 'products' => 'product');
        foreach ($map as $key => $type) {
            if ($type === 'product' && !post_type_exists('product')) {
                continue;
            }
            if ($type === 'attachment') {
                $where = "post_status NOT IN ('trash','auto-draft')";
            } else {
                $where = "post_status IN ('publish','draft','private','pending','future')";
            }
            $counts[$key] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND " . $where,
                $type
            ));
        }
        return $counts;
    }

    /** Inventory of the places exports have silently missed before. */
    private static function build_inventory($not_captured, $excluded_archives) {
        $content_root = array();
        $cdir = realpath(WP_CONTENT_DIR);
        if ($cdir && is_dir($cdir)) {
            foreach (scandir($cdir) ?: array() as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $content_root[] = is_dir($cdir . '/' . $name) ? $name . '/' : $name;
            }
            sort($content_root);
        }
        $mu = array();
        if (defined('WPMU_PLUGIN_DIR') && is_dir(WPMU_PLUGIN_DIR)) {
            foreach (scandir(WPMU_PLUGIN_DIR) ?: array() as $name) {
                if ($name !== '.' && $name !== '..' && is_file(WPMU_PLUGIN_DIR . '/' . $name)) {
                    $mu[] = $name;
                }
            }
            sort($mu);
        }
        $dropins = array();
        foreach (array('advanced-cache.php', 'object-cache.php', 'db.php', 'db-error.php', 'sunrise.php', 'maintenance.php') as $d) {
            if ($cdir && is_file($cdir . '/' . $d)) {
                $dropins[] = $d;
            }
        }
        return array(
            'content_root' => $content_root,
            'mu_plugins'   => $mu,
            'dropins'      => $dropins,
            'not_captured' => $not_captured,
            'excluded_backup_archives' => $excluded_archives,
        );
    }

    private static function step_manifest(&$state) {
        // Build the file list first (one path per line), then the manifest
        // (which embeds the file counts measured while listing).
        $list_file = $state['tmp'] . '/files.txt';
        $fh = fopen($list_file, 'w'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        $not_captured = array();
        $excluded_archives = array();
        $n_files = 0;
        $files_bytes = 0;
        self::collect_root_files(ABSPATH, '', self::walk_prefixes(ABSPATH, $state['tmp']), $fh, $not_captured, $excluded_archives, $n_files, $files_bytes);
        foreach (self::marked_roots() as $root) {
            self::collect_root_files($root['dir'], $root['prefix'], self::walk_prefixes($root['dir'], $state['tmp']), $fh, $not_captured, $excluded_archives, $n_files, $files_bytes);
        }
        fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.

        // Loud warnings for anything present but not captured.
        $warnings = array();
        foreach (array_slice($not_captured, 0, 20) as $nc) {
            $warnings[] = sprintf('Not captured: %s (%s). It will NOT be in this backup.', $nc['path'], $nc['reason']);
        }
        if (!empty($excluded_archives)) {
            $warnings[] = sprintf('Skipped %d backup archive file(s) (backups are never packed inside backups): %s', count($excluded_archives), implode(', ', array_slice($excluded_archives, 0, 5)));
        }
        $state['warnings'] = $warnings;

        $manifest = array(
            'plugin'      => 'sba-site-backup',
            'version'     => AIOB_VERSION,
            'created'     => gmdate('c'),
            'label'       => $state['label'],
            'site_url'    => get_option('siteurl'),
            'home'        => get_option('home'),
            'wp_version'  => get_bloginfo('version'),
            'db_prefix'   => $GLOBALS['wpdb']->prefix,
            'multisite'   => is_multisite(),
            'counts'      => self::content_counts() + array(
                'files' => $n_files,
                'files_bytes' => $files_bytes,
                'tables' => count(AIOB_DB::get_tables()),
            ),
            'inventory'   => self::build_inventory($not_captured, $excluded_archives),
        );
        if (!aiob_put_contents($state['tmp'] . '/manifest.json', wp_json_encode($manifest))) {
            return new WP_Error('aiob_write', __('Could not write the backup manifest (is the disk full?). Backup stopped before anything was archived.', 'sba-site-backup'));
        }

        $state['step'] = 'db';
        $state['table_idx'] = 0;
        $state['row_offset'] = 0;
        return array('done' => false, 'progress' => 2, 'message' => __('Preparing backup...', 'sba-site-backup'));
    }

    private static function step_db(&$state) {
        $tables = AIOB_DB::get_tables();
        if ($state['table_idx'] >= count($tables)) {
            $state['step'] = 'files';
            $state['file_idx'] = 0;
            return array('done' => false, 'progress' => 15, 'message' => __('Database done, backing up files...', 'sba-site-backup'));
        }
        $sql_file = $state['tmp'] . '/database.sql';
        $fh = fopen($sql_file, $state['row_offset'] === 0 && $state['table_idx'] === 0 ? 'w' : 'a'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        $started = microtime(true);
        while ($state['table_idx'] < count($tables)) {
            $table = $tables[$state['table_idx']];
            $r = AIOB_DB::dump_table_step($table, $state['row_offset'], $fh);
            if ($r instanceof WP_Error) {
                fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                return $r;
            }
            if ($r === -1) {
                $state['table_idx']++;
                $state['row_offset'] = 0;
            } else {
                $state['row_offset'] = $r;
            }
            if ((microtime(true) - $started) >= self::STEP_BUDGET) {
                break;
            }
        }
        fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        $done_tables = min($state['table_idx'], count($tables));
        $progress = 2 + (int) (13 * ($done_tables / max(1, count($tables))));
        return array(
            'done' => false,
            'progress' => $progress,
            /* translators: %1$d: current table number, %2$d: total number of tables */
            'message' => sprintf(__('Backing up database (%1$d of %2$d tables)...', 'sba-site-backup'), $done_tables, count($tables)),
        );
    }

    private static function step_files(&$state) {
        $archive_path = $state['tmp'] . '/backup.aiob';
        if ($state['writer'] === null) {
            $writer = new AIOB_Archive_Writer($archive_path);
            $r = $writer->open_new();
            if ($r instanceof WP_Error) {
                return $r;
            }
        } else {
            $writer = unserialize($state['writer']);
            $r = $writer->open_resume();
            if ($r instanceof WP_Error) {
                return $r;
            }
        }

        $list = file($state['tmp'] . '/files.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $total = count($list);
        $started = microtime(true);
        $i = $state['file_idx'];

        while ($i < $total) {
            $rel = $list[$i];
            $abs = self::path_for_rel($rel);
            if (is_file($abs)) {
                // Compress text-ish files, store binaries raw.
                $compress = (bool) preg_match('/\.(php|js|css|html|htm|txt|json|xml|sql|md|po|pot|less|scss)$/i', $rel);
                $r = $writer->add_file($rel, $abs, max(1, self::STEP_BUDGET - (microtime(true) - $started)), $compress);
                if ($r instanceof WP_Error) {
                    return $r;
                }
                if (is_array($r)) {
                    break; // time budget spent mid-file; resume next step
                }
            }
            $i++;
            if ((microtime(true) - $started) >= self::STEP_BUDGET) {
                break;
            }
        }

        $state['file_idx'] = $i;
        $state['writer'] = serialize($writer);
        unset($writer);

        if ($i >= $total) {
            $state['step'] = 'finalize';
            return array('done' => false, 'progress' => 92, 'message' => __('Finalizing archive...', 'sba-site-backup'));
        }
        $progress = 15 + (int) (77 * ($i / max(1, $total)));
        return array(
            'done' => false,
            'progress' => $progress,
            /* translators: %1$d: current file number, %2$d: total number of files */
            'message' => sprintf(__('Backing up files (%1$d of %2$d)...', 'sba-site-backup'), $i, $total),
        );
    }

    /** True when the archive file already carries its EOF footer. */
    private static function archive_has_footer($path) {
        if (!is_file($path)) {
            return false;
        }
        $size = filesize($path);
        if ($size < 10) {
            return false;
        }
        $fh = fopen($path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$fh) {
            return false;
        }
        fseek($fh, $size - 5);
        $tail = fread($fh, 5); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        return strlen($tail) === 5 && ord($tail[0]) === 0xFF;
    }

    /**
     * Verify a finished archive end to end: the reader walks every
     * entry, checks every entry CRC and the footer entry count.
     * Returns the entry count, or WP_Error. A backup is only ever
     * called complete after this passes (Nov 2026: a 15 MB stub and a
     * 0-byte file were both stamped "Backup complete").
     */
    public static function verify_archive($path) {
        if (!is_file($path)) {
            return new WP_Error('aiob_verify', __('Archive file is missing.', 'sba-site-backup'));
        }
        if (filesize($path) <= 0) {
            return new WP_Error('aiob_verify', __('Archive file is empty (0 bytes).', 'sba-site-backup'));
        }
        $reader = new AIOB_Archive_Reader($path);
        $r = $reader->open();
        if ($r instanceof WP_Error) {
            return $r;
        }
        $count = $reader->each(function () { return true; });
        $reader->close();
        if ($count instanceof WP_Error) {
            return $count;
        }
        return (int) $count;
    }

    /**
     * Split a finished archive into numbered parts
     * (backup-<id>.aiob.001, .002, ...) plus a .parts.json sidecar with
     * the whole-file SHA-256, so no single file exceeds the part size
     * (default 45 MB, filter aiob_part_size). Giant single files break
     * real restore routes that cap per-file uploads. Returns the
     * sidecar array, or null when no split was needed.
     */
    public static function split_into_parts($final_path, $final_name) {
        $size = filesize($final_path);
        $part_size = (int) apply_filters('aiob_part_size', 45 * 1024 * 1024);
        if ($part_size <= 0 || $size === false || $size <= $part_size) {
            return null;
        }
        $sha = hash_file('sha256', $final_path);
        $dir = dirname($final_path);
        $in = fopen($final_path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$in) {
            return null;
        }
        $parts = array();
        $idx = 0;
        while (!feof($in)) {
            $idx++;
            $pname = $final_name . '.' . str_pad((string) $idx, 3, '0', STR_PAD_LEFT);
            $out = fopen($dir . '/' . $pname, 'wb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            if (!$out) {
                fclose($in); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                foreach ($parts as $pp) {
                    @unlink($dir . '/' . $pp['name']); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                }
                return null; // keep the single file rather than a broken set
            }
            $written = 0;
            $write_failed = false;
            while ($written < $part_size && !feof($in)) {
                $chunk = fread($in, min(1048576, $part_size - $written)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                if ($chunk === false || $chunk === '') {
                    break;
                }
                // Every byte must land: a short write here (disk full)
                // aborts the split instead of being counted as written.
                $off = 0;
                $clen = strlen($chunk);
                while ($off < $clen) {
                    $w = fwrite($out, substr($chunk, $off)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    if ($w === false || $w === 0) {
                        $write_failed = true;
                        break;
                    }
                    $off += $w;
                }
                if ($write_failed) {
                    break;
                }
                $written += $clen;
            }
            fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            if ($write_failed) {
                fclose($in); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                @unlink($dir . '/' . $pname); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                foreach ($parts as $pp) {
                    @unlink($dir . '/' . $pp['name']); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                }
                return new WP_Error('aiob_split', __('Could not write a backup part file (is the disk full?). The backup was kept as a single file.', 'sba-site-backup'));
            }
            if ($written > 0) {
                // The part on disk must be exactly the size recorded.
                if (filesize($dir . '/' . $pname) !== $written) {
                    foreach ($parts as $pp) {
                        @unlink($dir . '/' . $pp['name']); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    }
                    @unlink($dir . '/' . $pname); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    return new WP_Error('aiob_split', __('A backup part file came out the wrong size. The backup was kept as a single file.', 'sba-site-backup'));
                }
                $parts[] = array('name' => $pname, 'size' => $written);
            } else {
                @unlink($dir . '/' . $pname); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            }
        }
        fclose($in); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        $total_written = 0;
        foreach ($parts as $pp) {
            $total_written += $pp['size'];
        }
        if ($total_written !== $size) {
            foreach ($parts as $pp) {
                @unlink($dir . '/' . $pp['name']); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            }
            return new WP_Error('aiob_split', __('The backup parts do not add up to the archive size. The backup was kept as a single file.', 'sba-site-backup'));
        }
        $sidecar = array(
            'file' => $final_name,
            'size' => $size,
            'sha256' => $sha,
            'part_size' => $part_size,
            'parts' => $parts,
        );
        $written = aiob_put_contents($dir . '/' . $final_name . '.parts.json', wp_json_encode($sidecar));
        if (!$written) {
            // Without its manifest the parts are unrestorable: remove
            // them, keep the complete single-file archive, fail loudly.
            foreach ($parts as $pp) {
                @unlink($dir . '/' . $pp['name']); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            }
            return new WP_Error('aiob_sidecar', __('Could not write the multi-part set manifest (.parts.json). The backup was kept as a single file.', 'sba-site-backup'));
        }
        unlink($final_path); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        return $sidecar;
    }

    private static function step_finalize(&$state) {
        $archive = $state['tmp'] . '/backup.aiob';
        $expected = 0;
        if (!self::archive_has_footer($archive)) {
            $writer = unserialize($state['writer']);
            $wr = $writer->open_resume();
            if ($wr instanceof WP_Error) {
                return $wr;
            }
            // Manifest + database go in as the last entries.
            $r = $writer->add_string('manifest.json', file_get_contents($state['tmp'] . '/manifest.json'));
            if ($r instanceof WP_Error) {
                return $r;
            }
            $r = $writer->add_file('database.sql', $state['tmp'] . '/database.sql', 0, true);
            if ($r instanceof WP_Error) {
                return $r;
            }
            $r = $writer->finalize();
            if ($r instanceof WP_Error) {
                return $r;
            }
            $expected = $writer->get_entry_count();
            unset($writer);
        }

        // VERIFY before anything is called a backup: full walk, every
        // CRC, footer count, expected entry count, non-zero size.
        $count = self::verify_archive($archive);
        if ($count instanceof WP_Error) {
            return new WP_Error('aiob_verify', sprintf(
                /* translators: %s: verification error detail */
                __('Backup FAILED verification: %s The incomplete file was NOT saved as a backup.', 'sba-site-backup'),
                $count->get_error_message()
            ));
        }
        if ($expected > 0 && $count !== $expected) {
            return new WP_Error('aiob_verify', sprintf(
                /* translators: 1: entries found, 2: entries expected */
                __('Backup FAILED verification: the archive holds %1$d entries but %2$d were written. The incomplete file was NOT saved as a backup.', 'sba-site-backup'),
                $count,
                $expected
            ));
        }

        $size = filesize($archive);
        $dir = aiob_backup_dir();
        $final = $dir . '/backup-' . $state['backup_id'] . '.aiob';
        rename($archive, $final); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.

        // Numbered parts for large archives (restore-friendly sizes).
        $parts = self::split_into_parts($final, basename($final));
        if ($parts instanceof WP_Error) {
            return $parts;
        }

        self::rrmdir($state['tmp']);
        delete_option(self::STATE_OPTION);

        // Optional: push to Google Drive right away.
        if (AIOB_Drive::is_connected() && get_option('aiob_drive_auto', false)) {
            if ($parts) {
                foreach ($parts['parts'] as $pp) {
                    AIOB_Drive::upload_file($dir . '/' . $pp['name']);
                }
                AIOB_Drive::upload_file($final . '.parts.json');
            } else {
                AIOB_Drive::upload_file($final);
            }
        }

        $message = sprintf(
            /* translators: 1: entry count, 2: archive size */
            __('Backup complete (verified: %1$d entries, %2$s).', 'sba-site-backup'),
            $count,
            size_format($size)
        );
        if ($parts) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of parts */
                __('Saved as a %d-part set (no file larger than the part size).', 'sba-site-backup'),
                count($parts['parts'])
            );
        }
        return array(
            'done' => true,
            'progress' => 100,
            'message' => $message,
            'file' => basename($final),
            'size' => size_format($size),
            'verified' => true,
            'entries' => $count,
            'parts' => $parts ? count($parts['parts']) : 0,
            'warnings' => isset($state['warnings']) ? $state['warnings'] : array(),
        );
    }

    // ---------- helpers ----------

    public static function last_backup_size() {
        $backups = self::list_backups();
        if (empty($backups)) {
            return 0;
        }
        return $backups[0]['size'];
    }

    public static function list_backups() {
        $dir = aiob_backup_dir();
        $out = array();
        if (!is_dir($dir)) {
            return $out;
        }
        foreach (glob($dir . '/backup-*.aiob') as $f) {
            $out[] = array(
                'file'  => basename($f),
                'size'  => filesize($f),
                'mtime' => filemtime($f),
            );
        }
        // Also list manually uploaded .wpress files (All-in-One WP
        // Migration exports) so they can be restored from here too.
        // Case-insensitive extension match: some hosts rename to .WPRESS.
        foreach (glob($dir . '/*') as $f) {
            if (!is_file($f) || !preg_match('/\.wpress$/i', $f)) {
                continue;
            }
            $out[] = array(
                'file'  => basename($f),
                'size'  => filesize($f),
                'mtime' => filemtime($f),
            );
        }
        // Multi-part sets: the single .aiob was split into numbered
        // parts plus a sidecar. Surface the set as one entry.
        foreach (glob($dir . '/backup-*.aiob.parts.json') ?: array() as $sc) {
            $data = json_decode(file_get_contents($sc), true);
            if (!is_array($data) || empty($data['file']) || empty($data['parts'])) {
                continue;
            }
            if (is_file($dir . '/' . $data['file'])) {
                continue; // whole file exists; the plain entry covers it
            }
            $names = array();
            $all = true;
            foreach ($data['parts'] as $pp) {
                if (!is_file($dir . '/' . $pp['name'])) {
                    $all = false;
                }
                $names[] = $pp['name'];
            }
            $out[] = array(
                'file' => $data['file'],
                'size' => (int) $data['size'],
                'mtime' => filemtime($sc),
                'parts' => count($data['parts']),
                'parts_list' => $names,
                'parts_complete' => $all,
            );
        }
        usort($out, function ($a, $b) { return $b['mtime'] - $a['mtime']; });
        return $out;
    }

    public static function rrmdir($dir) {
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        }
        rmdir($dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
    }
}
