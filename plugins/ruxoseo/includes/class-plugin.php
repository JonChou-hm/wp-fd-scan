<?php
/**
 * Main Plugin Class - SIMPLIFIED VERSION
 *
 * @package RuxoSEO
 * @since 16.1.0
 */

namespace RuxoSEO;

use RuxoSEO\Security\Encryption;
use RuxoSEO\Admin\Admin_Menu;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Main Plugin class
 *
 * Simplified version for initial activation
 */
class Plugin
{
    /**
     * The single instance of the class
     *
     * @var Plugin
     */
    private static $instance = null;

    /**
     * Encryption instance
     *
     * @var Encryption
     */
    private $encryption;

    /**
     * Get the singleton instance
     *
     * @return Plugin
     */
    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct()
    {
        $this->check_requirements();
        $this->load_dependencies();
        $this->init_hooks();
    }

    /**
     * Check plugin requirements
     *
     * @return void
     */
    private function check_requirements()
    {
        // Check WooCommerce
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', [$this, 'woocommerce_missing_notice']);
        }

        // Check PHP version
        if (version_compare(PHP_VERSION, '7.4', '<')) {
            add_action('admin_notices', [$this, 'php_version_notice']);
        }
    }

    /**
     * Load plugin dependencies
     *
     * @return void
     */
    private function load_dependencies()
    {
        // Security layer
        try {
            if (class_exists('RuxoSEO\Security\Encryption')) {
                $this->encryption = new Encryption();
                $this->migrate_api_keys();
            }
        } catch (\Exception $e) {
            // Log error but don't break plugin
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // error_log('Ruxo SEO: Encryption init failed - ' . $e->getMessage());
            }
        }

        // Admin interface
        if (is_admin()) {
            try {
                if (class_exists('RuxoSEO\Admin\Admin_Menu')) {
                    new Admin_Menu();
                }

                if (class_exists('RuxoSEO\\Admin\\Meta_Box')) {
                    new Admin\Meta_Box();
                }

                if (class_exists('RuxoSEO\\Admin\\SEO_Score')) {
                    new Admin\SEO_Score();
                }
            } catch (\Exception $e) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    // error_log('Ruxo SEO: Admin init failed - ' . $e->getMessage());
                }
            }
        }

        // AJAX Handlers
        try {
            if (class_exists('RuxoSEO\\Includes\\AJAX_Handlers')) {
                new Includes\AJAX_Handlers();
            }
        } catch (\Exception $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // error_log('Ruxo SEO: AJAX Handlers init failed - ' . $e->getMessage());
            }
        }

        // Features
        try {
            if (class_exists('RuxoSEO\\Features\\Schema_Output')) {
                new Features\Schema_Output();
            }

            if (class_exists('RuxoSEO\\Generators\\Image_Optimizer')) {
                new Generators\Image_Optimizer();
            }

            if (class_exists('RuxoSEO\\API\\IndexNow')) {
                new API\IndexNow();
            }

            if (class_exists('RuxoSEO\\API\\Google_Indexing')) {
                new API\Google_Indexing();
            }

            if (class_exists('RuxoSEO\\API\\Google_Search_Console')) {
                new API\Google_Search_Console();
            }

            if (class_exists('RuxoSEO\\API\\Google_Merchant_Center')) {
                new API\Google_Merchant_Center();
            }

            if (class_exists('RuxoSEO\\Features\\Image_Sitemap')) {
                new Features\Image_Sitemap();
            }

            if (class_exists('RuxoSEO\\Features\\News_Sitemap')) {
                new Features\News_Sitemap();
            }

            if (class_exists('RuxoSEO\\Features\\Video_Sitemap')) {
                new Features\Video_Sitemap();
            }

            if (class_exists('RuxoSEO\\Security\\Security_Scanner')) {
                new \RuxoSEO\Security\Security_Scanner();
            }

            // SEO Frontend Output
            if (class_exists('RuxoSEO\\Features\\SEO_Frontend')) {
                new Features\SEO_Frontend();
            }

            // GA4 Enhanced Ecommerce Tracking
            if (class_exists('RuxoSEO\\Features\\GA4_Ecommerce')) {
                new Features\GA4_Ecommerce();
            }

            // LLMs.txt Generator
            if (class_exists('RuxoSEO\\Features\\LLMs_Txt_Generator')) {
                new Features\LLMs_Txt_Generator();
            }
        } catch (\Exception $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // error_log('Ruxo SEO: Features init failed - ' . $e->getMessage());
            }
        }
    }

    /**
     * Initialize WordPress hooks
     *
     * @return void
     */
    private function init_hooks()
    {
        // Load text domain
        add_action('init', [$this, 'load_textdomain']);

        // Show activation success notice
        add_action('admin_notices', [$this, 'activation_notice']);
    }

    /**
     * Load plugin text domain
     *
     * @return void
     */
    public function load_textdomain()
    {
        // Localisation
        if (!defined('WPORG_PLUGIN')) {
            // load_plugin_textdomain('ruxoseo', false, dirname(dirname(plugin_basename(__FILE__))) . '/languages');
        }
    }

    /**
     * Migrate API keys to encrypted format
     *
     * @return void
     */
    private function migrate_api_keys()
    {
        if (!$this->encryption) {
            return;
        }

        $keys_to_migrate = [
            'ruxoseo_api_key',
            'ruxoseo_google_client_secret',
            'ruxoseo_bing_api_key',
        ];

        foreach ($keys_to_migrate as $key) {
            try {
                $this->encryption->migrate_option($key);
            } catch (\Exception $e) {
                // Continue with other keys
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    // error_log('Ruxo SEO: Key migration failed for ' . $key);
                }
            }
        }
    }

    /**
     * Activation success notice
     *
     * @return void
     */
    public function activation_notice()
    {
        $screen = get_current_screen();
        if ($screen && $screen->id === 'plugins') {
            $activated = get_transient('ruxoseo_activated');
            if ($activated) {
                ?>
                <div class="notice notice-success is-dismissible">
                    <p>
                        <strong>Ruxo SEO v4.0:</strong>
                        Plugin activat cu succes!
                        <em>(Versiune simplificată - funcționalitate limitată până la implementarea completă)</em>
                    </p>
                </div>
                <?php
                delete_transient('ruxoseo_activated');
            }
        }
    }

    /**
     * WooCommerce missing notice
     *
     * @return void
     */
    public function woocommerce_missing_notice()
    {
        ?>
        <div class="notice notice-warning">
            <p>
                <strong>Ruxo SEO:</strong>
                Acest plugin funcționează optim cu WooCommerce instalat.
            </p>
        </div>
        <?php
    }

    /**
     * PHP version notice
     *
     * @return void
     */
    public function php_version_notice()
    {
        ?>
        <div class="notice notice-error">
            <p>
                <strong>Ruxo SEO:</strong>
                <?php
                printf(
                    'Necesită PHP 7.4 sau mai nou. Versiunea ta: %s',
                    PHP_VERSION
                );
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * Get plugin version
     *
     * @return string Plugin version
     */
    public function get_version()
    {
        return \RUXOSEO_VERSION;
    }

    /**
     * Prevent cloning
     */
    private function __clone()
    {
    }

    /**
     * Prevent unserialization
     */
    #[\ReturnTypeWillChange]
    public function __wakeup()
    {
    }
}
