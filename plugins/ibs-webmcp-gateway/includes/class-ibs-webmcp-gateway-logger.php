<?php

if (! defined('ABSPATH')) {
    exit;
}
class Ibs_Webmcp_Gateway_Logger
{
    private static function get_log_file()
    {

        $upload_dir = wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/ibs-webmcp-gateway-logs';

        if (!file_exists($log_dir)) {

            wp_mkdir_p($log_dir);
        }

        $index_file = $log_dir . '/index.php';

        if (!file_exists($index_file)) {

            file_put_contents(
                $index_file,
                "<?php\n// Silence is golden."
            );
        }

        $htaccess_file = $log_dir . '/.htaccess';

        if (!file_exists($htaccess_file)) {

            file_put_contents(
                $htaccess_file,
                "Require all denied"
            );
        }

        return $log_dir . '/ibs-webmcp-gateway.log';
    }

    public static function log($ibs_webmcp_gateway_message, $type = 'INFO')
    {

        if (! get_option('ibs_webmcp_gateway_enable_logs', 1)) {
            if ($ibs_webmcp_gateway_message !== 'Logging enabled by admin') {
                return;
            }
        }

        $log_file = self::get_log_file();

        if (file_exists($log_file) && filesize($log_file) > 5 * 1024 * 1024) {
            if (function_exists('wp_delete_file')) {
                wp_delete_file($log_file);
            }
        }

        $ibs_webmcp_gateway_message = sanitize_text_field($ibs_webmcp_gateway_message);

        $time = current_time('Y-m-d H:i:s');

        $line = "[{$time}] [{$type}] {$ibs_webmcp_gateway_message}" . PHP_EOL;

        file_put_contents($log_file, $line, FILE_APPEND | LOCK_EX);
    }


    public static function get_logs()
    {

        $log_file = self::get_log_file();

        if (! file_exists($log_file)) {
            return [];
        }

        $lines = file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        return array_reverse($lines);
    }

}
