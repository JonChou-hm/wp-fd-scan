<?php
/*
Plugin Name: Resplease
Description: Event manager with RSVP function.
Version: 2.2.1
Author: plainware
Author URI: https://www.resplease.com/
Text Domain: plain-event-calendar
Domain Path: /languages/
License: GPLv2 or later
*/

namespace Resplease;

if (!defined('ABSPATH')) {
    exit;
}

class Plugin
{
    private string $slug = 'pec2';
    private string $dbPrefix = 'pec2';
    private string $pluginFile;
    private string $restRouteNamespace = 'plain-event-calendar/v2';
    private $app;
    private $response = null;

    public static function start(): self
    {
        return new static(__FILE__);
    }

    public static function uninstall()
    {
        $instance = static::start();

        $instance->bootCore();
        $migrator = $instance->app->make(\Plainwork\Database\Migrator::class);
        $installed = $migrator->isInstalled();
        if ($installed) {
            $migrator->down();
        }
    }

    public function __construct(string $pluginFile)
    {
        $this->pluginFile = $pluginFile;

        add_action('admin_menu', [$this, 'adminMenu']);
        add_action('admin_init', [$this, 'adminInit']);
        add_action('wp_ajax_' . $this->slug, [$this, 'adminAjax']);

        add_action('rest_api_init', [$this, 'wpRestInit']);
        add_shortcode('resplease', [$this, 'shortcode']);
        add_action('wp', [$this, 'intercept']);
    }

    public function adminMenu()
    {
        $label = 'Resplease';
        $cap = 'manage_options';
        $icon = 'dashicons-calendar';
        $pos = 5;
        add_menu_page($label, $label, $cap, $this->slug, [$this, 'render'], $icon, $pos);
    }

    public function wpRestInit()
    {
    // catch-all route
        // register_rest_route($this->wpRouteNamespace, '/(?P<slug>[a-z0-9-\/]+)',
        register_rest_route($this->restRouteNamespace, '/([a-z0-9-\/]+)',
            [
                'methods' => \WP_REST_Server::ALLMETHODS,
                'callback' => [$this, 'restHandle'],
                'permission_callback' => '__return_true',
                // 'permission_callback' => [$this, 'checkAdmin'],
            ],
        );
    }

    public function restHandle(\WP_REST_Request $wpRestRequest)
    {
        $this->bootRest();
        $server = $this->app->make(\Plainwork\HttpWordPress\WordPressServer::class);

        return $server->handleWpRestRequest($wpRestRequest, $this->restRouteNamespace, 'api');
    }

    private function bootCore()
    {
        if ($this->app) {
            return;
        }

    /* dev? */
        $isDev = false;
        $f = __DIR__ . '/dev.php';
        if (file_exists($f)) {
            $isDev = true;
            require $f;
        }

    /* autoload */
        require __DIR__ . '/app/autoload.php';

    /* initiate the app */
        $env = [];
        $app = new \Plainwork\Core\App(__FILE__, $env);

    // database prefix
        $myDbPrefix = $this->dbPrefix;

        global $wpdb;
        if (is_multisite()) {
            // $shareDatabase = get_site_option( 'plaineventcalendar_share_database', 0 );
            $shareDatabase = false;
            $wpdbPrefix = $shareDatabase ? $wpdb->base_prefix : $wpdb->prefix;
        } else {
            $wpdbPrefix = $wpdb->prefix;
        }
        $dbPrefix = $wpdbPrefix . $myDbPrefix . '_';

    // db prefix
        $app->onConstruct(\Plainwork\Database\Database::class, fn($db) => $db->setPrefix($dbPrefix));

    /* boot */
        if ($isDev) {
            new \Plainwork\Dev\Boot($app);
        }
        new WordPressBoot($app);
        // if (class_exists(ProBoot::class)) {
            // new ProBoot($app);
        // }

    /* ready */
        $this->app = $app;
    }

    private function bootRest()
    {
        $this->bootCore();
    }

    private function bootWeb()
    {
        $this->bootCore();

    // request prefix
        $prefix = $this->slug;
        $this->app->onConstruct(\Plainwork\Http\Server::class, fn($server) => $server->setPrefix($prefix));

    // uri href func
        $this->app->onConstruct(\Plainwork\Http\Href::class,
            function ($uri) {
                $uri
                    ->addFunc([$this, 'uriHref'])
                    ->addAssetFunc([$this, 'uriAsset'])
                    ;
            });
    }

    private function runWeb(string $rootPath = ''): string
    {
        if (null === $this->response) {
            $this->bootWeb();
            $server = $this->app->make(\Plainwork\Http\Server::class);
            $this->response = $server->run($rootPath);
        }

        return $this->response;
    }

    public function adminInit()
    {
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $wpAdminPage = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';

    // our page?
        if ($this->slug != $wpAdminPage) {
            return;
        }

        $this->runWeb();

    // has layout param? used for ajax partials, print views, downloads
        if ($this->hasLayoutParam()) {
            $this->render();
            exit;
        }
    }

    public function adminAjax()
    {
        $this->render();
        wp_die();
    }

    public function uriHref(array $params, string $context = '')
    {
        if ('system' === $context) {
        // make uri like /?sh5/do/actionref
            if (false) {
                $path = $params[$this->slug . '_'] ?? '';
                $qs = explode('-', $path);
                array_unshift($qs, $this->slug);
                $qs = join('/', $qs);
                $ret = site_url('/?' . $qs);
            } else {
                $ret = site_url('/');
                foreach ($params as $k => $v) {
                    $ret = add_query_arg($k, $v, $ret);
                }
            }

            return $ret;
        }

        if (is_admin()) {
            $ret = 'admin.php?page=' . $this->slug;
            if ($params) {
                $ret .= '&' . http_build_query($params);
            }

            return $ret;
        }

        global $post;
        if ($post) {
            $ret = get_permalink($post->ID);
            foreach ($params as $k => $v) {
                $ret = add_query_arg($k, $v, $ret);
            }
        } else {
            $ret = '';
            if ($params) {
                $ret .= '?' . http_build_query($params);
            }
        }

        return $ret;
    }

    public function uriAsset($file)
    {
        return plugins_url('app/' . $file, $this->pluginFile);
    }

    private function allowedTags(): array
    {
        return \Plainwork\UiWordPress\Html::allowedTags();
    }

    public function render()
    {
        echo wp_kses($this->runWeb(), $this->allowedTags());
    }

    public function shortcode(array $attr = [])
    {
        if (is_admin() or $this->isRest()) {
            return;
        }

        $rootPath = $attr['root'] ?? 'front/event';

        return wp_kses($this->runWeb($rootPath), $this->allowedTags());
    }

// system calls from frontend
    public function intercept()
    {
        if (is_admin() or $this->isRest()) {
            return;
        }

    // would have a query like ?sh5/do/actionref or query params like sh5_=do-actionref
        $found = false;

        $pname = $this->slug . '_';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET[$pname]) && (0 === strpos($_GET[$pname], 'do-'))) {
            $found = true;
        } elseif (false) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            foreach (array_keys($_GET) as $k) {
                if (0 === strpos($k, $this->slug . '/')) {
                    $path = substr($k, strlen($this->slug) + 1);
                    $path = str_replace('/', '-', $path);
                    $_GET[$this->slug . '_'] = $path;
                    $found = true;
                    break;
                }
            }
        }

        if (!$found) {
            return;
        }

        $rootPath = 'do';
        $this->runWeb($rootPath);
        $this->render();
        exit;
    }

    private function hasLayoutParam(): bool
    {
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return isset($_GET[$this->slug . 'layout-']) ? true : false;
    }

    private function isRest(): bool
    {
        $ret = true;

        if (defined('REST_REQUEST') && REST_REQUEST) {
            return $ret;
        }

        $prefix = rest_get_url_prefix();
        if (isset($_GET['rest_route']) && (0 === strpos(trim($_GET['rest_route'], '\\/'), $prefix, 0))) {
            return $ret;
        }

        $restUrl = wp_parse_url(site_url($prefix));
        $currentUrl = wp_parse_url(add_query_arg([]));
        if (0 === strpos($currentUrl['path'], $restUrl['path'], 0)) {
            return $ret;
        }

        $ret = false;

        return $ret;
    }

    public function registerBlock()
    {
        if (!function_exists('register_block_type')) {
             return;
        }

        $uri = plugins_url('block.js', $this->pluginFile);
        wp_register_script('pec_block', $uri, [
            'wp-blocks',
            'wp-element',
            'wp-components',
            'wp-editor'
        ]);

        register_block_type('plain-event-calendar/plain-event-calendar', [
            'title' => 'Resplease',
            'editor_script' => 'pec_block',
            'render_callback' => [$this, 'renderBlock'],
            'attributes' => [
                'id' => [
                    'type' => 'string',
                    ],
                ]
            ]
        );
    }

    public function renderBlock($attr)
    {
        return $this->shortcode($attr);
    }

}

if (function_exists('add_action')) {
    add_action('plugins_loaded', [Plugin::class, 'start']);
}

if (function_exists('register_uninstall_hook')) {
    register_uninstall_hook(__FILE__, [Plugin::class, 'uninstall']);
}
