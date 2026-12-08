<?php

if ( ! defined( 'ABSPATH' ) ) {

    exit;

}

if ( ! isset( $form_data ) ) {

    $form_data = array();

}

if ( ! isset( $show_status ) ) {

    $show_status = false;

}

if ( ! isset( $has_active_reservation ) ) {

    $has_active_reservation = false;

}

?>

        <table class="form-table">

            <tr>

                <th scope="row">

                    <label for="slot_time">

                        Date &amp; Time

                    </label>

                </th>

                <td>

                    <?php

                    EZAU_Form_Helpers::date_time_field(

                        'slot_time',

                        $form_data['slot_time'] ?? '',

                        array(

                            'disabled' => $has_active_reservation,

                        )

                    );

                    ?>

                </td>

            </tr>

            <tr>

                <th scope="row">

                    <label for="duration_minutes">

                        Duration (minutes)

                    </label>

                </th>

                <td>

                    <input
                        type="number"
                        id="duration_minutes"
                        name="duration_minutes"
                        value="<?php echo esc_attr(
                            $form_data['duration_minutes'] ?? 10
                        ); ?>"
                        min="1"
                        <?php
                        if ( $has_active_reservation ) {
                            echo ' disabled';
                        }
                        ?>
                    >

                </td>

            </tr>

            <?php

            if ( $show_status ) {

                ?>

                <tr>

                    <th scope="row">

                        <label for="status">

                            Status

                        </label>

                    </th>

                    <td>

                        <?php if ( $has_active_reservation ) { ?>

                            <strong>
                                <?php
                                echo esc_html(
                                    ucfirst(
                                        $form_data['status'] ?? ''
                                    )
                                );
                                ?>
                            </strong>

                            <p class="description">
                                This status is controlled by the reservation lifecycle.
                                Cancel the reservation before changing this slot.
                            </p>

                        <?php } else { ?>

                            <select
                                id="status"
                                name="status"
                            >

                                <option
                                    value="available"
                                    <?php selected(
                                        $form_data['status']
                                            ?? 'available',
                                        'available'
                                    ); ?>
                                >

                                    Available

                                </option>

                                <option
                                    value="closed"
                                    <?php selected(
                                        $form_data['status']
                                            ?? '',
                                        'closed'
                                    ); ?>
                                >

                                    Closed

                                </option>

                                <option
                                    value="break"
                                    <?php selected(
                                        $form_data['status']
                                            ?? '',
                                        'break'
                                    ); ?>
                                >

                                    Break

                                </option>

                            </select>

                        <?php } ?>

                    </td>

                </tr>

                <?php

            }

            ?>

        </table>