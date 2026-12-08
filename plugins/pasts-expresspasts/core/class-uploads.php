<?php

if (!defined('ABSPATH')) {
    exit;
}

class Pasts_Express_Uploads_Files
{
    private const PLUGIN_SLUG = 'pasts-expresspasts';

    public static function upload_to_plugin_uploads($name, $content, $subdir = '')
    {
        $normalized_subdir = self::normalize_subdir($subdir);
        $upload_filter = static function ($dirs) use ($normalized_subdir) {
            $target_subdir = '/' . self::PLUGIN_SLUG;
            if ($normalized_subdir !== '') {
                $target_subdir .= '/' . $normalized_subdir;
            }

            $dirs['subdir'] = $target_subdir;
            $dirs['path'] = $dirs['basedir'] . $target_subdir;
            $dirs['url'] = $dirs['baseurl'] . $target_subdir;
            return $dirs;
        };

        add_filter('upload_dir', $upload_filter);
        $upload = wp_upload_bits($name, null, $content);
        remove_filter('upload_dir', $upload_filter);

        return $upload;
    }

    public static function get_directory_path($subdir = '')
    {
        $uploads = wp_upload_dir();
        $path = trailingslashit($uploads['basedir']) . self::PLUGIN_SLUG;
        $normalized_subdir = self::normalize_subdir($subdir);
        if ($normalized_subdir !== '') {
            $path = trailingslashit($path) . $normalized_subdir;
        }

        return trailingslashit($path);
    }

    public static function ensure_directory($subdir = '')
    {
        $directory = self::get_directory_path($subdir);
        wp_mkdir_p($directory);
        return $directory;
    }

    public static function append_file($subdir, $file_name, $content)
    {
        return self::write_file($subdir, $file_name, $content, true);
    }

    public static function write_file($subdir, $file_name, $content, $append = false)
    {
        $path = self::get_file_path($subdir, $file_name, true);
        $flags = $append ? FILE_APPEND : 0;
        $result = file_put_contents($path, (string) $content, $flags | LOCK_EX);

        if ($result === false) {
            return false;
        }

        global $wp_filesystem;

        if (defined('FS_CHMOD_FILE')) {
            if (empty($wp_filesystem)) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                WP_Filesystem();
            }

            if ($wp_filesystem && method_exists($wp_filesystem, 'chmod')) {
                $wp_filesystem->chmod($path, FS_CHMOD_FILE);
            }
        }

        return true;
    }

    public static function read_file($subdir, $file_name, $legacy_path = '')
    {
        $path = self::get_file_path($subdir, $file_name, false);
        if (is_readable($path)) {
            $content = file_get_contents($path);
            return is_string($content) ? $content : false;
        }

        if (is_string($legacy_path) && $legacy_path !== '' && is_readable($legacy_path)) {
            $content = file_get_contents($legacy_path);
            if (is_string($content) && $content !== '') {
                self::write_file($subdir, $file_name, $content);
            }
            return is_string($content) ? $content : false;
        }

        return false;
    }

    public static function read_json_file($subdir, $file_name, $legacy_path = '')
    {
        $json = self::read_file($subdir, $file_name, $legacy_path);
        if (!is_string($json) || $json === '') {
            return array();
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return array();
        }

        return $decoded;
    }

    public static function file_exists($subdir, $file_name, $legacy_path = '')
    {
        $path = self::get_file_path($subdir, $file_name, false);
        if (file_exists($path)) {
            return true;
        }

        return is_string($legacy_path) && $legacy_path !== '' && file_exists($legacy_path);
    }

    public static function read_log_files($subdir)
    {
        $files = array();
        $dir = self::get_directory_path($subdir);
        if (!is_dir($dir) || !is_readable($dir)) {
            return $files;
        }

        $entries = scandir($dir);
        if (!is_array($entries)) {
            return $files;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = trailingslashit($dir) . $entry;
            if (!is_file($path) || pathinfo($entry, PATHINFO_EXTENSION) !== 'log') {
                continue;
            }

            $name = pathinfo($entry, PATHINFO_FILENAME);
            $date = explode('_', $name)[1] ?? '';
            $files[] = array(
                'name' => $entry,
                'day'  => $date,
            );
        }

        usort($files, static function ($a, $b) {
            return strcmp((string) ($b['day'] ?? ''), (string) ($a['day'] ?? ''));
        });

        return $files;
    }

    public static function delete_file($subdir, $file_name)
    {
        $path = self::get_file_path($subdir, $file_name, false);
        if (is_file($path)) {
            wp_delete_file($path);
        }
    }

    private static function get_file_path($subdir, $file_name, $ensure_directory)
    {
        $safe_file_name = basename((string) $file_name);
        $directory = $ensure_directory ? self::ensure_directory($subdir) : self::get_directory_path($subdir);
        return $directory . $safe_file_name;
    }

    private static function normalize_subdir($subdir)
    {
        $subdir = trim((string) $subdir, '/');
        if ($subdir === '') {
            return '';
        }

        $parts = explode('/', $subdir);
        $parts = array_map('sanitize_file_name', $parts);
        $parts = array_filter($parts);
        return implode('/', $parts);
    }
}
