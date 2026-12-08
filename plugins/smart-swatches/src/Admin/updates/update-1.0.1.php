<?php
/**
 * Update version.
 *
 * @package    smart-swatches
 * @subpackage smart-swatches/admin
 * @author     ShapedPlugin<support@shapedplugin.com>
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Cannot access directly.

update_option( 'smart_swatches_version', '1.0.1' );
update_option( 'smart_swatches_db_version', '1.0.1' );

// Updater for the primary key of the attributes option.
add_action(
	'init',
	function () {
		// Get all product attribute taxonomies.
		$attribute_taxonomies = wc_get_attribute_taxonomies();

		if ( ! is_wp_error( $attribute_taxonomies ) && ! empty( $attribute_taxonomies ) ) {
			foreach ( $attribute_taxonomies as $attribute ) {
				if ( ! isset( $attribute->attribute_name ) ) {
					continue;
				}

				$taxonomy = 'pa_' . $attribute->attribute_name;
				$terms    = get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => false, // Include empty terms.
					)
				);

				if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
					foreach ( $terms as $term ) {

						if ( ! isset( $term->term_id ) || ! isset( $term->taxonomy ) ) {
							continue;
						}

						$attribute_item_options = get_term_meta( $term->term_id, 'ssp_attribute_options_' . $term->taxonomy, true );

						$old_smart_swatch_image = isset( $attribute_item_options['smart_swatches_image'] ) ? $attribute_item_options['smart_swatches_image'] : '';

						if ( ! empty( $old_smart_swatch_image ) ) {
							$attribute_item_options['smart_swatch_image'] = $old_smart_swatch_image;
							update_term_meta( $term->term_id, 'ssp_attribute_options_' . $term->taxonomy, $attribute_item_options );
						}
					}
				}
			}
		}
	}
);
