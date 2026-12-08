<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Reservation_Page_Status {

    /**
     * Render Reservation Page status.
     *
     * @param object $event Event object.
     */
    public static function render_card(
        $event
    ) {

        if ( ! $event ) {

            return;

        }

        $report =
            EZAU_Reservation_Page_Validator::validate(
                $event
            );

        $has_page =
            ! empty(
                $event->public_page_id
            );

        $page_title = '';

        if ( $has_page ) {

            $page = get_post(
                $event->public_page_id
            );

            if ( $page ) {

                $page_title =
                    get_the_title(
                        $page
                    );

            }

        }

        EZAU_Card::start(

            'Reservation Page',

            'A Reservation Page is the public page on your website where auditioners can view available audition times and reserve a slot.<br><br>Reservation Pages are only required if auditioners will reserve audition times online.'

        );

        ?>

        <div class="eza-health-summary">

            <div>

                <div class="eza-health-badge eza-health-<?php

                    echo esc_attr(
                        $report->overall_status()
                    );

                ?>">

                    <?php

                    echo esc_html(
                        $report->overall_title()
                    );

                    ?>

                </div>

                <p class="eza-health-description">

                    <?php

                    echo esc_html(
                        $report->overall_description()
                    );

                    ?>

                </p>

            </div>

        </div>

        <?php

        EZAU_Validation_List::render(
            $report
        );

        if ( $has_page ) {

            ?>

            <div class="eza-connected-page">

                <div class="eza-connected-page-info">

                    <strong>

                        Connected Page Title:

                    </strong>

                    <br>

                    <?php

                    echo esc_html(
                        $page_title
                    );

                    ?>

                </div>

                <div class="eza-connected-page-actions">

                    <p>

                        <button
                            type="button"
                            class="button button-secondary button-small"
                            data-eza-modal="eza-reservation-page-modal"
                        >

                            Manage Reservation Page

                        </button>

                    </p>

                    <div class="eza-connected-page-secondary">

                        <?php

                        if (
                            'publish' === get_post_status(
                                $event->public_page_id
                            )
                        ) {

                            ?>

                            <a
                                class="button button-secondary button-small"
                                href="<?php

                                echo esc_url(
                                    get_permalink(
                                        $event->public_page_id
                                    )
                                );

                                ?>"
                                target="_blank"
                            >

                                View

                            </a>

                            <?php

                        }

                        ?>

                        <a
                            class="button button-secondary button-small"
                            href="<?php

                            echo esc_url(
                                get_edit_post_link(
                                    $event->public_page_id
                                )
                            );

                            ?>"
                        >

                            Edit

                        </a>

                        <button
                            type="button"
                            class="button button-secondary button-small eza-copy-event-shortcode"
                            data-shortcode="<?php

                            echo esc_attr(

                                sprintf(

                                    '[ezauditions event_id="%d"]',

                                    $event->id

                                )

                            );

                            ?>"
                        >

                            Copy Shortcode

                        </button>

                    </div>

                </div>

            </div>

            <?php

        } else {

            ?>

            <p style="margin-top:20px;">

                <button
                    type="button"
                    class="button button-secondary button-small"
                    data-eza-modal="eza-reservation-page-modal"
                >

                    Manage Reservation Page

                </button>

            </p>

            <?php

        }

        EZAU_Card::end();

    }
    
    /**
     * Render the Reservation Page modal.
     *
     * @param object $event Event object.
     */
    public static function render_modal(
        $event
    ) {

        if ( ! $event ) {

            return;

        }

        EZAU_UI::modal_start(
            'eza-reservation-page-modal',
            'Manage Reservation Page'
        );

        ?>

        <form method="post">

            <?php

            wp_nonce_field(
                'ezau_update_reservation_page',
                'ezau_nonce'
            );

            ?>

            <input
                type="hidden"
                name="ezau_action"
                value="update_reservation_page"
            >

            <input
                type="hidden"
                name="event_id"
                value="<?php
                echo esc_attr(
                    $event->id
                );
                ?>"
            >

            <?php

            require
                EZAU_PLUGIN_DIR .
                'admin/views/forms/reservation-page.php';

            ?>

            <div class="eza-modal-footer">

                <button
                    type="button"
                    class="button eza-modal-cancel"
                >

                    Cancel

                </button>

                <button
                    type="submit"
                    id="eza-save-reservation-page"
                    class="button button-primary"
                >

                    Save Changes

                </button>

            </div>

        </form>

        <?php

        EZAU_UI::modal_end();

    }
    
}