<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_Logger {

	private $api;

	public function __construct( $api ) {
		$this->api = $api;
		add_action( 'wp_insert_comment', array( $this, 'log_comment' ), 10, 2 );
		add_action( 'wp_login', array( $this, 'log_login' ), 10, 2 );
		add_action( 'user_register', array( $this, 'log_registration' ) );
	}

	private function is_enabled() {
		return (bool) get_option( 'edznet_geo_log_enabled', 1 );
	}

	private function get_visitor_ip() {
		// Forwarding headers are only trusted from Cloudflare, a local proxy or a listed trusted proxy.
		return edznet_geo_visitor_ip();
	}

	private function lookup_and_log( $user_id, $action ) {
		EDZNET_Geo_Debug::log( "lookup_and_log() fired: action={$action} user_id={$user_id}" );

		if ( ! $this->is_enabled() ) {
			EDZNET_Geo_Debug::log( 'lookup_and_log() aborted: logging disabled in settings' );
			return;
		}

		$ip = $this->get_visitor_ip();
		EDZNET_Geo_Debug::log( "lookup_and_log() resolved visitor IP: {$ip}" );

		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'edznet_geo_log' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is derived from $wpdb->prefix, not user input.
		$last = $wpdb->get_var( $wpdb->prepare(
			"SELECT ip FROM $table WHERE user_id = %d AND action = %s ORDER BY created_at DESC LIMIT 1",
			$user_id,
			$action
		) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $last === $ip ) {
			EDZNET_Geo_Debug::log( "lookup_and_log() skipped: duplicate of last {$action} IP ({$ip})" );
			return;
		}

		$data = $this->api->lookup( $ip );

		if ( is_wp_error( $data ) || ! is_array( $data ) ) {
			$reason = is_wp_error( $data ) ? $data->get_error_message() : 'invalid response';
			EDZNET_Geo_Debug::log( "lookup_and_log() aborted: API lookup failed for {$ip} - {$reason}" );
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'EDZNET Geo: lookup_and_log(' . $action . ') skipped for IP ' . $ip . ' - ' . $reason ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table is derived from $wpdb->prefix, not user input.
		$inserted = $wpdb->insert(
			$table,
			array(
				'ip'           => $ip,
				'country'      => $data['country'] ?? $data['country_name'] ?? '',
				'country_code' => $data['country_code'] ?? $data['country'] ?? '',
				'city'         => $data['city'] ?? '',
				'region'       => $data['region'] ?? $data['state'] ?? '',
				'isp'          => $data['isp'] ?? $data['org'] ?? '',
				'lat'          => isset( $data['lat'] ) ? (float) $data['lat'] : null,
				'lon'          => isset( $data['lon'] ) ? (float) $data['lon'] : null,
				'flag_url'     => $data['flag_url'] ?? $data['flag'] ?? '',
				'continent'    => $data['continent'] ?? '',
				'user_id'      => $user_id ? (int) $user_id : null,
				'action'       => $action,
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%s', '%s', '%d', '%s', '%s' )
		);

		EDZNET_Geo_Debug::log(
			$inserted
				? "lookup_and_log() inserted row for {$ip} (action={$action})"
				: "lookup_and_log() INSERT FAILED for {$ip} - {$wpdb->last_error}"
		);

		if ( $wpdb->last_error && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'EDZNET Geo: insert failed for IP ' . $ip . ' - ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	public function log_comment( $comment_id, $comment ) {
		EDZNET_Geo_Debug::log( "log_comment() fired: comment_id={$comment_id}" );

		if ( empty( $comment->comment_author_IP ) ) {
			EDZNET_Geo_Debug::log( 'log_comment() aborted: no comment_author_IP on comment object' );
			return;
		}

		if ( ! $this->is_enabled() ) {
			EDZNET_Geo_Debug::log( 'log_comment() aborted: logging disabled in settings' );
			return;
		}

		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'edznet_geo_log' );

		$ip = $comment->comment_author_IP;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is derived from $wpdb->prefix, not user input.
		$last = $wpdb->get_var( $wpdb->prepare(
			"SELECT ip FROM $table WHERE ip = %s AND action = 'comment' ORDER BY created_at DESC LIMIT 1",
			$ip
		) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $last === $ip ) {
			EDZNET_Geo_Debug::log( "log_comment() skipped: duplicate of last comment IP ({$ip})" );
			return;
		}

		$data = $this->api->lookup( $ip );

		if ( is_wp_error( $data ) || ! is_array( $data ) ) {
			$reason = is_wp_error( $data ) ? $data->get_error_message() : 'invalid response';
			EDZNET_Geo_Debug::log( "log_comment() aborted: API lookup failed for {$ip} - {$reason}" );
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'EDZNET Geo: log_comment skipped for IP ' . $ip . ' - ' . $reason ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table is derived from $wpdb->prefix, not user input.
		$inserted = $wpdb->insert(
			$table,
			array(
				'ip'           => $ip,
				'country'      => $data['country'] ?? $data['country_name'] ?? '',
				'country_code' => $data['country_code'] ?? $data['country'] ?? '',
				'city'         => $data['city'] ?? '',
				'region'       => $data['region'] ?? $data['state'] ?? '',
				'isp'          => $data['isp'] ?? $data['org'] ?? '',
				'lat'          => isset( $data['lat'] ) ? (float) $data['lat'] : null,
				'lon'          => isset( $data['lon'] ) ? (float) $data['lon'] : null,
				'flag_url'     => $data['flag_url'] ?? $data['flag'] ?? '',
				'continent'    => $data['continent'] ?? '',
				'user_id'      => $comment->user_id ? (int) $comment->user_id : null,
				'action'       => 'comment',
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%s', '%s', '%d', '%s', '%s' )
		);

		EDZNET_Geo_Debug::log(
			$inserted
				? "log_comment() inserted row for {$ip}"
				: "log_comment() INSERT FAILED for {$ip} - {$wpdb->last_error}"
		);

		if ( $wpdb->last_error && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'EDZNET Geo: insert failed for IP ' . $ip . ' - ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	public function log_login( $user_login, $user ) {
		$this->lookup_and_log( $user->ID, 'login' );
	}

	public function log_registration( $user_id ) {
		$this->lookup_and_log( $user_id, 'register' );
	}
}
