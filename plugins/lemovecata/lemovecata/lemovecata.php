<?php
/**
 * Plugin Name:       LeMoveCATA
 * Plugin URI:        https://www.laojiang.me/lemovecata.html
 * Description:       批量移动 WordPress 文章分类，支持搜索筛选、分页与多文章类型。
 * Version:           1.3.5
 * Requires at least: 5.0
 * Requires PHP:      7.4
 * Author:            老蒋
 * Author URI:        https://www.laojiang.me/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lemovecata
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LEMOVECATA_VERSION')) {
    define('LEMOVECATA_VERSION', '1.3.5');
}
if (!defined('LEMOVECATA_PLUGIN_FILE')) {
    define('LEMOVECATA_PLUGIN_FILE', __FILE__);
}
if (!defined('LEMOVECATA_PLUGIN_DIR')) {
    define('LEMOVECATA_PLUGIN_DIR', plugin_dir_path(__FILE__));
}
if (!defined('LEMOVECATA_PLUGIN_URL')) {
    define('LEMOVECATA_PLUGIN_URL', plugin_dir_url(__FILE__));
}
if (!defined('LEMOVECATA_MAX_MOVE_BATCH')) {
    define('LEMOVECATA_MAX_MOVE_BATCH', 100);
}

/**
 * @return string[]
 */
function lemovecata_required_files(): array {
    return [
        'includes/install.php',
        'includes/helpers.php',
        'includes/admin-page.php',
        'includes/ajax-handlers.php',
    ];
}

/**
 * @return string[] Missing relative paths.
 */
function lemovecata_get_missing_files(): array {
    $missing = [];

    foreach (lemovecata_required_files() as $file) {
        if (!file_exists(LEMOVECATA_PLUGIN_DIR . $file)) {
            $missing[] = $file;
        }
    }

    return $missing;
}

/**
 * Soft-fail notice when required files are missing.
 */
function lemovecata_missing_files_notice(): void {
    if (!current_user_can('activate_plugins')) {
        return;
    }

    $missing = lemovecata_get_missing_files();
    if (empty($missing)) {
        return;
    }

    echo '<div class="notice notice-error"><p>';
    echo esc_html(
        sprintf(
            /* translators: %s: comma-separated list of missing file paths */
            __('LeMoveCATA 无法加载，缺少必要文件：%s', 'lemovecata'),
            implode(', ', $missing)
        )
    );
    echo '</p></div>';
}

$lemovecata_missing_files = lemovecata_get_missing_files();
if (!empty($lemovecata_missing_files)) {
    foreach ($lemovecata_missing_files as $lemovecata_missing_file) {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log('LeMoveCATA Plugin Error: Required file not found - ' . LEMOVECATA_PLUGIN_DIR . $lemovecata_missing_file);
    }
    add_action('admin_notices', 'lemovecata_missing_files_notice');
    return;
}

require_once LEMOVECATA_PLUGIN_DIR . 'includes/install.php';
require_once LEMOVECATA_PLUGIN_DIR . 'includes/helpers.php';
require_once LEMOVECATA_PLUGIN_DIR . 'includes/admin-page.php';
require_once LEMOVECATA_PLUGIN_DIR . 'includes/ajax-handlers.php';

/**
 * Plugin activation callback (must be registered at file top level).
 */
function lemovecata_activate(): void {
    if (version_compare(PHP_VERSION, '7.4', '<')) {
        deactivate_plugins(plugin_basename(LEMOVECATA_PLUGIN_FILE));
        wp_die(
            esc_html__('LeMoveCATA 插件需要 PHP 7.4 或更高版本。', 'lemovecata'),
            esc_html__('插件激活失败', 'lemovecata'),
            ['back_link' => true]
        );
    }

    lemovecata_install();
}

register_activation_hook(LEMOVECATA_PLUGIN_FILE, 'lemovecata_activate');

if (!class_exists('LeMoveCATA')) {
    class LeMoveCATA {
        private static $instance = null;

        public static function get_instance() {
            if (null === self::$instance) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct() {
            add_action('plugins_loaded', [$this, 'maybe_cleanup']);

            add_action('wp_ajax_lemovecata_get_posts', 'lemovecata_get_posts_handler');
            add_action('wp_ajax_lemovecata_get_terms', 'lemovecata_get_terms_handler');
            add_action('wp_ajax_lemovecata_move_posts', 'lemovecata_move_posts_ajax_handler');

            if (is_admin()) {
                add_action('admin_menu', [$this, 'add_admin_menu']);
                add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
            }
        }

        public function maybe_cleanup() {
            $cleaned = get_option('lemovecata_logs_removed', '');
            if ($cleaned === LEMOVECATA_VERSION) {
                return;
            }

            lemovecata_remove_logs_table();
            update_option('lemovecata_logs_removed', LEMOVECATA_VERSION);
        }

        public function add_admin_menu() {
            add_options_page(
                __('批量移动文章分类', 'lemovecata'),
                __('批量移动分类', 'lemovecata'),
                'edit_posts',
                'lemovecata',
                'lemovecata_admin_page'
            );
        }

        public function enqueue_admin_assets($hook) {
            if ('settings_page_lemovecata' !== $hook) {
                return;
            }

            $css_file = LEMOVECATA_PLUGIN_DIR . 'assets/css/admin.css';
            $js_file = LEMOVECATA_PLUGIN_DIR . 'assets/js/admin.js';

            if (!file_exists($css_file) || !file_exists($js_file)) {
                return;
            }

            wp_enqueue_style(
                'lemovecata-admin',
                LEMOVECATA_PLUGIN_URL . 'assets/css/admin.css',
                [],
                LEMOVECATA_VERSION
            );

            wp_enqueue_script(
                'lemovecata-admin',
                LEMOVECATA_PLUGIN_URL . 'assets/js/admin.js',
                ['jquery'],
                LEMOVECATA_VERSION,
                true
            );

            $default = lemovecata_get_default_context();
            $initial_terms = lemovecata_get_terms_list($default['taxonomy']);

            wp_localize_script(
                'lemovecata-admin',
                'lemovecataAdmin',
                [
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'getPostsNonce' => wp_create_nonce('lemovecata_get_posts'),
                    'movePostsNonce' => wp_create_nonce('lemovecata_move_posts'),
                    'confirmMessage' => __('确定要将选中的内容移动到指定分类吗？', 'lemovecata'),
                    'maxMoveBatch' => LEMOVECATA_MAX_MOVE_BATCH,
                    'postTypes' => lemovecata_get_post_type_config_for_js(),
                    'defaultPostType' => $default['post_type'],
                    'defaultTaxonomy' => $default['taxonomy'],
                    'initialTerms' => $initial_terms,
                    'i18n' => [
                        'allTerms' => __('所有分类', 'lemovecata'),
                        'selectTarget' => __('选择目标分类...', 'lemovecata'),
                        'noPosts' => __('没有找到内容', 'lemovecata'),
                        'loadFailed' => __('加载列表失败', 'lemovecata'),
                        'moveFailed' => __('移动失败', 'lemovecata'),
                        'selectPosts' => __('请选择要移动的内容', 'lemovecata'),
                        'selectTargetError' => __('请选择目标分类', 'lemovecata'),
                        /* translators: %1$d: maximum number of posts allowed per batch. */
                        'batchLimit' => __('每次最多移动 %1$d 篇，请分批操作', 'lemovecata'),
                        'currentTerms' => __('当前分类', 'lemovecata'),
                        'unauthorized' => __('请求未授权或会话已过期，请刷新页面后重试。', 'lemovecata'),
                    ],
                ]
            );
        }
    }
}

/**
 * Bootstrap the plugin.
 *
 * @return LeMoveCATA
 */
function lemovecata() {
    return LeMoveCATA::get_instance();
}

lemovecata();
