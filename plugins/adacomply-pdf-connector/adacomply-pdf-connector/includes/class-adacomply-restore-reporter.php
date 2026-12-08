<?php
/**
 * Tells ADAComply that an original PDF was restored.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * POST {API_BASE}/api/v1/wordpress/restored, signed like a delivery:
 * X-ADAComply-Signature: sha256=<HMAC-SHA256(secret, body)>.
 * Without it the dashboard keeps counting the fixed PDF as live, and a resync
 * could put the fixed copy back over the original.
 *
 * The Restore click never waits for ADAComply: report() only keeps the
 * report and asks WP-Cron to send it at once, in the background. A report
 * that fails is kept and sent again every 5 minutes, for up to a day, and
 * again after the next Connect.
 */
final class ADAComply_Restore_Reporter {

	const PENDING_OPTION = 'adacomply_pending_restore_reports';
	const CRON_HOOK      = 'adacomply_send_restore_reports';
	const RETRY_SECONDS  = 300;
	const MAX_TRIES      = 288;

	/**
	 * Keep one restore report and have WP-Cron send it at once, in the
	 * background, so the Restore click does not wait for ADAComply.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function report( $attachment_id ) {
		$pending                         = self::pending();
		$pending[ (int) $attachment_id ] = 0;
		update_option( self::PENDING_OPTION, $pending, false );
		// A retry may already wait 5 minutes; this report goes now.
		wp_clear_scheduled_hook( self::CRON_HOOK );
		self::schedule( 0 );
		if ( function_exists( 'spawn_cron' ) && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
			spawn_cron();
		}
	}

	/**
	 * WP-Cron: send every kept report again.
	 */
	public static function send_pending() {
		$results = array();
		foreach ( self::pending() as $attachment_id => $tries ) {
			$results[ $attachment_id ] = self::send( $attachment_id ) ? true : $tries + 1;
		}
		// Read the list again: a Restore click may have added a report while
		// this run was sending. Change only the reports this run tried.
		$pending = self::pending();
		foreach ( $results as $attachment_id => $result ) {
			if ( true === $result ) {
				unset( $pending[ $attachment_id ] );
			} elseif ( $result >= self::MAX_TRIES ) {
				ADAComply_Logger::error( sprintf( 'Restore of attachment %d never reported; gave up', $attachment_id ) );
				unset( $pending[ $attachment_id ] );
			} elseif ( isset( $pending[ $attachment_id ] ) ) {
				$pending[ $attachment_id ] = $result;
			}
		}
		update_option( self::PENDING_OPTION, $pending, false );
		if ( ! empty( $pending ) ) {
			self::schedule();
		}
	}

	/**
	 * Plan the next try, once.
	 *
	 * @param int $delay Seconds from now. 0 after a new Connect.
	 */
	public static function schedule( $delay = self::RETRY_SECONDS ) {
		if ( ! empty( self::pending() ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + (int) $delay, self::CRON_HOOK );
		}
	}

	/**
	 * Kept reports: attachment ID => failed tries.
	 *
	 * @return array
	 */
	private static function pending() {
		$pending = get_option( self::PENDING_OPTION, array() );
		return is_array( $pending ) ? $pending : array();
	}

	/**
	 * One signed POST.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	private static function send( $attachment_id ) {
		$file_id = (int) get_post_meta( $attachment_id, ADAComply_File_Placer::META_FILE_ID, true );
		$secret  = ADAComply_Settings::secret();
		if ( $file_id <= 0 || '' === $secret ) {
			ADAComply_Logger::warning( sprintf( 'Restore of attachment %d not reported: no file ID or not connected', $attachment_id ) );
			return false;
		}
		$body     = wp_json_encode(
			array(
				'client_id'   => ADAComply_Settings::client_id(),
				'file_id'     => $file_id,
				'restored_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			)
		);
		$response = wp_remote_post(
			ADAComply_Settings::api_base() . '/api/v1/wordpress/restored',
			array(
				'timeout' => 5,
				'headers' => array(
					'Content-Type'          => 'application/json',
					'Accept'                => 'application/json',
					'X-ADAComply-Signature' => 'sha256=' . hash_hmac( 'sha256', $body, $secret ),
				),
				'body'    => $body,
			)
		);
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$why = is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . $code;
			ADAComply_Logger::error( sprintf( 'Restore of attachment %d not reported: %s', $attachment_id, $why ) );
			return false;
		}
		ADAComply_Logger::info( sprintf( 'Reported restore of attachment %d (file_id=%d)', $attachment_id, $file_id ) );
		return true;
	}
}
