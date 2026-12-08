<?php
/**
 * Tool
 *
 * @package     GamiPress\Points_CSV_Tool\Tool
 * @since       1.0.0
 */
// Exit if accessed directly
if( !defined( 'ABSPATH' ) ) exit;

/**
 * Register Points CSV Tool meta boxes
 *
 * @since  1.0.0
 *
 * @param array $meta_boxes
 *
 * @return array
 */
function gamipress_points_csv_tool_meta_boxes( $meta_boxes ) {

    // Setup a custom array of points types
    $points_type_options = array( '' => __( 'Choose a points type', 'gamipress-points-csv-tool' ) );

    foreach ( gamipress_get_points_types() as $slug => $data ) {
        $points_type_options[$slug] = $data['plural_name'];
    }

    $meta_boxes['points-csv-tool'] = array(
        'title' => __( 'Points CSV Import/Export', 'gamipress-points-csv-tool' ),
        'fields' => apply_filters( 'gamipress_points_csv_tool_fields', array(

            // Export

            'export_points_csv_points_type' => array(
                'name' => __( 'Points Type To Export', 'gamipress-points-csv-tool' ),
                'desc' => __( 'Choose the points type.', 'gamipress-points-csv-tool' ),
                'type' => 'select',
                'options' => $points_type_options
            ),
            'export_points_csv' => array(
                'label' => __( 'Export User Points', 'gamipress-points-csv-tool' ),
                'type' => 'button',
                'icon' => 'dashicons-download',
                'button' => 'primary',
                'action' => 'export_points_csv'

            ),

            // Import

            'import_points_csv_file' => array(
                'name' => __( 'CSV File', 'gamipress-points-csv-tool' ),
                'type' => 'text',
                'attributes' => array(
                    'type' => 'file',
                    'accept' => '.csv'
                )
            ),
            'import_actions' => array(
                'type' => 'multi_buttons',
                'buttons' => array(
                    'import_points_csv' => array(
                        'label' => __( 'Import User Points', 'gamipress-points-csv-tool' ),
                        'type' => 'button',
                        'button' => 'primary',
                        'icon' => 'dashicons-upload',
                        'action' => 'import_points_csv'
                    ),
                    'download_points_csv_template' => array(
                        'label' =>  __( 'Download CSV Template', 'gamipress-points-csv-tool' ),
                        'type' => 'button',
                        'icon' => 'dashicons-media-spreadsheet',
                    )
                ),
            ),

        ) ),
        'vertical_tabs' => true,
        'tabs' => apply_filters( 'gamipress_points_csv_tool_tabs', array(
            'export_points_csv' => array(
                'icon' => 'dashicons-download',
                'title' => __( 'Export', 'gamipress-points-csv-tool' ),
                'fields' => array(
                    'export_points_csv_points_type',
                    'export_points_csv',
                ),
            ),
            'import_points_csv' => array(
                'icon' => 'dashicons-upload',
                'title' => __( 'Import', 'gamipress-points-csv-tool' ),
                'fields' => array(
                    'import_points_csv_file',
                    'import_actions',
                ),
            ),
        ) )
    );

    return $meta_boxes;

}
add_filter( 'gamipress_tools_import_export_meta_boxes', 'gamipress_points_csv_tool_meta_boxes' );

/**
 * AJAX handler for the export points csv tool
 *
 * @since 1.0.0
 */
function gamipress_points_csv_tool_ajax_export() {

    global $wpdb;

    // Check user capabilities
    if( ! current_user_can( gamipress_get_manager_capability() ) ) {
        wp_send_json_error( __( 'You are not allowed to perform this action.', 'gamipress-points-csv-tool' ) );
    }

    // Setup vars
    $points_types = gamipress_get_points_types();
    $points_type = ( isset( $_REQUEST['points_type'] ) ? $_REQUEST['points_type'] : '' );
    $loop = ( isset( $_REQUEST['loop'] ) ? absint( $_REQUEST['loop'] ) : 0 );
    $limit = 200;
    $offset = $limit * $loop;
    $items_to_export = array();

    if( $loop === 0 ) {
        // Set the CSV headers
        $items_to_export[] = array(
            'user'          => __( 'User', 'gamipress-points-csv-tool' ),
            'points'        => __( 'Points', 'gamipress-points-csv-tool' ),
            'points_type'   => __( 'Points Type (slug)', 'gamipress-points-csv-tool' )
        );
    }

    // Check the points type received
    if( ! isset( $points_types[$points_type] ) ) {
        wp_send_json_error( __( 'Wrong points type to export.', 'gamipress-points-csv-tool' ) );
    }

    ignore_user_abort( true );

    if ( ! gamipress_is_function_disabled( 'set_time_limit' ) ) {
        set_time_limit( 0 );
    }

    // Get all stored users
    $users = $wpdb->get_results( "SELECT * FROM {$wpdb->users} ORDER BY ID ASC LIMIT {$offset}, {$limit}" );

    if( empty( $users ) ) {
        // Return a success message
        wp_send_json_success( __( 'User\'s points balances export process has been done successfully.', 'gamipress-points-csv-tool' ) );
    }

    // Let's to get the data from our users
    foreach( $users as $user ) {

        $items_to_export[] = array(
            'user' => $user->user_login,
            'points' => gamipress_get_user_points( $user->ID, $points_type ),
            'points_type' => $points_type
        );

    }

    $exported_users = $limit * ( $loop + 1 );
    $users_count = absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} ORDER BY ID ASC" ) );
    $total = $users_count - $exported_users;

    if( $total > 0 ) {
        // Return a run again message
        wp_send_json_success( array(
            'run_again' => true,
            'items'     => $items_to_export,
            'message'   => sprintf( __( '%d remaining users', 'gamipress-points-csv-tool' ), ( $users_count - $exported_users ) ),
        ) );
    } else {
        // Return a run again message
        wp_send_json_success( array(
            'run_again' => false,
            'items'     => $items_to_export,
            'message'   => __( 'User\'s points balances export process has been done successfully.', 'gamipress-points-csv-tool' ),
        ) );
    }

}
add_action( 'wp_ajax_gamipress_points_csv_tool_export', 'gamipress_points_csv_tool_ajax_export' );


/**
 * AJAX handler for the import points csv tool
 *
 * @since 1.0.0
 */
function gamipress_points_csv_tool_ajax_import() {

    // Check user capabilities
    if( ! current_user_can( gamipress_get_manager_capability() ) ) {
        wp_send_json_error( __( 'You are not allowed to perform this action.', 'gamipress-points-csv-tool' ) );
    }

    // Check parameters received
    if( ! isset( $_FILES['file'] ) ) {
        wp_send_json_error( __( 'No file to import.', 'gamipress-points-csv-tool' ) );
    }

    $import_file = $_FILES['file']['tmp_name'];

    if( empty( $import_file ) ) {
        wp_send_json_error( __( 'Can\'t retrieve the file to import, check server file permissions.', 'gamipress-points-csv-tool' ) );
    }

    ignore_user_abort( true );

    if ( ! gamipress_is_function_disabled( 'set_time_limit' ) ) {
        set_time_limit( 0 );
    }

    // Retrieve the content from the file
    $file_contents = file_get_contents( $import_file );

    if( empty( $file_contents ) ) {
        wp_send_json_error( __( 'Empty file, so nothing to import.', 'gamipress-points-csv-tool' ) );
    }

    // Setup vars
    $points_types = gamipress_get_points_types();

    // Explode by line breaks
    $lines = explode( "\n", $file_contents );

    foreach( $lines as $number => $line ) {

        $columns = str_getcsv( $line );

        if( count( $columns ) >= 3 ) {

            $user = false;
            $points = 0;
            $points_type = '';
            $log_description = '';

            // User
            if( isset( $columns[0] ) && ! empty( $columns[0] ) ) {

                $user_field = 'login';

                if( filter_var( $columns[0], FILTER_VALIDATE_EMAIL ) ) {
                    $user_field = 'email';
                } else if( is_numeric( $columns[0] ) ) {
                    $user_field = 'id';
                }

                $user = get_user_by( $user_field, $columns[0] );

            }

            // Points
            if( isset( $columns[1] ) && is_numeric( $columns[1] ) ) {

                $points = absint( $columns[1] );

            }

            // Points Type
            if( isset( $columns[2] ) && ! empty( $columns[2] ) && isset( $points_types[$columns[2]] ) ) {

                $points_type = $columns[2];

            }

            // Log Description
            if( isset( $columns[3] ) && ! empty( $columns[3] ) ) {

                $log_description = $columns[3];

            }

            // Check if everything is done
            if( $user && $points > 0 && ! empty( $points_type ) ) {

                // When award points passing an admin ID, we need to pass the full new amount
                $current_points = gamipress_get_user_points( $user->ID, $points_type );

                $args = array(
                    'admin_id'  => get_current_user_id(),
                    'reason'    => $log_description,
                    'log_type'  => 'points_award'
                );

                // If log description is empty, let GamiPress to setup it from log settings
                if( empty( $log_description ) ) {
                    $args = array( 'admin_id'  => get_current_user_id() );
                }

                // Award the points to the user
                gamipress_award_points_to_user( $user->ID, $points + $current_points, $points_type, $args );

            }

        }

    }

    // Return a success message
    wp_send_json_success( __( 'User\'s points balances has been updated successfully.', 'gamipress-points-csv-tool' ) );
}
add_action( 'wp_ajax_gamipress_points_csv_tool_import', 'gamipress_points_csv_tool_ajax_import' );