<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CCODR_Plan_Handler {

    public static function is_pro() {
        return function_exists('ccodrr_fs') && ccodrr_fs()->can_use_premium_code();
    }


    public static function upgrade_notice( $message = '' ) {
    if ( self::is_pro() ) {
        return;
    }

    $url = function_exists( 'ccodrr_fs' ) ? ccodrr_fs()->get_upgrade_url() : '#';

    echo '<div class="ccodr-upgrade-notice">';

    if ( $message ) {
        echo wp_kses_post( $message );
    } else {
        echo esc_html__( 'Upgrade to PRO for full access to all Controlled COD features.', 'controlled-cod-restriction' );
    }

    echo ' <a href="' . esc_url( $url ) . '" class="button button-primary">' . esc_html__( 'Upgrade Now', 'controlled-cod-restriction' ) . '</a>';

    echo '</div>';
    }
}
