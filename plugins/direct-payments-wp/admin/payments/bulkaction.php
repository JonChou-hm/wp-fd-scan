<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 

// Verify and process the form submission
if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
    // Process the desktop form
    if ( isset( $_POST['digages_desktop_form_submitted'], $_POST['digages_desktop_form_nonce'] ) && 
         wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['digages_desktop_form_nonce'] ) ), 'digages_desktop_form_submitted' ) ) {

        $bulk_action = isset( $_POST['bulk_action'] ) ? sanitize_text_field( wp_unslash( $_POST['bulk_action'] ) ) : '';
        $selected_orders = isset( $_POST['post'] ) ? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['post'] ) ) ) ) ) : array();

        global $wpdb;

        // Table name
        $table_name = $wpdb->prefix . 'digages_direct_payment';

        // Process the selected orders based on the bulk action
        if ( ! empty( $selected_orders ) && $bulk_action ) {
            foreach ( $selected_orders as $payment_id ) {
                $new_status = null;

                // Get the payment record from the database
                $payment = $wpdb->get_row( $wpdb->prepare(
                    "SELECT * FROM $table_name WHERE id = %d", 
                    $payment_id
                ) );

                if ( $payment ) {
                    // Switch to perform actions based on bulk action
                    switch ( $bulk_action ) {
                        case 'mark_confirmed':
                            $new_status = 'Confirmed';
                            break;
                        case 'mark_pending':
                            $new_status = 'Pending';
                            break;
                        case 'mark_test':
                            $new_status = 'Test';
                            break;
                        case 'mark_cancelled':
                            $new_status = 'Cancelled';
                            break;
                        case 'trash':
                            // Delete the record from the database
                            $wpdb->delete( $table_name, array( 'id' => $payment_id ), array( '%d' ) );
                            continue 2; // Skip the rest of the code and continue with the next payment
                    }

                    // Update the payment status
                    if ( isset( $new_status ) ) {
                        $wpdb->update(
                            $table_name,
                            array( 'status' => $new_status ), // Data to update
                            array( 'id' => $payment_id ), // Where condition
                            array( '%s' ), // Data format (status is string)
                            array( '%d' ) // Where condition format (id is integer)
                        );
                    }
                }
            }
        }
    }
}
?>
