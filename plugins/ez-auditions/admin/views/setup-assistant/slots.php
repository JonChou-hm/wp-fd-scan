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
    'generate_slots'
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


    
    <?php
    
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        if ( isset( $_GET['ezau_error'] ) ) {

            EZAU_UI::notice_error(
                sanitize_text_field(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                        $_GET['ezau_error']
                    )
                )
            );
        
        }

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

                case 'slots-generated':

                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                    $generated_count = isset( $_GET['count'] )
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                        ? intval( $_GET['count'] )
                        : 0;

                    EZAU_UI::notice_success(
                        sprintf(
                            '%d audition slot%s generated successfully.',
                            $generated_count,
                            1 === $generated_count ? '' : 's'
                        )
                    );

                    break;

                case 'slots-deleted':

                    EZAU_UI::notice_success(
                        'Audition slots deleted successfully.'
                    );

                    break;

                case 'slots-delete-blocked':

                    EZAU_UI::notice_error(
                        'These slots cannot be deleted because one or more have current pending or confirmed reservations. Cancel or allow those reservations to expire before deleting the slots.'
                    );

                    break;

            }

        }

    ?>

    <form method="post">

        <?php
        wp_nonce_field(
            'ezau_setup_generate_slots',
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
            value="generate_slots"
        >

        <?php

        if ( count( $rooms ) === 1 ) {

            ?>

            <input
                type="hidden"
                name="room_id"
                value="<?php
                echo esc_attr(
                    $rooms[0]->id
                );
                ?>"
            >

            <p>

                <strong>

                    Generating slots for:

                </strong>

                <?php
                echo esc_html(
                    $rooms[0]->name
                );
                ?>

            </p>

            <?php

        } else {

            ?>

            <table class="form-table">

                <tr>

                    <th>

                        <label for="room_id">

                            Room

                        </label>

                    </th>

                    <td>

                        <select
                            id="room_id"
                            name="room_id"
                        >

                            <?php

                            $selected_room_id = intval(
                                $form_data['room_id'] ?? 0
                            );

                            if (
                                $selected_room_id &&
                                EZAU_Slot::get_available_count_by_room(
                                    $selected_room_id
                                ) > 0
                            ) {

                                $selected_room_id = 0;

                            }

                            if ( ! $selected_room_id ) {

                                foreach ( $rooms as $candidate ) {

                                    if (
                                        EZAU_Slot::get_available_count_by_room(
                                            $candidate->id
                                        ) === 0
                                    ) {

                                        $selected_room_id = $candidate->id;

                                        break;

                                    }

                                }

                                if (
                                    ! $selected_room_id &&
                                    ! empty( $rooms )
                                ) {

                                    $selected_room_id = $rooms[0]->id;

                                }

                            }

                            foreach ( $rooms as $room ) {

                                ?>

                                <option
                                    value="<?php
                                    echo esc_attr(
                                        $room->id
                                    );
                                    ?>"
                                    <?php
                                    selected(
                                        $selected_room_id,
                                        $room->id
                                    );
                                    ?>
                                >

                                    <?php
                                    echo esc_html(
                                        $room->name
                                    );
                                    ?>

                                </option>

                                <?php

                            }

                            ?>

                        </select>
                    </td>

                </tr>

            </table>

            <?php

        }

        ?>

        <table class="form-table">

            <tr>

                <th>

                    <label for="slot_date">

                        Date

                    </label>

                </th>

                <td>

                    <input
                        type="date"
                        id="slot_date"
                        name="slot_date"
                        value="<?php
                        echo esc_attr(
                            $form_data['slot_date']
                                ?? ''
                        );
                        ?>"
                        required
                    >

                </td>

            </tr>

            <tr>

                <th>

                    <label for="start_time">

                        Start Time
                        
                        <?php

                        EZAU_UI::help_tip(
                            'The start time for auditions on the date above'
                        );

                        ?>

                    </label>

                </th>

                <td>

                    <?php

                    EZAU_Form_Helpers::time_dropdown(
                        'start_time',
                        $form_data['start_time'] ?? '12:00',
                        array(
                            'id'       => 'start_time',
                            'required' => true,
                        )
                    );

                    ?>

                </td>

            </tr>

            <tr>

                <th>

                    <label for="end_time">

                        End Time
                        
                        <?php

                        EZAU_UI::help_tip(
                            'The end time for auditions on the date above'
                        );

                        ?>

                    </label>

                </th>

                <td>
                    
                    <?php

                    EZAU_Form_Helpers::time_dropdown(
                        'end_time',
                        $form_data['end_time'] ?? '13:00',
                        array(
                            'id'       => 'end_time',
                            'required' => true,
                        )
                    );

                    ?>

                </td>

            </tr>

            <tr>

                <th>

                    <label for="duration">

                        Slot Length
                        
                        <?php

                        EZAU_UI::help_tip(
                            'The length (in minutes) that each audition slot should be'
                        );

                        ?>

                    </label>

                </th>

                <td>

                    <input
                        type="number"
                        id="duration"
                        name="duration"
                        value="<?php
                        echo esc_attr(
                            $form_data['duration']
                                ?? 10
                        );
                        ?>"
                        min="1"
                    >

                </td>

            </tr>

        </table>

        <details>

            <summary>

                Advanced Options

            </summary>

            <table class="form-table">

                <tr>

                    <th>

                        <label for="break_every">

                            Break Every
                            
                            <?php

                            EZAU_UI::help_tip(
                                'Use this field if you want to specify a break after a certain number of audition slots. Leave it at 0 for no breaks.'
                            );

                            ?>

                        </label>

                    </th>

                    <td>

                        <input
                            type="number"
                            id="break_every"
                            name="break_every"
                            value="<?php
                            echo esc_attr(
                                $form_data['break_every']
                                    ?? 0
                            );
                            ?>"
                            min="0"
                        >

                    </td>

                </tr>

                <tr>

                    <th>

                        <label for="break_length">

                            Break Length
                            
                            <?php

                            EZAU_UI::help_tip(
                                'Use this field to specify how long you want each break to be (in minutes).'
                            );

                            ?>

                        </label>

                    </th>

                    <td>

                        <input
                            type="number"
                            id="break_length"
                            name="break_length"
                            value="<?php
                            echo esc_attr(
                                $form_data['break_length']
                                    ?? 10
                            );
                            ?>"
                            min="1"
                        >

                    </td>

                </tr>

            </table>

        </details>
        
        <?php

            EZAU_UI::action_bar(
                array(
                    'label' => 'Generate Slots',
                    'style' => 'secondary',
                )
            );

        ?>

    </form>
    
    <hr>

<h3>Audition Schedule</h3>

<?php

$all_rooms_ready = EZAU_UI::all_rooms_ready(
    $event_id
);

EZAU_UI::schedule_summary(
    $event_id,
    array(
        'show_delete_buttons' => true,
        'show_totals'          => true,
        'show_room_headings'   => true,
    )
);

if ( $all_rooms_ready ) {

    EZAU_UI::notice_success(
        'All rooms are ready for auditions.'
    );

}
        EZAU_UI::action_bar(
            array(
                'label'    => 'Continue to Reservation Page Setup',
                'url'      => admin_url(
                    'admin.php?page=eza-setup-assistant'
                    . '&step=reservation-page'
                    . '&event_id=' . $event_id
                ),
                'disabled' => ! $all_rooms_ready,
            ),
            array(
                array(
                    'label' => 'Back to Room Setup',
                    'url'   => admin_url(
                        'admin.php?page=eza-setup-assistant'
                        . '&step=rooms'
                        . '&event_id=' . $event_id
                    ),
                ),
            )
        );
        ?>

    </form>

</div>


<?php

EZAU_Form_Helpers::render_slot_preview_script();