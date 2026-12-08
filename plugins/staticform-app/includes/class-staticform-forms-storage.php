<?php
/**
 * CRUD helpers for WordPress-side form configurations stored in wp_options.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StaticForm_Forms_Storage {

    const OPTION_KEY = 'staticform_forms';

    /**
     * Configs are site-wide and render on every page that uses their shortcode,
     * so managing them requires the right to change other users' content.
     */
    const CAPABILITY = 'edit_others_posts';

    public static function all() {
        $forms = get_option( self::OPTION_KEY, [] );
        return is_array( $forms ) ? $forms : [];
    }

    public static function get( $id ) {
        $forms = self::all();
        return isset( $forms[ $id ] ) ? $forms[ $id ] : null;
    }

    /**
     * Create or update a config. If $data has no 'id', one is generated.
     * Returns the saved config.
     */
    public static function save( array $data ) {
        $forms = self::all();

        if ( empty( $data['id'] ) ) {
            $data['id']        = substr( md5( uniqid( '', true ) ), 0, 12 );
            $data['created_at'] = gmdate( 'Y-m-d H:i:s' );
        }

        $id          = $data['id'];
        $forms[ $id ] = $data;
        update_option( self::OPTION_KEY, $forms );

        return $data;
    }

    public static function delete( $id ) {
        $forms = self::all();
        unset( $forms[ $id ] );
        update_option( self::OPTION_KEY, $forms );
    }

    /**
     * Sanitize and validate a config array coming from user input.
     */
    public static function sanitize( array $raw ) {
        $allowed_radii      = [ '', '0px', '4px', '8px', '12px', '9999px' ];
        $allowed_btn_radii  = [ '', '0px', '4px', '6px', '8px', '12px', '9999px' ];
        $allowed_spacings   = [ '', '12px', '16px', '28px', '36px' ];
        $allowed_aligns     = [ 'left', 'center', 'right' ];
        $allowed_success    = [ 'replace', 'button', 'banner' ];
        $allowed_btn_widths = [ '', 'full', '25%', '33%', '50%', '75%', '100px', '150px', '200px', '250px', '300px' ];
        $allowed_ui_types   = [ 'text', 'email', 'textarea', 'number', 'checkbox', 'select', 'file', 'date', 'datetime' ];

        $clean = [
            'id'                   => sanitize_key( $raw['id'] ?? '' ),
            'name'                 => sanitize_text_field( $raw['name'] ?? '' ),
            'sf_form_id'           => sanitize_text_field( $raw['sf_form_id'] ?? '' ),
            'captcha_type'         => (int) ( $raw['captcha_type'] ?? 0 ),
            'captcha_key_type'     => in_array( $raw['captcha_key_type'] ?? '', [ 'Challenge', 'Score' ], true ) ? $raw['captcha_key_type'] : '',
            'captcha_site_key'     => sanitize_text_field( $raw['captcha_site_key'] ?? '' ),
            'sf_form_name'         => sanitize_text_field( $raw['sf_form_name'] ?? '' ),
            'submit_label'         => sanitize_text_field( $raw['submit_label'] ?? 'Submit' ) ?: 'Submit',
            'accent_color'         => sanitize_hex_color( $raw['accent_color'] ?? '' ) ?? '',
            'button_text_color'    => sanitize_hex_color( $raw['button_text_color'] ?? '' ) ?? '',
            'text_color'           => sanitize_hex_color( $raw['text_color'] ?? '' ) ?? '',
            'label_color'          => sanitize_hex_color( $raw['label_color'] ?? '' ) ?? '',
            'help_color'           => sanitize_hex_color( $raw['help_color'] ?? '' ) ?? '',
            'input_bg_color'       => sanitize_hex_color( $raw['input_bg_color'] ?? '' ) ?? '',
            'border_color'         => sanitize_hex_color( $raw['border_color'] ?? '' ) ?? '',
            'error_color'          => sanitize_hex_color( $raw['error_color'] ?? '' ) ?? '',
            'border_radius'        => in_array( $raw['border_radius'] ?? '', $allowed_radii, true )     ? ( $raw['border_radius'] ?? '' )       : '',
            'field_spacing'        => in_array( $raw['field_spacing'] ?? '', $allowed_spacings, true )  ? ( $raw['field_spacing'] ?? '' )       : '',
            'button_width'         => in_array( $raw['button_width'] ?? '', $allowed_btn_widths, true ) ? ( $raw['button_width'] ?? '' )        : '',
            'button_align'         => in_array( $raw['button_align'] ?? '', $allowed_aligns, true )     ? ( $raw['button_align'] ?? 'left' )    : 'left',
            'button_border_radius' => in_array( $raw['button_border_radius'] ?? '', $allowed_btn_radii, true ) ? ( $raw['button_border_radius'] ?? '' ) : '',
            'submit_loading_text'  => sanitize_text_field( $raw['submit_loading_text'] ?? '' ),
            'success_style'        => in_array( $raw['success_style'] ?? '', $allowed_success, true ) ? ( $raw['success_style'] ?? 'button' ) : 'button',
            'success_message'      => sanitize_text_field( $raw['success_message']      ?? 'Thank you! Your message has been sent.' ),
            'success_button_text'  => sanitize_text_field( $raw['success_button_text']  ?? '✓' ),
            'success_duration'     => max( 0, (int) ( $raw['success_duration'] ?? 3 ) ),
            'fields'               => [],
        ];

        if ( ! empty( $raw['fields'] ) && is_array( $raw['fields'] ) ) {
            foreach ( $raw['fields'] as $f ) {
                if ( ! is_array( $f ) ) {
                    continue;
                }
                $clean['fields'][] = [
                    'id'          => sanitize_key( $f['id']          ?? '' ),
                    'uiType'      => in_array( $f['uiType'] ?? '', $allowed_ui_types, true ) ? $f['uiType'] : 'text',
                    'name'        => sanitize_key( $f['name']        ?? '' ),
                    'label'       => sanitize_text_field( $f['label']       ?? '' ),
                    'placeholder' => sanitize_text_field( $f['placeholder'] ?? '' ),
                    'helpText'    => sanitize_text_field( $f['helpText']    ?? '' ),
                    'required'    => ! empty( $f['required'] ),
                    'sensitive'   => ( $f['sensitive'] ?? false ) === true,
                    'options'     => sanitize_textarea_field( $f['options'] ?? '' ),
                    'minVal'      => sanitize_text_field( $f['minVal']      ?? '' ),
                    'maxVal'      => sanitize_text_field( $f['maxVal']      ?? '' ),
                    'step'        => sanitize_text_field( $f['step']        ?? '' ),
                    'minLength'   => sanitize_text_field( $f['minLength']   ?? '' ),
                    'maxLength'   => sanitize_text_field( $f['maxLength']   ?? '' ),
                    'pattern'     => sanitize_text_field( $f['pattern']     ?? '' ),
                    'multiple'    => ! empty( $f['multiple'] ),
                    'accept'      => sanitize_text_field( $f['accept']      ?? '' ),
                ];
            }
        }

        return $clean;
    }
}
