<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CCODR_Render {
    public static function render_payment_fields( $gateway_id, $description, $max_cod_total, $allowed_cats ) {
    $errors = CCODR_Restrictions::get_restriction_messages( $max_cod_total, $allowed_cats );

    echo wp_kses_post( wpautop( $description ) );

    if ( ! empty( $errors ) ) {
        echo '<div class="ccodr-errors">';
        foreach ( $errors as $error ) {
            echo '<p>' . wp_kses_post( $error ) . '</p>';
        }
        echo '</div>';   
        
    }
}
}
