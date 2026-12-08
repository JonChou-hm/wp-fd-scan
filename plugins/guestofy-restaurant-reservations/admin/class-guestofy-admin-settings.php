<?php

/**
 * @link       http://southcorner.io/
 * @since      1.0.0
 *
 * @package    Guestofy
 * @subpackage Guestofy/admin
 */

defined( 'ABSPATH' ) || exit;

/**
 * @package    Guestofy
 * @subpackage Guestofy/admin
 * @author     Southcorner Web Development <mike@southcorner.io>
 */
class Guestofy_Admin_Settings {

    /**
     * Hook the methods to actions.
     *
     * @since 1.2.0.
     *
     * @return void
     */
    public function init()
    {
        add_action( 'wp_ajax_rv_save_settings', array( $this, 'save_settings' ) );
        add_action( 'wp_ajax_rv_get_settings', array( $this, 'get_settings' ) );
    }

    public function save_settings()
    {
        if( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( null, 403 );
        }

        $time_slots = array();
        $time_slot_exceptions = array();
        $confirmation_email = array( 'subject' => '', 'message' => '' );
        $unconfirmed_email = array( 'subject' => '', 'message' => '' );

        // Sanitize time slots
        foreach ( $_POST['time_slots'] as $time_slot ) {
            $times = array();

            foreach ( $time_slot['times'] as $time ) {
                $times[] = array(
                    sanitize_text_field( $time[0] ),
                    sanitize_text_field( $time[1] ),
                );
            }

            $time_slots[] = array(
                'id'    => sanitize_text_field( $time_slot['id'] ),
                'days'  => array_map( 'absint', $time_slot['days'] ),
                'times' => $times,
            );
        }

        // Sanitize time slot exceptions
        foreach ( $_POST['time_slot_exceptions'] as $time_slot_exception ) {
            $time_slot_exceptions[] = array(
                'id'          => sanitize_text_field( $time_slot_exception['id'] ),
                'description' => sanitize_text_field( $time_slot_exception['description'] ),
                'timeRange'   => array(
                    sanitize_text_field( $time_slot_exception['timeRange'][0] ),
                    sanitize_text_field( $time_slot_exception['timeRange'][1] ),
                ),
                'dateRange'   => array(
                    sanitize_text_field( $time_slot_exception['dateRange'][0] ),
                    sanitize_text_field( $time_slot_exception['dateRange'][1] ),
                ),
            );
        }

        // Sanitize confirmation email
        $confirmation_email['subject'] = sanitize_text_field( $_POST['confirmation_email']['subject'] ?? '' );
        $confirmation_email['message'] = wp_filter_post_kses( $_POST['confirmation_email']['message'] ?? '' );

        // Sanitize unconfirmed email
        $unconfirmed_email['subject']  = sanitize_text_field( $_POST['unconfirmed_email']['subject'] ?? '' );
        $unconfirmed_email['message']  = wp_filter_post_kses( $_POST['unconfirmed_email']['message'] ?? '' );

        // Update the settings
        update_option( 'rv_time_slots', json_encode( $time_slots, JSON_NUMERIC_CHECK ) );
        update_option( 'rv_time_slot_exceptions', $time_slot_exceptions );
        update_option( 'rv_confirmation_email', $confirmation_email );
        update_option( 'rv_unconfirmed_email', $unconfirmed_email );
        update_option( 'rv_confirmed_reservation_url', esc_url_raw( $_POST['confirmed_reservation_url'] ?? '' ) );

        do_action( 'guestofy_save_settings' );

        wp_send_json( array() );
    }

    public function get_settings()
    {   
        if( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( null, 403 );
        }

        $time_slots                = json_decode( get_option( 'rv_time_slots', json_encode( array() ) ) );
        $time_slot_exceptions      = get_option( 'rv_time_slot_exceptions', array() );
        $confirmation_email        = get_option( 'rv_confirmation_email', array() );
        $unconfirmed_email         = get_option( 'rv_unconfirmed_email', array() );
        $review_email              = get_option( 'guestofy_review_email', array() );
        $export_rules              = get_option( 'rv_export_rules', array() );
        $confirmed_reservation_url = get_option( 'rv_confirmed_reservation_url', '' );
        $buffer                    = absint( get_option( 'guestofy_buffer', 0 ) );

        wp_send_json( array( 
            'timeSlots'               => $time_slots,
            'timeSlotExceptions'      => $time_slot_exceptions,
            'confirmationEmail'       => $confirmation_email,
            'unconfirmedEmail'        => $unconfirmed_email,
            'reviewEmail'             => $review_email, 
            'exportRules'             => $export_rules, 
            'confirmedReservationUrl' => $confirmed_reservation_url, 
            'buffer'                  => $buffer, 
        ) );
    }

    public static function output()
    {
        echo '<div id="rv-settings"></div>';
    }

}

( new Guestofy_Admin_Settings() )->init();