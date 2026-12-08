<?php
/**
 * Computes a ContentUnit's stable `ref` — a hash of its normalized text,
 * not a positional index. Per Priority 3's own decision (already recorded
 * in the backlog before this class existed): a block path or byte offset
 * breaks on any edit ABOVE the target unit, silently re-pointing a
 * recommendation at the wrong paragraph. A content hash only changes when
 * the unit itself changes — exactly when a stale recommendation *should*
 * stop matching.
 *
 * Originally the block adapter used the block's depth-first path here
 * (matching the editor's own block-tree indexing). That was replaced with
 * this hash before Priority 3.3 (multi-keyword) could build more
 * recommendations on top of the fragile scheme — doing it after 3.3
 * shipped would have meant migrating twice.
 *
 * Deliberately NOT a cryptographic hash — collision resistance against an
 * adversary is not the requirement; content-identity within one document
 * is. FNV-1a 32-bit: fast, dependency-free, and reproducible byte-for-byte
 * in JavaScript (src/content-ref.js) without an async Web
 * Crypto call, which a synchronous editor-side lookup needs. A 32-bit
 * space is comfortably collision-free for the handful of headings/
 * paragraphs a real post has; two genuinely identical units (e.g. two
 * empty lists) do share a ref, but applying an edit to either produces the
 * same outcome, so this is harmless — and Priority 3.2's own mutation
 * safety rule (recompute ref before writing, reject on mismatch) already
 * exists as the real safeguard against a stale/ambiguous ref corrupting
 * content, independent of hash quality.
 *
 * Zero WordPress function calls, same pure-logic pattern as
 * ABDS_SEO_Keyword_Extractor.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FNV-1a 32-bit content-identity hash.
 */
class ABDS_SEO_Content_Ref {

	const FNV_OFFSET_BASIS = 0x811c9dc5;
	const FNV_PRIME        = 0x01000193;

	/**
	 * Computes the ref for a unit's normalized text.
	 *
	 * @param string $text Normalized (whitespace-collapsed, tag-stripped) unit text.
	 * @return string 'u' followed by 8 lowercase hex digits, e.g. 'u1a2b3c4d'.
	 */
	public static function of( string $text ): string {
		$hash  = self::FNV_OFFSET_BASIS;
		$bytes = strlen( $text ); // Byte length: PHP strings are raw bytes, so this walks UTF-8 code units — matching JS's TextEncoder().encode() byte-for-byte.

		for ( $i = 0; $i < $bytes; $i++ ) {
			$hash ^= ord( $text[ $i ] );
			$hash  = ( $hash * self::FNV_PRIME ) & 0xFFFFFFFF;
		}

		return 'u' . str_pad( dechex( $hash ), 8, '0', STR_PAD_LEFT );
	}
}
