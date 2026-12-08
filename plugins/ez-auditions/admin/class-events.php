<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once EZAU_PLUGIN_DIR . 'includes/core/class-event.php';
require_once EZAU_PLUGIN_DIR . 'admin/list-tables/class-events-list-table.php';

class EZAU_Events {

    /**
     * Render the Events page.
     */
    public function render() {

        $table = new EZAU_Events_List_Table();
        $table->prepare_items();

        echo '<div class="wrap">';

        echo '<p>Events</p>';

        $message =
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status message returned after a completed action; nonce is not applicable.
            isset( $_GET['message'] )
                ? sanitize_key(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status message returned after a completed action; nonce is not applicable.
                        $_GET['message']
                    )
                )
                : '';

        if ( 'created' === $message ) {

            ?>

            <div class="notice notice-success is-dismissible">
                <p>Event created successfully.</p>
            </div>

            <?php

        } elseif ( 'updated' === $message ) {

            ?>

            <div class="notice notice-success is-dismissible">
                <p>Event updated successfully.</p>
            </div>

            <?php

        } elseif ( 'deleted' === $message ) {

            ?>

            <div class="notice notice-success is-dismissible">
                <p>Event deleted successfully.</p>
            </div>

            <?php

        } elseif ( 'delete-blocked' === $message ) {

            ?>

            <div class="notice notice-error is-dismissible">
                <p>This event cannot be deleted because it has current pending or confirmed reservations. Cancel or allow those reservations to expire before deleting the event.</p>
            </div>

            <?php

        } elseif ( 'setup-complete' === $message ) {

            ?>

            <div class="notice notice-success is-dismissible">
                <p>Audition event created successfully. Your setup is complete.</p>
            </div>

            <?php

        }

        EZAU_UI::page_header(

            'Audition Events',

            '',

            array(

                array(

                    'label' => 'Add New',

                    'url' => admin_url(
                        'admin.php?page=eza-event-new'
                    ),

                ),

            )

        );
        
        ?>
            <form method="post">

                <?php $table->display(); ?>

            </form>

        </div>

        <?php

    }

}