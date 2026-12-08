<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Reservation_Validator {

    /**
     * Validate reservation form data.
     *
     * Returns an error message or false if valid.
     */
    public static function validate(
        $data,
        $context = 'public'
    ) {

        if (
            empty(
                trim(
                    $data['first_name'] ?? ''
                )
            )
        ) {

            return 'First name is required.';

        }

        if (
            empty(
                trim(
                    $data['last_name'] ?? ''
                )
            )
        ) {

            return 'Last name is required.';

        }

        $email =
            trim(
                $data['email'] ?? ''
            );

        if (
            'public' === $context &&
            empty(
                $email
            )
        ) {

            return 'Email is required.';

        }

        if (
            ! empty(
                $email
            ) &&
            ! is_email(
                $email
            )
        ) {

            return 'Please enter a valid email address.';

        }

        $settings =
            self::get_event_settings(
                $data
            );

        if (
            $settings &&
            $settings->show_phone
        ) {

            $phone =
                preg_replace(
                    '/\D/',
                    '',
                    $data['phone'] ?? ''
                );

            // If a phone number is entered,
            // it must be valid.
            if (
                ! empty(
                    $phone
                ) &&
                strlen(
                    $phone
                ) !== 10
            ) {

                return 'Please enter a valid 10-digit phone number.';

            }

            // On the public form, require a phone
            // number if the event settings require it.
            if (
                'public' === $context &&
                $settings->require_phone &&
                empty(
                    $phone
                )
            ) {

                return 'Please enter a valid 10-digit phone number.';

            }

        }

        return false;

    }

    /**
     * Get the event settings for a reservation.
     *
     * @param array $data Reservation data.
     *
     * @return object|null
     */
    private static function get_event_settings(
        $data
    ) {

        if (
            empty(
                $data['slot_id']
            )
        ) {

            return null;

        }

        $slot =
            EZAU_Slot::get(
                intval(
                    $data['slot_id']
                )
            );

        if (
            ! $slot
        ) {

            return null;

        }

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        if (
            ! $room
        ) {

            return null;

        }

        return EZAU_Event_Settings::get(
            $room->event_id
        );

    }

}