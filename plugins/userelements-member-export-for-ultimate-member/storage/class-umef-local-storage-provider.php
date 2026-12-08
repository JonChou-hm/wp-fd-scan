<?php
/**
 * Local filesystem storage provider (default).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UMEF_Local_Storage_Provider implements UMEF_Storage_Provider {

	/**
	 * @return string
	 */
	public function get_slug() {
		return 'local';
	}

	/**
	 * @param string               $local_path
	 * @param array<string, mixed> $context
	 * @return array<string, mixed>|\WP_Error
	 */
	public function store( $local_path, array $context = array() ) {
		$local_path = (string) $local_path;
		if ( $local_path === '' || ! is_file( $local_path ) ) {
			return new WP_Error( 'umef_local_missing', __( 'Export file not found.', 'userelements-member-export-for-ultimate-member' ) );
		}
		if ( ! umef_is_file_in_storage_directory( $local_path ) ) {
			return new WP_Error( 'umef_local_path', __( 'Export file is outside the storage directory.', 'userelements-member-export-for-ultimate-member' ) );
		}
		return array(
			'provider'   => 'local',
			'local_path' => $local_path,
			'key'        => basename( $local_path ),
			'size'       => (int) filesize( $local_path ),
		);
	}

	/**
	 * @param array<string, mixed> $artifact
	 * @param int                  $expiration
	 * @return string|\WP_Error
	 */
	public function get_download_url( array $artifact, $expiration = DAY_IN_SECONDS ) {
		$path = isset( $artifact['local_path'] ) ? (string) $artifact['local_path'] : '';
		if ( $path === '' || ! is_file( $path ) ) {
			return new WP_Error( 'umef_local_missing', __( 'Export file not found.', 'userelements-member-export-for-ultimate-member' ) );
		}
		$token = wp_generate_password( 32, false );
		set_transient(
			'umef_token_' . $token,
			array(
				'provider'   => 'local',
				'local_path' => $path,
			),
			$expiration
		);
		return add_query_arg(
			array(
				'action' => 'umef_download_secure',
				'token'  => $token,
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * @return true|\WP_Error
	 */
	public function test_connection() {
		$dir = umef_get_storage_directory();
		if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
			return new WP_Error( 'umef_local_unwritable', __( 'Local Export Storage directory is not writable.', 'userelements-member-export-for-ultimate-member' ) );
		}
		$probe = trailingslashit( $dir ) . '.um-export-write-test-' . wp_generate_password( 8, false );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $probe, 'ok' ) ) {
			return new WP_Error( 'umef_local_write', __( 'Could not write a test file to local storage.', 'userelements-member-export-for-ultimate-member' ) );
		}
		@unlink( $probe );
		return true;
	}
}
