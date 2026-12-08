<?php

namespace JobMonetizer\Core;

use JobMonetizer\API\Client;
use JobMonetizer\Modules\Jobs\JobService;
use JobMonetizer\Modules\Earnings\EarningsPage;
use JobMonetizer\Modules\Settings\SettingsPage;
use JobMonetizer\Modules\Shortcodes\JobFeedShortcode;
use JobMonetizer\Modules\Tracking\TrackingService;
use JobMonetizer\Modules\Widgets\JobWidget;
use JobMonetizer\Modules\Widgets\WidgetShortcodes;
use JobMonetizer\Modules\VirtualPage\JobDetailPage;
use JobMonetizer\Modules\Blocks\BlockRegistrar;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Plugin {

    public function init(): void {
        // DB upgrade: add location column for existing installs.
        if ( '1.1' !== get_option( 'jobmo_db_version' ) ) {
            $this->upgrade_db();
        }

        // Admin.
        if ( is_admin() ) {
            ( new Admin() )->init();
            ( new SettingsPage() )->init();
            ( new EarningsPage() )->init();
        }

        // Privacy policy suggestion.
        add_action( 'admin_init', [ $this, 'register_privacy_policy' ] );

        // Assets.
        ( new Assets() )->init();

        // Shortcode.
        $feed_shortcode = new JobFeedShortcode();
        $feed_shortcode->init();

        // Tracking.
        ( new TrackingService() )->init();

        // Widgets & widget shortcodes.
        add_action( 'widgets_init', function () {
            register_widget( JobWidget::class );
        } );
        $widget_shortcodes = new WidgetShortcodes();
        $widget_shortcodes->init();

        // Gutenberg blocks (reuse shortcode renderers).
        ( new BlockRegistrar( $feed_shortcode, $widget_shortcodes ) )->init();

        // Virtual job detail pages.
        ( new JobDetailPage() )->init();

        // AJAX endpoints.
        add_action( 'wp_ajax_jobmo_load_more', [ $this, 'ajax_load_more' ] );
        add_action( 'wp_ajax_nopriv_jobmo_load_more', [ $this, 'ajax_load_more' ] );

        add_action( 'wp_ajax_jobmo_filter_jobs', [ $this, 'ajax_filter_jobs' ] );
        add_action( 'wp_ajax_nopriv_jobmo_filter_jobs', [ $this, 'ajax_filter_jobs' ] );

        add_action( 'wp_ajax_jobmo_get_job_detail', [ $this, 'ajax_get_job_detail' ] );
        add_action( 'wp_ajax_nopriv_jobmo_get_job_detail', [ $this, 'ajax_get_job_detail' ] );

        add_action( 'wp_ajax_jobmo_get_filters', [ $this, 'ajax_get_filters' ] );
        add_action( 'wp_ajax_nopriv_jobmo_get_filters', [ $this, 'ajax_get_filters' ] );

        add_action( 'wp_ajax_jobmo_apply_click', [ $this, 'ajax_apply_click' ] );
        add_action( 'wp_ajax_nopriv_jobmo_apply_click', [ $this, 'ajax_apply_click' ] );
    }

    /**
     * Build params array from POST data (shared by both AJAX handlers).
     */
    private function build_params_from_post( array $atts, int $offset = 0 ): array {
        return [
            'keyword'             => isset( $atts['keyword'] ) ? sanitize_text_field( $atts['keyword'] ) : '',
            'niche_keywords'      => isset( $atts['niche_keywords'] ) ? sanitize_text_field( $atts['niche_keywords'] ) : '',
            'location'            => isset( $atts['location'] ) ? sanitize_text_field( $atts['location'] ) : '',
            'job_type'            => isset( $atts['job_type'] ) ? sanitize_text_field( $atts['job_type'] ) : 'all',
            'filter_job_type'     => isset( $atts['filter_job_type'] ) ? sanitize_text_field( $atts['filter_job_type'] ) : '',
            'work_mode'           => isset( $atts['work_mode'] ) ? sanitize_text_field( $atts['work_mode'] ) : '',
            'salary_min'          => isset( $atts['salary_min'] ) ? sanitize_text_field( $atts['salary_min'] ) : '',
            'salary_max'          => isset( $atts['salary_max'] ) ? sanitize_text_field( $atts['salary_max'] ) : '',
            'state'               => isset( $atts['state'] ) ? sanitize_text_field( $atts['state'] ) : '',
            'city'                => isset( $atts['city'] ) ? sanitize_text_field( $atts['city'] ) : '',
            'company'             => isset( $atts['company'] ) ? sanitize_text_field( $atts['company'] ) : '',
            'sort_by'             => $this->get_sort_by_setting(),
            'limit'               => isset( $atts['limit'] ) ? absint( $atts['limit'] ) : 12,
            'offset'              => $offset,
        ];
    }

    private function get_sort_by_setting(): string {
        $settings = get_option( 'jobmo_settings', [] );
        $sort_by  = $settings['default_sort_by'] ?? 'most_relevant';
        return in_array( $sort_by, [ 'most_relevant', 'newest', 'high_cpa' ], true ) ? $sort_by : 'most_relevant';
    }

    /**
     * AJAX: Load more jobs (append to existing list).
     */
    public function ajax_load_more(): void {
        check_ajax_referer( 'jobmo_load_more', 'nonce' );

        $offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
        $atts_raw = isset( $_POST['atts'] ) ? wp_unslash( $_POST['atts'] ) : '{}'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded below; individual values sanitized in build_params_from_post().
        $atts     = json_decode( $atts_raw, true );

        if ( ! is_array( $atts ) ) {
            wp_send_json_error();
        }

        $params      = $this->build_params_from_post( $atts, $offset );
        $job_service = new JobService();
        $jobs        = $job_service->get_jobs( $params );
        $layout      = isset( $atts['layout'] ) ? sanitize_text_field( $atts['layout'] ) : 'list';

        ob_start();
        foreach ( $jobs as $jobmo_job ) {
            include JOBMO_PLUGIN_DIR . 'templates/job-card.php';
        }
        $html = ob_get_clean();

        wp_send_json_success( [
            'html'     => $html,
            'total'    => $job_service->get_total_jobs(),
            'count'    => count( $jobs ),
            'has_more' => $job_service->has_more(),
        ] );
    }

    /**
     * AJAX: Filter jobs (replace entire list).
     */
    public function ajax_filter_jobs(): void {
        check_ajax_referer( 'jobmo_load_more', 'nonce' );

        $atts_raw = isset( $_POST['atts'] ) ? wp_unslash( $_POST['atts'] ) : '{}'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded below; individual values sanitized in build_params_from_post().
        $atts     = json_decode( $atts_raw, true );

        if ( ! is_array( $atts ) ) {
            wp_send_json_error();
        }

        $params      = $this->build_params_from_post( $atts, 0 );
        $job_service = new JobService();
        $jobs        = $job_service->get_jobs( $params );
        $layout      = isset( $atts['layout'] ) ? sanitize_text_field( $atts['layout'] ) : 'list';
        $total_jobs  = $job_service->get_total_jobs();

        ob_start();
        if ( empty( $jobs ) ) {
            include JOBMO_PLUGIN_DIR . 'templates/no-jobs.php';
        } else {
            foreach ( $jobs as $jobmo_job ) {
                include JOBMO_PLUGIN_DIR . 'templates/job-card.php';
            }
        }
        $html = ob_get_clean();

        wp_send_json_success( [
            'html'     => $html,
            'total'    => $total_jobs,
            'count'    => count( $jobs ),
            'has_more' => $job_service->has_more(),
        ] );
    }

    /**
     * AJAX: Get job detail + similar jobs for modal.
     * Uses parallel HTTP requests for speed.
     */
    public function ajax_get_job_detail(): void {
        check_ajax_referer( 'jobmo_load_more', 'nonce' );

        $slug = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';

        if ( empty( $slug ) ) {
            wp_send_json_error( [ 'message' => __( 'Missing job slug.', 'job-monetizer' ) ] );
        }

        $client = new Client();

        // Fetch both job detail + similar jobs in parallel.
        $result  = $client->fetch_job_detail_parallel( $slug );
        $job     = $result['job'];
        $similar = $result['similar'];

        if ( ! $job ) {
            wp_send_json_error( [ 'message' => __( 'Job not found.', 'job-monetizer' ) ] );
        }

        // Ensure apply_url is set (API returns 'url', templates/JS expect 'apply_url').
        if ( ! isset( $job['apply_url'] ) && isset( $job['url'] ) ) {
            $job['apply_url'] = $job['url'];
        }

        // Sanitize description HTML server-side so the client can safely use innerHTML.
        if ( ! empty( $job['description'] ) ) {
            $job['description'] = wp_kses_post( $job['description'] );
        }

        wp_send_json_success( [
            'job'     => $job,
            'similar' => is_array( $similar ) ? array_slice( $similar, 0, 6 ) : [],
        ] );
    }

    /**
     * AJAX: Return cached filter options from the API.
     */
    public function ajax_get_filters(): void {
        check_ajax_referer( 'jobmo_load_more', 'nonce' );

        $client  = new Client();
        $filters = $client->fetch_filters();

        if ( false === $filters ) {
            wp_send_json_error( [ 'message' => __( 'Could not fetch filters.', 'job-monetizer' ) ] );
        }

        wp_send_json_success( $filters );
    }

    /**
     * AJAX: Log apply-click locally for analytics.
     *
     * Called via navigator.sendBeacon() from the frontend — fire-and-forget.
     * The actual job redirect is handled client-side (no API call needed).
     */
    public function ajax_apply_click(): void {
        check_ajax_referer( 'jobmo_load_more', 'nonce' );

        $job_id     = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
        $job_title  = isset( $_POST['job_title'] ) ? sanitize_text_field( wp_unslash( $_POST['job_title'] ) ) : '';
        $click_type = isset( $_POST['click_type'] ) ? sanitize_text_field( wp_unslash( $_POST['click_type'] ) ) : 'rpc';
        $location   = isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '';

        if ( empty( $job_id ) ) {
            wp_send_json_error();
        }

        $tracking = new TrackingService();
        $tracking->log_apply_click( $job_id, $job_title, $click_type, $location );

        wp_send_json_success();
    }

    /**
     * Register a privacy policy suggestion for the WordPress Privacy tools.
     */
    public function register_privacy_policy(): void {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }
        wp_add_privacy_policy_content(
            'Job Monetizer',
            wp_kses_post(
                __( 'When visitors browse job listings, this plugin sends search parameters (keywords, location, category) to the Artha.Link API (https://artha.link) to retrieve job data. When a visitor clicks "Apply", they are redirected to the job application page via a tracking link that includes the site domain for revenue attribution. No personal data is collected or stored by the plugin beyond standard server logs. For more details, see the <a href="https://artha.link/privacy">Artha.Link Privacy Policy</a>.', 'job-monetizer' )
            )
        );
    }

    /**
     * Add location column to tracking table for existing installs.
     */
    private function upgrade_db(): void {
        global $wpdb;

        // Table name is built exclusively from the WP-controlled prefix + a
        // hardcoded string — it is not user-supplied. esc_sql() is applied as
        // an extra precaution; $wpdb->prepare() cannot be used for DDL statements.
        $table = esc_sql( $wpdb->prefix . 'jobmo_tracking' );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $table_exists = $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" );
        if ( ! $table_exists ) {
            // Table isn't created yet (e.g. activation hook hasn't run yet in
            // this request) — nothing to upgrade. A fresh activation already
            // creates the table with the location column included.
            return;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $col = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}` LIKE 'location'" );
        if ( empty( $col ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN location VARCHAR(255) DEFAULT '' AFTER click_type" );
        }
        update_option( 'jobmo_db_version', '1.1' );
    }
}
