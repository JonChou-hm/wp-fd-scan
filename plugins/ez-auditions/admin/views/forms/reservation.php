<?php

if ( ! defined( 'ABSPATH' ) ) {

    exit;

}

if ( ! isset( $form_data ) ) {

    $form_data = array();

}

?>

        <table class="form-table">

            <tr>

                <th scope="row">

                    <label for="first_name">

                        First Name

                    </label>

                </th>

                <td>

                    <input
                        type="text"
                        id="first_name"
                        name="first_name"
                        class="regular-text"
                        value="<?php echo esc_attr(
                            $form_data['first_name'] ?? ''
                        ); ?>"
                        required
                    >

                </td>

            </tr>

            <tr>

                <th scope="row">

                    <label for="last_name">

                        Last Name

                    </label>

                </th>

                <td>

                    <input
                        type="text"
                        id="last_name"
                        name="last_name"
                        class="regular-text"
                        value="<?php echo esc_attr(
                            $form_data['last_name'] ?? ''
                        ); ?>"
                        required
                    >

                </td>

            </tr>

            <tr>

                <th scope="row">

                    <label for="email">

                        Email

                    </label>

                </th>

                <td>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="regular-text"
                        value="<?php echo esc_attr(
                            $form_data['email'] ?? ''
                        ); ?>"
                    >

                </td>

            </tr>

            <tr>

                <th scope="row">

                    <label for="phone">

                        Phone

                    </label>

                </th>

                <td>

                    <input
                        type="tel"
                        id="phone"
                        name="phone"
                        class="regular-text eza-phone-field"
                        value="<?php echo esc_attr(
                            $form_data['phone'] ?? ''
                        ); ?>"
                    >

                </td>

            </tr>

            <tr>

                <th scope="row">

                    <label for="notes">

                        Notes

                    </label>

                </th>

                <td>

                    <textarea
                        id="notes"
                        name="notes"
                        rows="5"
                        cols="50"
                    ><?php echo esc_textarea(
                        $form_data['notes'] ?? ''
                    ); ?></textarea>

                </td>

            </tr>

            <?php

            $notification_email =
                $form_data['email'] ??
                ( isset( $reservation ) && $reservation
                    ? $reservation->email
                    : '' );

            $has_valid_notification_email =
                is_email( $notification_email );

            if (
                isset( $reservation ) &&
                $reservation
            ) :

            ?>

            <tr>

                <th scope="row">

                    Notifications

                </th>

                <td>

                    <label>

                        <input
                            type="checkbox"
                            id="send_update_email"
                            name="send_update_email"
                            value="1"
                            <?php checked( ! empty( $form_data['send_update_email'] ) ); ?>
                            <?php disabled( ! $has_valid_notification_email ); ?>
                            data-eza-invalid-email="<?php echo $has_valid_notification_email ? '0' : '1'; ?>"
                        >

                        Send update email to the auditioner.

                        <?php

                        EZAU_UI::help_tip(
                            'If checked, the auditioner will receive an email with their updated reservation details.'
                        );

                        ?>

                    </label>

                </td>

            </tr>

            <?php

            else :

            ?>

            <tr>

                <th scope="row">

                    Notifications

                </th>

                <td>

                    <label>

                        <input
                            type="checkbox"
                            id="send_email"
                            name="send_email"
                            value="1"
                            <?php checked( $has_valid_notification_email ); ?>
                            <?php disabled( ! $has_valid_notification_email ); ?>
                        >

                        Send confirmation email to the auditioner.

                        <?php

                        EZAU_UI::help_tip(
                            'Uncheck this box if you do not want the auditioner to receive an email notification.'
                        );

                        ?>

                    </label>

                </td>

            </tr>

            <?php endif; ?>

        </table>