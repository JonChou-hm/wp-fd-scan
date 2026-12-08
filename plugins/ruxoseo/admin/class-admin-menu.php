<?php
/**
 * Admin Menu Class
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

use RuxoSEO\Admin\Settings_Page;
use RuxoSEO\Admin\About_Page;
use RuxoSEO\Admin\Dashboard_Page;
use RuxoSEO\Admin\Bulk_Generate_Page;
use RuxoSEO\Admin\Instant_Indexing_Page;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin Menu class
 *
 * Registers admin menu and submenus
 */
class Admin_Menu
{
    /**
     * Settings Page instance
     *
     * @var Settings_Page
     */
    private $settings_page;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->settings_page = new Settings_Page();
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Enqueue admin assets
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_assets($hook)
    {
        // Debug hook if needed: error_log('Hook: ' . $hook);

        // Determine the exact Ruxo SEO page slug. Submenu hooks are
        // "{parent}_page_{slug}" and the parent is "ruxoseo-dashboard", so a loose
        // strpos on the hook would wrongly match "ruxoseo-dashboard" on every submenu.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page detection for asset loading; no data is processed.
        $current_page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        // Bail early on any screen that is not one of this plugin's own pages,
        // so no Ruxo SEO CSS or JS is ever loaded on WordPress' own dashboard
        // screens (where it could restyle core UI for every admin user).
        if (strpos($current_page, 'ruxoseo') !== 0) {
            return;
        }

        // Ruxo SEO admin page styles (extracted from inline <style> blocks
        // into real CSS files and enqueued the WordPress way).
        // Note: submenu hooks look like "{parent}_page_{slug}" and the parent slug
        // is "ruxoseo-dashboard", so we must match the ACTUAL current page slug
        // (from $_GET['page']) instead of a loose strpos on the hook — otherwise the
        // dashboard CSS would leak onto every submenu and override its styles.
        if ($current_page !== '') {
            $pages_css = [
                'ruxoseo-dashboard' => 'page-dashboard.css',
                'ruxoseo-geo'       => 'page-geo.css',
                'ruxoseo-about'     => 'page-about.css',
                'ruxoseo-gsc'       => 'page-gsc.css',
                'ruxoseo-oracle'    => 'page-oracle.css',
                'ruxoseo-migration' => 'page-migration.css',
            ];
            if (isset($pages_css[$current_page])) {
                $css_file = $pages_css[$current_page];
                $css_path = RUXOSEO_DIR . 'assets/css/' . $css_file;
                wp_enqueue_style(
                    'ruxoseo-' . $current_page,
                    RUXOSEO_URL . 'assets/css/' . $css_file,
                    [],
                    file_exists($css_path) ? filemtime($css_path) : RUXOSEO_VERSION
                );
            }
        }

        // Load Chart.js only on Dashboard page
        if ($current_page === 'ruxoseo-dashboard') {
            wp_enqueue_script(
                'chart-js',
                RUXOSEO_URL . 'assets/vendor/chartjs/chart.umd.min.js',
                [],
                '4.5.1',
                true
            );

            $dash_js = RUXOSEO_DIR . 'assets/js/admin-dashboard.js';
            wp_enqueue_script(
                'ruxoseo-dashboard',
                RUXOSEO_URL . 'assets/js/admin-dashboard.js',
                ['jquery'],
                file_exists($dash_js) ? filemtime($dash_js) : RUXOSEO_VERSION,
                true
            );
            wp_localize_script('ruxoseo-dashboard', 'ruxoseoDashData', [
                'ajaxurl'    => admin_url('admin-ajax.php'),
                'nonce'      => wp_create_nonce('ruxoseo_dashboard'),
                'security_nonce' => wp_create_nonce('ruxoseo_security'),
                'card_order' => get_user_meta(get_current_user_id(), 'ruxoseo_card_order', true) ?: [],
            ]);
        }

        // Settings page scripts
        if ($current_page === 'ruxoseo-settings') {
            $settings_js = RUXOSEO_DIR . 'assets/js/admin-settings-page.js';
            wp_enqueue_script(
                'ruxoseo-settings-page',
                RUXOSEO_URL . 'assets/js/admin-settings-page.js',
                ['jquery'],
                file_exists($settings_js) ? filemtime($settings_js) : RUXOSEO_VERSION,
                true
            );
            wp_localize_script('ruxoseo-settings-page', 'ruxoseoSettingsData', [
                'reset_nonce'     => wp_create_nonce('ruxoseo_reset_limits'),
                'gmc_sync_nonce'  => wp_create_nonce('ruxoseo_gmc_sync'),
                'pagespeed_nonce' => wp_create_nonce('ruxoseo_check_pagespeed'),
                'redirects_nonce' => wp_create_nonce('ruxoseo_redirects_nonce'),
                'ajaxurl'         => admin_url('admin-ajax.php'),
            ]);

            // Google Business Profile interactions (moved out of inline <script>)
            $gbp_js = RUXOSEO_DIR . 'assets/js/admin-gbp.js';
            wp_enqueue_script(
                'ruxoseo-gbp',
                RUXOSEO_URL . 'assets/js/admin-gbp.js',
                ['jquery'],
                file_exists($gbp_js) ? filemtime($gbp_js) : RUXOSEO_VERSION,
                true
            );
            wp_localize_script('ruxoseo-gbp', 'ruxoseoGbpData', [
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('ruxoseo_gbp_nonce'),
                'i18n'    => [
                    'loading'    => __('Loading…', 'ruxoseo'),
                    'importing'  => __('Importing…', 'ruxoseo'),
                    'refreshing' => __('Refreshing…', 'ruxoseo'),
                ],
            ]);
        }

        // About page scripts
        if ($current_page === 'ruxoseo-about') {
            $about_js = RUXOSEO_DIR . 'assets/js/admin-about-page.js';
            wp_enqueue_script(
                'ruxoseo-about-page',
                RUXOSEO_URL . 'assets/js/admin-about-page.js',
                ['jquery'],
                file_exists($about_js) ? filemtime($about_js) : RUXOSEO_VERSION,
                true
            );
            wp_localize_script('ruxoseo-about-page', 'ruxoseoAboutData', [
                'nonce' => wp_create_nonce('ruxoseo_debug'),
                'confirm_clear_logs' => esc_html__('Are you sure you want to clear all logs?', 'ruxoseo'),
                'error_run_diagnostics' => esc_html__('Error running diagnostics. Check the logs.', 'ruxoseo')
            ]);
        }

        // Bulk Generate page scripts
        if ($current_page === 'ruxoseo-bulk-generate') {
            $bulk_js = RUXOSEO_DIR . 'assets/js/admin-bulk-generate-page.js';
            wp_enqueue_script(
                'ruxoseo-bulk-generate-page',
                RUXOSEO_URL . 'assets/js/admin-bulk-generate-page.js',
                ['jquery'],
                file_exists($bulk_js) ? filemtime($bulk_js) : RUXOSEO_VERSION,
                true
            );
            wp_localize_script('ruxoseo-bulk-generate-page', 'ruxoseoBulkData', [
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('ruxoseo_bulk_nonce'),
            ]);
        }

        // Instant Indexing page scripts
        if ($current_page === 'ruxoseo-instant-indexing') {
            $indexing_js = RUXOSEO_DIR . 'assets/js/admin-instant-indexing-page.js';
            wp_enqueue_script(
                'ruxoseo-instant-indexing-page',
                RUXOSEO_URL . 'assets/js/admin-instant-indexing-page.js',
                ['jquery'],
                file_exists($indexing_js) ? filemtime($indexing_js) : RUXOSEO_VERSION,
                true
            );
            wp_localize_script('ruxoseo-instant-indexing-page', 'ruxoseoIndexingData', [
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('ruxoseo_indexing_nonce'),
            ]);
        }
    }

    /**
     * Register admin menu
     *
     * @return void
     */
    public function register_menu()
    {
        // Main menu (Dashboard)
        add_menu_page(
            __('Ruxo SEO Dashboard', 'ruxoseo'),
            __('Ruxo SEO', 'ruxoseo'),
            'manage_options',
            'ruxoseo-dashboard',
            [$this, 'render_dashboard_page'],
            'dashicons-chart-line',
            56
        );

        // Dashboard submenu
        add_submenu_page(
            'ruxoseo-dashboard',
            __('Ruxo SEO Dashboard', 'ruxoseo'),
            __('📊 Dashboard', 'ruxoseo'),
            'manage_options',
            'ruxoseo-dashboard',
            [$this, 'render_dashboard_page']
        );

        // Settings submenu
        add_submenu_page(
            'ruxoseo-dashboard',
            __('Ruxo SEO Settings', 'ruxoseo'),
            __('⚙️ Settings', 'ruxoseo'),
            'manage_options',
            'ruxoseo-settings',
            [$this, 'render_settings_page']
        );

        // About submenu
        add_submenu_page(
            'ruxoseo-dashboard',
            __('About Ruxo SEO', 'ruxoseo'),
            __('📖 About', 'ruxoseo'),
            'edit_posts',
            'ruxoseo-about',
            [$this, 'render_about_page']
        );

        // GEO Monitor submenu
        add_submenu_page(
            'ruxoseo-dashboard',
            __('GEO Monitor — AI Visibility', 'ruxoseo'),
            __('🤖 GEO Monitor', 'ruxoseo'),
            'manage_options',
            'ruxoseo-geo',
            [$this, 'render_geo_page']
        );

        // GSC Dashboard submenu
        add_submenu_page(
            'ruxoseo-dashboard',
            __('Google Search Console', 'ruxoseo'),
            __('🔍 Search Console', 'ruxoseo'),
            'manage_options',
            'ruxoseo-gsc',
            [$this, 'render_gsc_page']
        );

        // SEO Oracle submenu
        add_submenu_page(
            'ruxoseo-dashboard',
            __('AI SEO Recommendations — Oracle', 'ruxoseo'),
            __('🔮 Oracle (AI SEO)', 'ruxoseo'),
            'manage_options',
            'ruxoseo-oracle',
            [$this, 'render_oracle_page']
        );

        // Bulk AI Generator submenu
        add_submenu_page(
            'ruxoseo-dashboard',
            __('Bulk AI Generator', 'ruxoseo'),
            __('🏭 Bulk AI Generator', 'ruxoseo'),
            'manage_options',
            'ruxoseo-bulk-generate',
            [$this, 'render_bulk_generate_page']
        );

        // Instant Indexing submenu
        add_submenu_page(
            'ruxoseo-dashboard',
            __('Google Instant Indexing', 'ruxoseo'),
            __('⚡ Instant Indexing', 'ruxoseo'),
            'manage_options',
            'ruxoseo-instant-indexing',
            [$this, 'render_instant_indexing_page']
        );
    }

    /**
     * Render settings page
     *
     * @return void
     */
    public function render_settings_page()
    {
        $this->settings_page->render();
    }

    /**
     * Render about page
     *
     * @return void
     */
    public function render_about_page()
    {
        $about_page = new About_Page();
        $about_page->render();
    }

    /**
     * Render dashboard page
     *
     * @return void
     */
    public function render_dashboard_page()
    {
        $dashboard_page = new Dashboard_Page();
        $dashboard_page->render();
    }

    /**
     * Render GEO Monitor page
     *
     * @return void
     */
    public function render_geo_page()
    {
        echo '<div class="wrap"><h1>🤖 GEO Monitor — AI Engine Visibility</h1>';
        echo '<p style="color:#646970;margin-bottom:20px">Monitor and optimize your site visibility in ChatGPT, Perplexity, Google AI Overviews and other generative engines.</p>';
        if (class_exists('RuxoSEO\\Admin\\GEO_Monitor')) {
            $geo = new GEO_Monitor();
            $geo->render();
        }
        echo '</div>';
    }

    /**
     * Render GSC Dashboard page
     */
    public function render_gsc_page()
    {
        if (class_exists('RuxoSEO\\Admin\\GSC_Dashboard')) {
            wp_enqueue_script('chart-js', RUXOSEO_URL . 'assets/vendor/chartjs/chart.umd.min.js', [], '4.5.1', true);
            $gsc = new GSC_Dashboard();
            $gsc->render();
        }
    }

    /**
     * Render SEO Oracle page
     */
    public function render_oracle_page()
    {
        if (class_exists('RuxoSEO\\Admin\\SEO_Oracle')) {
            $oracle = new SEO_Oracle();
            $oracle->render();
        }
    }

    /**
     * Render Bulk AI Generator page
     */
    public function render_bulk_generate_page()
    {
        if (class_exists('RuxoSEO\\Admin\\Bulk_Generate_Page')) {
            $page = new Bulk_Generate_Page();
            $page->render();
        }
    }

    /**
     * Render Google Instant Indexing page
     */
    public function render_instant_indexing_page()
    {
        if (class_exists('RuxoSEO\\Admin\\Instant_Indexing_Page')) {
            $page = new Instant_Indexing_Page();
            $page->render();
        }
    }
}

