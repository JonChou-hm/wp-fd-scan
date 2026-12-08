<?php
/**
 * Activity icon component.
 *
 * @package EZ_Auditions
 */

if ( ! defined( 'ABSPATH' ) ) {

    exit;

}

class EZAU_Activity_Icon {

    /**
     * Render an activity icon.
     *
     * @param string $type Activity type.
     */
    public static function render(
        $type
    ) {

        $icon =
            'dashicons-marker';

        switch ( $type ) {

            case EZAU_Activity::TYPE_EVENT_CREATED:

                $icon =
                    'dashicons-calendar-alt';

                break;

            case EZAU_Activity::TYPE_EVENT_DELETED:

                $icon =
                    'dashicons-trash';

                break;

            case EZAU_Activity::TYPE_ROOM_CREATED:

            case EZAU_Activity::TYPE_ROOM_DELETED:

                $icon =
                    'dashicons-admin-home';

                break;

            case EZAU_Activity::TYPE_SLOT_CREATED:

            case EZAU_Activity::TYPE_SLOT_DELETED:

            case EZAU_Activity::TYPE_SLOT_GENERATED:

                $icon =
                    'dashicons-clock';

                break;

            case EZAU_Activity::TYPE_RESERVATION_PAGE_CREATED:

            case EZAU_Activity::TYPE_RESERVATION_PAGE_LINKED:

            case EZAU_Activity::TYPE_RESERVATION_PAGE_UNLINKED:

                $icon =
                    'dashicons-media-document';

                break;

            case EZAU_Activity::TYPE_RESERVATION_CONFIRMED:

            case EZAU_Activity::TYPE_RESERVATION_MANUALLY_CONFIRMED:

                $icon =
                    'dashicons-yes-alt';

                break;

            case EZAU_Activity::TYPE_RESERVATION_CANCELLED:

                $icon =
                    'dashicons-dismiss';

                break;

            case EZAU_Activity::TYPE_EMAIL_FAILED:

                $icon =
                    'dashicons-warning';

                break;

        }

        ?>

        <span
            class="dashicons <?php
                echo esc_attr(
                    $icon
                );
            ?>"
            style="
                font-size:16px;
                width:16px;
                height:16px;
                margin-right:6px;
                vertical-align:text-bottom;
                color:#646970;
            "
            aria-hidden="true"
        ></span>

        <?php

    }

}