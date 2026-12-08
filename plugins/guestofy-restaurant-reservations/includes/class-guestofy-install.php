<?php

/**
 * @link       http://southcorner.io/
 * @since      1.0.0
 *
 * @package    Guestofy
 * @subpackage Guestofy/public
 */

defined( 'ABSPATH' ) || exit;

/**
 * @package    Guestofy
 * @subpackage Guestofy/public
 * @author     Southcorner Web Development <mike@southcorner.io>
 */
class Guestofy_Install
{

    public static function install()
    {
        $self = new self();

        $self->set_default_option_values();
    }

    /**
     * Set the default option values.
     * 
     * @since 1.0.0.
     * 
     * @return void
     */
    public function set_default_option_values()
    {
        add_option( 'guestofy_buffer', 30 );
        add_option( 'rv_time_slots', json_encode( array() ) );
        add_option( 'rv_time_slot_exceptions', array() );
        add_option( 'rv_export_rules', array() );
        add_option( 'rv_confirmed_reservation_url', site_url() );

        add_option( 'rv_confirmation_email', array( 
            'subject' => __( 'Reservation Confirmed', 'guestofy-restaurant-reservations' ),
            'message' => sprintf( 
                '<p><strong>%s</strong></p><p></p><p>%s</p><p></p><p>{seats}</p>',
                __( 'Hello {name},', 'guestofy-restaurant-reservations' ),
                __( 'This is a confirmation for your booking on {date} in {room} with seats:', 'guestofy-restaurant-reservations' ),
            ),
        ) );

        add_option( 'rv_unconfirmed_email', array( 
            'subject' => sprintf( 'Reservation Unconfirmed', 'guestofy-restaurant-reservations' ),
            'message' => sprintf( 
                '<p><strong>%s</strong></p><p></p><p>%s</p><p></p><p>{confirm_url}</p>',
                __( 'Hello {name},', 'guestofy-restaurant-reservations' ),
                __( 'Your reservation is unconfirmed. Please click the link below to confirm your reservation.', 'guestofy-restaurant-reservations' ),
            ),
        ) );

        add_option( 'guestofy_review_email', array( 
            'subject' => sprintf( '%s Review', get_bloginfo( 'name' ) ),
            'time'    => '06:00',
            'message' => sprintf( 
                '<p><strong>%s</strong></p><p></p><p>%s <a href="https://business.google.com/" target="_blank" ref="nofollow noopener noreferrer">review</a>.</p>',
                __( 'Hello,', 'guestofy-restaurant-reservations' ),
                __( 'We hoped you enjoyed yourself yesterday. We would be very grateful if you could leave us a', 'guestofy-restaurant-reservations' ),
            ),
        ) );
    }

}
