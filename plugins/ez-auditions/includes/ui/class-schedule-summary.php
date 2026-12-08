<?php
/**
 * UI Component
 *
 * Component ID: SCHEDULE-SUMMARY-001
 *
 * Renders an audition schedule summary grouped by room and day.
 *
 * @package EZAuditions
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Schedule_Summary {

    /**
     * Render the schedule summary.
     *
     * @param int   $event_id Event ID.
     * @param array $args     Display options.
     */
    public static function render(
        $event_id,
        $args = array()
    ) {

        $args = wp_parse_args(
            $args,
            array(
                'show_totals'         => true,
                'show_delete_buttons' => true,
                'show_room_headings'  => true,
                'show_empty_rooms'    => true,
            )
        );

        $rooms = self::load_rooms(
            $event_id
        );

        $schedules = self::get_schedules(
            $rooms
        );

        $totals = self::get_totals(
            $schedules
        );

        ?>

        <div class="eza-schedule-summary">

            <?php

            if ( $args['show_totals'] ) {

                self::render_totals(
                    $totals
                );

            }

            foreach ( $rooms as $room ) {

                $schedule =
                    $schedules[ $room->id ] ?? array();

                if (
                    empty( $schedule ) &&
                    ! $args['show_empty_rooms']
                ) {
                    continue;
                }

                self::render_room(
                    $room,
                    $schedule,
                    $args,
                    $event_id
                );

            }

            ?>

        </div>

        <?php
    }

    /**
     * Load all rooms for an event.
     *
     * @param int $event_id Event ID.
     *
     * @return array
     */
    protected static function load_rooms(
        $event_id
    ) {

        return EZAU_Room::get_by_event(
            $event_id
        );

    }

    /**
     * Load schedules for all rooms.
     *
     * @param array $rooms Event rooms.
     *
     * @return array
     */
    protected static function get_schedules(
        $rooms
    ) {

        $schedules = array();

        foreach ( $rooms as $room ) {

            $schedules[ $room->id ] =
                EZAU_Slot::get_schedule_summary_by_room(
                    $room->id
                );

        }

        return $schedules;
    }
    
    /**
     * Calculate schedule totals.
     *
     * @param array $schedules Room schedules keyed by room ID.
     *
     * @return array
     */
    protected static function get_totals(
        $schedules
    ) {

        $total_slots = 0;
        $total_days  = array();

        foreach ( $schedules as $schedule ) {

            if ( empty( $schedule ) ) {
                continue;
            }

            foreach ( $schedule as $day ) {

                $total_slots += intval(
                    $day['slot_count']
                );

                $total_days[
                    $day['date']
                ] = true;

            }

        }

        return array(
            'slots' => $total_slots,
            'days'  => count(
                $total_days
            ),
        );
    }

    /**
     * Render schedule totals.
     *
     * @param array $totals Schedule totals.
     */
    protected static function render_totals(
        $totals
    ) {

        ?>

        <p class="eza-schedule-summary__totals">

            <strong>

                <?php
                echo intval(
                    $totals['slots']
                );
                ?>

            </strong>

            audition

            <?php
            echo $totals['slots'] === 1
                ? 'slot'
                : 'slots';
            ?>

            &nbsp;&nbsp;&bull;&nbsp;&nbsp;

            <strong>

                <?php
                echo intval(
                    $totals['days']
                );
                ?>

            </strong>

            audition

            <?php
            echo $totals['days'] === 1
                ? 'day'
                : 'days';
            ?>

        </p>

        <?php

    }
    
    /**
     * Render a room schedule.
     *
     * @param object $room     Room.
     * @param array  $schedule Room schedule.
     * @param array  $args     Display options.
     * @param int    $event_id Event ID.
     */
    protected static function render_room(
        $room,
        $schedule,
        $args,
        $event_id
    ) {

        $room_slot_count = 0;
        $room_days       = count( $schedule );

        foreach ( $schedule as $day ) {

            $room_slot_count += intval(
                $day['slot_count']
            );

        }

        ?>

        <div class="eza-schedule-room <?php
            echo empty( $schedule )
                ? 'eza-schedule-room--empty'
                : 'eza-schedule-room--ready';
        ?>">

            <?php

            if ( $args['show_room_headings'] ) {

                ?>

                <div class="eza-schedule-room-header">

                    <div class="eza-schedule-room-heading">

                        <h4 class="eza-schedule-room-title">

                            <?php

                            if ( empty( $schedule ) ) {

                                ?>

                                <span class="dashicons dashicons-minus"></span>

                                <?php

                            } else {

                                ?>

                                <span class="dashicons dashicons-yes-alt"></span>

                                <?php

                            }

                            ?>

                            <?php
                            echo esc_html(
                                $room->name
                            );
                            ?>

                        </h4>

                        <?php

                        if ( ! empty( $schedule ) ) {

                            ?>

                            <div class="eza-schedule-room-summary">

                                <?php

                                echo esc_html(
                                    sprintf(
                                        '%d %s • %d %s',
                                        $room_slot_count,
                                        1 === $room_slot_count
                                            ? 'slot'
                                            : 'slots',
                                        $room_days,
                                        1 === $room_days
                                            ? 'day'
                                            : 'days'
                                    )
                                );

                                ?>

                            </div>

                            <?php

                        }

                        ?>

                    </div>

                    <?php

                    if (
                        ! empty( $schedule )
                        && $args['show_delete_buttons']
                    ) {

                        self::render_delete_button(
                            $room,
                            $event_id
                        );

                    }

                    ?>

                </div>

                <?php

            }

            ?>

            <div class="eza-schedule-room-body">

                <?php

                if ( empty( $schedule ) ) {

                    ?>

                    <em>No audition slots generated yet.</em>

                    <?php

                } else {

                    foreach ( $schedule as $day ) {

                        self::render_day(
                            $day
                        );

                    }

                }

                ?>

            </div>

        </div>

        <?php

    }
    
    /**
     * Render a single audition day.
     *
     * @param array $day Schedule day.
     */
    protected static function render_day(
        $day
    ) {

        ?>

        <div class="eza-schedule-day">

            <div class="eza-schedule-time">

                <strong>

                    <?php

                    echo esc_html(
                        EZAU_Date_Time::format_slot_date(
                            $day['start_time']
                        )
                    );

                    ?>

                </strong>

                &nbsp;&nbsp;&bull;&nbsp;&nbsp;

                <?php

                echo esc_html(
                    EZAU_Date_Time::format_slot_time(
                        $day['start_time']
                    )
                );

                ?>

                &ndash;

                <?php

                echo esc_html(
                    EZAU_Date_Time::format_slot_time(
                        $day['end_time']
                    )
                );

                ?>

                &nbsp;&nbsp;&bull;&nbsp;&nbsp;

                <span class="eza-schedule-count">

                    <?php

                    printf(
                        '%d audition %s',
                        intval(
                            $day['slot_count']
                        ),
                        $day['slot_count'] == 1
                            ? 'slot'
                            : 'slots'
                    );

                    ?>

                </span>

            </div>

        </div>

        <?php

    }
    
    /**
     * Render the Delete All Slots button.
     *
     * @param object $room     Room object.
     * @param int    $event_id Event ID.
     */
    protected static function render_delete_button(
        $room,
        $event_id
    ) {

        $modal =
            EZAU_UI::confirmation_modal(

                array(

                    'id' =>

                        'eza-delete-slots-' .
                        $room->id,

                    'title' =>

                        'Delete All Slots',

                    'message' =>

                        sprintf(

                            'Are you sure you want to delete all audition slots for <strong>%s</strong>?',

                            esc_html(
                                $room->name
                            )

                        ),

                    'details' =>

                        '<strong>This action cannot be undone.</strong><br>' .
                        'Historical reservation records associated with these audition slots will be retained. Current pending or confirmed reservations will prevent deletion.',

                    'action' =>

                        'delete_slots',

                    'nonce_action' =>

                        'ezau_delete_slots',

                    'hidden_inputs' =>

                        array(

                            array(

                                'name' =>

                                    'room_id',

                                'value' =>

                                    $room->id,

                            ),

                            array(

                                'name' =>

                                    'event_id',

                                'value' =>

                                    $event_id,

                            ),

                        ),

                    'submit_label' =>

                        'Delete All Slots',

                    'submit_class' =>

                        'button button-primary eza-button-danger',

                    'return' =>

                        true,

                )

            );

        ?>

        <div class="eza-schedule-delete">

            <a
                href="#"
                class="button button-secondary button-small"
                data-eza-modal="eza-delete-slots-<?php
                echo esc_attr(
                    $room->id
                );
                ?>"
            >

                Delete All Slots

            </a>

            <?php

            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $modal is generated by EZAU_UI::confirmation_modal(), which escapes its dynamic values internally.
            echo $modal;

            ?>

        </div>

        <?php

    }
    

    /**
     * Determine whether every room has at least one slot.
     *
     * @param int $event_id Event ID.
     *
     * @return bool
     */
    public static function all_rooms_ready(
        $event_id
    ) {

        $rooms = self::load_rooms(
            $event_id
        );

        $schedules = self::get_schedules(
            $rooms
        );

        foreach ( $schedules as $schedule ) {

            if ( empty( $schedule ) ) {
                return false;
            }

        }

        return true;
    }

    /**
     * Determine whether any room has slots.
     *
     * @param int $event_id Event ID.
     *
     * @return bool
     */
    public static function has_schedule(
        $event_id
    ) {

        $rooms = self::load_rooms(
            $event_id
        );

        $schedules = self::get_schedules(
            $rooms
        );

        foreach ( $schedules as $schedule ) {

            if ( ! empty( $schedule ) ) {
                return true;
            }

        }

        return false;
    }

}
