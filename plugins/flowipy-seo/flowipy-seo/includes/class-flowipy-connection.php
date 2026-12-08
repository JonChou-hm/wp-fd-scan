<?php
/**
 * Stores and manages the connection between this site and Flowipy.
 *
 * @package flowipy-seo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and manages the connection between this site and Flowipy.
 */
class Flowipy_Connection {

	const OPTION = 'flowipy_seo_connection';

	/**
	 * Current connection data.
	 *
	 * @return array
	 */
	public static function get() {
		$defaults = array(
			'site_token'           => '',
			'pairing_code'         => '',
			'status'               => 'disconnected',
			'connected_at'         => '',
			'account_name'         => '',
			'last_sync'            => '',
			'pending_site_token'   => '',
			'pending_pairing_code' => '',
			'log'                  => array(),
		);

		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return array_merge( $defaults, $stored );
	}

	/**
	 * Persist a partial update.
	 *
	 * @param array $data Values to merge in.
	 * @return array
	 */
	public static function update( array $data ) {
		$merged = array_merge( self::get(), $data );
		update_option( self::OPTION, $merged, false );
		return $merged;
	}

	/**
	 * Whether the site is paired with a Flowipy account.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$connection = self::get();
		return 'connected' === $connection['status'] && '' !== $connection['site_token'];
	}



	/**
	 * Whether a new pairing is waiting for approval in Flowipy.
	 *
	 * @return bool
	 */
	public static function has_pending_pairing() {
		$connection = self::get();
		if ( '' !== $connection['pending_pairing_code'] ) {
			return true;
		}
		return 'pending' === $connection['status'] && '' !== $connection['pairing_code'];
	}

	/**
	 * Create a new site token and start a pairing with Flowipy.
	 *
	 * When the site is already connected the existing credentials are kept
	 * until the new pairing is approved, so pressing Connect again can never
	 * break a working connection.
	 *
	 * @return array|WP_Error Pairing data with connect_url on success.
	 */
	public static function start_pairing() {
		$token   = wp_generate_password( 64, false, false );
		$current = self::get();

		$response = wp_remote_post(
			FLOWIPY_SEO_API_BASE . '/api/public/wp/pair',
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'site_url'   => home_url(),
						'site_name'  => get_bloginfo( 'name' ),
						'site_token' => $token,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $body['pairing_code'] ) || empty( $body['connect_url'] ) ) {
			$message = isset( $body['error'] ) ? $body['error'] : __( 'Flowipy could not start the connection.', 'flowipy-seo' );
			return new WP_Error( 'flowipy_pair_failed', $message );
		}

		if ( self::is_connected() ) {
			// Keep the working credentials; stage the new ones until approved.
			self::update(
				array(
					'pending_site_token'   => $token,
					'pending_pairing_code' => $body['pairing_code'],
				)
			);
		} else {
			self::update(
				array(
					'site_token'           => $token,
					'pairing_code'         => $body['pairing_code'],
					'status'               => 'pending',
					'pending_site_token'   => '',
					'pending_pairing_code' => '',
				)
			);
		}

		unset( $current );

		return array(
			'connect_url'  => $body['connect_url'],
			'pairing_code' => $body['pairing_code'],
		);
	}

	/**
	 * Ask Flowipy about a single pairing code.
	 *
	 * @param string $code  Pairing code.
	 * @param string $token Site token belonging to that code.
	 * @return array|WP_Error Decoded body on success.
	 */
	private static function remote_status( $code, $token ) {
		$response = wp_remote_get(
			add_query_arg( 'code', rawurlencode( $code ), FLOWIPY_SEO_API_BASE . '/api/public/wp/status' ),
			array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== wp_remote_retrieve_response_code( $response ) || empty( $body['status'] ) ) {
			$message = isset( $body['error'] ) ? $body['error'] : __( 'Flowipy could not confirm the connection.', 'flowipy-seo' );
			return new WP_Error( 'flowipy_status_failed', $message );
		}

		return $body;
	}

	/**
	 * Ask Flowipy whether the pairing has been approved.
	 *
	 * Checks a staged (pending) pairing first and promotes it once approved.
	 *
	 * @return array|WP_Error
	 */
	public static function refresh_status() {
		$connection = self::get();

		if ( '' !== $connection['pending_pairing_code'] && '' !== $connection['pending_site_token'] ) {
			$body = self::remote_status( $connection['pending_pairing_code'], $connection['pending_site_token'] );
			if ( ! is_wp_error( $body ) && 'connected' === $body['status'] ) {
				return self::update(
					array(
						'site_token'           => $connection['pending_site_token'],
						'pairing_code'         => $connection['pending_pairing_code'],
						'status'               => 'connected',
						'account_name'         => isset( $body['account_name'] ) ? $body['account_name'] : '',
						'connected_at'         => '' !== $connection['connected_at'] ? $connection['connected_at'] : current_time( 'mysql' ),
						'pending_site_token'   => '',
						'pending_pairing_code' => '',
					)
				);
			}
			if ( ! is_wp_error( $body ) && 'connected' !== $body['status'] && self::is_connected() ) {
				// Still waiting for approval, keep the working connection.
				return self::get();
			}
		}

		if ( '' === $connection['site_token'] || '' === $connection['pairing_code'] ) {
			return new WP_Error( 'flowipy_not_started', __( 'No connection has been started yet.', 'flowipy-seo' ) );
		}

		$body = self::remote_status( $connection['pairing_code'], $connection['site_token'] );
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$update = array( 'status' => $body['status'] );
		if ( 'connected' === $body['status'] ) {
			$update['account_name'] = isset( $body['account_name'] ) ? $body['account_name'] : '';
			if ( '' === $connection['connected_at'] ) {
				$update['connected_at'] = current_time( 'mysql' );
			}
		}

		return self::update( $update );
	}

	/**
	 * Poll Flowipy at most once per interval, used on admin page loads and cron.
	 *
	 * @param int $min_seconds Minimum seconds between polls.
	 * @return void
	 */
	public static function maybe_refresh_status( $min_seconds = 30 ) {
		$connection = self::get();
		if ( '' === $connection['pairing_code'] && '' === $connection['pending_pairing_code'] ) {
			return;
		}
		if ( self::is_connected() && '' === $connection['pending_pairing_code'] ) {
			return;
		}
		if ( get_transient( 'flowipy_seo_status_poll' ) ) {
			return;
		}
		set_transient( 'flowipy_seo_status_poll', 1, max( 5, (int) $min_seconds ) );
		self::refresh_status();
	}


	/**
	 * Break the connection on both sides.
	 *
	 * @return true|WP_Error
	 */
	public static function disconnect() {
		$connection = self::get();

		if ( '' !== $connection['site_token'] && '' !== $connection['pairing_code'] ) {
			wp_remote_post(
				FLOWIPY_SEO_API_BASE . '/api/public/wp/disconnect',
				array(
					'timeout' => 20,
					'headers' => array(
						'Content-Type'  => 'application/json',
						'Authorization' => 'Bearer ' . $connection['site_token'],
					),
					'body'    => wp_json_encode( array( 'pairing_code' => $connection['pairing_code'] ) ),
				)
			);
		}

		delete_option( self::OPTION );
		return true;
	}

	/**
	 * Verify an incoming request from Flowipy.
	 *
	 * Requests are only accepted once the pairing has been approved in Flowipy,
	 * so a token stored during a pending pairing cannot authenticate.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function verify_request( $request ) {
		$connection = self::get();

		$header = $request->get_header( 'authorization' );
		if ( ! $header || 0 !== stripos( $header, 'bearer ' ) ) {
			return false;
		}

		$token = trim( substr( $header, 7 ) );
		if ( '' === $token ) {
			return false;
		}

		$matches_active  = '' !== $connection['site_token'] && hash_equals( $connection['site_token'], $token );
		$matches_pending = '' !== $connection['pending_site_token'] && hash_equals( $connection['pending_site_token'], $token );

		if ( ! $matches_active && ! $matches_pending ) {
			return false;
		}

		if ( $matches_active && 'connected' === $connection['status'] ) {
			return true;
		}

		// Token is ours but the local status has not caught up with Flowipy yet.
		// Confirm once against Flowipy before accepting.
		self::maybe_refresh_status( 30 );
		$connection = self::get();

		return 'connected' === $connection['status']
			&& '' !== $connection['site_token']
			&& hash_equals( $connection['site_token'], $token );
	}


	/**
	 * Append an entry to the sync log (most recent 20 kept).
	 *
	 * @param string $message Log line.
	 * @return void
	 */
	public static function log( $message ) {
		$connection = self::get();
		$log        = is_array( $connection['log'] ) ? $connection['log'] : array();

		array_unshift(
			$log,
			array(
				'time'    => current_time( 'mysql' ),
				'message' => $message,
			)
		);

		self::update(
			array(
				'log'       => array_slice( $log, 0, 20 ),
				'last_sync' => current_time( 'mysql' ),
			)
		);
	}
}
