<?php
/**
 * Allowlisted recovery reconstruction data. Archive envelopes alone grant no trust.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Strict validation is shared by export and import, independently of ZIP inspection. */
final class Recovery_Format {
	const SITE = 'safe_media_cleaner_recovery_site';

	/** Return the durable site identity, creating it only for an export. */
	public static function site(): string {
		$id = get_option( self::SITE, '' );
		if ( '' === $id ) {
			add_option( self::SITE, bin2hex( random_bytes( 16 ) ), '', false );
			$id = get_option( self::SITE, '' );
		}
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			self::reject();
		}
		return $id;
	}

	/**
	 * Read core metadata without instantiating stored PHP objects.
	 *
	 * @param int    $id Attachment ID.
	 * @param string $key Allowlisted core key.
	 * @return mixed Plain bounded metadata, or empty string when absent.
	 */
	public static function meta( int $id, string $key ) {
		global $wpdb;
		$rows  = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s AND LENGTH(meta_value)<=%d LIMIT 2", $id, $key, 1048576 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded current attachment identity, not a cached user-controlled object.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s", $id, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Detect duplicates and oversized rows without hydrating them.
		if ( $wpdb->last_error || count( $rows ) !== (int) $count || 1 < count( $rows ) ) {
			self::reject();
		}
		if ( ! $rows ) {
			return '';
		}
		$value = $rows[0];
		if ( is_serialized( $value ) ) {
			$value = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Core metadata must never instantiate objects.
		}
		$nodes = 0;
		self::tree( $value, $nodes );
		return $value;
	}

	/**
	 * Read optional edit backups as an array.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function backups( int $id ): array {
		$value = self::meta( $id, '_wp_attachment_backup_sizes' );
		if ( '' === $value || false === $value ) {
			return array();
		}
		if ( ! is_array( $value ) ) {
			self::reject();
		}
		return $value;
	}

	/**
	 * Snapshot only attachment fields which are safe to reconstruct.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function post( int $id ): array {
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type || 'inherit' !== $post->post_status ) {
			self::reject();
		}
		$out = array();
		foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_date', 'post_date_gmt', 'post_mime_type', 'guid' ) as $key ) {
			$out[ $key ] = $post->$key;
		}
		// Associations are validated separately through the versioned context contract.
		return $out;
	}

	/**
	 * Snapshot bounded original associations without granting archive identities authority.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function context( int $id ): array {
		$post   = get_post( $id );
		$author = $post ? get_userdata( (int) $post->post_author ) : false;
		$alt    = self::meta( $id, '_wp_attachment_image_alt' );
		if ( ! $post || ! is_string( $alt ) || strlen( $alt ) > 4096 || false !== strpos( $alt, "\0" ) ) {
			self::reject();
		}
		$parent = null;
		if ( $post->post_parent ) {
			clean_post_cache( (int) $post->post_parent );
			$parent = get_post( (int) $post->post_parent );
		}
		return array(
			'author_id'    => (int) $post->post_author,
			'author_login' => $author ? $author->user_login : '',
			'parent_id'    => (int) $post->post_parent,
			'parent'       => $parent ? self::parent_identity( $parent ) : ( $post->post_parent ? str_repeat( '0', 64 ) : '' ),
			'alt'          => $alt,
		);
	}

	/**
	 * Bounded identity/status context; content and arbitrary metadata are never copied.
	 *
	 * @param \WP_Post $context_post Existing parent.
	 */
	private static function parent_identity( \WP_Post $context_post ): string {
		$values = array();
		foreach ( array( 'ID', 'guid', 'post_type', 'post_status', 'post_author', 'post_parent', 'post_title', 'post_date', 'post_date_gmt', 'post_modified', 'post_modified_gmt', 'post_password' ) as $field ) {
			$value = (string) $context_post->$field;
			if ( strlen( $value ) > 4096 ) {
				self::reject();
			}
			$values[] = $value;
		}
		return hash( 'sha256', wp_json_encode( $values ) );
	}

	/**
	 * Compare live identities and permissions; never recreate or modify a parent/user.
	 *
	 * @param array $context Validated archived context.
	 */
	public static function context_matches( array $context ): bool {
		clean_user_cache( $context['author_id'] );
		$author = get_userdata( $context['author_id'] );
		if ( ! $author || $author->user_login !== $context['author_login'] || ( get_current_user_id() !== $context['author_id'] && ! current_user_can( 'edit_user', $context['author_id'] ) ) ) {
			return false;
		}
		if ( ! $context['parent_id'] ) {
			return true;
		}
		clean_post_cache( $context['parent_id'] );
		$parent = get_post( $context['parent_id'] );
		return $parent && 'attachment' !== $parent->post_type && current_user_can( 'edit_post', $context['parent_id'] ) && hash_equals( $context['parent'], self::parent_identity( $parent ) );
	}

	/**
	 * Validate the complete inspected plan before presenting versioned core reconstruction data.
	 *
	 * @param array $plan Inspected archive plan.
	 */
	public static function validate( array $plan ): void {
		$manifest = $plan['manifest'];
		if ( 2 <= $manifest['version'] ) {
			if ( ! self::home( $manifest['home'] ) ) {
				self::reject();
			}
		}
		$by_id = array_column( $plan['items'], null, 'attachment_id' );
		foreach ( $plan['items'] as $item ) {
			$owner = $by_id[ $item['owner_id'] ? $item['owner_id'] : $item['attachment_id'] ] ?? null;
			if ( ! $owner ) {
				self::reject();
			}
			Recovery_Archive::validate_metadata( $item['metadata'], $item['attached_file'], $owner['files'] );
			Recovery_Archive::validate_metadata( $item['backup_sizes'] ?? array(), $item['attached_file'], $owner['files'], true );
			$nodes = 0;
			self::tree( $item['metadata'], $nodes );
			self::tree( $item['backup_sizes'] ?? array(), $nodes );
			$metadata = $item['metadata'];
			if ( is_array( $metadata ) && array_diff( array_keys( $metadata ), array( 'file', 'sources', 'width', 'height', 'filesize', 'sizes', 'image_meta', 'original_image', 'thumb', 'source_image', 'animated_video', 'animated_video_poster', 'length', 'length_formatted', 'fileformat', 'dataformat', 'mime_type', 'bitrate', 'bitrate_mode', 'lossless', 'channelmode', 'channels', 'sample_rate', 'bits_per_sample', 'audio', 'video', 'created_timestamp', 'hwstring', 'rotate', 'codec', 'encoding', 'comments' ) ) ) {
				self::reject();
			}
			if ( is_array( $metadata ) ) {
				foreach ( array( 'width', 'height', 'filesize' ) as $key ) {
					if ( isset( $metadata[ $key ] ) && ( ! is_int( $metadata[ $key ] ) || $metadata[ $key ] < 0 ) ) {
						self::reject();
					}
				}
			}
			if ( 2 > $manifest['version'] ) {
				continue;
			}
			if ( 3 === $manifest['version'] ) {
				$context = $item['context'] ?? null;
				if ( ! is_array( $context ) || array_keys( $context ) !== array( 'author_id', 'author_login', 'parent_id', 'parent', 'alt' ) || ! is_int( $context['author_id'] ) || $context['author_id'] < 0 || ! is_int( $context['parent_id'] ) || $context['parent_id'] < 0 || ! is_string( $context['author_login'] ) || ! preg_match( '/^[^\x00-\x1f\x7f]{0,60}$/D', $context['author_login'] ) || ! is_string( $context['parent'] ) || ( $context['parent_id'] ? ! preg_match( '/^[a-f0-9]{64}$/D', $context['parent'] ) : '' !== $context['parent'] ) || ! is_string( $context['alt'] ) || strlen( $context['alt'] ) > 4096 || false !== strpos( $context['alt'], "\0" ) ) {
					self::reject();
				}
			}
			$post = $item['post'] ?? null;
			$keys = array( 'post_title', 'post_content', 'post_excerpt', 'post_date', 'post_date_gmt', 'post_mime_type', 'guid' );
			if ( ! is_array( $post ) || count( $post ) !== count( $keys ) || array_diff( $keys, array_keys( $post ) ) || ! array_key_exists( 'backup_sizes', $item ) || ! is_array( $item['backup_sizes'] ) ) {
				self::reject();
			}
			foreach ( $keys as $key ) {
				if ( ! is_string( $post[ $key ] ) || strlen( $post[ $key ] ) > ( 'post_content' === $key ? 65536 : 4096 ) || false !== strpos( $post[ $key ], "\0" ) ) {
					self::reject();
				}
			}
			$type = wp_check_filetype( $item['attached_file'], get_allowed_mime_types() );
			if ( empty( $type['type'] ) || $post['post_mime_type'] !== $type['type'] || ! self::home( $post['guid'] ) ) {
				self::reject();
			}
			foreach ( array( 'post_date', 'post_date_gmt' ) as $key ) {
				$date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $post[ $key ] );
				if ( ! $date || $date->format( 'Y-m-d H:i:s' ) !== $post[ $key ] ) {
					self::reject();
				}
			}
			if ( wp_kses_post( $post['post_content'] ) !== $post['post_content'] || wp_kses_post( $post['post_excerpt'] ) !== $post['post_excerpt'] || wp_strip_all_tags( $post['post_title'] ) !== $post['post_title'] ) {
				self::reject();
			}
		}
	}

	/**
	 * A configured HTTP(S) URL without credentials or control characters.
	 *
	 * @param mixed $url URL.
	 */
	public static function home( $url ): bool {
		if ( ! is_string( $url ) || strlen( $url ) > 2048 || preg_match( '/[\x00-\x20\\\\]/', $url ) ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		return is_array( $parts ) && in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) && ! empty( $parts['host'] ) && ! isset( $parts['user'], $parts['pass'] ) && ! isset( $parts['user'] ) && ! isset( $parts['fragment'] );
	}

	/**
	 * Bound decoded metadata and reject objects, references/cycles and oversized strings.
	 *
	 * @param mixed $value Plain metadata.
	 * @param int   $nodes Shared work counter.
	 * @param int   $depth Nesting depth.
	 */
	private static function tree( $value, int &$nodes, int $depth = 0 ): void {
		if ( ++$nodes > 10000 || $depth > 16 || is_object( $value ) || is_resource( $value ) || ( is_string( $value ) && strlen( $value ) > 65536 ) || ( is_float( $value ) && ! is_finite( $value ) ) ) {
			self::reject();
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $child ) {
				if ( strlen( (string) $key ) > 191 ) {
					self::reject();
				}
				self::tree( $child, $nodes, $depth + 1 );
			}
		}
	}

	/**
	 * Fail without disclosing server data.
	 *
	 * @throws \RuntimeException Unsupported reconstruction data.
	 */
	private static function reject(): void {
		throw new \RuntimeException( __( 'This backup contains unsupported attachment fields or metadata. No recovery changes were made.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped or REST encoded at presentation.
	}
}
