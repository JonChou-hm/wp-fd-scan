<?php

if ( ! defined( 'ABSPATH' ) ) {

    exit;

}

if ( ! isset( $show_public_page ) ) {

    $show_public_page = false;

}

$fields_enabled =
    (
        $form_data['status']
            ?? EZAU_Event::STATUS_DRAFT
    ) === EZAU_Event::STATUS_OPEN;

?>

        <table class="form-table">

            <tr>

                <th scope="row">

                    <label for="title">

                        Event Title

                    </label>

                </th>

                <td>

                    <input
                        type="text"
                        id="title"
                        name="title"
                        class="regular-text"
                        value="<?php echo esc_attr(
                            $form_data['title'] ?? ''
                        ); ?>"
                        required
                    >

                </td>

            </tr>

            <tr>

                <th scope="row">

                    <label for="location">

                        Location

                        <?php

                        EZAU_UI::help_tip(
                            'This field would typically be used to specify the building in which auditions will take place. You will specify a room or rooms in the next step.'
                        );

                        ?>

                    </label>

                </th>

                <td>

                    <input
                        type="text"
                        id="location"
                        name="location"
                        class="regular-text"
                        value="<?php echo esc_attr(
                            $form_data['location'] ?? ''
                        ); ?>"
                    >

                </td>

            </tr>

            <tr>

                <th scope="row">

                    <label for="description">

                        Description

                        <?php

                        EZAU_UI::help_tip(
                            'If enabled in Event Settings, this description will appear on the Public Reservation Page where auditioners reserve audition time slots. You may want to include details like the address, special instructions for auditioners, etc.'
                        );

                        ?>

                    </label>

                </th>

                <td>

                    <textarea
                        id="description"
                        name="description"
                        rows="4"
                        cols="60"
                    ><?php echo esc_textarea(
                        $form_data['description'] ?? ''
                    ); ?></textarea>

                </td>

            </tr>

            <tr>

                <th scope="row">

                    <label for="status">

                        Reservation Status

                        <?php

                        EZAU_UI::help_tip(
                            '<strong>Draft</strong>You can continue building your event and auditioners will not yet be able to reserve an audition time slot.<br><br><strong>Open</strong>Reservations are allowed according to the Reservations Open and Close dates you specify below.<br><br><strong>Closed</strong>No new reservations are allowed.'
                        );

                        ?>

                    </label>

                </th>

                <td>

                    <select
                        id="status"
                        name="status"
                    >

                        <option
                            value="<?php echo esc_attr(
                                EZAU_Event::STATUS_DRAFT
                            ); ?>"
                            <?php selected(
                                $form_data['status']
                                    ?? EZAU_Event::STATUS_DRAFT,
                                EZAU_Event::STATUS_DRAFT
                            ); ?>
                        >

                            Draft

                        </option>

                        <option
                            value="<?php echo esc_attr(
                                EZAU_Event::STATUS_OPEN
                            ); ?>"
                            <?php selected(
                                $form_data['status']
                                    ?? '',
                                EZAU_Event::STATUS_OPEN
                            ); ?>
                        >

                            Open

                        </option>

                        <option
                            value="<?php echo esc_attr(
                                EZAU_Event::STATUS_CLOSED
                            ); ?>"
                            <?php selected(
                                $form_data['status']
                                    ?? '',
                                EZAU_Event::STATUS_CLOSED
                            ); ?>
                        >

                            Closed

                        </option>

                    </select>

                </td>

            </tr>

            <tr>

                <th scope="row">

                    <label for="signup_open">

                        Reservations Open

                        <?php

                        EZAU_UI::help_tip(
                            'Set the date/time when you want auditioners to be able to reserve audition time slots. Or leave the date blank if reservations should begin as soon as the Event Status is set to Open.'
                        );

                        ?>

                    </label>

                </th>

                <td>

                    <?php

                    EZAU_Form_Helpers::date_time_field(

                        'signup_open',

                        $form_data['signup_open'] ?? '',

                        array(

                            'disabled' => ! $fields_enabled,

                        )

                    );

                    ?>

                </td>

            </tr>

            <tr>

                <th scope="row">

                    <label for="signup_close">

                        Reservations Close

                        <?php

                        EZAU_UI::help_tip(
                            'Set the date/time when you want reservations to close, preventing auditioners from making further changes. Or leave the date blank if reservations should be allowed until you manually set the Event Status to Closed.'
                        );

                        ?>

                    </label>

                </th>

                <td>

                    <?php

                    EZAU_Form_Helpers::date_time_field(

                        'signup_close',

                        $form_data['signup_close'] ?? '',

                        array(

                            'disabled' => ! $fields_enabled,

                        )

                    );

                    ?>

                </td>

            </tr>

        </table>