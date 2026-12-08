<?php

namespace SrwVendor\Core\Helpers;

/**
 * Form builder helper functions.
 */
class FormBuilder {
    /**
     * @param array $field
     *
     * @return array
     */
    public static function parse_field_args( array $field ) : array {
        return wp_parse_args( $field, [
            'type'        => 'text',
            'name'        => '',
            'label'       => '',
            'html'        => '',
            'enable'      => 1,
            'required'    => 0,
            'options'     => [],
            'placeholder' => '',
            'css'         => '',
            'description' => '',
            'maxlength'   => '',
            'minlength'   => '',
            'files_limit' => 1,
        ] );
    }

    /**
     * The field types this build can render.
     *
     * @return array<string, array<string, string>>
     */
    public static function buttons_field() : array {
        $buttons = [
            'text'     => [
                'label' => esc_html__( 'Text', 'smart-refunds-returns-for-woocommerce' ),
            ],
            'textarea' => [
                'label' => esc_html__( 'Textarea', 'smart-refunds-returns-for-woocommerce' ),
            ],
            'checkbox' => [
                'label' => esc_html__( 'Checkbox', 'smart-refunds-returns-for-woocommerce' ),
            ],
            'radio'    => [
                'label' => esc_html__( 'Radio', 'smart-refunds-returns-for-woocommerce' ),
            ],
            'select'   => [
                'label' => esc_html__( 'Select', 'smart-refunds-returns-for-woocommerce' ),
            ],
        ];
        return $buttons;
    }

    /**
     * @param string $field_type
     *
     * @return bool
     */
    public static function is_field_type_available( string $field_type ) : bool {
        return isset( self::buttons_field()[$field_type] );
    }

    /**
     * Drop any saved field whose type this build cannot render - for example an
     * upload field left behind in the settings after moving from Pro to Free.
     *
     * @param array<string, array<string, mixed>> $fields
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_supported_fields( array $fields ) : array {
        return array_filter( $fields, static function ( array $field ) : bool {
            $data = self::parse_field_args( $field );
            return self::is_field_type_available( $data['type'] );
        } );
    }

}
