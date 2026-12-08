<?php

namespace JobMonetizer\Modules\Shortcodes;

use JobMonetizer\API\Client;
use JobMonetizer\Modules\Jobs\JobService;
use JobMonetizer\Modules\Tracking\TrackingService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class JobFeedShortcode {

    private array $settings;

    public function init(): void {
        $this->settings = get_option( 'jobmo_settings', [] );
        add_shortcode( 'jobmo_feed', [ $this, 'render' ] );
    }

    public function render( $atts ): string {
        $settings = wp_parse_args( $this->settings, [
            'default_location'   => 'US',
            'default_niche_keywords' => Client::get_default_niche_keywords(),
            'default_job_type'   => 'all',
            'jobs_per_page'      => 12,
            'default_layout'     => 'list',
            'default_columns'    => 3,
            'primary_color'      => '#2563eb',
            'secondary_color'    => '#1e40af',
        ] );

        $atts = shortcode_atts( [
            'keyword'        => '',
            'niche_keywords' => $settings['default_niche_keywords'],
            'location'       => $settings['default_location'],
            'job_type'       => $settings['default_job_type'],
            'layout'         => $settings['default_layout'],
            'columns'        => $settings['default_columns'],
            'limit'          => $settings['jobs_per_page'],
        ], $atts, 'jobmo_feed' );

        // Enqueue assets only when shortcode is used.
        wp_enqueue_style( 'jobmo-frontend' );
        wp_enqueue_script( 'jobmo-frontend' );

        // Inject custom colors.
        $custom_css = sprintf(
            ':root { --jobmo-primary: %s; --jobmo-secondary: %s; }',
            esc_attr( $settings['primary_color'] ),
            esc_attr( $settings['secondary_color'] )
        );
        wp_add_inline_style( 'jobmo-frontend', $custom_css );

        // Pass AJAX config to frontend.
        $jobmo_domain = TrackingService::get_site_domain();

        wp_localize_script( 'jobmo-frontend', 'jobmoConfig', [
            'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
            'nonce'       => wp_create_nonce( 'jobmo_load_more' ),
            'atts'        => $atts,
            'isAdmin'     => current_user_can( 'manage_options' ),
            'pageUrl'     => get_permalink(),
            'applyParams' => [
                'clientId'   => '6973480d54ba3dc1224e0173',
                'clientName' => $jobmo_domain,
                'domainName' => $jobmo_domain,
                'source'     => 'artha-link',
            ],
        ] );

        // Fetch jobs.
        $job_service = new JobService();
        $params      = [
            'keyword'        => sanitize_text_field( $atts['keyword'] ),
            'niche_keywords' => sanitize_text_field( $atts['niche_keywords'] ),
            'location'       => sanitize_text_field( $atts['location'] ),
            'job_type'       => sanitize_text_field( $atts['job_type'] ),
            'sort_by'        => sanitize_text_field( $settings['default_sort_by'] ?? 'most_relevant' ),
            'limit'          => absint( $atts['limit'] ),
            'offset'         => 0,
        ];

        $jobs       = $job_service->get_jobs( $params );
        $total_jobs = $job_service->get_total_jobs();
        $has_more   = $job_service->has_more();

        // Build layout classes.
        // Accept both 'grid' and legacy 'columns' value.
        $layout  = in_array( $atts['layout'], [ 'list', 'grid', 'columns' ], true ) ? $atts['layout'] : 'list';
        if ( 'columns' === $layout ) {
            $layout = 'grid';
        }
        $columns = absint( $atts['columns'] );

        if ( $columns < 2 || $columns > 4 ) {
            $columns = 3;
        }

        $container_classes = 'jobmo-container jobmo-' . $layout;

        if ( 'grid' === $layout ) {
            $container_classes .= ' jobmo-cols-' . $columns;
        }

        // Render output.
        ob_start();


        // Render the filter bar + jobs.
        include JOBMO_PLUGIN_DIR . 'templates/jobs-list.php';

        return ob_get_clean();
    }
}
