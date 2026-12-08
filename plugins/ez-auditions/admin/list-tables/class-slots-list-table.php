<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH .
        'wp-admin/includes/class-wp-list-table.php';
}

class EZAU_Slots_List_Table extends WP_List_Table {

    private $room_id;

    public function __construct( $room_id ) {

        $this->room_id = $room_id;

        parent::__construct(
            array(
                'singular' => 'slot',
                'plural'   => 'slots',
                'ajax'     => false,
            )
        );

    }

    public function get_columns()
    {

        return array(
            'slot_time'        => 'Time',
            'duration_minutes' => 'Duration',
            'status'           => 'Status',
            'reservation'      => 'Reservation',
            'email'            => 'Email',
            'phone'            => 'Phone',
        );

    }

    public function prepare_items() {

        $columns = $this->get_columns();

        $this->_column_headers = array(
            $columns,
            array(),
            array(),
        );

        $this->items = EZAU_Slot::get_admin_by_room(
            $this->room_id
        );

    }

    public function column_slot_time(
        $item
    ) {

        $edit_url =
            admin_url(
                'admin.php?page=eza-slot-edit&id=' .
                $item->id
            );

        $actions =
            array();

        $actions['edit'] =
            sprintf(
                '<a href="%s">Edit Slot</a>',
                esc_url(
                    $edit_url
                )
            );

        $modal =
            EZAU_UI::confirmation_modal(

                array(

                    'id' =>

                        'eza-delete-slot-' .
                        $item->id,

                    'title' =>

                        'Delete Slot',

                    'message' =>

                        'Are you sure you want to delete this audition slot?',

                    'details' =>

                        'Historical reservation records associated with this slot will be retained. Current pending or confirmed reservations will prevent deletion.',

                    'action' =>

                        'delete_slot',

                    'nonce_action' =>

                        'ezau_delete_slot',

                    'hidden_inputs' =>

                        array(

                            array(

                                'name' =>

                                    'slot_id',

                                'value' =>

                                    $item->id,

                            ),

                            array(

                                'name' =>

                                    'room_id',

                                'value' =>

                                    $this->room_id,

                            ),

                        ),

                    'submit_label' =>

                        'Delete Slot',

                    'submit_class' =>

                        'button button-primary eza-button-danger',

                    'return' =>

                        true,

                )

            );

        $actions['delete'] =
            sprintf(

                '<a href="#" class="submitdelete" data-eza-modal="eza-delete-slot-%1$d">Delete Slot</a>%2$s',

                $item->id,

                $modal

            );

        $display =
            EZAU_Date_Time::format_slot_time(
                $item->slot_time
            );

        return sprintf(

            '%s%s',

            $display,

            $this->row_actions(
                $actions
            )

        );

    }

    public function column_duration_minutes( $item ) {

        return esc_html(
            $item->duration_minutes
        ) . ' minutes';

    }

    public function column_status(
        $item
    ) {

        ob_start();

        switch ( $item->status ) {

            case EZAU_Slot::STATUS_PENDING:

                ?>

                <span style="
                    color:#2563eb;
                    font-weight:600;
                ">
                    Pending
                </span>

                <?php

                break;

            case EZAU_Slot::STATUS_RESERVED:

                ?>

                <span style="
                    color:#b91c1c;
                    font-weight:600;
                ">
                    Reserved
                </span>

                <?php

                break;

            case EZAU_Slot::STATUS_BREAK:

                ?>

                <span style="
                    color:#d97706;
                    font-weight:600;
                ">
                    Break
                </span>

                <?php

                break;

            case EZAU_Slot::STATUS_CLOSED:

                ?>

                <span style="
                    color:#666;
                ">
                    Closed
                </span>

                <?php

                break;

            case EZAU_Slot::STATUS_AVAILABLE:

            default:

                ?>

                <span style="
                    color:#008a20;
                    font-weight:600;
                ">
                    Available
                </span>

                <?php

                break;

        }

        echo '<br>';

        if (
            EZAU_Slot::STATUS_AVAILABLE ===
            $item->status
        ) {

            $reserve_url =
                admin_url(
                    'admin.php?page=eza-reservation-new&slot_id=' .
                    $item->id
                );

            ?>

            <a
                href="<?php
                echo esc_url(
                    $reserve_url
                );
                ?>"
            >
                Create Reservation
            </a>

            <?php

        } elseif (

            in_array(

                $item->status,

                array(

                    EZAU_Slot::STATUS_RESERVED,

                    EZAU_Slot::STATUS_PENDING,

                ),

                true

            ) &&

            ! empty(
                $item->reservation_id
            )

        ) {

            $reservation_url =
                admin_url(
                    'admin.php?page=eza-reservation-edit&id=' .
                    $item->reservation_id
                );

            ?>

            <?php

            if ( EZAU_Slot::STATUS_PENDING === $item->status ) {

                ?>

                <a
                    href="#"
                    data-eza-modal="eza-confirm-reservation-<?php
                    echo esc_attr(
                        $item->reservation_id
                    );
                    ?>"
                >
                    Confirm
                </a>

                |

                <?php

            }

            ?>

            <a
                href="<?php
                echo esc_url(
                    $reservation_url
                );
                ?>"
            >
                Edit
            </a>

            |

            <a
                href="#"
                data-eza-modal="eza-cancel-reservation-<?php
                echo esc_attr(
                    $item->reservation_id
                );
                ?>"
            >
                Cancel
            </a>

            <?php

        }

        return ob_get_clean();

    }
    
    public function column_reservation(
        $item
    ) {

        if (

            $item->status !==
                EZAU_Slot::STATUS_RESERVED &&

            $item->status !==
                EZAU_Slot::STATUS_PENDING

        ) {

            return '&mdash;';

        }

        $reservation =
            EZAU_Reservation::get_by_slot(
                $item->id
            );

        if ( ! $reservation ) {

            return '&mdash;';

        }

        $url =
            admin_url(
                'admin.php?page=eza-reservation-edit&id=' .
                $reservation->id
            );

        return sprintf(

            '<a href="%s">%s</a>',

            esc_url(
                $url
            ),

            esc_html(
                $item->reserved_by
            )

        );

    }
    
    public function column_email(
        $item
    ) {

        if (

            $item->status !==
                EZAU_Slot::STATUS_RESERVED &&

            $item->status !==
                EZAU_Slot::STATUS_PENDING

        ) {

            return '&mdash;';

        }

        if (
            empty(
                $item->email
            )
        ) {

            return '&mdash;';

        }

        return sprintf(

            '<a href="mailto:%s">%s</a>',

            esc_attr(
                $item->email
            ),

            esc_html(
                $item->email
            )

        );

    }

    public function column_phone(
        $item
    ) {

        if (

            $item->status !==
                EZAU_Slot::STATUS_RESERVED &&

            $item->status !==
                EZAU_Slot::STATUS_PENDING

        ) {

            return '&mdash;';

        }

        if (
            empty(
                $item->phone
            )
        ) {

            return '&mdash;';

        }

        return esc_html(

            EZAU_Reservation::format_phone(

                $item->phone

            )

        );

    }
    
    public function column_default(
        $item,
        $column_name
        ) {

        return isset( $item->$column_name )
            ? esc_html(
                $item->$column_name
            )
            : '';

    }
    
    public function display_rows() {

        $last_date = '';

        foreach ( $this->items as $item ) {

            $slot_timestamp = EZAU_Date_Time::timestamp(
                $item->slot_time
            );

            if ( false === $slot_timestamp ) {

                continue;

            }

            $current_date = wp_date(
                'Y-m-d',
                $slot_timestamp
            );

            if ( $current_date !== $last_date ) {

                ?>

                <tr class="eza-slot-date-divider">

                    <td colspan="<?php
                    echo esc_attr(
                        count(
                            $this->get_columns()
                        )
                    );
                    ?>">

                        <?php

                        echo esc_html(

                            wp_date(
                                'l, F j, Y',
                                $slot_timestamp
                            )

                        );

                        ?>

                    </td>

                </tr>

                <?php

                $last_date = $current_date;

            }

            $this->single_row(
                $item
            );

        }

    }
    
    public function single_row(
        $item
    ) {

        $style = '';

        switch ( $item->status ) {

            case EZAU_Slot::STATUS_PENDING:

                $style =
                    'background-color: #eef5ff;';

                break;

            case EZAU_Slot::STATUS_RESERVED:

                $style =
                    'background-color: #eef8ff;';

                break;

            case EZAU_Slot::STATUS_BREAK:

                $style =
                    'background-color: #fff8e5;';

                break;

            case EZAU_Slot::STATUS_CLOSED:

                $style =
                    'background-color: #f5f5f5;';

                break;

        }

        echo '<tr style="' .
            esc_attr(
                $style
            ) .
            '">';

        $this->single_row_columns(
            $item
        );

        echo '</tr>';

    }

    public function no_items() {

        esc_html_e(
            'No slots found.',
            'ez-auditions'
        );

    }
    
}