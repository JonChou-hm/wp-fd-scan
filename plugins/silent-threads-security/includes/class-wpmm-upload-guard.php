<?php
if (!defined('ABSPATH')) exit;

class WPMM_Upload_Guard {

    public static function init() {
        add_filter('wp_handle_upload_prefilter', [__CLASS__, 'validate_upload']);
        // WordPress 7.2 processes images in the browser and sends each generated sub-size through
        // wp_handle_sideload() (POST /wp/v2/media/{id}/sideload), which only runs this filter. Raw-body
        // POST /wp/v2/media uploads use it too. Same checks for both paths.
        add_filter('wp_handle_sideload_prefilter', [__CLASS__, 'validate_upload']);
    }

    public static function validate_upload($file) {
        if (!empty($file['error'])) return $file;
        if (empty($file['tmp_name']) || !is_readable($file['tmp_name'])) return $file;

        // Only guard real MEDIA-library uploads. Plugin and theme installs (and other admin
        // uploads) go through WordPress's own secure installer and legitimately contain PHP
        // inside a zip - never block those, or the admin can't install plugins/themes.
        if (self::is_admin_install_upload($file)) return $file;

        $content = @file_get_contents($file['tmp_name'], false, null, 0, 65536);
        if ($content === false) return $file;

        if (self::contains_php_tag($content)) {
            return self::reject($file, 'This file contains PHP code and cannot be uploaded, regardless of its file extension - WordPress media uploads must never be able to execute server-side code.');
        }

        $claimed_is_image = strpos($file['type'] ?? '', 'image/') === 0;
        if ($claimed_is_image && strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'svg') {
            $real_mime = self::sniff_real_mime($file['tmp_name']);
            if ($real_mime && strpos($real_mime, 'image/') !== 0) {
                return self::reject($file, "This file is named and labeled as an image, but its genuine content was detected as '{$real_mime}', not an image - the file was rejected because its real content does not match what it claims to be.");
            }
        }

        if (self::is_svg($file) && self::svg_contains_script($content)) {
            return self::reject($file, 'This SVG file contains an embedded <script> tag or an on*= event handler attribute, which can execute in a visitor\'s browser when the SVG is viewed directly (a real, well-known stored-XSS vector) - it was rejected.');
        }

        return $file;
    }

    // True when the current request is a plugin/theme upload or any non-media upload,
    // so the PHP-in-file guard (meant for the Media Library) does not block it.
    protected static function is_admin_install_upload($file) {
        // Zip archives are never valid Media Library items; they are plugin/theme installs,
        // backups, imports, etc. Let WordPress's own handlers deal with them.
        $name = strtolower($file['name'] ?? '');
        $type = strtolower($file['type'] ?? '');
        if (substr($name, -4) === '.zip' || $type === 'application/zip' || $type === 'application/x-zip-compressed') {
            return true;
        }
        // Plugin/theme upload screens post to update.php with these actions.
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only used to detect the installer screen; WordPress verifies its own nonce.
        if (in_array($action, ['upload-plugin', 'upload-theme'], true)) return true;
        return false;
    }

    protected static function contains_php_tag($content) {
        return strpos($content, '<?php') !== false || strpos($content, '<?=') !== false;
    }

    protected static function sniff_real_mime($tmp_path) {
        if (!function_exists('finfo_open')) return null;
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if (!$finfo) return null;
        $mime = finfo_file($finfo, $tmp_path);
        // finfo objects are freed automatically since PHP 8.1; finfo_close() is deprecated in PHP 8.5.
        if (PHP_VERSION_ID < 80100) finfo_close($finfo); // phpcs:ignore PHPCompatibility
        return $mime ?: null;
    }

    protected static function is_svg($file) {
        return strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) === 'svg' || ($file['type'] ?? '') === 'image/svg+xml';
    }

    protected static function svg_contains_script($content) {
        if (stripos($content, '<script') !== false) return true;
        return (bool) preg_match('/\son\w+\s*=/i', $content);
    }

    protected static function reject($file, $message) {
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('upload_rejected', $file['name'], $message);
        }
        $file['error'] = $message;
        return $file;
    }
}
