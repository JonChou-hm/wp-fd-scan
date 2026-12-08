<?php

if (! defined('ABSPATH')) {
    exit;
}

class IBS_WebMCP_For_Ninja_Forms_Logger
{
    private static $log_dir = '';

    private static $log_file = '';

    public const MAX_LOG_SIZE = 10485760;

    public static function init()
    {

        $upload_dir = wp_upload_dir();

        self::$log_dir  = trailingslashit($upload_dir['basedir']) . IBS_WEBMCP_FOR_NINJA_FORMS_LOGS . '/';
        self::$log_file = self::$log_dir . IBS_WEBMCP_FOR_NINJA_FORMS_SLUG .'.log';

        if (! file_exists(self::$log_dir)) {
            self::create_log_directory();
        }
    }


    private static function create_log_directory()
    {

        if (! file_exists(self::$log_dir)) {
            wp_mkdir_p(self::$log_dir);
        }

        $index = self::$log_dir . 'index.php';

        if (! file_exists($index)) {
            file_put_contents(
                $index,
                "<?php\n// Silence is golden."
            );
        }

        $htaccess = self::$log_dir . '.htaccess';

        if (! file_exists($htaccess)) {
            file_put_contents(
                $htaccess,
                "Order deny,allow\nDeny from all"
            );
        }

        if (! file_exists(self::$log_file)) {
            file_put_contents(self::$log_file, '');
        }
    }

    private static function rotate_log()
    {

        if (
            file_exists(self::$log_file) &&
            filesize(self::$log_file) >= self::MAX_LOG_SIZE
        ) {

            $archive_file = self::$log_dir . IBS_WEBMCP_FOR_NINJA_FORMS_SLUG . '-' . current_time('Y-m-d-H-i-s') . '.log';

            // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
            if (rename(self::$log_file, $archive_file)) {

                global $wp_filesystem;

                if (! function_exists('WP_Filesystem')) {
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                }

                if (WP_Filesystem() && ! $wp_filesystem->exists(self::$log_file)) {
                    $wp_filesystem->put_contents(self::$log_file, '');
                }
            }

            file_put_contents(self::$log_file, '');
        }
    }

    public static function log($message, $level = 'INFO')
    {

        if (empty(self::$log_file)) {
            self::init();
        }

        self::rotate_log();

        if (is_array($message) || is_object($message)) {
            $message = wp_json_encode($message);
        }

        $ibs_webmcp_for_ninja_forms_entry = sprintf(
            "[%s] [%s] %s%s",
            current_time('mysql'),
            strtoupper($level),
            $message,
            PHP_EOL
        );

        file_put_contents(
            self::$log_file,
            $ibs_webmcp_for_ninja_forms_entry,
            FILE_APPEND | LOCK_EX
        );
    }

    public static function start_request($parameters = array())
    {
        self::write_separator();

        if (! empty($parameters)) {

            $clean_parameters = array();

            foreach ($parameters as $key => $value) {

                $clean_key = preg_replace('/_\d+$/', '', $key);

                $clean_parameters[$clean_key] = $value;
            }

            self::log($clean_parameters, 'PARAMS');
        }
    }

    public static function get_log_file()
    {

        if (empty(self::$log_file)) {
            self::init();
        }
        return self::$log_file;
    }

    public static function get_log_contents()
    {

        if (empty(self::$log_file)) {
            self::init();
        }

        if (! file_exists(self::$log_file)) {
            return '';
        }

        return file_get_contents(self::$log_file);
    }

    private static function write_separator()
    {
        if (empty(self::$log_file)) {
            self::init();
        }

        file_put_contents(
            self::$log_file,
            str_repeat('=', 60) . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
}
