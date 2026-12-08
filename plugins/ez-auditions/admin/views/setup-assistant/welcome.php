<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

echo '<div class="wrap">';

EZAU_UI::page_header(
    'Setup Assistant'
);

?>

<div class="eza-setup-intro">

    <p class="eza-setup-lead">

        <?php
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        if ( ! empty( intval( wp_unslash( $_GET['event_id'] ?? 0 ) ) ) ) {
            ?>

            <strong>Welcome back!</strong>

            Your audition event is already in progress.
            Continue through the remaining steps to finish setting up your event.

            <?php
        } else {
            ?>

            <strong>Welcome!</strong>

            The Setup Assistant will guide you through creating everything
            you need for auditioners to reserve time slots. You'll have
            an opportunity to review everything before opening reservations.

            <?php
        }
        ?>

    </p>

    <p class="eza-setup-lead">

        During setup you'll:

    </p>

    <ul class="eza-setup-checklist">

        <li>✓ Create your audition event</li>

        <li>✓ Add one or more audition rooms</li>

        <li>✓ Generate audition time slots</li>

        <li>✓ Configure how auditioners will reserve audition times</li>

        <li>✓ Review everything before opening reservations</li>

    </ul>


    <p>

        <strong>Estimated time:</strong>
        3-5 minutes

    </p>

    <p class="eza-setup-footer">

        <?php

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        $event_id = isset( $_GET['event_id'] )
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
            ? intval( wp_unslash( $_GET['event_id'] ) )
            : 0;

        $url = admin_url(
            'admin.php?page=eza-setup-assistant&step=event'
        );

        if ( $event_id ) {

            $url = add_query_arg(
                'event_id',
                $event_id,
                $url
            );

        }

        ?>

        <a
            href="<?php
            echo esc_url(
                $url
            );
            ?>"
            class="button button-primary button-large"
        >

            <?php
            echo $event_id
                ? 'Continue Setup'
                : 'Get Started';
            ?>

        </a>

    </p>

</div>

<?php

echo '</div>';