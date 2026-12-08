<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Mailer {

    public static function send_reservation_confirmation(
        $reservation_id
    ) {

        $reservation =
            EZAU_Reservation::get(
                $reservation_id
            );

        if ( ! $reservation ) {

            return false;

        }

        if (
            empty( $reservation->email ) ||
            ! is_email( $reservation->email )
        ) {

            return false;

        }

        if ( EZAU_Reservation::STATUS_CONFIRMED !== $reservation->status ) {

            return false;

        }

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        if ( ! $slot ) {

            return false;

        }

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        if ( ! $room ) {

            return false;

        }

        $event =
            EZAU_Event::get(
                $room->event_id
            );

        if ( ! $event ) {

            return false;

        }
            
        $settings =
            EZAU_Event_Settings::get(
                $event->id
            );

        $context =
            array(

                'reservation' =>
                    $reservation,

                'slot' =>
                    $slot,

                'room' =>
                    $room,

                'event' =>
                    $event,
                    
                'settings' =>
                    $settings,

                'page_url' =>
                    EZAU_Event::get_public_page_url(
                        $event
                    ),

            );

        $subject =
            EZAU_Email_Template::get_confirmation_subject();

        $message =
            EZAU_Email_Template::reservation_confirmation(
                $context
            );

        $headers =
            array(
                'Content-Type: text/html; charset=UTF-8'
            );

        $sent =
            wp_mail(
                $reservation->email,
                $subject,
                $message,
                $headers
            );

        if ( ! $sent ) {

            EZAU_Activity::log(

                EZAU_Activity::TYPE_EMAIL_FAILED,

                sprintf(

                    'Failed to send reservation confirmation email to %s %s (%s).',

                    $reservation->first_name,

                    $reservation->last_name,

                    $reservation->email

                ),

                $event->id

            );

        }

        return $sent;

    }
    
    /**
     * Send a reservation verification email.
     *
     * @param int $reservation_id Reservation ID.
     *
     * @return bool
     */
    public static function send_reservation_verification(
        $reservation_id
    ) {

        $reservation =
            EZAU_Reservation::get(
                $reservation_id
            );

        if ( ! $reservation ) {

            return false;

        }

        if (
            empty( $reservation->email ) ||
            ! is_email( $reservation->email )
        ) {

            return false;

        }

        if ( EZAU_Reservation::STATUS_PENDING !== $reservation->status ) {

            return false;

        }

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        if ( ! $slot ) {

            return false;

        }

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        if ( ! $room ) {

            return false;

        }

        $event =
            EZAU_Event::get(
                $room->event_id
            );

        if ( ! $event ) {

            return false;

        }

        $settings =
            EZAU_Event_Settings::get(
                $event->id
            );

        $context =
            array(

                'reservation' =>
                    $reservation,

                'slot' =>
                    $slot,

                'room' =>
                    $room,

                'event' =>
                    $event,

                'settings' =>
                    $settings,

                'page_url' =>
                    EZAU_Event::get_public_page_url(
                        $event
                    ),

            );

        $subject =
            EZAU_Email_Template::get_verification_subject();

        $message =
            EZAU_Email_Template::reservation_verification(
                $context
            );

        $headers =
            array(
                'Content-Type: text/html; charset=UTF-8'
            );

        $sent =
            wp_mail(
                $reservation->email,
                $subject,
                $message,
                $headers
            );

        if ( ! $sent ) {

            EZAU_Activity::log(

                EZAU_Activity::TYPE_EMAIL_FAILED,

                sprintf(

                    'Failed to send reservation verification email to %s %s (%s).',

                    $reservation->first_name,
                    $reservation->last_name,
                    $reservation->email

                ),

                $event->id

            );

        }

        return $sent;

    }
    
    public static function send_reservation_cancellation(
        $reservation_id
    ) {

        $reservation =
            EZAU_Reservation::get(
                $reservation_id
            );

        if ( ! $reservation ) {

            return false;

        }

        if (
            empty( $reservation->email ) ||
            ! is_email( $reservation->email )
        ) {

            return false;

        }

        if ( EZAU_Reservation::STATUS_CANCELLED !== $reservation->status ) {

            return false;

        }

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        if ( ! $slot ) {

            return false;

        }

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        if ( ! $room ) {

            return false;

        }

        $event =
            EZAU_Event::get(
                $room->event_id
            );

        if ( ! $event ) {

            return false;

        }

        $context =
            array(

                'reservation' =>
                    $reservation,

                'slot' =>
                    $slot,

                'room' =>
                    $room,

                'event' =>
                    $event,

                'page_url' =>
                    EZAU_Event::get_public_page_url(
                        $event
                    ),

            );

        $subject =
            EZAU_Email_Template::get_cancellation_subject();

        $message =
            EZAU_Email_Template::reservation_cancellation(
                $context
            );

        $headers =
            array(
                'Content-Type: text/html; charset=UTF-8'
            );

        $sent =
            wp_mail(
                $reservation->email,
                $subject,
                $message,
                $headers
            );

        if ( ! $sent ) {

            EZAU_Activity::log(

                EZAU_Activity::TYPE_EMAIL_FAILED,

                sprintf(

                    'Failed to send reservation cancellation email to %s %s (%s).',

                    $reservation->first_name,

                    $reservation->last_name,

                    $reservation->email

                ),

                $event->id

            );

        }

        return $sent;

    }
    

    /**
     * Send a reservation update email.
     *
     * @param int $reservation_id Reservation ID.
     *
     * @return bool
     */
    public static function send_reservation_update(
        $reservation_id
    ) {

        $reservation =
            EZAU_Reservation::get(
                $reservation_id
            );

        if ( ! $reservation ) {

            return false;

        }

        if (
            empty( $reservation->email ) ||
            ! is_email( $reservation->email )
        ) {

            return false;

        }

        if ( EZAU_Reservation::STATUS_CONFIRMED !== $reservation->status ) {

            return false;

        }

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        if ( ! $slot ) {

            return false;

        }

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        if ( ! $room ) {

            return false;

        }

        $event =
            EZAU_Event::get(
                $room->event_id
            );

        if ( ! $event ) {

            return false;

        }

        $context =
            array(

                'reservation' =>
                    $reservation,

                'slot' =>
                    $slot,

                'room' =>
                    $room,

                'event' =>
                    $event,

            );

        $subject =
            EZAU_Email_Template::get_update_subject();

        $message =
            EZAU_Email_Template::reservation_update(
                $context
            );

        $headers =
            array(
                'Content-Type: text/html; charset=UTF-8'
            );

        $sent =
            wp_mail(
                $reservation->email,
                $subject,
                $message,
                $headers
            );

        if ( ! $sent ) {

            EZAU_Activity::log(

                EZAU_Activity::TYPE_EMAIL_FAILED,

                sprintf(

                    'Failed to send reservation update email to %s %s (%s).',

                    $reservation->first_name,
                    $reservation->last_name,
                    $reservation->email

                ),

                $event->id

            );

        }

        return $sent;

    }

}