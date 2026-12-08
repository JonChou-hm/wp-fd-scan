<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
$event_id = isset( $_GET['event_id'] )
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    ? intval( wp_unslash( $_GET['event_id'] ) )
    : 0;

$event = EZAU_Event::get(
    $event_id
);

$rooms = EZAU_Room::get_by_event(
    $event_id
);

$form_data = EZAU_Form_State::get(
    'room_new'
);

EZAU_UI::page_header(
    'Setup Assistant'
);

?>

<div class="eza-setup-intro">

    <p class="eza-setup-progress">

        <strong>

            Step <?php
            echo esc_html(
                $assistant->get_step_number()
            );
            ?>

            of

            <?php
            echo esc_html(
                $assistant->get_total_steps()
            );
            ?>

        </strong>

    </p>

    <h2>

        <?php
        echo esc_html(
            $assistant->get_step_title()
        );
        ?>

    </h2>

    <p>

        <?php
        echo esc_html(
            $assistant->get_step_intro()
        );
        ?>

    </p>

    <hr>
    
    <?php

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        if ( isset( $_GET['message'] ) ) {

            switch (
                sanitize_key(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                        $_GET['message']
                    )
                )
            ) {

                case 'room-added':

                    EZAU_UI::notice_success(
                        'Room added successfully. You can add another room or continue to the next step.'
                    );

                    break;

                case 'room-deleted':

                    EZAU_UI::notice_success(
                        'Room deleted successfully.'
                    );

                    break;

                case 'room-delete-blocked':

                    EZAU_UI::notice_error(
                        'This room cannot be deleted because it has current pending or confirmed reservations. Cancel or allow those reservations to expire before deleting the room.'
                    );

                    break;

            }

        }

    ?>

    <p>

        Your organization may only need a single room for auditions,
        but you can add as many as necessary.

    </p>

    <form id="eza-room-form" method="post">

        <?php
        wp_nonce_field(
            'ezau_setup_room',
            'ezau_nonce'
        );
        ?>

        <input
            type="hidden"
            name="event_id"
            value="<?php
                echo esc_attr(
                    $event_id
                );
            ?>"
        >

        <input
            type="hidden"
            name="ezau_setup_assistant"
            value="1"
        >
        
        <input
            type="hidden"
            name="ezau_setup_action"
            value="room"
        >

            <?php

            require
                EZAU_PLUGIN_DIR .
                'admin/views/forms/room.php';

            EZAU_UI::action_bar(

                array(

                    'label' => 'Add Room',

                    'style' => 'secondary',

                ),

                array()

            );

         ?>

    </form>

    

    <hr>

    <h3>

        Rooms Added

    </h3>

    <?php

    if ( empty( $rooms ) ) {

        ?>

        <p>

            <em>

                No rooms have been added yet.

            </em>

        </p>

        <?php

    } else {

        ?>

        <table class="widefat striped">

            <tbody>

                <?php

                foreach ( $rooms as $room ) {

                    ?>

                    <tr>

                        <td>

                            ✅

                            <?php
                            echo esc_html(
                                $room->name
                            );
                            ?>

                        </td>

                    <td
                        style="
                            width:80px;
                            text-align:right;
                        "
                    >

                        <a
                            href="#"
                            class="delete"
                            data-eza-modal="eza-delete-room-<?php
                            echo esc_attr(
                                $room->id
                            );
                            ?>"
                        >

                            Delete

                        </a>

                    </td>

                        <?php

                        $room_id = absint( $room->id );

                        $room_name = sanitize_text_field( $room->name );

                        $event_id = absint( $event_id );

                        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- EZAU_UI::confirmation_modal() returns complete generated form HTML and escapes its dynamic values internally.
                        echo EZAU_UI::confirmation_modal(

                                array(

                                    'id' =>
    
                                        'eza-delete-room-' .
                                        $room_id,
    
                                    'title' =>
    
                                        'Delete Room',
    
                                    'message' =>
    
                                        'Are you sure you want to permanently delete this room?',
    
                                    'object' =>
    
                                        $room_name,
    
                                    'details' =>
    
                                        '<p><strong>This will also permanently delete:</strong></p>' .
    
                                        '<ul>' .
    
                                            '<li>Any and all audition slots</li>' .
                                            '<li>Historical reservation records will be retained</li>' .
    
                                        '</ul>' .
    
                                        '<p><strong>This action cannot be undone.</strong></p>',
    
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
    
                                                    $room_id,
    
                                            ),
    
                                            array(
    
                                                'name' =>
    
                                                    'event_id',
    
                                                'value' =>
    
                                                    $event_id,
    
                                            ),
    
                                            array(
    
                                                'name' =>
    
                                                    'setup_assistant',
    
                                                'value' =>
    
                                                    '1',
    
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

                        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

                        ?>

                    </tr>

                    <?php

                }

                ?>

            </tbody>

        </table>

        <?php

    }

    ?>

    <?php

    EZAU_UI::action_bar(

        array(

            'label'    => 'Continue to Slot Setup',

            'disabled' => empty( $rooms ),

            'url' => admin_url(
                'admin.php?page=eza-setup-assistant'
                . '&step=slots'
                . '&event_id=' . $event_id
            ),

        ),

        array(

            array(

                'label' => 'Back to Event Details',

                'url' => admin_url(
                    'admin.php?page=eza-setup-assistant'
                    . '&step=event'
                    . '&event_id=' . $event_id
                ),

            ),

        )

    );

    ?>

</div>
