<?php
/**
 * Guarded full-page cache-entry encoding.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

use JsonException;

/**
 * Encodes and validates Basil's version-one private cache-file format.
 */
final class CacheEntryCodec {

	public const FORMAT_VERSION = 1;
	public const GUARD          = "<?php exit; __halt_compiler();\n";
	public const MAX_FILE_BYTES = 10489912;

	private const HEADER_PREFIX      = 'BASIL-CACHE:1:';
	private const LENGTH_DIGITS      = 10;
	private const MAX_METADATA_BYTES = 4096;
	private const MAX_BODY_BYTES     = 10485760;
	private const MAX_BROWSER_TTL    = 31536000;

	/**
	 * Encode one validated entry into self-contained file bytes.
	 *
	 * @param CacheEntry $entry Full-page entry.
	 * @throws CacheEntryException When the entry is invalid or cannot be encoded.
	 */
	public function encode( CacheEntry $entry ): string {
		$this->validate_entry( $entry );

		$metadata = array(
			'format_version' => self::FORMAT_VERSION,
			'key_digest'     => $entry->key_digest,
			'created_at'     => $entry->created_at,
			'expires_at'     => $entry->expires_at,
			'browser_ttl'    => $entry->browser_ttl,
			'content_type'   => $entry->content_type,
			'etag'           => $entry->etag,
			'rule_id'        => $entry->rule_id,
			'body_length'    => strlen( $entry->html ),
		);

		$json = wp_json_encode(
			$metadata,
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		if ( false === $json ) {
			$this->fail( 'metadata_encoding_failed' );
		}

		$metadata_length = strlen( $json );
		if ( self::MAX_METADATA_BYTES < $metadata_length ) {
			$this->fail( 'metadata_too_large' );
		}

		$header = self::HEADER_PREFIX
			. str_pad( (string) $metadata_length, self::LENGTH_DIGITS, '0', STR_PAD_LEFT )
			. "\n";

		return self::GUARD . $header . $json . $entry->html;
	}

	/**
	 * Decode and validate complete entry-file bytes.
	 *
	 * @param string $bytes Complete file bytes.
	 * @throws CacheEntryException When the file is corrupt or incompatible.
	 */
	public function decode( string $bytes ): CacheEntry {
		if ( self::MAX_FILE_BYTES < strlen( $bytes ) ) {
			$this->fail( 'entry_too_large' );
		}

		$guard_length  = strlen( self::GUARD );
		$header_length = strlen( self::HEADER_PREFIX ) + self::LENGTH_DIGITS + 1;
		if ( ! str_starts_with( $bytes, self::GUARD ) ) {
			$this->fail( 'invalid_guard' );
		}

		$header = substr( $bytes, $guard_length, $header_length );
		if (
			strlen( $header ) !== $header_length
			|| ! str_starts_with( $header, self::HEADER_PREFIX )
			|| "\n" !== substr( $header, -1 )
		) {
			$this->fail( 'invalid_header' );
		}

		$length_text = substr( $header, strlen( self::HEADER_PREFIX ), self::LENGTH_DIGITS );
		if ( ! ctype_digit( $length_text ) ) {
			$this->fail( 'invalid_metadata_length' );
		}

		$metadata_length = (int) $length_text;
		if ( 1 > $metadata_length || self::MAX_METADATA_BYTES < $metadata_length ) {
			$this->fail( 'invalid_metadata_length' );
		}

		$metadata_offset = $guard_length + $header_length;
		$body_offset     = $metadata_offset + $metadata_length;
		if ( strlen( $bytes ) < $body_offset ) {
			$this->fail( 'truncated_metadata' );
		}

		$json = substr( $bytes, $metadata_offset, $metadata_length );
		try {
			$metadata = json_decode( $json, true, 16, JSON_THROW_ON_ERROR );
		} catch ( JsonException ) {
			$this->fail( 'invalid_metadata' );
		}

		if ( ! is_array( $metadata ) || array_is_list( $metadata ) ) {
			$this->fail( 'invalid_metadata' );
		}

		$expected_keys = array(
			'format_version',
			'key_digest',
			'created_at',
			'expires_at',
			'browser_ttl',
			'content_type',
			'etag',
			'rule_id',
			'body_length',
		);
		if (
			count( $expected_keys ) !== count( $metadata )
			|| array() !== array_diff( array_keys( $metadata ), $expected_keys )
		) {
			$this->fail( 'invalid_metadata_shape' );
		}

		if (
			! is_int( $metadata['format_version'] ?? null )
			|| ! is_string( $metadata['key_digest'] ?? null )
			|| ! is_int( $metadata['created_at'] ?? null )
			|| ! (
				is_int( $metadata['expires_at'] ?? null )
				|| null === ( $metadata['expires_at'] ?? null )
			)
			|| ! is_int( $metadata['browser_ttl'] ?? null )
			|| ! is_string( $metadata['content_type'] ?? null )
			|| ! is_string( $metadata['etag'] ?? null )
			|| ! is_string( $metadata['rule_id'] ?? null )
			|| ! is_int( $metadata['body_length'] ?? null )
		) {
			$this->fail( 'invalid_metadata_types' );
		}

		$html = substr( $bytes, $body_offset );
		if ( strlen( $html ) !== $metadata['body_length'] ) {
			$this->fail( 'invalid_body_length' );
		}

		if ( self::FORMAT_VERSION !== $metadata['format_version'] ) {
			$this->fail( 'unknown_format_version' );
		}

		$entry = new CacheEntry(
			$metadata['key_digest'],
			$metadata['created_at'],
			$metadata['expires_at'],
			$metadata['browser_ttl'],
			$metadata['content_type'],
			$metadata['etag'],
			$metadata['rule_id'],
			$html
		);
		$this->validate_entry( $entry );

		return $entry;
	}

	/**
	 * Validate metadata relationships and content integrity.
	 *
	 * @param CacheEntry $entry Full-page entry.
	 * @throws CacheEntryException When any field is invalid.
	 */
	private function validate_entry( CacheEntry $entry ): void {
		if ( 1 !== preg_match( '/\A[0-9a-f]{64}\z/D', $entry->key_digest ) ) {
			$this->fail( 'invalid_key_digest' );
		}

		if (
			0 > $entry->created_at
			|| ( null !== $entry->expires_at && $entry->created_at >= $entry->expires_at )
			|| 0 > $entry->browser_ttl
			|| self::MAX_BROWSER_TTL < $entry->browser_ttl
			|| (
				null !== $entry->expires_at
				&& $entry->browser_ttl > $entry->expires_at - $entry->created_at
			)
		) {
			$this->fail( 'invalid_ttl' );
		}

		if (
			1 !== preg_match(
				'/\Atext\/html(?:\s*;\s*charset=[A-Za-z0-9._-]+)?\z/Di',
				$entry->content_type
			)
		) {
			$this->fail( 'invalid_content_type' );
		}

		if (
			1 !== preg_match(
				'/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D',
				$entry->rule_id
			)
		) {
			$this->fail( 'invalid_rule_id' );
		}

		$body_length = strlen( $entry->html );
		if ( self::MAX_BODY_BYTES < $body_length ) {
			$this->fail( 'body_too_large' );
		}

		$expected_etag = '"' . hash( 'sha256', $entry->html ) . '"';
		if ( $expected_etag !== $entry->etag ) {
			$this->fail( 'invalid_etag' );
		}
	}

	/**
	 * Stop codec work with a stable reason.
	 *
	 * @param string $reason Stable failure reason.
	 * @throws CacheEntryException Always.
	 */
	private function fail( string $reason ): never {
		$failure = CacheEntryException::for_reason( $reason );

		throw $failure;
	}
}
