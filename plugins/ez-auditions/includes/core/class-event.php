<?php
/**
 * Event class for EZ Auditions
 *
 * @package EZAuditions\Includes
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Event {

    const STATUS_DRAFT = 'draft';

    const STATUS_OPEN = 'open';

    const STATUS_CLOSED = 'closed';
    
    /**
     * Normalize a datetime-local value for MySQL storage.
     *
     * @param string|null $value Datetime-local value.
     *
     * @return string|null
     */
    private static function normalize_datetime(
        $value
    ) {

        if (
            null === $value ||
            '' === trim( (string) $value )
        ) {

            return null;

        }

        $value = trim( (string) $value );

        $datetime =
            DateTime::createFromFormat(

                '!Y-m-d\\TH:i',

                $value,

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

            return false;

        }

        return $datetime->format(
            'Y-m-d H:i:s'
        );

    }
    /**
     * Format a stored datetime for a datetime-local field.
     *
     * @param string|null $value Stored MySQL datetime.
     *
     * @return string
     */
    public static function format_datetime_local(
        $value
    ) {

        if (
            empty(
                $value
            )
        ) {

            return '';

        }

        $datetime =
            DateTime::createFromFormat(

                'Y-m-d H:i:s',

                $value,

                wp_timezone()

            );

        if (
            ! $datetime
        ) {

            return '';

        }

        return $datetime->format(
            'Y-m-d\TH:i'
        );

    }

    /**
     * Convert a stored MySQL datetime to a Unix timestamp.
     *
     * Stored event datetimes are interpreted in the
     * WordPress site timezone.
     *
     * @param string|null $value Stored MySQL datetime.
     *
     * @return int|false
     */
    public static function get_datetime_timestamp(
        $value
    ) {

        if (
            empty(
                $value
            )
        ) {

            return false;

        }

        $datetime =
            DateTime::createFromFormat(

                'Y-m-d H:i:s',

                $value,

                wp_timezone()

            );

        if (
            ! $datetime
        ) {

            return false;

        }

        return $datetime->getTimestamp();

    }

    /**
     * Determine whether a reservation page mode is valid.
     *
     * @param string $mode Reservation page mode.
     * @return bool
     */
    private static function is_valid_reservation_page_mode( $mode ) {

        return in_array(
            $mode,
            array(
                'create',
                'existing',
                'later',
            ),
            true
        );

    }

    /**
     * Determine whether a public page ID is a valid WordPress page reference.
     *
     * @param int $page_id Page ID.
     * @return bool
     */
    private static function is_valid_public_page_id( $page_id ) {

        $page_id = intval( $page_id );

        if ( 0 === $page_id ) {

            return true;

        }

        $page = get_post( $page_id );

        return (
            $page &&
            'page' === $page->post_type &&
            'trash' !== $page->post_status
        );

    }

    /**
     * Validate an event data array at the model boundary.
     *
     * @param array $data Event data.
     * @param bool  $partial Whether this is a partial update.
     * @return bool
     */
    private static function validate_data( $data, $partial = false ) {

        if ( ! $partial || array_key_exists( 'status', $data ) ) {

            $status = sanitize_key( $data['status'] ?? '' );

            if (
                ! in_array(
                    $status,
                    array(
                        self::STATUS_DRAFT,
                        self::STATUS_OPEN,
                        self::STATUS_CLOSED,
                    ),
                    true
                )
            ) {

                return false;

            }

        }

        if ( array_key_exists( 'reservation_page_mode', $data ) ) {

            if (
                ! self::is_valid_reservation_page_mode(
                    sanitize_key( $data['reservation_page_mode'] )
                )
            ) {

                return false;

            }

        }

        if ( array_key_exists( 'public_page_id', $data ) ) {

            if ( ! self::is_valid_public_page_id( $data['public_page_id'] ) ) {

                return false;

            }

        }

        if ( array_key_exists( 'reservation_page_mode', $data ) ) {

            $mode = sanitize_key( $data['reservation_page_mode'] );

            if (
                'existing' === $mode &&
                intval( $data['public_page_id'] ?? 0 ) < 1
            ) {

                return false;

            }

        }

        $has_open = array_key_exists( 'signup_open', $data );
        $has_close = array_key_exists( 'signup_close', $data );

        if ( ! $partial || $has_open || $has_close ) {

            $open_value = $has_open ? $data['signup_open'] : null;
            $close_value = $has_close ? $data['signup_close'] : null;

            $open = ( null === $open_value || '' === trim( (string) $open_value ) )
                ? null
                : self::normalize_datetime( $open_value );

            $close = ( null === $close_value || '' === trim( (string) $close_value ) )
                ? null
                : self::normalize_datetime( $close_value );

            if ( false === $open || false === $close ) {

                return false;

            }

            if ( $open && $close ) {

                $open_timestamp = self::get_datetime_timestamp( $open );
                $close_timestamp = self::get_datetime_timestamp( $close );

                if (
                    false === $open_timestamp ||
                    false === $close_timestamp ||
                    $close_timestamp < $open_timestamp
                ) {

                    return false;

                }

            }

        }

        return true;

    }

    /**
     * Save a new event.
     *
     * @param array $data Event data.
     * @return int|false
     */
    public static function create( $data ) {

        global $wpdb;

        $data = wp_unslash( $data );

        $data['title'] = trim( (string) ( $data['title'] ?? '' ) );
        $data['description'] = $data['description'] ?? '';
        $data['location'] = $data['location'] ?? '';
        $data['public_page_id'] = intval( $data['public_page_id'] ?? 0 );
        $data['reservation_page_mode'] = sanitize_key( $data['reservation_page_mode'] ?? 'create' );
        $data['status'] = sanitize_key( $data['status'] ?? self::STATUS_DRAFT );
        $data['signup_open'] = $data['signup_open'] ?? '';
        $data['signup_close'] = $data['signup_close'] ?? '';

        if (
            '' === $data['title'] ||
            ! self::validate_data( $data )
        ) {

            return false;

        }

        $signup_open = self::normalize_datetime( $data['signup_open'] );
        $signup_close = self::normalize_datetime( $data['signup_close'] );

        $table = $wpdb->prefix . 'ezau_events';
        
        $result = $wpdb->insert(
            $table,
            array(
                'title'          => sanitize_text_field( $data['title'] ),
                'description'    => sanitize_textarea_field( $data['description'] ),
                'location'       => sanitize_text_field( $data['location'] ),
                'public_page_id' => $data['public_page_id'],
                'reservation_page_mode' => $data['reservation_page_mode'],
                'status'         => $data['status'],
                'signup_open'    => $signup_open,
                'signup_close'   => $signup_close,
            ),
            array(
                '%s',
                '%s',
                '%s',
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
            )
        );
        
        if ( false === $result ) {

            return false;

        }

        $id =
            $wpdb->insert_id;

        if (
            ! EZAU_Event_Settings::create(
                $id
            )
        ) {

            $wpdb->delete(
                $table,
                array( 'id' => $id ),
                array( '%d' )
            );

            return false;

        }

        return $id;
        
    }

    /**
     * Get all events.
     *
     * @return array
     */
    public static function get_all() {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_events';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT *
                 FROM %i
                 ORDER BY id DESC",
                $table
            )
        );

    }

    /**
     * Get events that should appear publicly.
     *
     * @return array
     */
    public static function get_public_events() {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_events';

        return $wpdb->get_results(
        
            $wpdb->prepare(
                "SELECT *
                 FROM %i
                 WHERE status <> %s
                 ORDER BY id DESC",
                $table,
                self::STATUS_DRAFT
            )
        );

    }

    /**
     * Get a single event.
     *
     * @param int $id Event ID.
     * @return object|null
     */
    public static function get( $id ) {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_events';

        return $wpdb->get_row(
        
            $wpdb->prepare(
                "SELECT *
                 FROM %i
                 WHERE id = %d",
                $table,
                $id
            )
        );

    }

    /**
     * Determine whether an event currently accepts reservations.
     *
     * @param object $event Event object.
     *
     * @return bool
     */
    public static function can_accept_reservations(
        $event
    ) {

        if (
            ! $event
        ) {

            return false;

        }

        if (
            self::STATUS_OPEN !==
            $event->status
        ) {

            return false;

        }

        // A public reservation page must be assigned.
        if (
            empty(
                $event->public_page_id
            )
        ) {

            return false;

        }

        $now =
            current_datetime()->getTimestamp();

        if (
            ! empty(
                $event->signup_open
            )
        ) {

            $signup_open =
                self::get_datetime_timestamp(
                    $event->signup_open
                );

            if (
                false !== $signup_open &&
                $now < $signup_open
            ) {

                return false;

            }

        }

        if (
            ! empty(
                $event->signup_close
            )
        ) {

            $signup_close =
                self::get_datetime_timestamp(
                    $event->signup_close
                );

            if (
                false !== $signup_close &&
                $now > $signup_close
            ) {

                return false;

            }

        }

        return true;

    }
    
    /**
     * Get the public reservation status message for an event.
     *
     * @param object $event Event object.
     *
     * @return string
     */
    public static function get_public_status_message(
        $event
    ) {

        if (
            ! $event
        ) {

            return 'Event not found.';

        }

        if (
            self::STATUS_DRAFT ===
            $event->status
        ) {

            return 'This event is not yet available.';

        }

        if (
            self::STATUS_CLOSED ===
            $event->status
        ) {

            return 'Reservations for this event have closed.';

        }

        $now =
            current_datetime()->getTimestamp();

        if (
            ! empty(
                $event->signup_open
            )
        ) {

            $signup_open =
                self::get_datetime_timestamp(
                    $event->signup_open
                );

            if (
                false !== $signup_open &&
                $now < $signup_open
            ) {

                return sprintf(

                    'Reservations open on %s.',

                    wp_date(

                        get_option(
                            'date_format'
                        ) .
                        ' ' .
                        get_option(
                            'time_format'
                        ),

                        $signup_open

                    )

                );

            }

        }

        if (
            ! empty(
                $event->signup_close
            )
        ) {

            $signup_close =
                self::get_datetime_timestamp(
                    $event->signup_close
                );

            if (
                false !== $signup_close &&
                $now > $signup_close
            ) {

                return 'Reservations for this event have closed.';

            }

        }

        if (
            self::can_accept_reservations(
                $event
            )
        ) {

            return 'Reservations are open and auditioners may reserve audition times.';

        }

        return 'Reservations are currently unavailable.';

    }
    
    /**
     * Update an event.
     *
     * Only the fields supplied in $data are updated.
     *
     * @param int   $id   Event ID.
     * @param array $data Event data.
     *
     * @return bool
     */
    public static function update(
        $id,
        $data
    ) {

        $event = self::get( $id );

        if ( ! $event ) {

            return false;

        }

        $validation_data = $data;

        /*
         * Status is required for event validation.
         */
        if ( ! array_key_exists( 'status', $validation_data ) ) {

            $validation_data['status'] =
                $event->status;

        }

        /*
         * Reservation Page fields must be validated together
         * when either one is being changed.
         */
        if (
            array_key_exists(
                'reservation_page_mode',
                $data
            ) ||
            array_key_exists(
                'public_page_id',
                $data
            )
        ) {

            if (
                ! array_key_exists(
                    'reservation_page_mode',
                    $validation_data
                )
            ) {

                $validation_data['reservation_page_mode'] =
                    $event->reservation_page_mode;

            }

            if (
                ! array_key_exists(
                    'public_page_id',
                    $validation_data
                )
            ) {

                $validation_data['public_page_id'] =
                    $event->public_page_id;

            }

        }

        /*
         * Signup dates must be validated together when either
         * date is being changed.
         */
        if (
            array_key_exists(
                'signup_open',
                $data
            ) ||
            array_key_exists(
                'signup_close',
                $data
            )
        ) {

            if (
                ! array_key_exists(
                    'signup_open',
                    $validation_data
                )
            ) {

                $validation_data['signup_open'] =
                    self::format_datetime_local(
                        $event->signup_open
                    );

            }

            if (
                ! array_key_exists(
                    'signup_close',
                    $validation_data
                )
            ) {

                $validation_data['signup_close'] =
                    self::format_datetime_local(
                        $event->signup_close
                    );

            }

        }

        if (
            ! self::validate_data(
                $validation_data,
                true
            )
        ) {

            return false;

        }
        
        global $wpdb;

        $table =
            $wpdb->prefix . 'ezau_events';

        $update = array();

        $formats = array();

        if (
            array_key_exists(
                'title',
                $data
            )
        ) {

            $update['title'] =
                sanitize_text_field(
                    $data['title']
                );

            $formats[] = '%s';

        }

        if (
            array_key_exists(
                'description',
                $data
            )
        ) {

            $update['description'] =
                sanitize_textarea_field(
                    $data['description']
                );

            $formats[] = '%s';

        }

        if (
            array_key_exists(
                'location',
                $data
            )
        ) {

            $update['location'] =
                sanitize_text_field(
                    $data['location']
                );

            $formats[] = '%s';

        }

        if (
            array_key_exists(
                'public_page_id',
                $data
            )
        ) {

            $update['public_page_id'] =
                intval(
                    $data['public_page_id']
                );

            $formats[] = '%d';

        }

        if (
            array_key_exists(
                'reservation_page_mode',
                $data
            )
        ) {

            $update['reservation_page_mode'] =
                sanitize_key(
                    $data['reservation_page_mode']
                );

            $formats[] = '%s';

        }

        if (
            array_key_exists(
                'status',
                $data
            )
        ) {

            $update['status'] =
                sanitize_key(
                    $data['status']
                );

            $formats[] = '%s';

        }

        if (
            array_key_exists(
                'signup_open',
                $data
            )
        ) {

            $normalized = self::normalize_datetime(
                $data['signup_open']
            );

            if ( false === $normalized ) {

                return false;

            }

            $update['signup_open'] = $normalized;

            $formats[] = '%s';

        }

        if (
            array_key_exists(
                'signup_close',
                $data
            )
        ) {

            $normalized = self::normalize_datetime(
                $data['signup_close']
            );

            if ( false === $normalized ) {

                return false;

            }

            $update['signup_close'] = $normalized;

            $formats[] = '%s';

        }

        if (
            empty(
                $update
            )
        ) {

            return true;

        }

        $result =
            $wpdb->update(

                $table,

                $update,

                array(

                    'id' => $id,

                ),

                $formats,

                array(

                    '%d',

                )

            );

        if (
            false === $result
        ) {

            return false;

        }

        $event =
            self::get(
                $id
            );

        if (
            ! $event
        ) {

            return true;

        }

        $activity =
            sprintf(

                'Updated event "%s".',

                $event->title

            );

        EZAU_Activity::log(

            EZAU_Activity::TYPE_EVENT_UPDATED,

            $activity,

            $event->id,

            $event->title

        );

        return true;

    }    

    /**
     * Get event count.
     *
     * @return int
     */
    public static function count() {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_events';

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i",
                $table
            )
        );

    }
    
    /**
     * Count open events.
     *
     * @return int
     */
    public static function count_open() {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_events';

        return (int) $wpdb->get_var(
        
            $wpdb->prepare(
                "
                SELECT COUNT(*)
                FROM %i
                WHERE status = %s
                ",
                $table,
                self::STATUS_OPEN
            )
        );

    }

    /**
     * Delete an event and all child records.
     *
     * @param int $id Event ID.
     *
     * @return bool
     */
    public static function delete( $id ) {

        $event = self::get(
            $id
        );

        if ( ! $event ) {

            return false;

        }

        /*
         * Pending and confirmed reservations are current commitments and
         * prevent the event from being deleted. Cancelled and expired
         * reservations are historical records and remain after the event
         * and its child scheduling records are deleted.
         */
        if ( EZAU_Reservation::has_active_by_event( $id ) ) {

            return false;

        }

        global $wpdb;

        $wpdb->query( 'START TRANSACTION' );

        $rooms = EZAU_Room::get_by_event(
            $id
        );

        foreach ( $rooms as $room ) {

            if ( ! EZAU_Room::delete(
                $room->id
            ) ) {

                $wpdb->query( 'ROLLBACK' );

                return false;

            }

        }
        
        if ( ! EZAU_Event_Settings::delete(
            $id
        ) ) {

            $wpdb->query( 'ROLLBACK' );

            return false;

        }

        $table = $wpdb->prefix . 'ezau_events';

        $result = $wpdb->delete(

            $table,

            array(

                'id' => $id,

            ),

            array(

                '%d',

            )

        );

        if ( false === $result ) {

            $wpdb->query( 'ROLLBACK' );

            return false;

        }

        $wpdb->query( 'COMMIT' );

        EZAU_Activity::log(

            EZAU_Activity::TYPE_EVENT_DELETED,

            'Deleted event.',

            $event->id,

            $event->title

        );

        return true;

    }
    
    /**
     * Get the public audition page URL for an event.
     *
     * @param object $event Event object.
     *
     * @return string
     */
    public static function get_public_page_url(
        $event
    ) {

        if (
            ! $event ||
            empty( $event->public_page_id )
        ) {

            return '';

        }

        return get_permalink(
            $event->public_page_id
        );

    }

}
