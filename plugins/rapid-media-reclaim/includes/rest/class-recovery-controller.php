<?php
/**
 * Small nonce/capability-bound recovery import REST surface.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Rest;

use SafeMediaCleaner\Plugin;
use SafeMediaCleaner\Recovery_Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Multipart upload never accepts a server path in JSON or form parameters. */
final class Recovery_Controller {
	/** Register import routes alongside the existing Tools actions. */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** Register explicit actions with a small, strictly typed request shape. */
	public static function routes(): void {
		foreach ( array( 'upload', 'jobs', 'step', 'preview', 'confirm' ) as $action ) {
			register_rest_route(
				Controller::NS,
				'/tools/import-' . $action,
				array(
					'methods'             => 'jobs' === $action ? 'GET' : 'POST',
					'permission_callback' => array( __CLASS__, 'permission' ),
					'callback'            => static function ( \WP_REST_Request $request ) use ( $action ) {
						try {
							$params = $request->get_params();
							// Core wp-api-fetch adds this locale selector to admin requests.
							if ( isset( $params['_locale'] ) ) {
								if ( 'user' !== $params['_locale'] ) {
									return self::invalid();
								}
								unset( $params['_locale'] );
							}
							$allowed = in_array( $action, array( 'upload', 'jobs' ), true ) ? array() : ( 'confirm' === $action ? array( 'token', 'digest', 'trusted_backup', 'adopt_site' ) : array( 'token' ) );
							if ( array_diff( array_keys( $params ), $allowed ) || ( 'upload' !== $action && strlen( $request->get_body() ) > 4096 ) ) {
								return self::invalid();
							}
							if ( 'upload' === $action ) {
								$files = $request->get_file_params();
								if ( 0 !== strpos( strtolower( $request->get_header( 'content-type' ) ), 'multipart/form-data;' ) || count( $files ) !== 1 || ! is_array( $files['archive'] ?? null ) ) {
									return self::invalid();
								}
								return Recovery_Import::upload( $files['archive'] );
							}
							if ( 'jobs' === $action ) {
								return Recovery_Import::recent();
							}
							$token = $params['token'] ?? null;
							if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{48}$/D', $token ) || $request->get_file_params() ) {
								return self::invalid();
							}
							if ( 'step' === $action ) {
								return Recovery_Import::step( $token );
							}
							if ( 'preview' === $action ) {
								return Recovery_Import::preview( $token );
							}
							if ( ! is_string( $params['digest'] ?? null ) || strlen( $params['digest'] ) !== 64 || true !== ( $params['trusted_backup'] ?? null ) || ! is_bool( $params['adopt_site'] ?? null ) ) {
								return self::invalid();
							}
							return Recovery_Import::confirm( $token, $params['digest'], $params['trusted_backup'], $params['adopt_site'] );
						} catch ( \RuntimeException $error ) {
							return new \WP_Error( 'safe_media_cleaner_recovery', $error->getMessage(), array( 'status' => 409 ) );
						}
					},
				)
			);
		}
	}

	/**
	 * A real REST nonce is mandatory for every import read/write, in addition to caps.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error Permission.
	 */
	public static function permission( \WP_REST_Request $request ) {
		$nonce = $request->get_header( 'x-wp-nonce' );
		if ( ! current_user_can( Plugin::capability() ) || ! current_user_can( 'upload_files' ) || ! is_string( $nonce ) || strlen( $nonce ) > 64 || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error( 'safe_media_cleaner_recovery_permission', __( 'You need media recovery permission and a current session. Reload this page and try again.', 'rapid-media-reclaim' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/** Return a translatable request-shape error without reflecting unsafe input. */
	private static function invalid(): \WP_Error {
		return new \WP_Error( 'safe_media_cleaner_recovery_input', __( 'The recovery request is invalid. Upload a ZIP through Tools and use its saved preview.', 'rapid-media-reclaim' ), array( 'status' => 400 ) );
	}
}
