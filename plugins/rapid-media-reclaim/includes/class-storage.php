<?php
/**
 * Conservative storage capabilities shared by all mutation entry points.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Local-storage capability assessment; never performs a remote write. */
final class Storage {
	/** Return public capability information without exposing server paths. */
	public static function status(): array {
		$reasons = array();
		$uploads = wp_get_upload_dir();
		$path    = (string) ( $uploads['basedir'] ?? '' );
		if ( ! empty( $uploads['error'] ) || ! self::local_path( $path ) || ! is_dir( $path ) || ! is_writable( $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Assess actual local storage; remote filesystem adapters cannot establish quarantine capabilities.
			$reasons[] = __( 'Uploads storage is unavailable, not local, symlinked or not writable.', 'rapid-media-reclaim' );
		}
		$providers = array(
			'Amazon_S3_And_CloudFront'         => 'WP Offload Media',
			'AS3CF_Plugin_Base'                => 'WP Offload Media',
			'wpCloud\StatelessMedia\Bootstrap' => 'WP Stateless',
			'Windows_Azure_Helper'             => 'Azure media storage',
		);
		foreach ( $providers as $class => $label ) {
			if ( class_exists( $class, false ) ) {
				$reasons[] = sprintf( /* translators: %s: storage provider */ __( '%s requires audit-only mode; remote media mutations are unsupported.', 'rapid-media-reclaim' ), $label );
			}
		}
		// Active plugin filenames supplement detection when a provider is not initialized yet.
		$plugins = array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		foreach ( $plugins as $plugin ) {
			if ( preg_match( '~(?:^|/)(?:amazon-s3-and-cloudfront(?:-pro)?|wp-stateless|infinite-uploads|humanmade-s3-uploads|s3-uploads|windows-azure-storage)/~', '/' . $plugin ) ) {
				$reasons[] = __( 'An offloaded-media plugin is active. Cleanup is limited to read-only auditing.', 'rapid-media-reclaim' );
				break;
			}
		}
		if ( class_exists( Scan_Runner::class ) && get_option( 'safe_media_cleaner_adapter_gap_' . Scan_Runner::current_generation() . '_database', false ) ) {
			$reasons[] = __( 'Some stored content exceeded scan limits. Resolve these values and run a complete scan before cleaning up.', 'rapid-media-reclaim' );
		}
		if ( Deferred_Index::fault_token() ) {
			$reasons[] = __( 'Some usage updates could not be saved. Run a complete scan before cleaning up.', 'rapid-media-reclaim' );
		}
		$health = Deferred_Index::health();
		if ( $health['pending'] ) {
			$reasons[] = $health['failed']
				? __( 'Background usage indexing could not finish. Cleanup is paused. Check scheduled tasks or ask your hosting provider for help.', 'rapid-media-reclaim' )
				: __( 'Usage updates are pending. Cleanup is paused until background indexing finishes.', 'rapid-media-reclaim' );
		}
		$extra = apply_filters( 'safe_media_cleaner_storage_restrictions', array() );
		foreach ( is_array( $extra ) ? $extra : array() as $reason ) {
			if ( is_string( $reason ) && '' !== trim( $reason ) ) {
				$reasons[] = sanitize_text_field( $reason );
			}
		}
		return array(
			'audit_only'       => (bool) $reasons,
			'reasons'          => array_values( array_unique( $reasons ) ),
			'remote_mutations' => false,
		);
	}

	/**
	 * Validate an absolute path and every existing ancestor without following symlinks.
	 *
	 * @param string $path Local absolute path.
	 */
	public static function local_path( string $path ): bool {
		$path = str_replace( '\\', '/', $path );
		if ( '' === $path || '/' !== $path[0] || false !== strpos( $path, "\0" ) || preg_match( '~(?:^|/)\.\.(?:/|$)~', $path ) ) {
			return false;
		}
		$cursor = rtrim( $path, '/' );
		while ( '' !== $cursor && '/' !== $cursor ) {
			if ( is_link( $cursor ) ) {
				return false;
			}
			$cursor = dirname( $cursor );
		}
		return true;
	}

	/** Return a consistent mutation refusal; restoring existing recovery data remains available. */
	public static function mutation_error(): ?\WP_Error {
		$status = self::status();
		return $status['audit_only'] ? new \WP_Error( 'safe_media_cleaner_audit_only', implode( ' ', $status['reasons'] ), array( 'status' => 409 ) ) : null;
	}
}
