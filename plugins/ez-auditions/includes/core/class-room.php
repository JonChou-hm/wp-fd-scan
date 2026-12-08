<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Room {

    /**
     * Create a room.
     */
    public static function create( $data ) {

        $event_id = intval( $data['event_id'] ?? 0 );

        if ( ! $event_id || ! EZAU_Event::get( $event_id ) ) {

            return false;

        }

        if ( '' === trim( (string) ( $data['name'] ?? '' ) ) ) {

            return false;

        }

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_rooms';

        $result = $wpdb->insert(

            $table,

            array(

                'event_id' => $event_id,

                'name' => sanitize_text_field(
                    wp_unslash(
                        $data['name']
                    )
                ),

                'description' => sanitize_textarea_field(
                    wp_unslash(
                        $data['description']
                    )
                ),

            ),

            array(

                '%d',

                '%s',

                '%s',

            )

        );

        if ( false === $result ) {

            return false;

        }

        $room_id =
            $wpdb->insert_id;

        EZAU_Activity::log(

            EZAU_Activity::TYPE_ROOM_CREATED,

            sprintf(

                'Created room "%s".',

                sanitize_text_field(
                    wp_unslash(
                        $data['name']
                    )
                )

            ),

            intval(
                $data['event_id']
            )

        );

        return $room_id;

    }

    /**
     * Get a room.
     */
    public static function get( $id ) {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_rooms';

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE id = %d",
                $table,
                $id
            )
        );

    }

    /**
     * Get rooms for an event.
     */
    public static function get_by_event( $event_id ) {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_rooms';

        return $wpdb->get_results(
        
            $wpdb->prepare(
                "SELECT *
                 FROM %i
                 WHERE event_id = %d
                 ORDER BY name",
                $table,
                $event_id
            )
        );

    }

    /**
     * Update a room.
     */
    public static function update( $id, $data ) {

        $room = self::get( $id );

        if ( ! $room ) {

            return false;

        }

        if ( '' === trim( (string) ( $data['name'] ?? '' ) ) ) {

            return false;

        }

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_rooms';

        $result = $wpdb->update(
            $table,
            array(
                'name'        => sanitize_text_field(wp_unslash( $data['name'] )),
                'description' => sanitize_textarea_field(wp_unslash( $data['description'] )),
            ),
            array(
                'id' => $id,
            ),
            array(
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
     * Delete a room.
     */
    public static function delete( $id ) {

        $room =
            self::get(
                $id
            );

        if ( ! $room ) {

            return false;

        }

        if ( EZAU_Reservation::has_active_by_room( $id ) ) {

            return false;

        }

        if ( ! EZAU_Slot::delete_by_room(

            $id,

            false

        ) ) {

            return false;

        }

        global $wpdb;

        $table =
            $wpdb->prefix . 'ezau_rooms';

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

        EZAU_Activity::log(

            EZAU_Activity::TYPE_ROOM_DELETED,

            sprintf(

                'Deleted room "%s".',

                $room->name

            ),

            $room->event_id

        );

        return true;

    }
    
    /**
     * Get slot counts for a room.
     *
     * @param int $room_id Room ID.
     *
     * @return array
     */
    public static function get_slot_counts(
        $room_id
    ) {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_slots';

        $result = $wpdb->get_row(
            $wpdb->prepare(
                "
                SELECT
                    COUNT(*) AS total,
                    SUM(
                        CASE
                            WHEN status = 'reserved'
                            THEN 1
                            ELSE 0
                        END
                    ) AS reserved,
                    SUM(
                        CASE
                            WHEN status = 'available'
                            THEN 1
                            ELSE 0
                        END
                    ) AS available
                FROM %i
                WHERE room_id = %d
                AND status <> 'break'
                ",
                $table,
                $room_id
            ),
            ARRAY_A
        );

        return array(
            'total' => intval(
                $result['total']
            ),
            'reserved' => intval(
                $result['reserved']
            ),
            'available' => intval(
                $result['available']
            ),
        );

    }

    /**
     * Count rooms.
     *
     * @return int
     */
    public static function count() {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_rooms';

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i",
                $table
            )
        );

    }

}
