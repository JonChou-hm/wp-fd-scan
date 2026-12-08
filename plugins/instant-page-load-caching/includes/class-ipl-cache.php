<?php
if (!defined('ABSPATH')) {
    exit;
}

class IPL_Cache {
    private $file_system;

    public function __construct() {
        global $wp_filesystem;
        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();
        $this->file_system = $wp_filesystem;

        if (get_option('ipl_cache_enabled') === '1') {
            add_action('template_redirect', array($this, 'start_cache'), 1);
        }
    }

    public function start_cache() {
        ob_start(array($this, 'cache_callback'));
    }

    public function cache_callback($buffer) {
        global $wp_filesystem;

        // Properly sanitize $_SERVER['REQUEST_URI']
        $request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';

        if (!empty($request_uri)) {
            $cache_dir = ipl_cache_get_cache_dir();
            $cache_file = $cache_dir . md5($request_uri) . '.html';

            // Ensure directory exists before writing
            if (!file_exists($cache_dir)) {
                wp_mkdir_p($cache_dir);
            }

            // Use WP_Filesystem API instead of is_writable()
            if ($wp_filesystem->is_writable($cache_dir)) {
                $wp_filesystem->put_contents($cache_file, $buffer, FS_CHMOD_FILE);
            }
        }
        
        return $buffer;
    }
}
