<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tag_Steward_Taxonomies {
	/**
	 * Return the Version 1 taxonomy allowlist.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function all() {
		return array(
			'post_tag'    => array(
				'label'       => __( 'WordPress Post Tags', 'tag-steward' ),
				'content'     => __( 'posts', 'tag-steward' ),
				'post_type'   => 'post',
				'read_cap'    => 'edit_posts',
			),
			'product_tag' => array(
				'label'       => __( 'WooCommerce Product Tags', 'tag-steward' ),
				'content'     => __( 'products', 'tag-steward' ),
				'post_type'   => 'product',
				'read_cap'    => 'edit_products',
			),
		);
	}

	/**
	 * @param string $taxonomy Taxonomy key.
	 * @return array<string,string>|WP_Error
	 */
	public static function get( $taxonomy ) {
		$all = self::all();

		if ( ! isset( $all[ $taxonomy ] ) ) {
			return new WP_Error(
				'tag_steward_invalid_taxonomy',
				__( 'Tag Steward supports only Post Tags and Product Tags.', 'tag-steward' ),
				array( 'status' => 400 )
			);
		}

		if ( ! taxonomy_exists( $taxonomy ) ) {
			return new WP_Error(
				'tag_steward_taxonomy_unavailable',
				/* translators: %s: human-readable taxonomy label. */
				sprintf( __( 'The %s taxonomy is not available.', 'tag-steward' ), $all[ $taxonomy ]['label'] ),
				array( 'status' => 404 )
			);
		}

		return $all[ $taxonomy ];
	}

	public static function can_read( $taxonomy ) {
		$config = self::get( $taxonomy );
		return ! is_wp_error( $config ) && current_user_can( $config['read_cap'] );
	}

	public static function can_mutate( $taxonomy, $edit_term = false, $delete_terms = false ) {
		if ( ! self::can_read( $taxonomy ) ) {
			return false;
		}
		$object = get_taxonomy( $taxonomy );
		if ( ! $object || ! current_user_can( $object->cap->assign_terms ) ) {
			return false;
		}
		if ( $edit_term && ! current_user_can( $object->cap->edit_terms ) ) {
			return false;
		}
		if ( $delete_terms && ! current_user_can( $object->cap->delete_terms ) ) {
			return false;
		}
		return true;
	}
}
