<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tag_Steward_Recovery_Engine {
	const BATCH_SIZE = 10;

	private $discovery;
	private $store;

	public function __construct( Tag_Steward_Discovery $discovery, Tag_Steward_Operation_Store $store ) {
		$this->discovery = $discovery;
		$this->store     = $store;
	}

	public function preview( $operation_id ) {
		$source = $this->store->history_record( $operation_id );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$taxonomy = isset( $source['plan']['taxonomy'] ) ? sanitize_key( $source['plan']['taxonomy'] ) : '';
		if ( ! Tag_Steward_Taxonomies::can_read( $taxonomy ) ) {
			return new WP_Error( 'tag_steward_recovery_capability', __( 'You no longer have permission to inspect this taxonomy.', 'tag-steward' ), array( 'status' => 403 ) );
		}

		$blocking = array();
		if ( ! in_array( $source['status'], array( 'completed', 'completed_with_warnings', 'cancelled', 'stopped' ), true ) ) {
			$blocking[] = __( 'Only a completed, cancelled or stopped operation can be recovered.', 'tag-steward' );
		}
		if ( 'recovery' === ( isset( $source['plan']['operation'] ) ? $source['plan']['operation'] : '' ) ) {
			$blocking[] = __( 'An earlier recovery operation cannot itself be recovered because Tag Steward cannot prove a complete original state through multiple restoration layers.', 'tag-steward' );
		}
		if ( ! empty( $source['report']['term_actions'] ) ) {
			$blocking[] = __( 'This operation renamed a term. It cannot be recovered automatically because safe restoration of the term identity and every dependent reference cannot be proven.', 'tag-steward' );
		}
		$items = array();
		$already_restored = array();
		foreach ( isset( $source['items'] ) ? $source['items'] : array() as $item ) {
			if ( 'success' !== ( isset( $item['result'] ) ? $item['result'] : '' ) ) {
				continue;
			}
			if ( empty( $item['after_state'] ) || empty( $item['after_state_fingerprint'] ) || empty( $item['before_state'] ) ) {
				/* translators: %d: content item ID. */
				$blocking[] = sprintf( __( 'Item %d does not contain a complete recoverable before-and-after record.', 'tag-steward' ), (int) $item['id'] );
				continue;
			}
			$fresh = $this->fresh_item( $taxonomy, (int) $item['id'] );
			$conflicts = array();
			$original_before_fingerprint = isset( $item['before_state_fingerprint'] ) ? $item['before_state_fingerprint'] : Tag_Steward_Snapshot::fingerprint( $item['before_state'] );
			if ( is_wp_error( $fresh ) ) {
				$conflicts[] = $fresh->get_error_message();
			} elseif ( 'drift' !== $this->state_match_type( $item['before_state'], $original_before_fingerprint, $fresh ) ) {
				$already_restored[] = array( 'id' => (int) $item['id'], 'title' => isset( $item['title'] ) ? $item['title'] : '' );
				continue;
			} elseif ( 'drift' === $this->state_match_type( $item['after_state'], $item['after_state_fingerprint'], $fresh ) ) {
				$conflicts[] = __( 'The item no longer matches its recorded post-operation state.', 'tag-steward' );
			}
			$match_type = is_wp_error( $fresh ) ? 'drift' : $this->state_match_type( $item['after_state'], $item['after_state_fingerprint'], $fresh );
			$state_differences = is_wp_error( $fresh ) ? array() : $this->state_differences( $item['after_state'], $fresh['state'], $match_type, isset( $item['title'] ) ? $item['title'] : '', isset( $fresh['title'] ) ? $fresh['title'] : '' );
			$restore_ids = array_values( array_unique( array_map( 'absint', (array) $item['before_state']['selected_taxonomy_term_ids'] ) ) );
			sort( $restore_ids, SORT_NUMERIC );
			foreach ( $restore_ids as $term_id ) {
				$term = get_term( $term_id, $taxonomy );
				if ( ! $term instanceof WP_Term ) {
					/* translators: %d: missing taxonomy term ID. */
					$conflicts[] = sprintf( __( 'Required original term ID %d no longer exists.', 'tag-steward' ), $term_id );
				}
			}
			if ( $conflicts ) {
				$blocking = array_merge(
					$blocking,
					array_map(
						static function ( $message ) use ( $item ) {
							/* translators: 1: content item ID, 2: blocking conflict description. */
							return sprintf( __( 'Item %1$d: %2$s', 'tag-steward' ), (int) $item['id'], $message );
						},
						$conflicts
					)
				);
			}
			$items[] = array(
				'id'                => (int) $item['id'],
				'title'             => isset( $item['title'] ) ? $item['title'] : '',
				'status'            => isset( $item['after_state']['status'] ) ? $item['after_state']['status'] : '',
				'current_term_ids'  => is_wp_error( $fresh ) ? array() : $fresh['state']['selected_taxonomy_term_ids'],
				'restore_term_ids'  => $restore_ids,
				'post_state_match'  => 'drift' !== $match_type,
				'match_type'        => $match_type,
				'state_differences' => $state_differences,
				'conflicts'         => $conflicts,
				'after_fingerprint' => $item['after_state_fingerprint'],
				'before_fingerprint'=> $original_before_fingerprint,
			);
		}

		if ( ! $items ) {
			$blocking[] = $already_restored ? __( 'Every recoverable item already matches its original before-state.', 'tag-steward' ) : __( 'This record contains no successfully changed item assignments to restore.', 'tag-steward' );
		}
		$blocking = array_values( array_unique( $blocking ) );
		$plan = array(
			'original_operation_id' => $source['id'],
			'taxonomy'              => $taxonomy,
			'items'                 => array_map( static function ( $item ) {
				return array( 'id' => $item['id'], 'after_fingerprint' => $item['after_fingerprint'], 'before_fingerprint' => $item['before_fingerprint'], 'restore_term_ids' => $item['restore_term_ids'] );
			}, $items ),
		);

		/* translators: 1: number of recovery items, 2: plural suffix, 3: original operation identifier. */
		$confirmation_text = sprintf( __( 'Restore the recorded tag assignments for %1$d item%2$s from operation %3$s?', 'tag-steward' ), count( $items ), 1 === count( $items ) ? '' : 's', $source['id'] );
		return array(
			'original_operation_id' => $source['id'],
			'original_operation'    => isset( $source['plan']['operation'] ) ? $source['plan']['operation'] : '',
			'taxonomy'              => $taxonomy,
			'items'                 => $items,
			'total_items'           => count( $items ),
			'already_restored_items'=> $already_restored,
			'already_restored_count'=> count( $already_restored ),
			'blocking_conflicts'    => $blocking,
			'fingerprint'           => Tag_Steward_Snapshot::fingerprint( $plan ),
			'generated_at'          => gmdate( 'c' ),
			'apply_ready'           => empty( $blocking ) && Tag_Steward_Mutation_Engine::enabled() && Tag_Steward_Taxonomies::can_mutate( $taxonomy ),
			'confirmation_text'     => $confirmation_text,
		);
	}

	public function prepare( array $request ) {
		if ( ! Tag_Steward_Mutation_Engine::enabled() ) {
			return $this->disabled_error();
		}
		$preview = $this->preview( isset( $request['operation_id'] ) ? sanitize_text_field( $request['operation_id'] ) : '' );
		if ( is_wp_error( $preview ) ) {
			return $preview;
		}
		if ( ! Tag_Steward_Taxonomies::can_mutate( $preview['taxonomy'] ) ) {
			return new WP_Error( 'tag_steward_recovery_mutation_capability', __( 'You do not have permission to restore assignments in this taxonomy.', 'tag-steward' ), array( 'status' => 403 ) );
		}
		$expected = isset( $request['expected_fingerprint'] ) ? sanitize_text_field( $request['expected_fingerprint'] ) : '';
		if ( ! $expected || ! hash_equals( $preview['fingerprint'], $expected ) || ! empty( $preview['blocking_conflicts'] ) ) {
			return new WP_Error( 'tag_steward_recovery_preview_drift', __( 'The recovery preview is blocked or has changed. Build and review a fresh recovery preview.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		$source = $this->store->history_record( $preview['original_operation_id'] );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$source_by_id = array();
		foreach ( $source['items'] as $item ) {
			$source_by_id[ (int) $item['id'] ] = $item;
		}
		$items = array();
		foreach ( $preview['items'] as $preview_item ) {
			$source_item = $source_by_id[ $preview_item['id'] ];
			$items[] = array(
				'id'                       => $preview_item['id'],
				'title'                    => $preview_item['title'],
				'before_state'             => $source_item['after_state'],
				'before_state_fingerprint' => $source_item['after_state_fingerprint'],
				'before_state_schema'      => isset( $source_item['before_state_schema'] ) ? (int) $source_item['before_state_schema'] : 2,
				'proposed_term_ids'        => $preview_item['restore_term_ids'],
				'original_before_state'    => $source_item['before_state'],
				'result'                   => 'pending',
			);
		}
		$plan = array(
			'taxonomy'              => $preview['taxonomy'],
			'operation'             => 'recovery',
			'original_operation_id' => $preview['original_operation_id'],
			'recovery_fingerprint'  => $preview['fingerprint'],
			'source_term_ids'       => array(),
			'destination_term_id'   => 0,
			'new_name'              => '',
			'new_slug'              => '',
		);
		$record = $this->store->create( array(
			'user_id'                => get_current_user_id(),
			'status'                 => 'prepared',
			'plan'                   => $plan,
			'plan_fingerprint'       => Tag_Steward_Snapshot::fingerprint( $plan ),
			'term_state_fingerprint' => '',
			'term_level_actions'     => array(),
			'confirmation_text'      => $preview['confirmation_text'],
			'items'                  => $items,
			'cursor'                 => 0,
			'report'                 => array( 'successes' => array(), 'skips' => array(), 'failures' => array(), 'term_actions' => array() ),
			'term_actions_applied'   => true,
		) );
		return $this->public_record( $record );
	}

	public function apply_batch( array $request ) {
		if ( ! Tag_Steward_Mutation_Engine::enabled() ) {
			return $this->disabled_error();
		}
		$record = $this->store->get( isset( $request['operation_id'] ) ? sanitize_text_field( $request['operation_id'] ) : '' );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( 'recovery' !== ( isset( $record['plan']['operation'] ) ? $record['plan']['operation'] : '' ) ) {
			return new WP_Error( 'tag_steward_not_recovery', __( 'This prepared record is not a recovery operation.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		if ( ! Tag_Steward_Taxonomies::can_mutate( $record['plan']['taxonomy'] ) ) {
			return new WP_Error( 'tag_steward_recovery_mutation_capability', __( 'Your recovery permissions changed after preparation.', 'tag-steward' ), array( 'status' => 403 ) );
		}
		if ( ! in_array( $record['status'], array( 'prepared', 'running' ), true ) ) {
			return new WP_Error( 'tag_steward_recovery_not_runnable', __( 'This recovery cannot process another batch.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		$fingerprint = isset( $request['confirmation_fingerprint'] ) ? sanitize_text_field( $request['confirmation_fingerprint'] ) : '';
		if ( empty( $request['confirmed'] ) || ! $fingerprint || ! hash_equals( $record['plan_fingerprint'], $fingerprint ) ) {
			return new WP_Error( 'tag_steward_recovery_confirmation', __( 'The final confirmation does not match the prepared recovery.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		$lock_key = Tag_Steward_Operation_Store::PREFIX . 'lock_' . $record['id'];
		if ( ! $this->acquire_lock( $lock_key ) ) {
			return new WP_Error( 'tag_steward_recovery_locked', __( 'Another recovery batch is already running.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		try {
			if ( 'prepared' === $record['status'] ) {
				foreach ( $record['items'] as $item ) {
					foreach ( $item['proposed_term_ids'] as $term_id ) {
						$required_term = get_term( (int) $term_id, $record['plan']['taxonomy'] );
						if ( ! ( $required_term instanceof WP_Term ) ) {
							/* translators: %d: missing taxonomy term ID. */
							return $this->public_record( $this->stop( $record, 0, sprintf( __( 'Required original term ID %d disappeared after recovery preparation. No restoration was started.', 'tag-steward' ), (int) $term_id ) ) );
						}
					}
				}
				foreach ( $record['items'] as $item ) {
					$fresh = $this->fresh_item( $record['plan']['taxonomy'], $item['id'] );
					if ( is_wp_error( $fresh ) || 'drift' === $this->state_match_type( $item['before_state'], $item['before_state_fingerprint'], $fresh ) ) {
						/* translators: %d: content item ID. */
						return $this->public_record( $this->stop( $record, $item['id'], sprintf( __( 'Item %d changed after recovery preparation. No restoration was started.', 'tag-steward' ), $item['id'] ) ) );
					}
				}
				$record['status'] = 'running';
			}
			$end = min( count( $record['items'] ), (int) $record['cursor'] + self::BATCH_SIZE );
			for ( $index = (int) $record['cursor']; $index < $end; $index++ ) {
				$result = $this->apply_item( $record, $index );
				if ( is_wp_error( $result ) ) {
					return $this->public_record( $this->stop( $record, $record['items'][ $index ]['id'], $result->get_error_message() ) );
				}
				$record = $result;
				$record['cursor'] = $index + 1;
				$this->store->save( $record );
			}
			if ( (int) $record['cursor'] >= count( $record['items'] ) ) {
				$record['status'] = 'completed';
				$record['completed_at'] = gmdate( 'c' );
			}
			$this->store->save( $record );
			return $this->public_record( $record );
		} finally {
			delete_option( $lock_key );
		}
	}

	private function apply_item( array $record, $index ) {
		$item = $record['items'][ $index ];
		$fresh = $this->fresh_item( $record['plan']['taxonomy'], $item['id'] );
		if ( is_wp_error( $fresh ) || 'drift' === $this->state_match_type( $item['before_state'], $item['before_state_fingerprint'], $fresh ) ) {
			/* translators: %d: content item ID. */
			return new WP_Error( 'tag_steward_recovery_item_drift', sprintf( __( 'Item %d changed before restoration. Recovery stopped.', 'tag-steward' ), $item['id'] ) );
		}
		$target_ids = array_values( array_unique( array_map( 'absint', $item['proposed_term_ids'] ) ) );
		sort( $target_ids, SORT_NUMERIC );
		$current_ids = $fresh['state']['selected_taxonomy_term_ids'];
		if ( $current_ids !== $target_ids ) {
			$result = wp_set_object_terms( $item['id'], $target_ids, $record['plan']['taxonomy'], false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		$after = $this->fresh_item( $record['plan']['taxonomy'], $item['id'] );
		if ( is_wp_error( $after ) ) {
			return $after;
		}
		$verification = $this->verify_restored( $item['before_state'], $after['state'], $target_ids );
		if ( is_wp_error( $verification ) ) {
			return $verification;
		}
		$result_name = $current_ids === $target_ids ? 'skipped_no_change' : 'success';
		$record['items'][ $index ]['result'] = $result_name;
		$record['items'][ $index ]['after_state'] = $after['state'];
		$record['items'][ $index ]['after_state_fingerprint'] = $after['fingerprint'];
		$record['items'][ $index ]['verification'] = $verification;
		$bucket = 'success' === $result_name ? 'successes' : 'skips';
		$record['report'][ $bucket ][] = array( 'id' => $item['id'], 'title' => $item['title'], 'result' => $result_name, 'verification' => $verification );
		return $record;
	}

	private function verify_restored( array $expected_current, array $after, array $target_ids ) {
		$fields = array( 'content_id', 'content_type', 'selected_taxonomy', 'status', 'parent_id', 'product_type', 'catalog_visibility', 'category_ids', 'all_taxonomy_term_ids', 'grouped_parent_ids', 'grouped_child_ids', 'protected_classification_state', 'content_properties', 'product_safety_state' );
		$checks = array();
		foreach ( $fields as $field ) {
			$expected_value = $expected_current[ $field ];
			$after_value    = $after[ $field ];
			if ( 'all_taxonomy_term_ids' === $field ) {
				$taxonomy = $expected_current['selected_taxonomy'];
				unset( $expected_value[ $taxonomy ], $after_value[ $taxonomy ] );
			}
			if ( 'content_properties' === $field && $this->supports_stable_recovery( $expected_current ) && $this->supports_stable_recovery( $after ) ) {
				$expected_value = $this->stable_content_properties( $expected_value );
				$after_value    = $this->stable_content_properties( $after_value );
			}
			if ( Tag_Steward_Snapshot::fingerprint( $expected_value ) !== Tag_Steward_Snapshot::fingerprint( $after_value ) ) {
				/* translators: %s: internal invariant field name. */
				return new WP_Error( 'tag_steward_recovery_invariant_drift', sprintf( __( 'Unexpected drift was detected in %s after restoration. Recovery stopped.', 'tag-steward' ), $field ) );
			}
			$checks[ $field ] = true;
		}
		if ( $after['selected_taxonomy_term_ids'] !== $target_ids ) {
			return new WP_Error( 'tag_steward_recovery_tag_verification', __( 'The restored tag assignments did not verify. Recovery stopped.', 'tag-steward' ) );
		}
		$checks['restored_tag_state'] = true;
		return $checks;
	}

	private function fresh_item( $taxonomy, $id ) {
		$item = $this->discovery->get_content_snapshot( $taxonomy, $id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$state = Tag_Steward_Snapshot::before_state( $item );
		return array( 'state' => $state, 'fingerprint' => Tag_Steward_Snapshot::fingerprint( $state ), 'title' => isset( $item['title'] ) ? $item['title'] : '' );
	}

	private function state_match_type( array $expected_state, $expected_fingerprint, array $fresh ) {
		if ( $expected_fingerprint && hash_equals( $expected_fingerprint, $fresh['fingerprint'] ) ) {
			return 'exact';
		}
		if ( ! $this->supports_stable_recovery( $expected_state ) || ! $this->supports_stable_recovery( $fresh['state'] ) ) {
			return 'drift';
		}
		$expected = $expected_state;
		$current  = $fresh['state'];
		$expected['content_properties'] = $this->stable_content_properties( $expected['content_properties'] );
		$current['content_properties']  = $this->stable_content_properties( $current['content_properties'] );
		return Tag_Steward_Snapshot::fingerprint( $expected ) === Tag_Steward_Snapshot::fingerprint( $current ) ? 'timestamp_only' : 'drift';
	}

	private function supports_stable_recovery( array $state ) {
		return isset( $state['content_properties']['stable_core_post_fields_fingerprint'] );
	}

	private function stable_content_properties( array $properties ) {
		unset( $properties['core_post_fields_fingerprint'], $properties['modified_at'], $properties['modified_at_gmt'] );
		return $properties;
	}

	private function state_differences( array $recorded, array $current, $match_type, $recorded_title = '', $current_title = '' ) {
		if ( 'exact' === $match_type ) {
			return array();
		}
		if ( 'timestamp_only' === $match_type ) {
			return array(
				$this->difference(
					'modification_timestamp',
					__( 'WordPress modification timestamp', 'tag-steward' ),
					isset( $recorded['content_properties']['modified_at_gmt'] ) ? $recorded['content_properties']['modified_at_gmt'] : '',
					isset( $current['content_properties']['modified_at_gmt'] ) ? $current['content_properties']['modified_at_gmt'] : '',
					'informational'
				),
			);
		}

		$differences = array();
		if ( $recorded_title !== $current_title ) {
			$differences[] = $this->difference( 'post_title', __( 'Post or product title', 'tag-steward' ), $recorded_title, $current_title );
		}
		$scalar_fields = array(
			'status'             => __( 'Publication status', 'tag-steward' ),
			'parent_id'          => __( 'Parent item ID', 'tag-steward' ),
			'product_type'       => __( 'Product type', 'tag-steward' ),
			'catalog_visibility' => __( 'Catalogue visibility', 'tag-steward' ),
		);
		foreach ( $scalar_fields as $field => $label ) {
			$this->append_scalar_difference( $differences, $field, $label, $recorded, $current );
		}

		$id_fields = array(
			'selected_taxonomy_term_ids' => __( 'Selected tag IDs', 'tag-steward' ),
			'category_ids'               => __( 'Category IDs', 'tag-steward' ),
			'grouped_parent_ids'         => __( 'Grouped-product parent IDs', 'tag-steward' ),
			'grouped_child_ids'          => __( 'Grouped-product child IDs', 'tag-steward' ),
		);
		foreach ( $id_fields as $field => $label ) {
			$this->append_id_difference( $differences, $field, $label, $recorded, $current );
		}

		$selected_taxonomy = isset( $recorded['selected_taxonomy'] ) ? $recorded['selected_taxonomy'] : '';
		$category_taxonomy = 'product' === ( isset( $recorded['content_type'] ) ? $recorded['content_type'] : '' ) ? 'product_cat' : 'category';
		$recorded_taxonomies = isset( $recorded['all_taxonomy_term_ids'] ) ? (array) $recorded['all_taxonomy_term_ids'] : array();
		$current_taxonomies  = isset( $current['all_taxonomy_term_ids'] ) ? (array) $current['all_taxonomy_term_ids'] : array();
		foreach ( array_unique( array_merge( array_keys( $recorded_taxonomies ), array_keys( $current_taxonomies ) ) ) as $taxonomy ) {
			if ( $selected_taxonomy === $taxonomy || $category_taxonomy === $taxonomy ) {
				continue;
			}
			/* translators: %s: taxonomy machine name. */
			$taxonomy_label = sprintf( __( 'Taxonomy %s term IDs', 'tag-steward' ), $taxonomy );
			$this->append_id_values_difference( $differences, 'taxonomy_' . $taxonomy, $taxonomy_label, isset( $recorded_taxonomies[ $taxonomy ] ) ? $recorded_taxonomies[ $taxonomy ] : array(), isset( $current_taxonomies[ $taxonomy ] ) ? $current_taxonomies[ $taxonomy ] : array() );
		}

		$recorded_protected = $this->protected_membership_values( isset( $recorded['protected_classification_state'] ) ? $recorded['protected_classification_state'] : array() );
		$current_protected  = $this->protected_membership_values( isset( $current['protected_classification_state'] ) ? $current['protected_classification_state'] : array() );
		$this->append_id_values_difference( $differences, 'protected_classifications', __( 'Protected Classifications', 'tag-steward' ), $recorded_protected, $current_protected );

		$recorded_properties = isset( $recorded['content_properties'] ) ? (array) $recorded['content_properties'] : array();
		$current_properties  = isset( $current['content_properties'] ) ? (array) $current['content_properties'] : array();
		foreach ( array( 'author_id' => __( 'Author ID', 'tag-steward' ), 'published_at_gmt' => __( 'Publication date GMT', 'tag-steward' ), 'featured_image_id' => __( 'Featured image ID', 'tag-steward' ) ) as $field => $label ) {
			$this->append_scalar_difference( $differences, $field, $label, $recorded_properties, $current_properties );
		}
		if ( isset( $recorded_properties['stable_core_post_fields_fingerprint'], $current_properties['stable_core_post_fields_fingerprint'] ) && $recorded_properties['stable_core_post_fields_fingerprint'] !== $current_properties['stable_core_post_fields_fingerprint'] ) {
			$differences[] = $this->difference( 'core_post_fields', __( 'Core post fields', 'tag-steward' ), __( 'Recorded core fields', 'tag-steward' ), __( 'Current core fields differ', 'tag-steward' ) );
		}

		$recorded_product = isset( $recorded['product_safety_state'] ) && is_array( $recorded['product_safety_state'] ) ? $recorded['product_safety_state'] : array();
		$current_product  = isset( $current['product_safety_state'] ) && is_array( $current['product_safety_state'] ) ? $current['product_safety_state'] : array();
		foreach ( array( 'sku', 'price', 'regular_price', 'sale_price', 'stock_status', 'manage_stock', 'stock_quantity', 'virtual', 'downloadable', 'download_limit', 'download_expiry' ) as $field ) {
			$this->append_scalar_difference( $differences, 'product_' . $field, ucwords( str_replace( '_', ' ', $field ) ), $recorded_product, $current_product, $field );
		}
		$this->append_id_values_difference( $differences, 'variation_ids', __( 'Variation IDs', 'tag-steward' ), isset( $recorded_product['variation_ids'] ) ? $recorded_product['variation_ids'] : array(), isset( $current_product['variation_ids'] ) ? $current_product['variation_ids'] : array() );
		foreach ( array( 'attributes' => __( 'Product attributes', 'tag-steward' ), 'downloads' => __( 'Product downloads', 'tag-steward' ) ) as $field => $label ) {
			$recorded_value = isset( $recorded_product[ $field ] ) ? $recorded_product[ $field ] : array();
			$current_value  = isset( $current_product[ $field ] ) ? $current_product[ $field ] : array();
			if ( Tag_Steward_Snapshot::fingerprint( $recorded_value ) !== Tag_Steward_Snapshot::fingerprint( $current_value ) ) {
				/* translators: %d: number of recorded entries. */
				$recorded_entries = sprintf( __( '%d recorded entries', 'tag-steward' ), count( $recorded_value ) );
				/* translators: %d: number of current entries. */
				$current_entries = sprintf( __( '%d current entries - see recovery report for details', 'tag-steward' ), count( $current_value ) );
				$differences[] = $this->difference( 'product_' . $field, $label, $recorded_entries, $current_entries );
			}
		}
		if ( ! $differences ) {
			$differences[] = $this->difference( 'recorded_snapshot', __( 'Recorded item snapshot', 'tag-steward' ), __( 'Recorded post-operation state', 'tag-steward' ), __( 'Current state differs - see recovery report for complete earlier-schema details', 'tag-steward' ) );
		}
		return $differences;
	}

	private function append_scalar_difference( array &$differences, $key, $label, array $recorded, array $current, $source_key = null ) {
		$source_key = null === $source_key ? $key : $source_key;
		$recorded_value = array_key_exists( $source_key, $recorded ) ? $recorded[ $source_key ] : null;
		$current_value  = array_key_exists( $source_key, $current ) ? $current[ $source_key ] : null;
		if ( Tag_Steward_Snapshot::fingerprint( $recorded_value ) !== Tag_Steward_Snapshot::fingerprint( $current_value ) ) {
			$differences[] = $this->difference( $key, $label, $recorded_value, $current_value );
		}
	}

	private function append_id_difference( array &$differences, $key, $label, array $recorded, array $current ) {
		$this->append_id_values_difference( $differences, $key, $label, isset( $recorded[ $key ] ) ? $recorded[ $key ] : array(), isset( $current[ $key ] ) ? $current[ $key ] : array() );
	}

	private function append_id_values_difference( array &$differences, $key, $label, $recorded_values, $current_values ) {
		$recorded_values = array_values( array_unique( (array) $recorded_values, SORT_REGULAR ) );
		$current_values  = array_values( array_unique( (array) $current_values, SORT_REGULAR ) );
		sort( $recorded_values );
		sort( $current_values );
		if ( Tag_Steward_Snapshot::fingerprint( $recorded_values ) === Tag_Steward_Snapshot::fingerprint( $current_values ) ) {
			return;
		}
		$difference = $this->difference( $key, $label, $recorded_values, $current_values );
		$difference['added']   = array_values( array_diff( $current_values, $recorded_values ) );
		$difference['removed'] = array_values( array_diff( $recorded_values, $current_values ) );
		$differences[] = $difference;
	}

	private function protected_membership_values( $entries ) {
		$values = array();
		foreach ( (array) $entries as $entry ) {
			if ( ! empty( $entry['present'] ) ) {
				$values[] = sanitize_key( $entry['taxonomy'] ) . ':' . absint( $entry['term_id'] );
			}
		}
		return $values;
	}

	private function difference( $key, $label, $recorded, $current, $severity = 'blocking' ) {
		return array( 'key' => $key, 'label' => $label, 'recorded' => $recorded, 'current' => $current, 'added' => array(), 'removed' => array(), 'severity' => $severity );
	}

	private function stop( array $record, $item_id, $message ) {
		$record['status'] = 'stopped';
		$record['stopped_at'] = gmdate( 'c' );
		$record['report']['failures'][] = array( 'id' => (int) $item_id, 'message' => $message );
		$this->store->save( $record );
		return $record;
	}

	private function public_record( array $record ) {
		return array(
			'id'                => $record['id'],
			'status'            => $record['status'],
			'confirmation_text' => $record['confirmation_text'],
			'total_items'       => count( $record['items'] ),
			'processed_items'   => (int) $record['cursor'],
			'batch_size'        => self::BATCH_SIZE,
			'plan_fingerprint'  => $record['plan_fingerprint'],
			'report'            => $record['report'],
			'recovery_snapshot' => $record,
		);
	}

	private function disabled_error() {
		return new WP_Error( 'tag_steward_mutations_disabled', __( 'The emergency administrator safety lock is active, so recovery mutations are temporarily stopped.', 'tag-steward' ), array( 'status' => 403 ) );
	}

	private function acquire_lock( $lock_key ) {
		if ( add_option( $lock_key, time(), '', false ) ) {
			return true;
		}
		$created = (int) get_option( $lock_key );
		if ( $created && time() - $created > 300 ) {
			delete_option( $lock_key );
			return add_option( $lock_key, time(), '', false );
		}
		return false;
	}
}
