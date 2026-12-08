<?php
/**
 * Shared compatibility helpers.
 */

defined('ABSPATH') || exit;

if (!function_exists('pbggl_filesystem')) {
    /**
     * Return an initialized WordPress filesystem instance.
     *
     * @return WP_Filesystem_Base|null
     */
    function pbggl_filesystem() {
        global $wp_filesystem;

        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        if (!WP_Filesystem()) {
            return null;
        }

        return $wp_filesystem;
    }
}

if (!function_exists('pbggl_get_file_contents')) {
    function pbggl_get_file_contents($path) {
        $filesystem = pbggl_filesystem();
        if (!$filesystem || !is_string($path) || !$filesystem->exists($path)) {
            return false;
        }

        return $filesystem->get_contents($path);
    }
}

if (!function_exists('pbggl_put_file_contents')) {
    function pbggl_put_file_contents($path, $contents) {
        $filesystem = pbggl_filesystem();
        if (!$filesystem || !is_string($path)) {
            return false;
        }

        $dir = dirname($path);
        if (!$filesystem->is_dir($dir)) {
            wp_mkdir_p($dir);
        }

        return $filesystem->put_contents($path, (string) $contents, FS_CHMOD_FILE);
    }
}

if (!function_exists('pbggl_append_file_contents')) {
    function pbggl_append_file_contents($path, $contents) {
        $existing = '';
        if (is_file($path)) {
            $existing = pbggl_get_file_contents($path);
            if (false === $existing) {
                return false;
            }
        }

        return pbggl_put_file_contents($path, $existing . (string) $contents);
    }
}

if (!function_exists('pbggl_move_file')) {
    function pbggl_move_file($source, $destination) {
        $filesystem = pbggl_filesystem();
        if (!$filesystem || !is_string($source) || !is_string($destination) || !$filesystem->exists($source)) {
            return false;
        }

        $dir = dirname($destination);
        if (!$filesystem->is_dir($dir)) {
            wp_mkdir_p($dir);
        }

        return $filesystem->move($source, $destination, true);
    }
}

if (!function_exists('pbggl_delete_file')) {
    function pbggl_delete_file($path) {
        if (!is_string($path) || '' === $path || !is_file($path)) {
            return false;
        }

        return wp_delete_file($path);
    }
}

if (!function_exists('pbggl_delete_directory')) {
    function pbggl_delete_directory($path) {
        $filesystem = pbggl_filesystem();
        if (!$filesystem || !is_string($path) || '' === $path || !$filesystem->is_dir($path)) {
            return false;
        }

        return $filesystem->rmdir($path);
    }
}

if (!function_exists('pbggl_csv_line')) {
    function pbggl_csv_line(array $fields) {
        $escaped = [];
        foreach ($fields as $field) {
            if (is_bool($field)) {
                $field = $field ? '1' : '0';
            } elseif (is_scalar($field) || null === $field) {
                $field = (string) $field;
            } else {
                $field = wp_json_encode($field);
            }

            $field = str_replace('"', '""', (string) $field);
            if (preg_match('/[",\r\n]/', $field)) {
                $field = '"' . $field . '"';
            }
            $escaped[] = $field;
        }

        return implode(',', $escaped) . "\n";
    }
}

if (!function_exists('pbggl_external_https_url')) {
    /**
     * Validate a user-configured endpoint before any server-side request.
     *
     * @return string|false
     */
    function pbggl_external_https_url($url) {
        if (!is_string($url) || trim($url) === '') {
            return false;
        }
        $url = esc_url_raw(trim($url), ['https']);
        if ($url === '' || strtolower((string)wp_parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            return false;
        }
        if (function_exists('wp_http_validate_url') && !wp_http_validate_url($url)) {
            return false;
        }
        return rtrim($url, '/');
    }
}
