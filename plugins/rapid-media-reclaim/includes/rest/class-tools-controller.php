<?php
/**
 * Authorized next-release tool routes.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Rest;

use SafeMediaCleaner\Discovery_Jobs;
use SafeMediaCleaner\Plugin;
use SafeMediaCleaner\Recovery_Export;
use SafeMediaCleaner\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Tool actions share their services with WP-CLI and never trust client cursors. */
final class Tools_Controller {
	/** Register authenticated routes. */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** Register a small explicit action surface. */
	public static function routes(): void {
		foreach ( array( 'report', 'report-history', 'status', 'export', 'export-step', 'export-confirm', 'discover', 'discover-step', 'discover-results', 'discover-cancel', 'discover-jobs', 'file-review', 'probe', 'merge-preview', 'merge-start', 'merge-step', 'merge-rollback', 'merge-cache-start', 'merge-cache-step', 'merge-retire-prepare', 'merge-retire-backup', 'merge-retire', 'visual' ) as $action ) {
			register_rest_route(
				Controller::NS,
				'/tools/' . $action,
				array(
					'methods'             => in_array( $action, array( 'status', 'report', 'report-history', 'discover-results', 'discover-jobs' ), true ) ? 'GET' : 'POST',
					'permission_callback' => static function () {
						return current_user_can( Plugin::capability() ); },
					'callback'            => static function ( \WP_REST_Request $request ) use ( $action ) {
						try {
							$token = $request['token'] ?? '';
							if ( ! is_string( $token ) ) {
								throw new \RuntimeException( 'inventory_token_invalid' ); }
							switch ( $action ) {
								case 'merge-preview':
									return \SafeMediaCleaner\Merge::preview( absint( $request['canonical'] ), is_array( $request['retired'] ) ? $request['retired'] : array() );
								case 'merge-start':
									return \SafeMediaCleaner\Merge::start( absint( $request['canonical'] ), is_array( $request['retired'] ) ? $request['retired'] : array(), (string) $request['digest'] );
								case 'merge-retire-prepare':
									return \SafeMediaCleaner\Merge_Retirement::run( $token, 'prepare' );
								case 'merge-retire-backup':
									return \SafeMediaCleaner\Merge_Retirement::run( $token, 'backup' );
								case 'merge-retire':
									return \SafeMediaCleaner\Merge_Retirement::run( $token, 'move', true === $request['confirmed'] );
								case 'merge-cache-start':
									return \SafeMediaCleaner\Merge::cache_start( $token );
								case 'merge-cache-step':
									return \SafeMediaCleaner\Merge::cache_step( $token );
								case 'merge-step':
									return \SafeMediaCleaner\Merge::step( $token );
								case 'merge-rollback':
									return \SafeMediaCleaner\Merge::step( $token, true );
								case 'visual':
									$ids = is_array( $request['ids'] ) ? array_values( array_unique( array_map( 'absint', $request['ids'] ) ) ) : array();
									if ( ! $ids || count( $ids ) > 10 ) {
										throw new \RuntimeException( __( 'Select up to ten images for visual review.', 'rapid-media-reclaim' ) ); }
									$out = array();
									foreach ( $ids as $id ) {
										if ( 'attachment' !== get_post_type( $id ) ) {
											throw new \RuntimeException( __( 'Visual review requires attachment IDs.', 'rapid-media-reclaim' ) ); }
										$out[] = array(
											'id'        => $id,
											'signature' => \SafeMediaCleaner\Duplicate_Scanner::visual_signature( wp_get_upload_dir()['basedir'], (string) get_post_meta( $id, '_wp_attached_file', true ) ),
										);
									}
									return array(
										'rows'        => $out,
										'review_only' => true,
									);
								case 'report':
									return \SafeMediaCleaner\Savings_Report::status();
								case 'report-history':
									return \SafeMediaCleaner\Savings_Report::history( absint( $request['after'] ?? 0 ), absint( $request['limit'] ?? 50 ) );
								case 'status':
									return array(
										'storage'       => Storage::status(),
										'observation'   => \SafeMediaCleaner\Server_Watch::status(),
										'manual_purge_warning' => \SafeMediaCleaner\Quarantine::observation_warning(),
										'configuration' => \SafeMediaCleaner\Server_Watch::configuration(),
										'ledger'        => \SafeMediaCleaner\Savings_Report::status(),
										'operations_csv_url' => \SafeMediaCleaner\Csv_Export::url( 'operations' ),
										'csv_url'       => \SafeMediaCleaner\Csv_Export::url(),
										'merge_jobs'    => \SafeMediaCleaner\Merge::recent(),
									);
								case 'probe':
									return \SafeMediaCleaner\Server_Watch::probe();
								case 'export':
									return Recovery_Export::start( is_array( $request['ids'] ) ? $request['ids'] : array() );
								case 'export-step':
									return Recovery_Export::step( $token );
								case 'export-confirm':
									if ( true !== $request['saved_backup'] ) {
										return new \WP_Error( 'safe_media_cleaner_attestation', __( 'Confirm that you saved the recovery backup.', 'rapid-media-reclaim' ), array( 'status' => 400 ) );
									}
									return Recovery_Export::confirm( $token );
								case 'file-review':
									$id = $request['row_id'];
									if ( ! is_int( $id ) && ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]{0,18}$/D', $id ) || (string) (int) $id !== $id ) ) {
										throw new \RuntimeException( 'file_review_selection_invalid' ); }
									return \SafeMediaCleaner\File_Review::check( $token, (int) $id );

								case 'discover':
									return Discovery_Jobs::start( (string) $request['kind'] );
								case 'discover-step':
									return Discovery_Jobs::step( $token );
								case 'discover-cancel':
									return Discovery_Jobs::cancel( $token );
								case 'discover-jobs':
									return Discovery_Jobs::recent();
								case 'discover-results':
									return Discovery_Jobs::results( $token, absint( $request['after'] ?? 0 ), array_intersect_key( $request->get_params(), array_flip( array( 'status', 'extension', 'min_bytes', 'view' ) ) ) );
							}
						} catch ( \RuntimeException $error ) {
							return new \WP_Error( 'safe_media_cleaner_tool', $error->getMessage(), array( 'status' => 409 ) );
						}
					},
				)
			);
		}
	}
}
