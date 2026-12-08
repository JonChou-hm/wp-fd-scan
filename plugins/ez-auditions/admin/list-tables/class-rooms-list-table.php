<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class EZAU_Rooms_List_Table extends WP_List_Table {

    private $event_id;

    public function __construct( $event_id ) {

        $this->event_id = $event_id;

        parent::__construct(
            array(
                'singular' => 'room',
                'plural'   => 'rooms',
                'ajax'     => false,
            )
        );

    }

    public function get_columns() {

        return array(
            'name'  => 'Room',
            'stats' => 'Slot Statistics',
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
            $sortable,
        );

        $this->items = EZAU_Room::get_by_event(
            $this->event_id
        );

    }

    public function column_name(
        $item
    ) {

        $edit_url =
            admin_url(
                'admin.php?page=eza-room-edit&id=' .
                $item->id
            );

        $slots_url = admin_url(
            'admin.php?page=eza-slots&room_id=' .
            $item->id
        );

        $export_url = wp_nonce_url(

            admin_url(
                'admin.php?page=eza-rooms' .
                '&action=export-room-schedule' .
                '&room_id=' . $item->id
            ),

            'ezau_export_room_schedule_' .
            $item->id

        );

        $counts =
            EZAU_Room::get_slot_counts(
                $item->id
            );

        $details =
            sprintf(

                '<strong>%1$s</strong><br><br>This will permanently delete the room and its audition slots. Historical reservation records will be retained.<br><br><strong>This action cannot be undone.</strong>',

                esc_html(
                    $item->name
                ),

                intval(
                    $counts['total']
                ),

                intval(
                    $counts['reserved']
                )

            );

        $modal =
            EZAU_UI::confirmation_modal(

                array(

                    'id' =>

                        'eza-delete-room-' .
                        $item->id,

                    'title' =>

                        'Delete Room',

                    'message' =>

                        'Are you sure you want to permanently delete this room?',

                    'details' =>

                        $details,

                    'action' =>

                        'delete_room',

                    'nonce_action' =>

                        'ezau_delete_room',

                    'hidden_inputs' =>

                        array(

                            array(

                                'name' =>

                                    'room_id',

                                'value' =>

                                    $item->id,

                            ),

                            array(

                                'name' =>

                                    'event_id',

                                'value' =>

                                    $item->event_id,

                            ),

                        ),

                    'submit_label' =>

                        'Delete Room',

                    'submit_class' =>

                        'button button-primary eza-button-danger',

                    'return' =>

                        true,

                )

            );

        ob_start();

        ?>

        <strong>

            <?php echo esc_html(
                $item->name
            ); ?>

        </strong>

        <?php if ( ! empty( $item->description ) ) : ?>

            <div
                style="
                    margin-top:6px;
                    color:#555;
                "
            >

                <?php echo esc_html(
                    $item->description
                ); ?>

            </div>

        <?php endif; ?>

        <div class="row-actions visible">

            <span class="edit">

                <a href="<?php
                echo esc_url(
                    $edit_url
                );
                ?>">

                    Edit Room

                </a>

            </span>

            |

            <span class="delete">

                <a
                    href="#"
                    class="submitdelete"
                    data-eza-modal="eza-delete-room-<?php
                    echo esc_attr(
                        $item->id
                    );
                    ?>"
                >

                    Delete Room

                </a>

                <?php
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $modal is generated by EZAU_UI::confirmation_modal(), which escapes its dynamic values internally.
                echo $modal;
                ?>

            </span>

            |

            <span>

                <a href="<?php
                echo esc_url(
                    $export_url
                );
                ?>">

                    Export Room Schedule

                </a>

            </span>

        </div>

        <div style="margin-top:6px;">

            <a
                href="<?php echo esc_url( $slots_url ); ?>"
                class="button button-small"
                >

                Manage Room Schedule

            </a>

        </div>

        <?php

        return ob_get_clean();

    }
    
    public function column_stats( $item ) {

        $counts = EZAU_Room::get_slot_counts(
            $item->id
        );
        
        ob_start();

        ?>

        <table
            style="
                border-collapse:collapse;
                width:220px;
            "
        >

            <tr>

                <th
                    style="
                        text-align:left;
                        padding:3px 0;
                        font-weight:600;
                    "
                >
                        
                        Total Audition Slots
                    
                  
                </th>

                <td
                    style="
                        text-align:right;
                        padding:3px 0;
                    "
                >
                    <?php echo intval(
                        $counts['total']
                    ); ?>
                    
                </td>

            </tr>

            <tr>

                <th
                    style="
                        text-align:left;
                        padding:3px 0;
                        font-weight:600;
                    "
                >
                    Reserved
                </th>

                <td
                    style="
                        text-align:right;
                        padding:3px 0;
                    "
                >
                    <?php echo intval(
                        $counts['reserved']
                    ); ?>
                </td>

            </tr>

            <tr>

                <th
                    style="
                        text-align:left;
                        padding:3px 0;
                        font-weight:600;
                    "
                >
                    Available
                </th>

                <td
                    style="
                        text-align:right;
                        padding:3px 0;
                    "
                >
                    <?php echo intval(
                        $counts['available']
                    ); ?>
                </td>

            </tr>

        </table>

        <?php

        return ob_get_clean();

    }

    public function no_items() {

        esc_html_e(
            'No rooms found.',
            'ez-auditions'
        );

    }

}