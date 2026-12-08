<?php
if (!defined('ABSPATH')) exit;

/**
 * Thin wrapper over WP_Filesystem so the plugin reads and writes files the WordPress way
 * instead of calling file_get_contents()/file_put_contents() directly (some hosts block
 * the raw functions, and WordPress.org asks plugins to use the Filesystem API).
 *
 * read() returns the file contents or false. write() creates/overwrites a file. Both
 * initialise WP_Filesystem on first use. These are for LOCAL files only.
 */
class WPMM_FS {

    protected static $fs = null;

    protected static function fs() {
        if (self::$fs !== null) return self::$fs;
        if (!function_exists('WP_Filesystem')) require_once ABSPATH . 'wp-admin/includes/file.php';
        if (!WP_Filesystem()) { self::$fs = false; return false; }
        global $wp_filesystem;
        self::$fs = $wp_filesystem;
        return self::$fs;
    }

    public static function read($path) {
        $fs = self::fs();
        if (!$fs) return false;
        if (!$fs->exists($path)) return false;
        return $fs->get_contents($path);
    }

    public static function write($path, $content) {
        $fs = self::fs();
        if (!$fs) return false;
        return $fs->put_contents($path, $content, defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : false);
    }
}
