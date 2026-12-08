<?php
if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

class WGBP_Topics {

        public static function init() {
                add_action( 'wp_ajax_wgbp_add_topics', array( __CLASS__, 'ajax_add_topics' ) );
                add_action( 'wp_ajax_wgbp_delete_topic', array( __CLASS__, 'ajax_delete_topic' ) );
                add_action( 'wp_ajax_wgbp_generate_single', array( __CLASS__, 'ajax_generate_single' ) );
        }

        /**
         * AJAX: Add topics from a bulk textarea.
         */
        public static function ajax_add_topics() {
                check_ajax_referer( 'wgbp_nonce', 'nonce' );

                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webgears-ai-blog-publisher' ) ) );
                }

                $raw_topics = isset( $_POST['topics'] ) ? sanitize_textarea_field( wp_unslash( $_POST['topics'] ) ) : '';
                if ( empty( $raw_topics ) ) {
                        wp_send_json_error( array( 'message' => __( 'No topics provided.', 'webgears-ai-blog-publisher' ) ) );
                }

                global $wpdb;
                $table = $wpdb->prefix . 'wgbp_topics';
                $lines = array_filter( array_map( 'trim', explode( "\n", $raw_topics ) ) );
                $added = 0;

                foreach ( $lines as $line ) {
                        if ( empty( $line ) ) {
                                continue;
                        }
                        $inserted = $wpdb->insert(
                                $table,
                                array(
                                        'title'      => sanitize_text_field( $line ),
                                        'status'     => 'pending',
                                        'source'     => 'manual',
                                        'created_at' => current_time( 'mysql' ),
                                ),
                                array( '%s', '%s', '%s', '%s' )
                        );
                        if ( $inserted ) {
                                $added++;
                        }
                }

                wp_send_json_success(
                        array(
                                /* translators: %d: number of topics added */
                                'message' => sprintf( _n( '%d topic added.', '%d topics added.', $added, 'webgears-ai-blog-publisher' ), $added ),
                                'added'   => $added,
                        )
                );
        }

        /**
         * AJAX: Delete a single topic by ID.
         */
        public static function ajax_delete_topic() {
                check_ajax_referer( 'wgbp_nonce', 'nonce' );

                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webgears-ai-blog-publisher' ) ) );
                }

                // One ID (topic_id) or several (topic_ids[]) for the "Delete" bulk action.
                $ids = isset( $_POST['topic_ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['topic_ids'] ) ) : array();
                if ( isset( $_POST['topic_id'] ) ) {
                        $ids[] = intval( $_POST['topic_id'] );
                }
                $ids = array_values( array_unique( array_filter( $ids ) ) );

                if ( empty( $ids ) ) {
                        wp_send_json_error( array( 'message' => __( 'Invalid topic ID.', 'webgears-ai-blog-publisher' ) ) );
                }

                global $wpdb;
                $table   = $wpdb->prefix . 'wgbp_topics';
                $deleted = 0;
                foreach ( $ids as $id ) {
                        $deleted += (int) $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
                }

                if ( $deleted ) {
                        wp_send_json_success(
                                array(
                                        /* translators: %d: number of deleted topics */
                                        'message' => sprintf( _n( '%d topic deleted.', '%d topics deleted.', $deleted, 'webgears-ai-blog-publisher' ), $deleted ),
                                        'deleted' => $ids,
                                )
                        );
                } else {
                        wp_send_json_error( array( 'message' => __( 'Could not delete topic.', 'webgears-ai-blog-publisher' ) ) );
                }
        }

        /**
         * AJAX: Generate a single post for a topic.
         */
        public static function ajax_generate_single() {
                check_ajax_referer( 'wgbp_nonce', 'nonce' );

                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webgears-ai-blog-publisher' ) ) );
                }

                $topic_id = isset( $_POST['topic_id'] ) ? intval( $_POST['topic_id'] ) : 0;
                if ( ! $topic_id ) {
                        wp_send_json_error( array( 'message' => __( 'Invalid topic ID.', 'webgears-ai-blog-publisher' ) ) );
                }

                // Generating a long post can take longer than the default PHP limit.
                if ( function_exists( 'set_time_limit' ) ) {
                        @set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
                }

                global $wpdb;
                $table = $wpdb->prefix . 'wgbp_topics';
                $topic = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $topic_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.

                if ( ! $topic ) {
                        wp_send_json_error( array( 'message' => __( 'Topic not found.', 'webgears-ai-blog-publisher' ) ) );
                }

                if ( 'used' === $topic->status ) {
                        wp_send_json_error( array( 'message' => __( 'A post has already been generated for this topic.', 'webgears-ai-blog-publisher' ) ) );
                }

                // Same path as the scheduler, so manual runs are logged and fire the same hooks.
                $post_id = WGBP_Scheduler::publish_topic( $topic );
                WGBP_Scheduler::log_publish_result( $topic, $post_id );

                if ( is_wp_error( $post_id ) ) {
                        wp_send_json_error( array( 'message' => $post_id->get_error_message() ) );
                }

                wp_send_json_success(
                        array(
                                'message'  => __( 'Post generated successfully!', 'webgears-ai-blog-publisher' ),
                                'post_id'  => $post_id,
                                'edit_url' => get_edit_post_link( $post_id, 'raw' ),
                                'view_url' => get_permalink( $post_id ),
                        )
                );
        }
}
