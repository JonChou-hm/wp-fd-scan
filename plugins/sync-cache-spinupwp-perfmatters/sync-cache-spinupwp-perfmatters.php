<?php
/**
 * Plugin Name: Sync Cache for SpinupWP and Perfmatters
 * Description: Automatically synchronize cache purges between SpinupWP and Perfmatters
 * Version: 1.1.4
 * Author: La Boîte à Re
 * Author URI: https://www.laboiteare.fr
 * Donate link: https://buymeacoffee.com/reuhno
 * Text Domain: sync-cache-spinupwp-perfmatters
 * License: GPL2+
 */

// If this file is called directly, abort.
defined('ABSPATH') || exit;

// Define plugin constants
define('SYNCSP_VERSION', '1.1.4');
define('SYNCSP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SYNCSP_PLUGIN_FILE', __FILE__);
define('SYNCSP_PLUGIN_BASENAME', plugin_basename(__FILE__));


/**
 * Main plugin class
 */
class SyncCache_SpinupWP_Perfmatters {
    /**
     * Singleton instance
     *
     * @var SyncCache_SpinupWP_Perfmatters
     */
    private static $instance = null;

    /**
     * Logger instance
     *
     * @var SyncCache_Logger
     */
    private $logger;

    /**
     * SpinupWP handler instance
     *
     * @var SyncCache_SpinupWP_Handler
     */
    private $spinupwp_handler;

    /**
     * Perfmatters handler instance
     *
     * @var SyncCache_Perfmatters_Handler
     */
    private $perfmatters_handler;

    /**
     * Get plugin singleton instance
     *
     * @return SyncCache_SpinupWP_Perfmatters
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Private constructor to enforce singleton pattern
     */
    private function __construct() {
        $this->init();
    }

    /**
     * Initialize the plugin
     */
    private function init() {
        // Load text domain
        add_action('plugins_loaded', array($this, 'load_textdomain'));

        // Initialize the logger first
        $this->logger = new SyncCache_Logger();

        // Initialize the handlers
        $this->perfmatters_handler = new SyncCache_Perfmatters_Handler($this->logger);
        $this->spinupwp_handler = new SyncCache_SpinupWP_Handler($this->logger);

        // Setup the hooks
        $this->setup_hooks();

    }

    /**
     * Setup plugin hooks
     */
    private function setup_hooks() {
        // When SpinupWP performs a cache purge, trigger Perfmatters cache purge
        add_action('spinupwp_site_purged', array($this->perfmatters_handler, 'purge_all_cache'));
        add_action('spinupwp_post_purged', array($this->perfmatters_handler, 'purge_post_cache'), 10, 2);
        add_action('spinupwp_url_purged', array($this->perfmatters_handler, 'purge_url_cache'), 10, 2);

        // When Perfmatters performs a cache purge, trigger SpinupWP cache purge
        $types = array('admin_post_', 'wp_ajax_');
        $actions = array(
            'perfmatters_clear_used_css',
            'perfmatters_clear_minified',
            'perfmatters_clear_minified_js',
            'perfmatters_clear_minified_css',
            'perfmatters_clear_post_used_css',
            'perfmatters_clear_local_fonts'
        );

        // Priority 9: run before Perfmatters' own handlers (priority 10), which end the request.
        foreach ($types as $type) {
            foreach ($actions as $action) {
                add_action($type . $action, array($this, 'handle_perfmatters_action'), 9);
            }
        }
    }

    /**
     * Handle Perfmatters action
     */
    public function handle_perfmatters_action() {
        $current_hook = current_action();
        $this->logger->log(
            sprintf(
            /* translators: %s: current hook name */
                __('Perfmatters action detected: %s', 'sync-cache-spinupwp-perfmatters'),
                $current_hook
            ),
            'info'
        );

        $action = $current_hook;

        // Same capability as Perfmatters requires for these actions.
        if (!current_user_can('manage_options')) {
            $this->logger->log(
                sprintf(
                /* translators: %s: current hook name */
                    __('Insufficient permissions for %s', 'sync-cache-spinupwp-perfmatters'),
                    $current_hook
                ),
                'error'
            );
            return;
        }

        // On a failed check we only skip the relay: Perfmatters' own handler runs after this one
        // and performs its own security check, so this plugin must never end the request.
        if (strpos($current_hook, 'admin_post_') === 0) {
            $action = str_replace('admin_post_', '', $current_hook);

            if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_key($_GET['_wpnonce']), $action)) {
                $this->logger->log(
                    sprintf(
                    /* translators: %s: action name */
                        __('Nonce verification failed for %s', 'sync-cache-spinupwp-perfmatters'),
                        $action
                    ),
                    'error'
                );
                return;
            }

        } elseif (strpos($current_hook, 'wp_ajax_') === 0) {
            $action = str_replace('wp_ajax_', '', $current_hook);

            // Most Perfmatters AJAX actions use the generic "perfmatters-nonce"; some, like the
            // "Clear Used CSS" button of the post edit screen, use a nonce named after the action.
            $nonce_ok = check_ajax_referer('perfmatters-nonce', 'nonce', false)
                || check_ajax_referer($action, 'nonce', false);

            if (!$nonce_ok) {
                $this->logger->log(
                    sprintf(
                    /* translators: %s: action name */
                        __('Nonce verification failed for %s', 'sync-cache-spinupwp-perfmatters'),
                        $action
                    ),
                    'error'
                );
                return;
            }
        }


        // Handle different types of Perfmatters actions
        if ($action === 'perfmatters_clear_used_css' && isset($_GET['type'])) {
            $css_type = sanitize_key($_GET['type']);
            $this->logger->log(
                sprintf(
                /* translators: %s: CSS type */
                    __('Perfmatters is clearing used CSS for type: %s', 'sync-cache-spinupwp-perfmatters'),
                    $css_type
                ),
                'info'
            );

            $url = $this->perfmatters_handler->get_url_from_type($css_type);

            if ($url) {
                $this->logger->log(
                    sprintf(
                    /* translators: %s: URL */
                        __('URL determined: %s', 'sync-cache-spinupwp-perfmatters'),
                        $url
                    ),
                    'info'
                );
                $this->spinupwp_handler->purge_url_cache($url);
            } else {
                $this->logger->log(
                    sprintf(
                    /* translators: %s: CSS type */
                        __('Could not determine URL for type: %s, performing full SpinupWP purge', 'sync-cache-spinupwp-perfmatters'),
                        $css_type
                    ),
                    'warning'
                );
                $this->spinupwp_handler->purge_all_cache();
            }
        } elseif ($action === 'perfmatters_clear_post_used_css' && !empty($_POST['post_id'])) {
            $post_id = absint($_POST['post_id']);
            $this->logger->log(
                sprintf(
                /* translators: %d: post ID */
                    __('Perfmatters is clearing used CSS for post ID: %d', 'sync-cache-spinupwp-perfmatters'),
                    $post_id
                ),
                'info'
            );

            if (!$post_id || !get_post($post_id)) {
                $this->logger->log(
                    sprintf(
                    /* translators: %d: post ID */
                        __('Invalid post ID: %d, performing full SpinupWP purge', 'sync-cache-spinupwp-perfmatters'),
                        $post_id
                    ),
                    'warning'
                );
                $this->spinupwp_handler->purge_all_cache();
                return;
            }

            $this->spinupwp_handler->purge_post_cache($post_id);
        } else {
            $this->logger->log(
                __('Perfmatters is performing an action that requires full SpinupWP cache purge', 'sync-cache-spinupwp-perfmatters'),
                'info'
            );
            $this->spinupwp_handler->purge_all_cache();
        }
    }

    /**
     * Load the plugin text domain
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'sync-cache-spinupwp-perfmatters',
            false,
            dirname(SYNCSP_PLUGIN_BASENAME) . '/languages'
        );
    }

    // Ajouter ces méthodes à la classe SyncCache_SpinupWP_Perfmatters
    public function get_perfmatters_handler() {
        return $this->perfmatters_handler;
    }

    public function get_spinupwp_handler() {
        return $this->spinupwp_handler;
    }

    public function get_logger() {
        return $this->logger;
    }
}

/**
 * Logger class for handling plugin logs
 */
class SyncCache_Logger {
    /**
     * Log file path
     *
     * @var string
     */
    private $log_file;

    /**
     * Discord webhook URL
     *
     * @var string
     */
    private $discord_webhook;


    /**
     * Constructor
     */
    public function __construct() {
        $this->log_file = defined('SYNCSP_LOG_FILE') ? SYNCSP_LOG_FILE : (defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : ABSPATH . 'wp-content') . '/syncsp-debug.log';
        $this->discord_webhook = defined('SYNCSP_DISCORD_WEBHOOK') ? SYNCSP_DISCORD_WEBHOOK : '';
    }

    /**
     * Log a message
     *
     * @param string $message Message to log
     * @param string $level Log level (info, warning, error)
     * @return void
     */
    public function log($message, $level = 'info') {
        if (!$this->is_logging_enabled()) {
            return;
        }

        $timestamp = current_time('mysql');
        $formatted_message = sprintf(
        /* translators: %1$s: timestamp, %2$s: log level, %3$s: message */
            __('[%1$s] [%2$s] %3$s', 'sync-cache-spinupwp-perfmatters'),
            $timestamp,
            $level,
            $message
        );

        // Log to file if enabled
        if ($this->is_file_logging_enabled()) {
            $this->log_to_file($formatted_message);
        }

        // Log to Discord if webhook is set
        if ($this->is_discord_logging_enabled()) {
            $this->log_to_discord($formatted_message);
        }

        // Allow other logging methods through filter
        do_action('syncsp_log', $message, $level, $timestamp);
    }

    /**
     * Check if any logging is enabled
     *
     * @return bool
     */
    private function is_logging_enabled() {
        return $this->is_file_logging_enabled() || $this->is_discord_logging_enabled();
    }

    /**
     * Check if file logging is enabled
     *
     * @return bool
     */
    private function is_file_logging_enabled() {
        return defined('SYNCSP_FILE_LOGGING') && SYNCSP_FILE_LOGGING;
    }

    /**
     * Check if Discord logging is enabled
     *
     * @return bool
     */
    private function is_discord_logging_enabled() {
        return !empty($this->discord_webhook);
    }

    /**
     * Log message to file
     *
     * @param string $message Formatted message
     */
    private function log_to_file($message) {
        $message .= PHP_EOL;
        $result = @file_put_contents($this->log_file, $message, FILE_APPEND);

        if (false === $result && defined('WP_DEBUG') && WP_DEBUG) {
            error_log(
                sprintf(
                /* translators: %s: log file path */
                    __('SyncCache: Failed to write to log file: %s', 'sync-cache-spinupwp-perfmatters'),
                    $this->log_file
                )
            );
        }
    }

    /**
     * Log message to Discord without embeds
     *
     * @param string $message Formatted message
     */
    private function log_to_discord($message) {
        $payload = json_encode(array(
            'content' => $message,
            'embeds' => [], // Tableau vide pour indiquer qu'aucun embed n'est souhaité
            'flags' => 4     // Flag 4 = SUPPRESS_EMBEDS
        ));

        wp_remote_post($this->discord_webhook, array(
            'headers' => array('Content-Type' => 'application/json'),
            'body'    => $payload,
            'timeout' => 5,
        ));
    }
}

/**
 * Perfmatters cache handler
 */
class SyncCache_Perfmatters_Handler {
    /**
     * Logger instance
     *
     * @var SyncCache_Logger
     */
    private $logger;

    /**
     * Constructor
     *
     * @param SyncCache_Logger $logger Logger instance
     */
    public function __construct($logger) {
        $this->logger = $logger;
    }

    /**
     * Purge all Perfmatters cache
     */
    public function purge_all_cache() {

        // Clear used CSS
        if (class_exists('\Perfmatters\CSS')) {
            \Perfmatters\CSS::clear_used_css();
            $this->logger->log(__('Perfmatters: Used CSS cleared successfully', 'sync-cache-spinupwp-perfmatters'), 'info');
        } else {
            $this->logger->log(__('Perfmatters: CSS class not found', 'sync-cache-spinupwp-perfmatters'), 'warning');
        }

        // Clear minified CSS and JS
        if (class_exists('\Perfmatters\Minify')) {
            \Perfmatters\Minify::clear_minified('css');
            \Perfmatters\Minify::clear_minified('js');
            $this->logger->log(__('Perfmatters: Minified CSS and JS cleared successfully', 'sync-cache-spinupwp-perfmatters'), 'info');
        } else {
            $this->logger->log(__('Perfmatters: Minify class not found', 'sync-cache-spinupwp-perfmatters'), 'warning');
        }

        // Clear local fonts
        if (class_exists('\Perfmatters\Fonts')) {
            \Perfmatters\Fonts::clear_local_fonts();
            $this->logger->log(__('Perfmatters: Local fonts cleared successfully', 'sync-cache-spinupwp-perfmatters'), 'info');
        } else {
            $this->logger->log(__('Perfmatters: Fonts class not found', 'sync-cache-spinupwp-perfmatters'), 'warning');
        }

    }

    /**
     * Purge Perfmatters cache for a specific post
     *
     * @param int|WP_Post $post Post ID or object
     * @param mixed $result Optional result from SpinupWP
     */
    public function purge_post_cache($post, $result = null) {
        $post_id = is_object($post) ? $post->ID : intval($post);

        $this->logger->log(
            sprintf(
            /* translators: %d: post ID */
                __('SpinupWP ➔ Purging Perfmatters cache for post ID: %d', 'sync-cache-spinupwp-perfmatters'),
                $post_id
            ),
            'info'
        );

        if (!$post_id || !get_post($post_id)) {
            $this->logger->log(
                sprintf(
                /* translators: %d: post ID */
                    __('Invalid post ID: %d', 'sync-cache-spinupwp-perfmatters'),
                    $post_id
                ),
                'warning'
            );
            return;
        }

        if (class_exists('\Perfmatters\CSS')) {
            \Perfmatters\CSS::clear_post_used_css($post_id);
            $this->logger->log(
                sprintf(
                /* translators: %d: post ID */
                    __('Perfmatters: Used CSS cleared for post ID: %d', 'sync-cache-spinupwp-perfmatters'),
                    $post_id
                ),
                'info'
            );
        } else {
            $this->logger->log(__('Perfmatters: CSS class not found', 'sync-cache-spinupwp-perfmatters'), 'warning');
        }
    }

    /**
     * Purge Perfmatters cache for a specific URL
     *
     * @param string $url URL to purge
     * @param bool $deleted Whether the URL was deleted
     */
    public function purge_url_cache($url, $deleted = false) {
        if (empty($url)) {
            $this->logger->log(__('SpinupWP ➔ Empty URL provided', 'sync-cache-spinupwp-perfmatters'), 'warning');
            return;
        }

        $this->logger->log(
            sprintf(
            /* translators: %s: URL */
                __('SpinupWP ➔ Purging Perfmatters cache for URL: %s', 'sync-cache-spinupwp-perfmatters'),
                $url
            ),
            'info'
        );

        // Try to convert the URL to a post ID
        $post_id = url_to_postid($url);

        if ($post_id) {
            $this->logger->log(
                sprintf(
                /* translators: %d: post ID */
                    __('URL corresponds to post ID: %d', 'sync-cache-spinupwp-perfmatters'),
                    $post_id
                ),
                'info'
            );

            if (class_exists('\Perfmatters\CSS')) {
                \Perfmatters\CSS::clear_post_used_css($post_id);
                $this->logger->log(
                    sprintf(
                    /* translators: %d: post ID */
                        __('Perfmatters: Used CSS cleared for post ID: %d', 'sync-cache-spinupwp-perfmatters'),
                        $post_id
                    ),
                    'info'
                );
            } else {
                $this->logger->log(__('Perfmatters: CSS class not found', 'sync-cache-spinupwp-perfmatters'), 'warning');
            }
        } else {
            $this->logger->log(__('URL does not correspond to any post, no Perfmatters action taken', 'sync-cache-spinupwp-perfmatters'), 'info');
        }

    }

    /**
     * Get URL from Perfmatters page type
     *
     * @param string $type Page type (front, home, page-123, etc.)
     * @return string|false URL or false if not found
     */
    public function get_url_from_type($type) {
        if (empty($type)) {
            return false;
        }

        $this->logger->log(
            sprintf(
            /* translators: %s: page type */
                __('Getting URL for page type: %s', 'sync-cache-spinupwp-perfmatters'),
                $type
            ),
            'info'
        );

        // Simple cases
        if ($type === 'front') {
            return home_url('/');
        }

        if ($type === 'home') {
            return get_permalink(get_option('page_for_posts'));
        }

        // Specific page (page-123)
        if (strpos($type, 'page-') === 0) {
            $post_id = intval(str_replace('page-', '', $type));
            $url = get_permalink($post_id);

            if ($url) {
                return $url;
            }

            $this->logger->log(
                sprintf(
                /* translators: %d: post ID */
                    __('Could not get permalink for page ID: %d', 'sync-cache-spinupwp-perfmatters'),
                    $post_id
                ),
                'warning'
            );
            return false;
        }

        // Post type archives
        if (strpos($type, 'archive-') === 0) {
            $post_type = str_replace('archive-', '', $type);
            $url = get_post_type_archive_link($post_type);

            if ($url) {
                return $url;
            }

            $this->logger->log(
                sprintf(
                /* translators: %s: post type */
                    __('Could not get archive link for post type: %s', 'sync-cache-spinupwp-perfmatters'),
                    $post_type
                ),
                'warning'
            );
            return false;
        }

        // Handle taxonomies and other page types
        if (in_array($type, array('post', 'single', 'category', 'tag', 'tax', 'archive', 'search', '404'))) {
            // Complex case - can be extended as needed
            $this->logger->log(
                sprintf(
                /* translators: %s: page type */
                    __('Complex page type: %s - not implemented', 'sync-cache-spinupwp-perfmatters'),
                    $type
                ),
                'info'
            );
            return false;
        }

        $this->logger->log(
            sprintf(
            /* translators: %s: page type */
                __('Unknown page type: %s', 'sync-cache-spinupwp-perfmatters'),
                $type
            ),
            'warning'
        );
        return false;
    }
}

/**
 * SpinupWP cache handler
 */
class SyncCache_SpinupWP_Handler {
    /**
     * Logger instance
     *
     * @var SyncCache_Logger
     */
    private $logger;

    /**
     * Constructor
     *
     * @param SyncCache_Logger $logger Logger instance
     */
    public function __construct($logger) {
        $this->logger = $logger;
    }

    /**
     * Purge all SpinupWP cache
     */
    public function purge_all_cache() {

        if (function_exists('spinupwp_purge_site')) {
            spinupwp_purge_site();
            $this->logger->log(__('SpinupWP: Full site cache purged successfully', 'sync-cache-spinupwp-perfmatters'), 'info');
        } else {
            $this->logger->log(__('SpinupWP: spinupwp_purge_site() function not found', 'sync-cache-spinupwp-perfmatters'), 'error');
        }

        do_action('syncsp_after_spinupwp_purge_all');
    }

    /**
     * Purge SpinupWP cache for a specific post
     *
     * @param int|WP_Post $post Post ID or object
     */
    public function purge_post_cache($post) {
        $post_id = is_object($post) ? $post->ID : intval($post);

        if (!$post_id || !get_post($post_id)) {
            $this->logger->log(
                sprintf(
                /* translators: %d: post ID */
                    __('Perfmatters ➔ Invalid post ID: %d', 'sync-cache-spinupwp-perfmatters'),
                    $post_id
                ),
                'warning'
            );
            return;
        }

        $this->logger->log(
            sprintf(
            /* translators: %d: post ID */
                __('Perfmatters ➔ Purging SpinupWP cache for post ID: %d', 'sync-cache-spinupwp-perfmatters'),
                $post_id
            ),
            'info'
        );

        // Get the post object
        $post = get_post($post_id);

        if (function_exists('spinupwp_purge_post')) {
            // Utiliser le getter au lieu d'accéder directement à la propriété privée
            remove_action('spinupwp_post_purged', array($GLOBALS['syncsp_instance']->get_perfmatters_handler(), 'purge_post_cache'), 10);

            spinupwp_purge_post($post);
            $this->logger->log(
                sprintf(
                /* translators: %d: post ID */
                    __('SpinupWP: Cache purged for post ID: %d', 'sync-cache-spinupwp-perfmatters'),
                    $post_id
                ),
                'info'
            );

            // Re-ajouter notre hook
            add_action('spinupwp_post_purged', array($GLOBALS['syncsp_instance']->get_perfmatters_handler(), 'purge_post_cache'), 10, 2);
        } else {
            $this->logger->log(__('SpinupWP: spinupwp_purge_post() function not found, falling back to full site purge', 'sync-cache-spinupwp-perfmatters'), 'warning');
            $this->purge_all_cache();
        }

    }

    /**
     * Purge SpinupWP cache for a specific URL
     *
     * @param string $url URL to purge
     */
    public function purge_url_cache($url) {
        if (empty($url)) {
            $this->logger->log(__('Perfmatters ➔ Empty URL provided', 'sync-cache-spinupwp-perfmatters'), 'warning');
            return;
        }

        $this->logger->log(
            sprintf(
            /* translators: %s: URL */
                __('Perfmatters ➔ Purging SpinupWP cache for URL: %s', 'sync-cache-spinupwp-perfmatters'),
                $url
            ),
            'info'
        );

        if (function_exists('spinupwp_purge_url')) {
            // Utiliser un getter au lieu d'accéder directement à la propriété privée
            remove_action('spinupwp_url_purged', array($GLOBALS['syncsp_instance']->get_perfmatters_handler(), 'purge_url_cache'), 10);

            spinupwp_purge_url($url);
            $this->logger->log(
                sprintf(
                /* translators: %s: URL */
                    __('SpinupWP: Cache purged for URL: %s', 'sync-cache-spinupwp-perfmatters'),
                    $url
                ),
                'info'
            );

            // Re-ajouter l'action
            add_action('spinupwp_url_purged', array($GLOBALS['syncsp_instance']->get_perfmatters_handler(), 'purge_url_cache'), 10, 2);
        } else {
            $this->logger->log(__('SpinupWP: spinupwp_purge_url() function not found, falling back to full site purge', 'sync-cache-spinupwp-perfmatters'), 'warning');
            $this->purge_all_cache();
        }

        do_action('syncsp_after_spinupwp_purge_url', $url);
    }
}

/**
 * Initialize the plugin
 */
function syncsp_init() {
    $GLOBALS['syncsp_instance'] = SyncCache_SpinupWP_Perfmatters::get_instance();
    return $GLOBALS['syncsp_instance'];
}

// Start the plugin
add_action('plugins_loaded', 'syncsp_init', 5);