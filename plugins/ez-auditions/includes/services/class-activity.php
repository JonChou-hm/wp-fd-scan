<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Activity {
    
    const TYPE_EVENT_CREATED = 'event_created';

    const TYPE_EVENT_UPDATED = 'event_updated';

    const TYPE_EVENT_DELETED = 'event_deleted';
    
    const TYPE_RESERVATION_CONFIRMED =
        'reservation_confirmed';
    
    const TYPE_RESERVATION_CANCELLED =
        'reservation_cancelled';

    const TYPE_RESERVATION_MANUALLY_CONFIRMED =
        'reservation_manually_confirmed';
        
    const TYPE_RESERVATION_PENDING =
        'reservation_pending';
        
    const TYPE_RESERVATION_EXPIRED =
        'reservation_expired';

    const TYPE_EMAIL_FAILED =
        'email_failed';
        
    const TYPE_RESERVATION_PAGE_CREATED =
        'reservation_page_created';

    const TYPE_RESERVATION_PAGE_LINKED =
        'reservation_page_linked';

    const TYPE_RESERVATION_PAGE_UNLINKED =
        'reservation_page_unlinked';

    const TYPE_ROOM_CREATED =
        'room_created';

    const TYPE_ROOM_UPDATED =
        'room_updated';

    const TYPE_ROOM_DELETED =
        'room_deleted';

    const TYPE_SLOT_CREATED =
        'slot_created';

    const TYPE_SLOT_GENERATED =
        'slot_generated';

    const TYPE_SLOT_DELETED =
        'slot_deleted';

    /**
     * Log an activity.
     *
     * @param string $type Activity type.
     * @param string $description Activity description.
     * @param int    $event_id Related event ID.
     */
    public static function log(

        $type,

        $description,

        $event_id = 0,
        
        $event_name = ''

    ) {

        global $wpdb;

        $table = $wpdb->prefix . 'ezau_activity';

        if (

            empty( $event_name ) &&
            $event_id > 0

        ) {

            $event =
                EZAU_Event::get(
                    $event_id
                );

            if ( $event ) {

                $event_name =
                    $event->title;

            }

        }

        $wpdb->insert(

            $table,

            array(

                'activity_time' => current_time(
                    'mysql'
                ),

                'activity_type' => $type,

                'event_id' => intval(
                    $event_id
                ),

                'event_name' => $event_name,

                'description' => $description,

                'user_id' => (

                    is_admin()

                        ? get_current_user_id()

                        : 0

                ),

            ),

            array(

                '%s',

                '%s',

                '%d',

                '%s',

                '%s',

                '%d',

            )

        );

    }

    /**
     * Get recent activity.
     *
     * @param int $limit Maximum number of records.
     *
     * @return array
     */
    public static function recent(
        $limit = 10
    ) {

        global $wpdb;

        $activity_table =
            $wpdb->prefix . 'ezau_activity';

        $events_table =
            $wpdb->prefix . 'ezau_events';

        return $wpdb->get_results(

            $wpdb->prepare(

                "
                SELECT

                    a.*,

                    e.title AS event_title

                FROM %i AS a

                LEFT JOIN %i AS e

                    ON a.event_id = e.id

                ORDER BY

                    a.activity_time DESC,

                    a.id DESC

                LIMIT %d
                ",
                $activity_table,
                $events_table,
                $limit

            )

        );

    }
    
}
