<?php

namespace Zeventra\Admin\Metabox;

use Zeventra\Admin\PluginOptions\Framework;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Single_Settings {

    /**
     * Canonical Phase-1 event post-meta field map (input id => definition).
     *
     * Kept independent of Framework render discovery so save works even if
     * config is not re-required during save_post.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_event_meta_fields() {
        return array(
            'zozo_start_date'          => array(
                'meta_key'    => '_zozo_start_date',
                'type'        => 'date',
                'allow_empty' => true,
            ),
            'zozo_end_date'            => array(
                'meta_key'    => '_zozo_end_date',
                'type'        => 'date',
                'allow_empty' => true,
            ),
            'zozo_start_time'          => array(
                'meta_key'    => '_zozo_start_time',
                'type'        => 'time',
                'allow_empty' => true,
            ),
            'zozo_end_time'            => array(
                'meta_key'    => '_zozo_end_time',
                'type'        => 'time',
                'allow_empty' => true,
            ),
            'zozo_event_color'         => array(
                'meta_key'    => '_zozo_event_color',
                'type'        => 'color',
                'default'     => '#2196f3',
                'allow_empty' => false,
            ),
            'zozo_event_repeating'     => array(
                'meta_key'    => '_zozo_event_repeating',
                'type'        => 'select',
                // Daily recurrence removed; submitted "daily" is rejected (null).
                'choices'     => array(
                    ''        => true,
                    'weekly'  => true,
                    'monthly' => true,
                    'yearly'  => true,
                ),
                'allow_empty' => true,
            ),
            'zozo_event_repeat_every'  => array(
                'meta_key'    => '_zozo_event_repeat_every',
                'type'        => 'number',
                'min'         => 1,
                'default'     => 1,
                'allow_empty' => false,
            ),
            'zozo_event_repeat_count'  => array(
                'meta_key'    => '_zozo_event_repeat_count',
                'type'        => 'number',
                'min'         => 1,
                'allow_empty' => true,
            ),
            'zozo_event_repeat_until'  => array(
                'meta_key'    => '_zozo_event_repeat_until',
                'type'        => 'date',
                'allow_empty' => true,
            ),
            'zozo_event_status'        => array(
                'meta_key'    => '_zozo_event_status',
                'type'        => 'select',
                'choices'     => array(
                    'Schedule'     => true,
                    'On Date'      => true,
                    'Postponed'    => true,
                    'Cancelled'    => true,
                    'Moved Online' => true,
                ),
                'default'     => 'Schedule',
                'allow_empty' => false,
            ),
            'zozo_event_gallery'       => array(
                'meta_key'    => '_zozo_event_gallery',
                'type'        => 'event_gallery',
                'allow_empty' => true,
            ),
            'zozo_file_uploads'        => array(
                'meta_key'    => '_zozo_file_uploads',
                'type'        => 'event_files',
                'allow_empty' => true,
            ),
            'zozo_enable_related_events' => array(
                'meta_key'    => '_zozo_enable_related_events',
                'type'        => 'toggle',
                // Custom source + missing meta must not silently enable display.
                'default'     => '0',
                'allow_empty' => false,
            ),
        );
    }

    private function get_section_keys() {
        $layout_keys = array(
            'zozo_event_show_page_title',
            'zozo_layout_width',
            'zozo_event_header_items',
            'zozo_event_top_meta_items',
            'zozo_event_bottom_meta_items',
            'zozo_event_section_order',
            'zozo_event_details_items',
            'zozo_full_calendar_page',
            'zozo_sidebar_alignment',
            'zozo_sidebar_right_widgets',
            'zozo_sidebar_left_widgets',
        );

        $related_keys = array(
            'zozo_single_related_events_by',
            'zozo_single_related_events_count',
            'zozo_single_related_events_orderby',
            'zozo_related_events_layout',
            'zozo_related_events_columns',
            'zozo_related_slider_autoplay',
            'zozo_related_slider_delay',
            'zozo_related_slider_navigation',
            'zozo_related_slider_pagination',
            'zozo_related_slider_effect',
        );

        return [
            'event_single' => [
                'selector' => 'zozo_event_settings_option',
                'keys'     => $layout_keys,
            ],
            'related'      => [
                'selector' => 'zozo_related_event_settings_option',
                'keys'     => $related_keys,
            ],
        ];
    }

    public function __construct() {
        add_action( 'add_meta_boxes', [ $this, 'add_metabox' ] );
        add_action( 'save_post_zozo_event', [ $this, 'save_metabox' ] );
        add_action( 'admin_notices', [ $this, 'maybe_show_repeat_until_notice' ] );
        add_action( 'admin_notices', [ $this, 'maybe_show_occurrence_overlap_notice' ] );
    }

    /**
     * Add Metabox
     */
    public function add_metabox() {
        add_meta_box(
            'zozo_event_settings',
            __( 'Zeventra Event Settings', 'zeventra' ),
            [ $this, 'render_metabox' ],
            'zozo_event',
            'normal',
            'high'
        );
    }

    /**
     * Render Metabox
     */
    public function render_metabox( $post ) {

        // Nonces previously rendered by the Event Details metabox.
        // Taxonomy assignment uses the core metabox (tax_input); orphaned
        // zozo_organizer_save / zozo_location_save nonces were removed with their dead handlers.
        wp_nonce_field( 'zozo_event_save_meta', 'zozo_event_meta_nonce' );

        // Load global + meta settings
        $global_settings = get_option( 'zozo_eventcalendar', [] );
        $meta_settings   = get_post_meta( $post->ID, '_zozo_event_options', true );

        if ( ! is_array( $meta_settings ) ) {
            $meta_settings = [];
        }

        // Always merge (Meta > Global)
        $settings_to_render = wp_parse_args( $meta_settings, $global_settings );

        // Inject event post-meta values for framework field display.
        foreach ( self::get_event_meta_fields() as $input_id => $def ) {
            $stored = get_post_meta( $post->ID, $def['meta_key'], true );
            $type   = isset( $def['type'] ) ? $def['type'] : 'text';

            if ( in_array( $type, array( 'event_gallery', 'event_files' ), true ) ) {
                if ( ! is_array( $stored ) ) {
                    if ( is_string( $stored ) && '' !== $stored ) {
                        $stored = array( $stored );
                    } else {
                        $stored = array();
                    }
                }
                $settings_to_render[ $input_id ] = $stored;
                continue;
            }

            if ( '' === $stored || false === $stored || null === $stored ) {
                if ( array_key_exists( 'default', $def ) && null !== $def['default'] ) {
                    $settings_to_render[ $input_id ] = $def['default'];
                } else {
                    $settings_to_render[ $input_id ] = '';
                }
            } else {
                $settings_to_render[ $input_id ] = $stored;
            }
        }

        if ( empty( Framework::$option_name ) ) {
            Framework::$option_name = 'zozo_eventcalendar';
        }

        // Set in framework
        Framework::$zozo_eventbuilder   = $settings_to_render;
        Framework::$event_meta_fields   = array();
        Framework::$current_event_post  = $post;
        Framework::reset_trusted_html();

        // Reset framework tab state for this metabox render.
        // Counters must start at 0 so the first parent/sub get the active class.
        Framework::$tab_list             = '';
        Framework::$tab_content          = '';
        Framework::$tab_count            = 0;
        Framework::$parent_tab_count     = 0;
        Framework::$first_tab_activated  = false;

        // Load config
        require ZEVENTRA_PLUGIN_DIR . 'admin/metabox/metabox-config.php';

        // Required for POST
        echo '<input type="hidden" name="zozo_eventcalendar[__metabox_active]" value="1">';

        // Render UI — Event Settings parent is always the active nav for this metabox.
        echo '<div class="zozo-eventbuilder-inner-wrap zozo-eb-metabox-settings">';
        echo '    <div class="zozo-eventbuilder-content-wrap">';
        echo '        <div class="eventbuilder-tab zozo-eb-event-settings-metabox">';

        echo '            <div class="eventbuilder-tab-list">';
        echo '                <ul class="tablinks-list">';
        echo                      Framework::put_section(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already kses'd in put_section().
        echo '                </ul>';
        echo '            </div>';

        echo '            <div class="tab-content-area">';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- put_fields() already kses's non-trusted markup; trusted Booking/RSVP panels must keep input name attrs (wp_kses_post strips them).
        echo                  Framework::put_fields();
        echo '            </div>';

        echo '        </div>';
        echo '    </div>';
        echo '</div>';
    }

    /**
     * Save Metabox Data (layout options + Phase-1 event post meta).
     *
     * @param int $post_id Post ID.
     * @return void
     */
    public function save_metabox( $post_id ) {

        if (
            ! isset( $_POST['zozo_event_meta_nonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field( wp_unslash( $_POST['zozo_event_meta_nonce'] ) ),
                'zozo_event_save_meta'
            )
        ) {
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

        // Event meta saver requires manage_options (admin-managed events).
        // Layout options retain edit_post so authorized editors of the post can still save layout overrides.
        $can_edit = current_user_can( 'edit_post', $post_id );

        if ( current_user_can( 'manage_options' ) ) {
            $this->save_event_meta_fields( $post_id );
        }

        if ( ! $can_edit ) {
            return;
        }

        if ( ! isset( $_POST['zozo_eventcalendar'] ) || ! is_array( $_POST['zozo_eventcalendar'] ) ) {
            return;
        }

        // map_deep + sanitize_text_field is the WPCS-recognized pattern for nested POST arrays.
        $meta = map_deep( wp_unslash( $_POST['zozo_eventcalendar'] ), 'sanitize_text_field' );
        if ( ! is_array( $meta ) ) {
            return;
        }
        unset( $meta['__metabox_active'] );

        // Never persist event post-meta field ids inside _zozo_event_options.
        foreach ( array_keys( self::get_event_meta_fields() ) as $event_field_id ) {
            unset( $meta[ $event_field_id ] );
        }

        $sections = $this->get_section_keys();

        foreach ( $sections as $section ) {

            $selector = $section['selector'];

            if (
                isset( $meta[ $selector ] ) &&
                $meta[ $selector ] === 'default'
            ) {
                foreach ( $section['keys'] as $key ) {
                    unset( $meta[ $key ] );
                }
            }
        }

        // If only selectors left → delete meta
        $clean = array_diff_key(
            $meta,
            array_flip(
                array_column( $sections, 'selector' )
            )
        );

        if ( empty( $clean ) ) {
            delete_post_meta( $post_id, '_zozo_event_options' );
            return;
        }

        update_post_meta( $post_id, '_zozo_event_options', $meta );
    }

    /**
     * Save event fields to their individual post-meta keys.
     *
     * Scalar fields: only written when present in POST (avoids erasing
     * unmigrated tabs). Gallery/files: written when their present marker is set
     * so an intentionally empty selection can clear stored values.
     *
     * @param int $post_id Event ID.
     * @return void
     */
    private function save_event_meta_fields( $post_id ) {
        $fields           = self::get_event_meta_fields();
        $wrote_recurrence = false;

        foreach ( $fields as $input_id => $def ) {
            $type = isset( $def['type'] ) ? $def['type'] : 'text';

            if ( 'event_gallery' === $type || 'event_files' === $type ) {
                continue;
            }

            if ( ! isset( $_POST[ $input_id ] ) ) {
                continue;
            }

            $raw       = sanitize_text_field( wp_unslash( $_POST[ $input_id ] ) );
            $sanitized = $this->sanitize_event_meta_value( $raw, $def );

            if ( null === $sanitized ) {
                // Malformed — do not overwrite existing meta.
                continue;
            }

            update_post_meta( $post_id, $def['meta_key'], $sanitized );
            $wrote_recurrence = true;
        }

        $this->save_event_gallery_meta( $post_id );
        $this->save_event_files_meta( $post_id );

        if ( $wrote_recurrence && function_exists( 'zozo_eb_clear_occurrence_cache' ) ) {
            zozo_eb_clear_occurrence_cache( $post_id );
        }

        if ( $wrote_recurrence && function_exists( 'zozo_eb_sync_event_occurrence_meta' ) ) {
            zozo_eb_sync_event_occurrence_meta( $post_id );
        }

        if ( $wrote_recurrence ) {
            $this->maybe_flag_repeat_until_before_start( $post_id );
            $this->maybe_flag_occurrence_overlap( $post_id );
        }
    }

    /**
     * Flag an admin warning when Repeat Until is earlier than the event start date.
     *
     * Does not rewrite or clear stored values — engine behavior is unchanged.
     *
     * @param int $post_id Event ID.
     * @return void
     */
    private function maybe_flag_repeat_until_before_start( $post_id ) {
        $post_id = absint( $post_id );
        if ( ! $post_id ) {
            return;
        }

        $repeating = (string) get_post_meta( $post_id, '_zozo_event_repeating', true );
        if ( ! in_array( $repeating, array( 'weekly', 'monthly', 'yearly' ), true ) ) {
            return;
        }

        $start = (string) get_post_meta( $post_id, '_zozo_start_date', true );
        $until = (string) get_post_meta( $post_id, '_zozo_event_repeat_until', true );

        if ( '' === $start || '' === $until ) {
            return;
        }

        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until ) ) {
            return;
        }

        if ( $until >= $start ) {
            return;
        }

        set_transient(
            'zozo_eb_repeat_until_warning_' . get_current_user_id(),
            array(
                'post_id' => $post_id,
                'start'   => $start,
                'until'   => $until,
            ),
            60
        );
    }

    /**
     * Admin notice for Repeat Until before start (REC-F06).
     *
     * @return void
     */
    public function maybe_show_repeat_until_notice() {
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $key  = 'zozo_eb_repeat_until_warning_' . get_current_user_id();
        $data = get_transient( $key );
        if ( empty( $data ) || ! is_array( $data ) ) {
            return;
        }

        delete_transient( $key );

        $post_id = isset( $data['post_id'] ) ? absint( $data['post_id'] ) : 0;
        $start   = isset( $data['start'] ) ? (string) $data['start'] : '';
        $until   = isset( $data['until'] ) ? (string) $data['until'] : '';

        if ( ! $post_id || '' === $start || '' === $until ) {
            return;
        }

        echo '<div class="notice notice-warning is-dismissible"><p>';
        echo esc_html(
            sprintf(
                /* translators: 1: Repeat until date, 2: event start date */
                __( 'Repeat until (%1$s) is earlier than the event start date (%2$s). No occurrences can start after that boundary, so this series currently has no valid occurrences. Set Repeat until to the start date or later.', 'zeventra' ),
                $until,
                $start
            )
        );
        echo '</p></div>';
    }

    /**
     * Flag an advisory warning when consecutive occurrences would overlap.
     *
     * Does not rewrite settings or block save — engine semantics unchanged.
     *
     * @param int $post_id Event ID.
     * @return void
     */
    private function maybe_flag_occurrence_overlap( $post_id ) {
        $post_id = absint( $post_id );
        if ( ! $post_id || ! function_exists( 'zozo_eb_evaluate_recurrence_overlap_from_fields' ) ) {
            return;
        }

        $repeating = (string) get_post_meta( $post_id, '_zozo_event_repeating', true );
        if ( ! in_array( $repeating, array( 'weekly', 'monthly', 'yearly' ), true ) ) {
            return;
        }

        $result = zozo_eb_evaluate_recurrence_overlap_from_fields(
            array(
                'start_date'   => (string) get_post_meta( $post_id, '_zozo_start_date', true ),
                'end_date'     => (string) get_post_meta( $post_id, '_zozo_end_date', true ),
                'start_time'   => (string) get_post_meta( $post_id, '_zozo_start_time', true ),
                'end_time'     => (string) get_post_meta( $post_id, '_zozo_end_time', true ),
                'repeating'    => $repeating,
                'repeat_every' => (int) get_post_meta( $post_id, '_zozo_event_repeat_every', true ),
            )
        );

        if ( empty( $result['evaluable'] ) || empty( $result['overlaps'] ) ) {
            return;
        }

        set_transient(
            'zozo_eb_occurrence_overlap_warning_' . get_current_user_id(),
            array(
                'post_id' => $post_id,
            ),
            60
        );
    }

    /**
     * Admin notice for overlapping recurrence configurations (advisory).
     *
     * @return void
     */
    public function maybe_show_occurrence_overlap_notice() {
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $key  = 'zozo_eb_occurrence_overlap_warning_' . get_current_user_id();
        $data = get_transient( $key );
        if ( empty( $data ) || ! is_array( $data ) ) {
            return;
        }

        delete_transient( $key );

        $post_id = isset( $data['post_id'] ) ? absint( $data['post_id'] ) : 0;
        if ( ! $post_id ) {
            return;
        }

        echo '<div class="notice notice-warning is-dismissible"><p>';
        echo esc_html__(
            'These recurring occurrences will overlap because each occurrence lasts longer than the interval between starts. Each occurrence keeps its full duration and may end after Repeat Until. If this is not intended, consider a longer repeat interval or a shorter event duration.',
            'zeventra'
        );
        echo '</p></div>';
    }

    /**
     * Save gallery attachment IDs when the gallery control was rendered.
     *
     * @param int $post_id Event ID.
     * @return void
     */
    private function save_event_gallery_meta( $post_id ) {
        if ( ! isset( $_POST['zozo_event_gallery_present'] ) ) {
            return;
        }

        $gallery_ids = isset( $_POST['zozo_event_gallery'] ) && is_array( $_POST['zozo_event_gallery'] )
            ? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['zozo_event_gallery'] ) ) ) ) )
            : array();
        $gallery_ids = array_values( array_filter( $gallery_ids, 'wp_attachment_is_image' ) );

        if ( ! empty( $gallery_ids ) ) {
            update_post_meta( $post_id, '_zozo_event_gallery', $gallery_ids );
        } else {
            delete_post_meta( $post_id, '_zozo_event_gallery' );
        }
    }

    /**
     * Save Event Docs URLs when the files control was rendered (PDF only).
     *
     * Legacy non-PDF URLs already stored on the event are preserved when
     * re-submitted; newly crafted non-PDF values are rejected.
     *
     * @param int $post_id Event ID.
     * @return void
     */
    private function save_event_files_meta( $post_id ) {
        if ( ! isset( $_POST['zozo_file_uploads_present'] ) ) {
            return;
        }

        $redux     = get_option( 'zozo_eventcalendar', array() );
        $redux     = is_array( $redux ) ? $redux : array();
        $max_files = isset( $redux['zozo_max_files_per_upload'] )
            ? max( 1, absint( $redux['zozo_max_files_per_upload'] ) )
            : 1;

        $existing = get_post_meta( $post_id, '_zozo_file_uploads', true );
        if ( is_string( $existing ) && '' !== $existing ) {
            $existing = array( $existing );
        }
        if ( ! is_array( $existing ) ) {
            $existing = array();
        }
        $existing = array_values( array_filter( array_map( 'strval', $existing ) ) );

        $saved_files = array();

        if ( isset( $_POST['zozo_file_uploads'] ) && is_array( $_POST['zozo_file_uploads'] ) ) {
            $raw_files = map_deep( wp_unslash( $_POST['zozo_file_uploads'] ), 'sanitize_text_field' );

            foreach ( $raw_files as $file_item ) {
                $file_url = '';

                if ( is_numeric( $file_item ) ) {
                    $attachment_id = absint( $file_item );
                    $file_url      = (string) wp_get_attachment_url( $attachment_id );
                    if ( '' === $file_url ) {
                        continue;
                    }
                    if ( ! $this->is_event_doc_pdf( $file_url, $attachment_id ) ) {
                        // Preserve legacy non-PDF already stored; reject new IDs.
                        if ( ! in_array( $file_url, $existing, true ) ) {
                            continue;
                        }
                    }
                } else {
                    $file_url = esc_url_raw( (string) $file_item );
                    if ( '' === $file_url ) {
                        continue;
                    }
                    if ( ! $this->is_event_doc_pdf( $file_url ) ) {
                        if ( ! in_array( $file_url, $existing, true ) ) {
                            continue;
                        }
                    }
                }

                $saved_files[] = $file_url;
            }

            $saved_files = array_values( array_unique( $saved_files ) );

            if ( count( $saved_files ) > $max_files ) {
                $saved_files = array_slice( $saved_files, 0, $max_files );
            }
        }

        update_post_meta( $post_id, '_zozo_file_uploads', $saved_files );
    }

    /**
     * Whether a URL/attachment is a PDF suitable for Event Docs.
     *
     * Uses MIME type and wp_check_filetype — not extension alone.
     *
     * @param string   $file_url       File URL.
     * @param int|null $attachment_id Optional attachment ID.
     * @return bool
     */
    private function is_event_doc_pdf( $file_url, $attachment_id = null ) {
        $file_url = (string) $file_url;
        if ( '' === $file_url ) {
            return false;
        }

        if ( null === $attachment_id || $attachment_id < 1 ) {
            $attachment_id = function_exists( 'attachment_url_to_postid' )
                ? absint( attachment_url_to_postid( $file_url ) )
                : 0;
        }

        $mimes = array( 'pdf' => 'application/pdf' );

        if ( $attachment_id > 0 ) {
            $mime = (string) get_post_mime_type( $attachment_id );
            if ( '' !== $mime && 'application/pdf' !== $mime ) {
                return false;
            }

            $attached = get_attached_file( $attachment_id );
            if ( is_string( $attached ) && '' !== $attached ) {
                $check = wp_check_filetype( $attached, $mimes );
                if ( empty( $check['ext'] ) || 'pdf' !== $check['ext'] || empty( $check['type'] ) || 'application/pdf' !== $check['type'] ) {
                    return false;
                }
                return true;
            }

            if ( 'application/pdf' === $mime ) {
                return true;
            }
        }

        $path  = (string) wp_parse_url( $file_url, PHP_URL_PATH );
        $check = wp_check_filetype( $path, $mimes );
        return ! empty( $check['ext'] ) && 'pdf' === $check['ext']
            && ! empty( $check['type'] ) && 'application/pdf' === $check['type'];
    }

    /**
     * Sanitize a submitted event-meta value by field type.
     *
     * @param string               $raw Raw sanitized text.
     * @param array<string, mixed> $def Field definition.
     * @return string|int|null Null means reject (do not write).
     */
    private function sanitize_event_meta_value( $raw, $def ) {
        $type        = isset( $def['type'] ) ? $def['type'] : 'text';
        $allow_empty = ! array_key_exists( 'allow_empty', $def ) || $def['allow_empty'];

        if ( '' === $raw ) {
            return $allow_empty ? '' : null;
        }

        switch ( $type ) {
            case 'date':
                if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
                    return null;
                }
                return $raw;

            case 'time':
                if ( ! preg_match( '/^\d{2}:\d{2}(:\d{2})?$/', $raw ) ) {
                    return null;
                }
                // Normalize to HH:MM.
                return substr( $raw, 0, 5 );

            case 'color':
                $hex = sanitize_hex_color( $raw );
                if ( ! $hex ) {
                    return null;
                }
                return $hex;

            case 'select':
                $choices = isset( $def['choices'] ) && is_array( $def['choices'] ) ? $def['choices'] : array();
                // Empty string is a valid "None" repeat option.
                if ( '' === $raw ) {
                    return array_key_exists( '', $choices ) || empty( $choices ) ? '' : null;
                }
                // Prefer exact choice keys (status values like "On Date").
                if ( ! empty( $choices ) && array_key_exists( $raw, $choices ) ) {
                    return $raw;
                }
                $key = sanitize_key( $raw );
                if ( ! empty( $choices ) && array_key_exists( $key, $choices ) ) {
                    return $key;
                }
                if ( empty( $choices ) ) {
                    return $key;
                }
                return null;

            case 'number':
                if ( ! is_numeric( $raw ) ) {
                    return null;
                }
                $value = absint( $raw );
                $min   = isset( $def['min'] ) ? (int) $def['min'] : null;
                if ( null !== $min && $value < $min ) {
                    $value = $min;
                }
                return $value;

            case 'toggle':
                // Framework switch posts 1 / 0.
                return ( '1' === (string) $raw || 'true' === strtolower( (string) $raw ) || 1 === $raw || true === $raw )
                    ? '1'
                    : '0';

            default:
                return sanitize_text_field( $raw );
        }
    }

    /**
     * Recursive Sanitize
     */
    public function sanitize_recursive( $value, $key = '' ) {

        if ( is_array( $value ) ) {

            $clean = [];

            foreach ( $value as $k => $v ) {
                $clean[ $k ] = $this->sanitize_recursive( $v, $k );
            }

            return $clean;
        }

        // Preserve new lines only for options
        if ( $key === 'options' ) {
            return sanitize_textarea_field( $value );
        }

        return sanitize_text_field( $value );
    }

}

new Single_Settings();
