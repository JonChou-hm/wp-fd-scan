<?php
/*
 * Plugin Name:			Envision Posts Design
 * Plugin URI:			https://pluginenvision.com/plugins/envision-posts-design
 * Description:			Display posts in beautiful grid layouts.
 * Version:				0.01
 * Requires at least:	6.5
 * Requires PHP:		7.4
 * Author:				Plugin Envision
 * Author URI:			https://pluginenvision.com
 * License:				GPLv3 lor later
 * License URI:			https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:			envision-posts-design
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EVPD_VERSION', defined( 'WP_DEBUG' ) && WP_DEBUG ? time() : '0.01' );
define( 'EVPD_DIR_URL', plugin_dir_url( __FILE__ ) );
define( 'EVPD_DIR_PATH', plugin_dir_path( __FILE__ ) );

require_once EVPD_DIR_PATH . 'includes/class-query.php';

if ( ! class_exists( 'EVPDPlugin' ) ) {
	class EVPDPlugin {
		public function __construct() {
			add_action( 'init', [ $this, 'onInit' ] );
			add_action( 'rest_api_init', [ $this, 'registerRestRoutes' ] );
		}

		public function onInit() {
			register_block_type( __DIR__ . '/build' );
		}

		public function registerRestRoutes() {
			register_rest_route( 'envision-posts-design/v1', '/meta-keys', [
				'methods'             => 'GET',
				'callback'            => [ $this, 'getMetaKeys' ],
				'permission_callback' => function() {
					return current_user_can( 'manage_options' );
				},
				'args'                => [
					'post_type' => [
						'description'       => __( 'Post type to query distinct meta keys for.', 'envision-posts-design' ),
						'type'              => 'string',
						'default'           => 'post',
						'sanitize_callback' => 'sanitize_key',
					],
				],
			] );

			register_rest_route( 'envision-posts-design/v1', '/meta-values', [
				'methods'             => 'GET',
				'callback'            => [ $this, 'getMetaValues' ],
				'permission_callback' => function() {
					return current_user_can( 'manage_options' );
				},
				'args'                => [
					'key' => [
						'description'       => __( 'Meta key to query distinct values for.', 'envision-posts-design' ),
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			] );
		}

		public function getMetaKeys( $request ) {
			global $wpdb;
			$post_type   = sanitize_key( $request->get_param( 'post_type' ) ?: 'post' );
			$cache_key   = 'evpd_meta_keys_' . $post_type;
			$cache_group = 'envision_posts_design';

			$keys = wp_cache_get( $cache_key, $cache_group );
			if ( false === $keys ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query required; WordPress core provides no API to fetch distinct postmeta keys for a post type. Results are cached.
				$keys = $wpdb->get_col( $wpdb->prepare(
					"SELECT DISTINCT pm.meta_key 
					 FROM {$wpdb->postmeta} pm 
					 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id 
					 WHERE p.post_type = %s 
					   AND pm.meta_key != '' 
					   AND pm.meta_key NOT LIKE %s 
					 ORDER BY pm.meta_key ASC 
					 LIMIT 150",
					$post_type,
					$wpdb->esc_like( '_' ) . '%'
				) );

				$keys = $keys ?: [];
				wp_cache_set( $cache_key, $keys, $cache_group, HOUR_IN_SECONDS );
			}

			return rest_ensure_response( $keys );
		}

		public function getMetaValues( $request ) {
			global $wpdb;
			$key = sanitize_text_field( $request->get_param( 'key' ) );
			if ( empty( $key ) ) {
				return rest_ensure_response( [] );
			}

			$cache_key   = 'evpd_meta_values_' . md5( $key );
			$cache_group = 'envision_posts_design';

			$values = wp_cache_get( $cache_key, $cache_group );
			if ( false === $values ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query required; WordPress core provides no API to fetch distinct meta values for a specific key. Results are cached.
				$values = $wpdb->get_col( $wpdb->prepare(
					"SELECT DISTINCT meta_value 
					 FROM {$wpdb->postmeta} 
					 WHERE meta_key = %s 
					   AND meta_value != '' 
					 ORDER BY meta_value ASC 
					 LIMIT 50",
					$key
				) );

				$values = $values ?: [];
				wp_cache_set( $cache_key, $values, $cache_group, HOUR_IN_SECONDS );
			}

			return rest_ensure_response( $values );
		}
	}
	new EVPDPlugin();
}
