<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Brightery_Conversion_Toolkit_Exit_Intent {
    public static function get_copy( $settings ) {
        $defaults = array(
            'title'       => 'Wait! Before you go...',
            'message'     => 'Get 10% off your first order.',
            'button_text' => 'Shop Now',
        );

        $copy = isset( $settings['exit_intent'] ) && is_array( $settings['exit_intent'] ) ? $settings['exit_intent'] : array();

        return array(
            'title'       => isset( $copy['title'] ) ? sanitize_text_field( $copy['title'] ) : $defaults['title'],
            'message'     => isset( $copy['message'] ) ? sanitize_text_field( $copy['message'] ) : $defaults['message'],
            'button_text' => isset( $copy['button_text'] ) ? sanitize_text_field( $copy['button_text'] ) : $defaults['button_text'],
        );
    }
}
