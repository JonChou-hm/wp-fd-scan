<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Slot {
    
    const STATUS_AVAILABLE = 'available';
    const STATUS_PENDING   = 'pending';
    const STATUS_RESERVED  = 'reserved';
    const STATUS_BREAK     = 'break';
    const STATUS_CLOSED    = 'closed';

    /**
     * Statuses that administrators may assign directly.
     *
     * Pending and reserved are controlled by the reservation lifecycle and
     * must never be assigned through ordinary slot creation/edit operations.
     *
     * @return array
     */
    private static function get_administrative_statuses() {

        return array(
            self::STATUS_AVAILABLE,
            self::STATUS_CLOSED,
            self::STATUS_BREAK,
        );

    }

    /**
     * Determine whether a status is a valid slot status.
     *
     * @param string $status Slot status.
     * @return bool
     */
    private static function is_valid_status( $status ) {

        return in_array(
            $status,
            array(
                self::STATUS_AVAILABLE,
                self::STATUS_PENDING,
                self::STATUS_RESERVED,
                self::STATUS_BREAK,
                self::STATUS_CLOSED,
            ),
            true
        );

    }

    /**
     * Normalize a slot datetime to the database format.
     *
     * @param string $value Datetime value.
     * @return string|false
     */
    private static function normalize_slot_datetime( $value ) {

        $value = trim( (string) $value );

        if ( '' === $value ) {

            return false;

        }

        $timezone = wp_timezone();

        $formats = array(
            'Y-m-d\TH:i',
            'Y-m-d H:i:s',
            'Y-m-d H:i',
        );

        foreach ( $formats as $format ) {

            $datetime = DateTime::createFromFormat(
                $format,
                $value,
                $timezone
            );

            $errors = DateTime::getLastErrors();

            if (
                false !== $datetime &&
                (
                    false === $errors ||
                    (
                        0 === $errors['warning_count'] &&
                        0 === $errors['error_count']
                    )
                )
            ) {

                return $datetime->format( 'Y-m-d H:i:s' );

            }

        }

        return false;

    }

    /**
     * Determine whether a slot would overlap another slot in the same room.
     *
     * All slot records reserve their time range, including break and closed
     * slots. Adjacent slots are allowed; overlapping ranges are not.
     *
     * @param int    $room_id         Room ID.
     * @param string $slot_time       Candidate start datetime.
     * @param int    $duration        Candidate duration in minutes.
     * @param int    $exclude_id      Slot ID to ignore during an update.
     * @return bool
     */
    public static function has_overlap(
        $room_id,
        $slot_time,
        $duration,
        $exclude_id = 0
    ) {

        global $wpdb;

        $slot_time = self::normalize_slot_datetime(
            $slot_time
        );

        if ( false === $slot_time ) {

            return false;

        }

        $table = $wpdb->prefix . 'ezau_slots';

        $start = new DateTime(
            $slot_time,
            wp_timezone()
        );

        $end = clone $start;

        $end->modify( '+' . intval( $duration ) . ' minutes' );

        $conflict_id = $wpdb->get_var(
        
            $wpdb->prepare(
                "
                SELECT id
                FROM %i
                WHERE room_id = %d
                AND id != %d
                AND slot_time < %s
                AND DATE_ADD(
                    slot_time,
                    INTERVAL duration_minutes MINUTE
                ) > %s
                LIMIT 1
                ",
                $table,
                intval( $room_id ),
                intval( $exclude_id ),
                $end->format( 'Y-m-d H:i:s' ),
                $start->format( 'Y-m-d H:i:s' )
            )
        );

        return null !== $conflict_id;

    }


    /**
     * Create a slot.
     */
    public static function create(
        $data,
        $log_activity = true
    ) {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_slots';

        $room_id = intval(
            $data['room_id'] ?? 0
        );

        $room = EZAU_Room::get( $room_id );

        if ( ! $room ) {

            return false;

        }

        $slot_time = $data['slot_time'] ?? '';

        $duration_minutes = isset(
            $data['duration_minutes']
        )
            ? intval(
                $data['duration_minutes']
            )
            : 10;

        $status = isset(
            $data['status']
        )
            ? sanitize_key(
                $data['status']
            )
            : self::STATUS_AVAILABLE;

        if (
            $duration_minutes < 1 ||
            ! in_array(
                $status,
                self::get_administrative_statuses(),
                true
            )
        ) {

            return false;

        }

        $slot_time = self::normalize_slot_datetime(
            $slot_time
        );

        if ( false === $slot_time ) {

            return false;

        }

        if (
            self::has_overlap(
                $room_id,
                $slot_time,
                $duration_minutes
            )
        ) {

            return false;

        }

        $result = $wpdb->insert(

            $table,

            array(

                'room_id' => $room_id,

                'slot_time' => $slot_time,

                'duration_minutes' => $duration_minutes,
                'status' => $status,

            ),

            array(

                '%d',

                '%s',

                '%d',

                '%s',

            )

        );

        if ( false === $result ) {

            return false;

        }

        $slot_id =
            $wpdb->insert_id;

        if ( $log_activity ) {

            if ( $room ) {

                EZAU_Activity::log(

                    EZAU_Activity::TYPE_SLOT_CREATED,

                    'Created slot.',

                    $room->event_id

                );

            }

        }

        return $slot_id;

    }

    /**
     * Get slots for a room.
     */
    public static function get_by_room( $room_id ) {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_slots';

        return $wpdb->get_results(
        
            $wpdb->prepare(
                "
                SELECT *
                FROM %i
                WHERE room_id = %d
                ORDER BY slot_time
                ",
                $table,
                $room_id
            )
        );

    }
    
    /**
     * Get a summary of audition schedules for a room.
     *
     * Returns one record per audition day containing the
     * first audition time, last audition end time, and
     * the number of audition slots.
     *
     * Break slots are ignored.
     *
     * @param int $room_id
     *
     * @return array
     */
    public static function get_schedule_summary_by_room(
        $room_id
    ) {

        $slots =
            self::get_by_room(
                $room_id
            );

        if (
            empty(
                $slots
            )
        ) {

            return array();

        }

        $summary = array();

        foreach (
            $slots as
            $slot
        ) {

            // Ignore break and closed slots.
            if (
                $slot->status ===
                    self::STATUS_BREAK ||
                $slot->status ===
                    self::STATUS_CLOSED
            ) {

                continue;

            }

            $date_key =
                substr(
                    $slot->slot_time,
                    0,
                    10
                );

            $slot_start = EZAU_Date_Time::parse( $slot->slot_time );

            if ( false === $slot_start ) {

                continue;

            }

            $slot_end =
                $slot_start
                    ->modify(
                        '+' .
                        intval( $slot->duration_minutes ) .
                        ' minutes'
                    )
                    ->format( 'Y-m-d H:i:s' );

            if (
                ! isset(
                    $summary[ $date_key ]
                )
            ) {

                $summary[ $date_key ] =
                    array(

                        'date' =>
                            $date_key,

                        'start_time' =>
                            $slot->slot_time,

                        'end_time' =>
                            $slot_end,

                        'slot_count' =>
                            0,

                    );

            }

            $summary[ $date_key ]['slot_count']++;

            if (
                $slot->slot_time <
                $summary[ $date_key ]['start_time']
            ) {

                $summary[ $date_key ]['start_time'] =
                    $slot->slot_time;

            }

            if (
                $slot_end >
                $summary[ $date_key ]['end_time']
            ) {

                $summary[ $date_key ]['end_time'] =
                    $slot_end;

            }

        }

        ksort(
            $summary
        );

        return array_values(
            $summary
        );

    }

    /**
     * Get the number of available audition slots
     * for a room.
     *
     * @param int $room_id
     *
     * @return int
     */
    public static function get_available_count_by_room(
        $room_id
    ) {

        global $wpdb;

        return intval(
            $wpdb->get_var(
                $wpdb->prepare(
                    "
                    SELECT COUNT(*)
                    FROM {$wpdb->prefix}ezau_slots
                    WHERE room_id = %d
                    AND status = %s
                    ",
                    $room_id,
                    self::STATUS_AVAILABLE
                )
            )
        );

    }

    /**
     * Get slots with reservation information for the admin UI.
     */
    public static function get_admin_by_room(
        $room_id
    ) {

        global $wpdb;

        $slots_table =
            $wpdb->prefix .
            'ezau_slots';

        $reservations_table =
            $wpdb->prefix .
            'ezau_reservations';

        return $wpdb->get_results(

            $wpdb->prepare(

                "
                SELECT
                    s.*,
                    r.id AS reservation_id,
                    CONCAT(
                        COALESCE( r.first_name, '' ),
                        CASE
                            WHEN r.last_name IS NOT NULL
                            AND r.last_name <> ''
                            THEN CONCAT( ' ', r.last_name )
                            ELSE ''
                        END
                    ) AS reserved_by,
                    r.email,
                    r.phone
                FROM %i AS s
                LEFT JOIN %i AS r
                    ON r.slot_id = s.id
                    AND r.status IN (%s, %s)
                WHERE s.room_id = %d
                ORDER BY s.slot_time
                ",
                $slots_table,
                $reservations_table,
                EZAU_Reservation::STATUS_PENDING,
                EZAU_Reservation::STATUS_CONFIRMED,
                $room_id

            )

        );

    }
    
    /**
     * Get a single slot.
     */
    public static function get( $id ) {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_slots';

        return $wpdb->get_row(
        
            $wpdb->prepare(
                "SELECT * FROM %i WHERE id = %d",
                $table,
                $id
            )
        );

    }
    
     /**
     * Set a slot's status.
     *
     * @param int    $id     Slot ID.
     * @param string $status New status.
     *
     * @return bool
     */
    public static function set_status(
        $id,
        $status
    ) {

        $status = sanitize_key( $status );

        if (
            ! in_array(
                $status,
                self::get_administrative_statuses(),
                true
            )
        ) {

            return false;

        }

        $slot = self::get( $id );

        if ( ! $slot ) {

            return false;

        }

        /*
         * Pending and reserved are reservation-controlled states. They may
         * only be changed by EZAU_Reservation's lifecycle operations.
         */
        if (
            in_array(
                $slot->status,
                array(
                    self::STATUS_PENDING,
                    self::STATUS_RESERVED,
                ),
                true
            )
        ) {

            return false;

        }

        global $wpdb;

        $table =
            $wpdb->prefix .
            'ezau_slots';

        $result =
            $wpdb->update(
                $table,
                array(
                    'status' => $status,
                ),
                array(
                    'id' => intval( $id ),
                ),
                array(
                    '%s',
                ),
                array(
                    '%d',
                )
            );

        return false !== $result;

    }

    /**
     * Atomically claim an available slot.
     *
     * Changes the slot from available to the requested status
     * only if it is still available.
     *
     * @param int    $id     Slot ID.
     * @param string $status New slot status.
     *
     * @return bool
     */
    public static function claim(
        $id,
        $status
    ) {

        global $wpdb;

        $table =
            $wpdb->prefix .
            'ezau_slots';

        $result =

            $wpdb->query(

                $wpdb->prepare(

                    "
                    UPDATE %i
                    SET status = %s
                    WHERE id = %d
                    AND status = %s
                    ",
                    $table,
                    $status,
                    $id,
                    self::STATUS_AVAILABLE

                )

            );

        return (
            false !== $result &&
            1 === $wpdb->rows_affected
        );

    }

    /**
     * Update a slot.
     */
    public static function update( $id, $data ) {

        $slot = self::get( $id );

        if ( ! $slot ) {

            return false;

        }

        /*
         * A slot with an active reservation is controlled by the reservation
         * lifecycle. Its date, duration, and status must not be changed by
         * the ordinary slot editor.
         */
        if (
            EZAU_Reservation::get_by_slot( $id )
        ) {

            return false;

        }

        $slot_time = $data['slot_time'] ?? '';
        $duration = intval(
            $data['duration_minutes'] ?? 0
        );
        $status = sanitize_key(
            $data['status'] ?? $slot->status
        );

        if (
            '' === trim( $slot_time ) ||
            $duration < 1 ||
            ! in_array(
                $status,
                self::get_administrative_statuses(),
                true
            )
        ) {

            return false;

        }

        $slot_time = self::normalize_slot_datetime(
            $slot_time
        );

        if ( false === $slot_time ) {

            return false;

        }

        if (
            self::has_overlap(
                $slot->room_id,
                $slot_time,
                $duration,
                $id
            )
        ) {

            return false;

        }

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_slots';

        $result = $wpdb->update(
            $table,
            array(
                'slot_time' => $slot_time,
                'duration_minutes' => $duration,
                'status' => $status,
            ),
            array(
                'id' => intval( $id ),
            ),
            array(
                '%s',
                '%d',
                '%s',
            ),
            array(
                '%d',
            )
        );

        return false !== $result;

    }

    /**
     * Delete a slot.
     */
    public static function delete(
        $id,
        $log_activity = true
    ) {

        $slot =
            self::get(
                $id
            );

        if ( ! $slot ) {

            return false;

        }

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        /*
         * Pending and confirmed reservations are current commitments and
         * prevent the slot from being deleted. Cancelled and expired
         * reservations are historical records and do not block deletion.
         */
        if ( EZAU_Reservation::has_active_by_slot( $id ) ) {

            return false;

        }

        global $wpdb;

        $table =
            $wpdb->prefix . 'ezau_slots';

        $result =
            $wpdb->delete(

                $table,

                array(

                    'id' => $id,

                ),

                array(

                    '%d',

                )

            );

        if ( false === $result ) {

            return false;

        }

        if (
            $log_activity &&
            $room
        ) {

            EZAU_Activity::log(

                EZAU_Activity::TYPE_SLOT_DELETED,

                'Deleted slot.',

                $room->event_id

            );

        }

        return true;

    }
    
    /**
     * Generate slots for a room.
     */
    public static function generate( $data ) {

        global $wpdb;

        $room_id = intval( $data['room_id'] ?? 0 );
        $date = sanitize_text_field( $data['slot_date'] ?? '' );
        $start_time = sanitize_text_field( $data['start_time'] ?? '' );
        $end_time = sanitize_text_field( $data['end_time'] ?? '' );
        $duration = intval( $data['duration'] ?? 0 );
        $break_every = intval( $data['break_every'] ?? 0 );
        $break_length = intval( $data['break_length'] ?? 0 );

        $room = EZAU_Room::get( $room_id );

        if ( ! $room ) {

            return new WP_Error(
                'room_not_found',
                'Room not found.'
            );

        }

        if ( $duration < 1 ) {

            return new WP_Error(
                'invalid_duration',
                'Slot length must be at least 1 minute.'
            );

        }

        if ( $break_every < 0 || $break_length < 0 ) {

            return new WP_Error(
                'invalid_break_settings',
                'Break settings cannot be negative.'
            );

        }

        $start = DateTime::createFromFormat(
            '!Y-m-d H:i',
            $date . ' ' . $start_time,
            wp_timezone()
        );

        $start_errors = DateTime::getLastErrors();

        $end = DateTime::createFromFormat(
            '!Y-m-d H:i',
            $date . ' ' . $end_time,
            wp_timezone()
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

            return new WP_Error(
                'invalid_datetime',
                'The selected date and time are invalid.'
            );

        }

        if ( $end <= $start ) {

            return new WP_Error(
                'invalid_range',
                'End time must be later than the start time.'
            );

        }

        /*
         * Build the complete set of requested slots first. This lets us
         * detect conflicts before changing the database and prevents a
         * generation request from partially succeeding.
         */
        $candidates = array();
        $current = clone $start;
        $audition_count = 0;

        while ( true ) {

            $slot_start = clone $current;
            $slot_end = clone $current;

            $slot_end->modify( '+' . $duration . ' minutes' );

            /*
             * The generation end time is a hard boundary. A slot must fit
             * completely within the requested range; do not create a slot
             * whose end extends beyond the requested end time.
             */
            if ( $slot_end > $end ) {

                break;

            }

            $candidates[] = array(
                'slot_time' => $slot_start->format( 'Y-m-d H:i:s' ),
                'duration' => $duration,
                'status' => self::STATUS_AVAILABLE,
            );

            $audition_count++;

            $current = $slot_end;

            if (
                $break_every > 0 &&
                $break_length > 0 &&
                0 === $audition_count % $break_every &&
                $current < $end
            ) {

                $break_end = clone $current;
                $break_end->modify( '+' . $break_length . ' minutes' );

                /*
                 * A break is part of the generated schedule and therefore
                 * must also fit completely within the requested end time.
                 */
                if ( $break_end > $end ) {

                    break;

                }

                $break_start = clone $current;

                $candidates[] = array(
                    'slot_time' => $break_start->format( 'Y-m-d H:i:s' ),
                    'duration' => $break_length,
                    'status' => self::STATUS_BREAK,
                );

                $current = $break_end;

            }

        }

        /*
         * Existing slots are intentionally preserved. If a requested
         * audition slot already exists with the same start time and
         * duration, skip it rather than treating it as an overlap. This
         * allows administrators to safely generate a larger time range
         * over a schedule that has already been partially generated.
         *
         * An existing slot with the same time range but a different status
         * (for example a break or closed slot) is still a conflict because
         * generation must never silently replace or reinterpret it.
         */
        $existing_slots = self::get_by_room( $room_id );
        $filtered_candidates = array();

        foreach ( $candidates as $candidate ) {

            $matching_existing = null;

            foreach ( $existing_slots as $existing_slot ) {

                if (
                    $existing_slot->slot_time === $candidate['slot_time'] &&
                    intval( $existing_slot->duration_minutes ) === intval( $candidate['duration'] )
                ) {

                    $matching_existing = $existing_slot;
                    break;

                }

            }

            if ( null !== $matching_existing ) {

                if (
                    self::STATUS_AVAILABLE === $candidate['status'] &&
                    self::STATUS_AVAILABLE === $matching_existing->status
                ) {

                    continue;

                }

                return new WP_Error(
                    'slot_overlap',
                    'One or more requested slots overlap an existing slot in this room.'
                );

            }

            $filtered_candidates[] = $candidate;

        }

        $candidates = $filtered_candidates;
        $candidate_count = count( $candidates );

        for ( $i = 0; $i < $candidate_count; $i++ ) {

            $candidate = $candidates[ $i ];

            if (
                self::has_overlap(
                    $room_id,
                    $candidate['slot_time'],
                    $candidate['duration']
                )
            ) {

                return new WP_Error(
                    'slot_overlap',
                    'One or more requested slots overlap an existing slot in this room.'
                );

            }

            for ( $j = 0; $j < $i; $j++ ) {

                $previous = $candidates[ $j ];

                $candidate_start = new DateTime(
                    $candidate['slot_time'],
                    wp_timezone()
                );
                $candidate_end = clone $candidate_start;
                $candidate_end->modify( '+' . $candidate['duration'] . ' minutes' );

                $previous_start = new DateTime(
                    $previous['slot_time'],
                    wp_timezone()
                );
                $previous_end = clone $previous_start;
                $previous_end->modify( '+' . $previous['duration'] . ' minutes' );

                if (
                    $previous_start < $candidate_end &&
                    $previous_end > $candidate_start
                ) {

                    return new WP_Error(
                        'generated_slot_overlap',
                        'The requested slot generation settings would create overlapping slots.'
                    );

                }

            }

        }

        $wpdb->query( 'START TRANSACTION' );

        $created_count = 0;

        foreach ( $candidates as $candidate ) {

            $slot_id = self::create(
                array(
                    'room_id' => $room_id,
                    'slot_time' => $candidate['slot_time'],
                    'duration_minutes' => $candidate['duration'],
                    'status' => $candidate['status'],
                ),
                false
            );

            if ( ! $slot_id ) {

                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'slot_generation_failed',
                    'Unable to create the requested slots. No slots were added.'
                );

            }

            if ( self::STATUS_AVAILABLE === $candidate['status'] ) {

                $created_count++;

            }

        }

        $wpdb->query( 'COMMIT' );

        EZAU_Activity::log(
            EZAU_Activity::TYPE_SLOT_GENERATED,
            sprintf(
                'Generated %d audition slots for room "%s".',
                $created_count,
                $room->name
            ),
            $room->event_id
        );

        return $created_count;

    }

    
    
    /**
     * Get the total number of slots for a room.
     *
     * @param int $room_id
     *
     * @return int
     */
    public static function get_count_by_room(
        $room_id
    ) {

        global $wpdb;

        return intval(
            $wpdb->get_var(
                $wpdb->prepare(
                    "
                    SELECT COUNT(*)
                    FROM {$wpdb->prefix}ezau_slots
                    WHERE room_id = %d
                    ",
                    $room_id
                )
            )
        );

    }
    
    /**
     * Delete all slots for a room.
     */
    public static function delete_by_room(
        $room_id,
        $log_activity = true
    ){

        $room =
            EZAU_Room::get(
                $room_id
            );

        if ( ! $room ) {

            return false;

        }

        if ( EZAU_Reservation::has_active_by_room( $room_id ) ) {

            return false;

        }

        $slots =
            self::get_by_room(
                $room_id
            );

        $slot_count =
            count(
                $slots
            );

        foreach ( $slots as $slot ) {

            if ( ! self::delete(

                $slot->id,

                false

            ) ) {

                return false;

            }

        }

        if (

            $log_activity &&
            $slot_count > 0

        ) {

            EZAU_Activity::log(

                EZAU_Activity::TYPE_SLOT_DELETED,

                sprintf(

                    'Deleted %d audition slots from room "%s".',

                    $slot_count,

                    $room->name

                ),

                $room->event_id

            );

        }

        return true;

    }

}
