<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Slot_Validator {

    /**
     * Validate slot data.
     *
     * @param array $data
     * @return string Empty string if valid; otherwise an error message.
     */
    public static function validate(
        $data
    ) {

        if (
            empty(
                trim(
                    $data['slot_time'] ?? ''
                )
            )
        ) {

            return 'Date and time are required.';

        }

        $slot_time = trim(
            $data['slot_time'] ?? ''
        );

        $datetime = DateTime::createFromFormat(
            '!Y-m-d\TH:i',
            $slot_time,
            wp_timezone()
        );

        $errors = DateTime::getLastErrors();

        if (
            false === $datetime ||
            (
                false !== $errors &&
                (
                    $errors['warning_count'] > 0 ||
                    $errors['error_count'] > 0
                )
            )
        ) {

            return 'Date and time must be valid.';

        }

        $duration = intval(
            $data['duration_minutes'] ?? 0
        );

        if ( $duration < 1 ) {

            return 'Duration must be at least 1 minute.';

        }

        $room_id = intval(
            $data['room_id'] ?? 0
        );

        if ( $room_id < 1 || ! EZAU_Room::get( $room_id ) ) {

            return 'Room not found.';

        }

        $exclude_id = intval(
            $data['slot_id'] ?? 0
        );

        if (
            EZAU_Slot::has_overlap(
                $room_id,
                $datetime->format( 'Y-m-d H:i:s' ),
                $duration,
                $exclude_id
            )
        ) {

            return 'This slot overlaps another slot in this room.';

        }

        return '';

    }

}