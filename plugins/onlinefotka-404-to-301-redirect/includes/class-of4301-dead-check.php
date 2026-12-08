<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Dead_Check {

	const CRON_HOOK = 'of4301_dead_check';

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), 'weekly', self::CRON_HOOK );
		}
	}

	public static function unschedule(): void {
		$ts = wp_next_scheduled( self::CRON_HOOK );
		if ( $ts ) {
			wp_unschedule_event( $ts, self::CRON_HOOK );
		}
	}

	/**
	 * Check all enabled redirect destinations and store results in DB.
	 * Returns array of [ id => ['status'=>'ok'|'dead'|'error', 'code'=>int] ].
	 */
	public static function run_check(): array {
		global $wpdb;

		$rules = $wpdb->get_results(
			"SELECT id, destination FROM {$wpdb->prefix}of4301_redirects WHERE enabled = 1",
			ARRAY_A
		);

		if ( ! $rules ) {
			return [];
		}

		$id_url_map = [];
		foreach ( $rules as $r ) {
			if ( $r['destination'] ) {
				$id_url_map[ (int) $r['id'] ] = $r['destination'];
			}
		}

		$results = self::head_check_parallel( $id_url_map );

		$now = current_time( 'mysql' );
		foreach ( $results as $id => $data ) {
			$wpdb->update(
				$wpdb->prefix . 'of4301_redirects',
				[
					'dest_status'     => $data['status'],
					'dest_http_code'  => $data['code'],
					'dest_checked_at' => $now,
				],
				[ 'id' => $id ],
				[ '%s', '%d', '%s' ],
				[ '%d' ]
			);
		}

		return $results;
	}

	private static function head_check_parallel( array $id_url_map ): array {
		if ( empty( $id_url_map ) ) {
			return [];
		}

		if ( ! function_exists( 'curl_multi_init' ) ) {
			return self::head_check_sequential( $id_url_map );
		}

		$results    = [];
		$batch_size = 10;
		$ids        = array_keys( $id_url_map );
		$chunks     = array_chunk( $ids, $batch_size );

		foreach ( $chunks as $chunk_ids ) {
			$mh      = curl_multi_init();
			$handles = [];

			foreach ( $chunk_ids as $id ) {
				$ch = curl_init();
				curl_setopt_array( $ch, [
					CURLOPT_URL            => $id_url_map[ $id ],
					CURLOPT_NOBODY         => true,
					CURLOPT_FOLLOWLOCATION => true,
					CURLOPT_MAXREDIRS      => 5,
					CURLOPT_TIMEOUT        => 5,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_USERAGENT      => 'OF4301-DestCheck/1.0 (WordPress redirect health check)',
					CURLOPT_HTTPHEADER     => [ 'X-OF4301-Skip: 1' ],
				] );
				curl_multi_add_handle( $mh, $ch );
				$handles[ $id ] = $ch;
			}

			$running = null;
			do {
				curl_multi_exec( $mh, $running );
				curl_multi_select( $mh, 0.1 );
			} while ( $running > 0 );

			foreach ( $handles as $id => $ch ) {
				$code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
				$err  = curl_error( $ch );

				if ( $err || $code === 0 ) {
					$results[ $id ] = [ 'status' => 'error', 'code' => 0 ];
				} elseif ( $code >= 200 && $code < 400 ) {
					$results[ $id ] = [ 'status' => 'ok', 'code' => $code ];
				} else {
					$results[ $id ] = [ 'status' => 'dead', 'code' => $code ];
				}

				curl_multi_remove_handle( $mh, $ch );
				curl_close( $ch );
			}

			curl_multi_close( $mh );
		}

		return $results;
	}

	private static function head_check_sequential( array $id_url_map ): array {
		$results = [];
		foreach ( $id_url_map as $id => $url ) {
			$response = wp_remote_head( $url, [
				'timeout'     => 5,
				'redirection' => 5,
				'headers'     => [ 'X-OF4301-Skip' => '1' ],
				'sslverify'   => false,
			] );

			if ( is_wp_error( $response ) ) {
				$results[ $id ] = [ 'status' => 'error', 'code' => 0 ];
				continue;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code >= 200 && $code < 400 ) {
				$results[ $id ] = [ 'status' => 'ok', 'code' => $code ];
			} else {
				$results[ $id ] = [ 'status' => 'dead', 'code' => $code ];
			}
		}
		return $results;
	}
}
