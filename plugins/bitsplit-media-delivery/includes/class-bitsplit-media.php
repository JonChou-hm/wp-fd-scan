<?php
/**
 * BitSplit protection for Media Library images.
 *
 * The original file (and every generated size) is converted to a keyless block
 * in a plugin-owned directory under uploads. Reconstruction data is stored
 * separately in WordPress post metadata.
 *
 * At view time bitsplit runs *on delivery*: the server serves only the keyless
 * block, the key is handed to the
 * browser over an ephemeral ECDH channel (see BitSplit_Secure), and the file is
 * reassembled in the browser. Admins still see the real image in wp-admin via a
 * capability-gated endpoint.
 *
 * Backwards compatible: attachments stored under the older "block vault" scheme
 * (_bitsplit_media) are still readable - their originals are reconstructed from
 * block + key on demand.
 *
 * @package BitSplit_WP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Private media storage and streaming require native atomic moves and seekable file handles.

class BitSplit_Media {

	const META_KEY       = '_bitsplit_media';    // legacy: size => {key, block, mime, name}.
	const PRIVATE_META   = '_bitsplit_private';  // size => {path, mime, name[, key], sha256}.
	const OPTION         = 'bitsplit_media_protect';
	const STORAGE_OPTION = 'bitsplit_storage_mode'; // Retained for legacy cleanup.
	const MIGRATION_OPTION = 'bitsplit_raw_storage_migrated';
	const PRIVATE_DIR    = 'bitsplit-private';
	const VAULT_DIR      = 'bitsplit-vault';     // legacy blocks.

	public static function init() {
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'on_generate_metadata' ), 20, 2 );
		add_action( 'delete_attachment', array( __CLASS__, 'on_delete' ) );
		add_action( 'admin_init', array( __CLASS__, 'migrate_raw_storage' ) );
	}

	public static function enabled() {
		return '1' === get_option( self::OPTION, '0' );
	}

	/** Storage mode. Keyless blocks require no executable web-server configuration. */
	public static function storage_mode() {
		return 'encode';
	}

	/** Attachment MIME prefixes handled by the plugin. */
	private static function supported_mime_prefixes() {
		return array( 'image', 'video', 'audio' );
	}

	private static function should_protect_mime( $mime ) {
		if ( ! $mime ) {
			return false;
		}
		foreach ( self::supported_mime_prefixes() as $prefix ) {
			if ( 0 === strpos( $mime, $prefix . '/' ) ) {
				return true;
			}
		}
		return false;
	}


	// -----------------------------------------------------------------
	// Private storage
	// -----------------------------------------------------------------

	/** Absolute path of the private originals directory. */
	public static function private_dir() {
		$up = wp_upload_dir();
		return trailingslashit( $up['basedir'] ) . self::PRIVATE_DIR;
	}

	/** Absolute path of the (legacy) block vault directory. */
	public static function vault_path() {
		$up = wp_upload_dir();
		return trailingslashit( $up['basedir'] ) . self::VAULT_DIR;
	}

	/** Resolve a database/manifest filename without allowing directory traversal. */
	private static function stored_file( $directory, $name ) {
		$name = (string) $name;
		if ( '' === $name || basename( $name ) !== $name ) {
			return null;
		}
		return trailingslashit( $directory ) . $name;
	}

	/** Create the plugin-owned storage directory under the uploads directory. */
	private static function ensure_private_dir() {
		$dir = self::private_dir();
		return wp_mkdir_p( $dir );
	}

	/**
	 * Convert records created by versions up to 1.2.2 from raw originals to
	 * keyless blocks. The new block and metadata are committed before the raw
	 * file is removed, so an interrupted migration remains recoverable.
	 */
	public static function migrate_raw_storage() {
		if ( '1' === get_option( self::MIGRATION_OPTION, '0' ) || ! BitSplit::is_supported() ) {
			return;
		}
		$pending = false;
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::PRIVATE_META,
			)
		);
		foreach ( $ids as $attachment_id ) {
			$records = self::private_records( $attachment_id );
			$changed = false;
			$old     = array();
			$new     = array();
			foreach ( $records as $size_name => $record ) {
				if ( ! empty( $record['key'] ) || empty( $record['path'] ) ) {
					continue;
				}
				$source = self::stored_file( self::private_dir(), $record['path'] );
				if ( ! $source || ! file_exists( $source ) ) {
					$pending = true;
					continue;
				}
				$new_name = $attachment_id . '-' . sanitize_key( $size_name ) . '-' . wp_generate_password( 10, false ) . '.bin';
				$dest     = self::stored_file( self::private_dir(), $new_name );
				$key      = BitSplit::key_for_file( $source );
				$out      = false !== $key && $dest ? fopen( $dest, 'wb' ) : false;
				$stream   = $out ? BitSplit::stream_block_file( $source, $out ) : false;
				if ( $out ) {
					fclose( $out );
				}
				if ( false === $stream ) {
					$pending = true;
					if ( $dest && file_exists( $dest ) ) {
						@unlink( $dest );
					}
					continue;
				}
				$records[ $size_name ]['path'] = $new_name;
				$records[ $size_name ]['key']  = $key;
				$old[]                          = $source;
				$new[]                          = $dest;
				$changed                        = true;
			}
			if ( ! $changed ) {
				continue;
			}
			if ( update_post_meta( $attachment_id, self::PRIVATE_META, $records ) ) {
				foreach ( $old as $source ) {
					@unlink( $source );
				}
			} else {
				$pending = true;
				foreach ( $new as $dest ) {
					if ( file_exists( $dest ) ) {
						@unlink( $dest );
					}
				}
			}
		}
		update_option( self::STORAGE_OPTION, 'encode' );
		if ( ! $pending ) {
			update_option( self::MIGRATION_OPTION, '1' );
		}
	}

	/**
	 * On upload: convert the original and every generated size to stored blocks.
	 */
	public static function on_generate_metadata( $metadata, $attachment_id ) {
		if ( self::enabled() ) {
			self::store_private( $metadata, $attachment_id );
		}
		return $metadata;
	}

	/**
	 * Protect a single already-uploaded attachment (used by the bulk action).
	 *
	 * @return bool True if it was protected now.
	 */
	public static function protect_attachment( $attachment_id ) {
		if ( self::private_records( $attachment_id ) ) {
			return false; // already protected.
		}
		$meta = wp_get_attachment_metadata( $attachment_id );
		return self::store_private( is_array( $meta ) ? $meta : array(), $attachment_id );
	}

	/**
	 * Protect every supported attachment that is not protected yet.
	 *
	 * @return int Number of attachments protected.
	 */
	public static function protect_all_existing() {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => self::supported_mime_prefixes(),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$count = 0;
		foreach ( $ids as $id ) {
			if ( self::protect_attachment( $id ) ) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * Convert the original and every generated size to stored blocks.
	 *
	 * Each file is stored as a keyless bitsplit block, with reconstruction data
	 * in WordPress post metadata. No web-server configuration is written.
	 *
	 * @return bool True on success (at least one file stored).
	 */
	private static function store_private( $metadata, $attachment_id ) {
		if ( ! BitSplit::is_supported() ) {
			return false; // blocks-at-rest needs GMP to encode.
		}
		$mime = get_post_mime_type( $attachment_id );
		if ( ! self::should_protect_mime( $mime ) ) {
			return false;
		}
		$full_path = get_attached_file( $attachment_id );
		if ( ! $full_path || ! file_exists( $full_path ) ) {
			return false;
		}
		if ( ! self::ensure_private_dir() ) {
			return false;
		}
		$base_dir = trailingslashit( dirname( $full_path ) );
		$priv_dir = trailingslashit( self::private_dir() );

		$targets = array(
			'full' => array(
				'path' => $full_path,
				'mime' => $mime,
			),
		);
		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_name => $info ) {
				if ( empty( $info['file'] ) ) {
					continue;
				}
				$targets[ $size_name ] = array(
					'path' => $base_dir . $info['file'],
					'mime' => ! empty( $info['mime-type'] ) ? $info['mime-type'] : $mime,
				);
			}
		}

		$records = array();
		foreach ( $targets as $size_name => $t ) {
			if ( ! file_exists( $t['path'] ) ) {
				continue;
			}
			$stored = $attachment_id . '-' . sanitize_key( $size_name ) . '-' . wp_generate_password( 10, false ) . '.bin';
			$dest   = $priv_dir . $stored;
			$record = array(
				'path'   => $stored,
				'mime'   => $t['mime'],
				'name'   => basename( $t['path'] ),
				'sha256' => hash_file( 'sha256', $t['path'] ),
			);

			$key    = BitSplit::key_for_file( $t['path'] );
			$out    = false !== $key ? fopen( $dest, 'wb' ) : false;
			$stream = $out ? BitSplit::stream_block_file( $t['path'], $out ) : false;
			if ( $out ) {
				fclose( $out );
			}
			if ( false === $stream ) {
				@unlink( $dest );
				$data = file_get_contents( $t['path'] );
				if ( false === $data ) {
					continue;
				}
				try {
					$result = BitSplit::encode( $data );
				} catch ( Exception $e ) {
					continue;
				}
				if ( false === file_put_contents( $dest, $result['block'] ) ) {
					continue;
				}
				$key = $result['key'];
			}
			$record['key'] = $key; // block on disk, reconstruction data in DB.
			@unlink( $t['path'] );
			$records[ $size_name ] = $record;
		}

		if ( $records ) {
			update_post_meta( $attachment_id, self::PRIVATE_META, $records );
		}
		return (bool) $records;
	}

	// -----------------------------------------------------------------
	// Record access (private scheme + legacy fallback)
	// -----------------------------------------------------------------

	private static function private_records( $attachment_id ) {
		$r = get_post_meta( $attachment_id, self::PRIVATE_META, true );
		return is_array( $r ) ? $r : array();
	}

	private static function legacy_records( $attachment_id ) {
		$r = get_post_meta( $attachment_id, self::META_KEY, true );
		return is_array( $r ) ? $r : array();
	}

	/** Is this attachment protected by either scheme? */
	public static function is_protected( $attachment_id ) {
		return (bool) ( self::private_records( $attachment_id ) || self::legacy_records( $attachment_id ) );
	}

	/** Resolve a requested size (string|array) to a stored size key, or ''. */
	public static function resolve_public_size( $attachment_id, $size ) {
		$priv = self::private_records( $attachment_id );
		$rec  = $priv ? $priv : self::legacy_records( $attachment_id );
		if ( ! $rec ) {
			return '';
		}
		if ( is_string( $size ) && isset( $rec[ $size ] ) ) {
			return $size;
		}
		return isset( $rec['full'] ) ? 'full' : array_key_first( $rec );
	}

	/** MIME type for a size. */
	public static function mime_of( $attachment_id, $size_key ) {
		$priv = self::private_records( $attachment_id );
		if ( isset( $priv[ $size_key ] ) ) {
			return $priv[ $size_key ]['mime'];
		}
		$leg = self::legacy_records( $attachment_id );
		return isset( $leg[ $size_key ] ) ? $leg[ $size_key ]['mime'] : '';
	}

	/**
	 * The (block, key) pair to hand to the browser for a size - the on-disk block
	 * and its key. Returns array( block, key ) or null.
	 *
	 * Handles three record shapes: current blocks-at-rest (block on disk + key in
	 * record), the older raw-original scheme (encode on the fly), and the legacy
	 * vault scheme (block in vault + key in record).
	 */
	public static function block_and_key( $attachment_id, $size_key ) {
		$priv = self::private_records( $attachment_id );
		if ( isset( $priv[ $size_key ] ) ) {
			$rec  = $priv[ $size_key ];
			$file = self::stored_file( self::private_dir(), $rec['path'] );
			if ( ! $file ) {
				return null;
			}
			if ( ! file_exists( $file ) ) {
				return null;
			}
			$raw = file_get_contents( $file );
			if ( false === $raw ) {
				return null;
			}
			if ( ! empty( $rec['key'] ) ) {
				return array( $raw, $rec['key'] ); // blocks-at-rest: file is already the block.
			}
			// Older raw-original file: encode on the fly.
			if ( ! BitSplit::is_supported() ) {
				return null;
			}
			try {
				$r = BitSplit::encode( $raw );
			} catch ( Exception $e ) {
				return null;
			}
			return array( $r['block'], $r['key'] );
		}
		$leg = self::legacy_records( $attachment_id );
		if ( isset( $leg[ $size_key ] ) ) {
			$bp = self::stored_file( self::vault_path(), $leg[ $size_key ]['block'] );
			if ( ! $bp ) {
				return null;
			}
			if ( file_exists( $bp ) ) {
				return array( file_get_contents( $bp ), $leg[ $size_key ]['key'] );
			}
		}
		return null;
	}

	/**
	 * How to serve the block for a size without loading it fully into memory.
	 *
	 * @return array|null { length:int, stream_file?:path, encode_file?:path, data?:string }
	 */
	public static function block_stream_plan( $attachment_id, $size_key ) {
		$priv = self::private_records( $attachment_id );
		if ( isset( $priv[ $size_key ] ) ) {
			$rec  = $priv[ $size_key ];
			$file = self::stored_file( self::private_dir(), $rec['path'] );
			if ( ! $file ) {
				return null;
			}
			if ( ! file_exists( $file ) ) {
				return null;
			}
			// Blocks-at-rest: the file already IS the block — stream it straight from disk.
			if ( ! empty( $rec['key'] ) ) {
				return array( 'length' => filesize( $file ), 'stream_file' => $file );
			}
			// Move mode (raw original): stream-encode the block (main path), else in-memory.
			if ( BitSplit::is_supported() ) {
				$len = BitSplit::encode_block_length( $file );
				if ( false !== $len ) {
					return array( 'length' => $len, 'encode_file' => $file );
				}
				$data = file_get_contents( $file );
				try {
					$r = BitSplit::encode( $data );
					return array( 'length' => strlen( $r['block'] ), 'data' => $r['block'] );
				} catch ( Exception $e ) {
					return null;
				}
			}
			return null;
		}
		$leg = self::legacy_records( $attachment_id );
		if ( isset( $leg[ $size_key ] ) ) {
			$bp = self::stored_file( self::vault_path(), $leg[ $size_key ]['block'] );
			if ( ! $bp ) {
				return null;
			}
			if ( file_exists( $bp ) ) {
				return array( 'length' => filesize( $bp ), 'stream_file' => $bp );
			}
		}
		return null;
	}

	/** The key for a size, computed cheaply (head + hash sample) when possible. */
	public static function key_string( $attachment_id, $size_key ) {
		$priv = self::private_records( $attachment_id );
		if ( isset( $priv[ $size_key ] ) ) {
			$rec = $priv[ $size_key ];
			if ( ! empty( $rec['key'] ) ) {
				return $rec['key'];
			}
			$file = self::stored_file( self::private_dir(), $rec['path'] );
			if ( ! $file ) {
				return null;
			}
			if ( ! file_exists( $file ) || ! BitSplit::is_supported() ) {
				return null;
			}
			$k = BitSplit::key_for_file( $file );
			if ( false !== $k ) {
				return $k;
			}
			try {
				$r = BitSplit::encode( file_get_contents( $file ) );
				return $r['key'];
			} catch ( Exception $e ) {
				return null;
			}
		}
		$leg = self::legacy_records( $attachment_id );
		return isset( $leg[ $size_key ] ) ? $leg[ $size_key ]['key'] : null;
	}

	/** Absolute path when the private file IS the original (move mode); else null. */
	public static function original_file_path( $attachment_id, $size_key ) {
		$priv = self::private_records( $attachment_id );
		if ( isset( $priv[ $size_key ] ) && empty( $priv[ $size_key ]['key'] ) ) {
			$file = self::stored_file( self::private_dir(), $priv[ $size_key ]['path'] );
			if ( ! $file ) {
				return null;
			}
			return file_exists( $file ) ? $file : null;
		}
		return null;
	}

	/**
	 * The reconstructed original bytes for a size (admin display / restore).
	 *
	 * @return string|null
	 */
	public static function original_bytes( $attachment_id, $size_key ) {
		$priv = self::private_records( $attachment_id );
		if ( isset( $priv[ $size_key ] ) ) {
			$rec  = $priv[ $size_key ];
			$file = self::stored_file( self::private_dir(), $rec['path'] );
			if ( ! $file ) {
				return null;
			}
			if ( ! file_exists( $file ) ) {
				return null;
			}
			$raw = file_get_contents( $file );
			if ( false === $raw ) {
				return null;
			}
			if ( empty( $rec['key'] ) ) {
				return $raw; // older raw-original scheme.
			}
			if ( ! BitSplit::is_supported() ) {
				return null;
			}
			try {
				return BitSplit::decode( $raw, $rec['key'] );
			} catch ( Exception $e ) {
				return null;
			}
		}
		$leg = self::legacy_records( $attachment_id );
		if ( isset( $leg[ $size_key ] ) && BitSplit::is_supported() ) {
			$block_path = self::stored_file( self::vault_path(), $leg[ $size_key ]['block'] );
			if ( ! $block_path ) {
				return null;
			}
			if ( file_exists( $block_path ) ) {
				$block = file_get_contents( $block_path );
				try {
					return BitSplit::decode( $block, $leg[ $size_key ]['key'] );
				} catch ( Exception $e ) {
					return null;
				}
			}
		}
		return null;
	}

	/** Count of currently protected supported attachments. */
	public static function protected_count() {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => self::supported_mime_prefixes(),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$total     = count( $ids );
		$protected = 0;
		foreach ( $ids as $id ) {
			if ( self::is_protected( $id ) ) {
				$protected++;
			}
		}
		return array( 'protected' => $protected, 'total' => $total );
	}

	// -----------------------------------------------------------------
	// Reversibility - move private originals back to the public web root
	// -----------------------------------------------------------------

	/**
	 * Restore one attachment: decode each private block back to the original file
	 * at its normal public path, then drop the private storage.
	 *
	 * @return bool True if it was protected and is now restored.
	 */
	public static function restore_attachment( $attachment_id ) {
		$records = self::private_records( $attachment_id );
		if ( ! $records ) {
			return false;
		}
		$full_path = get_attached_file( $attachment_id );
		$base_dir  = $full_path ? trailingslashit( dirname( $full_path ) ) : '';
		$priv_dir  = trailingslashit( self::private_dir() );

		foreach ( $records as $size_name => $rec ) {
			$src = self::stored_file( $priv_dir, $rec['path'] );
			if ( ! $src ) {
				continue;
			}
			if ( ! file_exists( $src ) ) {
				continue;
			}
			$dest = ( 'full' === $size_name && $full_path ) ? $full_path : self::stored_file( $base_dir, isset( $rec['name'] ) ? $rec['name'] : '' );
			if ( ! $dest ) {
				continue;
			}
			$uploads = wp_get_upload_dir();
			$root    = realpath( $uploads['basedir'] );
			$parent  = realpath( dirname( $dest ) );
			if ( ! $root || ! $parent || 0 !== strpos( trailingslashit( $parent ), trailingslashit( $root ) ) ) {
				continue;
			}
			$bytes = self::original_bytes( $attachment_id, $size_name );
			if ( null === $bytes ) {
				continue;
			}
			if ( false !== file_put_contents( $dest, $bytes ) ) {
				@unlink( $src );
			}
		}
		delete_post_meta( $attachment_id, self::PRIVATE_META );
		return true;
	}

	/**
	 * Restore protected attachments of selected MIME types.
	 *
	 * @param array $mime_types MIME type prefixes accepted by WP_Query.
	 * @return int Number restored.
	 */
	public static function restore_media_types( $mime_types ) {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => $mime_types,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$count = 0;
		foreach ( $ids as $id ) {
			if ( self::restore_attachment( $id ) ) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * Restore every protected attachment back to normal files.
	 *
	 * @return int Number restored.
	 */
	public static function restore_all() {
		return self::restore_media_types( self::supported_mime_prefixes() );
	}

	// -----------------------------------------------------------------
	// Backup - a downloadable manifest of the keys (kept off the server)
	// -----------------------------------------------------------------

	/**
	 * Build a backup manifest from the database. Contains the keys, so it is only
	 * ever sent as a download - never written into the web-accessible folder.
	 */
	public static function export_manifest() {
		$ids  = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => self::supported_mime_prefixes(),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$data = array(
			'version'      => 2,
			'generated_at' => gmdate( 'c' ),
			'site'         => home_url(),
			'entries'      => array(),
		);
		foreach ( $ids as $id ) {
			$rec = self::private_records( $id );
			if ( ! $rec ) {
				continue;
			}
			$data['entries'][ (string) $id ] = array(
				'attached_file' => get_post_meta( $id, '_wp_attached_file', true ),
				'title'         => get_the_title( $id ),
				'sizes'         => $rec,
			);
		}
		return wp_json_encode( $data, JSON_PRETTY_PRINT );
	}

	/**
	 * Restore the DB mapping (postmeta) from an exported backup - the recovery
	 * path after part of the database is lost. Verifies each block by decoding it
	 * with its key and comparing the original hash.
	 *
	 * @param array $data Imported backup data.
	 * @return array {restored:int, missing:int, mismatched:int}
	 */
	public static function rebuild_from_manifest( $data ) {
		$restored   = 0;
		$missing    = 0;
		$mismatched = 0;
		$priv_dir   = trailingslashit( self::private_dir() );

		if ( empty( $data['entries'] ) || ! is_array( $data['entries'] ) ) {
			return compact( 'restored', 'missing', 'mismatched' );
		}

		foreach ( $data['entries'] as $attachment_id => $entry ) {
			$attachment_id = absint( $attachment_id );
			if ( ! $attachment_id || empty( $entry['sizes'] ) || ! is_array( $entry['sizes'] ) ) {
				continue;
			}
			$valid = array();
			foreach ( $entry['sizes'] as $size => $rec ) {
				if ( ! is_array( $rec ) || empty( $rec['path'] ) ) {
					continue;
				}
				$file = self::stored_file( $priv_dir, $rec['path'] );
				if ( ! $file ) {
					$mismatched++;
					continue;
				}
				if ( ! file_exists( $file ) ) {
					$missing++;
					continue;
				}
				// Integrity: the block + key must decode to the recorded hash.
				if ( ! empty( $rec['key'] ) && ! empty( $rec['sha256'] ) && BitSplit::is_supported() ) {
					$matches = true;
					try {
						$orig = BitSplit::decode( file_get_contents( $file ), $rec['key'] );
						if ( hash( 'sha256', $orig ) !== $rec['sha256'] ) {
							$mismatched++;
							$matches = false;
						}
					} catch ( Exception $e ) {
						$mismatched++;
						$matches = false;
					}
					if ( ! $matches ) {
						continue;
					}
				}
				$valid[ $size ] = array(
					'path'   => $rec['path'],
					'key'    => isset( $rec['key'] ) ? $rec['key'] : '',
					'mime'   => isset( $rec['mime'] ) ? $rec['mime'] : '',
					'name'   => isset( $rec['name'] ) ? $rec['name'] : '',
					'sha256' => isset( $rec['sha256'] ) ? $rec['sha256'] : '',
				);
			}
			if ( $valid && get_post( $attachment_id ) ) {
				update_post_meta( $attachment_id, self::PRIVATE_META, $valid );
				$restored++;
			}
		}
		return compact( 'restored', 'missing', 'mismatched' );
	}

	// -----------------------------------------------------------------
	// Cleanup
	// -----------------------------------------------------------------

	public static function on_delete( $attachment_id ) {
		$priv = self::private_records( $attachment_id );
		foreach ( $priv as $rec ) {
			if ( ! empty( $rec['path'] ) ) {
				$file = self::stored_file( self::private_dir(), $rec['path'] );
				if ( $file ) {
					@unlink( $file );
				}
			}
		}
		delete_post_meta( $attachment_id, self::PRIVATE_META );

		$leg = self::legacy_records( $attachment_id );
		foreach ( $leg as $rec ) {
			if ( ! empty( $rec['block'] ) ) {
				$file = self::stored_file( self::vault_path(), $rec['block'] );
				if ( $file ) {
					@unlink( $file );
				}
			}
		}
		delete_post_meta( $attachment_id, self::META_KEY );
	}
}
