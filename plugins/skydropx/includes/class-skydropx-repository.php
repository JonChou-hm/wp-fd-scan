<?php
/**
 * Repository for plugin data operations.
 *
 * Handles WooCommerce API keys CRUD and cleanup of related webhooks.
 *
 * @package   Skydropx
 * @subpackage Skydropx/includes
 * @since     1.0.0
 */

namespace Skydropx\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use Skydropx\Helper\Helper;

/**
 * Data access layer for API keys and webhooks.
 */
class Skydropx_Repository {

	/**
	 * Object cache group; registered as non persistent.
	 *
	 * @var string
	 */
	private const CACHE_GROUP = 'skydropx';

	/**
	 * Object cache key for has_plugin_api_keys().
	 *
	 * @var string
	 */
	private const HAS_KEYS_CACHE_KEY = 'has_plugin_api_keys';

	/**
	 * Retrieve WooCommerce API key row by hashed consumer key.
	 *
	 * Always restricts to keys created by this plugin (description starting with Skydropx).
	 *
	 * @since 1.0.0
	 * @param string $hashed_key          Hashed consumer key (wc_api_hash(ck)).
	 * @param array  $allowed_permissions Optional list of allowed permissions to filter.
	 * @return array|null                 Array with 'user_id', 'permissions' and 'consumer_secret' or null.
	 */
	public function get_api_key_by_hashed_key( $hashed_key, $allowed_permissions = array() ) {
		global $wpdb;

		if ( empty( $hashed_key ) ) {
			return null;
		}

		$table  = $wpdb->prefix . 'woocommerce_api_keys';
		$where  = 'consumer_key = %s';
		$params = array( $hashed_key );

		if ( is_array( $allowed_permissions ) && ! empty( $allowed_permissions ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $allowed_permissions ), '%s' ) );
			$where       .= " AND permissions IN ( {$placeholders} )";
			$params       = array_merge( $params, array_values( $allowed_permissions ) );
		}

		$where   .= ' AND description LIKE %s';
		$params[] = $this->plugin_key_description_pattern();

		$query = "SELECT user_id, permissions, consumer_secret FROM {$table} WHERE {$where} LIMIT 1";

		$row = $wpdb->get_row( $wpdb->prepare( $query, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $query only joins literals and placeholders; values go through $wpdb->prepare().
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Newest read_write API key created by this plugin: the one the platform holds.
	 *
	 * @since 2.1.5
	 * @return array|null Array with 'consumer_secret' and 'user_id', or null when there is none.
	 */
	public function fetch_plugin_api_key(): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT consumer_secret, user_id FROM ' . $wpdb->prefix . 'woocommerce_api_keys WHERE description LIKE %s AND permissions = %s ORDER BY key_id DESC LIMIT 1',
				$this->plugin_key_description_pattern(),
				'read_write'
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Whether any read_write API key created by this plugin exists, whoever owns it.
	 *
	 * The answer is cached for the current request only.
	 *
	 * @since 2.1.5
	 * @return bool
	 */
	public function has_plugin_api_keys(): bool {
		global $wpdb;

		// Keys can be revoked outside the plugin, so the answer only lives for this request.
		wp_cache_add_non_persistent_groups( self::CACHE_GROUP );

		$cached = wp_cache_get( self::HAS_KEYS_CACHE_KEY, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return (bool) $cached;
		}

		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT 1 FROM ' . $wpdb->prefix . 'woocommerce_api_keys WHERE description LIKE %s AND permissions = %s LIMIT 1',
				$this->plugin_key_description_pattern(),
				'read_write'
			)
		);

		wp_cache_set( self::HAS_KEYS_CACHE_KEY, null === $found ? 0 : 1, self::CACHE_GROUP );

		return null !== $found;
	}

	/**
	 * Delete the active webhooks that deliver to the platform (https://ecommerce.pro.skydropx.com).
	 *
	 * Uses WooCommerce's data store so its caches and hooks stay consistent.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function clean_webhooks() {
		if ( ! class_exists( 'WC_Data_Store' ) || ! function_exists( 'wc_get_webhook' ) ) {
			return;
		}

		try {
			$deleted = 0;
			foreach ( \WC_Data_Store::load( 'webhook' )->get_webhooks_ids( 'active' ) as $webhook_id ) {
				$webhook = wc_get_webhook( $webhook_id );
				if ( $webhook && false !== stripos( $webhook->get_delivery_url(), 'https://ecommerce.pro.skydropx.com' ) ) {
					$webhook->delete( true );
					++$deleted;
				}
			}

			// Translators: %d is the number of deleted webhooks.
			Helper::log_info( sprintf( __( 'Webhooks deleted: %d', 'skydropx' ), $deleted ) );
		} catch ( \Throwable $th ) {
			// Translators: %s is the error message encountered while deleting webhooks.
			Helper::log_error( sprintf( __( 'Exception occurred deleting webhooks: %s', 'skydropx' ), esc_html( $th->getMessage() ) ) );
		}
	}

	/**
	 * Delete API keys created by this plugin.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function delete_api_keys() {
		try {
			global $wpdb;

			$result = $wpdb->query(
				$wpdb->prepare(
					'DELETE FROM ' . $wpdb->prefix . 'woocommerce_api_keys WHERE description LIKE %s AND permissions = %s',
					$this->plugin_key_description_pattern(),
					'read_write'
				)
			);

			wp_cache_delete( self::HAS_KEYS_CACHE_KEY, self::CACHE_GROUP );
			$this->log_query_results( $result );
		} catch ( \Throwable $th ) {
			Helper::log_error(
				sprintf(
					// Translators: %s is the error message encountered during API key deletion.
					__( 'Exception occurred deleting API keys: %s', 'skydropx' ),
					esc_html( $th->getMessage() )
				)
			);
		}
	}

	/**
	 * Reset API keys by deleting existing ones and creating new ones.
	 *
	 * @since 1.0.0
	 * @return array|\WP_Error New [consumer_key, consumer_secret] or WP_Error on failure.
	 */
	public function reset_api_keys() {
		$this->delete_api_keys();
		return $this->create_wc_api_keys();
	}

	/**
	 * Create WooCommerce API keys for the current user.
	 *
	 * @since 1.0.0
	 * @return array|\WP_Error Array [consumer_key, consumer_secret] or WP_Error on failure.
	 */
	private function create_wc_api_keys() {
		global $wpdb;

		$user = wp_get_current_user();
		if ( ! $user || empty( $user->ID ) ) {
			return new \WP_Error( 'invalid_user', __( 'Invalid user', 'skydropx' ) );
		}

		// Generate API keys.
		$consumer_key    = 'ck_' . wc_rand_hash();
		$consumer_secret = 'cs_' . wc_rand_hash();
		$hashed_key      = wc_api_hash( $consumer_key );

		$data = array(
			'user_id'         => $user->ID,
			'description'     => 'Skydropx',
			'permissions'     => 'read_write',
			'consumer_key'    => $hashed_key,
			'consumer_secret' => $consumer_secret,
			'truncated_key'   => substr( $consumer_key, -7 ),
		);

		$result = $wpdb->insert( $wpdb->prefix . 'woocommerce_api_keys', $data, array( '%d', '%s', '%s', '%s', '%s', '%s' ) );
		wp_cache_delete( self::HAS_KEYS_CACHE_KEY, self::CACHE_GROUP );
		if ( false === $result ) {
			return new \WP_Error( 'db_insert_error', __( 'Could not create the API key.', 'skydropx' ) );
		}

		return array( $consumer_key, $consumer_secret );
	}

	/**
	 * LIKE pattern matching the description of the API keys created for this plugin.
	 *
	 * @since 2.1.5
	 * @return string Escaped pattern: descriptions starting with Skydropx.
	 */
	private function plugin_key_description_pattern() {
		global $wpdb;

		return $wpdb->esc_like( 'Skydropx' ) . '%';
	}

	/**
	 * Log query execution results for diagnostics.
	 *
	 * @since 1.0.0
	 * @param mixed $result Query execution result.
	 * @return void
	 */
	private function log_query_results( $result ) {
		global $wpdb;
		if ( false === $result ) {
			// Translators: %s is the last database error message.
			Helper::log_error( sprintf( __( 'Error executing query: %s', 'skydropx' ), esc_html( $wpdb->last_error ) ) );
		} else {
			// Translators: %d is the number of affected rows after a database query.
			Helper::log_info( sprintf( __( 'Query executed successfully, rows affected: %d', 'skydropx' ), (int) $result ) );
		}
	}
}
