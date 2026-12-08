<?php
/**
 * Bounded validation of database ACF flattened structural storage.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

use SafeMediaCleaner\Merge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Structural selectors never constitute media references or writer authority. */
final class Acf_Structure {
	/**
	 * Read one bounded catalog per scanner batch, never per leaf.
	 *
	 * @return array Raw database definition rows, or an explicit failure marker.
	 */
	public static function catalog(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table identifier, fixed types and literal safety bounds; fresh batch snapshot.
		$where  = "post_type IN ('acf-field','acf-field-group')";
		$budget = "(SELECT COUNT(*) FROM {$wpdb->posts} WHERE {$where})<=256 AND (SELECT COALESCE(SUM(OCTET_LENGTH(post_content)+OCTET_LENGTH(post_name)+OCTET_LENGTH(post_excerpt)+OCTET_LENGTH(post_title)+192),0) FROM {$wpdb->posts} WHERE {$where})<=262144";
		$stats  = $wpdb->get_row( "SELECT COUNT(*) AS n,COALESCE(SUM(OCTET_LENGTH(post_content)+OCTET_LENGTH(post_name)+OCTET_LENGTH(post_excerpt)+OCTET_LENGTH(post_title)+192),0) AS bytes FROM {$wpdb->posts} WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed internal types and core table identifier; no request input.
		if ( $wpdb->last_error || ! $stats || (int) $stats->n > 256 || (int) $stats->bytes > 262144 ) {
			return array( '_issue' => true );
		}
		$rows = $wpdb->get_results( "SELECT ID,post_type,post_status,post_name,post_title,post_excerpt,post_parent,post_content FROM {$wpdb->posts} WHERE {$where} AND {$budget} ORDER BY ID LIMIT 257", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed internal types/bounds and core table identifier; no request input.
		if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) !== (int) $stats->n ) {
			return array( '_issue' => true );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $rows;
	}

	/**
	 * Validate the owner as a whole using the already bounded metadata inventory.
	 * Missing optional children with neither value nor reference are unsaved, not
	 * corrupt. ACF defaults that could hide media cannot be certified that way.
	 *
	 * @param array $catalog Raw bounded database definitions.
	 * @param array $meta Exact metadata names mapped to lists of raw value bytes.
	 * @return array Fields by storage path and conservative owner coverage issues.
	 */
	public static function inspect( array $catalog, array $meta ): array {
		$state = new self();
		return $state->owner( $catalog, $meta );
	}

	/**
	 * Definition ID to plain field configuration.
	 *
	 * @var array
	 */
	private $fields = array();
	/**
	 * Parent ID to child IDs, indexed once.
	 *
	 * @var array
	 */
	private $children = array();
	/**
	 * Current owner's raw metadata.
	 *
	 * @var array
	 */
	private $meta = array();
	/**
	 * Case-folded metadata multiplicities.
	 *
	 * @var array
	 */
	private $names = array();
	/**
	 * Expected flattened paths.
	 *
	 * @var array
	 */
	private $paths = array();
	/**
	 * Case-folded metadata path prefixes, built once per owner.
	 *
	 * @var array
	 */
	private $present = array();
	/**
	 * Distinct issues.
	 *
	 * @var array
	 */
	private $issues = array();
	/**
	 * Shared owner expansion budget, including absent children.
	 *
	 * @var int
	 */
	private $work = 0;

	/**
	 * Record a conservative gap.
	 *
	 * @param string $reason Internal machine-readable reason.
	 */
	private function gap( string $reason ): void {
		$this->issues[ $reason ] = true;
	}

	/**
	 * Prepare bounded definitions and visit only structural roots represented here.
	 *
	 * @param array $catalog Database rows.
	 * @param array $meta Owner metadata.
	 * @return array
	 */
	private function owner( array $catalog, array $meta ): array {
		if ( isset( $catalog['_issue'] ) ) {
			return array(
				'fields' => array(),
				'issues' => array( 'acf_structural_definition_budget_or_read' ),
			);
		}
		$this->meta = $meta;
		$keys       = array();
		$used_keys  = array();
		$bytes      = 0;
		foreach ( $meta as $name => $values ) {
			$this->names[ strtolower( $name ) ] = ( $this->names[ strtolower( $name ) ] ?? 0 ) + count( $values );
			$bytes                             += strlen( $name );
			$prefix                             = strtolower( 0 === strpos( $name, '_' ) ? substr( $name, 1 ) : $name );
			$this->present[ $prefix ]           = true;
			while ( false !== strrpos( $prefix, '_' ) ) {
				$prefix                   = substr( $prefix, 0, strrpos( $prefix, '_' ) );
				$this->present[ $prefix ] = true;
			}
			foreach ( $values as $value ) {
				if ( 0 === strpos( $name, '_' ) && is_string( $value ) && preg_match( '/^field_[a-zA-Z0-9_-]+$/iD', $value ) ) {
					$used_keys[ strtolower( $value ) ] = true;
				}
				$bytes += is_string( $value ) ? strlen( $value ) : 4194305;
			}
		}
		if ( count( $meta ) > 2000 || $bytes > 4194304 || count( $catalog ) > 256 ) {
			return array(
				'fields' => array(),
				'issues' => array( 'acf_structural_budget' ),
			);
		}
		$bytes = 0;
		foreach ( $catalog as $row ) {
			$bytes += strlen( $row['post_content'] ) + strlen( $row['post_name'] ) + strlen( $row['post_title'] ) + strlen( $row['post_excerpt'] ) + 192;
			if ( $bytes > 262144 ) {
				return array(
					'fields' => array(),
					'issues' => array( 'acf_structural_budget' ),
				);
			}
			$decoded          = Merge::decode_source( $row['post_content'] );
			$config           = ! $decoded['issue'] && is_array( $decoded['value'] ) ? $decoded['value'] : array();
			$config['type']   = isset( $config['type'] ) && is_string( $config['type'] ) ? $config['type'] : '';
			$config['key']    = $row['post_name'];
			$config['name']   = $row['post_excerpt'];
			$config['label']  = $row['post_title'];
			$config['kind']   = $row['post_type'];
			$config['valid']  = ! $decoded['issue'] && is_array( $decoded['value'] ) && 'publish' === $row['post_status'] && ( ! isset( $config['active'] ) || $config['active'] );
			$config['parent'] = (int) $row['post_parent'];
			$normalized       = strtolower( $config['key'] );
			if ( isset( $keys[ $normalized ] ) ) {
				$this->gap( 'acf_structural_ambiguous_definition' );
			}
			$keys[ $normalized ]                           = true;
			$this->fields[ (int) $row['ID'] ]              = $config;
			$this->children[ (int) $row['post_parent'] ][] = (int) $row['ID'];
		}
		$roots     = array();
		$mentioned = array();
		foreach ( $this->fields as $id => $field ) {
			$used = isset( $used_keys[ strtolower( $field['key'] ) ] );
			if ( $used && $field['parent'] > 0 && ! isset( $this->fields[ $field['parent'] ] ) ) {
				$this->gap( 'acf_structural_missing_ancestry' );
			}
			if ( ! in_array( $field['type'] ?? '', array( 'group', 'repeater', 'flexible_content' ), true ) && 'acf-field' !== ( $this->fields[ $field['parent'] ]['kind'] ?? '' ) ) {
				continue;
			}
			$root = $id;
			$seen = array();
			while ( isset( $this->fields[ $root ] ) && 'acf-field-group' !== $this->fields[ $root ]['kind'] ) {
				if ( isset( $seen[ $root ] ) || count( $seen ) >= 16 ) {
					$this->gap( 'acf_structural_cycle_or_depth' );
					break;
				}
				$seen[ $root ] = true;
				$parent        = $this->fields[ $root ]['parent'];
				if ( isset( $this->fields[ $parent ] ) && 'acf-field-group' === $this->fields[ $parent ]['kind'] ) {
					break;
				}
				$root = $parent;
			}
			if ( ! isset( $this->fields[ $root ] ) ) {
				$this->gap( 'acf_structural_missing_ancestry' );
				continue;
			}
			$roots[ $root ]     = true;
			$mentioned[ $root ] = ! empty( $mentioned[ $root ] ) || $used;
		}
		$checked_groups = array();
		foreach ( $roots as $id => $unused ) {
			$field = $this->fields[ $id ];
			$name  = $field['name'];
			if ( ! isset( $this->present[ strtolower( $name ) ] ) ) {
				if ( empty( $mentioned[ $id ] ) ) {
					continue;
				}
				$this->gap( 'acf_structural_changed_storage_path' );
			}
			$group = $this->fields[ $field['parent'] ] ?? array();
			if ( empty( $group['valid'] ) || ! preg_match( '/^group_[a-zA-Z0-9_-]+$/D', $group['key'] ?? '' ) || 'acf-field-group' !== ( $group['kind'] ?? '' ) || $this->local( $group, true ) ) {
				$this->gap( 'acf_structural_inactive_or_local_definition' );
			}
			if ( ! isset( $checked_groups[ $field['parent'] ] ) ) {
				$checked_groups[ $field['parent'] ] = true;
				$queue                              = $this->children[ $field['parent'] ] ?? array();
				$visited                            = array();
				while ( $queue ) {
					$child = array_pop( $queue );
					if ( isset( $visited[ $child ] ) ) {
						$this->gap( 'acf_structural_cycle_or_depth' );
						break;
					}
					$visited[ $child ] = true;
					if ( 'clone' === $this->fields[ $child ]['type'] ) {
						$this->gap( 'acf_structural_cloned_definition' );
					}
					foreach ( $this->children[ $child ] ?? array() as $descendant ) {
						$queue[] = $descendant;
					}
				}
			}
			$this->walk( $id, $name, 0, array() );
			foreach ( $meta as $key => $values ) {
				$plain = 0 === strpos( $key, '_' ) ? substr( $key, 1 ) : $key;
				if ( ( 0 === strcasecmp( $plain, $name ) || 0 === stripos( $plain, $name . '_' ) ) && ! isset( $this->paths[ $plain ] ) ) {
					$this->gap( 'acf_structural_stale_or_unknown_path' );
				}
			}
		}
		foreach ( $this->fields as $field ) {
			$parent = $this->fields[ $field['parent'] ] ?? array();
			if ( 'acf-field-group' === ( $parent['kind'] ?? '' ) ) {
				foreach ( $this->paths as $path => $expected ) {
					if ( 0 === strcasecmp( $path, $field['name'] ) && $field['key'] !== $expected['key'] ) {
						$this->gap( 'acf_structural_ambiguous_path' );
					}
				}
			}
		}
		return array(
			'fields' => $this->paths,
			'issues' => array_keys( $this->issues ),
			'work'   => $this->work,
		);
	}

	/**
	 * Registered local definitions retain their existing leaf reader, but cannot
	 * certify this database structural contract. Never load files or invoke ACF filters.
	 *
	 * @param array $field Definition.
	 * @param bool  $group Whether this is a group.
	 * @return bool
	 */
	private function local( array $field, bool $group = false ): bool {
		$api = $group ? 'acf_get_local_field_group' : 'acf_get_local_field';
		return function_exists( $api ) && (bool) call_user_func( $api, $field['key'] );
	}

	/**
	 * Read an exact single raw row; collation twins remain gaps.
	 *
	 * @param string $key Storage name.
	 * @return mixed Raw bytes, or null when absent/ambiguous.
	 */
	private function value( string $key ) {
		if ( ! isset( $this->meta[ $key ] ) ) {
			return null;
		}
		if ( 1 !== ( $this->names[ strtolower( $key ) ] ?? 0 ) || 1 !== count( $this->meta[ $key ] ) ) {
			$this->gap( 'acf_structural_duplicate_storage' );
			return null;
		}
		return $this->meta[ $key ][0];
	}

	/**
	 * Expand flattened paths using one owner-wide work/depth budget.
	 *
	 * @param int    $id Definition ID.
	 * @param string $path Flattened storage key.
	 * @param int    $depth Ancestor depth.
	 * @param array  $seen Ancestor IDs.
	 */
	private function walk( int $id, string $path, int $depth, array $seen ): void {
		if ( $this->work >= 5000 || $depth > 15 || isset( $seen[ $id ] ) || strlen( $path ) > 191 ) {
			$this->gap( 'acf_structural_budget' );
			return;
		}
		++$this->work;
		$seen[ $id ] = true;
		$field       = $this->fields[ $id ];
		if ( isset( $this->paths[ $path ] ) ) {
			$this->gap( 'acf_structural_ambiguous_path' );
		}
		$this->paths[ $path ] = $field;
		$type                 = $field['type'] ?? '';
		if ( empty( $field['valid'] ) || ! preg_match( '/^field_[a-zA-Z0-9_-]+$/D', $field['key'] ) || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_]*$/D', $field['name'] ) || $this->local( $field ) ) {
			$this->gap( 'acf_structural_inactive_or_local_definition' );
		}
		$value     = $this->value( $path );
		$hidden    = $this->value( '_' . $path );
		$container = in_array( $type, array( 'group', 'repeater', 'flexible_content' ), true );
		if ( ! $container && Acf_Adapter::extract( '', $field, $path )['issues'] ) {
			$this->gap( 'acf_structural_unsupported_definition' );
		}
		if ( null === $value && null === $hidden && ! isset( $this->present[ strtolower( $path ) ] ) ) {
			if ( ! empty( $field['default_value'] ) || ! empty( $field['required'] ) ) {
				$this->gap( 'acf_structural_unsaved_default_or_required' );
			}
			return;
		}
		if ( $hidden !== $field['key'] || ( null === $value && 'group' !== $type ) ) {
			$this->gap( 'acf_structural_missing_or_wrong_companion' );
		}
		if ( ! $container ) {
			return; // Unknown controls still flow through the ordinary fallback reader.
		}
		$this->paths[ $path ]['_structural_validated'] = true;
		$children                                      = $this->children[ $id ] ?? array();
		$names   = array();
		$layouts = array();
		if ( 'flexible_content' === $type ) {
			if ( ! isset( $field['layouts'] ) || ! is_array( $field['layouts'] ) || count( $field['layouts'] ) > 64 ) {
				$this->gap( 'acf_structural_invalid_layouts' );
				return;
			}
			$layout_keys = array();
			foreach ( $field['layouts'] as $layout ) {
				if ( ! is_array( $layout ) || ! isset( $layout['name'], $layout['key'] ) || ! is_string( $layout['name'] ) || ! is_string( $layout['key'] ) || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]*$/D', $layout['name'] ) || ! preg_match( '/^layout_[a-zA-Z0-9_-]+$/D', $layout['key'] ) || isset( $layouts[ strtolower( $layout['name'] ) ] ) || isset( $layout_keys[ strtolower( $layout['key'] ) ] ) ) {
					$this->gap( 'acf_structural_invalid_layouts' );
					return;
				}
				$layouts[ strtolower( $layout['name'] ) ]    = $layout;
				$layout_keys[ strtolower( $layout['key'] ) ] = $layout['key'];
			}
		}
		$by_layout = array();
		foreach ( $children as $child ) {
			$config = $this->fields[ $child ];
			$name   = strtolower( $config['name'] );
			if ( isset( $names[ $name ] ) ) {
				$this->gap( 'acf_structural_ambiguous_definition' );
			}
			$names[ $name ] = true;
			$layout         = $config['parent_layout'] ?? '';
			if ( 'flexible_content' === $type && ( ! is_string( $layout ) || ! isset( $layout_keys[ strtolower( $layout ) ] ) || $layout_keys[ strtolower( $layout ) ] !== $layout ) ) {
				$this->gap( 'acf_structural_invalid_parent_layout' );
				continue;
			}
			$by_layout[ $layout ][] = $child;
		}
		if ( 'group' === $type ) {
			if ( null !== $value && '' !== $value ) {
				$this->gap( 'acf_structural_invalid_group' );
			}
			foreach ( $children as $child ) {
				$this->walk( $child, $path . '_' . $this->fields[ $child ]['name'], $depth + 1, $seen );
			}
			return;
		}
		if ( 'repeater' === $type ) {
			if ( ! is_string( $value ) || ! preg_match( '/^(?:0|[1-9][0-9]{0,2}|1000)$/D', $value ) ) {
				$this->gap( 'acf_structural_invalid_rows' );
				return;
			}
			$rows = array_fill( 0, (int) $value, '' );
		} else {
			$decoded = is_string( $value ) ? Merge::decode_source( $value ) : array(
				'value' => null,
				'issue' => 'invalid',
			);
			$rows    = $decoded['value'];
			if ( $decoded['issue'] || ! is_array( $rows ) || count( $rows ) > 1000 || ( $rows && array_keys( $rows ) !== range( 0, count( $rows ) - 1 ) ) ) {
				// ACF can persist an empty flexible field as an empty scalar.
				if ( '' === $value ) {
					$rows = array();
				} else {
					$this->gap( 'acf_structural_invalid_rows' );
					return;
				}
			}
		}
		foreach ( $rows as $index => $layout ) {
			if ( $this->work >= 5000 ) {
				$this->gap( 'acf_structural_budget' );
				break;
			}
			++$this->work;
			$selected = $children;
			if ( 'flexible_content' === $type ) {
				if ( ! is_string( $layout ) || ! isset( $layouts[ strtolower( $layout ) ] ) || $layouts[ strtolower( $layout ) ]['name'] !== $layout ) {
					$this->gap( 'acf_structural_invalid_layout_selector' );
					continue;
				}
				$selected = $by_layout[ $layouts[ strtolower( $layout ) ]['key'] ] ?? array();
			}
			foreach ( $selected as $child ) {
				if ( $this->work >= 5000 ) {
					$this->gap( 'acf_structural_budget' );
					break;
				}
				$this->walk( $child, $path . '_' . $index . '_' . $this->fields[ $child ]['name'], $depth + 1, $seen );
			}
		}
	}
}
