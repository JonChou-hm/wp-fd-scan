<?php
/**
 * Review Prompt.
 *
 * @package EZ_Auditions
 */

if ( ! defined( 'ABSPATH' ) ) {

    exit;

}

class EZAU_Review_Prompt {

    const INSTALL_OPTION = 'ezau_install_time';

    const DISMISSED_OPTION = 'ezau_review_prompt_dismissed';

    const SNOOZED_OPTION = 'ezau_review_prompt_snoozed_until';

    const SNOOZE_DAYS = 30;

    const ELIGIBILITY_DAYS = 30;

    /**
     * Constructor.
     */
    public function __construct() {

        add_action(
            'admin_init',
            array(
                $this,
                'process_actions',
            )
        );

        add_action(
            'admin_notices',
            array(
                $this,
                'render',
            )
        );
    
        if (
            ! get_option(
                self::INSTALL_OPTION
            )
        ) {

            add_option(
                self::INSTALL_OPTION,
                time()
            );

        }

    }

    /**
     * Process review prompt actions.
     */
    public function process_actions() {

        if (
            ! is_admin() ||
            ! isset( $_GET['ezau_review_action'] )
        ) {

            return;

        }

        if (
            ! current_user_can(
                'manage_options'
            )
        ) {

            return;

        }

        if (
            ! isset( $_GET['_wpnonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_GET['_wpnonce']
                    )
                ),
                'ezau_review_prompt'
            )
        ) {

            return;

        }

        $action =
            sanitize_key(
                wp_unslash(
                    $_GET['ezau_review_action']
                )
            );

        if (
            'later' === $action
        ) {

            update_option(

                self::SNOOZED_OPTION,

                time() +
                (
                    DAY_IN_SECONDS *
                    self::SNOOZE_DAYS
                )

            );

        }

        if (
            'dismiss' === $action
        ) {

            update_option(
                self::DISMISSED_OPTION,
                1
            );

        }

        if (
            in_array(
                $action,
                array(
                    'later',
                    'dismiss',
                ),
                true
            )
        ) {

            wp_safe_redirect(
                remove_query_arg(
                    array(
                        'ezau_review_action',
                        '_wpnonce',
                    )
                )
            );

            exit;

        }

    }

    /**
     * Determine whether the current screen is the EZ Auditions Dashboard.
     *
     * @return bool
     */
    private function is_dashboard() {

        return (
            is_admin() &&
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
            isset( $_GET['page'] ) &&
            'ez-auditions' ===
                sanitize_key(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                        $_GET['page']
                    )
                )
        );

    }

    /**
     * Determine whether the review prompt has been permanently dismissed.
     *
     * @return bool
     */
    private function is_dismissed() {

        return (bool) get_option(
            self::DISMISSED_OPTION,
            false
        );

    }

    /**
     * Determine whether the review prompt is currently snoozed.
     *
     * @return bool
     */
    private function is_snoozed() {

        $snoozed_until =
            intval(
                get_option(
                    self::SNOOZED_OPTION,
                    0
                )
            );

        return (
            $snoozed_until > time()
        );

    }

    /**
     * Determine whether the review prompt is eligible.
     *
     * @return bool
     */
    private function is_eligible() {

        /*
         * Thirty days after installation.
         */
        $install_time =
            intval(
                get_option(
                    self::INSTALL_OPTION,
                    0
                )
            );

        if (
            $install_time > 0 &&
            time() >=
                (
                    $install_time +
                    (
                        DAY_IN_SECONDS *
                        self::ELIGIBILITY_DAYS
                    )
                )
        ) {

            return true;

        }

        /*
         * A completed audition event.
         */
        $events =
            EZAU_Event::get_all();

        if (
            empty(
                $events
            )
        ) {

            return false;

        }

        /*
         * Events are returned newest first.
         * Reverse them so we evaluate the earliest
         * scheduled event first.
         */
        $events =
            array_reverse(
                $events
            );

        foreach (
            $events as $event
        ) {

            $rooms =
                EZAU_Room::get_by_event(
                    $event->id
                );

            if (
                empty(
                    $rooms
                )
            ) {

                continue;

            }

            $last_slot_end = 0;

            foreach (
                $rooms as $room
            ) {

                $slots =
                    EZAU_Slot::get_by_room(
                        $room->id
                    );

                foreach (
                    $slots as $slot
                ) {

                    /*
                     * Break and closed slots are not
                     * audition appointments.
                     */
                    if (
                        in_array(
                            $slot->status,
                            array(
                                EZAU_Slot::STATUS_BREAK,
                                EZAU_Slot::STATUS_CLOSED,
                            ),
                            true
                        )
                    ) {

                        continue;

                    }

                    $slot_start =
                        EZAU_Date_Time::timestamp(
                            $slot->slot_time
                        );

                    if (
                        false === $slot_start
                    ) {

                        continue;

                    }

                    $slot_end =
                        $slot_start +
                        (
                            intval(
                                $slot->duration_minutes
                            ) *
                            MINUTE_IN_SECONDS
                        );

                    if (
                        $slot_end >
                        $last_slot_end
                    ) {

                        $last_slot_end =
                            $slot_end;

                    }

                }

            }

            if (
                $last_slot_end > 0 &&
                $last_slot_end <= time()
            ) {

                return true;

            }

            /*
             * The first event with a schedule has not
             * completed yet, so stop looking.
             */
            if (
                $last_slot_end > 0
            ) {

                return false;

            }

        }

        return false;

    }

    /**
     * Render the review prompt.
     */
    public function render() {

        if (
            ! $this->is_dashboard()
        ) {

            return;

        }

        if (
            ! current_user_can(
                'manage_options'
            )
        ) {

            return;

        }

        if (
            $this->is_dismissed() ||
            $this->is_snoozed() ||
            ! $this->is_eligible()
        ) {

            return;

        }

        $review_url =
            'https://wordpress.org/support/plugin/ez-auditions/reviews/#new-post';

        $later_url =
            wp_nonce_url(

                add_query_arg(
                    array(
                        'page' =>
                            'ez-auditions',
                        'ezau_review_action' =>
                            'later',
                    ),
                    admin_url(
                        'admin.php'
                    )
                ),

                'ezau_review_prompt'
            );

        $dismiss_url =
            wp_nonce_url(

                add_query_arg(
                    array(
                        'page' =>
                            'ez-auditions',
                        'ezau_review_action' =>
                            'dismiss',
                    ),
                    admin_url(
                        'admin.php'
                    )
                ),

                'ezau_review_prompt'
            );

        ?>

        <div class="notice notice-info eza-review-notice">

            <p>

                <strong>
                    Enjoying EZ Auditions?
                </strong>

                If EZ Auditions is helping you manage your auditions,
                we'd love to hear what you think.

            </p>

            <p>

                <a
                    href="<?php
                    echo esc_url(
                        $review_url
                    );
                    ?>"
                    class="button button-primary"
                    target="_blank"
                    rel="noopener noreferrer"
                >

                    Leave a Review

                </a>

                <a
                    href="<?php
                    echo esc_url(
                        $later_url
                    );
                    ?>"
                    class="button"
                    style="margin-left:6px;"
                >

                    Maybe Later

                </a>

                <a
                    href="<?php
                    echo esc_url(
                        $dismiss_url
                    );
                    ?>"
                    style="margin-left:10px;"
                >

                    Don't Ask Again

                </a>

            </p>

        </div>

        <?php

    }

}