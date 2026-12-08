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
class Guestofy_Emails
{

    /**
     * The email instance.
     * 
     * @since 1.2.0.
     * 
     * @var RV_Email
     */
    private $email;

    public function __construct( $email )
    {
        $this->email = $email;
    }

    /**
     * Hook the methods to actions.
     *
     * @since 1.2.0.
     *
     * @return void
     */
    public static function init()
    {
        $email = ( new WP_Mail() )
                            ->templateHeader(plugin_dir_path( dirname( __FILE__ ) ) . 'templates/emails/header-default.php')
                            ->templateFooter(plugin_dir_path( dirname( __FILE__ ) ) . 'templates/emails/footer-default.php');
                            
        $self = new self( $email );

        add_action( 'unconfirmed_reservation', array( $self, 'send_unconfirmed_reservation_email' ), 10, 2 );
        add_action( 'template_redirect', array( $self, 'confirm_unconfirmed_reservation' ) );
        add_action( 'confirmed_reservation', array( $self, 'send_confirmed_reservation_email' ) );
        add_action( 'confirmed_reservation', array( $self, 'send_confirmed_reservation_admin_email' ) );
    }

    /**
     * Confirm a unconfirmed reservation via the URL in the unconfirmed reservation email.
     * 
     * @since 2.2.0.
     * 
     * @return void
     */
    public function confirm_unconfirmed_reservation()
    {
        // Don't continue if the action is not confirm_reservation.
        if( ! isset( $_GET[ 'action' ] ) || $_GET[ 'action' ] !== 'confirm_reservation' ) return;

        // Don't continue if the reservation ID is not present.
        if( ! isset( $_GET[ 'reservation_id' ] ) ) return;

        $reservation_id = absint( $_GET[ 'reservation_id' ] );

        // Verify the nonce.
        if( ! wp_verify_nonce( $_GET[ '_wpnonce' ], "unconfirmed_reservation_$reservation_id" ) ) return;

        // Update the post status.
        wp_update_post( array(
            'ID'          => $reservation_id,
            'post_status' => 'confirmed',
        ) );
    }

    /**
     * Send unconfirmed reservation email.
     * 
     * @since 2.2.0.
     * 
     * @return void
     */
    public function send_unconfirmed_reservation_email( $reservation_id, $reservation )
    {
        $recipient = $reservation->customer_email;

        // Gives us $subject and $message.
        extract( get_option( 'rv_unconfirmed_email' ) );

        $this->email
                ->to( $recipient )
                ->subject( $subject )
                ->template(plugin_dir_path( dirname( __FILE__ ) ) . 'templates/emails/body-default.php', [
                    'message' => Guestofy_Emails::parse_reservation_tags( $reservation, $message ),
                ])
                ->send();
    }

    /**
     * Sends a email as confirmation for the reservation.
     * 
     * @param int $reservation_id
     * @return bool
     */
    public function send_confirmed_reservation_email( $reservation_id )
    {
        $reservation = get_post( $reservation_id );
        $to = $reservation->customer_email;

        // Gives us $subject and $message.
        extract( get_option( 'rv_confirmation_email' ) );

        $this->email
                ->to( $to )
                ->subject( $subject )
                ->template(plugin_dir_path( dirname( __FILE__ ) ) . 'templates/emails/body-default.php', [
                    'message' => Guestofy_Emails::parse_reservation_tags( $reservation, $message ),
                ])
                ->send();
    }

    /**
     * Sends a email as confirmation for the reservation to the admin.
     * 
     * @since 2.2.0.
     * 
     * @param int $reservation_id
     * @return bool
     */
    public function send_confirmed_reservation_admin_email( $reservation_id )
    {
        $reservation = get_post( $reservation_id );

        $admin = get_user_by( 'email', get_option( 'admin_email' ) );
        $subject = sprintf( __( 'New reservation from %s', 'guestofy-restaurant-reservations' ), $reservation->customer_name );
        $seats       = guestofy_html_format_table_and_seat_numbers_by_seat_id( $reservation->room_id, $reservation->seat_ids );
        $name  = $reservation->customer_name;
        $email  = $reservation->customer_email;
        $phone  = $reservation->customer_phone;

        $message = sprintf( 
                    __( '%s placed a reservation for %s from %s and uses the following seats: %s <br> Phone: %s <br> Email: %s', 'guestofy-restaurant-reservations' ),
                    $name,
                    $reservation->reservation_date,
                    implode( ' '  . __( 'to', 'guestofy-restaurant-reservations' ) . ' ', $reservation->time_slot ),
                    $seats,
                    $email,
                    $phone,
                );

        $this->email
                ->to( $admin->user_email )
                ->subject( $subject )
                ->template(plugin_dir_path( dirname( __FILE__ ) ) . 'templates/emails/body-default.php', [
                    'message' => Guestofy_Emails::parse_reservation_tags( $reservation, $message ),
                ])
                ->send();
    }

    /**
     * Replace the tags in the supplied message.
     * 
     * @since 1.2.0.
     * 
     * @param  WP_Post $reservation 
     * @param  string  $message 
     * @return string
     */
    public static function parse_reservation_tags( $reservation, $message )
    {
        // The tag to replace.
        $tags = array( '{name}', '{date}', '{room}', '{seats}', '{confirm_url}' );

        // The values to replace them with.
        $name        = $reservation->customer_name;
        $date        = $reservation->reservation_date;
        $room        = get_the_title( $reservation->room_id );
        $seats       = guestofy_html_format_table_and_seat_numbers_by_seat_id( $reservation->room_id, $reservation->seat_ids );
        $confirm_url = add_query_arg( array(
            'action'         => 'confirm_reservation',
            'reservation_id' => $reservation->ID,
            '_wpnonce'       => wp_create_nonce( 'unconfirmed_reservation_' . $reservation->ID ),
        ), esc_url( get_option( 'rv_confirmed_reservation_url' ) ) );

        $tag_values = array(
            '{name}'        => $name,
            '{date}'        => $date,
            '{room}'        => $room,
            '{seats}'       => $seats,
            '{confirm_url}' => $confirm_url,
        );

        // Replace the placeholders.
        $parsed_message = str_replace( $tags, $tag_values, $message );

        return $parsed_message;
    }

}

// Start
Guestofy_Emails::init();