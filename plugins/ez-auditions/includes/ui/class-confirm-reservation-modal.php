<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Confirm Reservation modal.
 */
class EZAU_Confirm_Reservation_Modal {

    /**
     * Render the modal for a pending reservation.
     *
     * @param object $slot Slot row.
     */
    public static function render(
        $slot
    ) {

        if (
            empty( $slot->reservation_id ) ||
            EZAU_Slot::STATUS_PENDING !== $slot->status
        ) {

            return;

        }

        $reservation =
            EZAU_Reservation::get(
                $slot->reservation_id
            );

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        if ( ! $reservation || ! $room ) {

            return;

        }

        ob_start();

        ?>

        <strong>

            <?php

            echo esc_html(

                trim(

                    $reservation->first_name .
                    ' ' .
                    $reservation->last_name

                )

            );

            ?>

        </strong>

        <br>

        <?php

        echo esc_html(

            wp_date(

                get_option(
                    'date_format'
                ),

                EZAU_Date_Time::timestamp(
                    $slot->slot_time
                )

            )

        );

        ?>

        &nbsp;&bull;&nbsp;

        <?php

        echo esc_html(

            wp_date(

                get_option(
                    'time_format'
                ),

                EZAU_Date_Time::timestamp(
                    $slot->slot_time
                )

            )

        );

        ?>

        &nbsp;&bull;&nbsp;

        <?php

        echo esc_html(
            $room->name
        );

        $details =
            ob_get_clean();

        $has_valid_email =
            ! empty( $reservation->email ) &&
            is_email( $reservation->email );

        ob_start();

        ?>

        <p>

            <label>

                <input
                    type="checkbox"
                    name="send_email"
                    value="1"
                    <?php checked( $has_valid_email ); ?>
                    <?php disabled( ! $has_valid_email ); ?>
                >

                Send confirmation email to auditioner

                <?php

                EZAU_UI::help_tip(
                    $has_valid_email
                        ? 'If checked, the auditioner will receive the normal reservation confirmation email.'
                        : 'No valid email address is available for this reservation, so a confirmation email cannot be sent.'
                );

                ?>

            </label>

        </p>

        <?php

        $fields =
            ob_get_clean();

        EZAU_UI::confirmation_modal(

            array(

                'id' =>

                    'eza-confirm-reservation-' .
                    $reservation->id,

                'title' =>

                    'Confirm Reservation',

                'message' =>

                    'Are you sure you want to manually confirm this reservation?',

                'details' =>

                    $details,

                'fields' =>

                    $fields,

                'action' =>

                    'admin_manual_confirm_reservation',

                'nonce_action' =>

                    'ezau_manual_confirm_reservation',

                'hidden_inputs' =>

                    array(

                        array(

                            'name' =>

                                'reservation_id',

                            'value' =>

                                $reservation->id,

                        ),

                    ),

                'cancel_label' =>

                    'Keep Pending',

                'submit_label' =>

                    'Confirm Reservation',

            )

        );

    }

}
