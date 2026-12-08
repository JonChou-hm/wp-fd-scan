<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tag_Steward_Mutation_Engine {
	const BATCH_SIZE = 10;

	private $discovery;
	private $preview;
	private $store;

	public function __construct( Tag_Steward_Discovery $discovery, Tag_Steward_Operation_Preview $preview, Tag_Steward_Operation_Store $store ) {
		$this->discovery = $discovery;
		$this->preview   = $preview;
		$this->store     = $store;
	}

	public static function enabled() {
		return defined( 'TAG_STEWARD_ENABLE_MUTATIONS' ) && true === TAG_STEWARD_ENABLE_MUTATIONS;
	}

	/**
	 * Freeze the complete unique item set. This method is read-only.
	 */
	public function prepare( array $request ) {
		if ( ! self::enabled() ) {
			return $this->disabled_error();
		}
		$taxonomy = isset( $request['taxonomy'] ) ? sanitize_key( $request['taxonomy'] ) : '';
		$operation = isset( $request['operation'] ) ? sanitize_key( $request['operation'] ) : '';
		$operation_definition = Tag_Steward_Operation_Registry::get( $operation );
		if ( ! $operation_definition ) {
			return new WP_Error( 'tag_steward_invalid_operation', __( 'Choose a supported operation.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		$edit_term = ! empty( $operation_definition['supports_term_rename'] ) && ( ! empty( $operation_definition['requires_new_name'] ) || ! empty( $request['new_name'] ) || ! empty( $request['new_slug'] ) );
		if ( ! Tag_Steward_Taxonomies::can_mutate( $taxonomy, $edit_term, false ) ) {
			return new WP_Error( 'tag_steward_mutation_capability', __( 'You do not have all capabilities required for this tag operation.', 'tag-steward' ), array( 'status' => 403 ) );
		}
		$verified = $this->preview->verify( $request );
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}
		if ( empty( $verified['all_match'] ) ) {
			return new WP_Error( 'tag_steward_prepare_drift', __( 'The preview has drifted. Build and review a new preview.', 'tag-steward' ), array( 'status' => 409 ) );
		}

		$base_request             = $request;
		$base_request['per_page'] = 100;
		unset( $base_request['expected_preflight'] );
		$items       = array();
		$first       = null;
		$total_pages = 1;
		for ( $page = 1; $page <= $total_pages; $page++ ) {
			$base_request['page'] = $page;
			$result = $this->preview->build( $base_request );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( null === $first ) {
				$first       = $result;
				$total_pages = max( 1, (int) $result['total_pages'] );
			}
			if ( ! empty( $result['blocking_conflicts'] ) || ! empty( $result['skipped'] ) ) {
				return new WP_Error( 'tag_steward_prepare_blocked', __( 'The operation has conflicts or inaccessible items and cannot be prepared.', 'tag-steward' ), array( 'status' => 409 ) );
			}
			foreach ( $result['items'] as $item ) {
				$items[ (int) $item['id'] ] = array(
					'id'                       => (int) $item['id'],
					'title'                    => $item['title'],
					'before_state'             => $item['before_state'],
					'before_state_fingerprint' => $item['before_state_fingerprint'],
					'before_state_schema'      => isset( $item['before_state_schema'] ) ? (int) $item['before_state_schema'] : Tag_Steward_Snapshot::SCHEMA_VERSION,
					'proposed_term_ids'        => array_values( array_map( 'intval', wp_list_pluck( $item['proposed_tags'], 'id' ) ) ),
					'result'                   => 'pending',
				);
			}
		}
		ksort( $items, SORT_NUMERIC );
		$fresh_ids = $this->discovery->get_affected_ids( $taxonomy, (array) $request['source_term_ids'] );
		if ( is_wp_error( $fresh_ids ) ) {
			return $fresh_ids;
		}
		$prepared_ids = array_map( 'intval', array_keys( $items ) );
		if ( count( $items ) !== (int) $first['unique_total'] || $prepared_ids !== $fresh_ids ) {
			return new WP_Error( 'tag_steward_prepare_count_drift', __( 'The complete unique item set changed while it was being prepared.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		$normalised_source_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $request['source_term_ids'] ) ) ) );
		sort( $normalised_source_ids, SORT_NUMERIC );
		$destination_term_id = 0;
		if ( ! empty( $operation_definition['requires_destination'] ) ) {
			$destination_term_id = isset( $request['destination_term_id'] ) ? absint( $request['destination_term_id'] ) : 0;
		} elseif ( ! empty( $operation_definition['destination_is_source'] ) ) {
			$destination_term_id = isset( $normalised_source_ids[0] ) ? $normalised_source_ids[0] : 0;
		}
		$new_name = ! empty( $operation_definition['supports_term_rename'] ) && isset( $request['new_name'] ) ? sanitize_text_field( $request['new_name'] ) : '';
		$new_slug = ! empty( $operation_definition['supports_term_rename'] ) && isset( $request['new_slug'] ) ? sanitize_title( $request['new_slug'] ) : '';
		$plan = array(
			'taxonomy'            => sanitize_key( $request['taxonomy'] ),
			'operation'           => sanitize_key( $request['operation'] ),
			'source_term_ids'     => $normalised_source_ids,
			'destination_term_id' => $destination_term_id,
			'new_name'            => $new_name,
			'new_slug'            => $new_slug,
		);
		$record = $this->store->create(
			array(
				'user_id'                          => get_current_user_id(),
				'status'                           => 'prepared',
				'plan'                             => $plan,
				'plan_fingerprint'                 => Tag_Steward_Snapshot::fingerprint( $plan ),
				'operation_definition_fingerprint' => $this->operation_definition_fingerprint( $operation_definition ),
				'term_state_fingerprint'           => $first['preflight']['term_state_fingerprint'],
				'term_level_actions'               => $first['term_level_actions'],
				'confirmation_text'                => $first['confirmation_text'],
				'items'                            => array_values( $items ),
				'cursor'                           => 0,
				'report'                           => array( 'successes' => array(), 'skips' => array(), 'failures' => array(), 'term_actions' => array() ),
				'term_actions_applied'             => false,
			)
		);
		return $this->public_record( $record );
	}

	public function apply_batch( array $request ) {
		if ( ! self::enabled() ) {
			return $this->disabled_error();
		}
		$record = $this->store->get( isset( $request['operation_id'] ) ? $request['operation_id'] : '' );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		$edit_term = 'rename' === $record['plan']['operation'] || ! empty( $record['plan']['new_name'] ) || ! empty( $record['plan']['new_slug'] );
		if ( ! Tag_Steward_Taxonomies::can_mutate( $record['plan']['taxonomy'], $edit_term, false ) ) {
			return new WP_Error( 'tag_steward_mutation_capability', __( 'Your capabilities changed after preparation. The operation cannot continue.', 'tag-steward' ), array( 'status' => 403 ) );
		}
		if ( ! in_array( $record['status'], array( 'prepared', 'running' ), true ) ) {
			return new WP_Error( 'tag_steward_operation_not_runnable', __( 'This operation cannot process another batch.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		$confirmation_fingerprint = isset( $request['confirmation_fingerprint'] ) ? sanitize_text_field( $request['confirmation_fingerprint'] ) : '';
		if ( empty( $request['confirmed'] ) || 64 !== strlen( $confirmation_fingerprint ) || ! hash_equals( $record['plan_fingerprint'], $confirmation_fingerprint ) ) {
			return new WP_Error( 'tag_steward_confirmation_required', __( 'The final confirmation does not match the frozen operation plan.', 'tag-steward' ), array( 'status' => 400 ) );
		}

		$lock_key = Tag_Steward_Operation_Store::PREFIX . 'lock_' . $record['id'];
		if ( ! $this->acquire_lock( $lock_key ) ) {
			return new WP_Error( 'tag_steward_operation_locked', __( 'Another batch request is already processing this operation.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		try {
			$current_definition     = Tag_Steward_Operation_Registry::get( $record['plan']['operation'] );
			$definition_fingerprint = isset( $record['operation_definition_fingerprint'] ) ? (string) $record['operation_definition_fingerprint'] : '';
			if ( ! $current_definition || 64 !== strlen( $definition_fingerprint ) || ! hash_equals( $definition_fingerprint, $this->operation_definition_fingerprint( $current_definition ) ) ) {
				$record = $this->stop( $record, (int) $record['cursor'], __( 'The operation definition changed after preparation. No further mutations were started.', 'tag-steward' ) );
				return $this->public_record( $record );
			}
			if ( 'prepared' === $record['status'] ) {
				$operation_check = $this->validate_operation_state( $record );
				if ( is_wp_error( $operation_check ) ) {
					$record = $this->stop( $record, 0, $operation_check->get_error_message() );
					return $this->public_record( $record );
				}
				$check = $this->validate_all_before_states( $record );
				if ( is_wp_error( $check ) ) {
					$record = $this->stop( $record, 0, $check->get_error_message() );
					return $this->public_record( $record );
				}
				$term_result = $this->apply_term_actions( $record );
				if ( is_wp_error( $term_result ) ) {
					$record = $this->stop( $record, 0, $term_result->get_error_message() );
					return $this->public_record( $record );
				}
				$record = $term_result;
				$record['status'] = 'running';
			}

			$end = min( count( $record['items'] ), (int) $record['cursor'] + self::BATCH_SIZE );
			for ( $index = (int) $record['cursor']; $index < $end; $index++ ) {
				$result = $this->apply_item( $record, $index );
				if ( is_wp_error( $result ) ) {
					$record = $this->stop( $record, $index, $result->get_error_message() );
					return $this->public_record( $record );
				}
				$record = $result;
				$record['cursor'] = $index + 1;
				$this->store->save( $record );
			}

			if ( (int) $record['cursor'] >= count( $record['items'] ) ) {
				$record = $this->finalise( $record );
			}
			$this->store->save( $record );
			return $this->public_record( $record );
		} finally {
			delete_option( $lock_key );
		}
	}

	private function validate_operation_state( array $record ) {
		$request = $record['plan'];
		$request['page'] = 1;
		$request['per_page'] = 100;
		$fresh = $this->preview->build( $request );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		if ( ! empty( $fresh['blocking_conflicts'] ) ) {
			return new WP_Error( 'tag_steward_new_conflict', __( 'A new blocking conflict exists. No mutations were started.', 'tag-steward' ) );
		}
		if ( ! hash_equals( $record['plan_fingerprint'], $fresh['preflight']['operation_plan_fingerprint'] ) || ! hash_equals( $record['term_state_fingerprint'], $fresh['preflight']['term_state_fingerprint'] ) ) {
			return new WP_Error( 'tag_steward_operation_state_drift', __( 'The operation plan or relevant term state changed after preparation. No mutations were started.', 'tag-steward' ) );
		}
		$fresh_ids = $this->discovery->get_affected_ids( $record['plan']['taxonomy'], $record['plan']['source_term_ids'] );
		$stored_ids = array_values( array_map( 'intval', wp_list_pluck( $record['items'], 'id' ) ) );
		if ( is_wp_error( $fresh_ids ) || $fresh_ids !== $stored_ids ) {
			return new WP_Error( 'tag_steward_item_set_drift', __( 'The complete affected item set changed after preparation. No mutations were started.', 'tag-steward' ) );
		}
		return true;
	}

	public function cancel( array $request ) {
		if ( ! self::enabled() ) {
			return $this->disabled_error();
		}
		$record = $this->store->get( isset( $request['operation_id'] ) ? $request['operation_id'] : '' );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		$lock_key = Tag_Steward_Operation_Store::PREFIX . 'lock_' . $record['id'];
		if ( ! $this->acquire_lock( $lock_key ) ) {
			return new WP_Error( 'tag_steward_operation_locked', __( 'The current batch must finish before this operation can be cancelled.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		try {
			if ( in_array( $record['status'], array( 'prepared', 'running' ), true ) ) {
				$record['status'] = 'cancelled';
				$record['cancelled_at'] = gmdate( 'c' );
				$this->store->save( $record );
			}
		} finally {
			delete_option( $lock_key );
		}
		return $this->public_record( $record );
	}

	private function validate_all_before_states( array $record ) {
		foreach ( $record['items'] as $item ) {
			$fresh = $this->fresh_item( $record['plan']['taxonomy'], $item['id'] );
			if ( is_wp_error( $fresh ) || ! hash_equals( $item['before_state_fingerprint'], $fresh['fingerprint'] ) ) {
				/* translators: %d: content item ID. */
				return new WP_Error( 'tag_steward_before_state_drift', sprintf( __( 'Item %d changed after preparation. No mutations were started.', 'tag-steward' ), $item['id'] ) );
			}
		}
		return true;
	}

	private function apply_term_actions( array $record ) {
		foreach ( $record['term_level_actions'] as $action ) {
			$result = wp_update_term( $action['term_id'], $record['plan']['taxonomy'], array( 'name' => $action['proposed_name'], 'slug' => $action['proposed_slug'] ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$fresh = get_term( $action['term_id'], $record['plan']['taxonomy'] );
			if ( ! $fresh instanceof WP_Term || $fresh->name !== $action['proposed_name'] || $fresh->slug !== $action['proposed_slug'] ) {
				return new WP_Error( 'tag_steward_term_verification_failed', __( 'The destination term rename did not verify. The operation has stopped.', 'tag-steward' ) );
			}
			$record['report']['term_actions'][] = array(
				'type'          => 'rename_term',
				'term_id'       => $action['term_id'],
				'current_name'  => $action['current_name'],
				'current_slug'  => $action['current_slug'],
				'proposed_name' => $action['proposed_name'],
				'proposed_slug' => $action['proposed_slug'],
				'result'        => 'success',
				'changed_at'    => gmdate( 'c' ),
			);
		}
		$record['term_actions_applied'] = true;
		return $record;
	}

	private function apply_item( array $record, $index ) {
		$item     = $record['items'][ $index ];
		$taxonomy = $record['plan']['taxonomy'];
		$fresh    = $this->fresh_item( $taxonomy, $item['id'] );
		if ( is_wp_error( $fresh ) || ! hash_equals( $item['before_state_fingerprint'], $fresh['fingerprint'] ) ) {
			/* translators: %d: content item ID. */
			return new WP_Error( 'tag_steward_item_drift', sprintf( __( 'Item %d changed before its update.', 'tag-steward' ), $item['id'] ) );
		}

		$current_ids  = $fresh['state']['selected_taxonomy_term_ids'];
		$proposed_ids = array_values( array_unique( array_map( 'intval', $item['proposed_term_ids'] ) ) );
		sort( $proposed_ids, SORT_NUMERIC );
		if ( $current_ids !== $proposed_ids ) {
			$updated = wp_set_object_terms( $item['id'], $proposed_ids, $taxonomy, false );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}

		$after = $this->fresh_item( $taxonomy, $item['id'] );
		if ( is_wp_error( $after ) ) {
			return $after;
		}
		$verification = $this->verify_after( $item['before_state'], $after['state'], $proposed_ids );
		if ( is_wp_error( $verification ) ) {
			return $verification;
		}
		$record['items'][ $index ]['result'] = $current_ids === $proposed_ids ? 'skipped_no_change' : 'success';
		$record['items'][ $index ]['after_state'] = $after['state'];
		$record['items'][ $index ]['after_state_fingerprint'] = $after['fingerprint'];
		$record['items'][ $index ]['verification'] = $verification;
		$bucket = $current_ids === $proposed_ids ? 'skips' : 'successes';
		$record['report'][ $bucket ][] = array( 'id' => $item['id'], 'title' => $item['title'], 'result' => $record['items'][ $index ]['result'], 'verification' => $verification );
		return $record;
	}

	private function verify_after( array $before, array $after, array $proposed_ids ) {
		$preserved = array( 'content_id', 'content_type', 'selected_taxonomy', 'status', 'parent_id', 'product_type', 'catalog_visibility', 'category_ids', 'all_taxonomy_term_ids', 'grouped_parent_ids', 'grouped_child_ids', 'protected_classification_state', 'content_properties', 'product_safety_state' );
		$checks = array();
		foreach ( $preserved as $field ) {
			$before_value = $before[ $field ];
			$after_value  = $after[ $field ];
			if ( 'all_taxonomy_term_ids' === $field ) {
				$taxonomy = $before['selected_taxonomy'];
				unset( $before_value[ $taxonomy ], $after_value[ $taxonomy ] );
			}
			if ( Tag_Steward_Snapshot::fingerprint( $before_value ) !== Tag_Steward_Snapshot::fingerprint( $after_value ) ) {
				/* translators: %s: internal invariant field name. */
				return new WP_Error( 'tag_steward_invariant_drift', sprintf( __( 'Unexpected drift detected in %s. The operation has stopped.', 'tag-steward' ), $field ) );
			}
			$checks[ $field ] = true;
		}
		if ( $after['selected_taxonomy_term_ids'] !== $proposed_ids ) {
			return new WP_Error( 'tag_steward_target_verification_failed', __( 'The requested tag assignments did not verify. The operation has stopped.', 'tag-steward' ) );
		}
		$checks['requested_tag_state'] = true;
		return $checks;
	}

	private function fresh_item( $taxonomy, $id ) {
		$item = $this->discovery->get_content_snapshot( $taxonomy, $id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$state = Tag_Steward_Snapshot::before_state( $item );
		return array( 'state' => $state, 'fingerprint' => Tag_Steward_Snapshot::fingerprint( $state ) );
	}

	private function stop( array $record, $index, $message ) {
		$record['status'] = 'stopped';
		$record['stopped_at'] = gmdate( 'c' );
		$record['report']['failures'][] = array( 'id' => isset( $record['items'][ $index ]['id'] ) ? $record['items'][ $index ]['id'] : 0, 'message' => $message );
		$this->store->save( $record );
		return $record;
	}

	private function finalise( array $record ) {
		$record['status']       = 'completed';
		$record['completed_at'] = gmdate( 'c' );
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
		return new WP_Error( 'tag_steward_mutations_disabled', __( 'The emergency administrator safety lock is active, so tag mutations are temporarily stopped.', 'tag-steward' ), array( 'status' => 403 ) );
	}

	private function operation_definition_fingerprint( array $definition ) {
		unset( $definition['label'] );
		return Tag_Steward_Snapshot::fingerprint( $definition );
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
