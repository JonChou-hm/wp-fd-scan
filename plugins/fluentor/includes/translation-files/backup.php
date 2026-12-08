<?php

/**
 * Translation file editor — Backup
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// This module manages local translation-file backups in the plugin-owned override
// directory. WP_Filesystem's credential-dependent API is not suitable for these
// server-side file operations, so direct PHP functions are used deliberately.
// phpcs:disable WordPress.WP.AlternativeFunctions

// === fluentor_is_protected_path+fluentor_create_translation_backup+fluentor_get_translation_backups+fluentor_diff_po_files ===
function fluentor_is_protected_path($path)
{
    if (FLUENTOR_FS_PROTECT <= 0) {
        return false;
    }
    $fluentor_dir = FLUENTOR_TRANSLATION_FILES_BASE_DIR;
    // Fluentor override directory is always safe
    if (strpos($path, $fluentor_dir) === 0) {
        return false;
    }
    $wp_lang_dir = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
    // System language directories are protected
    if (strpos($path, trailingslashit($wp_lang_dir)) === 0) {
        return true;
    }
    return false;
}

/**
 * Create a timestamped backup of a PO file, pruning old backups.
 *
 * @param string $po_path Path to the PO file
 * @return string|false Backup path or false on failure
 */
function fluentor_create_translation_backup($po_path)
{
    $max = defined('FLUENTOR_BACKUP_COUNT') ? (int) FLUENTOR_BACKUP_COUNT : 5;
    if ($max <= 0 || !file_exists($po_path)) {
        return false;
    }

    $dir = dirname($po_path);
    $basename = basename($po_path, '.po');
    $timestamp = gmdate('YmdHis');
    $backup_path = trailingslashit($dir) . $basename . '-' . $timestamp . '.po.bak';

    if (!copy($po_path, $backup_path)) {
        return false;
    }

    // Prune old backups exceeding the limit
    $pattern = trailingslashit($dir) . $basename . '-*.po.bak';
    $existing = glob($pattern);
    if (is_array($existing) && count($existing) > $max) {
        // Sort oldest first (by filename which contains timestamp)
        sort($existing);
        $to_delete = array_slice($existing, 0, count($existing) - $max);
        foreach ($to_delete as $old) {
            wp_delete_file($old);
        }
    }

    return $backup_path;
}

/**
 * Get all backups for a PO file, sorted newest first.
 *
 * @param string $po_path Path to the PO file
 * @return array[] Each entry: [path, timestamp, size, date_display]
 */
function fluentor_get_translation_backups($po_path)
{
    $dir = dirname($po_path);
    $basename = basename($po_path, '.po');
    $pattern = trailingslashit($dir) . $basename . '-*.po.bak';
    $files = glob($pattern);
    if (!is_array($files) || empty($files)) {
        return [];
    }

    $backups = [];
    foreach ($files as $fp) {
        $fn = basename($fp, '.po.bak');
        // Extract timestamp from filename: {slug}-{locale}-{YmdHis}
        $ts_str = substr($fn, strrpos($fn, '-') + 1);
        $ts = (strlen($ts_str) === 14 && is_numeric($ts_str)) ? strtotime(
            substr($ts_str, 0, 4) . '-' . substr($ts_str, 4, 2) . '-' . substr($ts_str, 6, 2) . ' ' .
                substr($ts_str, 8, 2) . ':' . substr($ts_str, 10, 2) . ':' . substr($ts_str, 12, 2)
        ) : filemtime($fp);
        $backups[] = [
            'path' => $fp,
            'timestamp' => $ts,
            'size' => filesize($fp),
            'date_display' => $ts ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $ts) : basename($fp),
        ];
    }

    // Sort newest first
    usort($backups, function ($a, $b) {
        return $b['timestamp'] - $a['timestamp'];
    });

    return $backups;
}

/**
 * Whether a translation backup file path is safely contained in the
 * plugin-owned override directory.
 *
 * Prevents arbitrary path traversal / arbitrary file access via the
 * backup_path POST parameter used by restore/diff handlers.
 *
 * @param string $path Candidate backup file path.
 * @return bool
 */
function fluentor_is_safe_translation_backup_path($path)
{
    $path = is_string($path) ? $path : '';
    if ($path === '' || !file_exists($path)) {
        return false;
    }

    $base_dir = wp_normalize_path(FLUENTOR_TRANSLATION_FILES_BASE_DIR);
    $normalized_path = wp_normalize_path($path);
    $real_path = wp_normalize_path((string) realpath($path));
    $real_base = wp_normalize_path((string) realpath($base_dir));

    if ($real_base === '' || $real_path === '') {
        return false;
    }

    // Must live inside the plugin override tree and be a .po.bak backup file.
    return 0 === strpos($real_path, trailingslashit($real_base))
        && substr($real_path, -7) === '.po.bak';
}

/**
 * Generate a simple line-based diff between the current PO and a backup.
 *
 * @param string $po_path Current PO file path
 * @param string $backup_path Backup file path
 * @return string HTML diff output
 */
function fluentor_diff_po_files($po_path, $backup_path)
{
    if (!file_exists($po_path) || !file_exists($backup_path)) {
        return '<p><em>' . esc_html__('One of the files is missing.', 'fluentor') . '</em></p>';
    }

    $current = file($po_path, FILE_IGNORE_NEW_LINES);
    $backup = file($backup_path, FILE_IGNORE_NEW_LINES);
    if ($current === false || $backup === false) {
        return '<p><em>' . esc_html__('Could not read files for comparison.', 'fluentor') . '</em></p>';
    }

    // Simple line-by-line diff
    $html = '<pre class="fluentor-diff" style="font-family:monospace;font-size:12px;line-height:1.6;max-height:500px;overflow-y:auto;background:#f8fafc;padding:12px;border:1px solid #d8dde6;">';
    $max = max(count($current), count($backup));
    for ($i = 0; $i < $max; $i++) {
        $cl = isset($current[$i]) ? $current[$i] : null;
        $bl = isset($backup[$i]) ? $backup[$i] : null;
        if ($cl === $bl) {
            if ($cl !== null) {
                $html .= '<span style="color:#50575e;">  ' . esc_html($cl) . '</span>' . "\n";
            }
        } else {
            if ($bl !== null) {
                $html .= '<span style="color:#d63638;background:#fcf0f1;">- ' . esc_html($bl) . '</span>' . "\n";
            }
            if ($cl !== null) {
                $html .= '<span style="color:#0a7a3d;background:#edfaf1;">+ ' . esc_html($cl) . '</span>' . "\n";
            }
        }
    }
    $html .= '</pre>';
    return $html;
}

/**
 * AJAX handler: restore a backup file over the current PO.
 */
// phpcs:enable WordPress.WP.AlternativeFunctions
