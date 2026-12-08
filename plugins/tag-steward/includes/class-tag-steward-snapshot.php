<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tag_Steward_Snapshot {
	const SCHEMA_VERSION = 3;

	/**
	 * Attach canonical before-state records and fingerprints to preview items.
	 *
	 * @param array<int,array<string,mixed>> $items Preview items.
	 * @return array<int,array<string,mixed>>
	 */
	public static function attach_item_snapshots( array $items ) {
		foreach ( $items as &$item ) {
			$before_state = self::item_before_state( $item );
			$item['before_state_schema']      = self::SCHEMA_VERSION;
			$item['before_state']             = $before_state;
			$item['before_state_fingerprint'] = self::fingerprint( $before_state );
		}
		unset( $item );
		return $items;
	}

	/**
	 * @param array<string,mixed> $plan Normalised operation plan.
	 * @param array<int,WP_Term>  $source_terms Source terms.
	 * @param WP_Term|null        $destination Destination term.
	 * @param array<int,array<string,mixed>> $items Snapshot-bearing items.
	 * @return array<string,mixed>
	 */
	public static function build_preflight( array $plan, array $source_terms, $destination, array $items, $page, $total_pages, $unique_total ) {
		$term_state = array();
		$seen       = array();
		foreach ( array_merge( $source_terms, $destination instanceof WP_Term ? array( $destination ) : array() ) as $term ) {
			if ( isset( $seen[ $term->term_id ] ) ) {
				continue;
			}
			$seen[ $term->term_id ] = true;
			$relationships = get_objects_in_term( $term->term_id, $term->taxonomy );
			$term_state[] = array(
				'id'            => (int) $term->term_id,
				'taxonomy'      => $term->taxonomy,
				'name'          => $term->name,
				'slug'          => $term->slug,
				'relationships' => is_wp_error( $relationships ) ? null : count( $relationships ),
			);
		}
		usort( $term_state, static function ( $a, $b ) { return $a['id'] <=> $b['id']; } );

		$item_fingerprints = array();
		foreach ( $items as $item ) {
			$item_fingerprints[ (string) $item['id'] ] = $item['before_state_fingerprint'];
		}
		ksort( $item_fingerprints, SORT_NUMERIC );

		$plan_fingerprint = self::fingerprint( $plan );
		$term_fingerprint = self::fingerprint( $term_state );
		$batch_material    = array(
			'plan_fingerprint' => $plan_fingerprint,
			'term_fingerprint' => $term_fingerprint,
			'item_fingerprints' => $item_fingerprints,
			'page'             => (int) $page,
		);

		return array(
			'snapshot_schema'                  => self::SCHEMA_VERSION,
			'generated_at_gmt'                 => gmdate( 'c' ),
			'operation_plan_fingerprint'       => $plan_fingerprint,
			'term_state'                       => $term_state,
			'term_state_fingerprint'           => $term_fingerprint,
			'batch_item_fingerprints'          => $item_fingerprints,
			'batch_fingerprint'                => self::fingerprint( $batch_material ),
			'batch_page'                       => (int) $page,
			'batch_item_count'                 => count( $items ),
			'operation_unique_total'           => (int) $unique_total,
			'operation_total_pages'            => (int) $total_pages,
			'scope'                            => 1 === (int) $total_pages ? 'complete_operation' : 'current_batch_page',
			'fresh_recheck_required_before_apply' => true,
			'apply_ready'                      => false,
			'note'                             => __( 'These fingerprints describe the state observed at preview time. A future Apply action must re-read and match the plan, term state and each item before making any change.', 'tag-steward' ),
		);
	}

	/**
	 * @param array<string,mixed> $item Preview item.
	 * @return array<string,mixed>
	 */
	private static function item_before_state( array $item ) {
		$selected_ids = array_values( array_unique( array_map( 'intval', isset( $item['selected_tag_ids'] ) ? $item['selected_tag_ids'] : array() ) ) );
		$category_ids = array_values( array_unique( array_map( 'intval', isset( $item['category_ids'] ) ? $item['category_ids'] : array() ) ) );
		sort( $selected_ids, SORT_NUMERIC );
		sort( $category_ids, SORT_NUMERIC );

		$taxonomy_ids = isset( $item['all_taxonomy_term_ids'] ) ? $item['all_taxonomy_term_ids'] : array();
		foreach ( $taxonomy_ids as &$ids ) {
			$ids = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
			sort( $ids, SORT_NUMERIC );
		}
		unset( $ids );
		ksort( $taxonomy_ids, SORT_STRING );

		$protected = array();
		foreach ( isset( $item['protected_memberships'] ) ? $item['protected_memberships'] : array() as $entry ) {
			$protected[] = array(
				'taxonomy' => $entry['taxonomy'],
				'term_id'  => (int) $entry['term_id'],
				'present'  => (bool) $entry['present'],
			);
		}
		usort( $protected, static function ( $a, $b ) {
			return strcmp( $a['taxonomy'] . ':' . $a['term_id'], $b['taxonomy'] . ':' . $b['term_id'] );
		} );

		$grouped_parents  = array_values( array_unique( array_map( 'intval', isset( $item['grouped_parent_ids'] ) ? $item['grouped_parent_ids'] : array() ) ) );
		$grouped_children = array_values( array_unique( array_map( 'intval', isset( $item['grouped_children'] ) ? $item['grouped_children'] : array() ) ) );
		sort( $grouped_parents, SORT_NUMERIC );
		sort( $grouped_children, SORT_NUMERIC );

		return array(
			'content_id'                    => (int) $item['id'],
			'content_type'                  => $item['content_type'],
			'selected_taxonomy'             => $item['selected_taxonomy'],
			'status'                        => $item['status'],
			'parent_id'                     => (int) $item['parent_id'],
			'product_type'                  => isset( $item['product_type'] ) ? $item['product_type'] : null,
			'catalog_visibility'             => isset( $item['catalog_visibility'] ) ? $item['catalog_visibility'] : null,
			'selected_taxonomy_term_ids'    => $selected_ids,
			'category_ids'                  => $category_ids,
			'all_taxonomy_term_ids'         => $taxonomy_ids,
			'grouped_parent_ids'            => $grouped_parents,
			'grouped_child_ids'             => $grouped_children,
			'protected_classification_state' => $protected,
			'content_properties'             => isset( $item['content_properties'] ) ? $item['content_properties'] : array(),
			'product_safety_state'           => isset( $item['product_safety_state'] ) ? $item['product_safety_state'] : null,
		);
	}

	/**
	 * @param mixed $value Value to fingerprint.
	 */
	public static function fingerprint( $value ) {
		return hash( 'sha256', wp_json_encode( self::normalise( $value ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Return the canonical before-state record for one discovery item.
	 *
	 * @param array<string,mixed> $item Discovery item.
	 * @return array<string,mixed>
	 */
	public static function before_state( array $item ) {
		return self::item_before_state( $item );
	}

	/**
	 * Recursively sort associative keys for deterministic JSON.
	 *
	 * @param mixed $value Value to normalise.
	 * @return mixed
	 */
	private static function normalise( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
		if ( ! $is_list ) {
			ksort( $value, SORT_STRING );
		}
		foreach ( $value as $key => $child ) {
			$value[ $key ] = self::normalise( $child );
		}
		return $value;
	}
}
