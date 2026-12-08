<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AlertHub_API {

    public static function send_alert( $alert_id, $title, $description, $level = 'info', $args = array() ) {
        // Wrap everything to prevent any crash impacting the main site

        try {
            // Helper function to process {{placeholders}} with dot notation support (e.g. {{0}}, {{1.post_title}})
            $replacer = function( $matches ) use ( $args ) {
                $keys = explode( '.', $matches[1] );
                $value = $args;

                foreach ( $keys as $key ) {
                    if ( is_array( $value ) && isset( $value[ $key ] ) ) {
                        $value = $value[ $key ];
                    } elseif ( is_object( $value ) && isset( $value->$key ) ) {
                        $value = $value->$key;
                    } elseif ( is_object( $value ) && method_exists( $value, 'get_' . $key ) ) {
                         // Optional: support getters like get_title() via {{object.title}}? 
                         // Maybe safer to stick to props or explicit logic, but public props are standard in WP Post objects.
                         // Let's stick to direct property or array access for stability.
                         return $matches[0];
                    } else {
                        return $matches[0]; // key not found, return original string
                    }
                }

                if ( is_scalar( $value ) ) {
                    return $value;
                }
                if ( is_object( $value ) || is_array( $value ) ) {
                    return json_encode( $value ); // Fallback representation
                }
                return $matches[0];
            };

            $title       = preg_replace_callback( '/\{\{(.*?)\}\}/', $replacer, $title );
            $description = preg_replace_callback( '/\{\{(.*?)\}\}/', $replacer, $description );
            
        } catch ( Exception $e ) {
            // Ignore template errors
        } catch ( Throwable $e ) {
            // Ignore template errors
        }

        try {
            // Log to local DB
            global $wpdb;
            $table_name = $wpdb->prefix . 'alerthub_logs';
            $wpdb->insert( 
                $table_name, 
                array( 
                    'alert_id'    => $alert_id,
                    'title'       => $title, 
                    'description' => $description, // Now description is variable
                    'level'       => $level,
                    'created_at'  => current_time( 'mysql' ), 
                ) 
            );
        } catch ( Exception $e ) {
            // Ignore DB errors
        } catch ( Throwable $e ) {
            // Ignore DB errors
        }
        
        try {
            $project_key = get_option( 'alerthub_project_key' );
            
            if ( empty( $project_key ) ) {
                return;
            }

            $source      = get_option( 'alerthub_source', get_bloginfo( 'name' ) );
            $webhook_url = "https://api.thealerthub.com/sendAlert";

            $body = array(
                'ah_key'         => $project_key,
                'ah_title'       => $title,
                'ah_description' => $description,
                'ah_level'       => $level,
                'ah_source'      => $source,
                'url'            => get_site_url(),
                'timestamp'      => current_time( 'mysql' ),
            );

            $json_body = wp_json_encode( $body ); // Use wp_json_encode for better safety in WP

            if ( false === $json_body ) {
                return;
            }
            
            $remote_args = array(
                'body'        => $json_body,
                'headers'     => array( 'Content-Type' => 'application/json' ),
                'timeout'     => 5,
                'blocking'    => false, 
                'data_format' => 'body',
            );

            wp_remote_post( $webhook_url, $remote_args );

        } catch ( Exception $e ) {
            // Fail silently
        } catch ( Throwable $e ) {
            // Fail silently for PHP 7+ errors
        }
    }
}
