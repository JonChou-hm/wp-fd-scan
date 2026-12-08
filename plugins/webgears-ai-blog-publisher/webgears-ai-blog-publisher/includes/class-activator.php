<?php
if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

class WGBP_Activator {

        public static function activate() {
                self::create_topics_table();
                self::create_publish_log_table();
                self::set_default_options();
                set_transient( 'wgbp_activation_redirect', 1, 30 );
        }

        public static function deactivate() {
                $timestamp = wp_next_scheduled( 'wgbp_daily_publish' );
                if ( $timestamp ) {
                        wp_unschedule_event( $timestamp, 'wgbp_daily_publish' );
                }
        }

        public static function create_topics_table() {
                global $wpdb;
                $table_name      = $wpdb->prefix . 'wgbp_topics';
                $charset_collate = $wpdb->get_charset_collate();

                // dbDelta() format: plain CREATE TABLE, one field per line, two spaces after PRIMARY KEY.
                $sql = "CREATE TABLE {$table_name} (
id mediumint(9) NOT NULL AUTO_INCREMENT,
title varchar(500) NOT NULL,
status varchar(20) DEFAULT 'pending',
source varchar(20) DEFAULT 'manual',
post_id bigint(20) DEFAULT NULL,
created_at datetime DEFAULT CURRENT_TIMESTAMP,
used_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
KEY status_idx (status)
) {$charset_collate};";

                if ( ! function_exists( 'dbDelta' ) ) {
                        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
                }
                dbDelta( $sql );
        }

        public static function create_publish_log_table() {
                global $wpdb;
                $table_name      = $wpdb->prefix . 'wgbp_publish_log';
                $charset_collate = $wpdb->get_charset_collate();

                $sql = "CREATE TABLE {$table_name} (
id bigint(20) NOT NULL AUTO_INCREMENT,
topic_id mediumint(9) DEFAULT NULL,
title varchar(500) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT 'success',
post_id bigint(20) DEFAULT NULL,
message text,
published_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY  (id),
KEY published_at_idx (published_at)
) {$charset_collate};";

                if ( ! function_exists( 'dbDelta' ) ) {
                        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
                }
                dbDelta( $sql );
        }

        private static function set_default_options() {
                $defaults = array(
                        'ai_provider'      => 'openai',
                        'openai_api_key'   => '',
                        'model'            => 'gpt-4o-mini',
                        'gemini_api_key'   => '',
                        'gemini_model'     => 'gemini-3.5-flash-lite',
                        'max_tokens'       => 4000,
                        'temperature'      => 0.7,
                        'system_prompt'    => 'You are a professional SEO blog writer. Write detailed, engaging blog posts with proper HTML formatting using H2 and H3 subheadings, bullet points, and well-structured paragraphs. Focus on value for the reader.',
                        'default_category' => 0,
                        'default_tags'     => '',
                        'image_source'     => 'unsplash',
                        'unsplash_api_key' => '',
                        'schedule_enabled' => 'no',
                );

                $existing = get_option( 'wgbp_settings', array() );
                $merged   = wp_parse_args( $existing, $defaults );
                update_option( 'wgbp_settings', $merged );
        }
}
