<?php

if (! defined('ABSPATH')) {
    exit;
}

class Ibs_Webmcp_For_Wpforms_Logger
{
    /**
     * Get log directory path
     */
    public static function get_log_dir()
    {
        $upload_dir = wp_upload_dir();
        return trailingslashit($upload_dir['basedir']) . 'ibs-webmcp-for-wpforms-logs/';
    }

    /**
     * Get log file path
     */
    public static function get_log_file()
    {
        return self::get_log_dir() . 'ibs-webmcp-for-wpforms.log';
    }

    /**
     * Initialize logger
     */
    public static function init()
    {
        $log_dir  = self::get_log_dir();
        $log_file = self::get_log_file();

        /*
         * Create log directory
         */
        if (! file_exists($log_dir)) {
            wp_mkdir_p($log_dir);
        }

        /*
         * Protect directory from direct access
         */
        self::protect_directory($log_dir);


        /*
         * Rotate logs when file size exceeds 10MB
         */
        if (
            file_exists($log_file) &&
            filesize($log_file) >= 10 * 1024 * 1024
        ) {

            $archive_file = $log_dir .
                'ibs-webmcp-for-wpforms-' .
                current_time('Y-m-d-H-i-s') .
                '.log';


            if (function_exists('wp_filesystem')) {

                global $wp_filesystem;

                if (empty($wp_filesystem)) {
                    require_once ABSPATH . '/wp-admin/includes/file.php';
                    WP_Filesystem();
                }

                $wp_filesystem->move(
                    $log_file,
                    $archive_file,
                    true
                );

            } else {

                // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
                rename($log_file, $archive_file);
            }
        }


        /*
         * Create empty log file
         */
        if (! file_exists($log_file)) {

            self::write_file(
                $log_file,
                ''
            );
        }
    }


    /**
     * Write log entry
     */
    public static function log($message)
    {

        self::init();

        $log_file = self::get_log_file();


        $entry = sprintf(
            "[%s] %s\n",
            current_time('mysql'),
            sanitize_text_field($message)
        );


        self::write_file(
            $log_file,
            $entry,
            true
        );
    }


    /**
     * Write files using WP Filesystem
     */
    private static function write_file($file, $content, $append = false)
    {

        require_once ABSPATH . '/wp-admin/includes/file.php';

        global $wp_filesystem;


        if (empty($wp_filesystem)) {
            WP_Filesystem();
        }


        if ($append && file_exists($file)) {

            $existing = $wp_filesystem->get_contents($file);

            $content = $existing . $content;
        }


        return $wp_filesystem->put_contents(
            $file,
            $content,
            FS_CHMOD_FILE
        );
    }


    /**
     * Protect log directory
     */
    private static function protect_directory($log_dir)
    {

        /*
         * Block direct access through Apache
         */
        $htaccess = $log_dir . '.htaccess';

        if (! file_exists($htaccess)) {

            self::write_file(
                $htaccess,
                "Deny from all"
            );
        }


        /*
         * Prevent directory browsing
         */
        $index_file = $log_dir . 'index.php';

        if (! file_exists($index_file)) {

            self::write_file(
                $index_file,
                "<?php\n// Silence is golden."
            );
        }
    }
}
