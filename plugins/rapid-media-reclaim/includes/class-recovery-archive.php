<?php
/**
 * Bounded inspection of our recovery format. Never extracts archive paths.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Archive checks validate consistency, not the identity of an archive publisher. */
final class Recovery_Archive {
	const MANIFEST_LIMIT = 4194304;

	/**
	 * Validate a ZIP directory and JSON plan without changing uploads or records.
	 *
	 * @param string $path Local archive.
	 * @return array Validated manifest and indexed payload plan.
	 * @throws \RuntimeException Unsupported or unsafe archive.
	 */
	public static function inspect( string $path ): array {
		if ( ! class_exists( '\ZipArchive' ) || ! Storage::local_path( $path ) || ! is_file( $path ) || filesize( $path ) > Recovery_Export::MAX_TOTAL + 8 * MB_IN_BYTES ) {
			self::reject();
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::RDONLY ) ) {
			self::reject();
		}
		try {
			$count = $zip->numFiles; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native ZipArchive API property.
			if ( $count < 2 || $count > 5002 ) {
				self::reject();
			}
			$entries = array();
			$folded  = array();
			$total   = 0;
			for ( $n = 0; $n < $count; ++$n ) {
				$stat = $zip->statIndex( $n );
				$name = $stat['name'] ?? '';
				if ( ! Recovery_Export::relative( $name ) || isset( $folded[ strtolower( $name ) ] ) || strlen( $name ) > 300 || ! isset( $stat['size'], $stat['comp_size'], $stat['comp_method'] ) || $stat['size'] < 0 || ! in_array( $stat['comp_method'], array( \ZipArchive::CM_STORE, \ZipArchive::CM_DEFLATE ), true ) || ! empty( $stat['encryption_method'] ) ) {
					self::reject();
				}
				$opsys = 0;
				$attrs = 0;
				if ( ! $zip->getExternalAttributesIndex( $n, $opsys, $attrs ) || ( 3 === $opsys && ( $attrs >> 16 & 0170000 ) && 0100000 !== ( $attrs >> 16 & 0170000 ) ) ) {
					self::reject();
				}
				$limit = 'manifest.json' === $name ? self::MANIFEST_LIMIT : ( 'RESTORE.txt' === $name ? 16384 : Recovery_Export::MAX_FILE );
				if ( $stat['size'] > $limit || ( $stat['size'] > MB_IN_BYTES && $stat['size'] > max( 1, $stat['comp_size'] ) * 1000 ) ) {
					self::reject();
				}
				$total += $stat['size'];
				if ( $total > Recovery_Export::MAX_TOTAL + self::MANIFEST_LIMIT + 16384 ) {
					self::reject();
				}
				$entries[ $name ]              = array(
					'index' => $n,
					'bytes' => (int) $stat['size'],
				);
				$folded[ strtolower( $name ) ] = true;
			}
			if ( ! isset( $entries['manifest.json'], $entries['RESTORE.txt'] ) ) {
				self::reject();
			}
			$json = $zip->getFromIndex( $entries['manifest.json']['index'], self::MANIFEST_LIMIT + 1 );
			// Bound decoded container/scalar expansion before allocating the JSON tree.
			if ( ! is_string( $json ) || strlen( $json ) !== $entries['manifest.json']['bytes'] || substr_count( $json, '[' ) + substr_count( $json, '{' ) + substr_count( $json, ',' ) + substr_count( $json, ':' ) > 100000 ) {
				self::reject();
			}
			$manifest = json_decode( $json, true, 32 );
			if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $manifest ) || 'rapid-media-reclaim-recovery' !== ( $manifest['format'] ?? '' ) || ! in_array( $manifest['version'] ?? 0, array( 1, 2, 3 ), true ) || ! is_array( $manifest['items'] ?? null ) || ! $manifest['items'] || count( $manifest['items'] ) > 100 ) {
				self::reject();
			}
			if ( 2 <= $manifest['version'] && ( ! is_string( $manifest['site_id'] ?? null ) || ! preg_match( '/^[a-f0-9]{32}$/D', $manifest['site_id'] ) || ! is_string( $manifest['home'] ?? null ) || strlen( $manifest['home'] ) > 2048 ) ) {
				self::reject();
			}
			$items = array();
			$files = array();
			$paths = array();
			$bytes = 0;
			$used  = array(
				'manifest.json' => true,
				'RESTORE.txt'   => true,
			);
			foreach ( $manifest['items'] as $item ) {
				if ( ! is_array( $item ) ) {
					self::reject();
				}
				$id = $item['attachment_id'] ?? 0;
				if ( ! is_int( $id ) || $id < 1 || isset( $items[ $id ] ) || ! is_int( $item['owner_id'] ?? null ) || $item['owner_id'] < 0 || ! self::safe_upload( $item['attached_file'] ?? '' ) || ! is_array( $item['files'] ?? null ) || ! array_key_exists( 'metadata', $item ) ) {
					self::reject();
				}
				foreach ( $item['files'] as $file ) {
					if ( ! is_array( $file ) || ! self::safe_upload( $file['from'] ?? '' ) || ! Recovery_Export::relative( $file['to'] ?? '' ) || strlen( $file['to'] ) > 255 || ! is_int( $file['bytes'] ?? null ) || $file['bytes'] < 0 || $file['bytes'] > Recovery_Export::MAX_FILE || ! is_string( $file['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $file['sha256'] ) ) {
						self::reject();
					}
					$name = 'payload/' . $id . '/' . $file['to'];
					if ( ! isset( $entries[ $name ] ) || $entries[ $name ]['bytes'] !== $file['bytes'] || isset( $used[ $name ] ) || isset( $paths[ strtolower( $file['from'] ) ] ) ) {
						self::reject();
					}
					$files[]                              = array_merge(
						$file,
						array(
							'attachment_id' => $id,
							'archive'       => $name,
							'index'         => $entries[ $name ]['index'],
						)
					);
					$bytes                               += $file['bytes'];
					$used[ $name ]                        = true;
					$paths[ strtolower( $file['from'] ) ] = $id;
				}
				$items[ $id ] = $item;
			}
			if ( ! $files || count( $files ) > 5000 || $bytes > Recovery_Export::MAX_TOTAL || count( $used ) !== count( $entries ) ) {
				self::reject();
			}
			foreach ( $items as $id => $item ) {
				$owner = $item['owner_id'] ? ( $items[ $item['owner_id'] ] ?? null ) : $item;
				if ( ! $owner || $owner['owner_id'] || $owner['attached_file'] !== $item['attached_file'] || ( $item['owner_id'] && $item['files'] ) || ! $owner['files'] || ! isset( $paths[ strtolower( $item['attached_file'] ) ] ) || $paths[ strtolower( $item['attached_file'] ) ] !== $owner['attachment_id'] ) {
					self::reject();
				}
				self::validate_metadata( $item['metadata'], $item['attached_file'], $owner['files'] );
				self::validate_metadata( $item['backup_sizes'] ?? array(), $item['attached_file'], $owner['files'], true );
			}
			return array(
				'manifest' => $manifest,
				'items'    => $items,
				'files'    => $files,
				'bytes'    => $bytes,
			);
		} finally {
			$zip->close();
		}
	}

	/**
	 * Reject executable/active paths even when another plugin relaxes upload MIME rules.
	 *
	 * @param mixed $path Upload-relative file.
	 */
	public static function safe_upload( $path ): bool {
		if ( ! Recovery_Export::relative( $path ) || strlen( $path ) > 255 || preg_match( '~(?:^|/)\.|%[0-9a-f]{2}|\.(?:php[0-9s]*|phtml|pht|phpt|phar|exe|dll|com|bat|cmd|msi|ps1|vbs|wsf|hta|jar|swf|wasm|xhtml|cgi|pl|py|sh|bash|asp[x]?|jsp|shtml|html?|svgz?|xml|js|mjs|ini|config)(?:[./]|$)~i', $path ) ) {
			return false;
		}
		$type = wp_check_filetype(
			$path,
			array_merge(
				get_allowed_mime_types(),
				array(
					'avif' => 'image/avif',
					'webp' => 'image/webp',
				)
			)
		);
		return ! empty( $type['ext'] );
	}

	/**
	 * Verify one inspected payload with bounded decompression and constant memory.
	 *
	 * @param string $path Private archive path.
	 * @param array  $file File entry returned by inspect(), never client data.
	 * @throws \RuntimeException Missing, changed or corrupt payload.
	 */
	public static function verify_payload( string $path, array $file ): void {
		if ( ! Storage::local_path( $path ) || ! is_file( $path ) || ! Recovery_Export::relative( $file['archive'] ?? '' ) || ! is_int( $file['bytes'] ?? null ) || $file['bytes'] < 0 || $file['bytes'] > Recovery_Export::MAX_FILE || ! is_string( $file['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $file['sha256'] ) ) {
			self::reject();
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::RDONLY ) ) {
			self::reject();
		}
		$stream = false;
		try {
			$stat = $zip->statName( $file['archive'] );
			if ( ! is_array( $stat ) || $stat['size'] !== $file['bytes'] || ! empty( $stat['encryption_method'] ) ) {
				self::reject();
			}
			$stream = $zip->getStream( $file['archive'] );
			if ( ! is_resource( $stream ) ) {
				self::reject();
			}
			$hash  = hash_init( 'sha256' );
			$bytes = 0;
			while ( ! feof( $stream ) ) {
				$chunk = fread( $stream, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Stream untrusted ZIP data in bounded chunks; never materialize an entire payload.
				if ( false === $chunk || ( '' === $chunk && ! feof( $stream ) ) ) {
					self::reject();
				}
				$bytes += strlen( $chunk );
				if ( $bytes > $file['bytes'] ) {
					self::reject();
				}
				hash_update( $hash, $chunk );
			}
			if ( $bytes !== $file['bytes'] || ! hash_equals( $file['sha256'], hash_final( $hash ) ) ) {
				self::reject();
			}
		} finally {
			if ( is_resource( $stream ) ) {
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the bounded ZIP stream on every failure path.
			}
			$zip->close();
		}
	}

	/**
	 * Verify that metadata cannot redirect later core deletion outside archived files.
	 *
	 * @param mixed  $metadata Existing WordPress JSON metadata.
	 * @param string $attached Main relative path.
	 * @param array  $files Owner payload manifest.
	 * @param bool   $backup Backup-size metadata.
	 * @throws \RuntimeException Unsafe metadata.
	 */
	public static function validate_metadata( $metadata, string $attached, array $files, bool $backup = false ): void {
		if ( false === $metadata || array() === $metadata || '' === $metadata ) {
			return;
		}
		if ( ! is_array( $metadata ) ) {
			self::reject();
		}
		$allowed = array_column( $files, 'from' );
		$base    = dirname( $attached );
		$base    = '.' === $base ? '' : $base . '/';
		if ( isset( $metadata['file'] ) && $metadata['file'] !== $attached ) {
			self::reject();
		}
		$sizes = $backup ? $metadata : ( $metadata['sizes'] ?? array() );
		if ( ! is_array( $sizes ) ) {
			self::reject();
		}
		$names = array();
		foreach ( $sizes as $size ) {
			if ( ! is_array( $size ) || ! is_string( $size['file'] ?? null ) ) {
				self::reject();
			}
			$names[] = $size['file'];
			foreach ( (array) ( $size['sources'] ?? array() ) as $source ) {
				if ( ! is_array( $source ) || ! is_string( $source['file'] ?? null ) ) {
					self::reject();
				}
				$names[] = $source['file'];
			}
		}
		if ( ! $backup ) {
			foreach ( (array) ( $metadata['sources'] ?? array() ) as $source ) {
				if ( ! is_array( $source ) || ! is_string( $source['file'] ?? null ) ) {
					self::reject();
				}
				$names[] = $source['file'];
			}
			foreach ( array( 'original_image', 'thumb', 'source_image', 'animated_video', 'animated_video_poster' ) as $key ) {
				if ( isset( $metadata[ $key ] ) ) {
					$names[] = $metadata[ $key ];
				}
			}
		}
		foreach ( $names as $name ) {
			if ( ! is_string( $name ) || basename( $name ) !== $name || ! in_array( $base . $name, $allowed, true ) ) {
				self::reject();
			}
		}
	}

	/**
	 * One intentionally non-sensitive validation error for unsafe archive data.
	 *
	 * @throws \RuntimeException The archive cannot be imported.
	 */
	private static function reject(): void {
		throw new \RuntimeException( __( 'This archive is incomplete, unsafe or outside the supported recovery limits. No media was changed.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Encoded by REST/CLI or escaped at the UI boundary.
	}
}
