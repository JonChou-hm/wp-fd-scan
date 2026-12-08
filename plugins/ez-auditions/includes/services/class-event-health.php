<?php
/**
 * Event health analysis.
 *
 * @package EZAuditions
 */

if ( ! defined( 'ABSPATH' ) ) {

    exit;

}

/**
 * Event health.
 */
class EZAU_Event_Health {

    /**
     * Health component identifiers.
     */
    const COMPONENT_STATUS = 'status';

    const COMPONENT_SCHEDULE = 'schedule';

    const COMPONENT_RESERVATION_PAGE =
        'reservation_page';

    const COMPONENT_RESERVATION_WINDOW =
        'reservation_window';

    /**
     * Analyze an event's health.
     *
     * @param int|object $event Event ID or object.
     *
     * @return array
     */
    public static function get(
        $event
    ) {

        if ( is_numeric( $event ) ) {

            $event = EZAU_Event::get(
                intval( $event )
            );

        }

        if ( ! $event ) {

            return array(

                'ready' => false,

                'score' => 0,

                'passed' => 0,

                'failed' => 0,

                'summary' => array(

                    'status' => 'warning',

                    'heading' => 'Overall Event Health',

                    'message' => 'Event not found.',

                ),

                'components' => array(),

            );

        }

        $components = array(

            self::COMPONENT_STATUS =>
                self::status(
                    $event
                ),

            self::COMPONENT_SCHEDULE =>
                self::schedule(
                    $event
                ),

            self::COMPONENT_RESERVATION_PAGE =>
                self::reservation_page(
                    $event
                ),

        );

        $passed = 0;

        foreach (
            $components as $component
        ) {

            if (
                'success' ===
                $component['status']
            ) {

                $passed++;

            }

        }

        $failed =
            count(
                $components
            ) -
            $passed;

        $score =
            count(
                $components
            )

                ? intval(

                    (
                        $passed /
                        count(
                            $components
                        )
                    ) * 100

                )

                : 0;

        $ready =
            $passed ===
            count(
                $components
            );

        $summary = array(

            'status' => $ready
                ? 'success'
                : 'warning',

            'heading' => 'Overall Event Health',

            'message' => $ready
                ? 'This event configuration is complete.'
                : sprintf(
                    '%d setup %s require%s attention before reservations can be opened.',
                    $failed,
                    1 === $failed
                        ? 'item'
                        : 'items',
                    1 === $failed
                        ? 's'
                        : ''
                ),

        );
        
        $primary_issue = null;

        foreach (
            $components as $component
        ) {

            if (
                'success' !==
                $component['status']
            ) {

                $primary_issue =
                    $component;

                break;

            }

        }

        return array(

            'ready' => $ready,

            'score' => $score,

            'passed' => $passed,

            'failed' => $failed,

            'summary' => $summary,
            
            'primary_issue' => $primary_issue,

            'components' => $components,

        );

    }
    
    /**
     * Get all failed health components.
     *
     * @param int|object $event Event ID or object.
     *
     * @return array
     */
    public static function get_failed_components(
        $event
    ) {

        $health =
            self::get(
                $event
            );

        $failed =
            array();

        foreach (
            $health['components'] as $component
        ) {

            if (
                'success' !==
                $component['status']
            ) {

                $failed[] =
                    $component;

            }

        }

        return $failed;

    }

    /**
     * Build a health component.
     *
     * @param string $status  Component status.
     * @param string $heading Component heading.
     * @param string $message Component message.
     *
     * @return array
     */
    private static function component(
        $status,
        $heading,
        $message
    ) {

        return array(

            'status' => $status,

            'heading' => $heading,

            'message' => $message,

        );

    }
    
    /**
     * Build the Event Status component.
     *
     * @param object $event Event object.
     *
     * @return array
     */
    private static function status(
        $event
    ) {

        switch ( $event->status ) {

            case EZAU_Event::STATUS_OPEN:

                return self::component(

                    'success',

                    'Event Status',

                    'Event is Open.'

                );

            case EZAU_Event::STATUS_CLOSED:

                return self::component(

                    'warning',

                    'Event Status',

                    'Event is Closed.'

                );

            default:

                return self::component(

                    'warning',

                    'Event Status',

                    'The event is in Draft status.'

                );

        }

    }

    /**
     * Build the Reservation Window component.
     *
     * @param object $event Event object.
     *
     * @return array|null
     */
    public static function reservation_window(
        $event
    ) {

        $has_open =
            ! empty(
                $event->signup_open
            );

        $has_close =
            ! empty(
                $event->signup_close
            );

        if (
            ! $has_open &&
            ! $has_close
        ) {

            return null;

        }

        $format =
            get_option(
                'date_format'
            ) .
            ' \a\t ' .
            get_option(
                'time_format'
            );

        if (
            $has_open &&
            $has_close
        ) {

            return self::component(

                'success',

                'Reservation Window',

                sprintf(

                    'Reservations are open from %s until %s.',

                    wp_date(

                        $format,

                        EZAU_Event::get_datetime_timestamp(
                            $event->signup_open
                        )

                    ),

                    wp_date(

                        $format,

                        EZAU_Event::get_datetime_timestamp(
                            $event->signup_close
                        )

                    )

                )

            );

        }

        if ( $has_open ) {

            return self::component(

                'success',

                'Reservation Window',

                sprintf(

                    'Reservations open %s.',

                    wp_date(

                        $format,

                        EZAU_Event::get_datetime_timestamp(
                            $event->signup_open
                        )

                    )

                )

            );

        }

        return self::component(

            'success',

            'Reservation Window',

            sprintf(

                'Reservations remain open until %s.',

                wp_date(

                    $format,

                    EZAU_Event::get_datetime_timestamp(
                        $event->signup_close
                    )

                )

            )

        );

    }
    
    /**
     * Build the Schedule component.
     *
     * @param object $event Event object.
     *
     * @return array
     */
    private static function schedule(
        $event
    ) {

        $rooms = EZAU_Room::get_by_event(
            $event->id
        );

        $room_count = count(
            $rooms
        );

        if ( 0 === $room_count ) {

            return self::component(

                'warning',

                'Schedule',

                'Auditioners cannot reserve audition times until at least one audition room has been configured.'

            );

        }

        $slot_count = 0;

        $audition_days = array();

        foreach (
            $rooms as $room
        ) {

            $slot_count +=
                EZAU_Slot::get_count_by_room(
                    $room->id
                );

            $summary =
                EZAU_Slot::get_schedule_summary_by_room(
                    $room->id
                );

            foreach (
                $summary as $day
            ) {

                $audition_days[
                    $day['date']
                ] = true;

            }

        }

        if ( 0 === $slot_count ) {

            return self::component(

                'warning',

                'Schedule',

                sprintf(

                    '%d audition %s configured, but no audition slots have been created.',

                    $room_count,

                    1 === $room_count
                        ? 'room'
                        : 'rooms'

                )

            );

        }

        return self::component(

            'success',

            'Schedule',

            sprintf(

                '%d audition %s with %d audition %s across %d audition %s.',

                $room_count,

                1 === $room_count
                    ? 'room'
                    : 'rooms',

                $slot_count,

                1 === $slot_count
                    ? 'slot'
                    : 'slots',

                count(
                    $audition_days
                ),

                1 === count(
                    $audition_days
                )

                    ? 'day'

                    : 'days'

            )

        );

    }

    /**
     * Build the Reservation Page component.
     *
     * @param object $event Event object.
     *
     * @return array
     */
    private static function reservation_page(
        $event
    ) {

        $report =
            EZAU_Reservation_Page_Validator::validate(
                $event
            );

        $issue =
            $report->first_issue();

        if ( $issue ) {

            return self::component(

                EZAU_Validation_Report::ERROR ===
                $issue['severity']
                    ? 'error'
                    : 'warning',

                'Reservation Page',

                $issue['message']

            );

        }

        $page = get_post(
            $event->public_page_id
        );

        return self::component(

            'success',

            'Reservation Page',

            sprintf(

                'Public Reservation Page configured: %s.',

                $page
                    ? $page->post_title
                    : ''

            )

        );

    }

}