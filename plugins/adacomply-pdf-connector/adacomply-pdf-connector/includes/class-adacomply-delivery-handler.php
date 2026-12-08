<?php
/**
 * Decides what to do with one signed delivery.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checks the payload fields, then hands off to the file placer.
 */
final class ADAComply_Delivery_Handler {

	/**
	 * Handle a decoded, already-verified delivery.
	 *
	 * @param array $p Payload.
	 * @return array Delivery result.
	 */
	public static function handle( array $p ) {
		$file_id = isset( $p['file_id'] ) ? (int) $p['file_id'] : 0;
		$problem = self::check_envelope( $p, $file_id );
		if ( null !== $problem ) {
			return ADAComply_Delivery_Result::failure( $file_id, $problem );
		}
		$original = ( isset( $p['original_url'] ) && is_string( $p['original_url'] ) ) ? trim( $p['original_url'] ) : '';

		// A not-remediated file is handed over as-is: never present it as fixed, change nothing.
		if ( true !== ( isset( $p['remediated'] ) ? $p['remediated'] : null ) ) {
			return ADAComply_Delivery_Result::success( $file_id, '' === $original ? null : $original );
		}
		if ( isset( $p['file_format'] ) && 'pdf' !== $p['file_format'] ) {
			return ADAComply_Delivery_Result::failure( $file_id, 'unsupported_file_format' );
		}
		if ( '' === $original ) {
			return ADAComply_Delivery_Result::failure( $file_id, 'original_url_missing' );
		}
		$file_url = ( isset( $p['file_url'] ) && is_string( $p['file_url'] ) ) ? trim( $p['file_url'] ) : '';
		if ( '' === $file_url ) {
			return ADAComply_Delivery_Result::failure( $file_id, 'file_url_missing' );
		}
		$attachment_id = ADAComply_Link_Resolver::attachment_for( $original );
		if ( is_wp_error( $attachment_id ) ) {
			return ADAComply_Delivery_Result::failure( $file_id, $attachment_id->get_error_code() );
		}
		return ADAComply_File_Placer::place( $attachment_id, $file_url, $file_id );
	}

	/**
	 * Check version, event, IDs.
	 *
	 * @param array $p       Payload.
	 * @param int   $file_id File ID.
	 * @return string|null Failure reason, or null when fine.
	 */
	private static function check_envelope( array $p, $file_id ) {
		$version = isset( $p['contract_version'] ) ? (string) $p['contract_version'] : '';
		if ( '1' !== strtok( $version, '.' ) ) {
			return 'unsupported_contract_version';
		}
		if ( ! isset( $p['event'] ) || 'document.ready_for_handoff' !== $p['event'] ) {
			return 'unsupported_event';
		}
		if ( $file_id <= 0 ) {
			return 'file_id_missing';
		}
		if ( ! isset( $p['client_id'] ) || (int) $p['client_id'] !== ADAComply_Settings::client_id() ) {
			return 'client_id_mismatch';
		}
		return null;
	}
}
