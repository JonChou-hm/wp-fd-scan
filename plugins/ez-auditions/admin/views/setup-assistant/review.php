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

$page = null;

if (
    $event &&
    $event->public_page_id
) {

    $page = get_post(
        $event->public_page_id
    );

}

$health = EZAU_Event_Health::get(
    $event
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

    <h3>

        Event

    </h3>

    <p>

        <strong>

            <?php

            echo esc_html(
                $event->title
            );

            ?>

        </strong>

        <?php if ( ! empty( $event->location ) ) : ?>

            <br>

            <?php

            echo esc_html(
                $event->location
            );

            ?>

        <?php endif; ?>

    </p>

    <?php

    $summary =
        $health['summary'];

    EZAU_UI::summary_card(

        array(
            
            'primary' => true,

            'status' => $summary['status'],

            'heading' => $summary['heading'],
    
            'description' => $summary['message'],

        )

    );


    $status =
        $health['components'][
            EZAU_Event_Health::COMPONENT_STATUS
        ];

    EZAU_UI::summary_card(

        array(

            'status' => $status['status'],

            'heading' => $status['heading'],

            'description' => $status['message'],

            'actions' => array(

                array(

                    'label' => 'Edit Event',

                    'url' => admin_url(
                        'admin.php?page=eza-setup-assistant'
                        . '&step=event'
                        . '&event_id=' . $event->id
                    ),

                    'class' => 'button-small',

                ),

            ),

        )

    );

    ?>

    <hr>

    <?php

    $schedule =
        $health['components'][
            EZAU_Event_Health::COMPONENT_SCHEDULE
        ];

    EZAU_UI::summary_card(

        array(

            'status' => $schedule['status'],

            'heading' => $schedule['heading'],

            'description' => $schedule['message'],

            'actions' => array(

                array(

                    'label' => 'Manage Schedule',

                    'url' => admin_url(
                        'admin.php?page=eza-setup-assistant'
                        . '&step=rooms'
                        . '&event_id=' . $event->id
                    ),

                    'class' => 'button-small',

                ),

            ),

        )

    );

    ?>

    <hr>

    <?php

    $reservation_page =
        $health['components'][
            EZAU_Event_Health::COMPONENT_RESERVATION_PAGE
        ];

    $actions = array();

    if ( $page ) {

        $actions[] = array(

            'label' => 'View Page',

            'url' => get_permalink(
                $page->ID
            ),

            'target' => '_blank',

            'class' => 'button-small',

        );

        $actions[] = array(

            'label' => 'Edit Page',

            'url' => get_edit_post_link(
                $page->ID
            ),

            'class' => 'button-small',

        );

    } else {

        $actions[] = array(

            'label' => 'Configure Reservation Page',

            'url' => admin_url(
                'admin.php?page=eza-setup-assistant'
                . '&step=reservation-page'
                . '&event_id=' . $event->id
            ),

            'class' => 'button-small',

        );

    }

    EZAU_UI::summary_card(

        array(

            'status' => $reservation_page['status'],

            'heading' => $reservation_page['heading'],

            'description' => $reservation_page['message'],

            'actions' => $actions,

        )

    );
    
    $reservation_window =
        EZAU_Event_Health::reservation_window(
            $event
        );

    if ( $reservation_window ) {

        ?>

        <hr>

        <?php

        EZAU_UI::summary_card(

            array(

                'status' =>
                    $reservation_window['status'],

                'heading' =>
                    $reservation_window['heading'],

                'description' =>
                    $reservation_window['message'],

                'actions' => array(

                    array(

                        'label' => 'Edit Event',

                        'url' => admin_url(
                            'admin.php?page=eza-setup-assistant'
                            . '&step=event'
                            . '&event_id=' . $event->id
                        ),

                        'class' => 'button-small',

                    ),

                ),

            )

        );

    }

    EZAU_UI::action_bar(

        array(

            'label' => 'Exit Setup Assistant',

            'url' => admin_url(
                'admin.php?page=eza-events'
                . '&message=setup-complete'
                . '&event_id=' .$event_id
            ),

        ),

        array(

            array(

                'label' => 'Back to Reservation Page Setup',

                'url' => admin_url(
                    'admin.php?page=eza-setup-assistant'
                    . '&step=reservation-page'
                    . '&event_id=' . $event_id
                ),

            ),

        )

    );

    ?>

</div>