<?php
/**
 * Location taxonomy registration and admin/meta handlers.
 *
 * @package Zeventra
 */

namespace Zeventra\CPT\Taxonomies;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Location taxonomy.
 */
class Location {

    /**
     * Bootstrap the taxonomy.
     *
     * @return void
     */
    public static function init() {
        new self();
    }

    public function __construct() {

        // Register taxonomy
        add_action( 'init', [ $this, 'zozo_eb_register_location_taxonomy' ] );

        // Add custom fields (ADD screen)
        add_action( 'zozo_location_add_form_fields', [ $this, 'zozo_eb_add_location_custom_fields' ] );

        // Edit custom fields (EDIT screen)
        add_action( 'zozo_location_edit_form_fields', [ $this, 'zozo_eb_edit_location_custom_fields' ] );

        // Save term meta
        add_action( 'created_zozo_location', [ $this, 'zozo_eb_save_location_meta' ], 10, 2 );
        add_action( 'edited_zozo_location',  [ $this, 'zozo_eb_save_location_meta' ], 10, 2 );

        add_action( 'update_option_zozo_eventcalendar', [ $this, 'zozo_flush_rewrite_rules_on_settings_update' ], 10, 3 );
    }

    /* 
     * Register Location Taxonomy
    */
    public function zozo_eb_register_location_taxonomy() {
 
    	$settings = get_option( 'zozo_eventcalendar', array() );

        $location_slug = ! empty( $settings['zozo_locations_rewrite_slug'] )
            ? sanitize_title( $settings['zozo_locations_rewrite_slug'] )
            : 'location';

        $labels = [
            'name'          => __( 'Locations', 'zeventra' ),
            'singular_name' => __( 'Location', 'zeventra' ),
            'menu_name'     => __( 'Locations', 'zeventra' ),
            'search_items'  => __( 'Search Locations', 'zeventra' ),
            'all_items'     => __( 'All Locations', 'zeventra' ),
            'edit_item'     => __( 'Edit Location', 'zeventra' ),
            'update_item'   => __( 'Update Location', 'zeventra' ),
            'add_new_item'  => __( 'Add Location', 'zeventra' ),
            'new_item_name' => __( 'New Location Name', 'zeventra' ),
            'not_found'     => __( 'No locations found.', 'zeventra' ),
        ];

        register_taxonomy(
            'zozo_location',
            'zozo_event',
            [
                'labels'            => $labels,
                'hierarchical'      => true,
                'show_ui'           => true,
                'show_admin_column' => true,
                'rewrite' => [
                    'slug'       => $location_slug,
                    'with_front' => false,
                ],
                'show_in_menu'      => 'edit.php?post_type=zozo_event',
                'capabilities' => [
                    'manage_terms' => 'manage_event_locations',
                    'edit_terms'   => 'edit_locations',
                    'delete_terms' => 'delete_locations',
                    'assign_terms' => 'assign_event_locations',
                ],
            ]
        );
    }

    /**
     * Flush rewrite rules when the location slug changes.
     *
     * @param string $option    Option name.
     * @param mixed  $old_value Previous option value.
     * @param mixed  $value     New option value.
     * @return void
     */
    public function zozo_flush_rewrite_rules_on_settings_update( $option, $old_value, $value ) {

        if ( 'zozo_eventcalendar' !== $option ) {
            return;
        }

        $old_value = is_array( $old_value ) ? $old_value : array();
        $value     = is_array( $value ) ? $value : array();

        $old_slug = ! empty( $old_value['zozo_locations_rewrite_slug'] )
            ? sanitize_title( $old_value['zozo_locations_rewrite_slug'] )
            : 'location';

        $new_slug = ! empty( $value['zozo_locations_rewrite_slug'] )
            ? sanitize_title( $value['zozo_locations_rewrite_slug'] )
            : 'location';

        if ( $old_slug === $new_slug ) {
            return;
        }

        if ( taxonomy_exists( 'zozo_location' ) ) {
            unregister_taxonomy( 'zozo_location' );
        }

        $this->zozo_eb_register_location_taxonomy();

        flush_rewrite_rules( false );
    }

    /* 
     * ADD Location Fields
    */
    public function zozo_eb_add_location_custom_fields() {

        // NONCE 
        wp_nonce_field(
            'zozo_eb_save_location_meta',
            'zozo_eb_location_meta_nonce'
        );
        ?>

        <h3><?php esc_html_e( 'Additional Location Information', 'zeventra' ); ?></h3>

        <div class="form-field">
            <label><?php esc_html_e( 'State', 'zeventra' ); ?></label>
            <input type="text" name="location_state">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'City', 'zeventra' ); ?></label>
            <input type="text" name="location_city">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Country', 'zeventra' ); ?></label>
            <input type="text" name="location_country">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Latitude', 'zeventra' ); ?></label>
            <input type="text" name="location_latitude">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Longitude', 'zeventra' ); ?></label>
            <input type="text" name="location_longitude">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Thumbnail', 'zeventra' ); ?></label>
            <input type="hidden" name="location_thumbnail" id="location_thumbnail">
            <button type="button" class="button" id="upload_location_thumbnail">
                <?php esc_html_e( 'Upload/Add Image', 'zeventra' ); ?>
            </button>
            <div id="location_thumbnail_preview"></div>
        </div>

        <?php
    }

    /* 
     * SAVE Location Meta
    */
    public function zozo_eb_save_location_meta( $term_id, $tt_id ) {

        // NONCE CHECK
        if (
            ! isset( $_POST['zozo_eb_location_meta_nonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field( wp_unslash( $_POST['zozo_eb_location_meta_nonce'] ) ),
                'zozo_eb_save_location_meta'
            )
        ) {
            return;
        }


        // Capability check
        if ( ! current_user_can( 'edit_term', $term_id ) ) {
            return;
        }

        $map = [
            'state'     => 'sanitize_text_field',
            'city'      => 'sanitize_text_field',
            'country'   => 'sanitize_text_field',
            'thumbnail' => 'absint',
        ];

        foreach ( $map as $key => $callback ) {

            if ( ! isset( $_POST[ "location_$key" ] ) ) {
                continue;
            }

            $raw   = sanitize_text_field( wp_unslash( $_POST[ "location_$key" ] ) );
            $value = is_callable( $callback ) ? call_user_func( $callback, $raw ) : sanitize_text_field( $raw );

            update_term_meta( $term_id, "location_$key", $value );
        }

		/*
		 * Coordinates: empty clears; valid numeric in-range saves; invalid leaves
		 * existing meta unchanged (never write 0 as a silent substitute).
		 */
		if ( isset( $_POST['location_latitude'] ) ) {
			$lat_raw = sanitize_text_field( wp_unslash( $_POST['location_latitude'] ) );
			if ( '' === $lat_raw ) {
				update_term_meta( $term_id, 'location_latitude', '' );
			} elseif ( function_exists( 'zozo_eb_is_valid_latitude' ) && zozo_eb_is_valid_latitude( $lat_raw ) ) {
				update_term_meta( $term_id, 'location_latitude', $lat_raw );
			}
		}

		if ( isset( $_POST['location_longitude'] ) ) {
			$lng_raw = sanitize_text_field( wp_unslash( $_POST['location_longitude'] ) );
			if ( '' === $lng_raw ) {
				update_term_meta( $term_id, 'location_longitude', '' );
			} elseif ( function_exists( 'zozo_eb_is_valid_longitude' ) && zozo_eb_is_valid_longitude( $lng_raw ) ) {
				update_term_meta( $term_id, 'location_longitude', $lng_raw );
			}
		}
    }

    /* 
     * EDIT Location Fields
    */
    public function zozo_eb_edit_location_custom_fields( $term ) {

        // NONCE 
        wp_nonce_field(
            'zozo_eb_save_location_meta',
            'zozo_eb_location_meta_nonce'
        );

        $fields = [ 'state','city','country','working_days','latitude','longitude','thumbnail' ];
        $values = [];

        foreach ( $fields as $field ) {
            $values[ $field ] = get_term_meta( $term->term_id, "location_$field", true );
        }
        ?>

        <tr class="form-field">
            <th><label><?php esc_html_e( 'State', 'zeventra' ); ?></label></th>
            <td><input type="text" name="location_state" value="<?php echo esc_attr( $values['state'] ); ?>"></td>
        </tr>

        <tr class="form-field">
            <th><label><?php esc_html_e( 'City', 'zeventra' ); ?></label></th>
            <td><input type="text" name="location_city" value="<?php echo esc_attr( $values['city'] ); ?>"></td>
        </tr>

        <tr class="form-field">
            <th><label><?php esc_html_e( 'Country', 'zeventra' ); ?></label></th>
            <td><input type="text" name="location_country" value="<?php echo esc_attr( $values['country'] ); ?>"></td>
        </tr>

        <tr class="form-field">
            <th><label><?php esc_html_e( 'Latitude', 'zeventra' ); ?></label></th>
            <td><input type="text" name="location_latitude" value="<?php echo esc_attr( $values['latitude'] ); ?>"></td>
        </tr>

        <tr class="form-field">
            <th><label><?php esc_html_e( 'Longitude', 'zeventra' ); ?></label></th>
            <td><input type="text" name="location_longitude" value="<?php echo esc_attr( $values['longitude'] ); ?>"></td>
        </tr>

        <tr class="form-field">
            <th><label><?php esc_html_e( 'Thumbnail', 'zeventra' ); ?></label></th>
            <td>
                <input type="hidden" name="location_thumbnail" id="location_thumbnail" value="<?php echo esc_attr( $values['thumbnail'] ); ?>">
                <button type="button" class="button" id="upload_location_thumbnail">
                    <?php esc_html_e( 'Upload/Add Image', 'zeventra' ); ?>
                </button>
                <div id="location_thumbnail_preview">
                    <?php
                    if ( $values['thumbnail'] ) {
                        echo wp_get_attachment_image( $values['thumbnail'], 'thumbnail' );
                    }
                    ?>
                </div>
            </td>
        </tr>

        <?php
    }

}

Location::init();
