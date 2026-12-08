<?php

namespace JobMonetizer\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Assets {

    public function init(): void {
        add_action( 'wp_enqueue_scripts', [ $this, 'register_frontend_assets' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'register_frontend_assets' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
    }

    public function register_frontend_assets(): void {
        $css_file = JOBMO_PLUGIN_DIR . 'assets/css/frontend.css';
        $js_file  = JOBMO_PLUGIN_DIR . 'assets/js/frontend.js';

        wp_register_style(
            'jobmo-frontend',
            JOBMO_PLUGIN_URL . 'assets/css/frontend.css',
            [],
            JOBMO_VERSION . '.' . ( file_exists( $css_file ) ? filemtime( $css_file ) : '' )
        );

        wp_register_script(
            'jobmo-frontend',
            JOBMO_PLUGIN_URL . 'assets/js/frontend.js',
            [],
            JOBMO_VERSION . '.' . ( file_exists( $js_file ) ? filemtime( $js_file ) : '' ),
            true
        );

        // Job detail page CSS — only enqueued on /job/{slug}/ pages.
        $detail_css = JOBMO_PLUGIN_DIR . 'assets/css/job-detail.css';
        wp_register_style(
            'jobmo-detail',
            JOBMO_PLUGIN_URL . 'assets/css/job-detail.css',
            [ 'jobmo-frontend' ],
            JOBMO_VERSION . '.' . ( file_exists( $detail_css ) ? filemtime( $detail_css ) : '' )
        );

        // Job detail page JS — only enqueued on /job/{slug}/ pages.
        $detail_js = JOBMO_PLUGIN_DIR . 'assets/js/job-detail.js';
        wp_register_script(
            'jobmo-detail',
            JOBMO_PLUGIN_URL . 'assets/js/job-detail.js',
            [],
            JOBMO_VERSION . '.' . ( file_exists( $detail_js ) ? filemtime( $detail_js ) : '' ),
            true
        );

        // Widget assets — registered, only enqueued when a widget/shortcode is rendered.
        $widget_css = JOBMO_PLUGIN_DIR . 'assets/css/widget.css';
        $widget_js  = JOBMO_PLUGIN_DIR . 'assets/js/widget.js';

        wp_register_style(
            'jobmo-widget',
            JOBMO_PLUGIN_URL . 'assets/css/widget.css',
            [],
            JOBMO_VERSION . '.' . ( file_exists( $widget_css ) ? filemtime( $widget_css ) : '' )
        );

        wp_register_script(
            'jobmo-widget',
            JOBMO_PLUGIN_URL . 'assets/js/widget.js',
            [],
            JOBMO_VERSION . '.' . ( file_exists( $widget_js ) ? filemtime( $widget_js ) : '' ),
            true
        );

        // Pass AJAX config to widget JS — it will only output if the script is enqueued.
        $jobmo_domain = \JobMonetizer\Modules\Tracking\TrackingService::get_site_domain();

        wp_localize_script( 'jobmo-widget', 'jobmoWidgetConfig', [
            'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
            'nonce'       => wp_create_nonce( 'jobmo_load_more' ),
            'applyParams' => [
                'clientId'   => '6973480d54ba3dc1224e0173',
                'clientName' => $jobmo_domain,
                'domainName' => $jobmo_domain,
                'source'     => 'artha-link',
            ],
        ] );
    }

    public function enqueue_admin_assets( string $hook ): void {
        $allowed_hooks = [ 'toplevel_page_job-monetizer', 'job-monetizer_page_job-monetizer-earnings' ];
        if ( ! in_array( $hook, $allowed_hooks, true ) ) {
            return;
        }

        $admin_css = JOBMO_PLUGIN_DIR . 'assets/css/admin.css';
        wp_enqueue_style(
            'jobmo-admin',
            JOBMO_PLUGIN_URL . 'assets/css/admin.css',
            [],
            JOBMO_VERSION . '.' . ( file_exists( $admin_css ) ? filemtime( $admin_css ) : '' )
        );

        $admin_js = JOBMO_PLUGIN_DIR . 'assets/js/admin.js';
        wp_enqueue_script(
            'jobmo-admin',
            JOBMO_PLUGIN_URL . 'assets/js/admin.js',
            [],
            JOBMO_VERSION . '.' . ( file_exists( $admin_js ) ? filemtime( $admin_js ) : '' ),
            true
        );
    }
}
