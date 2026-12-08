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
class Guestofy_Email_Reservations_Shortcode
{

    /**
     * Render the [email_reservation] shortcode.
     *
     * @since 1.0.0.
     *
     * @param  array $fields
     * @return array $fields
     */
    public function render_shortcode()
    {

        wp_enqueue_script( 'reservations-email-reservation-shortcode' );

        return '<div id="email-reservation"></div>';

    }

}
