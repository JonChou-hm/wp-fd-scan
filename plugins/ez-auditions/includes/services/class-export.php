<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Export {

    /**
     * Download an event schedule as CSV.
     */
    public static function download_event_schedule(
        $event_id
    ) {

        if (
            ! current_user_can(
                'manage_options'
            )
        ) {

            wp_die(
                'You do not have permission to export schedules.'
            );

        }

        $event =
            EZAU_Event::get(
                $event_id
            );

        if ( ! $event ) {

            wp_die(
                'Event not found.'
            );

        }

        $rooms =
            EZAU_Room::get_by_event(
                $event_id
            );

        if ( ! $rooms ) {

            wp_die(
                'No rooms were found for this event.'
            );

        }

        $rows = array();

        foreach (
            $rooms as $room
        ) {

            $room_rows =
                self::get_room_schedule_rows(
                    $room->id,
                    $room->name
                );

            foreach (
                $room_rows as $row
            ) {

                $rows[] = $row;

            }

        }

        usort(

            $rows,

            function (
                $a,
                $b
            ) {

                $time_compare =
                    strcmp(
                        $a['sort_time'],
                        $b['sort_time']
                    );

                if (
                    $time_compare !== 0
                ) {

                    return $time_compare;

                }

                return strcasecmp(
                    $a['room'],
                    $b['room']
                );

            }

        );

        self::output_csv(

            $event->title .
            '-schedule',

            $rows

        );

    }

    /**
     * Download a room schedule as CSV.
     */
    public static function download_room_schedule(
        $room_id
    ) {

        if (
            ! current_user_can(
                'manage_options'
            )
        ) {

            wp_die(
                'You do not have permission to export schedules.'
            );

        }

        $room =
            EZAU_Room::get(
                $room_id
            );

        if ( ! $room ) {

            wp_die(
                'Room not found.'
            );

        }

        $rows =
            self::get_room_schedule_rows(
                $room->id,
                $room->name
            );

        self::output_csv(

            $room->name .
            '-schedule',

            $rows

        );

    }

    /**
     * Get schedule rows for a room.
     */
    private static function get_room_schedule_rows(
        $room_id,
        $room_name
    ) {

        $results =
            EZAU_Slot::get_admin_by_room(
                $room_id
            );

        $rows = array();

        foreach (
            $results as $row
        ) {

            $start_timestamp =
                EZAU_Date_Time::timestamp(
                    $row->slot_time
                );

            if ( false === $start_timestamp ) {

                continue;

            }

            $end_timestamp =
                $start_timestamp +
                (
                    intval(
                        $row->duration_minutes
                    ) *
                    60
                );

            $reservation = null;

            if (
                ! empty(
                    $row->reservation_id
                )
            ) {

                $reservation =
                    EZAU_Reservation::get(
                        $row->reservation_id
                    );

            }

            $reservation_status =
                $reservation
                    ? $reservation->status
                    : '';

            $status =
                self::format_status(
                    $row->status,
                    $reservation_status
                );

            $auditioner = '';
            $email      = '';
            $phone      = '';
            $notes      = '';

            /*
             * Only populate reservation fields when this specific slot
             * actually has an active reservation. This prevents reservation
             * data from appearing on Available or Break rows.
             */
            if ( $reservation ) {

                $auditioner =
                    trim(
                        $reservation->first_name .
                        ' ' .
                        $reservation->last_name
                    );

                $email =
                    $reservation->email ?? '';

                $phone =
                    EZAU_Reservation::format_phone(
                        $reservation->phone ?? ''
                    );

                $notes =
                    $reservation->notes ?? '';

            }

            $rows[] = array(

                'date' =>
                    wp_date(
                        get_option(
                            'date_format'
                        ),
                        $start_timestamp
                    ),

                'start_time' =>
                    wp_date(
                        get_option(
                            'time_format'
                        ),
                        $start_timestamp
                    ),

                'end_time' =>
                    wp_date(
                        get_option(
                            'time_format'
                        ),
                        $end_timestamp
                    ),

                'room' =>
                    $room_name,

                'status' =>
                    $status,

                'auditioner' =>
                    $auditioner,

                'email' =>
                    $email,

                'phone' =>
                    $phone,

                'notes' =>
                    $notes,

                'sort_time' =>
                    $start_timestamp,

            );

        }

        return $rows;

    }

    /**
     * Determine the human-readable status.
     */
    private static function format_status(
        $slot_status,
        $reservation_status = ''
    ) {

        if (
            ! empty(
                $reservation_status
            )
        ) {

            switch (
                $reservation_status
            ) {

                case 'pending':

                    return 'Pending';

                case 'confirmed':

                    return 'Confirmed';

                case 'cancelled':

                    return 'Cancelled';

            }

        }

        switch (
            $slot_status
        ) {

            case 'available':

                return 'Available';

            case 'break':

                return 'Break';

            case 'closed':

                return 'Closed';

            case 'reserved':

                return 'Reserved';

            case 'pending':

                return 'Pending';

            default:

                return ucfirst(
                    $row->slot_status
                );

        }

    }

    /**
     * Output a CSV file to the browser.
     */
    private static function output_csv(
        $filename,
        $rows
    ) {

        if (
            headers_sent()
        ) {

            wp_die(
                'The schedule could not be exported because output has already been sent.'
            );

        }

        $filename =
            sanitize_file_name(
                $filename
            ) .
            '.csv';

        nocache_headers();

        header(
            'Content-Type: text/csv; charset=utf-8'
        );

        header(
            'Content-Disposition: attachment; filename="' .
            $filename .
            '"'
        );

        header(
            'Pragma: no-cache'
        );

        header(
            'Expires: 0'
        );

        $output =
            fopen(
                'php://output',
                'w'
            );

        /*
         * UTF-8 BOM for better compatibility
         * with Microsoft Excel.
         */
        fprintf(
            $output,
            "\xEF\xBB\xBF"
        );

        fputcsv(

            $output,

            array(

                'Date',
                'Start Time',
                'End Time',
                'Room',
                'Status',
                'Auditioner',
                'Email',
                'Phone',
                'Notes',

            )

        );

        foreach (
            $rows as $row
        ) {

            fputcsv(

                $output,

                array(

                    $row['date'],
                    $row['start_time'],
                    $row['end_time'],
                    $row['room'],
                    $row['status'],
                    $row['auditioner'],
                    $row['email'],
                    $row['phone'],
                    $row['notes'],

                )

            );

        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the php://output stream used for the CSV HTTP response.
        fclose(
            $output
        );

        exit;

    }

}
