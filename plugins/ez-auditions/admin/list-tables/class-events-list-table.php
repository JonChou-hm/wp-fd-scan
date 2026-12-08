<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class EZAU_Events_List_Table extends WP_List_Table {

    public function __construct() {

        parent::__construct(
            array(
                'singular' => 'event',
                'plural'   => 'events',
                'ajax'     => false,
            )
        );

    }

    public function get_columns() {

        return array(

            'title'         => 'Event',

            'slot_stats'    => 'Slot Statistics',

            'status'        => 'Status',

            'health'        => 'Health',

            'signup_open'   => 'Reservations Open',

            'signup_close'  => 'Reservations Close',

        );

    }
    
    public function get_sortable_columns() {

    	return array();

	}

    public function prepare_items() {

    	$columns  = $this->get_columns();
    	$hidden   = array();
    	$sortable = $this->get_sortable_columns();

    	$this->_column_headers = array(
        	$columns,
        	$hidden,
        	$sortable
    	);

    	$this->items = EZAU_Event::get_all();

	}
    
    public function column_title(
        $item
    ) {

        $edit_url = admin_url(
            'admin.php?page=eza-event-edit&id=' .
            $item->id
        );

        $schedule_url = admin_url(
            'admin.php?page=eza-rooms&event_id=' .
            $item->id
        );

        $export_url = wp_nonce_url(

            admin_url(
                'admin.php?page=eza-events' .
                '&action=export-event-schedule' .
                '&event_id=' . $item->id
            ),

            'ezau_export_event_schedule_' .
            $item->id

        );

        $actions = array(

            'edit' => sprintf(

                '<a href="%s">Edit</a>',

                esc_url(
                    $edit_url
                )

            ),

        );

        $details =
            '<p><strong>The following will be permanently deleted:</strong></p>' .

            '<ul>' .

                '<li>Event</li>' .
                '<li>Any and all audition rooms</li>' .
                '<li>Any and all audition time slots</li>' .

            '</ul>' .

            '<p><strong>This action cannot be undone.</strong></p>';


        if ( ! empty( $item->public_page_id ) ) {

            $details = $details .

                '<p><b>Note: </b>The associated Reservation Page will not be deleted. It will remain in WordPress but will no longer be linked with this event. If any reservation history exists, it will be retained as well.</p>';

        }

        $modal =
            EZAU_UI::confirmation_modal(

                array(

                    'id' =>

                        'eza-delete-event-' .
                        $item->id,

                    'title' =>

                        'Delete Event',

                    'message' =>

                        'Are you sure you want to permanently delete this event?',

                    'object' =>

                        $item->title,

                    'details' =>

                        $details,

                    'action' =>

                        'delete_event',

                    'nonce_action' =>

                        'ezau_delete_event',

                    'hidden_inputs' =>

                        array(

                            array(

                                'name' =>

                                    'event_id',

                                'value' =>

                                    $item->id,

                            ),

                        ),

                    'submit_label' =>

                        'Delete Event',

                    'submit_class' =>

                        'button button-primary eza-button-danger',

                    'return' =>

                        true,

                )

            );

        $actions['delete'] = sprintf(

            '<a href="#" class="submitdelete" data-eza-modal="eza-delete-event-%1$d">Delete</a>%2$s',

            $item->id,

            $modal

        );

        $actions['export'] = sprintf(

            '<a href="%s">Export</a>',

            esc_url(
                $export_url
            )

        );

        $schedule_button = sprintf(

            '<div style="margin-top:6px;"><a href="%s" class="button button-small">Manage Schedule</a></div>',

            esc_url(
                $schedule_url
            )

        );

        /*
         * Determine whether the Reservation Page is published.
         */
        $reservation_page_url = '';

        if ( ! empty( $item->public_page_id ) ) {

            $page_status =
                get_post_status(
                    $item->public_page_id
                );

            if ( 'publish' === $page_status ) {

                $reservation_page_url =
                    get_permalink(
                        $item->public_page_id
                    );

            }

        }

        /*
         * Event title.
         */
        if ( ! empty( $reservation_page_url ) ) {

            $title = sprintf(

                '<strong><a href="%1$s" target="_blank" title="View Reservation Page">%2$s <span class="dashicons dashicons-external" aria-hidden="true"></span></a></strong>',

                esc_url(
                    $reservation_page_url
                ),

                esc_html(
                    $item->title
                )

            );

        } else {

            $title = sprintf(

                '<strong>%s</strong>',

                esc_html(
                    $item->title
                )

            );

        }

        return sprintf(

            '%1$s%2$s%3$s',

            $title,

            $this->row_actions(
                $actions
            ),

            $schedule_button

        );

    }

    public function column_default(
        $item,
        $column_name
    ) {

        switch ( $column_name ) {

            case 'title':

                return esc_html(
                    $item->title
                );

            case 'slot_stats':

                $rooms =
                    EZAU_Room::get_by_event(
                        $item->id
                    );

                $total_slots = 0;
                $reserved_slots = 0;

                foreach (
                    $rooms as $room
                ) {

                    $counts =
                        EZAU_Room::get_slot_counts(
                            $room->id
                        );

                    $total_slots +=
                        intval(
                            $counts['total']
                        );

                    $reserved_slots +=
                        intval(
                            $counts['reserved']
                        );

                }

                $available_slots =
                    $total_slots -
                    $reserved_slots;

                ob_start();

                ?>

                <div>

                    <div>

                        <strong>Total:</strong>

                        <?php

                        echo intval(
                            $total_slots
                        );

                        ?>

                    </div>

                    <div>

                        <strong>Reserved:</strong>

                        <?php

                        echo intval(
                            $reserved_slots
                        );

                        ?>

                    </div>

                    <div>

                        <strong>Available:</strong>

                        <?php

                        echo intval(
                            $available_slots
                        );

                        ?>

                    </div>

                </div>

                <?php

                return ob_get_clean();

            case 'status':

                return esc_html(
                    ucfirst(
                        $item->status
                    )
                );
                
            case 'health':

                $health =
                    EZAU_Event_Health::get(
                        $item
                    );

                ob_start();

                ?>

                <span
                    class="eza-health-badge eza-health-badge--<?php
                    echo esc_attr(
                        $health['summary']['status']
                    );
                    ?>"
                >

                    <?php

                    echo esc_html(

                        'success' ===
                        $health['summary']['status']

                            ? 'Healthy'

                            : 'Needs Attention'

                    );

                    ?>

                </span>

                <?php

                if (
                    'success' !==
                    $health['summary']['status']
                ) {

                    $failed =
                        EZAU_Event_Health::get_failed_components(
                            $item
                        );

                    $parts =
                        array();

                    foreach (
                        $failed as $component
                    ) {

                        $parts[] =

                            '<strong>' .

                            esc_html(
                                $component['heading']
                            ) .

                            '</strong><br>' .

                            esc_html(
                                $component['message']
                            );

                    }

                    $help =
                        implode(
                            '<br><br>',
                            $parts
                        );

                    EZAU_UI::help_tip(
                        $help
                    );

                }

                return ob_get_clean();

            case 'signup_open':

                if (
                    $item->status !== EZAU_Event::STATUS_OPEN
                ) {

                    return '&mdash;';

                }

                if ( empty( $item->signup_open ) ) {

                    return 'Immediately';

                }

                $timestamp = EZAU_Date_Time::timestamp(
                    $item->signup_open
                );

                return false === $timestamp
                    ? '&mdash;'
                    : esc_html(
                        wp_date(
                            get_option( 'date_format' ) .
                            ' ' .
                            get_option( 'time_format' ),
                            $timestamp
                        )
                    );

            case 'signup_close':

                if (
                    $item->status !== EZAU_Event::STATUS_OPEN
                ) {

                    return '&mdash;';

                }

                if ( empty( $item->signup_close ) ) {

                    return 'Until Closed';

                }

                $timestamp = EZAU_Date_Time::timestamp(
                    $item->signup_close
                );

                return false === $timestamp
                    ? '&mdash;'
                    : esc_html(
                        wp_date(
                            get_option( 'date_format' ) .
                            ' ' .
                            get_option( 'time_format' ),
                            $timestamp
                        )
                    );
                
            default:

                return '&mdash;';

        }

    }

    public function no_items() {

        esc_html_e(
            'No audition events found.',
            'ez-auditions'
        );

    }

}

