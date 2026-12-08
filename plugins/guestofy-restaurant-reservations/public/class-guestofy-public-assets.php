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
class Guestofy_Public_Assets
{

    /**
     * Register all the styles which may be used on the public side.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_scripts()
    {

        wp_register_script( 'reservations-woocommerce-reservation-shortcode', plugin_dir_url( dirname( __FILE__ ) ) . 'assets/js/woocommerce-reservation-shortcode.min.js', array(), GUESTOFY_VERSION, true );

        wp_register_script( 'reservations-email-reservation-shortcode', plugin_dir_url( dirname( __FILE__ ) ) . 'assets/js/email-reservation-shortcode.min.js', array(), GUESTOFY_VERSION, true );

        $l10n = array(
            'ajaxurl'      => admin_url( 'admin-ajax.php' ),
            'restUrl'      => rest_url(),
            'nonce'        => wp_create_nonce( 'wp_rest' ),

            'name'   => __( 'Name', 'guestofy-restaurant-reservations' ),
            'email'   => __( 'Email', 'guestofy-restaurant-reservations' ),
            'pickADay'   => __( 'Pick a day', 'guestofy-restaurant-reservations' ),
            'room'   => __( 'Room', 'guestofy-restaurant-reservations' ),
            'placeReservation'   => __( 'Place Reservation', 'guestofy-restaurant-reservations' ),
            'reservationPlaced'   => __( 'Your reservation has been placed!', 'guestofy-restaurant-reservations' ),
            'emailInstructions'   => __( 'Check your email for confirmation.', 'guestofy-restaurant-reservations' ),
            'seats'   => __( 'Seats', 'guestofy-restaurant-reservations' ),
            'next'   => __( 'Next', 'guestofy-restaurant-reservations' ),
            'back'   => __( 'Back', 'guestofy-restaurant-reservations' ),
            'productInfo'   => __( 'Product Information', 'guestofy-restaurant-reservations' ),
            'filterBy'   => __( 'Filter by', 'guestofy-restaurant-reservations' ),
            'noProducts'   => __( 'No Products Found', 'guestofy-restaurant-reservations' ),
            'all'   => __( 'All', 'guestofy-restaurant-reservations' ),
            'pay'   => __( 'Pay', 'guestofy-restaurant-reservations' ),
            'order'   => __( 'Order', 'guestofy-restaurant-reservations' ),
            'people'   => __( 'People', 'guestofy-restaurant-reservations' ),
            'date'   => __( 'Date', 'guestofy-restaurant-reservations' ),
            'phone'   => __( 'Phone', 'guestofy-restaurant-reservations' ),
        );

        wp_localize_script( 'reservations-woocommerce-reservation-shortcode', 'Reservations', $l10n );
        wp_localize_script( 'reservations-email-reservation-shortcode', 'Reservations', $l10n );
    }

}
