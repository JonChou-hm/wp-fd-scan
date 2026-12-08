<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Event_Validator {

    /**
     * Validate event data.
     *
     * @param array $data Event data.
     *
     * @return string|false
     */
    public static function validate( $data ) {

        $title = trim(
            wp_unslash(
                $data['title'] ?? ''
            )
        );

        if ( '' === $title ) {

            return 'Event title is required.';

        }

        $status = $data['status'] ?? '';

        if (
            ! in_array(
                $status,
                array(
                    EZAU_Event::STATUS_DRAFT,
                    EZAU_Event::STATUS_OPEN,
                    EZAU_Event::STATUS_CLOSED,
                ),
                true
            )
        ) {

            return 'Invalid event status.';

        }

        $signup_open = trim(
            $data['signup_open'] ?? ''
        );

        $signup_close = trim(
            $data['signup_close'] ?? ''
        );

        if (
            '' !== $signup_open &&
            '' !== $signup_close
        ) {

            $open_datetime =
                DateTime::createFromFormat(
                    'Y-m-d\TH:i',
                    $signup_open,
                    wp_timezone()
                );

            $close_datetime =
                DateTime::createFromFormat(
                    'Y-m-d\TH:i',
                    $signup_close,
                    wp_timezone()
                );

            if (
                ! $open_datetime ||
                ! $close_datetime
            ) {

                return 'Invalid reservation date/time.';

            }

            $open_datetime =
                DateTime::createFromFormat(
                    'Y-m-d\TH:i',
                    $signup_open,
                    wp_timezone()
                );

            $close_datetime =
                DateTime::createFromFormat(
                    'Y-m-d\TH:i',
                    $signup_close,
                    wp_timezone()
                );

            if (
                ! $open_datetime ||
                ! $close_datetime
            ) {

                return 'Invalid reservation date/time.';

            }

            $open_time =
                $open_datetime->getTimestamp();

            $close_time =
                $close_datetime->getTimestamp();

            if (
                false === $open_time ||
                false === $close_time
            ) {

                return 'Invalid reservation date/time.';

            }

            if ( $close_time < $open_time ) {

                return 'Reservations Close cannot be earlier than Reservations Open.';

            }

        }

        return false;

    }

}