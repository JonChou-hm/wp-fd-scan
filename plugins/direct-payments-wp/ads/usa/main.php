<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 

// add_action('admin_notices', 'digages_july_notice_display');
// add_action('admin_init', 'digages_july_notice_handle_action');
function digages_july_notice_display() {
    
    if (! is_admin() ) return;

    $user_id = get_current_user_id();
    $today   = gmdate('m-d');

    switch ( $today ) {
        case '07-03':
            $notice_key = 'digages_july_notice_0703';
            $day_code   = '0703';
            include plugin_dir_path(__FILE__) . 'day1.php';
            break;

        case '07-04':
            $notice_key = 'digages_july_notice_0704';
            $day_code   = '0704';
            include plugin_dir_path(__FILE__) . 'day3.php';
            break;

        case '07-05':
            $notice_key = 'digages_july_notice_0705';
            $day_code   = '0705';
            include plugin_dir_path(__FILE__) . 'day2.php';
            break;

        case '07-06':
            $notice_key = 'digages_july_notice_0706';
            $day_code   = '0706';
            include plugin_dir_path(__FILE__) . 'day4.php';
            break;

        default:
            return; // Not July 3–6
    }

    // Skip if user already dismissed or delayed
    $skip_until = get_user_meta( $user_id, "{$notice_key}_skip", true );
    if ( $skip_until && strtotime( $skip_until ) > current_time( 'timestamp' ) ) {
        return;
    }
    if ( get_transient( "{$notice_key}_dismiss_{$user_id}" ) ) {
        return;
    }

    // Securely generate URLs with nonce
    $dismiss_url = wp_nonce_url(
        add_query_arg(
            [
                'digages_july_action' => 'dismiss',
                'notice'              => $day_code,
            ],
            admin_url( 'admin.php' )
        ),
        'digages_july_notice_action',
        '_wpnonce'
    );

    $skip_url = wp_nonce_url(
        add_query_arg(
            [
                'digages_july_action' => 'skip',
                'notice'              => $day_code,
            ],
            admin_url( 'admin.php' )
        ),
        'digages_july_notice_action',
        '_wpnonce'
    );

    
}


function digages_july_notice_handle_action() {

    if (! is_admin() ) return;

    // Verify nonce
    if (
        ! isset( $_GET['_wpnonce'] )
        || ! wp_verify_nonce(
            sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ),
            'digages_july_notice_action'
        )
    ) {
        wp_die( esc_html__( 'Security check failed. Please refresh and try again.', 'direct-payments-for-woocommerce-pro' ) );
    }

    $user_id     = get_current_user_id();
    $action      = isset( $_GET['digages_july_action'] ) ? sanitize_text_field( wp_unslash( $_GET['digages_july_action'] ) ) : '';
    $notice_day  = isset( $_GET['notice'] ) ? sanitize_text_field( wp_unslash( $_GET['notice'] ) ) : '';
    $valid_days  = [ '0703', '0704', '0705', '0706' ];

    if ( ! in_array( $notice_day, $valid_days, true ) ) {
        return;
    }

    $notice_key = 'digages_july_notice_' . $notice_day;

    if ( $action === 'dismiss' ) {
        // Temporary dismiss for 10 minutes
        set_transient( "{$notice_key}_dismiss_{$user_id}", true, 60 * 10 );
        $redirect_url = remove_query_arg( [ 'digages_july_action', 'notice', '_wpnonce' ] );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    if ( $action === 'skip' ) {
        // Skip until same date next year
        $next_year_date = ( gmdate( 'Y' ) + 1 ) . '-' . substr( $notice_day, 0, 2 ) . '-' . substr( $notice_day, 2 );
        update_user_meta( $user_id, "{$notice_key}_skip", $next_year_date );
        $redirect_url = remove_query_arg( [ 'digages_july_action', 'notice', '_wpnonce' ] );
        wp_safe_redirect( $redirect_url );
        exit;
    }
}



?>