<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Reservation {
    
    /**
     * Number of minutes a reservation may remain pending
     * before it expires.
     */
    private const VERIFICATION_HOLD_MINUTES = 15;
    
    /**
     * Reservation status values.
     */
    const STATUS_PENDING =
        'pending';

    const STATUS_CONFIRMED =
        'confirmed';

    const STATUS_CANCELLED =
        'cancelled';

    const STATUS_EXPIRED =
        'expired';
    

    /**
     * Create a reservation.
     *
     * The slot is atomically claimed before the reservation
     * is created. If either operation fails, the transaction
     * is rolled back.
     *
     * @param array $data Reservation data.
     *
     * @return int|false Reservation ID or false on failure.
     */
    public static function create(
        $data
    ) {

        global $wpdb;

        $table =
            $wpdb->prefix .
            'ezau_reservations';

        $slot_id =
            intval(
                $data['slot_id'] ?? 0
            );

        $first_name =
            sanitize_text_field(
                $data['first_name'] ?? ''
            );

        $last_name =
            sanitize_text_field(
                $data['last_name'] ?? ''
            );

        $email =
            sanitize_email(
                $data['email'] ?? ''
            );

        $phone =
            preg_replace(
                '/\D/',
                '',
                $data['phone'] ?? ''
            );

        $notes =
            sanitize_textarea_field(
                $data['notes'] ?? ''
            );

        $status =
            isset(
                $data['status']
            )
                ? sanitize_text_field(
                    $data['status']
                )
                : self::STATUS_CONFIRMED;

        /*
         * A reservation may only be created as pending or confirmed.
         * Cancelled and expired are historical end states and must never
         * be supplied as an initial reservation status.
         */
        if (
            ! in_array(
                $status,
                array(
                    self::STATUS_PENDING,
                    self::STATUS_CONFIRMED,
                ),
                true
            )
        ) {

            return false;

        }

        $slot_status =
            self::STATUS_PENDING === $status
                ? EZAU_Slot::STATUS_PENDING
                : EZAU_Slot::STATUS_RESERVED;

        $slot =
            EZAU_Slot::get(
                $slot_id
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

        $active_reservation =
            self::get_by_slot(
                $slot_id
            );

        if ( $active_reservation ) {

            return false;

        }

        $created =
            current_time( 'mysql' );

        $wpdb->query(
            'START TRANSACTION'
        );

        if (
            ! EZAU_Slot::claim(
                $slot_id,
                $slot_status
            )
        ) {

            $wpdb->query(
                'ROLLBACK'
            );

            return false;

        }

        $result =
            $wpdb->insert(

                $table,

                array(

                    'event_id' =>
                        intval( $event->id ),

                    'event_title' =>
                        sanitize_text_field( $event->title ),

                    'event_location' =>
                        sanitize_text_field( $event->location ),

                    'room_id' =>
                        intval( $room->id ),

                    'room_name' =>
                        sanitize_text_field( $room->name ),

                    'slot_id' =>
                        $slot_id,

                    'slot_time' =>
                        $slot->slot_time,

                    'duration_minutes' =>
                        intval( $slot->duration_minutes ),

                    'first_name' =>
                        $first_name,

                    'last_name' =>
                        $last_name,

                    'email' =>
                        $email,

                    'phone' =>
                        $phone,

                    'notes' =>
                        $notes,

                    'status' =>
                        $status,

                    'created' =>
                        $created,

                    'confirmed_at' =>
                        self::STATUS_CONFIRMED === $status
                            ? $created
                            : null,

                    'cancelled_at' =>
                        null,

                    'expired_at' =>
                        null,

                    'reservation_token' =>
                        self::generate_reservation_token(),

                ),

                array(

                    '%d',

                    '%s',

                    '%s',

                    '%d',

                    '%s',

                    '%d',

                    '%s',

                    '%d',

                    '%s',

                    '%s',

                    '%s',

                    '%s',

                    '%s',

                    '%s',

                    '%s',

                    '%s',

                    '%s',

                    '%s',

                    '%s',

                    '%s',

                )

            );

        if (
            false === $result
        ) {

            $wpdb->query(
                'ROLLBACK'
            );

            return false;

        }

        $reservation_id =
            $wpdb->insert_id;

        $wpdb->query(
            'COMMIT'
        );

        if ( $room ) {

            if (
                self::STATUS_PENDING ===
                $status
            ) {

                $activity_type =
                    EZAU_Activity::TYPE_RESERVATION_PENDING;

                $message =
                    sprintf(

                        'Pending reservation created for %s %s.',

                        $first_name,

                        $last_name

                    );

            } else {

                $activity_type =
                    EZAU_Activity::TYPE_RESERVATION_CONFIRMED;

                $message =
                    sprintf(

                        'Reservation confirmed for %s %s.',

                        $first_name,

                        $last_name

                    );

            }

            EZAU_Activity::log(

                $activity_type,

                $message,

                $room->event_id

            );

        }

        return $reservation_id;

    }
    
    
    /**
     * Get a reservation.
     */
    public static function get( $id ) {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_reservations';
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE id = %d",
                $table,
                $id
            )
        );

    }

    /**
     * Get the active reservation for a slot.
     */
    public static function get_by_slot( $slot_id ) {

        global $wpdb;

        $table =
            $wpdb->prefix .
            'ezau_reservations';
        return $wpdb->get_row(
            $wpdb->prepare(
                "
                SELECT *
                FROM %i
                WHERE slot_id = %d
                AND status IN (%s, %s)
                LIMIT 1
                ",
                $table,
                $slot_id,
                self::STATUS_PENDING,
                self::STATUS_CONFIRMED
            )
        );

    }

    /**
     * Update reservation.
     */
    public static function update( $id, $data ) {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_reservations';

        $phone = preg_replace(
            '/\D/',
            '',
            $data['phone']
        );

        $result = $wpdb->update(
            $table,
            array(
                'first_name' => sanitize_text_field(
                    $data['first_name']
                ),
                'last_name'  => sanitize_text_field(
                    $data['last_name']
                ),
                'email'      => sanitize_email(
                    $data['email']
                ),
                'phone'      => $phone,
                'notes'      => sanitize_textarea_field(
                    $data['notes']
                ),
            ),
            array(
                'id' => $id,
            ),
            array(
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
            ),
            array(
                '%d',
            )
        );

        return false !== $result;

    }

    /**
     * Cancel a reservation.
     *
     * @param object $reservation Reservation object.
     *
     * @return bool
     */
    public static function cancel(
        $reservation
    ) {

        if ( ! $reservation ) {

            return false;

        }

        if (
            ! in_array(
                $reservation->status,
                array(
                    self::STATUS_PENDING,
                    self::STATUS_CONFIRMED,
                ),
                true
            )
        ) {

            return false;

        }

        global $wpdb;

        $reservations_table =
            $wpdb->prefix .
            'ezau_reservations';

        $slots_table =
            $wpdb->prefix .
            'ezau_slots';

        $expected_slot_status =
            self::STATUS_PENDING ===
            $reservation->status
                ? EZAU_Slot::STATUS_PENDING
                : EZAU_Slot::STATUS_RESERVED;

        $wpdb->query(
            'START TRANSACTION'
        );

        /*
         * Release the slot first so reservation lifecycle operations use
         * the same lock ordering and cannot accidentally overwrite a slot
         * that has changed state concurrently.
         */
        $slot_result =
            $wpdb->query(
                $wpdb->prepare(
                "
                    UPDATE %i
                    SET status = %s
                    WHERE id = %d
                    AND status = %s
                    ",
                $slots_table,
                    EZAU_Slot::STATUS_AVAILABLE,
                    $reservation->slot_id,
                    $expected_slot_status
            )
            );

        /*
         * Capture rows_affected immediately. Subsequent database calls (such
         * as EZAU_Slot::get()) may overwrite $wpdb->rows_affected.
         */
        $slot_rows_affected =
            $wpdb->rows_affected;

        /*
         * A historical reservation may eventually outlive its slot. In that
         * case there is no slot state to release, so cancellation can still
         * proceed. If the slot exists but is no longer in the expected state,
         * do not guess at what happened; leave the reservation unchanged.
         */
        $slot_exists =
            null !== EZAU_Slot::get(
                $reservation->slot_id
            );

        if (
            $slot_exists &&
            (
                false === $slot_result ||
                1 !== $slot_rows_affected
            )
        ) {

            $wpdb->query(
                'ROLLBACK'
            );

            return false;

        }

        $result =
            $wpdb->query(
                $wpdb->prepare(
                "
                    UPDATE %i
                    SET status = %s,
                        cancelled_at = %s
                    WHERE id = %d
                    AND status = %s
                    ",
                $reservations_table,
                    self::STATUS_CANCELLED,
                    current_time( 'mysql' ),
                    $reservation->id,
                    $reservation->status
            )
            );

        if (
            false === $result ||
            1 !== $wpdb->rows_affected
        ) {

            $wpdb->query(
                'ROLLBACK'
            );

            return false;

        }

        $wpdb->query(
            'COMMIT'
        );

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        if ( $slot ) {

            $room =
                EZAU_Room::get(
                    $slot->room_id
                );

            if ( $room ) {

                EZAU_Activity::log(

                    EZAU_Activity::TYPE_RESERVATION_CANCELLED,

                    sprintf(

                        'Reservation cancelled for %s %s.',

                        $reservation->first_name,

                        $reservation->last_name

                    ),

                    $room->event_id

                );

            }

        }

        return true;

    }    
    
    /**
     * Manually confirm a pending reservation from the administration area.
     *
     * This bypasses email verification and is intended for cases where the
     * auditioner cannot complete verification, such as when the verification
     * email could not be delivered.
     *
     * @param int $id Reservation ID.
     *
     * @return bool True when the reservation was confirmed.
     */
    public static function manually_confirm( $id ) {

        global $wpdb;

        $reservation = self::get( $id );

        if ( ! $reservation ) {

            return false;

        }

        if ( self::STATUS_PENDING !== $reservation->status ) {

            return false;

        }

        $reservations_table =
            $wpdb->prefix .
            'ezau_reservations';

        $slots_table =
            $wpdb->prefix .
            'ezau_slots';

        $wpdb->query( 'START TRANSACTION' );

        $slot_result =
            $wpdb->query(
                $wpdb->prepare(
                "
                    UPDATE %i
                    SET status = %s
                    WHERE id = %d
                    AND status = %s
                    ",
                $slots_table,
                    EZAU_Slot::STATUS_RESERVED,
                    $reservation->slot_id,
                    EZAU_Slot::STATUS_PENDING
            )
            );

        if (
            false === $slot_result ||
            1 !== $wpdb->rows_affected
        ) {

            $wpdb->query( 'ROLLBACK' );

            return false;

        }

        $result =
            $wpdb->query(
                $wpdb->prepare(
                "
                    UPDATE %i
                    SET status = %s,
                        confirmed_at = %s
                    WHERE id = %d
                    AND status = %s
                    ",
                $reservations_table,
                    self::STATUS_CONFIRMED,
                    current_time( 'mysql' ),
                    $reservation->id,
                    self::STATUS_PENDING
            )
            );

        if (
            false === $result ||
            1 !== $wpdb->rows_affected
        ) {

            $wpdb->query( 'ROLLBACK' );

            return false;

        }

        $wpdb->query( 'COMMIT' );

        $slot = EZAU_Slot::get( $reservation->slot_id );

        if ( $slot ) {

            $room = EZAU_Room::get( $slot->room_id );

            if ( $room ) {

                EZAU_Activity::log(

                    EZAU_Activity::TYPE_RESERVATION_MANUALLY_CONFIRMED,

                    sprintf(

                        'Reservation manually confirmed for %s %s.',

                        $reservation->first_name,

                        $reservation->last_name

                    ),

                    $room->event_id

                );

            }

        }

        return true;

    }

    /**
     * Verify a reservation.
     *
     * @param string $token Reservation token.
     *
     * @return array
     */
    public static function verify(
        $token
    ) {

        $reservation =
            self::get_by_token(
                $token
            );

        if ( ! $reservation ) {

            return array(

                'success' =>
                    false,

                'status' =>
                    'invalid',

                'reservation' =>
                    null,

            );

        }

        if (
            self::STATUS_CONFIRMED ===
            $reservation->status
        ) {

            return array(

                'success' =>
                    false,

                'status' =>
                    self::STATUS_CONFIRMED,

                'reservation' =>
                    $reservation,

            );

        }

        if (
            self::STATUS_CANCELLED ===
            $reservation->status
        ) {

            return array(

                'success' =>
                    false,

                'status' =>
                    self::STATUS_CANCELLED,

                'reservation' =>
                    $reservation,

            );

        }

        if (
            self::STATUS_EXPIRED ===
            $reservation->status
        ) {

            return array(

                'success' =>
                    false,

                'status' =>
                    self::STATUS_EXPIRED,

                'reservation' =>
                    $reservation,

            );

        }

        if (
            self::STATUS_PENDING !==
            $reservation->status
        ) {

            return array(

                'success' =>
                    false,

                'status' =>
                    'invalid',

                'reservation' =>
                    $reservation,

            );

        }

        global $wpdb;

        $reservations_table =
            $wpdb->prefix .
            'ezau_reservations';

        $slots_table =
            $wpdb->prefix .
            'ezau_slots';

        $wpdb->query(
            'START TRANSACTION'
        );

        /*
         * Claim the pending slot first. This is both the state check and
         * the concurrency guard: only a slot that is still pending can be
         * promoted to reserved by verification.
         */
        $slot_result =
            $wpdb->query(
                $wpdb->prepare(
                "
                    UPDATE %i
                    SET status = %s
                    WHERE id = %d
                    AND status = %s
                    ",
                $slots_table,
                    EZAU_Slot::STATUS_RESERVED,
                    $reservation->slot_id,
                    EZAU_Slot::STATUS_PENDING
            )
            );

        if (
            false === $slot_result ||
            1 !== $wpdb->rows_affected
        ) {

            $wpdb->query(
                'ROLLBACK'
            );

            return array(

                'success' =>
                    false,

                'status' =>
                    'slot_error',

                'reservation' =>
                    $reservation,

            );

        }

        $result =
            $wpdb->query(
                $wpdb->prepare(
                "
                    UPDATE %i
                    SET status = %s,
                        confirmed_at = %s
                    WHERE id = %d
                    AND status = %s
                    ",
                $reservations_table,
                    self::STATUS_CONFIRMED,
                    current_time( 'mysql' ),
                    $reservation->id,
                    self::STATUS_PENDING
            )
            );

        if (
            false === $result ||
            1 !== $wpdb->rows_affected
        ) {

            $wpdb->query(
                'ROLLBACK'
            );

            return array(

                'success' =>
                    false,

                'status' =>
                    'database_error',

                'reservation' =>
                    $reservation,

            );

        }

        $wpdb->query(
            'COMMIT'
        );

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        if ( $slot ) {

            $room =
                EZAU_Room::get(
                    $slot->room_id
                );

            if ( $room ) {

                EZAU_Activity::log(

                    EZAU_Activity::TYPE_RESERVATION_CONFIRMED,

                    sprintf(

                        'Reservation verified for %s %s.',

                        $reservation->first_name,

                        $reservation->last_name

                    ),

                    $room->event_id

                );

            }

        }

        return array(

            'success' =>
                true,

            'status' =>
                self::STATUS_CONFIRMED,

            'reservation' =>
                self::get(
                    $reservation->id
                ),

        );

    }
    
    /**
     * Permanently delete a reservation.
     *
     * @param int $id Reservation ID.
     *
     * @return bool
     */
    /**
     * Reservations are historical records and are never deleted by
     * EZ Auditions.
     *
     * This method remains as a compatibility guard for older callers but
     * intentionally performs no database deletion.
     *
     * @param int $id Reservation ID.
     *
     * @return bool Always false because deletion is not supported.
     */
    public static function delete( $id ) {

        return false;

    }
    
    /**
     * Determine whether a current reservation exists for a slot.
     *
     * Only pending or confirmed reservations for future slots are considered
     * active for deletion purposes. Reservations attached to past slots are
     * historical records and do not prevent cleanup.
     *
     * @param int $slot_id Slot ID.
     * @return bool
     */
    public static function has_active_by_slot( $slot_id ) {

        global $wpdb;

        $reservation_table = $wpdb->prefix . 'ezau_reservations';
        $slot_table = $wpdb->prefix . 'ezau_slots';
        $current_time = current_time( 'mysql' );

        return (bool) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT 1
                 FROM %i AS r
                 INNER JOIN %i AS s
                    ON s.id = r.slot_id
                 WHERE r.slot_id = %d
                 AND r.status IN (%s, %s)
                 AND s.slot_time >= %s
                 LIMIT 1",
                $reservation_table,
                $slot_table,
                intval( $slot_id ),
                self::STATUS_PENDING,
                self::STATUS_CONFIRMED,
                $current_time
            )
        );

    }

    /**
     * Determine whether a current reservation exists for a room.
     *
     * Only pending or confirmed reservations for future slots are considered
     * active for deletion purposes. Reservations attached to past slots are
     * historical records and do not prevent cleanup.
     *
     * @param int $room_id Room ID.
     * @return bool
     */
    public static function has_active_by_room( $room_id ) {

        global $wpdb;

        $reservation_table = $wpdb->prefix . 'ezau_reservations';
        $slot_table = $wpdb->prefix . 'ezau_slots';
        $current_time = current_time( 'mysql' );

        return (bool) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT 1
                 FROM %i AS r
                 INNER JOIN %i AS s
                    ON s.id = r.slot_id
                 WHERE s.room_id = %d
                 AND r.status IN (%s, %s)
                 AND s.slot_time >= %s
                 LIMIT 1",
                $reservation_table,
                $slot_table,
                intval( $room_id ),
                self::STATUS_PENDING,
                self::STATUS_CONFIRMED,
                $current_time
            )
        );

    }

    /**
     * Determine whether a current reservation exists for an event.
     *
     * Only pending or confirmed reservations for future slots are considered
     * active for deletion purposes. Reservations attached to past slots are
     * historical records and do not prevent cleanup.
     *
     * @param int $event_id Event ID.
     * @return bool
     */
    public static function has_active_by_event( $event_id ) {

        global $wpdb;

        $reservation_table = $wpdb->prefix . 'ezau_reservations';
        $slot_table = $wpdb->prefix . 'ezau_slots';
        $current_time = current_time( 'mysql' );

        return (bool) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT 1
                 FROM %i AS r
                 INNER JOIN %i AS s
                    ON s.id = r.slot_id
                 WHERE r.event_id = %d
                 AND r.status IN (%s, %s)
                 AND s.slot_time >= %s
                 LIMIT 1",
                $reservation_table,
                $slot_table,
                intval( $event_id ),
                self::STATUS_PENDING,
                self::STATUS_CONFIRMED,
                $current_time
            )
        );

    }

    /**
     * Count reservations.
     *
     * @return int
     */
    public static function count() {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_reservations';
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i",
                $table
            )
        );

    }
    
    /**
     * Count active reservations.
     *
     * @return int
     */
    public static function count_active() {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_reservations';

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM %i
                 WHERE status IN (%s, %s)",
                $table,
                self::STATUS_CONFIRMED,
                self::STATUS_PENDING
            )
        );

    }
    
    /**
     * Get a reservation by token.
     *
     * @param string $token
     *
     * @return object|null
     */
    public static function get_by_token(
        $token
    ) {

        global $wpdb;

        $table =
            $wpdb->prefix .
            'ezau_reservations';
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                FROM %i
                WHERE reservation_token = %s",
                $table,
                $token
            )
        );

    }
    
    /**
     * Expire pending reservations that have exceeded the
     * verification hold time.
     *
     * @return void
     */
    public static function cleanup_expired()
    {

        global $wpdb;

        $table =
            $wpdb->prefix .
            'ezau_reservations';

        $table_exists =
            $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $wpdb->esc_like( $table )
                )
            );

        if ( $table !== $table_exists ) {

            return;

        }

        $cutoff =
            current_datetime()
                ->modify(
                    '-' .
                    self::VERIFICATION_HOLD_MINUTES .
                    ' minutes'
                )
                ->format( 'Y-m-d H:i:s' );

        $reservations =
            $wpdb->get_results(
                $wpdb->prepare(
                    "
                    SELECT *
                    FROM %i
                    WHERE status = %s
                    AND created < %s
                    ",
                    $table,
                    self::STATUS_PENDING,
                    $cutoff
                )
            );

        if ( empty( $reservations ) ) {

            return;

        }

        foreach ( $reservations as $reservation ) {

            $result =
                self::expire_pending_reservation(
                    $reservation
                );

            if ( ! $result ) {

                continue;

            }

        }

    }

    /**
     * Expire one pending reservation and release its slot atomically.
     *
     * @param object $reservation Reservation object.
     *
     * @return bool
     */
    private static function expire_pending_reservation(
        $reservation
    ) {

        global $wpdb;

        $reservations_table =
            $wpdb->prefix .
            'ezau_reservations';

        $slots_table =
            $wpdb->prefix .
            'ezau_slots';

        $wpdb->query(
            'START TRANSACTION'
        );

        $slot_result =
            $wpdb->query(
                $wpdb->prepare(
                "
                    UPDATE %i
                    SET status = %s
                    WHERE id = %d
                    AND status = %s
                    ",
                $slots_table,
                    EZAU_Slot::STATUS_AVAILABLE,
                    $reservation->slot_id,
                    EZAU_Slot::STATUS_PENDING
            )
            );

        $slot_rows_affected =
            $wpdb->rows_affected;

        $slot_exists =
            null !== EZAU_Slot::get(
                $reservation->slot_id
            );

        if (
            $slot_exists &&
            (
                false === $slot_result ||
                1 !== $slot_rows_affected
            )
        ) {

            $wpdb->query(
                'ROLLBACK'
            );

            return false;

        }

        $result =
            $wpdb->query(
                $wpdb->prepare(
                "
                    UPDATE %i
                    SET status = %s,
                        expired_at = %s
                    WHERE id = %d
                    AND status = %s
                    ",
                $reservations_table,
                    self::STATUS_EXPIRED,
                    current_time( 'mysql' ),
                    $reservation->id,
                    self::STATUS_PENDING
            )
            );

        if (
            false === $result ||
            1 !== $wpdb->rows_affected
        ) {

            $wpdb->query(
                'ROLLBACK'
            );

            return false;

        }

        $wpdb->query(
            'COMMIT'
        );

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        if ( $slot ) {

            $room =
                EZAU_Room::get(
                    $slot->room_id
                );

            if ( $room ) {

                EZAU_Activity::log(

                    EZAU_Activity::TYPE_RESERVATION_EXPIRED,

                    sprintf(

                        'Pending reservation expired for %s %s.',

                        $reservation->first_name,

                        $reservation->last_name

                    ),

                    $room->event_id

                );

            }

        }

        return true;

    }
    
    /**
     * Generate a reservation token.
     *
     * @return string
     */
    private static function generate_reservation_token()
    {

        return bin2hex(
            random_bytes(
                16
            )
        );

    }
    
        /**
     * Format a phone number for display.
     *
     * @param string $phone Phone number stored in the database.
     * @return string
     */
    public static function format_phone( $phone ) {

        $phone = preg_replace(
            '/\D/',
            '',
            $phone
        );

        // Handle optional leading U.S. country code.
        if (
            strlen( $phone ) === 11 &&
            substr( $phone, 0, 1 ) === '1'
        ) {
            $phone = substr( $phone, 1 );
        }

        if ( strlen( $phone ) === 10 ) {

            return sprintf(
                '(%s) %s-%s',
                substr( $phone, 0, 3 ),
                substr( $phone, 3, 3 ),
                substr( $phone, 6, 4 )
            );

        }

        return $phone;

    }

}
