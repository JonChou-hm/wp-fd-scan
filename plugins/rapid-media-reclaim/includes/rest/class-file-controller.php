<?php
/**
 * Strict authenticated standalone backup/quarantine/recovery workflow routes.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Rest;

use SafeMediaCleaner\Plugin;
use SafeMediaCleaner\File_Jobs;
use SafeMediaCleaner\File_Recovery;
use SafeMediaCleaner\File_Quarantine;
use SafeMediaCleaner\File_Approval;
use SafeMediaCleaner\File_Archive;
use SafeMediaCleaner\File_Import;
use SafeMediaCleaner\File_Purge;
defined( 'ABSPATH' ) || exit;
/** Paths are server-owned; confirmation is required for trust/removal decisions. */
final class File_Controller {
	/**
	 * Attach only to REST initialization.
	 *
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) ); }
	/**
	 * Register a bounded administrative surface; core verifies cookie REST nonces.
	 *
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function routes(): void {
		foreach ( array( 'jobs', 'prepare', 'upload', 'step', 'trust', 'discard', 'backup-confirm', 'approval-start', 'approval-step', 'quarantine', 'restore', 'purge' ) as $action ) {
			register_rest_route(
				Controller::NS,
				'/tools/files/' . $action,
				array(
					'methods'             => 'jobs' === $action ? 'GET' : 'POST',
					'permission_callback' => static function () {
						return current_user_can( Plugin::capability() ) && current_user_can( 'upload_files' ); },
					'callback'            => static function ( \WP_REST_Request $request ) use ( $action ) {
						try {
							$p = $request->get_params();
							unset( $p['_locale'] );
							if ( 'jobs' === $action ) {
								if ( array_diff( array_keys( $p ), array( 'before' ) ) || ( isset( $p['before'] ) && ( ! is_scalar( $p['before'] ) || ! preg_match( '/^[1-9][0-9]{0,17}$/D', (string) $p['before'] ) ) ) ) {
									throw new \RuntimeException( 'file_request_invalid' );
								} return File_Jobs::recent( isset( $p['before'] ) ? (int) $p['before'] : PHP_INT_MAX ); }
							if ( 'upload' === $action ) {
								$f = $request->get_file_params();
								if ( $p || count( $f ) !== 1 || ! is_array( $f['archive'] ?? null ) || 0 !== strpos( strtolower( $request->get_header( 'content-type' ) ), 'multipart/form-data;' ) ) {
									throw new \RuntimeException( 'file_request_invalid' ); }
								return File_Import::upload( $f['archive'] );
							}
							$allowed = 'prepare' === $action ? array( 'audit', 'row' ) : array( 'token' );
							if ( 'trust' === $action ) {
								$allowed = array( 'token', 'trusted_backup', 'adopt_site' ); }
							if ( in_array( $action, array( 'backup-confirm', 'quarantine', 'purge' ), true ) ) {
								$allowed[] = 'confirmed'; }
							if ( array_diff( array_keys( $p ), $allowed ) || strlen( $request->get_body() ) > 4096 || $request->get_file_params() ) {
								throw new \RuntimeException( 'file_request_invalid' ); }
							if ( 'prepare' === $action ) {
								if ( ! is_string( $p['audit'] ?? null ) || ! is_int( $p['row'] ?? null ) || $p['row'] <= 0 ) {
									throw new \RuntimeException( 'file_request_invalid' ); }
								return File_Quarantine::prepare( $p['audit'], $p['row'] );
							}
							$token = $p['token'] ?? null;
							if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{48}$/D', $token ) ) {
								throw new \RuntimeException( 'file_request_invalid' ); }
							switch ( $action ) {
								case 'step':
									return ! empty( File_Recovery::owned( $token )['imported'] ) ? File_Import::step( $token ) : File_Jobs::present( File_Recovery::resume( $token ) );
								case 'discard':
									return File_Import::discard( $token );
								case 'trust':
									if ( true !== ( $p['trusted_backup'] ?? null ) || ( isset( $p['adopt_site'] ) && ! is_bool( $p['adopt_site'] ) ) ) {
										throw new \RuntimeException( 'file_request_invalid' ); }
									return File_Import::confirm( $token, ! empty( $p['adopt_site'] ) );
								case 'restore':
									return File_Jobs::present( File_Recovery::restore( $token ) );
								case 'approval-start':
									return File_Approval::start( $token );
								case 'approval-step':
									return File_Approval::step( $token );
								case 'backup-confirm':
									if ( true !== ( $p['confirmed'] ?? null ) ) {
										throw new \RuntimeException( 'file_request_invalid' ); }
									return File_Archive::confirm( $token );
								case 'purge':
									if ( true !== ( $p['confirmed'] ?? null ) ) {
										throw new \RuntimeException( 'file_request_invalid' ); }
									return File_Purge::run( $token );
								case 'quarantine':
									if ( true !== ( $p['confirmed'] ?? null ) ) {
										throw new \RuntimeException( 'file_request_invalid' ); }
									return File_Quarantine::move( $token );
							}
						} catch ( \Throwable $error ) {
							return new \WP_Error( 'safe_media_cleaner_file', $error instanceof \RuntimeException ? $error->getMessage() : 'file_recovery_unavailable', array( 'status' => 409 ) ); }
					},
				)
			);
		}
	}
}
