<?php
/**
 * Widget Shortcodes — Place job widgets anywhere via shortcodes.
 *
 * Available shortcodes:
 *   [jobmo_widget]         — Compact sidebar-style list (default 5 jobs).
 *   [jobmo_banner]         — Horizontal banner strip (1 featured job).
 *   [jobmo_inline]         — In-content ad block (1-3 jobs, blends with text).
 */

namespace JobMonetizer\Modules\Widgets;

use JobMonetizer\API\Client;
use JobMonetizer\Modules\Jobs\JobService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WidgetShortcodes {

    public function init(): void {
        add_shortcode( 'jobmo_widget', [ $this, 'render_widget' ] );
        add_shortcode( 'jobmo_banner', [ $this, 'render_banner' ] );
        add_shortcode( 'jobmo_inline', [ $this, 'render_inline' ] );
    }

    /**
     * Fetch jobs using shared logic.
     */
    private function fetch_jobs( array $atts ): array {
        $settings       = get_option( 'jobmo_settings', [] );
        $niche_keywords = ! empty( $atts['niche_keywords'] )
            ? sanitize_text_field( $atts['niche_keywords'] )
            : ( $settings['default_niche_keywords'] ?? Client::get_default_niche_keywords() );
        $location       = ! empty( $atts['location'] )
            ? sanitize_text_field( $atts['location'] )
            : ( $settings['default_location'] ?? 'US' );

        $job_service = new JobService();

        return $job_service->get_jobs( [
            'keyword'        => isset( $atts['keyword'] ) ? sanitize_text_field( $atts['keyword'] ) : '',
            'niche_keywords' => $niche_keywords,
            'location'       => $location,
            'job_type'       => isset( $atts['job_type'] ) ? sanitize_text_field( $atts['job_type'] ) : 'all',
            'sort_by'        => $settings['default_sort_by'] ?? 'most_relevant',
            'limit'          => isset( $atts['count'] ) ? absint( $atts['count'] ) : 5,
            'offset'         => 0,
        ] );
    }

    /**
     * Enqueue widget-specific assets.
     */
    private function enqueue_assets(): void {
        wp_enqueue_style( 'jobmo-widget' );
        wp_enqueue_script( 'jobmo-widget' );
    }

    /**
     * [jobmo_widget] — Compact vertical list for sidebars / footers.
     *
     * Attributes:
     *   title      — Heading text (default "Latest Jobs").
     *   count      — Number of jobs (default 5, max 10).
     *   niche_keywords — Comma-separated keywords to target relevant jobs.
     *   location   — Country code.
     *   keyword    — Search keyword.
     *   job_type   — full_time, part_time, contract, etc.
     *   theme      — light | dark (default light).
     */
    public function render_widget( $atts ): string {
        $atts = shortcode_atts( [
            'title'      => __( 'Latest Jobs', 'job-monetizer' ),
            'count'      => 5,
            'niche_keywords' => '',
            'location'   => '',
            'keyword'    => '',
            'job_type'   => 'all',
            'theme'      => 'light',
        ], $atts, 'jobmo_widget' );

        $atts['count'] = min( absint( $atts['count'] ), 10 );
        $jobs = $this->fetch_jobs( $atts );

        if ( empty( $jobs ) ) {
            return '';
        }

        $this->enqueue_assets();

        $jobmo_widget_jobs  = $jobs;
        $jobmo_widget_title = sanitize_text_field( $atts['title'] );
        $jobmo_widget_theme = in_array( $atts['theme'], [ 'light', 'dark' ], true ) ? $atts['theme'] : 'light';

        ob_start();
        include JOBMO_PLUGIN_DIR . 'templates/widgets/compact-list.php';
        return ob_get_clean();
    }

    /**
     * [jobmo_banner] — Horizontal banner strip (great for headers / between content).
     *
     * Attributes:
     *   niche_keywords, location, keyword, job_type — filters.
     *   theme      — light | dark | accent.
     *   label      — Left-side label text (default "Featured Job").
     */
    public function render_banner( $atts ): string {
        $atts = shortcode_atts( [
            'niche_keywords' => '',
            'location'   => '',
            'keyword'    => '',
            'job_type'   => 'all',
            'theme'      => 'accent',
            'label'      => __( 'Featured Job', 'job-monetizer' ),
            'count'      => 1,
        ], $atts, 'jobmo_banner' );

        $atts['count'] = 1; // Banner always shows one job.
        $jobs = $this->fetch_jobs( $atts );

        if ( empty( $jobs ) ) {
            return '';
        }

        $this->enqueue_assets();

        $jobmo_widget_job   = $jobs[0];
        $jobmo_widget_label = sanitize_text_field( $atts['label'] );
        $jobmo_widget_theme = in_array( $atts['theme'], [ 'light', 'dark', 'accent' ], true ) ? $atts['theme'] : 'accent';

        ob_start();
        include JOBMO_PLUGIN_DIR . 'templates/widgets/banner-strip.php';
        return ob_get_clean();
    }

    /**
     * [jobmo_inline] — In-content ad block that blends with article text.
     *
     * Attributes:
     *   count      — Number of jobs (default 2, max 4).
     *   niche_keywords, location, keyword, job_type — filters.
     *   theme      — light | dark.
     */
    public function render_inline( $atts ): string {
        $atts = shortcode_atts( [
            'count'      => 2,
            'niche_keywords' => '',
            'location'   => '',
            'keyword'    => '',
            'job_type'   => 'all',
            'theme'      => 'light',
        ], $atts, 'jobmo_inline' );

        $atts['count'] = min( absint( $atts['count'] ), 4 );
        $jobs = $this->fetch_jobs( $atts );

        if ( empty( $jobs ) ) {
            return '';
        }

        $this->enqueue_assets();

        $jobmo_widget_jobs  = $jobs;
        $jobmo_widget_theme = in_array( $atts['theme'], [ 'light', 'dark' ], true ) ? $atts['theme'] : 'light';

        ob_start();
        include JOBMO_PLUGIN_DIR . 'templates/widgets/inline-ads.php';
        return ob_get_clean();
    }
}
