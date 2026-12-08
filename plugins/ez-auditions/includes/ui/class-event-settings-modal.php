<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Event_Settings_Modal {

    /**
     * Render the Event Settings modal.
     *
     * @param object $event Event object.
     */
    public static function render(
        $event
    ) {

        if ( ! $event ) {

            return;

        }

        $settings =
            EZAU_Event_Settings::get(
                $event->id
            );

        EZAU_UI::modal_start(
            'eza-event-settings-modal',
            'Event Settings'
        );

        ?>

        <form method="post">

            <?php

            wp_nonce_field(
                'ezau_update_event_settings',
                'ezau_nonce'
            );

            ?>

            <input
                type="hidden"
                name="ezau_action"
                value="update_event_settings"
            >

            <input
                type="hidden"
                name="event_id"
                value="<?php
                    echo esc_attr(
                        $event->id
                    );
                ?>"
            >

            <h3>

                Public Display

            </h3>

            <p>

                <label>

                    <input
                        type="checkbox"
                        name="show_event_title"
                        value="1"
                        <?php checked(
                            $settings->show_event_title
                        ); ?>
                    >

                    Show Event Title

                    <?php

                    EZAU_UI::help_tip(
                        'If enabled, the Event Title will display publicly on the Reservation Page of your site. Leave disabled when the WordPress page title already provides the event title.'
                    );

                    ?>

                </label>

            </p>

            <p>

                <label>

                    <input
                        type="checkbox"
                        name="show_description"
                        value="1"
                        <?php checked(
                            $settings->show_description
                        ); ?>
                    >

                    Show Event Description
                    
                        <?php

                        EZAU_UI::help_tip(
                            'If enabled, the Event Description will display publicly on the Reservation Page of your site.'
                        );

                        ?>

                </label>

            </p>

            <p>

                <label>

                    <input
                        type="checkbox"
                        name="show_room_names"
                        value="1"
                        <?php checked(
                            $settings->show_room_names
                        ); ?>
                    >

                    Show Room Name
                    
                        <?php

                        EZAU_UI::help_tip(
                            'If enabled, the Room Name(s) will display publicly on the Reservation Page of your site.'
                        );

                        ?>

                </label>

            </p>

            <p>

                <label>

                    <input
                        type="checkbox"
                        name="show_reserved_names"
                        value="1"
                        <?php checked(
                            $settings->show_reserved_names
                        ); ?>
                    >

                    Show auditioner names
                    
                        <?php

                        EZAU_UI::help_tip(
                            'If enabled, auditioners\' names who have confirmed audition times will be publicly displayed on the Reservation Page of your site for other visitors to see.'
                        );

                        ?>

                </label>

            </p>

            <hr>

            <h3>

                Reservation Form

            </h3>

            <p>

                <label>

                    <input
                        type="checkbox"
                        name="show_phone"
                        value="1"
                        <?php checked(
                            $settings->show_phone
                        ); ?>
                        id="eza-show-phone"
                    >

                    Show Phone field
                    
                        <?php

                        EZAU_UI::help_tip(
                            'If enabled, auditioners will be prompted to enter a phone number when reserving an audition slot on the Reservation Page of your site. The phone number will not be publicly displayed for others to see. It will only be displayed here in Wordpress Admin.'
                        );

                        ?>

                </label>

            </p>

            <p
                style="
                    margin-left: 25px;
                "
            >

                <label>

                    <input
                        type="checkbox"
                        name="require_phone"
                        value="1"
                        <?php checked(
                            $settings->require_phone
                        ); ?>
                        id="eza-require-phone"
                    >

                    Require Phone
                    
                        <?php

                        EZAU_UI::help_tip(
                            'If enabled, auditioners will be required to enter a phone number in order to reserve an audition time on the Reservation Page of your site. The phone number will not be displayed for others to see. It will only be displayed here in Wordpress Admin.'
                        );

                        ?>

                </label>

            </p>

            <p>

                <label>

                    <input
                        type="checkbox"
                        name="show_notes"
                        value="1"
                        <?php checked(
                            $settings->show_notes
                        ); ?>
                    >

                    Show Notes field
                    
                        <?php

                        EZAU_UI::help_tip(
                            'If enabled, auditioners will be prompted (but not required) to enter notes when reserving an audition slot on the Reservation Page of your site. The notes will not be publicly displayed for others to see. They will only be displayed here in Wordpress Admin.'
                        );

                        ?>

                </label>

            </p>

            <hr>
            <h3>

                Reservation Rules

            </h3>

            <p>

                <label>

                    <input
                        type="checkbox"
                        name="require_email_verification"
                        value="1"
                        <?php checked(
                            $settings->require_email_verification
                        ); ?>
                    >

                    Require email verification before
                    confirming a reservation
                    
                        <?php

                        EZAU_UI::help_tip(
                            'If enabled, auditioners who request an audition time slot will be required to verify their email address before the reservation is confirmed. An email will be sent to the address entered, and they must click a link in the email to confirm and hold the audition slot.'
                        );

                        ?>


                </label>

            </p>

            <p>

                <label>

                    <input
                        type="checkbox"
                        name="allow_cancellation"
                        value="1"
                        <?php checked(
                            $settings->allow_cancellation
                        ); ?>
                    >

                    Allow auditioners to cancel their
                    reservation
                    
                        <?php

                        EZAU_UI::help_tip(
                            'If enabled, a cancellation link will be included in the confirmation email sent to the auditioner.'
                        );

                        ?>

                </label>

            </p>

            <div class="eza-modal-footer">

                <button
                    type="button"
                    class="button eza-modal-cancel"
                >

                    Cancel

                </button>

                <button
                    type="submit"
                    class="button button-primary"
                >

                    Save Settings

                </button>

            </div>

        </form>

        <?php

        EZAU_UI::modal_end();

    }

}