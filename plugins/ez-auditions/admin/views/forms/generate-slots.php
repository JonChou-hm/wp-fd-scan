<?php

if ( ! defined( 'ABSPATH' ) ) {

    exit;

}

if ( ! isset( $form_data ) ) {

    $form_data = array();

}

?>

        <p class="description">
            This will add new slots to the room. Existing slots will not be modified.
            The final slot may extend beyond the selected end time; no partial slot is created.
        </p>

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
                        value="<?php echo esc_attr(
                            $form_data['slot_date'] ?? ''
                        ); ?>"
                        required
                    >

                </td>

            </tr>

            <tr>

                <th>

                    <label for="start_time">

                        Start Time

                    </label>

                </th>

                <td>

                    <?php

                    EZAU_Form_Helpers::time_dropdown(

                        'start_time',

                        $form_data['start_time']
                            ?? '12:00',

                        array(

                            'id' => 'start_time',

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

                    </label>

                </th>

                <td>

                    <?php

                    EZAU_Form_Helpers::time_dropdown(

                        'end_time',

                        $form_data['end_time']
                            ?? '13:00',

                        array(

                            'id' => 'end_time',

                            'required' => true,

                        )

                    );

                    ?>

                </td>

            </tr>

            <tr>

                <th>

                    <label for="duration">

                        Slot Length (minutes)

                    </label>

                </th>

                <td>

                    <input
                        type="number"
                        id="duration"
                        name="duration"
                        value="<?php echo esc_attr(
                            $form_data['duration'] ?? 10
                        ); ?>"
                        min="1"
                    >

                </td>

            </tr>

            <tr>

                <th>

                    <label for="break_every">

                        Break Every (# of slots)

                    </label>

                </th>

                <td>

                    <input
                        type="number"
                        id="break_every"
                        name="break_every"
                        value="<?php echo esc_attr(
                            $form_data['break_every'] ?? 0
                        ); ?>"
                        min="0"
                    >

                </td>

            </tr>

            <tr>

                <th>

                    <label for="break_length">

                        Break Length (minutes)

                    </label>

                </th>

                <td>

                    <input
                        type="number"
                        id="break_length"
                        name="break_length"
                        value="<?php echo esc_attr(
                            $form_data['break_length'] ?? 10
                        ); ?>"
                        min="1"
                    >

                </td>

            </tr>

        </table>

