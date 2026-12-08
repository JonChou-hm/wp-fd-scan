<?php
/**
 * Local, bounded standalone-file staging and no-replace recovery primitives.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Callers must hold the media lock and persist a complete manifest first. */
final class File_Recovery_IO {
	/**
	 * Fingerprint an existing contained regular file without following symlinks.
	 *
	 * @param string $root Pinned root.
	 * @param string $relative Relative file.
	 * @return array Verified SHA-256 and size.
	 * @throws \RuntimeException Unsafe or unreadable file.
	 */
	public static function identity( string $root, string $relative ): array {
		$file = Duplicate_Scanner::fingerprint( $root, $relative, File_Recovery_Manifest::BYTES );
		if ( ! isset( $file['sha256'], $file['bytes'] ) ) {
			throw new \RuntimeException( 'file_recovery_payload_unavailable' ); }
		return array(
			'sha256' => $file['sha256'],
			'bytes'  => $file['bytes'],
		);
	}

	/**
	 * Verify an exact file identity; missing is different from matching empty data.
	 *
	 * @param string $root Root.
	 * @param string $relative Relative file.
	 * @param array  $expected Manifest entry.
	 * @return bool Identity matches.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function matches( string $root, string $relative, array $expected ): bool {
		try {
			$file = self::identity( $root, $relative );
			return $file['bytes'] === $expected['bytes'] && hash_equals( $file['sha256'], $expected['sha256'] );
		} catch ( \RuntimeException $error ) {
			return false; }
	}

	/**
	 * Copy into an exclusive private payload, resuming only a verified byte prefix.
	 *
	 * The public original is never removed here. A failed copy stays discoverable
	 * at its manifest path; retry accepts only a byte-identical prefix. A completed
	 * payload is an independent inode, so later original edits cannot change it.
	 *
	 * @param string $root Root.
	 * @param string $directory Protected quarantine directory.
	 * @param array  $file Valid manifest entry.
	 * @throws \RuntimeException Conflict, failed copy or changed original.
	 */
	public static function stage( string $root, string $directory, array $file ): void {
		$payload = $directory . '/' . $file['payload'];
		if ( self::matches( $root, $payload, $file ) ) {
			return; }
		if ( ! self::matches( $root, $file['path'], $file ) ) {
			throw new \RuntimeException( 'file_recovery_source_changed' ); }
		$source = Upload_Audit::resolve( $root, $file['path'] );
		$target = self::destination( $root, $payload );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local bounded streams; exclusive target creation and byte-prefix checks are required.
		$input = null !== $source ? fopen( $source, 'rb' ) : false;
		if ( ! $input ) {
			throw new \RuntimeException( 'file_recovery_copy_failed' ); }
		try {
			self::copy_stream( $input, $root, $payload, $file );
		} finally {
			fclose( $input ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Caller closes its own input on every outcome.
		}

		if ( ! self::matches( $root, $payload, $file ) || ! self::matches( $root, $file['path'], $file ) ) {
			throw new \RuntimeException( 'file_recovery_source_changed' ); }
	}

	/**
	 * Resume one private copy from a readable, rewindable local/ZIP stream.
	 *
	 * @param resource $input Source stream, owned by caller.
	 * @param string   $root Pinned root.
	 * @param string   $relative Private manifest destination.
	 * @param array    $file Expected identity.
	 * @param bool     $verify_only Check an existing prefix without allocating more bytes.
	 * @throws \RuntimeException Copy or prefix verification failed.
	 */
	public static function copy_stream( $input, string $root, string $relative, array $file, bool $verify_only = false ): void {
		$target = self::destination( $root, $relative );

		$output   = false;
		$deadline = microtime( true ) + 8;
		try {
			clearstatcache( true, $target );
			if ( file_exists( $target ) ) {
				if ( null === Upload_Audit::resolve( $root, $relative ) || ! is_file( $target ) || filesize( $target ) > $file['bytes'] ) {
					throw new \RuntimeException( 'file_recovery_payload_conflict' ); }
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Open existing recovery bytes without truncation; verify their entire prefix before appending.
				$output = fopen( $target, 'r+b' );
				if ( ! $output ) {
					throw new \RuntimeException( 'file_recovery_copy_failed' ); }
				$stat = fstat( $output );
				if ( ! is_array( $stat ) || ! is_int( $stat['size'] ?? null ) || 0 > $stat['size'] || $file['bytes'] < $stat['size'] ) {
					throw new \RuntimeException( 'file_recovery_copy_failed' );
				}
				$left = $stat['size'];
				while ( 0 < $left ) {
					$n = min( 65536, $left );
					$a = fread( $input, $n ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded local byte identity check.
					$b = fread( $output, $n ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded private prefix check.
					if ( ! is_string( $a ) || strlen( $a ) !== $n || $a !== $b || microtime( true ) > $deadline ) {
						throw new \RuntimeException( 'file_recovery_payload_conflict' ); }
					$left -= $n;
				}
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Atomic no-overwrite creation; no existing payload can be truncated.
				$output = fopen( $target, 'x+b' );
			}
			if ( ! $output ) {
				throw new \RuntimeException( 'file_recovery_copy_failed' ); }
			if ( $verify_only ) {
				return; }
			$offset = ftell( $input );
			if ( ! is_int( $offset ) || 0 > $offset || $file['bytes'] < $offset ) {
				throw new \RuntimeException( 'file_recovery_copy_failed' );
			}
			$left = $file['bytes'] - $offset;
			while ( 0 < $left ) {
				if ( microtime( true ) > $deadline || false === apply_filters( 'safe_media_cleaner_file_copy_allowed', true, $file['path'], $relative ) ) {
					throw new \RuntimeException( 'file_recovery_copy_failed' ); }
				$chunk = fread( $input, min( 65536, $left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded local stream copy.
				if ( ! is_string( $chunk ) || '' === $chunk || strlen( $chunk ) !== fwrite( $output, $chunk ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- A short write retains a retryable private prefix; never removes source bytes.
					throw new \RuntimeException( 'file_recovery_copy_failed' ); }
				$left -= strlen( $chunk );
			}
			if ( ! fflush( $output ) ) {
				throw new \RuntimeException( 'file_recovery_copy_failed' ); }
		} finally {
			if ( is_resource( $output ) ) {
				fclose( $output ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close even after failed prefix/copy checks.
		}
		if ( ! self::matches( $root, $relative, $file ) ) {
			throw new \RuntimeException( 'file_recovery_copy_failed' );
		}
	}

	/**
	 * Publish only verified recovery bytes, atomically without replacing anything.
	 *
	 * @param string $root Root.
	 * @param string $directory Protected directory.
	 * @param array  $file Manifest entry.
	 * @throws \RuntimeException Missing payload, public conflict or publication failure.
	 */
	public static function restore( string $root, string $directory, array $file ): void {
		if ( self::matches( $root, $file['path'], $file ) ) {
			return; }
		self::parents( $root, $file['path'] );
		$target  = self::destination( $root, $file['path'] );
		$payload = $directory . '/' . $file['payload'];
		if ( file_exists( $target ) || ! self::matches( $root, $payload, $file ) ) {
			throw new \RuntimeException( 'file_recovery_restore_conflict' ); }
		if ( isset( $file['mode'] ) ) {
			File_Attributes::apply( $root, $payload, $file );
		}
		$source = Upload_Audit::resolve( $root, $payload );
		if ( null === $source || false === apply_filters( 'safe_media_cleaner_move_file_allowed', true, $source, $target ) || ! self::matches( $root, $payload, $file ) || self::destination( $root, $file['path'] ) !== $target || ( isset( $file['mode'] ) && File_Attributes::read( $root, $payload ) !== array(
			'mode'  => $file['mode'],
			'mtime' => $file['mtime'],
		) ) || ! @link( $source, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Same-volume atomic no-replace publication; failure retains the recovery payload.
			throw new \RuntimeException( 'file_recovery_restore_failed' ); }
		if ( ! self::matches( $root, $file['path'], $file ) ) {
			throw new \RuntimeException( 'file_recovery_restore_failed' ); }
	}

	/**
	 * Remove a private payload only after the original's recovery was verified.
	 *
	 * @param string $root Root.
	 * @param string $directory Protected directory.
	 * @param array  $file Manifest entry.
	 * @throws \RuntimeException Unknown/replaced payload or failed cleanup.
	 */
	public static function cleanup( string $root, string $directory, array $file ): void {
		$relative = $directory . '/' . $file['payload'];
		$path     = self::destination( $root, $relative );
		if ( ! self::matches( $root, $file['path'], $file ) ) {
			throw new \RuntimeException( 'file_recovery_restore_conflict' ); }
		if ( ! file_exists( $path ) ) {
			return; }
		if ( ! self::matches( $root, $relative, $file ) || false === apply_filters( 'safe_media_cleaner_unlink_file_allowed', true, $path ) || ! self::matches( $root, $relative, $file ) || ! self::matches( $root, $file['path'], $file ) || ! @unlink( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Only exact private manifest bytes after verified restoration; never a public upload path.
			throw new \RuntimeException( 'file_recovery_cleanup_failed' ); }
	}

	/**
	 * Recreate missing original parent directories without following links.
	 *
	 * @param string $root Pinned uploads root.
	 * @param string $relative Valid original path.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function parents( string $root, string $relative ): void {
		if ( ! File_Recovery_Manifest::path( $relative ) ) {
			throw new \RuntimeException( 'file_recovery_path_invalid' ); }
		$parts = explode( '/', $relative );
		array_pop( $parts );
		$parent = '';
		foreach ( $parts as $part ) {
			$parent = ltrim( $parent . '/' . $part, '/' );
			$path   = rtrim( $root, '/' ) . '/' . $parent;
			if ( is_link( $path ) || ( ! is_dir( $path ) && ! @mkdir( $path, 0755 ) ) || null === Upload_Audit::resolve( $root, $parent ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Recreate only safe manifest parents, one component at a time, with no symlink traversal.
				throw new \RuntimeException( 'file_recovery_path_invalid' ); }
		}
	}

	/**
	 * Resolve an existing safe parent, while allowing an absent final component.
	 *
	 * @param string $root Root.
	 * @param string $relative Relative destination.
	 * @return string Contained local destination.
	 * @throws \RuntimeException Unsafe destination or missing parent.
	 */
	private static function destination( string $root, string $relative ): string {
		if ( ! Recovery_Export::relative( $relative ) ) {
			throw new \RuntimeException( 'file_recovery_path_invalid' ); }
		$dir    = dirname( $relative );
		$parent = Upload_Audit::resolve( $root, '.' === $dir ? '' : $dir );
		$path   = null !== $parent ? $parent . '/' . basename( $relative ) : '';
		if ( ! $parent || ! is_dir( $parent ) || is_link( $path ) ) {
			throw new \RuntimeException( 'file_recovery_path_invalid' ); }
		return $path;
	}
}
