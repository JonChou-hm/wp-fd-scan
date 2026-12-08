<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
$event_id = isset( $_GET['event_id'] )
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    ? intval( wp_unslash( $_GET['event_id'] ) )
    : 0;

$event = $event_id
    ? EZAU_Event::get( $event_id )
    : null;

$form_data = EZAU_Form_State::get(
    'event_new'
);

if ( $event ) {

    $form_data = wp_parse_args(
        $form_data,
        array(
            'title'          => $event->title,
            'location'       => $event->location,
            'public_page_id' => $event->public_page_id,
            'description'    => $event->description,
            'status'         => $event->status,
            'signup_open'    => $event->signup_open
                ? EZAU_Event::format_datetime_local(
                    $event->signup_open
                )
                : '',
            'signup_close'   => $event->signup_close
                ? EZAU_Event::format_datetime_local(
                    $event->signup_close
                )
                : '',
        )
    );

}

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

    ?>

    <form method="post">

        <?php
        wp_nonce_field(
            'ezau_setup_event',
            'ezau_nonce'
        );
        ?>

            <input
                type="hidden"
                name="ezau_setup_assistant"
                value="1"
            >

            <input
                type="hidden"
                name="ezau_setup_action"
                value="event"
            >

            <input
                type="hidden"
                name="event_id"
                value="<?php
                    echo esc_attr(
                        $event_id
                    );
                ?>"
            >
            
        <?php

        require
            EZAU_PLUGIN_DIR .
            'admin/views/forms/event.php';

        EZAU_UI::action_bar(

            array(

                'label' => 'Continue to Room Setup',

                'disabled' => empty(
                    trim(
                        $form_data['title']
                            ?? ''
                    )
                ),

            )

        );

        ?>

    </form>

    <?php

    $this->render_event_status_script();

    ?>

</div>
