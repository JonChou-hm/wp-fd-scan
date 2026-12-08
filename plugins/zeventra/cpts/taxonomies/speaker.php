<?php
/**
 * Speaker taxonomy registration and admin/meta handlers.
 *
 * @package Zeventra
 */

namespace Zeventra\CPT\Taxonomies;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Speaker taxonomy.
 */
class Speaker {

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
        add_action( 'init', [ $this, 'zozo_eb_register_speaker_taxonomy' ] );

        // Add fields
        add_action( 'zozo_speaker_add_form_fields', [ $this, 'zozo_eb_add_speaker_custom_fields' ] );

        // Edit fields
        add_action( 'zozo_speaker_edit_form_fields', [ $this, 'zozo_eb_edit_speaker_custom_fields' ] );

        // Save meta
        add_action( 'created_zozo_speaker', [ $this, 'zozo_eb_save_speaker_meta' ], 10, 2 );
        add_action( 'edited_zozo_speaker', [ $this, 'zozo_eb_save_speaker_meta' ], 10, 2 );

        add_action('admin_enqueue_scripts',[ $this, 'zozo_eb_enqueue_speaker_media' ]);

        add_action( 'update_option_zozo_eventcalendar', [ $this, 'zozo_flush_rewrite_rules_on_settings_update' ], 10, 3 );

        // Save taxonomy on event save

        // phpcs:disable WordPress.Security.NonceVerification.Missing
        add_action( 'save_post_zozo_event', function( $post_id ) {

            if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
                return;
            }

            if ( isset( $_POST['tax_input']['zozo_speaker'] ) ) {

                wp_set_post_terms(
                    $post_id,
                    array_map( 'intval', $_POST['tax_input']['zozo_speaker'] ),
                    'zozo_speaker'
                );
            }

        });
        // phpcs:enable WordPress.Security.NonceVerification.Missing

    }

    /**
     * REGISTER TAXONOMY
     */
    public function zozo_eb_register_speaker_taxonomy() {
 
    	$settings = get_option( 'zozo_eventcalendar', array() );

            $speaker_slug = ! empty( $settings['zozo_speakers_rewrite_slug'] )
                ? sanitize_title( $settings['zozo_speakers_rewrite_slug'] )
                : 'speaker';

        $labels = [
            'name'          => __( 'Speakers', 'zeventra' ),
            'singular_name' => __( 'Speaker', 'zeventra' ),
            'menu_name'     => __( 'Speakers', 'zeventra' ),
            'add_new_item'  => __( 'Add Speaker', 'zeventra' ),
        ];

        register_taxonomy(
            'zozo_speaker',
            'zozo_event',
            [
                'labels'            => $labels,
                'hierarchical'      => true,
                'show_ui'           => true,
                'show_admin_column' => true,
                'rewrite'           => [
                    'slug'       => $speaker_slug,
                    'with_front' => false,
                ],
                'show_in_menu'      => 'edit.php?post_type=zozo_event',

                'capabilities' => [
                    'manage_terms' => 'manage_event_speakers',
                    'edit_terms'   => 'edit_speakers',
                    'delete_terms' => 'delete_speakers',
                    'assign_terms' => 'assign_speakers',
                ],
            ]
        );
    }

    /**
     * Flush rewrite rules when Speaker slug changes.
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

        $old_slug = ! empty( $old_value['zozo_speakers_rewrite_slug'] )
            ? sanitize_title( $old_value['zozo_speakers_rewrite_slug'] )
            : 'speaker';

        $new_slug = ! empty( $value['zozo_speakers_rewrite_slug'] )
            ? sanitize_title( $value['zozo_speakers_rewrite_slug'] )
            : 'speaker';

        if ( $old_slug !== $new_slug ) {
            flush_rewrite_rules();
        }
    }
    
    public function zozo_eb_enqueue_speaker_media( $hook ) {

        if (
            'edit-tags.php' !== $hook &&
            'term.php' !== $hook
        ) {
            return;
        }

        $screen = get_current_screen();

        if (
            ! isset( $screen->taxonomy ) ||
            'zozo_speaker' !== $screen->taxonomy
        ) {
            return;
        }

        wp_enqueue_media();

    }

    /**
     * ADD FORM
     */
    public function zozo_eb_add_speaker_custom_fields() {

        wp_nonce_field(
            'zozo_eb_save_speaker_meta',
            'zozo_eb_speaker_meta_nonce'
        );
        ?>

        <h3><?php esc_html_e( 'Professional Details', 'zeventra' ); ?></h3>

        <div class="form-field">
            <label><?php esc_html_e( 'Designation', 'zeventra' ); ?></label>
            <input type="text" name="speaker_designation">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Company', 'zeventra' ); ?></label>
            <input type="text" name="speaker_company">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Short Bio', 'zeventra' ); ?></label>
            <textarea name="speaker_bio" rows="5"></textarea>
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Skills (Comma separated)', 'zeventra' ); ?></label>
            <textarea name="speaker_skills" rows="5"></textarea>
            <p class="description"><?php esc_html_e( 'Enter skills separated by commas. To display a progress bar, use the format Skill|Percentage. Example: Cybersecurity|95, Cloud Computing|90, Risk Assessment|80.', 'zeventra' ); ?></p>
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Experience', 'zeventra' ); ?></label>
            <input type="text" name="speaker_experience">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Languages', 'zeventra' ); ?></label>
            <input type="text" name="speaker_languages">
            <p class="description"><?php esc_html_e( 'Enter languages separated by commas.', 'zeventra' ); ?></p>
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Working Days', 'zeventra' ); ?></label>
            <input type="text" name="speaker_working_days">
            <p class="description"><?php esc_html_e( 'Example: Monday - Friday', 'zeventra' ); ?></p>
        </div>

        <h3><?php esc_html_e( 'Contact Information', 'zeventra' ); ?></h3>

        <div class="form-field">
            <label><?php esc_html_e( 'Email', 'zeventra' ); ?></label>
            <input type="email" name="speaker_email">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Phone', 'zeventra' ); ?></label>
            <input type="text" name="speaker_phone">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Website', 'zeventra' ); ?></label>
            <input type="url" name="speaker_website">
        </div>

        <h3><?php esc_html_e( 'Social Links', 'zeventra' ); ?></h3>

        <div class="form-field">
            <label><?php esc_html_e( 'Facebook', 'zeventra' ); ?></label>
            <input type="url" name="speaker_facebook">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Instagram', 'zeventra' ); ?></label>
            <input type="url" name="speaker_instagram">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'LinkedIn', 'zeventra' ); ?></label>
            <input type="url" name="speaker_linkedin">
        </div>

        <div class="form-field">
            <label><?php esc_html_e( 'Twitter', 'zeventra' ); ?></label>
            <input type="url" name="speaker_twitter">
        </div>

        <h3><?php esc_html_e( 'Speaker Image', 'zeventra' ); ?></h3>

        <div class="form-field">

            <label><?php esc_html_e( 'Thumbnail', 'zeventra' ); ?></label>

            <input type="hidden" name="speaker_thumbnail" id="speaker_thumbnail">

            <button type="button" class="button" id="upload_speaker_thumbnail">
                <?php esc_html_e( 'Upload/Add Image', 'zeventra' ); ?>
            </button>

            <div id="speaker_thumbnail_preview"></div>

        </div>

        <?php
    }

    /**
     * SAVE META
     */
    public function zozo_eb_save_speaker_meta( $term_id, $tt_id ) {

        if (
            ! isset( $_POST['zozo_eb_speaker_meta_nonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field( wp_unslash( $_POST['zozo_eb_speaker_meta_nonce'] ) ),
                'zozo_eb_save_speaker_meta'
            )
        ) {
            return;
        }

        if ( ! current_user_can( 'edit_term', $term_id ) ) {
            return;
        }

        $fields = [

            'speaker_designation'   => 'sanitize_text_field',
            'speaker_company'       => 'sanitize_text_field',
            'speaker_bio'           => 'sanitize_textarea_field',
            'speaker_skills'        => 'sanitize_text_field',
            'speaker_experience'    => 'sanitize_text_field',
            'speaker_languages'     => 'sanitize_text_field',
            'speaker_working_days'  => 'sanitize_text_field',

            'speaker_email'         => 'sanitize_email',
            'speaker_website'       => 'esc_url_raw',

            'speaker_facebook'      => 'esc_url_raw',
            'speaker_instagram'     => 'esc_url_raw',
            'speaker_linkedin'      => 'esc_url_raw',
            'speaker_twitter'       => 'esc_url_raw',

            'speaker_thumbnail'     => 'absint',
            'speaker_phone'         => 'sanitize_text_field',

        ];

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        foreach ( $fields as $key => $sanitize_callback ) {

            if ( ! isset( $_POST[ $key ] ) ) {
                continue;
            }

            $raw = wp_unslash( $_POST[ $key ] );

            $value = is_callable( $sanitize_callback )
                ? call_user_func( $sanitize_callback, $raw )
                : sanitize_text_field( $raw );

            update_term_meta( $term_id, $key, $value );
        }

        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    }

    /**
     * EDIT FORM
     */
    public function zozo_eb_edit_speaker_custom_fields( $term ) {

        wp_nonce_field(
            'zozo_eb_save_speaker_meta',
            'zozo_eb_speaker_meta_nonce'
        );

        $fields = [

            'designation',
            'company',
            'bio',
            'skills',
            'experience',
            'languages',
            'working_days',

            'email',
            'phone',
            'website',

            'facebook',
            'instagram',
            'linkedin',
            'twitter',

            'thumbnail',

        ];

        $values = [];

        foreach ( $fields as $field ) {
            $values[ $field ] = get_term_meta(
                $term->term_id,
                "speaker_$field",
                true
            );
        }

        ?>

        <tr>
            <th colspan="2">
                <h3><?php esc_html_e( 'Professional Details', 'zeventra' ); ?></h3>
            </th>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Designation', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="text"
                    name="speaker_designation"
                    value="<?php echo esc_attr( $values['designation'] ); ?>">
            </td>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Company', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="text"
                    name="speaker_company"
                    value="<?php echo esc_attr( $values['company'] ); ?>">
            </td>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Short Bio', 'zeventra' ); ?></label>
            </th>
            <td>
                <textarea name="speaker_bio" rows="5"><?php echo esc_textarea( $values['bio'] ); ?></textarea>
            </td>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Skills', 'zeventra' ); ?></label>
            </th>
            <td>
                <textarea name="speaker_skills" rows="5"><?php echo esc_textarea( $values['skills'] ); ?></textarea>
                <p class="description"><?php esc_html_e( 'Enter skills separated by commas. To display a progress bar, use the format Skill|Percentage. Example: Cybersecurity|95, Cloud Computing|90, Risk Assessment|80.', 'zeventra' ); ?></p>
            </td>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Experience', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="text"
                    name="speaker_experience"
                    value="<?php echo esc_attr( $values['experience'] ); ?>">
            </td>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Languages', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="text"
                    name="speaker_languages"
                    value="<?php echo esc_attr( $values['languages'] ); ?>">
                <p class="description"><?php esc_html_e( 'Enter languages separated by commas.', 'zeventra' ); ?></p>
            </td>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Working Days', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="text"
                    name="speaker_working_days"
                    value="<?php echo esc_attr( $values['working_days'] ); ?>">
                <p class="description"><?php esc_html_e( 'Example: Monday - Friday', 'zeventra' ); ?></p>
            </td>
        </tr>

        <tr>
            <th colspan="2">
                <h3><?php esc_html_e( 'Contact Information', 'zeventra' ); ?></h3>
            </th>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Email', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="email"
                    name="speaker_email"
                    value="<?php echo esc_attr( $values['email'] ); ?>">
            </td>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Phone', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="text"
                    name="speaker_phone"
                    value="<?php echo esc_attr( $values['phone'] ); ?>">
            </td>
        </tr>
        

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Website', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="url"
                    name="speaker_website"
                    value="<?php echo esc_attr( $values['website'] ); ?>">
            </td>
        </tr>

        <tr>
            <th colspan="2">
                <h3><?php esc_html_e( 'Social Links', 'zeventra' ); ?></h3>
            </th>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Facebook', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="url"
                    name="speaker_facebook"
                    value="<?php echo esc_attr( $values['facebook'] ); ?>">
            </td>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Instagram', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="url"
                    name="speaker_instagram"
                    value="<?php echo esc_attr( $values['instagram'] ); ?>">
            </td>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'LinkedIn', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="url"
                    name="speaker_linkedin"
                    value="<?php echo esc_attr( $values['linkedin'] ); ?>">
            </td>
        </tr>

        <tr class="form-field">
            <th>
                <label><?php esc_html_e( 'Twitter', 'zeventra' ); ?></label>
            </th>
            <td>
                <input type="url"
                    name="speaker_twitter"
                    value="<?php echo esc_attr( $values['twitter'] ); ?>">
            </td>
        </tr>

        <tr>
            <th colspan="2">
                <h3><?php esc_html_e( 'Speaker Image', 'zeventra' ); ?></h3>
            </th>
        </tr>

        <tr class="form-field">

            <th>
                <label><?php esc_html_e( 'Thumbnail', 'zeventra' ); ?></label>
            </th>

            <td>

                <input type="hidden"
                    name="speaker_thumbnail"
                    id="speaker_thumbnail"
                    value="<?php echo esc_attr( $values['thumbnail'] ); ?>">

                <button type="button"
                    class="button"
                    id="upload_speaker_thumbnail">

                    <?php esc_html_e( 'Upload/Add Image', 'zeventra' ); ?>
                </button>

                <div id="speaker_thumbnail_preview" style="margin-top:10px;">

                    <?php
                    if ( $values['thumbnail'] ) {
                        echo wp_get_attachment_image(
                            $values['thumbnail'],
                            'thumbnail'
                        );
                    }
                    ?>

                </div>

            </td>

        </tr>

        <?php
    }

}

Speaker::init();
