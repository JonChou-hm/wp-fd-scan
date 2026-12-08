<?php

namespace Zeventra\Admin\Metabox;

if ( ! defined( 'ABSPATH' ) ) exit;

class Event_Meta_Boxes {

    public function __construct() {

        // Extra Data / Booking UI now live in Zeventra Event Settings.
        // Keep save hooks + admin assets (nonce rendered by Single_Settings).

        add_action( 'save_post_zozo_event', [ $this, 'zozo_save_event_meta' ] );

        // Featured image label change
        add_action( 'do_meta_boxes', [ $this, 'zozo_eb_rename_featured_image_metabox' ] );
        add_filter( 'admin_post_thumbnail_html', [ $this, 'zozo_eb_change_featured_image_text' ] );

        // File upload + Extra Data repeater scripts
        add_action( 'admin_enqueue_scripts', [ $this, 'zozo_eb_enqueue_admin_scripts' ] );
    }

    /**
     * Render Extra Data custom fields for an event (framework Event Details sub-tab).
     *
     * @param \WP_Post $post Event post.
     * @return void
     */
    public static function render_extra_data_fields( $post ) {
        $settings      = get_option( 'zozo_eventcalendar', [] );
        $custom_fields = [];

        if (
            isset( $settings['event_custom_fields_repeater'] ) &&
            is_array( $settings['event_custom_fields_repeater'] )
        ) {
            $custom_fields = $settings['event_custom_fields_repeater'];
        }

        echo '<input type="hidden" name="zozo_event_cf_present" value="1" />';

        if ( empty( $custom_fields ) ) {
            echo '<p>' . esc_html__( 'No custom fields have been created yet. Add them in Zeventra plugin settings.', 'zeventra' ) . '</p>';
            return;
        }

        foreach ( $custom_fields as $field ) {
            if ( empty( $field['label'] ) || empty( $field['type'] ) ) {
                continue;
            }

            $label = sanitize_text_field( $field['label'] );
            $slug  = ! empty( $field['id'] )
                ? $field['id']
                : sanitize_key( sanitize_title( $field['label'] ) );

            $value = get_post_meta( $post->ID, '_zozo_cf_' . $slug, true );
            ?>
            <div class="zozo-field">
                <label><?php echo esc_html( $label ); ?></label>
                <?php
                switch ( $field['type'] ) {
                    case 'text':
                        printf(
                            '<input type="text" name="zozo_cf[%1$s]" value="%2$s" placeholder="%3$s">',
                            esc_attr( $slug ),
                            esc_attr( $value ),
                            esc_attr( $field['placeholder'] ?? '' )
                        );
                        break;

                    case 'url':
                        printf(
                            '<input type="%1$s" name="zozo_cf[%2$s]" value="%3$s">',
                            esc_attr( $field['type'] ),
                            esc_attr( $slug ),
                            esc_attr( $value )
                        );
                        break;

                    case 'textarea':
                        printf(
                            '<textarea name="zozo_cf[%1$s]" placeholder="%3$s">%2$s</textarea>',
                            esc_attr( $slug ),
                            esc_textarea( $value ),
                            esc_attr( $field['placeholder'] ?? '' )
                        );
                        break;

                    case 'checkbox':
                        $items = get_post_meta( $post->ID, '_zozo_cf_' . $slug, true );
                        if ( ! is_array( $items ) ) {
                            $items = [];
                        }
                        ?>
                        <div class="zozo-checkbox-repeater" data-name="<?php echo esc_attr( $slug ); ?>">
                            <?php foreach ( $items as $i => $item ) : ?>
                                <div class="zozo-checkbox-row">
                                    <input
                                        type="checkbox"
                                        name="zozo_cf[<?php echo esc_attr( $slug ); ?>][<?php echo esc_attr( $i ); ?>][checked]"
                                        value="1"
                                        <?php checked( ! empty( $item['checked'] ) ); ?>
                                    >
                                    <input
                                        type="text"
                                        class="regular-text"
                                        name="zozo_cf[<?php echo esc_attr( $slug ); ?>][<?php echo esc_attr( $i ); ?>][label]"
                                        value="<?php echo esc_attr( $item['label'] ?? '' ); ?>"
                                        placeholder="<?php esc_attr_e( 'Checkbox Label', 'zeventra' ); ?>"
                                    >
                                    <button type="button" class="button button-link-delete zozo-remove-checkbox">✕</button>
                                </div>
                            <?php endforeach; ?>
                            <button type="button" class="button button-primary zozo-add-checkbox">
                                <?php esc_html_e( 'Add Checkbox', 'zeventra' ); ?>
                            </button>
                        </div>
                        <?php
                        break;

                    case 'date':
                        printf(
                            '<input type="date" name="zozo_cf[%1$s]" value="%2$s" placeholder="%3$s">',
                            esc_attr( $slug ),
                            esc_attr( $value ),
                            esc_attr( $field['placeholder'] ?? '' )
                        );
                        break;

                    case 'select':
                        $items = get_post_meta( $post->ID, '_zozo_cf_' . $slug, true );
                        if ( ! is_array( $items ) ) {
                            $items = [];
                        }
                        ?>
                        <div class="zozo-select-repeater" data-name="<?php echo esc_attr( $slug ); ?>">
                            <?php foreach ( $items as $i => $item ) : ?>
                                <div class="zozo-select-row">
                                    <input
                                        type="text"
                                        class="regular-text"
                                        name="zozo_cf[<?php echo esc_attr( $slug ); ?>][<?php echo esc_attr( $i ); ?>]"
                                        value="<?php echo esc_attr( $item ); ?>"
                                        placeholder="<?php esc_attr_e( 'Option Name', 'zeventra' ); ?>"
                                    >
                                    <button type="button" class="button button-link-delete zozo-remove-select-option">✕</button>
                                </div>
                            <?php endforeach; ?>
                            <button type="button" class="button button-primary zozo-add-select-option">
                                <?php esc_html_e( 'Add Option', 'zeventra' ); ?>
                            </button>
                        </div>
                        <?php
                        break;
                }
                ?>
            </div>
            <?php
        }
    }


    // Save Meta Data
    public function zozo_save_event_meta( $post_id ) {
        
        // Security Checks
        if ( ! isset( $_POST['zozo_event_meta_nonce'] ) ) {
            return;
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['zozo_event_meta_nonce'] ) );

        if ( ! wp_verify_nonce( $nonce, 'zozo_event_save_meta' ) ) {
            return;
        }


        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return;
        }

        if ( 'zozo_event' !== get_post_type( $post_id ) ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        // Status / Gallery / File Upload / Booking save via other handlers.
        // Legacy location text field — skip if absent to avoid erasing.
        if ( isset( $_POST['zozo_location'] ) ) {
            update_post_meta(
                $post_id,
                '_zozo_location',
                sanitize_text_field( wp_unslash( $_POST['zozo_location'] ) )
            );
        }

        // Extra Data: only when the Extra Data panel was rendered.
        if ( ! isset( $_POST['zozo_event_cf_present'] ) ) {
            return;
        }

        if ( isset( $_POST['zozo_cf'] ) && is_array( $_POST['zozo_cf'] ) ) {
            $zozo_cf = map_deep( wp_unslash( $_POST['zozo_cf'] ), 'sanitize_text_field' );

            foreach ( $zozo_cf as $slug => $value ) {
                $slug = sanitize_key( $slug );

                if ( is_array( $value ) ) {
                    $value = array_filter(
                        $value,
                        function( $v ) {
                            return $v !== '';
                        }
                    );
                }

                update_post_meta(
                    $post_id,
                    '_zozo_cf_' . $slug,
                    $value
                );
            }
        }
    }


    // Rename Featured Image Metabox
    public function zozo_eb_rename_featured_image_metabox() {
        remove_meta_box( 'postimagediv', 'zozo_event', 'side' );
        add_meta_box(
            'postimagediv',
            __( 'Event Image', 'zeventra' ),
            'post_thumbnail_meta_box',
            'zozo_event',
            'side',
            'low'
        );
    }

    public function zozo_eb_change_featured_image_text( $zozo_eb_content ) {
        global $post;
        if ( $post && $post->post_type === 'zozo_event' ) {
            $zozo_eb_content = str_replace( 'Set featured image', __( 'Set event image', 'zeventra' ), $zozo_eb_content );
            $zozo_eb_content = str_replace( 'Remove featured image', __( 'Remove event image', 'zeventra' ), $zozo_eb_content );
        }
        return $zozo_eb_content;
    }


    // Default Terms on Activation
    public function zozo_eb_activate_default_terms() {
        
    }

    public function zozo_eb_enqueue_admin_scripts( $hook ) {

        if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
            return;
        }

        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || 'zozo_event' !== $screen->post_type ) {
            return;
        }

        wp_enqueue_media();

        if ( wp_script_is( 'zozo-ec-admin', 'registered' ) && ! wp_script_is( 'zozo-ec-admin', 'enqueued' ) ) {
            wp_enqueue_script( 'zozo-ec-admin' );
        }

        // Checkbox/select Extra Data row JS lives in plugin-options.js.
        if ( ! wp_script_is( 'zozo-ec-plugin-options', 'registered' ) ) {
            wp_register_script(
                'zozo-ec-plugin-options',
                ZEVENTRA_PLUGIN_URL . 'admin/assets/js/plugin-options.js',
                array( 'jquery' ),
                ZEVENTRA_VERSION,
                true
            );
        }
        if ( ! wp_script_is( 'zozo-ec-plugin-options', 'enqueued' ) ) {
            wp_enqueue_script( 'zozo-ec-plugin-options' );
        }

        $handle = wp_script_is( 'zozo-ec-admin', 'enqueued' ) ? 'zozo-ec-admin' : '';
        if ( '' === $handle ) {
            return;
        }

        $redux = get_option( 'zozo_eventcalendar', [] );
        $redux = is_array( $redux ) ? $redux : [];

        $max_size_mb = isset( $redux['zozo_upload_max_size'] ) ? absint( $redux['zozo_upload_max_size'] ) : 5;
        $max_files   = isset( $redux['zozo_max_files_per_upload'] ) ? absint( $redux['zozo_max_files_per_upload'] ) : 1;
        if ( $max_files < 1 ) {
            $max_files = 1;
        }

        wp_localize_script(
            $handle,
            'zozoUploadSettings',
            [
                'maxSizeMB'    => $max_size_mb,
                'maxSizeBytes' => $max_size_mb * 1024 * 1024,
                'allowedTypes' => array( 'pdf' ),
                'libraryType'  => 'application/pdf',
                'maxFiles'     => $max_files,
                'i18n'         => [
                    'title'       => __( 'Select Event PDFs', 'zeventra' ),
                    'button'      => __( 'Add files', 'zeventra' ),
                    'remove'      => __( 'Remove', 'zeventra' ),
                    /* translators: %d: maximum number of files allowed */
                    'maxFiles'    => __( 'You can upload a maximum of %d file(s).', 'zeventra' ),
                    /* translators: %s: file extension */
                    'typeNotAllowed' => __( 'Only PDF documents are allowed. "%s" was rejected.', 'zeventra' ),
                    /* translators: %1$s: file name, %2$s: maximum size in megabytes */
                    'tooLarge'    => __( 'File "%1$s" is too large. Maximum allowed: %2$s MB.', 'zeventra' ),
                ],
            ]
        );
    }



}

new Event_Meta_Boxes();
