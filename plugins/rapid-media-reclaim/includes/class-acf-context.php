<?php
/**
 * Live bounded ACF database definitions and hidden-key approval context.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** No definition cache, arbitrary PHP file loading or metadata object hydration. */
final class Acf_Context {
	const ROWS  = 256;
	const BYTES = 262144;

	/**
	 * An unread ACF source may have produced no reference rows at all.
	 *
	 * @param int $generation Readable scan generation.
	 * @return bool Preserve both the monotonic flag and detailed coverage gaps.
	 */
	public static function incomplete( int $generation ): bool {
		if ( get_option( 'safe_media_cleaner_adapter_gap_' . $generation . '_acf', false ) ) {
			return true;
		}
		$coverage = get_option( 'safe_media_cleaner_adapter_coverage_' . $generation, array() );
		return ! is_array( $coverage ) || ! empty( $coverage['acf']['issues'] );
	}

	/**
	 * A companion's presence must prevent a generic writer bypass, even if corrupt.
	 *
	 * @param int    $id Post ID.
	 * @param string $key Actual metadata key.
	 */
	public static function companion( int $id, string $key ): bool {
		$source = Merge::source( $id, '_' . $key );
		return 'merge_source_missing' !== $source['issue'];
	}

	/**
	 * Capture the database catalog plus all storage ancestry and companion bytes.
	 * Local registrations use the reader's source API, but cannot authorize this version.
	 *
	 * @param int    $id Post ID.
	 * @param string $key Actual storage key.
	 * @return array Immutable context, included in digest and journal.
	 * @throws \RuntimeException Unsupported or untrustworthy definition/storage.
	 */
	public static function capture( int $id, string $key ): array {
		$hidden = self::metadata( $id, '_' . $key );
		if ( ! is_string( $hidden ) || ! preg_match( '/^field_[a-zA-Z0-9_-]+$/D', $hidden ) ) {
			throw new \RuntimeException( 'acf_missing_field_key' );
		}
		$catalog = self::catalog();
		$by_key  = array();
		$by_id   = array();
		$keys    = array();
		foreach ( $catalog as $row ) {
			$prefix = 'acf-field' === $row['post_type'] ? 'field_' : ( 'acf-field-group' === $row['post_type'] ? 'group_' : '' );
			if ( ! $prefix || ! preg_match( '/^' . $prefix . '[a-zA-Z0-9_-]+$/D', $row['post_name'] ) ) {
				throw new \RuntimeException( 'acf_invalid_definition_key' );
			}
			$normalized = strtolower( $row['post_name'] );
			if ( isset( $keys[ $normalized ] ) ) {
				throw new \RuntimeException( 'acf_duplicate_definition' );
			}
			$keys[ $normalized ]         = true;
			$by_key[ $row['post_name'] ] = $row;
			$by_id[ $row['ID'] ]         = $row;
		}
		$row   = $by_key[ $hidden ] ?? null;
		$chain = array();
		$seen  = array();
		while ( $row && 'acf-field' === $row['post_type'] && ! isset( $chain[15] ) && ! isset( $seen[ $row['ID'] ] ) ) {
			$seen[ $row['ID'] ] = true;
			$chain[]            = $row;
			$row                = $by_id[ $row['post_parent'] ] ?? null;
		}
		if ( ! $row || 'acf-field-group' !== $row['post_type'] || ! $chain ) {
			throw new \RuntimeException( 'acf_missing_ancestry' );
		}
		$group = self::definition( $row );
		if ( isset( $group['active'] ) && ! $group['active'] ) {
			throw new \RuntimeException( 'acf_inactive_definition' );
		}
		// Reject clones and sibling name collisions throughout this group. They can
		// introduce a second meaning for a flattened storage key without typed refs.
		foreach ( $catalog as $candidate ) {
			if ( 'acf-field' !== $candidate['post_type'] ) {
				continue;
			}
			$ancestor = $candidate;
			for ( $n = 0; $n < 17 && isset( $by_id[ $ancestor['post_parent'] ] ); ++$n ) {
				$ancestor = $by_id[ $ancestor['post_parent'] ];
				if ( $ancestor['ID'] === $row['ID'] ) {
					$config = self::definition( $candidate );
					if ( 'clone' === ( $config['type'] ?? '' ) ) {
						throw new \RuntimeException( 'acf_cloned_definition' );
					}
					break;
				}
			}
			foreach ( $catalog as $twin ) {
				if ( $candidate['ID'] !== $twin['ID'] && $candidate['post_parent'] === $twin['post_parent'] && 0 === strcasecmp( $candidate['post_excerpt'], $twin['post_excerpt'] ) ) {
					throw new \RuntimeException( 'acf_ambiguous_ancestry' );
				}
			}
		}
		$chain   = array_reverse( $chain );
		$pattern = self::pattern( $chain );
		if ( ! preg_match( '~^' . $pattern . '$~D', $key, $matches ) ) {
			throw new \RuntimeException( 'acf_changed_ancestry' );
		}
		// Different ancestry can flatten to the same key (a_b versus a / b).
		$aliases = 0;
		foreach ( $catalog as $candidate ) {
			if ( 'acf-field' !== $candidate['post_type'] ) {
				continue;
			}
			$nodes = array( $candidate );
			$node  = $candidate;
			for ( $n = 0; $n < 16 && isset( $by_id[ $node['post_parent'] ] ); ++$n ) {
				$node = $by_id[ $node['post_parent'] ];
				if ( 'acf-field-group' === $node['post_type'] ) {
					$alias = self::pattern( array_reverse( $nodes ) );
					if ( preg_match( '~^' . $alias . '$~iD', $key ) ) {
						++$aliases;
					}
					break;
				}
				array_push( $nodes, $node );
			}
		}
		if ( 1 !== $aliases ) {
			throw new \RuntimeException( 'acf_ambiguous_ancestry' );
		}
		$config = self::definition( end( $chain ) );
		$type   = $config['type'] ?? '';
		if ( ! in_array( $type, array( 'image', 'file', 'gallery' ), true ) ) {
			throw new \RuntimeException( 'acf_unsupported_type' );
		}
		$meta   = array( '_' . $key => $hidden );
		$absent = array();
		$path   = '';
		$match  = 1;
		foreach ( $chain as $n => $field ) {
			$path  = ( $path ? $path . '_' : '' ) . $field['post_excerpt'];
			$value = self::metadata( $id, '_' . $path );
			if ( $field['post_name'] !== $value ) {
				throw new \RuntimeException( 'acf_changed_field_key' );
			}
			$meta[ '_' . $path ] = $value;
			if ( ! isset( $chain[ $n + 1 ] ) ) {
				continue;
			}
			$config    = self::definition( $field );
			$container = $config['type'] ?? '';
			if ( 'group' === $container ) {
				$selector = Merge::source( $id, $path );
				if ( 'merge_source_missing' === $selector['issue'] ) {
					$absent[] = $path;
				} else {
					$stored = self::metadata( $id, $path );
					if ( '' !== $stored ) {
						throw new \RuntimeException( 'acf_invalid_group_ancestry' );
					}
					$meta[ $path ] = $stored;
				}
				continue;
			}
			$index         = (int) $matches[ $match++ ];
			$rows          = self::metadata( $id, $path );
			$meta[ $path ] = $rows;
			if ( 'repeater' === $container ) {
				if ( ! is_string( $rows ) || ! preg_match( '/^[1-9][0-9]*$/D', $rows ) || (string) (int) $rows !== $rows || (int) $rows > 1000 || $index >= (int) $rows ) {
					throw new \RuntimeException( 'acf_invalid_row_ancestry' );
				}
			} elseif ( 'flexible_content' === $container ) {
				if ( ! is_array( $rows ) || ! $rows || count( $rows ) > 1000 || array_keys( $rows ) !== range( 0, count( $rows ) - 1 ) || ! isset( $rows[ $index ] ) || ! is_string( $rows[ $index ] ) || ! isset( $config['layouts'] ) || ! is_array( $config['layouts'] ) || count( $config['layouts'] ) > 64 ) {
					throw new \RuntimeException( 'acf_invalid_layout_ancestry' );
				}
				$child       = self::definition( $chain[ $n + 1 ] );
				$layouts     = 0;
				$names       = array();
				$layout_keys = array();
				foreach ( $config['layouts'] as $layout ) {
					if ( ! is_array( $layout ) || ! isset( $layout['key'], $layout['name'] ) || ! is_string( $layout['key'] ) || ! is_string( $layout['name'] ) || '' === $layout['key'] || '' === $layout['name'] || isset( $names[ $layout['name'] ] ) || isset( $layout_keys[ $layout['key'] ] ) ) {
						throw new \RuntimeException( 'acf_invalid_layout_ancestry' );
					}
					$names[ $layout['name'] ]      = true;
					$layout_keys[ $layout['key'] ] = true;
					if ( $layout['name'] === $rows[ $index ] && isset( $child['parent_layout'] ) && $layout['key'] === $child['parent_layout'] ) {
						++$layouts;
					}
				}
				foreach ( $rows as $layout_name ) {
					if ( ! is_string( $layout_name ) || ! isset( $names[ $layout_name ] ) ) {
						throw new \RuntimeException( 'acf_invalid_layout_ancestry' );
					}
				}
				if ( 1 !== $layouts ) {
					throw new \RuntimeException( 'acf_invalid_layout_ancestry' );
				}
			}
			$path .= '_' . $index;
		}
		$context                = array(
			'version' => Acf_Writer::VERSION,
			'type'    => $type,
			'catalog' => $catalog,
			'meta'    => $meta,
			'absent'  => $absent,
		);
		$context['fingerprint'] = hash( 'sha256', serialize( $context ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Plain bounded arrays only; fingerprint binds exact raw bytes, including invalid UTF-8.
		return $context;
	}

	/**
	 * Build an anchored, typed flattened-key pattern without numeric label inference.
	 *
	 * @param array $chain Root-to-leaf definitions.
	 * @return string
	 * @throws \RuntimeException Unsupported names, local definitions or ancestry.
	 */
	private static function pattern( array $chain ): string {
		$pattern = '';
		foreach ( $chain as $n => $field ) {
			$config = self::definition( $field );
			$name   = $field['post_excerpt'];
			if ( ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_]*$/D', $name ) ) {
				throw new \RuntimeException( 'acf_unsupported_name' );
			}
			$pattern .= ( $n ? '_' : '' ) . preg_quote( $name, '~' );
			if ( isset( $chain[ $n + 1 ] ) ) {
				$type = $config['type'] ?? '';
				if ( in_array( $type, array( 'repeater', 'flexible_content' ), true ) ) {
					$pattern .= '_((?:0|[1-9][0-9]{0,2}))';
				} elseif ( 'group' !== $type ) {
					throw new \RuntimeException( 'acf_unsupported_ancestry' );
				}
			}
		}
		return $pattern;
	}

	/**
	 * Fetch a single companion through the same bounded decoder as merge sources.
	 *
	 * @param int    $id Post ID.
	 * @param string $key Companion key.
	 * @return mixed
	 * @throws \RuntimeException Missing, repeated, oversized or unsafe companion.
	 */
	private static function metadata( int $id, string $key ) {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s LIMIT 2", $id, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded key-only read; preserve core collation's twin detection while requiring exact spelling.
		if ( $wpdb->last_error || ! is_array( $names ) ) {
			throw new \RuntimeException( 'acf_companion_key_unreadable' );
		}
		if ( 1 !== count( $names ) || $key !== $names[0] ) {
			throw new \RuntimeException( 'acf_changed_field_key' );
		}
		$result = Merge::source( $id, $key );
		if ( $result['issue'] ) {
			throw new \RuntimeException( 'acf_companion_' . $result['issue'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal reason code, escaped at the presentation boundary.
		}
		return $result['value'];
	}

	/**
	 * Read raw persisted definitions, with limits checked again in the payload query.
	 *
	 * @return array
	 * @throws \RuntimeException Missing/read failure/budget.
	 */
	private static function catalog(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live bounded approval context; table identifier belongs to core, values prepared.
		$where  = "post_type IN ('acf-field','acf-field-group')";
		$budget = $wpdb->prepare( "(SELECT COUNT(*) FROM {$wpdb->posts} WHERE {$where})<=%d AND (SELECT COALESCE(SUM(OCTET_LENGTH(post_content)+OCTET_LENGTH(post_name)+OCTET_LENGTH(post_excerpt)+OCTET_LENGTH(post_title)+192),0) FROM {$wpdb->posts} WHERE {$where})<=%d", self::ROWS, self::BYTES );
		$rows   = $wpdb->get_results( "SELECT ID,post_type,post_status,post_name,post_title,post_excerpt,post_parent,menu_order,post_content FROM {$wpdb->posts} WHERE {$where} AND {$budget} ORDER BY ID LIMIT 257", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Where is a fixed internal constant; budget values are prepared, identifiers come from core.
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->last_error || ! is_array( $rows ) || ! $rows || count( $rows ) > self::ROWS ) {
			throw new \RuntimeException( 'acf_definition_unreadable_or_budget' );
		}
		return $rows;
	}

	/**
	 * Only active persisted definitions; registered PHP/JSON takes reader precedence.
	 *
	 * @param array $row Raw definition.
	 * @return array
	 * @throws \RuntimeException Unsupported source, format or inactive definition.
	 */
	private static function definition( array $row ): array {
		$local = 'acf-field' === $row['post_type'] ? 'acf_get_local_field' : 'acf_get_local_field_group';
		if ( function_exists( $local ) && call_user_func( $local, $row['post_name'] ) ) {
			throw new \RuntimeException( 'acf_local_definition_unsupported' );
		}
		$result = Merge::decode_source( $row['post_content'] );
		if ( 'publish' !== $row['post_status'] || $result['issue'] || ! is_array( $result['value'] ) || ( isset( $result['value']['active'] ) && ! $result['value']['active'] ) ) {
			throw new \RuntimeException( 'acf_inactive_or_invalid_definition' );
		}
		return $result['value'];
	}

	/**
	 * Rebuild context before apply/rollback, including idempotent retries.
	 *
	 * @param array $write Journal source.
	 * @throws \RuntimeException Preserve edits and the unresolved journal.
	 */
	public static function verify_write( array $write ): void {
		if ( empty( $write['acf_context'] ) ) {
			return;
		}
		try {
			$fresh = self::capture( (int) $write['id'], $write['key'] );
			if ( $write['acf_context'] === $fresh && 'acf:' . Acf_Writer::VERSION === $write['writer'] ) {
				return;
			}
		} catch ( \RuntimeException $error ) {
			$fresh = null; // Failed reads never authorize a retry.
		}
		throw new \RuntimeException( __( 'ACF definitions or hidden field keys changed. Restore the approved context or resolve this journal manually; later edits and the merge lease were preserved.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped at the REST/HTML boundary.
	}

	/**
	 * Atomic SQL predicates bind the CAS to the approved persisted context.
	 *
	 * @param array $write Journal source.
	 * @return string Prepared predicates, never user SQL.
	 */
	public static function sql_guard( array $write ): string {
		if ( empty( $write['acf_context'] ) ) {
			return '';
		}
		global $wpdb;
		$context = $write['acf_context'];
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core identifiers; every journal value is prepared.
		$sql  = $wpdb->prepare( ' AND post_id=%d AND BINARY meta_key=%s', $write['id'], $write['key'] );
		$sql .= $wpdb->prepare( " AND (SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('acf-field','acf-field-group'))=%d", count( $context['catalog'] ) );
		foreach ( $context['catalog'] as $row ) {
			$sql .= $wpdb->prepare( " AND EXISTS (SELECT 1 FROM {$wpdb->posts} WHERE ID=%d AND BINARY post_type=%s AND BINARY post_status=%s AND BINARY post_name=%s AND BINARY post_title=%s AND BINARY post_excerpt=%s AND post_parent=%d AND menu_order=%d AND BINARY post_content=%s)", $row['ID'], $row['post_type'], $row['post_status'], $row['post_name'], $row['post_title'], $row['post_excerpt'], $row['post_parent'], $row['menu_order'], $row['post_content'] );
		}
		foreach ( $context['absent'] ?? array() as $key ) {
			$sql .= $wpdb->prepare( " AND (SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s)=0", $write['id'], $key );
		}
		foreach ( array_merge( $context['meta'], array( $write['key'] => null ) ) as $key => $value ) {
			// Scope materialization to this exact key, never the full metadata table.
			$rows = $wpdb->prepare( "SELECT meta_id,meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s GROUP BY meta_id", $write['id'], $key );
			$sql .= " AND (SELECT COUNT(*) FROM ({$rows}) AS acf_keys)=1";
			if ( null !== $value ) {
				$sql .= $wpdb->prepare( " AND EXISTS (SELECT 1 FROM ({$rows}) AS acf_values WHERE BINARY meta_key=%s AND BINARY meta_value=%s)", $key, maybe_serialize( $value ) );
			}
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $sql;
	}
}
