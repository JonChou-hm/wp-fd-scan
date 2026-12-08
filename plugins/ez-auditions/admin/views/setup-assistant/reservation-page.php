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

$has_shortcode = false;

if (
    $event &&
    $event->public_page_id
) {

    $page = get_post(
        $event->public_page_id
    );

    if ( $page ) {

        $has_shortcode = has_shortcode(
            $page->post_content,
            'ezauditions'
        );

    }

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

    <form method="post" id="eza-reservation-form">

        <?php
        wp_nonce_field(
            'ezau_setup_reservation_page',
            'ezau_nonce'
        );
        ?>

        <input
            type="hidden"
            name="event_id"
            value="<?php echo esc_attr( $event_id ); ?>"
        >

        <input
            type="hidden"
            name="ezau_setup_assistant"
            value="1"
        >

        <input
            type="hidden"
            name="ezau_setup_action"
            value="reservation_page"
        >

        <?php

        require
            EZAU_PLUGIN_DIR .
            'admin/views/forms/reservation-page.php';

        EZAU_UI::action_bar(

            array(

                'label' => 'Continue to Review',

            ),

            array(

                array(

                    'label' => 'Back to Slot Setup',

                    'url' => admin_url(
                        'admin.php?page=eza-setup-assistant'
                        . '&step=slots'
                        . '&event_id=' . $event_id
                    ),

                ),

            )

        );

        ?>

    </form>

</div>
