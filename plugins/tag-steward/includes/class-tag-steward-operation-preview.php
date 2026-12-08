<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tag_Steward_Operation_Preview {
	private $discovery;

	public function __construct( Tag_Steward_Discovery $discovery ) {
		$this->discovery = $discovery;
	}

	/**
	 * Build a proposed-state preview without changing WordPress data.
	 *
	 * @param array<string,mixed> $request Operation request.
	 * @return array<string,mixed>|WP_Error
	 */
	public function build( array $request ) {
		$taxonomy  = isset( $request['taxonomy'] ) ? sanitize_key( $request['taxonomy'] ) : '';
		$operation = isset( $request['operation'] ) ? sanitize_key( $request['operation'] ) : '';
		$source_ids = array_values( array_unique( array_filter( array_map( 'absint', isset( $request['source_term_ids'] ) ? (array) $request['source_term_ids'] : array() ) ) ) );
		$requested_destination_id = isset( $request['destination_term_id'] ) ? absint( $request['destination_term_id'] ) : 0;
		$new_name = isset( $request['new_name'] ) ? sanitize_text_field( $request['new_name'] ) : '';
		$new_slug = isset( $request['new_slug'] ) ? sanitize_title( $request['new_slug'] ) : '';
		$page = isset( $request['page'] ) ? max( 1, absint( $request['page'] ) ) : 1;
		$per_page = isset( $request['per_page'] ) ? min( 100, max( 1, absint( $request['per_page'] ) ) ) : 50;

		$config = Tag_Steward_Taxonomies::get( $taxonomy );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$operation_definition = Tag_Steward_Operation_Registry::get( $operation );
		if ( ! $operation_definition ) {
			return new WP_Error( 'tag_steward_invalid_operation', __( 'Choose a supported operation.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		if ( empty( $operation_definition['supports_term_rename'] ) ) {
			$new_name = '';
			$new_slug = '';
		}
		$source_count = count( $source_ids );
		if ( ! empty( $operation_definition['requires_single_source'] ) && 1 !== $source_count ) {
			$message = __( 'Rename operates on exactly one source tag. Select one tag to rename.', 'tag-steward' );
			return new WP_Error( 'tag_steward_invalid_sources', $message, array( 'status' => 400 ) );
		}
		if ( 0 === $source_count ) {
			$message = __( 'Select at least one source tag for this operation.', 'tag-steward' );
			return new WP_Error( 'tag_steward_invalid_sources', $message, array( 'status' => 400 ) );
		}
		$destination_id = ! empty( $operation_definition['requires_destination'] ) ? $requested_destination_id : 0;
		if ( ! empty( $operation_definition['destination_is_source'] ) ) {
			$destination_id = $source_ids[0];
		}
		$raw_new_slug = ! empty( $operation_definition['supports_term_rename'] ) && isset( $request['new_slug'] ) ? trim( (string) $request['new_slug'] ) : '';
		if ( '' !== $raw_new_slug && '' === $new_slug ) {
			return new WP_Error( 'tag_steward_invalid_slug', __( 'The proposed slug contains no characters WordPress can use. Generate or enter a different slug.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		if ( strlen( $new_slug ) > 200 ) {
			return new WP_Error( 'tag_steward_slug_too_long', __( 'The sanitised proposed slug exceeds WordPress\'s 200-character limit. Shorten the name or enter a shorter slug.', 'tag-steward' ), array( 'status' => 400 ) );
		}

		$source_terms = $this->get_terms( $source_ids, $taxonomy );
		if ( is_wp_error( $source_terms ) ) {
			return $source_terms;
		}

		$destination = null;
		if ( ! empty( $operation_definition['requires_destination'] ) ) {
			$destination = get_term( $destination_id, $taxonomy );
			if ( ! $destination instanceof WP_Term ) {
				return new WP_Error( 'tag_steward_invalid_destination', __( 'Choose a destination tag from the selected taxonomy.', 'tag-steward' ), array( 'status' => 400 ) );
			}
		}

		if ( ! empty( $operation_definition['destination_is_source'] ) ) {
			$destination = $source_terms[0];
			if ( ! empty( $operation_definition['requires_new_name'] ) && '' === $new_name ) {
				return new WP_Error( 'tag_steward_rename_name_required', __( 'Enter the proposed tag name.', 'tag-steward' ), array( 'status' => 400 ) );
			}
		}
		$global_conflicts = $this->term_conflicts( $taxonomy, $destination, $new_name, $new_slug );
		$protected_conflicts = $this->protected_source_conflicts( $taxonomy, $operation_definition, $source_ids, $destination_id );
		$global_conflicts = array_merge( $global_conflicts, $protected_conflicts );

		$affected = $this->discovery->get_affected_content( $taxonomy, $source_ids, $page, $per_page );
		if ( is_wp_error( $affected ) ) {
			return $affected;
		}

		$proposed_destination = $destination ? $this->term_array( $destination ) : null;
		if ( $proposed_destination && $new_name ) {
			$proposed_destination['name'] = $new_name;
		}
		if ( $proposed_destination && $new_slug ) {
			$proposed_destination['slug'] = $new_slug;
		}

		$items = array_map(
			function ( $item ) use ( $operation_definition, $source_ids, $destination_id, $proposed_destination ) {
				return $this->propose_item( $item, $operation_definition, $source_ids, $destination_id, $proposed_destination );
			},
			$affected['items']
		);
		$items = Tag_Steward_Snapshot::attach_item_snapshots( $items );

		$normalised_plan = array(
			'taxonomy'            => $taxonomy,
			'operation'           => $operation,
			'source_term_ids'     => $source_ids,
			'destination_term_id' => $destination_id,
			'new_name'            => $new_name,
			'new_slug'            => $new_slug,
		);
		sort( $normalised_plan['source_term_ids'], SORT_NUMERIC );
		$preflight = Tag_Steward_Snapshot::build_preflight(
			$normalised_plan,
			$source_terms,
			$destination,
			$items,
			$affected['page'],
			$affected['total_pages'],
			$affected['unique_total']
		);

		return array(
			'read_only'          => true,
			'can_apply'          => false,
			'taxonomy'           => $taxonomy,
			'taxonomy_label'     => $config['label'],
			'operation'          => $operation,
			'source_terms'       => array_map( array( $this, 'term_array' ), $source_terms ),
			'destination_term'    => $destination ? $this->term_array( $destination ) : null,
			'proposed_destination' => $proposed_destination,
			'unique_total'       => $affected['unique_total'],
			'status_counts'      => $affected['status_counts'],
			'page'               => $affected['page'],
			'per_page'           => $affected['per_page'],
			'total_pages'        => $affected['total_pages'],
			'items'              => $items,
			'skipped'            => $affected['skipped'],
			'global_conflicts'   => $global_conflicts,
			'blocking_conflicts' => count( array_filter( $global_conflicts, static function ( $conflict ) { return ! empty( $conflict['blocking'] ); } ) ),
			'confirmation_text'  => $this->confirmation_text( $operation_definition, $source_terms, $proposed_destination, $affected['unique_total'] ),
			'term_level_actions' => $this->term_level_actions( $destination, $proposed_destination ),
			'preflight'          => $preflight,
		);
	}

	/**
	 * Rebuild a proposal and compare its current fingerprints with a prior preview.
	 *
	 * @param array<string,mixed> $request Operation request plus expected_preflight.
	 * @return array<string,mixed>|WP_Error
	 */
	public function verify( array $request ) {
		$expected = isset( $request['expected_preflight'] ) && is_array( $request['expected_preflight'] ) ? $request['expected_preflight'] : array();
		$fresh    = $this->build( $request );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		$fields = array( 'operation_plan_fingerprint', 'term_state_fingerprint', 'batch_fingerprint' );
		$matches = array();
		foreach ( $fields as $field ) {
			$expected_value = isset( $expected[ $field ] ) ? (string) $expected[ $field ] : '';
			$actual_value   = isset( $fresh['preflight'][ $field ] ) ? (string) $fresh['preflight'][ $field ] : '';
			$matches[ $field ] = 64 === strlen( $expected_value ) && hash_equals( $expected_value, $actual_value );
		}
		$all_match = ! in_array( false, $matches, true );

		return array(
			'read_only'        => true,
			'can_apply'        => false,
			'mutation_enabled' => Tag_Steward_Mutation_Engine::enabled(),
			'all_match'        => $all_match,
			'matches'          => $matches,
			'fresh_preflight'  => $fresh['preflight'],
			'blocking'         => ! $all_match,
			'note'             => $all_match
				? __( 'The plan, relevant terms and current batch still match the earlier preview. This verification remains read-only.', 'tag-steward' )
				: __( 'State drift was detected. A future Apply action would be blocked and a new preview would be required.', 'tag-steward' ),
		);
	}

	private function get_terms( array $ids, $taxonomy ) {
		$terms = array();
		foreach ( $ids as $id ) {
			$term = get_term( $id, $taxonomy );
			if ( ! $term instanceof WP_Term ) {
				return new WP_Error( 'tag_steward_invalid_source_term', __( 'A selected source tag is invalid for the selected taxonomy.', 'tag-steward' ), array( 'status' => 400 ) );
			}
			$terms[] = $term;
		}
		return $terms;
	}

	private function term_conflicts( $taxonomy, $destination, $new_name, $new_slug ) {
		$conflicts = array();
		if ( ! $destination || ( ! $new_name && ! $new_slug ) ) {
			return $conflicts;
		}
		if ( $new_name ) {
			$existing = get_term_by( 'name', $new_name, $taxonomy );
			if ( $existing && (int) $existing->term_id !== (int) $destination->term_id ) {
				$taxonomy_label = $this->taxonomy_term_label( $taxonomy );
				/* translators: 1: proposed name, 2: taxonomy label, 3: conflicting term name, 4: conflicting term ID, 5: conflicting term slug. */
				$conflicts[] = array( 'blocking' => true, 'code' => 'name_collision', 'conflicting_term_id' => (int) $existing->term_id, 'message' => sprintf( __( 'Cannot use name “%1$s”. %2$s “%3$s” already uses it as term ID %4$d (slug: %5$s).', 'tag-steward' ), $new_name, $taxonomy_label, $existing->name, $existing->term_id, $existing->slug ) );
			}
		}
		if ( $new_slug ) {
			$existing = get_term_by( 'slug', $new_slug, $taxonomy );
			if ( $existing && (int) $existing->term_id !== (int) $destination->term_id ) {
				$taxonomy_label = $this->taxonomy_term_label( $taxonomy );
				/* translators: 1: proposed slug, 2: taxonomy label, 3: conflicting term name, 4: conflicting term ID. */
				$conflicts[] = array( 'blocking' => true, 'code' => 'slug_collision', 'conflicting_term_id' => (int) $existing->term_id, 'message' => sprintf( __( 'Cannot use slug “%1$s”. %2$s “%3$s” already uses it as term ID %4$d.', 'tag-steward' ), $new_slug, $taxonomy_label, $existing->name, $existing->term_id ) );
			}
		}
		return $conflicts;
	}

	private function taxonomy_term_label( $taxonomy ) {
		if ( 'product_tag' === $taxonomy ) {
			return __( 'WooCommerce Product Tag', 'tag-steward' );
		}
		if ( 'post_tag' === $taxonomy ) {
			return __( 'WordPress Post Tag', 'tag-steward' );
		}
		return $taxonomy;
	}

	private function protected_source_conflicts( $taxonomy, array $definition, array $source_ids, $destination_id ) {
		if ( 'product_tag' !== $taxonomy || in_array( $definition['assignment_mode'], array( 'add', 'rename' ), true ) ) {
			return array();
		}
		$removed_ids = $source_ids;
		$conflicts = array();
		foreach ( Tag_Steward_Protected::get_enriched_entries( $taxonomy ) as $entry ) {
			if ( 'product_tag' === $entry['taxonomy'] && in_array( $entry['term_id'], $removed_ids, true ) ) {
				/* translators: %s: protected term name. */
				$conflicts[] = array( 'blocking' => true, 'code' => 'protected_source', 'message' => sprintf( __( '%s is a Protected Classification and cannot be removed while protected.', 'tag-steward' ), $entry['term_name'] ) );
			}
		}
		return $conflicts;
	}

	private function propose_item( array $item, array $definition, array $source_ids, $destination_id, $proposed_destination ) {
		$current = array();
		foreach ( $item['current_tags'] as $term ) {
			$current[ (int) $term['id'] ] = $term;
		}
		$proposed = $current;
		$removed  = array();
		$added    = array();

		$assignment_mode = $definition['assignment_mode'];
		if ( 'add' === $assignment_mode ) {
			if ( $proposed_destination ) {
				if ( ! isset( $proposed[ $destination_id ] ) ) {
					$added[] = $proposed_destination;
				}
				$proposed[ $destination_id ] = $proposed_destination;
			}
		} elseif ( 'rename' === $assignment_mode ) {
			$term_id = $source_ids[0];
			if ( isset( $proposed[ $term_id ] ) && $proposed_destination ) {
				$proposed[ $term_id ] = $proposed_destination;
			}
		} elseif ( 'remove' === $assignment_mode ) {
			foreach ( $source_ids as $term_id ) {
				if ( isset( $proposed[ $term_id ] ) ) {
					$removed[] = $proposed[ $term_id ];
					unset( $proposed[ $term_id ] );
				}
			}
		}

		ksort( $proposed, SORT_NUMERIC );
		$item['proposed_tags'] = array_values( $proposed );
		$item['removed_tags']  = $removed;
		$item['added_tags']    = $added;
		$item['duplicate_assignment_avoided'] = 'add' === $assignment_mode && isset( $current[ $destination_id ] );
		$item['invariants'] = array(
			'status_unchanged'                    => true,
			'categories_unchanged'                => true,
			'non_target_taxonomies_unchanged'     => true,
			'product_type_unchanged'              => true,
			'catalog_visibility_unchanged'         => true,
			'product_relationships_unchanged'      => true,
			'protected_classifications_unchanged'  => true,
		);
		return $item;
	}

	public function term_array( WP_Term $term ) {
		return array( 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug );
	}

	private function term_level_actions( $destination, $proposed_destination ) {
		$actions = array();
		if ( $destination instanceof WP_Term && $proposed_destination && ( $destination->name !== $proposed_destination['name'] || $destination->slug !== $proposed_destination['slug'] ) ) {
			$actions[] = array(
				'type'          => 'rename_term',
				'term_id'       => (int) $destination->term_id,
				'current_name'  => $destination->name,
				'proposed_name' => $proposed_destination['name'],
				'current_slug'  => $destination->slug,
				'proposed_slug' => $proposed_destination['slug'],
				'note'          => __( 'This is one term-level action, not one rename per affected item.', 'tag-steward' ),
			);
		}
		return $actions;
	}

	private function confirmation_text( array $definition, array $sources, $destination, $total ) {
		$source_names = implode( ', ', array_map( static function ( WP_Term $term ) { return '“' . $term->name . '”'; }, $sources ) );
		if ( 'remove' === $definition['assignment_mode'] ) {
			/* translators: 1: comma-separated source tag names, 2: number of unique affected items. */
			return sprintf( __( 'Remove %1$s from %2$d unique items?', 'tag-steward' ), $source_names, $total );
		}
		if ( 'add' === $definition['assignment_mode'] ) {
			/* translators: 1: destination tag name, 2: number of unique affected items, 3: comma-separated scope tag names. */
			return sprintf( __( 'Add “%1$s” to %2$d unique items found through scope tags %3$s?', 'tag-steward' ), $destination['name'], $total, $source_names );
		}
		if ( 'rename' === $definition['assignment_mode'] ) {
			/* translators: 1: source tag name, 2: proposed destination name, 3: number of affected items. */
			return sprintf( __( 'Rename %1$s to “%2$s”, affecting %3$d unique items?', 'tag-steward' ), $source_names, $destination['name'], $total );
		}
		return '';
	}
}
