<?php
/**
 * Downloads widget snapshots from the Featherstar CDN and keeps them in this site's database,
 * so pages render from local data: no request to Featherstar per page view.
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Snapshot {

	const KNOWN_IDS = 'featherstar_known_ids';
	const PREFIX    = 'featherstar_snap_';
	/** Why the last download of a widget failed, by widget ID, so the settings page and the abilities can say it. */
	const ERRORS    = 'featherstar_fetch_errors';
	const MAX_AGE   = DAY_IN_SECONDS;
	/** A copy that could not be refreshed for this long is deleted instead of shown: review data is not kept for ever. */
	const MAX_STALE = 14 * DAY_IN_SECONDS;

	public static function valid_id( $id ) {
		return is_string( $id ) && 1 === preg_match( '/^[A-Za-z0-9_-]{4,64}$/', $id );
	}

	/**
	 * Returns the cached snapshot array for a widget id, fetching it if missing or stale.
	 *
	 * @return array|null
	 */
	public static function get( $id ) {
		if ( ! self::valid_id( $id ) ) {
			return null;
		}
		self::remember( $id );
		$cached = get_option( self::PREFIX . $id );
		$fresh  = is_array( $cached ) && isset( $cached['fetched_at'] ) && ( time() - (int) $cached['fetched_at'] ) < self::MAX_AGE;
		if ( $fresh ) {
			return $cached['data'];
		}
		// Missing or stale: fetch now (short timeout), but never more than once per 10 minutes per id.
		if ( ! get_transient( 'featherstar_lock_' . $id ) ) {
			set_transient( 'featherstar_lock_' . $id, 1, 10 * MINUTE_IN_SECONDS );
			$fetched = self::fetch( $id );
			if ( $fetched ) {
				return $fetched;
			}
		}
		// Fall back to the last good copy (the widget keeps working if the CDN is unreachable), but not for ever.
		return self::usable_copy( $id );
	}

	/**
	 * The stored copy if it is still young enough to show. An older one is deleted.
	 *
	 * @return array|null
	 */
	private static function usable_copy( $id ) {
		$cached = get_option( self::PREFIX . $id );
		if ( ! is_array( $cached ) || ! isset( $cached['data'], $cached['fetched_at'] ) ) {
			return null;
		}
		if ( ( time() - (int) $cached['fetched_at'] ) >= self::MAX_STALE ) {
			delete_option( self::PREFIX . $id );
			return null;
		}
		return $cached['data'];
	}

	/**
	 * Downloads and stores one snapshot. Returns the snapshot array or null.
	 *
	 * @param string $id    Widget public id.
	 * @param bool   $fresh Right after a change (a save, Refresh now, a widget sent from Featherstar): ask past the
	 *                      CDN's copy, which can be up to a minute old, so the new version is the one downloaded.
	 */
	public static function fetch( $id, $fresh = false ) {
		if ( ! self::valid_id( $id ) ) {
			return null;
		}
		$url      = trailingslashit( FEATHERSTAR_CDN ) . 'w/' . rawurlencode( $id ) . '.json';
		if ( $fresh ) {
			$url = add_query_arg( 't', (string) time(), $url );
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 4,
				'user-agent' => 'Featherstar-WP/' . FEATHERSTAR_VERSION . '; ' . home_url(),
			)
		);
		if ( is_wp_error( $response ) ) {
			// http_request_not_executed: WP_HTTP_BLOCK_EXTERNAL is on and the CDN is not in WP_ACCESSIBLE_HOSTS.
			$blocked = 'http_request_not_executed' === $response->get_error_code();
			return self::fail( $id, $blocked ? 'blocked' : 'network', $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			// No widget with this ID, or it was deleted at Featherstar: stop showing and storing its reviews.
			delete_option( self::PREFIX . $id );
			return self::fail( $id, 'not_found' );
		}
		if ( 200 !== $code ) {
			return self::fail( $id, 'http', (string) $code );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! self::looks_valid( $data ) ) {
			return self::fail( $id, 'invalid' );
		}
		update_option(
			self::PREFIX . $id,
			array( 'data' => $data, 'fetched_at' => time() ),
			false
		);
		self::clear_error( $id );
		return $data;
	}

	public static function looks_valid( $d ) {
		return is_array( $d )
			&& isset( $d['v'], $d['status'], $d['source'], $d['reviews'] )
			&& 1 === (int) $d['v']
			&& is_array( $d['source'] )
			&& is_array( $d['reviews'] );
	}

	/**
	 * Notes why a download failed. Returns null, the result of the failed fetch().
	 *
	 * @param string $code   not_found, blocked, network, http or invalid.
	 * @param string $detail The error from WordPress or the HTTP status, if any.
	 */
	private static function fail( $id, $code, $detail = '' ) {
		$all = get_option( self::ERRORS, array() );
		$all = is_array( $all ) ? $all : array();
		unset( $all[ $id ] ); // Added again at the end: the 20 most recent are kept.
		$all[ $id ] = array(
			'code'   => $code,
			'detail' => substr( (string) $detail, 0, 200 ),
			'at'     => time(),
		);
		update_option( self::ERRORS, array_slice( $all, -20, null, true ), false );
		return null;
	}

	private static function clear_error( $id ) {
		$all = get_option( self::ERRORS, array() );
		if ( ! is_array( $all ) || ! isset( $all[ $id ] ) ) {
			return;
		}
		unset( $all[ $id ] );
		if ( $all ) {
			update_option( self::ERRORS, $all, false );
		} else {
			delete_option( self::ERRORS );
		}
	}

	/**
	 * Why the last download of this widget failed, or null if it did not.
	 *
	 * @return array|null With code, detail and at (a timestamp).
	 */
	public static function last_error( $id ) {
		$all = get_option( self::ERRORS, array() );
		return is_array( $all ) && isset( $all[ $id ]['code'] ) ? $all[ $id ] : null;
	}

	/** The last failure of this widget's download in words a site owner can act on. */
	public static function error_message( $id ) {
		$error  = self::last_error( $id );
		$code   = $error ? (string) $error['code'] : '';
		$detail = $error && isset( $error['detail'] ) ? (string) $error['detail'] : '';
		switch ( $code ) {
			case 'not_found':
				return __( 'Featherstar has no widget with this ID. Check it for typos, or copy it again from your widget at featherstar.app.', 'featherstar-widget-for-google-reviews' );
			case 'blocked':
				$host = wp_parse_url( FEATHERSTAR_CDN, PHP_URL_HOST );
				return sprintf(
					/* translators: %s: a host name, cdn.featherstar.app */
					__( 'This site does not allow requests to other servers (WP_HTTP_BLOCK_EXTERNAL in wp-config.php). Add %s to WP_ACCESSIBLE_HOSTS there.', 'featherstar-widget-for-google-reviews' ),
					$host ? $host : 'cdn.featherstar.app'
				);
			case 'network':
				return sprintf(
					/* translators: %s: the error from this site's server, for example "cURL error 28: Operation timed out" */
					__( 'This site could not reach Featherstar (%s). Try again in a few minutes. If it keeps failing, ask your host whether the server may make outgoing requests.', 'featherstar-widget-for-google-reviews' ),
					$detail
				);
			case 'http':
				return sprintf(
					/* translators: %s: an HTTP status code, for example 503 */
					__( 'Featherstar answered with an error (HTTP %s). Try again in a few minutes.', 'featherstar-widget-for-google-reviews' ),
					$detail
				);
			case 'invalid':
				return __( 'What came back was not a Featherstar widget. Try again in a few minutes.', 'featherstar-widget-for-google-reviews' );
			default:
				return __( 'Check the widget ID, or try again in a few minutes.', 'featherstar-widget-for-google-reviews' );
		}
	}

	public static function status( $id ) {
		$cached = get_option( self::PREFIX . $id );
		return is_array( $cached ) ? $cached : null;
	}

	/** Tracks ids used on this site so the daily cron can refresh them. */
	private static function remember( $id ) {
		$ids = get_option( self::KNOWN_IDS, array() );
		if ( ! is_array( $ids ) ) {
			$ids = array();
		}
		if ( ! in_array( $id, $ids, true ) ) {
			$ids[] = $id;
			update_option( self::KNOWN_IDS, array_slice( $ids, -50 ), false );
		}
	}

	/** Daily cron. */
	public static function refresh_all() {
		$ids = get_option( self::KNOWN_IDS, array() );
		foreach ( (array) $ids as $id ) {
			if ( ! self::fetch( $id ) ) {
				self::usable_copy( $id ); // Deletes a copy that has become too old.
			}
		}
	}

	/** Used by uninstall.php. */
	public static function delete_all() {
		foreach ( (array) get_option( self::KNOWN_IDS, array() ) as $id ) {
			delete_option( self::PREFIX . $id );
			delete_transient( 'featherstar_lock_' . $id );
		}
		delete_option( self::KNOWN_IDS );
		delete_option( self::ERRORS );
	}
}
