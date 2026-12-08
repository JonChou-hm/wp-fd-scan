<?php

/**
 * Multi-Year Event Cloner Engine
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class WP_Charity_Golf_Cloner {
    public static function init() : void {
        add_action( 'admin_post_golf_duplicate_event', [__CLASS__, 'handle_duplicate_event'] );
    }

    public static function handle_duplicate_event() : void {
        check_admin_referer( 'golf_duplicate_event_nonce' );
        if ( !current_user_can( 'edit_posts' ) ) {
            wp_die( esc_html__( 'Unauthorized user', 'shotgun-golf-pro' ) );
        }
        if ( !class_exists( 'Shotgun_Pro_Gate' ) || !Shotgun_Pro_Gate::can_use_cloner() ) {
            wp_die( wp_kses_post( Shotgun_Pro_Gate::render_upgrade_card( __( 'Multi-Year Event Cloner Requires Shotgun Golf Pro', 'shotgun-golf-pro' ), __( 'Instantly clone tournament packages, sponsor tiers, course information, and schedules into next season with 1-click in Shotgun Golf Pro.', 'shotgun-golf-pro' ), __( 'PRO FEATURE', 'shotgun-golf-pro' ) ) ), esc_html__( 'Pro License Required', 'shotgun-golf-pro' ), [
                'back_link' => true,
            ] );
        }
    }

}
