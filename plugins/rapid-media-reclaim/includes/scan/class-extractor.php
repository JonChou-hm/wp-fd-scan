<?php
/**
 * Evidence extraction without database access.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extractor service.
 *
 * Every top-level extraction runs under one shared work budget (values visited,
 * bytes inspected, unique evidence records, nested decodes and nesting depth).
 * Shared or cyclic decoded graphs, deep nesting and decode bombs exhaust that
 * budget; the result then reports why it is incomplete instead of looking fully
 * checked. See docs/EXTRACTION-LIMITS.md.
 */
final class Extractor {
	/** Values (arrays and scalars) visited per extraction, at most. */
	const MAX_NODES = 1000000;
	/** Scalar and decoded bytes inspected per extraction, at most. */
	const MAX_BYTES = 16777216;
	/** Unique evidence records per extraction. */
	const MAX_REFS = 50000;
	/** Nested JSON/serialized decodes per extraction. */
	const MAX_DECODES = 20000;
	/** Nesting levels, including decoded strings and nested blocks. */
	const MAX_DEPTH = 40;
	/** Largest single string that is decoded as JSON or serialized data. */
	const MAX_DECODE_BYTES = 4194304;
	/** Largest scalar inspected; reject before normalization or regex allocation. */
	const MAX_STRING_BYTES = 4194304;
	/**
	 * Raw string input amplification: inspected bytes may not exceed this multiple
	 * of the top-level string length (plus a small floor). Nested encodings re-read
	 * their substrings, so a few nesting levels fit; aliased large strings do not.
	 */
	const AMPLIFICATION = 8;
	/**
	 * Visited values per raw input byte. Unaliased JSON needs at least two bytes per
	 * value and serialized data four, even across several nesting levels; alias
	 * fan-out needs almost none.
	 */
	const NODE_AMPLIFICATION = 2;
	/** Work floor for tiny string inputs. */
	const FLOOR = 1024;
	/** Short scalars are read once per extraction for each key and context. */
	const MEMO_BYTES = 512;

	/**
	 * Walk structured content and return unresolved evidence.
	 *
	 * Compatibility wrapper: the evidence may be partial. Callers that decide whether
	 * media is unused or that verify a rewrite must use extract_result() instead.
	 *
	 * @param mixed  $value Value.
	 * @param string $key Key.
	 * @param string $context Context.
	 * @param int    $depth Depth.
	 * @return array Result.
	 */
	public static function extract( $value, string $key = '', string $context = '', int $depth = 0 ): array {
		$budget = self::budget();
		return self::run( $value, $key, $context, max( 0, $depth ), $budget )['refs'];
	}

	/**
	 * Walk structured content under a bounded budget and say whether it was complete.
	 *
	 * @param mixed      $value Stored value.
	 * @param string     $key Field key.
	 * @param string     $context Evidence context.
	 * @param array|null $budget Optional shared budget from budget(); a fresh one when null.
	 * @return array `refs`, `complete` (bool), `issues` (reason => count) and `work` counters.
	 */
	public static function extract_result( $value, string $key = '', string $context = '', ?array &$budget = null ): array {
		if ( null === $budget ) {
			$budget = self::budget();
		}
		return self::run( $value, $key, $context, 0, $budget );
	}

	/**
	 * Create a budget that several extractions of one source record can share.
	 *
	 * Limits can only be lowered (for tests and stricter callers); values above the
	 * built-in maxima, non-integers and values below one are clamped.
	 *
	 * `source_bytes` is the raw length of the stored record the shared budget reads;
	 * it applies the raw-input amplification limit to already decoded values too.
	 *
	 * @param array $limits Optional `nodes`, `bytes`, `refs`, `decodes`, `depth`, `source_bytes`.
	 * @return array Budget state.
	 */
	public static function budget( array $limits = array() ): array {
		if ( isset( $limits['source_bytes'] ) && is_int( $limits['source_bytes'] ) ) {
			$raw  = max( 0, min( self::MAX_BYTES, $limits['source_bytes'] ) );
			$work = array(
				'nodes' => self::NODE_AMPLIFICATION * $raw + self::FLOOR,
				'bytes' => self::AMPLIFICATION * $raw + self::FLOOR,
			);
			foreach ( $work as $name => $cap ) {
				$limits[ $name ] = isset( $limits[ $name ] ) && is_int( $limits[ $name ] ) ? min( $cap, $limits[ $name ] ) : $cap;
			}
		}
		$max = array(
			'nodes'   => self::MAX_NODES,
			'bytes'   => self::MAX_BYTES,
			'refs'    => self::MAX_REFS,
			'decodes' => self::MAX_DECODES,
			'depth'   => self::MAX_DEPTH,
		);
		foreach ( $max as $name => $ceiling ) {
			if ( isset( $limits[ $name ] ) && is_int( $limits[ $name ] ) ) {
				$max[ $name ] = max( 1, min( $ceiling, $limits[ $name ] ) );
			}
		}
		$base_path = '/wp-content/uploads/';
		if ( function_exists( 'wp_upload_dir' ) ) {
			$uploads   = wp_upload_dir();
			$base_path = rtrim( (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ), '/' ) . '/';
		}
		return array(
			'max'       => $max,
			'nodes'     => 0,
			'bytes'     => 0,
			'refs'      => 0,
			'decodes'   => 0,
			'objects'   => 0,
			'issues'    => array(),
			'stop'      => false,
			'cap'       => null,
			'base_path' => $base_path,
		);
	}

	/**
	 * Run one top-level extraction against a (possibly shared) budget.
	 *
	 * @param mixed  $value Stored value.
	 * @param string $key Field key.
	 * @param string $context Evidence context.
	 * @param int    $depth Starting depth.
	 * @param array  $budget Budget state.
	 * @return array Result.
	 */
	private static function run( $value, string $key, string $context, int $depth, array &$budget ): array {
		$before = $budget['issues'];
		$used   = array(
			'nodes'   => $budget['nodes'],
			'bytes'   => $budget['bytes'],
			'objects' => $budget['objects'],
		);
		// A short raw string cannot legitimately expand into a huge graph.
		$cap = null;
		if ( is_string( $value ) ) {
			$cap = array(
				'nodes' => $budget['nodes'] + self::NODE_AMPLIFICATION * strlen( $value ) + self::FLOOR,
				'bytes' => $budget['bytes'] + self::AMPLIFICATION * strlen( $value ) + self::FLOOR,
			);
		}
		$saved         = $budget['cap'];
		$budget['cap'] = $cap;
		$out           = array();
		$seen          = array();
		if ( $budget['stop'] ) {
			self::issue( $budget, 'extractor_budget_exhausted' );
		} else {
			self::collect( $value, $key, $context, $depth, $budget, $out, $seen );
		}
		$budget['cap'] = $saved;
		$issues        = array();
		foreach ( $budget['issues'] as $reason => $count ) {
			$delta = $count - (int) ( $before[ $reason ] ?? 0 );
			if ( $delta > 0 ) {
				$issues[ $reason ] = $delta;
			}
		}
		return array(
			'refs'     => $out,
			'complete' => ! $issues,
			'issues'   => $issues,
			'work'     => array(
				'nodes'   => $budget['nodes'] - $used['nodes'],
				'bytes'   => $budget['bytes'] - $used['bytes'],
				'refs'    => count( $out ),
				'objects' => $budget['objects'] - $used['objects'],
			),
		);
	}

	/**
	 * Record an incomplete-extraction reason. Exhausted budgets stop all later work.
	 *
	 * @param array  $budget Budget state.
	 * @param string $reason Machine reason constant.
	 * @param bool   $stop Whether the shared budget is exhausted.
	 */
	private static function issue( array &$budget, string $reason, bool $stop = false ): void {
		$budget['issues'][ $reason ] = (int) ( $budget['issues'][ $reason ] ?? 0 ) + 1;
		if ( $stop ) {
			$budget['stop'] = true;
		}
	}

	/**
	 * Charge visited values and inspected bytes; false once a limit is exceeded.
	 *
	 * @param array $budget Budget state.
	 * @param int   $nodes Values.
	 * @param int   $bytes Bytes.
	 * @return bool Whether work may continue.
	 */
	private static function charge( array &$budget, int $nodes, int $bytes ): bool {
		$budget['nodes'] += $nodes;
		$budget['bytes'] += $bytes;
		$cap              = $budget['cap'];
		if ( $budget['nodes'] > $budget['max']['nodes'] || ( $cap && $budget['nodes'] > $cap['nodes'] ) ) {
			self::issue( $budget, 'extractor_node_limit', true );
			return false;
		}
		if ( $budget['bytes'] > $budget['max']['bytes'] || ( $cap && $budget['bytes'] > $cap['bytes'] ) ) {
			self::issue( $budget, 'extractor_byte_limit', true );
			return false;
		}
		return true;
	}

	/**
	 * Append evidence without copying the growing result for every nested value.
	 *
	 * @param mixed  $value Stored value.
	 * @param string $key Field key.
	 * @param string $context Evidence context.
	 * @param int    $depth Recursion depth.
	 * @param array  $budget Shared budget.
	 * @param array  $out Evidence accumulator.
	 * @param array  $seen Evidence already in $out.
	 */
	private static function collect( $value, string $key, string $context, int $depth, array &$budget, array &$out, array &$seen ): void {
		if ( $budget['stop'] ) {
			return;
		}
		if ( $depth > $budget['max']['depth'] ) {
			// Deep or self-referencing data is never silently truncated.
			self::issue( $budget, 'extractor_depth_limit' );
			return;
		}
		if ( is_object( $value ) ) {
			// Objects are never hydrated or walked. Their unread properties are a gap;
			// builder adapters must normalize supported formats before the generic walk.
			++$budget['objects'];
			self::issue( $budget, 'extractor_object_unread' );
			return;
		}
		if ( is_array( $value ) ) {
			if ( ! self::charge( $budget, 1 + count( $value ), 0 ) ) {
				return;
			}
			// Each child is charged above and again when visited; refund the pre-charge.
			$budget['nodes'] -= count( $value );
			$paired           = isset( $value['url'] ) || isset( $value['src'] );
			foreach ( $value as $k => $v ) {
				if ( $budget['stop'] ) {
					return;
				}
				if ( ! self::charge( $budget, 0, strlen( (string) $k ) ) ) {
					return;
				}
				$child_key = is_int( $k ) ? $key : (string) $k;
				if ( 'id' === $child_key && $paired && self::is_upload_url( (string) ( is_scalar( $value['url'] ?? null ) ? $value['url'] : ( is_scalar( $value['src'] ?? null ) ? $value['src'] : '' ) ), $budget ) ) {
					$child_key = 'attachment_id';
				}
				self::collect( $v, $child_key, $context, $depth + 1, $budget, $out, $seen );
			}
			return;
		}
		if ( ! is_scalar( $value ) ) {
			return;
		}
		$raw = (string) $value;
		$cap = $budget['cap'];
		if ( strlen( $raw ) > self::MAX_STRING_BYTES || strlen( $raw ) > $budget['max']['bytes'] - $budget['bytes'] || ( $cap && strlen( $raw ) > $cap['bytes'] - $budget['bytes'] ) ) {
			self::issue( $budget, 'extractor_byte_limit', true );
			return;
		}
		$s = str_replace( '\\/', '/', $raw );
		if ( strlen( $raw ) <= self::MEMO_BYTES ) {
			// Aliases revisit identical scalars: their evidence is already in $out.
			$memo = "\0" . $key . "\0" . $context . "\0" . ( is_string( $value ) ? 's' : 'o' ) . $raw;
			if ( isset( $seen[ $memo ] ) ) {
				self::charge( $budget, 1, 0 );
				return;
			}
			$seen[ $memo ] = true;
		}
		if ( ! self::charge( $budget, 1, strlen( $s ) ) ) {
			return;
		}
		$strong = (bool) preg_match( '/^(attachment_?id|image_?id|media_?id|backgroundMediaId|background_image_id|photo_id|photo|bg_image|thumbnail_id|_thumbnail_id|custom_logo|logo|site_icon|woocommerce_placeholder_image|ids|images|_product_image_gallery)$/i', $key );
		if ( ( $strong || 'id' === $key ) && preg_match( '/^\d+(?:\s*,\s*\d+)*$/', $s ) ) {
			foreach ( explode( ',', $s ) as $id ) {
				self::add( $budget, $out, $seen, (int) $id, $strong ? 'strong' : 'weak', 'id', $context );
			}
		}
		if ( strlen( $s ) < 2 ) {
			return;
		}
		// PHP serialization counts original bytes, including JSON's escaped slashes.
		$decoded = self::decode( $raw, $depth, $budget );
		if ( $budget['stop'] ) {
			return;
		}
		if ( null !== $decoded && $decoded !== $value ) {
			self::collect( $decoded, $key, $context, $depth + 1, $budget, $out, $seen );
			return;
		}
		$base_path = $budget['base_path'];
		$pattern   = '~(?:https?://|//)[^\s<>"\'()]+|(?<![a-zA-Z0-9_.%-])uploads/[^\s<>"\'()]+|' . preg_quote( $base_path, '~' ) . '[^\s<>"\'()]+|(?<![\w/])\d{4}/\d{2}/[^\s<>"\'()]+~i';
		$text      = html_entity_decode( $s, ENT_QUOTES, 'UTF-8' );
		if ( self::matches( $pattern, $text, $m, $budget ) ) {
			foreach ( $m[0] as $url ) {
				self::add( $budget, $out, $seen, rtrim( $url, ',;]' ), 'strong', 'url', $context );
				// The literal uploads marker avoids scanning an arbitrary prefix at
				// every character. Retain both interpretations for ambiguous relative
				// paths so an actual uploads/uploads directory is still protected.
				if ( 0 === stripos( $url, 'uploads/' ) ) {
					self::add( $budget, $out, $seen, rtrim( rtrim( $base_path, '/' ) . '/' . substr( $url, 8 ), ',;]' ), 'strong', 'url', $context );
				}
			}
		}
		if ( self::matches( '/wp-image-(\d+)/', $s, $m, $budget ) ) {
			foreach ( $m[1] as $id ) {
				self::add( $budget, $out, $seen, (int) $id, 'strong', 'id', $context );
			}
		}
		if ( self::matches( '/\[(gallery|playlist|vc_gallery|vc_single_image|et_pb_\w+|video|audio)\b([^\]]*)\]/i', $s, $m, $budget, PREG_SET_ORDER ) ) {
			foreach ( $m as $shortcode ) {
				if ( self::matches( '/\b(ids|images|image|attachment_id)=["\']([\d, ]+)["\']/', $shortcode[2], $attrs, $budget, PREG_SET_ORDER ) ) {
					foreach ( $attrs as $attr ) {
						foreach ( explode( ',', $attr[2] ) as $id ) {
							self::add( $budget, $out, $seen, (int) $id, 'strong', 'id', 'Shortcode · ' . $shortcode[1] );
						}
					}
				}
			}
		}
		if ( false !== strpos( $s, '<!-- wp:' ) && function_exists( 'parse_blocks' ) ) {
			self::blocks( parse_blocks( $s ), $depth + 1, $budget, $out, $seen );
		}
		if ( self::matches( '~(?<![\w%./-])(\.*+[\w%-]++(?:\.++[\w%-]++)*\.++(?:jpe?g|png|gif|webp|avif|svg|pdf|mp4|mp3|woff2?))(?![\w])~i', $s, $m, $budget ) ) {
			foreach ( $m[1] as $name ) {
				self::add( $budget, $out, $seen, $name, 'weak', 'filename', $context );
			}
		}
	}

	/**
	 * Decode a JSON or serialized string without object hydration.
	 *
	 * @param string $s String.
	 * @param int    $depth Current depth.
	 * @param array  $budget Budget state.
	 * @return mixed Decoded value, or null when the string is not decodable data.
	 */
	private static function decode( string $s, int $depth, array &$budget ) {
		$start      = strspn( $s, " \t\n\r" );
		$json       = isset( $s[ $start ] ) && ( '[' === $s[ $start ] || '{' === $s[ $start ] );
		$serialized = (bool) preg_match( '/^(?:[asOC]:[0-9]+:|i:-?[0-9]+;|b:[01];|d:(?:[+\-]?(?:[0-9.]+(?:[eE][+\-]?[0-9]+)?|INF)|NAN);|N;)/', $s );
		if ( ! $json && ! $serialized ) {
			return null;
		}
		if ( strlen( $s ) > self::MAX_DECODE_BYTES ) {
			self::issue( $budget, 'extractor_decode_limit' );
			return null;
		}
		if ( ++$budget['decodes'] > $budget['max']['decodes'] ) {
			self::issue( $budget, 'extractor_decode_limit', true );
			return null;
		}
		// Decoded children are deeper than the string itself.
		$levels = max( 1, $budget['max']['depth'] - $depth );
		if ( $json ) {
			$decoded = json_decode( $s, true, $levels + 1 );
			if ( JSON_ERROR_DEPTH === json_last_error() ) {
				self::issue( $budget, 'extractor_depth_limit' );
				return null;
			}
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
			if ( ! $serialized ) {
				return null;
			}
		}
		// A depth refusal is followed by a generic offset notice, so error_get_last()
		// cannot tell it apart from malformed text. Watch every decoder warning instead.
		$too_deep = false;
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Scoped to one decode; restored immediately; distinguishes a depth refusal from malformed text.
		set_error_handler(
			static function ( $number, $message ) use ( &$too_deep ) {
				if ( false !== stripos( (string) $message, 'depth' ) ) {
					$too_deep = true;
				}
				return true;
			}
		);
		try {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Read existing WordPress serialized metadata with object creation disabled and bounded depth; malformed stored values are read as text.
			$decoded = unserialize(
				$s,
				array(
					'allowed_classes' => false,
					'max_depth'       => $levels + 1,
				)
			);
		} finally {
			restore_error_handler();
		}
		if ( $too_deep ) {
			self::issue( $budget, 'extractor_depth_limit' );
			return null;
		}
		if ( false === $decoded ) {
			// The recognition check above already excludes ordinary prose/CSS.
			// Every recognized serialization prefix must report a failed decode.
			if ( 'b:0;' !== $s ) {
				self::issue( $budget, 'extractor_malformed_data' );
			}
			return null;
		}
		return $decoded;
	}

	/**
	 * Run a bounded pattern; a PCRE failure is reported instead of reading as "no match".
	 *
	 * @param string $pattern Pattern.
	 * @param string $subject Subject.
	 * @param mixed  $matches Matches.
	 * @param array  $budget Budget state.
	 * @param int    $flags Flags.
	 * @return bool Whether anything matched.
	 */
	private static function matches( string $pattern, string $subject, &$matches, array &$budget, int $flags = PREG_PATTERN_ORDER ): bool {
		$matches = array();
		$found   = preg_match_all( $pattern, $subject, $matches, $flags );
		if ( false === $found ) {
			self::issue( $budget, 'extractor_pattern_error' );
			return false;
		}
		return $found > 0;
	}

	/**
	 * Recognize an uploads URL without trusting its host.
	 *
	 * @param string $value Value.
	 * @param array  $budget Budget state with the uploads path.
	 * @return bool Result.
	 */
	private static function is_upload_url( string $value, array $budget ): bool {
		$value = str_replace( '\\/', '/', $value );
		return false !== strpos( $value, $budget['base_path'] ) || false !== strpos( $value, 'uploads/' );
	}

	/**
	 * Visit nested Gutenberg blocks with their block context.
	 *
	 * @param array $blocks Blocks.
	 * @param int   $depth Nesting depth.
	 * @param array $budget Shared budget.
	 * @param array $out Evidence accumulator.
	 * @param array $seen Evidence already in $out.
	 */
	private static function blocks( array $blocks, int $depth, array &$budget, array &$out, array &$seen ): void {
		if ( $depth > $budget['max']['depth'] ) {
			self::issue( $budget, 'extractor_depth_limit' );
			return;
		}
		foreach ( $blocks as $block ) {
			if ( $budget['stop'] || ! self::charge( $budget, 1, 0 ) ) {
				return;
			}
			$name = (string) ( $block['blockName'] ?? '' );
			self::collect( $block['attrs'] ?? array(), '', 'Gutenberg · ' . $name, $depth + 1, $budget, $out, $seen );
			self::blocks( $block['innerBlocks'] ?? array(), $depth + 1, $budget, $out, $seen );
			if ( isset( $block['attrs']['id'] ) && is_scalar( $block['attrs']['id'] ) ) {
				self::add( $budget, $out, $seen, (int) $block['attrs']['id'], 'strong', 'id', 'Gutenberg · ' . $name );
			}
		}
	}

	/**
	 * Add one unique unresolved evidence record within the evidence budget.
	 *
	 * @param array  $budget Budget state.
	 * @param array  $out Evidence accumulator.
	 * @param array  $seen Evidence already in $out.
	 * @param mixed  $value Value.
	 * @param string $strength Strength.
	 * @param string $type Type.
	 * @param string $context Context.
	 */
	private static function add( array &$budget, array &$out, array &$seen, $value, string $strength, string $type, string $context ): void {
		if ( $budget['stop'] ) {
			return;
		}
		$id = $strength . '|' . $type . '|' . $context . '|' . ( is_int( $value ) ? 'i' : 's' ) . $value;
		if ( isset( $seen[ $id ] ) ) {
			return;
		}
		if ( ++$budget['refs'] > $budget['max']['refs'] ) {
			self::issue( $budget, 'extractor_reference_limit', true );
			return;
		}
		$seen[ $id ] = true;
		$out[]       = array(
			'value'      => $value,
			'strength'   => $strength,
			'match_type' => $type,
			'context'    => $context,
		);
	}
}
