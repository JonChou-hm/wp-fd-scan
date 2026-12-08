<?php
/**
 * Tool: list_taxonomies — fallback for term disambiguation.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_List_Taxonomies
 */
class Kinedio_Tool_List_Taxonomies extends Kinedio_Tool_Abstract {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'list_taxonomies';
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'Search taxonomy terms by optional substring (name/slug). Use when a user term is not in the snapshot or is ambiguous.';
	}

	/**
	 * Schema.
	 *
	 * @return array
	 */
	public function get_input_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'search'   => array( 'type' => 'string' ),
				'taxonomy' => array(
					'type'        => 'string',
					'description' => 'product_cat, product_tag, or pa_* attribute taxonomy.',
				),
				'limit'    => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 50,
				),
			),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function execute( array $input ) {
		$limit  = isset( $input['limit'] ) ? max( 1, min( 50, (int) $input['limit'] ) ) : 25;
		$search = isset( $input['search'] ) ? sanitize_text_field( $input['search'] ) : '';
		$tax    = isset( $input['taxonomy'] ) ? sanitize_key( $input['taxonomy'] ) : '';

		$taxonomies = array();
		if ( '' !== $tax && taxonomy_exists( $tax ) ) {
			if ( ! class_exists( 'Kinedio_Catalog_Visibility' ) || Kinedio_Catalog_Visibility::is_taxonomy_allowed( $tax ) ) {
				$taxonomies = array( $tax );
			}
		} elseif ( class_exists( 'Kinedio_Catalog_Visibility' ) ) {
			$taxonomies = Kinedio_Catalog_Visibility::allowed_product_taxonomies();
		} else {
			$taxonomies = array( 'product_cat', 'product_tag' );
			foreach ( wc_get_attribute_taxonomies() as $attr ) {
				$taxonomies[] = wc_attribute_taxonomy_name( $attr->attribute_name );
			}
		}

		$out_terms = array();

		foreach ( $taxonomies as $tname ) {
			if ( ! taxonomy_exists( $tname ) ) {
				continue;
			}
			$args = array(
				'taxonomy'   => $tname,
				'hide_empty' => true,
				'number'     => $limit,
			);
			if ( '' !== $search ) {
				$args['search'] = $search;
			}
			$terms = get_terms( $args );
			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				$out_terms[] = array(
					'taxonomy' => $tname,
					'slug'     => $term->slug,
					'label'    => $term->name,
					'count'    => (int) $term->count,
				);
			}
		}

		return array(
			'ok'    => true,
			'terms' => array_slice( $out_terms, 0, $limit ),
		);
	}
}
