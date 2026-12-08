<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Cron {

    public function __construct() {
        add_filter( 'cron_schedules',          [ $this, 'add_intervals' ] );
        add_action( 'fixseal_health_check',   [ $this, 'run_health_check' ] );
        add_action( 'fixseal_link_crawl',     [ $this, 'run_link_crawl' ] );
        add_action( 'fixseal_purge_images',   [ $this, 'run_purge_images' ] );
        // Self-schedule for sites already active before this event was added
        add_action( 'init', [ __CLASS__, 'schedule' ] );
    }

    public function add_intervals( $schedules ) {
        $schedules['fixseal_6hours'] = [
            'interval' => 6 * HOUR_IN_SECONDS,
            'display'  => 'Every 6 Hours (FixSeal)',
        ];
        return $schedules;
    }

    public static function schedule() {
        if ( ! wp_next_scheduled( 'fixseal_health_check' ) ) {
            wp_schedule_event( time() + 60, 'fixseal_6hours', 'fixseal_health_check' );
        }
        if ( ! wp_next_scheduled( 'fixseal_link_crawl' ) ) {
            wp_schedule_event( time() + 300, 'daily', 'fixseal_link_crawl' );
        }
        if ( ! wp_next_scheduled( 'fixseal_purge_images' ) ) {
            wp_schedule_event( time() + 600, 'daily', 'fixseal_purge_images' );
        }
    }

    public static function unschedule() {
        wp_clear_scheduled_hook( 'fixseal_health_check' );
        wp_clear_scheduled_hook( 'fixseal_link_crawl' );
        wp_clear_scheduled_hook( 'fixseal_purge_images' );
    }

    public function run_health_check() {
        $monitor = new FixSeal_Monitor();
        $monitor->run_and_report();
    }

    public function run_link_crawl() {
        require_once FIXSEAL_PLUGIN_DIR . 'includes/checks/check-404s.php';
        FixSeal_Check_404s::purge_old_logs();
    }

    // ─── Delete screenshot attachments older than the configured threshold ────
    public function run_purge_images() {
        $opts = get_option( 'fixseal_settings', [] );
        $days = isset( $opts['auto_delete_images_days'] ) ? (int) $opts['auto_delete_images_days'] : 7;

        if ( $days <= 0 ) return; // 0 = disabled

        $cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

        // Find fixseal_lead posts older than $days that still have a screenshot
        $posts = get_posts( [
            'post_type'      => 'fixseal_lead',
            'post_status'    => 'any',
            'posts_per_page' => 50,   // process in batches to avoid timeouts
            'date_query'     => [ [ 'before' => $cutoff, 'inclusive' => true ] ],
            'meta_query'     => [ [ 'key' => '_sd_screenshot_id', 'compare' => 'EXISTS' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'fields'         => 'ids',
        ] );

        foreach ( $posts as $post_id ) {
            $attach_id = (int) get_post_meta( $post_id, '_sd_screenshot_id', true );
            if ( $attach_id ) {
                wp_delete_attachment( $attach_id, true ); // true = force delete (skip trash)
            }
            delete_post_meta( $post_id, '_sd_screenshot_id' );
            delete_post_meta( $post_id, '_sd_screenshot_url' );
        }
    }
}
