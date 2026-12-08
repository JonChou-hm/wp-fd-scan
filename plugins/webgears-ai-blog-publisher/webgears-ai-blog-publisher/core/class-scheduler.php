<?php
if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

class WGBP_Scheduler {

        const CRON_HOOK = 'wgbp_daily_publish';

        public static function init() {
                add_action( self::CRON_HOOK, array( __CLASS__, 'scheduled_publish' ) );
                add_filter( 'cron_schedules', array( __CLASS__, 'add_cron_schedules' ) );
        }

        /**
         * Add any custom cron intervals needed (Pro can hook via filter).
         *
         * @param array $schedules Existing schedules.
         * @return array
         */
        public static function add_cron_schedules( $schedules ) {
                return apply_filters( 'wgbp_pro_schedule_options', $schedules );
        }

        /**
         * Set up the daily cron event at 9:00 AM site time.
         */
        public static function setup_schedule() {
                $options  = get_option( 'wgbp_settings', array() );
                $enabled  = $options['schedule_enabled'] ?? 'no';

                self::teardown_schedule();

                if ( 'yes' !== $enabled ) {
                        return;
                }

                $hour        = max( 0, min( 23, intval( $options['schedule_hour'] ?? 9 ) ) );
                $timezone    = wp_timezone();
                $dt_now      = new DateTime( 'now', $timezone );
                $dt_target   = new DateTime( sprintf( 'today %02d:00:00', $hour ), $timezone );

                if ( $dt_target <= $dt_now ) {
                        $dt_target->modify( '+1 day' );
                }

                wp_schedule_event( $dt_target->getTimestamp(), 'daily', self::CRON_HOOK );
        }

        /**
         * Timestamp of the next automatic post, or 0. The Pro add-on can report its own schedule.
         *
         * @return int
         */
        public static function get_next_run() {
                return intval( apply_filters( 'wgbp_next_run', (int) wp_next_scheduled( self::CRON_HOOK ) ) );
        }

        /**
         * How many posts the schedule writes per day, used for the "topics last N days" estimate.
         *
         * @return float
         */
        public static function get_posts_per_day() {
                return max( 0.01, floatval( apply_filters( 'wgbp_posts_per_day', 1 ) ) );
        }

        /**
         * Remove the scheduled cron event.
         */
        public static function teardown_schedule() {
                $timestamp = wp_next_scheduled( self::CRON_HOOK );
                if ( $timestamp ) {
                        wp_unschedule_event( $timestamp, self::CRON_HOOK );
                }
        }

        /**
         * Cron callback: pick the next pending topic and generate + save a post.
         */
        public static function scheduled_publish() {
                global $wpdb;
                $table = $wpdb->prefix . 'wgbp_topics';

                $topic = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
                        $wpdb->prepare( "SELECT * FROM %i WHERE status = 'pending' ORDER BY id ASC LIMIT 1", $table )
                );

                if ( ! $topic ) {
                        return;
                }

                if ( function_exists( 'set_time_limit' ) ) {
                        @set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
                }

                $result = self::publish_topic( $topic );
                self::log_publish_result( $topic, $result );
        }

        /**
         * Write a publish attempt to the log table and prune entries older than 30 days.
         *
         * @param object         $topic  Row from {prefix}wgbp_topics.
         * @param int|WP_Error   $result Post ID returned by publish_topic(), or WP_Error on failure.
         */
        public static function log_publish_result( $topic, $result ) {
                global $wpdb;
                $log_table = $wpdb->prefix . 'wgbp_publish_log';

                // Ensure table exists (handles sites that activated before this feature shipped).
                if ( null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $log_table ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                        if ( class_exists( 'WGBP_Activator' ) ) {
                                WGBP_Activator::create_publish_log_table();
                        }
                }

                $is_success = ! is_wp_error( $result ) && $result > 0;
                $post_id    = $is_success ? intval( $result ) : null;
                $message    = is_wp_error( $result ) ? $result->get_error_message() : null;

                $title = function_exists( 'mb_substr' )
                        ? mb_substr( $topic->title, 0, 500 )
                        : substr( $topic->title, 0, 500 );

                $row = array(
                        'topic_id'     => intval( $topic->id ),
                        'title'        => $title,
                        'status'       => $is_success ? 'success' : 'failed',
                        'published_at' => current_time( 'mysql', true ),
                );
                $formats = array( '%d', '%s', '%s', '%s' );

                if ( null !== $post_id ) {
                        $row['post_id'] = $post_id;
                        $formats[]      = '%d';
                }
                if ( null !== $message ) {
                        $row['message'] = $message;
                        $formats[]      = '%s';
                }

                $wpdb->insert( $log_table, $row, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.

                // Prune entries older than 30 days.
                $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
                        $wpdb->prepare(
                                'DELETE FROM %i WHERE published_at < %s',
                                $log_table,
                                gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) )
                        )
                );
        }

        /**
         * Generate and publish a post for a single topic row.
         * Shared by the Free scheduler, Pro scheduler, and Pro bulk generate.
         *
         * @param object $topic Row from {prefix}wgbp_topics.
         * @return int|WP_Error Post ID on success, WP_Error on failure.
         */
        public static function publish_topic( $topic ) {
                if ( ! class_exists( 'WGBP_Content_Generator' ) || ! class_exists( 'WGBP_Image_Handler' ) ) {
                        return new WP_Error( 'missing_classes', __( 'Required Free plugin classes not loaded.', 'webgears-ai-blog-publisher' ) );
                }

                $generator     = WGBP_Content_Generator::get_instance();
                $image_handler = WGBP_Image_Handler::get_instance();
                $options       = get_option( 'wgbp_settings', array() );

                $result = $generator->generate_blog_post( $topic->title );
                if ( is_wp_error( $result ) ) {
                        self::mark_topic_failed( $topic );
                        return $result;
                }

                $content = apply_filters( 'wgbp_post_content', $result['content'], $topic->title );

                $post_data = array(
                        'post_title'   => $result['title'],
                        'post_content' => $content,
                        'post_status'  => apply_filters( 'wgbp_post_status', 'draft' ),
                        'post_author'  => self::get_post_author_id(),
                );

                $cat_id = intval( $options['default_category'] ?? 0 );
                if ( $cat_id > 0 ) {
                        $post_data['post_category'] = array( $cat_id );
                }

                $tags = sanitize_text_field( $options['default_tags'] ?? '' );
                if ( ! empty( $tags ) ) {
                        $post_data['tags_input'] = $tags;
                }

                $post_id = wp_insert_post( $post_data, true );

                if ( is_wp_error( $post_id ) || ! $post_id ) {
                        self::mark_topic_failed( $topic );
                        return is_wp_error( $post_id ) ? $post_id : new WP_Error( 'insert_failed', __( 'Failed to create post.', 'webgears-ai-blog-publisher' ) );
                }

                $attachment_id = $image_handler->get_featured_image( $topic->title );
                if ( ! is_wp_error( $attachment_id ) && $attachment_id ) {
                        set_post_thumbnail( $post_id, $attachment_id );
                }

                global $wpdb;
                $table = $wpdb->prefix . 'wgbp_topics';

                $wpdb->update(
                        $table,
                        array(
                                'status'  => 'used',
                                'post_id' => $post_id,
                                'used_at' => current_time( 'mysql' ),
                        ),
                        array( 'id' => intval( $topic->id ) ),
                        array( '%s', '%d', '%s' ),
                        array( '%d' )
                );

                do_action( 'wgbp_after_scheduled_publish', $post_id, $topic );

                return $post_id;
        }

        /**
         * Move a topic out of the pending queue after a failed attempt, so one broken topic
         * does not block the scheduler every day. The reason is kept in the publish log and
         * the topic can be retried from the Topics page.
         *
         * @param object $topic Row from {prefix}wgbp_topics.
         */
        public static function mark_topic_failed( $topic ) {
                global $wpdb;
                $wpdb->update(
                        $wpdb->prefix . 'wgbp_topics',
                        array( 'status' => 'failed' ),
                        array( 'id' => intval( $topic->id ) ),
                        array( '%s' ),
                        array( '%d' )
                );
        }

        /**
         * Author for generated posts: the current user, or (in cron, where nobody is logged in)
         * the first administrator. User ID 1 is not guaranteed to exist.
         *
         * @return int
         */
        private static function get_post_author_id() {
                $user_id = get_current_user_id();
                if ( $user_id ) {
                        return $user_id;
                }

                $admins = get_users(
                        array(
                                'role'    => 'administrator',
                                'number'  => 1,
                                'orderby' => 'ID',
                                'order'   => 'ASC',
                                'fields'  => 'ID',
                        )
                );

                return ! empty( $admins ) ? intval( $admins[0] ) : 1;
        }
}
