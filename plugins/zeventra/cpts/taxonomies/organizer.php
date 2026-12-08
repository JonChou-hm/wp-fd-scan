<?php
/**
 * Organizer taxonomy registration and admin/meta handlers.
 *
 * @package Zeventra
 */

namespace Zeventra\CPT\Taxonomies;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Organizer taxonomy.
 */
class Organizer {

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
        add_action( 'init', [ $this, 'zozo_eb_register_organizer_taxonomy' ] );

        // Add custom fields (ADD screen)
        add_action( 'zozo_organizer_add_form_fields', [ $this, 'add_custom_fields' ] );

        // Edit custom fields (EDIT screen)
        add_action( 'zozo_organizer_edit_form_fields', [ $this, 'edit_custom_fields' ] );

        // Save term meta
        add_action( 'created_zozo_organizer', [ $this, 'save_organizer_meta' ], 10, 2 );
        add_action( 'edited_zozo_organizer',  [ $this, 'save_organizer_meta' ], 10, 2 );

        add_action( 'update_option_zozo_eventcalendar', [ $this, 'zozo_flush_rewrite_rules_on_settings_update' ], 10, 3 );

		/*
		 * Organizer assignment uses the core hierarchical taxonomy metabox
		 * (tax_input). A redundant save_post handler without nonce/capability
		 * checks was removed — do not reintroduce it.
		 */
    }

    public function zozo_eb_register_organizer_taxonomy() {
 
    	$settings = get_option( 'zozo_eventcalendar', array() );

            $organizer_slug = ! empty( $settings['zozo_organizers_rewrite_slug'] )
                ? sanitize_title( $settings['zozo_organizers_rewrite_slug'] )
                : 'organizer';

        $labels = [
            'name'          => __( 'Organizers', 'zeventra' ),
            'singular_name' => __( 'Organizer', 'zeventra' ),
            'menu_name'     => __( 'Organizers', 'zeventra' ),
            'search_items'  => __( 'Search Organizers', 'zeventra' ),
            'all_items'     => __( 'All Organizers', 'zeventra' ),
            'edit_item'     => __( 'Edit Organizer', 'zeventra' ),
            'update_item'   => __( 'Update Organizer', 'zeventra' ),
            'add_new_item'  => __( 'Add Organizer', 'zeventra' ),
            'new_item_name' => __( 'New Organizer Name', 'zeventra' ),
            'not_found'     => __( 'No organizers found.', 'zeventra' ),
        ];

        register_taxonomy(
            'zozo_organizer',
            'zozo_event',
            [
                'labels'            => $labels,
                'hierarchical'      => true,
                'show_ui'           => true,
                'show_admin_column' => true,
                'rewrite'           => [
                    'slug'       => $organizer_slug,
                    'with_front' => false,
                ],
                'show_in_menu'      => 'edit.php?post_type=zozo_event',
                'capabilities' => [
                    'manage_terms' => 'manage_event_organizers',
                    'edit_terms'   => 'edit_organizers',
                    'delete_terms' => 'delete_organizers',
                    'assign_terms' => 'assign_organizers',
                ],
            ]
        );
    }

    /**
     * Flush rewrite rules when Organizer slug changes.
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

        $old_slug = ! empty( $old_value['zozo_organizers_rewrite_slug'] )
            ? sanitize_title( $old_value['zozo_organizers_rewrite_slug'] )
            : 'organizer';

        $new_slug = ! empty( $value['zozo_organizers_rewrite_slug'] )
            ? sanitize_title( $value['zozo_organizers_rewrite_slug'] )
            : 'organizer';

        if ( $old_slug !== $new_slug ) {
            flush_rewrite_rules();
        }
    }

    public function add_custom_fields() {
        wp_nonce_field( 'zozo_eb_save_organizer_meta', 'zozo_eb_organizer_meta_nonce' );
        ?>
            <h3><?php esc_html_e( 'Organizer Details', 'zeventra' ); ?></h3>
            <div class="form-field">
                <label><?php esc_html_e( 'Designation', 'zeventra' ); ?></label>
                <input type="text" name="organizer_designation">
            </div>
            <div class="form-field">
                <label><?php esc_html_e( 'Email', 'zeventra' ); ?></label>
                <input type="email" name="organizer_email">
            </div>
            <div class="form-field">
                <label><?php esc_html_e( 'Phone', 'zeventra' ); ?></label>
                <input type="text" name="organizer_tel">
            </div>
            <div class="form-field">
                <label><?php esc_html_e( 'Website', 'zeventra' ); ?></label>
                <input type="url" name="organizer_page_url">
            </div>
            <div class="form-field">
                <label><?php esc_html_e( 'Working Days', 'zeventra' ); ?></label>
                <input type="text" name="organizer_working_days">
            </div>
            <div class="form-field">
                <label><?php esc_html_e( 'Experience', 'zeventra' ); ?></label>
                <input type="text" name="organizer_experience">
            </div>
            <div class="form-field">
                <label><?php esc_html_e( 'Skills', 'zeventra' ); ?></label>
                <textarea name="organizer_skills" rows="5"></textarea>
                <p class="description"><?php esc_html_e( 'Enter the skills of the organizer separated by commas.', 'zeventra' ); ?></p>
            </div>
            <h3><?php esc_html_e( 'Organizer Social Links', 'zeventra' ); ?></h3>
            <div class="form-field">
                <label><?php esc_html_e( 'Facebook', 'zeventra' ); ?></label>
                <input type="url" name="organizer_facebook">
            </div>
            <div class="form-field">
                <label><?php esc_html_e( 'Instagram', 'zeventra' ); ?></label>
                <input type="url" name="organizer_instagram">
            </div>
            <div class="form-field">
                <label><?php esc_html_e( 'LinkedIn', 'zeventra' ); ?></label>
                <input type="url" name="organizer_linkedin">
            </div>
            <div class="form-field">
                <label><?php esc_html_e( 'Twitter', 'zeventra' ); ?></label>
                <input type="url" name="organizer_twitter">
            </div>
            <div class="form-field">
                <label><?php esc_html_e( 'Thumbnail', 'zeventra' ); ?></label>
                <input type="hidden" name="organizer_thumbnail" id="organizer_thumbnail">
                <button type="button" class="button" id="upload_organizer_thumbnail">
                    <?php esc_html_e( 'Upload/Add Image', 'zeventra' ); ?>
                </button>
                <div id="organizer_thumbnail_preview"></div>
            </div>
        <?php
    }

    public function save_organizer_meta( $term_id, $tt_id ) {
        if ( ! current_user_can( 'edit_term', $term_id ) ) {
            return;
        }
        if ( 
            ! isset( $_POST['zozo_eb_organizer_meta_nonce'] ) || 
            ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['zozo_eb_organizer_meta_nonce'] ) ), 'zozo_eb_save_organizer_meta' ) ) {
            return;
        }

        $map = [
            'designation'   => 'sanitize_text_field',
            'email'         => 'sanitize_email',
            'tel'           => 'sanitize_text_field',
            'page_url'      => 'esc_url_raw',
            'working_days'  => 'sanitize_text_field',
            'facebook'      => 'esc_url_raw',
            'instagram'     => 'esc_url_raw',
            'linkedin'      => 'esc_url_raw',
            'twitter'       => 'esc_url_raw',
            'thumbnail'     => 'absint',
            'experience'    => 'sanitize_text_field',
            'skills'        => 'sanitize_textarea_field',
        ];

        foreach ( $map as $key => $callback ) {
            if ( ! isset( $_POST[ "organizer_$key" ] ) ) {
                continue;
            }

            $raw   = sanitize_text_field( wp_unslash( $_POST[ "organizer_$key" ] ) );
            $value = is_callable( $callback ) ? call_user_func( $callback, $raw ) : sanitize_text_field( $raw );

            update_term_meta( $term_id, "organizer_$key", $value );
        }
    }

    public function edit_custom_fields( $term ) {
        wp_nonce_field( 'zozo_eb_save_organizer_meta', 'zozo_eb_organizer_meta_nonce' );

        $fields = [ 'designation', 'email', 'tel', 'page_url', 'working_days', 'experience', 'skills', 'facebook', 'instagram', 'linkedin', 'twitter', 'thumbnail' ];
        $values = [];

        foreach ( $fields as $field ) {
            $values[ $field ] = get_term_meta( $term->term_id, "organizer_$field", true );
        }
        ?>

        <tr><th colspan="2">
            <h3><?php esc_html_e( 'Organizer Details', 'zeventra' ); ?></h3>
        </th></tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'Designation', 'zeventra' ); ?></label></th>
            <td>
                <input type="text" name="organizer_designation"
                value="<?php echo esc_attr( $values['designation'] ); ?>">
            </td>
        </tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'Email', 'zeventra' ); ?></label></th>
            <td>
                <input type="email" name="organizer_email"
                value="<?php echo esc_attr( $values['email'] ); ?>">
            </td>
        </tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'Phone', 'zeventra' ); ?></label></th>
            <td>
                <input type="text" name="organizer_tel"
                value="<?php echo esc_attr( $values['tel'] ); ?>">
            </td>
        </tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'Website', 'zeventra' ); ?></label></th>
            <td>
                <input type="text" name="organizer_page_url"
                value="<?php echo esc_attr( $values['page_url'] ); ?>">
            </td>
        </tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'Working Days', 'zeventra' ); ?></label></th>
            <td>
                <input type="text" name="organizer_working_days"
                value="<?php echo esc_attr( $values['working_days'] ); ?>">
            </td>
        </tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'Experience', 'zeventra' ); ?></label></th>
            <td>
                <input type="text" name="organizer_experience"
                value="<?php echo esc_attr( $values['experience'] ); ?>">
            </td>
        </tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'Skills', 'zeventra' ); ?></label></th>
            <td>
                <textarea name="organizer_skills" rows="5"><?php echo esc_textarea( $values['skills'] ); ?></textarea>
                <p class="description"><?php esc_html_e( 'Enter the skills of the organizer separated by commas.', 'zeventra' ); ?></p>
            </td>
        </tr>
        <tr><th colspan="2">
            <h3><?php esc_html_e( 'Organizer Social Links', 'zeventra' ); ?></h3>
        </th></tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'Facebook', 'zeventra' ); ?></label></th>
            <td>
                <input type="text" name="organizer_facebook"
                value="<?php echo esc_attr( $values['facebook'] ); ?>">
            </td>
        </tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'Instagram', 'zeventra' ); ?></label></th>
            <td>
                <input type="text" name="organizer_instagram"
                value="<?php echo esc_attr( $values['instagram'] ); ?>">
            </td>
        </tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'LinkedIn', 'zeventra' ); ?></label></th>
            <td>
                <input type="text" name="organizer_linkedin"
                value="<?php echo esc_attr( $values['linkedin'] ); ?>">
            </td>
        </tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'Twitter', 'zeventra' ); ?></label></th>
            <td>
                <input type="text" name="organizer_twitter"
                value="<?php echo esc_attr( $values['twitter'] ); ?>">
            </td>
        </tr>
        <tr class="form-field">
            <th><label><?php esc_html_e( 'Thumbnail', 'zeventra' ); ?></label></th>
            <td>
                <input type="hidden" name="organizer_thumbnail" id="organizer_thumbnail"
                value="<?php echo esc_attr( $values['thumbnail'] ); ?>">
                <button type="button" class="button" id="upload_organizer_thumbnail">
                    <?php esc_html_e( 'Upload/Add Image', 'zeventra' ); ?>
                </button>
                <div id="organizer_thumbnail_preview">
                    <?php if ( $values['thumbnail'] ) : ?>
                        <img src="<?php echo esc_url( wp_get_attachment_url( $values['thumbnail'] ) ); ?>" style="max-width:150px;">
                    <?php endif; ?>
                </div>
            </td>
        </tr>

        <?php
    }

}

Organizer::init();
