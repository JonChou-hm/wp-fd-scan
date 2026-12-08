<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tag_Steward_Protected {
	const OPTION_NAME = 'tag_steward_protected_classifications_v1';

	/**
	 * @return array<int,array{scope:string,taxonomy:string,term_id:int}>
	 */
	public static function get_entries() {
		$stored = get_option( self::OPTION_NAME, array() );
		$valid  = array();
		foreach ( is_array( $stored ) ? $stored : array() as $entry ) {
			$scope    = isset( $entry['scope'] ) ? sanitize_key( $entry['scope'] ) : 'product_tag';
			$taxonomy = isset( $entry['taxonomy'] ) ? sanitize_key( $entry['taxonomy'] ) : '';
			$term_id  = isset( $entry['term_id'] ) ? absint( $entry['term_id'] ) : 0;
			if ( self::is_allowed_taxonomy( $taxonomy, $scope ) && $term_id && term_exists( $term_id, $taxonomy ) ) {
				$valid[ $scope . ':' . $taxonomy . ':' . $term_id ] = array( 'scope' => $scope, 'taxonomy' => $taxonomy, 'term_id' => $term_id );
			}
		}
		return array_values( $valid );
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_enriched_entries( $scope = '' ) {
		$entries = array();
		foreach ( self::get_entries() as $entry ) {
			if ( $scope && $entry['scope'] !== $scope ) {
				continue;
			}
			$term     = get_term( $entry['term_id'], $entry['taxonomy'] );
			$taxonomy = get_taxonomy( $entry['taxonomy'] );
			if ( $term instanceof WP_Term && $taxonomy ) {
				$entries[] = array(
					'scope'          => $entry['scope'],
					'taxonomy'       => $entry['taxonomy'],
					'taxonomy_label' => $taxonomy->labels->singular_name,
					'term_id'        => (int) $term->term_id,
					'term_name'      => $term->name,
					'term_slug'      => $term->slug,
				);
			}
		}
		return $entries;
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	public static function available_taxonomies( $scope ) {
		$post_type = self::post_type_for_scope( $scope );
		if ( ! $post_type ) {
			return array();
		}
		$available = array();
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $key => $taxonomy ) {
			if ( ! self::is_allowed_taxonomy( $key, $scope ) ) {
				continue;
			}
			$available[] = array(
				'key'   => $key,
				'label' => $taxonomy->labels->singular_name,
			);
		}
		usort( $available, static function ( $a, $b ) { return strcasecmp( $a['label'], $b['label'] ); } );
		return $available;
	}

	/**
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function available_terms( $taxonomy, $scope ) {
		if ( ! self::is_allowed_taxonomy( $taxonomy, $scope ) ) {
			return new WP_Error( 'tag_steward_invalid_classification_taxonomy', __( 'That content classification is not available for protection in the selected operating mode.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		$terms = get_terms(
			array(
				'taxonomy'        => $taxonomy,
				'hide_empty'      => false,
				'orderby'         => 'name',
				'order'           => 'ASC',
				'suppress_filter' => true,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		return array_map(
			static function ( WP_Term $term ) {
				return array( 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug );
			},
			$terms
		);
	}

	/**
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function save_entries( array $entries, $scope ) {
		if ( ! self::post_type_for_scope( $scope ) ) {
			return new WP_Error( 'tag_steward_invalid_protected_scope', __( 'Choose a supported operating mode before saving Protected Classifications.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		$clean = array();
		foreach ( self::get_entries() as $existing ) {
			if ( $existing['scope'] !== $scope ) {
				$clean[ $existing['scope'] . ':' . $existing['taxonomy'] . ':' . $existing['term_id'] ] = $existing;
			}
		}
		foreach ( $entries as $entry ) {
			$taxonomy = isset( $entry['taxonomy'] ) ? sanitize_key( $entry['taxonomy'] ) : '';
			$term_id  = isset( $entry['term_id'] ) ? absint( $entry['term_id'] ) : 0;
			if ( ! self::is_allowed_taxonomy( $taxonomy, $scope ) || ! $term_id || ! term_exists( $term_id, $taxonomy ) ) {
				return new WP_Error( 'tag_steward_invalid_protected_classification', __( 'A protected classification selection is invalid.', 'tag-steward' ), array( 'status' => 400 ) );
			}
			$clean[ $scope . ':' . $taxonomy . ':' . $term_id ] = array( 'scope' => $scope, 'taxonomy' => $taxonomy, 'term_id' => $term_id );
		}
		update_option( self::OPTION_NAME, array_values( $clean ), false );
		return self::get_enriched_entries( $scope );
	}

	public static function is_allowed_taxonomy( $taxonomy, $scope ) {
		$post_type = self::post_type_for_scope( $scope );
		if ( ! $post_type || ! taxonomy_exists( $taxonomy ) || ! is_object_in_taxonomy( $post_type, $taxonomy ) ) {
			return false;
		}
		if ( in_array( $taxonomy, array( 'post_tag', 'product_tag', 'post_format', 'product_type', 'product_visibility' ), true ) ) {
			return false;
		}
		$object = get_taxonomy( $taxonomy );
		return $object && ( $object->show_ui || ( function_exists( 'taxonomy_is_product_attribute' ) && taxonomy_is_product_attribute( $taxonomy ) ) );
	}

	private static function post_type_for_scope( $scope ) {
		return array( 'post_tag' => 'post', 'product_tag' => 'product' )[ sanitize_key( $scope ) ] ?? '';
	}
}
