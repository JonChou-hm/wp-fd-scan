<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Email_Template
{

    /**
     * Get the reservation confirmation email subject.
     *
     * @return string
     */
    public static function get_confirmation_subject()
    {

        return 'Audition Reservation Confirmation';

    }
    
    /**
     * Get the reservation verification email subject.
     *
     * @return string
     */
    public static function get_verification_subject()
    {

        return 'ACTION REQUIRED: Verify Your Audition Reservation';

    }
    
    /**
     * Get the reservation cancellation email subject.
     *
     * @return string
     */
    public static function get_cancellation_subject()
    {

        return 'Audition Reservation Cancelled';

    }
    
    /**
     * Build the reservation verification email.
     *
     * @param array $context Email context.
     *
     * @return string
     */
    public static function reservation_verification(
        $context
    ) {

        $reservation =
            $context[
                'reservation'
            ];

        $slot =
            $context[
                'slot'
            ];

        $room =
            $context[
                'room'
            ];

        $event =
            $context[
                'event'
            ];
            
        $settings =
            $context[
                'settings'
            ];

        $page_url =
            $context[
                'page_url'
            ] ?? '';

        $site_name =
            get_bloginfo(
                'name'
            );

        $logo =
            self::get_logo_html();

        $date =
            EZAU_Date_Time::format_slot_date(
                $slot->slot_time
            );

        $time =
            EZAU_Date_Time::format_slot_time(
                $slot->slot_time
            );

        $verify_url =
            self::get_action_url(
                $page_url,
                $reservation,
                'verify'
            );

        ob_start();

        ?>

<!DOCTYPE html>

<html>

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

</head>

<body
    style="
        margin:0;
        padding:30px;
        background:#f5f5f5;
        font-family:Arial, Helvetica, sans-serif;
    "
>

    <table
        role="presentation"
        cellpadding="0"
        cellspacing="0"
        border="0"
        width="100%"
    >

        <tr>

            <td align="center">

                <table
                    role="presentation"
                    cellpadding="0"
                    cellspacing="0"
                    border="0"
                    width="650"
                    style="
                        max-width:650px;
                        width:100%;
                        background:#ffffff;
                        border:1px solid #dddddd;
                    "
                >

                    <tr>

                        <td
                            align="center"
                            style="padding:30px;"
                        >

                            <?php

                            if ( $logo ) {

                                echo wp_kses_post(
                                    $logo
                                );

                            } else {

                                ?>

                                <h2
                                    style="
                                        margin:0;
                                        color:#333333;
                                    "
                                >

                                    <?php

                                    echo esc_html(
                                        $site_name
                                    );

                                    ?>

                                </h2>

                                <?php

                            }

                            ?>

                        </td>

                    </tr>

                    <tr>

                        <td
                            style="
                                padding:35px;
                                color:#333333;
                                font-size:16px;
                                line-height:1.6;
                            "
                        >

                            <h2
                                style="
                                    margin-top:0;
                                    color:#2c3e50;
                                "
                            >

                                Verify Your Email Address

                            </h2>

                            <p>

                                Hello
                                <?php
                                echo esc_html(
                                    $reservation->first_name
                                );
                                ?>,

                            </p>

                            <p>

                                Thank you for requesting an audition
                                reservation.

                            </p>

                            <p>

                                <strong>

                                    Your audition time has been
                                    temporarily held for you.

                                </strong>

                            </p>

                            <p>

                                To complete your reservation,
                                please verify that you own this
                                email address by clicking the
                                button below.

                            </p>

                            <table
                                role="presentation"
                                cellpadding="8"
                                cellspacing="0"
                                border="0"
                                width="100%"
                                style="
                                    border:1px solid #dddddd;
                                    background:#fafafa;
                                "
                            >

                                <tr>

                                    <td
                                        colspan="2"
                                        style="
                                            font-weight:bold;
                                            background:#eeeeee;
                                        "
                                    >

                                        Audition Details

                                    </td>

                                </tr>
                                <tr>

                                    <td width="140">

                                        <strong>Event</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $event->title
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <tr>

                                    <td>

                                        <strong>Room</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $room->name
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <tr>

                                    <td>

                                        <strong>Date</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $date
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <tr>

                                    <td>

                                        <strong>Time</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $time
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <?php if ( ! empty( $event->location ) ) : ?>

                                    <tr>

                                        <td>

                                            <strong>Location</strong>

                                        </td>

                                        <td>

                                            <?php

                                            echo esc_html(
                                                $event->location
                                            );

                                            ?>

                                        </td>

                                    </tr>

                                <?php endif; ?>

                            </table>

                            <p>

                                Please open the link below to verify your reservation,
                                then follow the confirmation prompt.

                            </p>

                            <?php if ( ! empty( $verify_url ) ) : ?>

                                <p
                                    style="
                                        text-align:center;
                                        margin:35px 0;
                                    "
                                >

                                    <a
                                        href="<?php echo esc_url(
                                            $verify_url
                                        ); ?>"
                                        style="
                                            display:inline-block;
                                            padding:14px 28px;
                                            background:#2271b1;
                                            color:#ffffff;
                                            text-decoration:none;
                                            border-radius:4px;
                                            font-size:16px;
                                            font-weight:bold;
                                        "
                                    >

                                        Verify Reservation

                                    </a>

                                </p>

                            <?php endif; ?>

                            <p
                                style="
                                    color:#666666;
                                    font-size:14px;
                                "
                            >

                                If you did not request this
                                reservation, you may safely ignore
                                this email. Your reservation will
                                not be confirmed unless you verify
                                your email address.

                            </p>
                            <hr
                                style="
                                    margin:30px 0;
                                    border:none;
                                    border-top:1px solid #dddddd;
                                "
                            >

                            <p
                                style="
                                    color:#666666;
                                    font-size:14px;
                                "
                            >

                                After your email address has been
                                verified, your audition reservation
                                will be confirmed automatically and
                                you will receive a confirmation
                                email with additional information.

                            </p>

                        </td>

                    </tr>

                    <tr>

                        <td
                            align="center"
                            style="
                                padding:20px;
                                background:#f9f9f9;
                                color:#666666;
                                font-size:13px;
                            "
                        >

                            This email was automatically generated
                            by
                            <?php

                            echo esc_html(
                                $site_name
                            );

                            ?>.

                        </td>

                    </tr>

                </table>

            </td>

        </tr>

    </table>

</body>

</html>

<?php

        return ob_get_clean();

    }

    /**
     * Build the reservation confirmation email.
     *
     * @param array $context Email context.
     *
     * @return string
     */

    public static function reservation_confirmation(
        $context
    ) {

        $reservation =
            $context[
                'reservation'
            ];

        $slot =
            $context[
                'slot'
            ];

        $room =
            $context[
                'room'
            ];

        $event =
            $context[
                'event'
            ];
            
        $settings =
            $context[
                'settings'
            ];

        $page_url =
            $context[
                'page_url'
            ] ?? '';

        $site_name =
            get_bloginfo(
                'name'
            );

        $logo =
            self::get_logo_html();

        $date =
            EZAU_Date_Time::format_slot_date(
                $slot->slot_time
            );

        $time =
            EZAU_Date_Time::format_slot_time(
                $slot->slot_time
            );

        $cancel_url =
            '';

        if (
            $settings->allow_cancellation
        ) {

            $cancel_url =
                self::get_action_url(
                    $page_url,
                    $reservation,
                    'cancel'
                );

        }

        ob_start();

        ?>

<!DOCTYPE html>

<html>

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

</head>

<body
    style="
        margin:0;
        padding:30px;
        background:#f5f5f5;
        font-family:Arial, Helvetica, sans-serif;
    "
>

    <table
        role="presentation"
        cellpadding="0"
        cellspacing="0"
        border="0"
        width="100%"
    >

        <tr>

            <td align="center">

                <table
                    role="presentation"
                    cellpadding="0"
                    cellspacing="0"
                    border="0"
                    width="650"
                    style="
                        max-width:650px;
                        width:100%;
                        background:#ffffff;
                        border:1px solid #dddddd;
                    "
                >

                    <tr>

                        <td
                            align="center"
                            style="padding:30px;"
                        >

                            <?php

                            if ( $logo ) {

                                echo wp_kses_post(
                                    $logo
                                );

                            } else {

                                ?>

                                <h2
                                    style="
                                        margin:0;
                                        color:#333333;
                                    "
                                >

                                    <?php

                                    echo esc_html(
                                        $site_name
                                    );

                                    ?>

                                </h2>

                                <?php

                            }

                            ?>

                        </td>

                    </tr>

                    <tr>

                        <td
                            style="
                                padding:35px;
                                color:#333333;
                                font-size:16px;
                                line-height:1.6;
                            "
                        >

                            <h2
                                style="
                                    margin-top:0;
                                    color:#2c3e50;
                                "
                            >

                                Reservation Confirmed

                            </h2>

                            <p>

                                Hello
                                <?php
                                echo esc_html(
                                    $reservation->first_name
                                );
                                ?>,

                            </p>

                            <p>

                                Thank you for scheduling your audition.
                                Your reservation has been confirmed.

                            </p>

                            <table
                                role="presentation"
                                cellpadding="8"
                                cellspacing="0"
                                border="0"
                                width="100%"
                                style="
                                    border:1px solid #dddddd;
                                    background:#fafafa;
                                "
                            >

                                <tr>

                                    <td
                                        colspan="2"
                                        style="
                                            font-weight:bold;
                                            background:#eeeeee;
                                        "
                                    >

                                        Audition Details

                                    </td>

                                </tr>

                                <tr>

                                    <td width="140">

                                        <strong>Event</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $event->title
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <tr>

                                    <td>

                                        <strong>Room</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $room->name
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <tr>

                                    <td>

                                        <strong>Date</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $date
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <tr>

                                    <td>

                                        <strong>Time</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $time
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <?php if ( ! empty( $event->location ) ) : ?>

                                    <tr>

                                        <td>

                                            <strong>Location</strong>

                                        </td>

                                        <td>

                                            <?php

                                            echo esc_html(
                                                $event->location
                                            );

                                            ?>

                                        </td>

                                    </tr>

                                <?php endif; ?>

                            </table>

                            <p>

                                We look forward to seeing you!

                            </p>

                            <?php if ( ! empty( $cancel_url ) ) : ?>

                                <hr
                                    style="
                                        margin:30px 0;
                                        border:none;
                                        border-top:1px solid #dddddd;
                                    "
                                >

                                <p
                                    style="
                                        margin-bottom:20px;
                                        color:#666666;
                                        font-size:14px;
                                    "
                                >

                                    If your plans change, you can cancel your reservation using the button below.

                                </p>

                                <p>

                                    <a
                                        href="<?php echo esc_url(
                                            $cancel_url
                                        ); ?>"
                                        style="
                                            display:inline-block;
                                            padding:12px 24px;
                                            background:#666666;
                                            color:#ffffff;
                                            text-decoration:none;
                                            border-radius:4px;
                                        "
                                    >

                                        Cancel Reservation

                                    </a>

                                </p>

                            <?php endif; ?>

                        </td>

                    </tr>

                    <tr>

                        <td
                            align="center"
                            style="
                                padding:20px;
                                background:#f9f9f9;
                                color:#666666;
                                font-size:13px;
                            "
                        >

                            This confirmation was automatically generated by
                            <?php

                            echo esc_html(
                                $site_name
                            );

                            ?>.

                        </td>

                    </tr>

                </table>

            </td>

        </tr>

    </table>

</body>

</html>

<?php

        return ob_get_clean();

    }
    
    /**
     * Build the reservation cancellation email.
     *
     * @param array $context Email context.
     *
     * @return string
     */
    public static function reservation_cancellation(
        $context
    ) {

        $reservation =
            $context[
                'reservation'
            ];

        $slot =
            $context[
                'slot'
            ];

        $room =
            $context[
                'room'
            ];

        $event =
            $context[
                'event'
            ];

        $page_url =
            $context[
                'page_url'
            ] ?? '';

        $site_name =
            get_bloginfo(
                'name'
            );

        $logo =
            self::get_logo_html();

        $date =
            EZAU_Date_Time::format_slot_date(
                $slot->slot_time
            );

        $time =
            EZAU_Date_Time::format_slot_time(
                $slot->slot_time
            );

        ob_start();

        ?>

<!DOCTYPE html>

<html>

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

</head>

<body
    style="
        margin:0;
        padding:30px;
        background:#f5f5f5;
        font-family:Arial, Helvetica, sans-serif;
    "
>

    <table
        role="presentation"
        cellpadding="0"
        cellspacing="0"
        border="0"
        width="100%"
    >

        <tr>

            <td align="center">

                <table
                    role="presentation"
                    cellpadding="0"
                    cellspacing="0"
                    border="0"
                    width="650"
                    style="
                        max-width:650px;
                        width:100%;
                        background:#ffffff;
                        border:1px solid #dddddd;
                    "
                >

                    <tr>

                        <td
                            align="center"
                            style="padding:30px;"
                        >

                            <?php

                            if ( $logo ) {

                                echo wp_kses_post(
                                    $logo
                                );

                            } else {

                                ?>

                                <h2
                                    style="
                                        margin:0;
                                        color:#333333;
                                    "
                                >

                                    <?php

                                    echo esc_html(
                                        $site_name
                                    );

                                    ?>

                                </h2>

                                <?php

                            }

                            ?>

                        </td>

                    </tr>

                    <tr>

                        <td
                            style="
                                padding:35px;
                                color:#333333;
                                font-size:16px;
                                line-height:1.6;
                            "
                        >

                            <h2
                                style="
                                    margin-top:0;
                                    color:#8b0000;
                                "
                            >

                                Reservation Cancelled

                            </h2>

                            <p>

                                Hello
                                <?php

                                echo esc_html(
                                    $reservation->first_name
                                );

                                ?>,

                            </p>

                            <p>

                                Your audition reservation has been cancelled.

                            </p>

                            <p>

                                The following reservation is no longer being held for you.

                            </p>

                            <table
                                role="presentation"
                                cellpadding="8"
                                cellspacing="0"
                                border="0"
                                width="100%"
                                style="
                                    border:1px solid #dddddd;
                                    background:#fafafa;
                                "
                            >

                                <tr>

                                    <td
                                        colspan="2"
                                        style="
                                            font-weight:bold;
                                            background:#eeeeee;
                                        "
                                    >

                                        Cancelled Reservation

                                    </td>

                                </tr>

                                <tr>

                                    <td width="140">

                                        <strong>Event</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $event->title
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <tr>

                                    <td>

                                        <strong>Room</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $room->name
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <tr>

                                    <td>

                                        <strong>Date</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $date
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <tr>

                                    <td>

                                        <strong>Time</strong>

                                    </td>

                                    <td>

                                        <?php

                                        echo esc_html(
                                            $time
                                        );

                                        ?>

                                    </td>

                                </tr>

                                <?php if ( ! empty( $event->location ) ) : ?>

                                    <tr>

                                        <td>

                                            <strong>Location</strong>

                                        </td>

                                        <td>

                                            <?php

                                            echo esc_html(
                                                $event->location
                                            );

                                            ?>

                                        </td>

                                    </tr>

                                <?php endif; ?>

                            </table>

                            <p>

                                If you would still like to audition, you may return to the audition page to see any remaining available audition slots.

                            </p>

                            <?php if ( ! empty( $page_url ) ) : ?>

                                <p>

                                    <a
                                        href="<?php echo esc_url(
                                            $page_url
                                        ); ?>"
                                        style="
                                            display:inline-block;
                                            padding:12px 24px;
                                            background:#2271b1;
                                            color:#ffffff;
                                            text-decoration:none;
                                            border-radius:4px;
                                        "
                                    >

                                        View Available Slots

                                    </a>

                                </p>

                            <?php endif; ?>

                        </td>

                    </tr>

                    <tr>

                        <td
                            align="center"
                            style="
                                padding:20px;
                                background:#f9f9f9;
                                color:#666666;
                                font-size:13px;
                            "
                        >

                            This email was automatically generated by
                            <?php

                            echo esc_html(
                                $site_name
                            );

                            ?>.

                        </td>

                    </tr>

                </table>

            </td>

        </tr>

    </table>

</body>

</html>

<?php

        return ob_get_clean();

    }
    
    /**
     * Build an action URL for a reservation.
     *
     * @param string $page_url    Public reservation page URL.
     * @param object $reservation Reservation object.
     * @param string $action      Action name.
     *
     * @return string
     */
    private static function get_action_url(
        $page_url,
        $reservation,
        $action
    ) {

        if (
            empty(
                $page_url
            )
        ) {

            return '';

        }

        return add_query_arg(

            array(

                'ezau_action' =>
                    $action,

                'token' =>
                    $reservation->reservation_token,

            ),

            $page_url

        );

    }

    /**
     * Get the site's custom logo.
     *
     * @return string
     */
    private static function get_logo_html()
    {

        $custom_logo_id =
            get_theme_mod(
                'custom_logo'
            );

        if (
            ! $custom_logo_id
        ) {

            return '';

        }

        $logo_url =
            wp_get_attachment_image_url(
                $custom_logo_id,
                'full'
            );

        if (
            ! $logo_url
        ) {

            return '';

        }

        return sprintf(
            '<img src="%1$s" alt="%2$s" style="display:block;max-width:250px;height:auto;background:#ffffff;">',
            esc_url(
                $logo_url
            ),
            esc_attr(
                get_bloginfo(
                    'name'
                )
            )
        );

    }


    /**
     * Get the reservation update email subject.
     *
     * @return string
     */
    public static function get_update_subject()
    {

        return 'Audition Reservation Updated';

    }

    /**
     * Build the reservation update email.
     *
     * @param array $context Email context.
     *
     * @return string
     */
    public static function reservation_update(
        $context
    ) {

        $reservation = $context['reservation'];
        $slot = $context['slot'];
        $room = $context['room'];
        $event = $context['event'];

        $site_name = get_bloginfo('name');
        $logo = self::get_logo_html();

        $date = EZAU_Date_Time::format_slot_date($slot->slot_time);
        $time = EZAU_Date_Time::format_slot_time($slot->slot_time);

        ob_start();

        ?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body
    style="
        margin:0;
        padding:30px;
        background:#f5f5f5;
        font-family:Arial, Helvetica, sans-serif;
    "
>

    <table
        role="presentation"
        cellpadding="0"
        cellspacing="0"
        border="0"
        width="100%"
    >
        <tr>
            <td align="center">
                <table
                    role="presentation"
                    cellpadding="0"
                    cellspacing="0"
                    border="0"
                    width="650"
                    style="
                        max-width:650px;
                        width:100%;
                        background:#ffffff;
                        border:1px solid #dddddd;
                    "
                >
                    <tr>
                        <td align="center" style="padding:30px;">
                            <?php
                            if ( $logo ) {
                                echo wp_kses_post(
                                    $logo
                                );
                            } else {
                                ?>
                                <h2 style="margin:0;color:#333333;">
                                    <?php echo esc_html( $site_name ); ?>
                                </h2>
                                <?php
                            }
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <td
                            style="
                                padding:35px;
                                color:#333333;
                                font-size:16px;
                                line-height:1.6;
                            "
                        >
                            <h2 style="margin-top:0;color:#2c3e50;">
                                Your Audition Reservation Was Updated
                            </h2>

                            <p>
                                Hello
                                <?php echo esc_html( $reservation->first_name ); ?>,
                            </p>

                            <p>
                                An administrator has updated your audition reservation.
                            </p>

                            <table
                                role="presentation"
                                cellpadding="8"
                                cellspacing="0"
                                border="0"
                                width="100%"
                                style="border:1px solid #dddddd;background:#fafafa;"
                            >
                                <tr>
                                    <td
                                        colspan="2"
                                        style="font-weight:bold;background:#eeeeee;"
                                    >
                                        Audition Details
                                    </td>
                                </tr>
                                <tr>
                                    <td width="140"><strong>Event</strong></td>
                                    <td><?php echo esc_html( $event->title ); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Room</strong></td>
                                    <td><?php echo esc_html( $room->name ); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Date</strong></td>
                                    <td><?php echo esc_html( $date ); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Time</strong></td>
                                    <td><?php echo esc_html( $time ); ?></td>
                                </tr>
                            </table>

                            <p style="margin-top:25px;">
                                If you have questions about this change, please contact the audition administrator.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

</body>
</html>

        <?php

        return ob_get_clean();

    }

}