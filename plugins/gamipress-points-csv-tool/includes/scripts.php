<?php
/**
 * Scripts
 *
 * @package     GamiPress\Points_CSV_Tool\Scripts
 * @since       1.0.0
 */
// Exit if accessed directly
if( !defined( 'ABSPATH' ) ) exit;

/**
 * Register admin scripts
 *
 * @since       1.0.0
 * @return      void
 */
function gamipress_points_csv_tool_admin_register_scripts() {

    // Use minified libraries if SCRIPT_DEBUG is turned off
    $suffix = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';

    // Scripts
    wp_register_script( 'gamipress-points-csv-tool-admin-js', GAMIPRESS_POINTS_CSV_TOOL_URL . 'assets/js/gamipress-points-csv-tool-admin' . $suffix . '.js', array( 'jquery' ), GAMIPRESS_POINTS_CSV_TOOL_VER, true );

}
add_action( 'admin_init', 'gamipress_points_csv_tool_admin_register_scripts' );

/**
 * Enqueue admin scripts
 *
 * @since       1.0.0
 * @return      void
 */
function gamipress_points_csv_tool_admin_enqueue_scripts( $hook ) {


    // Tools page
    if( $hook === 'gamipress_page_gamipress_tools' ) {

        $user = get_userdata( get_current_user_id() );

        // Localize scripts
        wp_localize_script( 'gamipress-points-csv-tool-admin-js', 'gamipress_points_csv_tool', array(
            'user_id' => $user->ID,
            'user_name' => $user->user_login,
            'user_email' => $user->user_email,
        ) );

        // Scripts
        wp_enqueue_script( 'gamipress-points-csv-tool-admin-js' );

    }

}
add_action( 'admin_enqueue_scripts', 'gamipress_points_csv_tool_admin_enqueue_scripts', 100 );