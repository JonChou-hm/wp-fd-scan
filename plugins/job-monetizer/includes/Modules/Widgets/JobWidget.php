<?php
/**
 * Classic WordPress Widget — "Job Monetizer: Jobs"
 *
 * Displays a configurable compact list of jobs in any widget area
 * (sidebar, footer, header, etc.).
 */

namespace JobMonetizer\Modules\Widgets;

use JobMonetizer\Modules\Jobs\JobService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class JobWidget extends \WP_Widget {

    public function __construct() {
        parent::__construct(
            'jobmo_jobs_widget',
            __( 'Job Monetizer: Jobs', 'job-monetizer' ),
            [
                'description' => __( 'Display job listings in any widget area — sidebar, footer, header.', 'job-monetizer' ),
                'classname'   => 'jobmo-widget',
            ]
        );
    }

    /**
     * Front-end display.
     */
    public function widget( $args, $instance ): void {
        $title  = ! empty( $instance['title'] ) ? $instance['title'] : __( 'Latest Jobs', 'job-monetizer' );
        $title  = apply_filters( 'widget_title', $title, $instance, $this->id_base );
        $count  = ! empty( $instance['count'] ) ? absint( $instance['count'] ) : 5;
        $style  = ! empty( $instance['style'] ) ? sanitize_key( $instance['style'] ) : 'compact';
        $nkw   = ! empty( $instance['niche_keywords'] ) ? sanitize_text_field( $instance['niche_keywords'] ) : '';
        $loc    = ! empty( $instance['location'] ) ? sanitize_text_field( $instance['location'] ) : '';

        // Enqueue widget assets.
        wp_enqueue_style( 'jobmo-widget' );
        wp_enqueue_script( 'jobmo-widget' );

        $settings       = get_option( 'jobmo_settings', [] );
        $niche_keywords = ! empty( $nkw ) ? $nkw : ( $settings['default_niche_keywords'] ?? 'technology, software' );
        $location       = ! empty( $loc ) ? $loc : ( $settings['default_location'] ?? 'US' );

        $job_service = new JobService();
        $jobs        = $job_service->get_jobs( [
            'keyword'        => '',
            'niche_keywords' => $niche_keywords,
            'location'       => $location,
            'job_type'       => 'all',
            'sort_by'        => $settings['default_sort_by'] ?? 'most_relevant',
            'limit'          => $count,
            'offset'         => 0,
        ] );

        if ( empty( $jobs ) ) {
            return;
        }

        echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        if ( $title ) {
            echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }

        $jobmo_widget_jobs  = $jobs;
        $jobmo_widget_style = $style;

        include JOBMO_PLUGIN_DIR . 'templates/widgets/compact-list.php';

        echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Admin form.
     */
    public function form( $instance ): void {
        $title  = ! empty( $instance['title'] ) ? $instance['title'] : __( 'Latest Jobs', 'job-monetizer' );
        $count  = ! empty( $instance['count'] ) ? absint( $instance['count'] ) : 5;
        $style  = ! empty( $instance['style'] ) ? $instance['style'] : 'compact';
        $nkw    = ! empty( $instance['niche_keywords'] ) ? $instance['niche_keywords'] : '';
        $loc    = ! empty( $instance['location'] ) ? $instance['location'] : '';
        ?>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'job-monetizer' ); ?></label>
            <input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
                   name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
                   type="text" value="<?php echo esc_attr( $title ); ?>"/>
        </p>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'count' ) ); ?>"><?php esc_html_e( 'Number of jobs:', 'job-monetizer' ); ?></label>
            <input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'count' ) ); ?>"
                   name="<?php echo esc_attr( $this->get_field_name( 'count' ) ); ?>"
                   type="number" min="1" max="10" value="<?php echo esc_attr( $count ); ?>"/>
        </p>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'style' ) ); ?>"><?php esc_html_e( 'Display Style:', 'job-monetizer' ); ?></label>
            <select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'style' ) ); ?>"
                    name="<?php echo esc_attr( $this->get_field_name( 'style' ) ); ?>">
                <option value="compact" <?php selected( $style, 'compact' ); ?>><?php esc_html_e( 'Compact List', 'job-monetizer' ); ?></option>
                <option value="card" <?php selected( $style, 'card' ); ?>><?php esc_html_e( 'Mini Cards', 'job-monetizer' ); ?></option>
            </select>
        </p>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'niche_keywords' ) ); ?>"><?php esc_html_e( 'Niche Keywords (comma-separated):', 'job-monetizer' ); ?></label>
            <input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'niche_keywords' ) ); ?>"
                   name="<?php echo esc_attr( $this->get_field_name( 'niche_keywords' ) ); ?>"
                   type="text" value="<?php echo esc_attr( $nkw ); ?>"
                   placeholder="<?php esc_attr_e( 'Leave empty for defaults', 'job-monetizer' ); ?>"/>
        </p>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'location' ) ); ?>"><?php esc_html_e( 'Location code (US, IN, etc.):', 'job-monetizer' ); ?></label>
            <input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'location' ) ); ?>"
                   name="<?php echo esc_attr( $this->get_field_name( 'location' ) ); ?>"
                   type="text" value="<?php echo esc_attr( $loc ); ?>"
                   placeholder="<?php esc_attr_e( 'Leave empty for default', 'job-monetizer' ); ?>"/>
        </p>
        <?php
    }

    /**
     * Sanitize widget form values.
     */
    public function update( $new_instance, $old_instance ): array {
        $instance                = [];
        $instance['title']       = sanitize_text_field( $new_instance['title'] ?? '' );
        $instance['count']       = absint( $new_instance['count'] ?? 5 );
        $instance['style']       = sanitize_key( $new_instance['style'] ?? 'compact' );
        $instance['niche_keywords'] = sanitize_text_field( $new_instance['niche_keywords'] ?? '' );
        $instance['location']    = sanitize_text_field( $new_instance['location'] ?? '' );

        if ( $instance['count'] < 1 ) {
            $instance['count'] = 1;
        }
        if ( $instance['count'] > 10 ) {
            $instance['count'] = 10;
        }

        return $instance;
    }
}
