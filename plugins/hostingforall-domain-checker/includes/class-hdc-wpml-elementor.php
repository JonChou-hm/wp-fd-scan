<?php
/**
 * WPML integration for Elementor widget fields.
 *
 * Ensures Elementor widget controls (placeholder/button text) are available in WPML Advanced Translation Editor
 * so each language can have its own widget texts.
 *
 * This is optional and only runs when WPML is active.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_filter( 'wpml_elementor_widgets_to_translate', 'hfadc_wpml_register_elementor_widgets' );

/**
 * Register widget fields for WPML translation editor.
 *
 * @param array $widgets
 * @return array
 */
function hfadc_wpml_register_elementor_widgets( $widgets ) {

    // Only proceed if WPML is active.
    if ( ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
        return $widgets;
    }

    $widget_fields = [
        'fields'     => [
            [
                'field'       => 'placeholder_text',
                'type'        => __( 'Placeholder Text', 'hostingforall-domain-checker' ),
                'editor_type' => 'LINE',
            ],
            [
                'field'       => 'button_text',
                'type'        => __( 'Button Text', 'hostingforall-domain-checker' ),
                'editor_type' => 'LINE',
            ],
        ],
    ];

    $widgets['hfadc_domain_checker'] = array_merge(
        [ 'conditions' => [ 'widgetType' => 'hfadc_domain_checker' ] ],
        $widget_fields
    );

    return $widgets;
}
