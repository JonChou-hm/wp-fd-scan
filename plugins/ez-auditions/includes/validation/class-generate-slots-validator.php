<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Generate_Slots_Validator {

    /**
     * Validate slot generation request.
     *
     * @param array $data Submitted form data.
     * @return string Empty string if valid; otherwise an error message.
     */
    public static function validate(
        $data
    ) {

        if ( empty( $data['slot_date'] ) ) {

            return 'Date is required.';

        }

        if ( empty( $data['start_time'] ) ) {

            return 'Start time is required.';

        }

        if ( empty( $data['end_time'] ) ) {

            return 'End time is required.';

        }

        $timezone = wp_timezone();

        $start = DateTime::createFromFormat(
            '!Y-m-d H:i',
            $data['slot_date'] . ' ' . $data['start_time'],
            $timezone
        );

        $start_errors = DateTime::getLastErrors();

        $end = DateTime::createFromFormat(
            '!Y-m-d H:i',
            $data['slot_date'] . ' ' . $data['end_time'],
            $timezone
        );

        $end_errors = DateTime::getLastErrors();

        if (
            false === $start ||
            false === $end ||
            (
                false !== $start_errors &&
                (
                    $start_errors['warning_count'] > 0 ||
                    $start_errors['error_count'] > 0
                )
            ) ||
            (
                false !== $end_errors &&
                (
                    $end_errors['warning_count'] > 0 ||
                    $end_errors['error_count'] > 0
                )
            )
        ) {

            return 'The selected date and time are invalid.';

        }

        if ( $end <= $start ) {

            return 'End time must be later than the start time.';

        }

        $duration = intval(
            $data['duration'] ?? 0
        );

        if ( $duration < 1 ) {

            return 'Slot length must be at least 1 minute.';

        }

        $break_every = intval(
            $data['break_every'] ?? 0
        );

        if ( $break_every < 0 ) {

            return 'Break Every cannot be negative.';

        }

        $break_length = intval(
            $data['break_length'] ?? 0
        );

        if ( $break_length < 0 ) {

            return 'Break Length cannot be negative.';

        }

        $minutes_available = floor(
            ( $end->getTimestamp() - $start->getTimestamp() ) / 60
        );

        if ( $minutes_available < $duration ) {

            return 'The selected time range is too short to generate any slots.';

        }

        return '';

    }

}