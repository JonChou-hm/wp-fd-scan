<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Shortcodes {

    public function __construct() {

        add_shortcode(
            'ezauditions',
            array(
                $this,
                'render_ezauditions'
            )
        );

        add_action(
            'wp_enqueue_scripts',
            array(
                $this,
                'enqueue_assets'
            )
        );

        add_action(
            'init',
            array(
                $this,
                'process_public_reservation'
            )
        );

        add_action(
            'init',
            array(
                $this,
                'process_public_verification'
            )
        );

        add_action(
            'init',
            array(
                $this,
                'process_public_cancellation'
            )
        );

    }
    
    public function enqueue_assets() {

        if ( ! is_singular() ) {

            return;

        }

        global $post;

        if ( ! $post || ! has_shortcode( $post->post_content, 'ezauditions' ) ) {

            return;

        }

        wp_enqueue_script(

            'ez-auditions-public',

            plugins_url(
                'assets/js/public.js',
                EZAU_PLUGIN_FILE
            ),

            array(),

            EZAU_VERSION,

            true

        );

        if ( ! EZAU_Settings::use_plugin_styles() ) {

            return;

        }

        wp_enqueue_style(

            'ez-auditions',

            plugins_url(
                'assets/css/ez-auditions.css',
                EZAU_PLUGIN_FILE
            ),

            array(),

            EZAU_VERSION

        );


    }

    public function render_ezauditions(
        $atts
    ) {

        $atts =
            shortcode_atts(

                array(

                    'event_id' => 0,

                ),

                $atts,

                'ezauditions'

            );

        $event =
            EZAU_Event::get(

                intval(
                    $atts['event_id']
                )

            );

        if ( ! $event ) {

            return '<p>Event not found.</p>';

        }
        
        $settings =
            EZAU_Event_Settings::get(
                $event->id
            );

        $action =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['ezau_action']
            )
                ? sanitize_key(

                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                        $_GET['ezau_action']
                    )

                )
                : '';

        $token =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['token']
            )
                ? sanitize_text_field(

                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                        $_GET['token']
                    )

                )
                : '';

        EZAU_Reservation::cleanup_expired();

        ob_start();

        /*
         * Event is not currently accepting reservations.
         */

        if (

            ! EZAU_Event::can_accept_reservations(
                $event
            ) &&

            ! in_array(
                $action,
                array(
                    'verify',
                    'cancel',
                ),
                true
            )

        ) {

            ?>

            <div class="eza-public">

                <?php

                $this->render_event_header(
                    $event,
                    $settings
                );

                ?>

                <div class="eza-error">

                    <?php

                    echo esc_html(

                        EZAU_Event::get_public_status_message(
                            $event
                        )

                    );

                    ?>

                </div>

            </div>

            <?php

            return ob_get_clean();

        }

        /*
         * Gather data required for rendering.
         */

        $rooms =
            EZAU_Room::get_by_event(
                $event->id
            );

        $room_id =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['ezau_room']
            )
                ? intval(
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                    $_GET['ezau_room']
                )
                : 0;

        $slot_id =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['ezau_slot']
            )
                ? intval(
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                    $_GET['ezau_slot']
                )
                : 0;

        $confirmed =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['ezau_confirm']
            );

        $confirm_email_failed =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['ezau_confirm_email_failed']
            );

        $cancel_email_failed =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['ezau_cancel_email_failed']
            );

        $verify_sent =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['ezau_verify_sent']
            );

        $verify_failed =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['ezau_verify_failed']
            );

        $cancelled =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['ezau_cancelled']
            );

        $action =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['ezau_action']
            )
                ? sanitize_key(

                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                        $_GET['ezau_action']
                    )

                )
                : '';

        $token =
            isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['token']
            )
                ? sanitize_text_field(

                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                        $_GET['token']
                    )

                )
                : '';

        /*
         * If this event contains only one room,
         * skip the room-selection page.
         */

        if (

            count(
                $rooms
            ) === 1 &&

            ! $room_id &&
            ! $slot_id &&
            ! $action &&
            ! $confirmed &&
            ! $verify_sent &&
            ! $cancelled &&
            ! isset(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                $_GET['ezau_home']
            )

        ) {

            $room_id =
                $rooms[0]->id;

        }

        ?>

        <div class="eza-public">

            <?php

            $this->render_event_header(
                $event,
                $settings
            );

            ?>

            <?php

            /*
             * Email verification.
             *
             * The verification link is intentionally read-only. It displays
             * a confirmation page; the actual state change occurs through
             * process_public_verification(), which requires a POST + nonce.
             */

            if (
                $action === 'verify'
            ) {

                $reservation =
                    EZAU_Reservation::get_by_token(
                        $token
                    );

                if ( ! $reservation ) {

                    $this->render_verification_error(

                        'Invalid Verification Link',

                        array(

                            'This verification link is invalid.',

                        )

                    );

                } else {

                    $slot =
                        EZAU_Slot::get(
                            $reservation->slot_id
                        );

                    if ( ! $slot ) {

                        $this->render_verification_error(

                            'Verification Error',

                            array(

                                'The audition slot associated with this reservation could not be found.',

                            )

                        );

                    } else {

                        $room =
                            EZAU_Room::get(
                                $slot->room_id
                            );

                        if ( ! $room || intval( $room->event_id ) !== intval( $event->id ) ) {

                            $this->render_verification_error(

                                'Invalid Verification Link',

                                array(

                                    'This verification link does not belong to this audition event.',

                                )

                            );

                        } elseif (
                            EZAU_Reservation::STATUS_CONFIRMED ===
                            $reservation->status
                        ) {

                            $this->render_verification_success(
                                true
                            );

                        } elseif (
                            EZAU_Reservation::STATUS_EXPIRED ===
                            $reservation->status
                        ) {

                            $this->render_verification_error(

                                'Reservation Expired',

                                array(

                                    'This reservation was not verified within the required time and has expired.',

                                    'Please select another available audition time.',

                                )

                            );

                        } elseif (
                            EZAU_Reservation::STATUS_CANCELLED ===
                            $reservation->status
                        ) {

                            $this->render_verification_error(

                                'Reservation Cancelled',

                                array(

                                    'This reservation has already been cancelled.',

                                )

                            );

                        } elseif (
                            EZAU_Reservation::STATUS_PENDING ===
                            $reservation->status &&
                            EZAU_Slot::STATUS_PENDING ===
                            $slot->status
                        ) {

                            $this->render_verification_confirmation(
                                $reservation,
                                $token
                            );

                        } elseif (
                            EZAU_Reservation::STATUS_PENDING ===
                            $reservation->status
                        ) {

                            $this->render_verification_error(

                                'Verification Error',

                                array(

                                    'This audition slot is no longer available for verification.',

                                )

                            );

                        } else {

                            $this->render_verification_error(

                                'Invalid Verification Link',

                                array(

                                    'This verification link is invalid.',

                                )

                            );

                        }

                    }

                }

            } elseif (
                $action === 'cancel'
            ) {

                $reservation =
                    EZAU_Reservation::get_by_token(
                        $token
                    );

                if ( ! $reservation ) {

                    $this->render_verification_error(

                        'Invalid Reservation Link',

                        array(

                            'This reservation link is invalid.',

                        )

                    );

    } else {

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        $settings =
            EZAU_Event_Settings::get(
                $room->event_id
            );

        if (
            ! $settings->allow_cancellation
        ) {

            $this->render_verification_error(

                'Cancellation Disabled',

                array(

                    'The organizer has disabled reservation cancellations for this event.',

                    'Please contact the event organizer if you need assistance.'

                )

            );

        } else {

            $this->render_cancel_confirmation(
                $reservation
            );

        }

    }

            /*
             * Reservation cancelled.
             */

            } elseif (
                $cancelled
            ) {

                ?>

                <section class="eza-reservation-card">

                    <div class="<?php echo $cancel_email_failed ? 'eza-warning' : 'eza-success'; ?>">

                        <h3>

                            Reservation Cancelled

                        </h3>

                        <p>

                            Your audition reservation has been cancelled.

                        </p>

                        <p>

                            The audition slot is now available for someone else to reserve.

                        </p>

                        <?php if ( $cancel_email_failed ) : ?>

                            <p>

                                We could not send the cancellation email to the email address you provided. Please contact the event administrator if you need a copy of the cancellation details.

                            </p>

                        <?php else : ?>

                            <p>

                                A cancellation email has been sent to the email address you provided.

                            </p>

                        <?php endif; ?>

                    </div>

                    <?php

                    $this->render_return_button();

                    ?>
                    
                    </div>

                </section>

                <?php

            /*
             * Verification email could not be sent.
             */

            } elseif (
                $verify_failed
            ) {

                $this->render_verification_error(

                    'Verification Email Not Sent',

                    array(

                        'Your reservation was created, but we could not send the verification email.',

                        'Please contact the event administrator so your reservation can be verified.',

                    )

                );

            /*
             * Waiting for email verification.
             */

            } elseif (
                $verify_sent
            ) {

                $this->render_verify_sent();

            /*
             * Reservation completed.
             */

            } elseif (
                $confirmed
            ) {

                $this->render_reservation_confirmed(
                    $confirm_email_failed
                );

            /*
             * Reserve a specific audition slot.
             */

            } elseif (
                $slot_id
            ) {

                $slot =
                    EZAU_Slot::get(
                        $slot_id
                    );

                if ( ! $slot ) {

                    $this->render_verification_error(

                        'Slot Not Found',

                        array(

                            'The selected audition slot could not be found.',

                        )

                    );

                } else {

                    $slot_room =
                        EZAU_Room::get(
                            $slot->room_id
                        );

                    if (
                        ! $slot_room ||
                        intval( $slot_room->event_id ) !== intval( $event->id )
                    ) {

                        $this->render_verification_error(

                            'Invalid Audition Slot',

                            array(

                                'The selected audition slot does not belong to this event.',

                            )

                        );

                    } elseif (
                        $room_id &&
                        intval( $slot->room_id ) !== intval( $room_id )
                    ) {

                        $this->render_verification_error(

                            'Invalid Audition Slot',

                            array(

                                'The selected audition slot does not belong to the selected room.',

                            )

                        );

                    } elseif (
                        $slot->status !== EZAU_Slot::STATUS_AVAILABLE
                    ) {

                        $this->render_verification_error(

                            'Slot Unavailable',

                            array(

                                'The selected audition slot is no longer available.',

                            )

                        );

                    } else {

                        $this->render_public_reservation_form(
                            $slot,
                            $event
                        );

                    }

                }

            /*
             * Display slots for a room.
             */

            } elseif (
                $room_id
            ) {

                $room =
                    EZAU_Room::get(
                        $room_id
                    );

                if ( ! $room ) {

                    $this->render_verification_error(

                        'Room Not Found',

                        array(

                            'The selected audition room could not be found.',

                        )

                    );

                } elseif (
                    intval( $room->event_id ) !== intval( $event->id )
                ) {

                    $this->render_verification_error(

                        'Invalid Audition Room',

                        array(

                            'The selected audition room does not belong to this event.',

                        )

                    );

                } else {

                    $this->render_slot_list(
                        $room
                    );

                }

            /*
             * Display available rooms.
             */

            } else {

                $this->render_room_list(

                    $event,

                    $rooms

                );

            }

            ?>

        </div>

        <?php

        return ob_get_clean();

    }
    
    /**
     * Render the public event header.
     */
    private function render_event_header(
        $event,
        $settings
    ) {

        ?>

        <header class="eza-event-header">

            <?php if (
                ! empty(
                    $settings->show_event_title
                )
            ) : ?>

                <h2 class="eza-event-title">

                    <?php

                    echo esc_html(
                        $event->title
                    );

                    ?>

                </h2>

            <?php endif; ?>

            <?php if (
                ! empty(
                    $event->location
                )
            ) : ?>

                <div class="eza-event-meta">

                    <span class="eza-event-location-label">

                        Location:

                    </span>

                    <?php

                    echo esc_html(
                        $event->location
                    );

                    ?>

                </div>

            <?php endif; ?>

            <?php if (
                
                $settings->show_description &&
                
                ! empty(
                    $event->description
                )
            ) : ?>

                <div class="eza-event-description">

                    <?php

                    echo wp_kses_post(
                        wpautop(
                            wp_kses_post(
                                $event->description
                            )
                        )
                    );

                    ?>

                </div>

            <?php endif; ?>

        </header>

        <?php

    }
    
    /**
     * Render the room selection page.
     *
     * @param object $event Event object.
     * @param array  $rooms Room objects.
     */
    private function render_room_list(
        $event,
        $rooms
    ) {

        $settings =
            EZAU_Event_Settings::get(
                $event->id
            );

        ?>

        <section class="eza-room-selection">

            <header class="eza-page-header">

                <h3 class="eza-section-title">

                    Select a Room

                </h3>

            </header>

            <?php if ( empty( $rooms ) ) : ?>

                <div class="eza-room-card">

                    <p>

                        No audition rooms are available.

                    </p>

                </div>

            <?php else : ?>

                <div class="eza-room-grid">

                    <?php foreach ( $rooms as $room ) : ?>

                        <article class="eza-room-card">

                            <div class="eza-card-body">

                                <?php if (
                                    $settings->show_room_names
                                ) : ?>

                                    <h4 class="eza-room-title">

                                        <?php

                                        echo esc_html(
                                            $room->name
                                        );

                                        ?>

                                    </h4>

                                <?php endif; ?>

                                <?php if (
                                    ! empty(
                                        $room->description
                                    )
                                ) : ?>

                                    <div class="eza-room-description">

                                        <?php

                                        echo wp_kses_post(
                                            wpautop(
                                                esc_html(
                                                    $room->description
                                                )
                                            )
                                        );

                                        ?>

                                    </div>

                                <?php endif; ?>

                            </div>

                            <footer class="eza-card-actions">

                                <a
                                    href="<?php echo esc_url(
                                        add_query_arg(
                                            array(
                                                'ezau_room' => $room->id,
                                            )
                                        )
                                    ); ?>"
                                    class="eza-button"
                                >

                                    Select Room

                                </a>

                            </footer>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

        <?php

    }
    
    /**
     * Render the slot list for a room.
     *
     * @param object $room Room object.
     */
    private function render_slot_list(
        $room
    ) {

        $slots =
            EZAU_Slot::get_by_room(
                $room->id
            );

        $rooms =
            EZAU_Room::get_by_event(
                $room->event_id
            );

        $single_room =
            count(
                $rooms
            ) === 1;

        $settings =
            EZAU_Event_Settings::get(
                $room->event_id
            );

        $slots_by_date = array();

        foreach (
            $slots as $slot
        ) {

            $date_key =
                substr(
                    $slot->slot_time,
                    0,
                    10
                );

            if (
                ! isset(
                    $slots_by_date[
                        $date_key
                    ]
                )
            ) {

                $slots_by_date[
                    $date_key
                ] = array();

            }

            $slots_by_date[
                $date_key
            ][] = $slot;

        }

        ?>

        <nav class="eza-page-nav">

            <?php if ( $single_room ) : ?>

                <a
                    href="<?php echo esc_url(
                        add_query_arg(
                            'ezau_home',
                            1,
                            remove_query_arg(
                                array(
                                    'ezau_room',
                                    'ezau_slot',
                                )
                            )
                        )
                    ); ?>"
                >

                    &larr; Back

                </a>

            <?php else : ?>

                <a
                    href="<?php echo esc_url(
                        remove_query_arg(
                            'ezau_room'
                        )
                    ); ?>"
                >

                    &larr; Back

                </a>

            <?php endif; ?>

        </nav>

        <section class="eza-slot-selection">

            <?php if (
                $settings->show_room_names
            ) : ?>

                <header class="eza-page-header">

                    <h3 class="eza-section-title">

                        <?php

                        echo esc_html(
                            $room->name
                        );

                        ?>

                    </h3>

                    <?php if (
                        ! empty(
                            $room->description
                        )
                    ) : ?>

                        <div class="eza-room-description">

                            <?php

                            echo wp_kses_post(
                                wpautop(
                                    esc_html(
                                        $room->description
                                    )
                                )
                            );

                            ?>

                        </div>

                    <?php endif; ?>

                </header>

            <?php endif; ?>

            <?php if (
                empty(
                    $slots_by_date
                )
            ) : ?>

                <div class="eza-slot-card">

                    <p>

                        No audition times are available.

                    </p>

                </div>

            <?php else : ?>

                <div class="eza-slot-grid">

                    <?php foreach (
                        $slots_by_date as
                        $date_slots
                    ) : ?>

                        <article class="eza-slot-card">

                            <div class="eza-card-body">

                                <div class="eza-slot-date">

                                    <?php

                                    echo esc_html(
                                        EZAU_Date_Time::format_slot_date(
                                            $date_slots[0]->slot_time
                                        )
                                    );

                                    ?>

                                </div>

                                <div class="eza-slot-list">

                                    <?php foreach (
                                        $date_slots as $slot
                                    ) : ?>

                                        <div
                                            class="eza-slot-row"
                                            style="
                                                display:flex;
                                                align-items:center;
                                                justify-content:space-between;
                                                gap:16px;
                                                padding:10px 0;
                                                border-top:1px solid #ececec;
                                            "
                                        >

                                            <div>

                                                <div
                                                    class="eza-slot-time"
                                                    style="
                                                        font-size:1.25rem;
                                                    "
                                                >

                                                    <?php

                                                    echo esc_html(
                                                        EZAU_Date_Time::format_slot_time(
                                                            $slot->slot_time
                                                        )
                                                    );

                                                    ?>

                                                </div>

                                                <?php

                                                if (

                                                    $slot->status ===
                                                        EZAU_Slot::STATUS_RESERVED &&

                                                    $settings->show_reserved_names

                                                ) {

                                                    $reservation =
                                                        EZAU_Reservation::get_by_slot(
                                                            $slot->id
                                                        );

                                                    if (
                                                        $reservation
                                                    ) {

                                                        ?>

                                                        <div
                                                            class="eza-slot-reserved-name"
                                                        >

                                                            <?php

                                                            echo esc_html(
                                                                trim(
                                                                    $reservation->first_name .
                                                                    ' ' .
                                                                    $reservation->last_name
                                                                )
                                                            );

                                                            ?>

                                                        </div>

                                                        <?php

                                                    }

                                                }

                                                ?>

                                            </div>

                                            <div>

                                                <?php

                                                switch (
                                                    $slot->status
                                                ) {

                                                    case EZAU_Slot::STATUS_AVAILABLE:

                                                        ?>

                                                        <a
                                                            href="<?php echo esc_url(
                                                                add_query_arg(
                                                                    array(
                                                                        'ezau_slot' =>
                                                                            $slot->id,
                                                                    )
                                                                )
                                                            ); ?>"
                                                            class="eza-button"
                                                        >

                                                            Reserve

                                                        </a>

                                                        <?php

                                                        break;

                                                    case EZAU_Slot::STATUS_PENDING:

                                                        ?>

                                                        <span
                                                            class="eza-button eza-button-disabled"
                                                        >

                                                            Pending Verification

                                                        </span>

                                                        <?php

                                                        break;

                                                    case EZAU_Slot::STATUS_RESERVED:

                                                        ?>

                                                        <span
                                                            class="eza-button eza-button-disabled"
                                                        >

                                                            Reserved

                                                        </span>

                                                        <?php

                                                        break;

                                                    case EZAU_Slot::STATUS_BREAK:

                                                        ?>

                                                        <span
                                                            class="eza-slot-break"
                                                        >

                                                            Break

                                                        </span>

                                                        <?php

                                                        break;

                                                    case EZAU_Slot::STATUS_CLOSED:

                                                        ?>

                                                        <span
                                                            class="eza-slot-closed"
                                                        >

                                                            Closed

                                                        </span>

                                                        <?php

                                                        break;

                                                }

                                                ?>

                                            </div>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

        <?php

    }
    
    private function render_public_reservation_form(
        $slot,
        $event
    ) {

        $form_token =
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
            isset( $_GET['ezau_form_token'] )
                ? sanitize_text_field(
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                    wp_unslash( $_GET['ezau_form_token'] )
                )
                : '';

        if ( ! EZAU_Form_State::is_valid_token( $form_token ) ) {

            $form_token =
                EZAU_Form_State::create_token();

        }

        $form_data =
            EZAU_Form_State::get(
                'reservation_public_' .
                $slot->id .
                '_' .
                $form_token
            );

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        $settings =
            EZAU_Event_Settings::get(
                $room->event_id
            );

        $rooms =
            EZAU_Room::get_by_event(
                $room->event_id
            );

        $single_room =
            count(
                $rooms
            ) === 1;

        ?>

        <nav class="eza-page-nav">

            <?php if ( $single_room ) : ?>

                <a
                    href="<?php echo esc_url(
                        remove_query_arg(
                            array(
                                'ezau_slot',
                                'ezau_room',
                            )
                        )
                    ); ?>"
                >
                    &larr; Back
                </a>

            <?php else : ?>

                <a
                    href="<?php echo esc_url(
                        remove_query_arg(
                            'ezau_slot',
                            add_query_arg(
                                array(
                                    'ezau_room' => $slot->room_id,
                                )
                            )
                        )
                    ); ?>"
                >
                    &larr; Back
                </a>

            <?php endif; ?>

        </nav>

        <?php

        $has_ezau_error =
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only error message returned in the public URL; nonce is not applicable.
            isset( $_GET['ezau_error'] );

        $ezau_error =
            $has_ezau_error
                ? sanitize_text_field(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only error message returned in the public URL; nonce is not applicable.
                        $_GET['ezau_error']
                    )
                )
                : '';

        if ( $has_ezau_error ) {

            ?>

            <div class="eza-error">

                <?php

                echo esc_html(
                    $ezau_error
                );

                ?>

            </div>

            <?php

        }

        ?>

        <section class="eza-reservation-card">

            <header class="eza-page-header">

                <h3 class="eza-section-title">

                    Reserve This Audition Time

                </h3>

                <div class="eza-reservation-summary">

                    <div class="eza-summary-date">

                        <?php

                        echo esc_html(
                            EZAU_Date_Time::format_slot_date(
                                $slot->slot_time
                            )
                        );

                        ?>

                    </div>

                    <div class="eza-summary-time">

                        <?php

                        echo esc_html(
                            EZAU_Date_Time::format_slot_time(
                                $slot->slot_time
                            )
                        );

                        ?>

                    </div>

                </div>

            </header>

            <form
                method="post"
                class="eza-form"
            >
                
            <?php

            wp_nonce_field(
                'ezau_public_reservation',
                'ezau_nonce'
            );

            ?>

            <input
                type="hidden"
                name="ezau_action"
                value="reserve_slot"
            >

            <input
                type="hidden"
                name="slot_id"
                value="<?php echo esc_attr(
                    $slot->id
                ); ?>"
            >

            <input
                type="hidden"
                name="event_id"
                value="<?php echo esc_attr(
                    $event->id
                ); ?>"
            >

            <input
                type="hidden"
                name="ezau_form_token"
                value="<?php echo esc_attr(
                    $form_token
                ); ?>"
            >
                
            <div class="eza-form-group">

                <label
                    class="eza-label"
                    for="eza-first-name"
                >
                    First Name
                </label>

                <input
                    id="eza-first-name"
                    class="eza-input"
                    type="text"
                    name="first_name"
                    value="<?php echo esc_attr(
                        $form_data['first_name']
                            ?? ''
                    ); ?>"
                    required
                >

            </div>

            <div class="eza-form-group">

                <label
                    class="eza-label"
                    for="eza-last-name"
                >
                    Last Name
                </label>

                <input
                    id="eza-last-name"
                    class="eza-input"
                    type="text"
                    name="last_name"
                    value="<?php echo esc_attr(
                        $form_data['last_name']
                            ?? ''
                    ); ?>"
                    required
                >

            </div>

            <div class="eza-form-group">

                <label
                    class="eza-label"
                    for="eza-email"
                >
                    Email Address
                </label>

                <input
                    id="eza-email"
                    class="eza-input"
                    type="email"
                    name="email"
                    value="<?php echo esc_attr(
                        $form_data['email']
                            ?? ''
                    ); ?>"
                    required
                >

            </div>

            <?php if (
                $settings->show_phone
            ) : ?>

                <div class="eza-form-group">

                    <label
                        class="eza-label"
                        for="eza-phone"
                    >
                        Phone<?php if ( ! $settings->require_phone ) : ?> (optional)<?php endif; ?>
                    </label>

                    <input
                        id="eza-phone"
                        class="eza-input eza-phone-field"
                        type="tel"
                        name="phone"
                        value="<?php echo esc_attr(
                            $form_data['phone']
                                ?? ''
                        ); ?>"
                        <?php if (
                            $settings->require_phone
                        ) : ?>
                            required
                        <?php endif; ?>
                    >

                </div>

            <?php endif; ?>

            <?php if (
                $settings->show_notes
            ) : ?>

                <div class="eza-form-group">

                    <label
                        class="eza-label"
                        for="eza-notes"
                    >
                        Notes (optional)
                    </label>

                    <textarea
                        id="eza-notes"
                        class="eza-textarea"
                        name="notes"
                        rows="5"
                    ><?php echo esc_textarea(
                        $form_data['notes']
                            ?? ''
                    ); ?></textarea>

                </div>

            <?php endif; ?>

            <div class="eza-form-actions">

                <button
                    type="submit"
                    class="eza-button"
                >
                    Reserve Audition Time
                </button>

            </div>

            </form>

        </section>

        <?php

        if (
            $settings->show_phone
        ) {

        }

    }
    
    /**
     * Render the public cancellation confirmation page.
     */
    private function render_cancel_confirmation(
        $reservation
    ) {

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        $settings =
            EZAU_Event_Settings::get(
                $room->event_id
            );

        ?>

        <section class="eza-reservation-card">

            <header class="eza-page-header">

                <h3 class="eza-section-title">

                    Cancel Reservation

                </h3>

            </header>

            <div class="eza-reservation-summary">

                <div class="eza-summary-date">

                    <?php

                    echo esc_html(
                        EZAU_Date_Time::format_slot_date(
                            $slot->slot_time
                        )
                    );

                    ?>

                </div>

                <div class="eza-summary-time">

                    <?php

                    echo esc_html(
                        EZAU_Date_Time::format_slot_time(
                            $slot->slot_time
                        )
                    );

                    ?>

                </div>

                <?php if ( $settings->show_room_names ) : ?>

                    <div class="eza-summary-room">

                        <strong>

                            Room

                        </strong>

                        <br>

                        <?php

                        echo esc_html(
                            $room->name
                        );

                        ?>

                    </div>

                <?php endif; ?>

            </div>

            <div class="eza-form-actions">

                <a
                    href="<?php echo esc_url(
                        remove_query_arg(
                            array(
                                'ezau_action',
                                'token',
                            )
                        )
                    ); ?>"
                    class="eza-button"
                >
                    &larr; Return to Audition Times
                </a>

                <?php if (
                    $settings->allow_cancellation
                ) : ?>

                    <form
                        method="post"
                        onsubmit="return confirm(
                            'Are you sure you want to cancel this reservation?'
                        );"
                    >

                        <?php

                        wp_nonce_field(
                            'ezau_public_cancel',
                            'ezau_nonce'
                        );

                        ?>

                        <input
                            type="hidden"
                            name="ezau_action"
                            value="cancel_reservation"
                        >

                        <input
                            type="hidden"
                            name="token"
                            value="<?php echo esc_attr(
                                $reservation->reservation_token
                            ); ?>"
                        >

                        <br />

                        <button
                            type="submit"
                            class="eza-button"
                        >
                            Cancel Reservation
                        </button>

                    </form>

                <?php endif; ?>

            </div>

        </section>

        <?php

    }
    
    /**
     * Render the reservation confirmed page.
     */
    private function render_reservation_confirmed(
        $email_failed = false
    ) {

        ?>

        <section class="eza-reservation-card">

            <div class="<?php echo $email_failed ? 'eza-warning' : 'eza-success'; ?>">

                <h3>

                    Reservation Confirmed

                </h3>

                <p>

                    Thank you! Your audition slot has been reserved successfully.

                </p>

                <?php if ( $email_failed ) : ?>

                    <p>

                        We could not send the confirmation email to the email address you provided. Please contact the event administrator if you need a copy of your confirmation details.

                    </p>

                <?php else : ?>

                    <p>

                        A confirmation email has been sent to the email address you provided.

                    </p>

                <?php endif; ?>

            </div>

            <?php

            $this->render_return_button();

            ?>

        </section>

        <?php

    }
    
    /**
     * Render the verification required page.
     */
    private function render_verify_sent() {

        ?>

        <section class="eza-reservation-card">

            <div class="eza-success">

                <h3>

                    One More Step

                </h3>

                <p>

                    Thank you! Your audition time has been temporarily reserved.

                </p>

                <p>

                    We've sent a verification email to the email address you provided.

                </p>

                <p>

                    Please click the verification link in that email to confirm your reservation.

                </p>

            </div>

            <?php

            $this->render_return_button();

            ?>

        </section>

        <?php

    }
    
    /**
     * Render the public verification confirmation page.
     *
     * @param object $reservation Reservation object.
     * @param string $token       Reservation token.
     */
    private function render_verification_confirmation(
        $reservation,
        $token
    ) {

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        $room =
            $slot
                ? EZAU_Room::get(
                    $slot->room_id
                )
                : null;

        ?>

        <section class="eza-reservation-card">

            <header class="eza-page-header">

                <h3 class="eza-section-title">

                    Verify Reservation

                </h3>

            </header>

            <div class="eza-reservation-summary">

                <?php if ( $slot ) : ?>

                    <div class="eza-summary-date">

                        <?php

                        echo esc_html(
                            EZAU_Date_Time::format_slot_date(
                                $slot->slot_time
                            )
                        );

                        ?>

                    </div>

                    <div class="eza-summary-time">

                        <?php

                        echo esc_html(
                            EZAU_Date_Time::format_slot_time(
                                $slot->slot_time
                            )
                        );

                        ?>

                    </div>

                    <?php if ( $room ) : ?>

                        <div class="eza-summary-room">

                            <?php echo esc_html( $room->name ); ?>

                        </div>

                    <?php endif; ?>

                <?php endif; ?>

            </div>

            <p>

                Please confirm that you want to verify this audition reservation.

            </p>

            <form method="post">

                <input
                    type="hidden"
                    name="ezau_action"
                    value="verify_reservation"
                >

                <input
                    type="hidden"
                    name="token"
                    value="<?php echo esc_attr( $token ); ?>"
                >

                <?php

                wp_nonce_field(
                    'ezau_public_verification',
                    'ezau_nonce'
                );

                ?>

                <div class="eza-form-actions">

                    <button
                        type="submit"
                        class="eza-button"
                    >
                        Verify Reservation
                    </button>

                </div>

            </form>

        </section>

        <?php

    }

    /**
     * Render the verification success page.
     */
    private function render_verification_success(
        $already_verified = false
    ) {

        ?>

        <section class="eza-reservation-card">

            <div class="eza-success">

                <?php if ( $already_verified ) : ?>

                    <h3>

                        Already Verified

                    </h3>

                    <p>

                        This reservation has already been verified and confirmed.

                    </p>

                <?php else : ?>

                    <h3>

                        Reservation Confirmed

                    </h3>

                    <p>

                        Thank you! Your email address has been verified and your audition reservation has been confirmed.

                    </p>

                    <p>

                        We look forward to seeing you!

                    </p>

                <?php endif; ?>

            </div>
            
            <?php

            $this->render_return_button();

            ?>

        </section>

        <?php

    }
    
    /**
     * Render a verification error page.
     */
    private function render_verification_error(
        $title,
        array $messages
    ) {

        ?>

        <section class="eza-reservation-card">

            <div class="eza-warning">

                <h3>

                    <?php

                    echo esc_html(
                        $title
                    );

                    ?>

                </h3>

                <?php foreach (
                    $messages as $message
                ) : ?>

                    <p>

                        <?php

                        echo esc_html(
                            $message
                        );

                        ?>

                    </p>

                <?php endforeach; ?>

            </div>
            
            <?php

            $this->render_return_button();

            ?>

        </section>

        <?php

    }
    
    public function process_public_reservation()
    {

        if (
            ! isset( $_POST['ezau_action'] ) ||
            sanitize_key( wp_unslash( $_POST['ezau_action'] ?? '' ) ) !== 'reserve_slot'
        ) {

            return;

        }

        if (
            ! isset( $_POST['ezau_nonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['ezau_nonce']
                    )
                ),
                'ezau_public_reservation'
            )
        ) {

            wp_die(
                'Security check failed.'
            );

        }

        $slot_id =
            intval(
                wp_unslash(
                    $_POST['slot_id'] ?? 0
                )
            );

        $slot =
            EZAU_Slot::get(
                $slot_id
            );

        if ( ! $slot ) {

            wp_die(
                'Slot not found.'
            );

        }

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        if ( ! $room ) {

            wp_die(
                'Room not found.'
            );

        }

        $submitted_event_id =
            intval(
                $_POST['event_id'] ?? 0
            );

        if (
            ! $submitted_event_id ||
            $submitted_event_id !== intval( $room->event_id )
        ) {

            wp_die(
                'Invalid event for this audition slot.'
            );

        }

        $event =
            EZAU_Event::get(
                $room->event_id
            );

        if ( ! $event ) {

            wp_die(
                'Event not found.'
            );

        }

        if (
            ! EZAU_Event::can_accept_reservations(
                $event
            )
        ) {

            wp_die(
                esc_html(
                    EZAU_Event::get_public_status_message(
                        $event
                    )
                )
            );

        }

        $settings =
            EZAU_Event_Settings::get(
                $event->id
            );

        if ( ! $settings ) {

            wp_die(
                'Event settings not found.'
            );

        }

        $reservation_status =
            $settings->require_email_verification
                ? 'pending'
                : 'confirmed';

        if (
            $slot->status !== EZAU_Slot::STATUS_AVAILABLE
        ) {

            wp_die(
                'Sorry, this audition slot has already been reserved.'
            );

        }

        $error =
            EZAU_Reservation_Validator::validate(
                EZAU_Form_Helpers::sanitize_post_data( $_POST )
            );

        if ( $error ) {

            $form_token =
                isset( $_POST['ezau_form_token'] )
                    ? sanitize_text_field(
                        wp_unslash( $_POST['ezau_form_token'] )
                    )
                    : '';

            if ( ! EZAU_Form_State::is_valid_token( $form_token ) ) {

                $form_token =
                    EZAU_Form_State::create_token();

            }

            EZAU_Form_State::save(
                'reservation_public_' .
                $slot_id .
                '_' .
                $form_token,
                array(

                    'first_name' => sanitize_text_field(
                        wp_unslash( $_POST['first_name'] ?? '' )
                    ),

                    'last_name' => sanitize_text_field(
                        wp_unslash( $_POST['last_name'] ?? '' )
                    ),

                    'email' => sanitize_email(
                        wp_unslash( $_POST['email'] ?? '' )
                    ),

                    'phone' => sanitize_text_field(
                        wp_unslash( $_POST['phone'] ?? '' )
                    ),

                    'notes' => sanitize_textarea_field(
                        wp_unslash( $_POST['notes'] ?? '' )
                    ),

                )
            );

            EZAU_Form_State::redirect_with_error(
                add_query_arg(
                    array(

                        'ezau_room' =>
                            $slot->room_id,

                        'ezau_slot' =>
                            $slot_id,

                        'ezau_form_token' =>
                            $form_token,

                    ),
                    remove_query_arg(
                        array(
                            'ezau_confirm',
                            'ezau_form_token',
                        )
                    )
                ),
                $error
            );

        }

        $reservation_id =
            EZAU_Reservation::create(
                array(

                    'slot_id' =>
                        $slot_id,

                    'first_name' =>
                        sanitize_text_field(
                            wp_unslash(
                                $_POST['first_name'] ?? ''
                            )
                        ),

                    'last_name' =>
                        sanitize_text_field(
                            wp_unslash(
                                $_POST['last_name'] ?? ''
                            )
                        ),

                    'email' =>
                        sanitize_email(
                            wp_unslash(
                                $_POST['email'] ?? ''
                            )
                        ),

                    'phone' =>
                        sanitize_text_field(
                            wp_unslash(
                                $_POST['phone'] ?? ''
                            )
                        ),

                    'notes' =>
                        sanitize_textarea_field(
                            wp_unslash(
                                $_POST['notes'] ?? ''
                            )
                        ),

                    'status' =>
                        $reservation_status,

                )
            );

        if (
            ! $reservation_id
        ) {

            wp_die(
                'Unable to save reservation.'
            );

        }

        if (
            $settings->require_email_verification
        ) {

            $verification_email_sent =
                EZAU_Mailer::send_reservation_verification(
                    $reservation_id
                );

            if ( ! $verification_email_sent ) {

                wp_safe_redirect(

                    add_query_arg(

                        array(

                            'ezau_verify_failed' => 1,

                        ),

                        remove_query_arg(

                            array(

                                'ezau_room',

                                'ezau_slot',

                            )

                        )

                    )

                );

                exit;

            }

        } else {

            $confirmation_email_sent =
                EZAU_Mailer::send_reservation_confirmation(
                    $reservation_id
                );

        }

        if (
            $settings->require_email_verification
        ) {

            wp_safe_redirect(

                add_query_arg(

                    array(

                        'ezau_verify_sent' => 1,

                    ),

                    remove_query_arg(

                        array(

                            'ezau_room',

                            'ezau_slot',

                        )

                    )

                )

            );

        } else {

            wp_safe_redirect(

                add_query_arg(

                    $confirmation_email_sent
                        ? array(
                            'ezau_confirm' => 1,
                        )
                        : array(
                            'ezau_confirm' => 1,
                            'ezau_confirm_email_failed' => 1,
                        ),

                    remove_query_arg(

                        array(

                            'ezau_room',

                            'ezau_slot',

                        )

                    )

                )

            );

        }

        exit;

    }
    
    /**
     * Render a button that returns to the audition event.
     */
    private function render_return_button() {

        ?>

        <div class="eza-form-actions">

            <a
                href="<?php echo esc_url(
                    remove_query_arg(
                        array(
                            'ezau_action',
                            'token',
                            'ezau_confirm',
                            'ezau_verify_sent',
                            'ezau_verify_failed',
                            'ezau_cancelled',
                            'ezau_confirm_email_failed',
                            'ezau_cancel_email_failed',
                            'ezau_room',
                            'ezau_slot',
                        )
                    )
                ); ?>"
                class="eza-button"
            >
                &larr; Return to Auditions
            </a>

        </div>

        <?php

    }
    
    public function process_public_verification()
    {

        if (
            ! isset( $_POST['ezau_action'] ) ||
            sanitize_key( wp_unslash( $_POST['ezau_action'] ?? '' ) ) !== 'verify_reservation'
        ) {

            return;

        }

        if (
            ! isset( $_POST['ezau_nonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['ezau_nonce']
                    )
                ),
                'ezau_public_verification'
            )
        ) {

            wp_die(
                'Security check failed.'
            );

        }

        $token =
            sanitize_text_field(
                wp_unslash(
                    $_POST['token'] ?? ''
                )
            );

        if ( ! $token ) {

            wp_die(
                'Invalid verification link.'
            );

        }

        $reservation =
            EZAU_Reservation::get_by_token(
                $token
            );

        if ( ! $reservation ) {

            wp_die(
                'Reservation not found.'
            );

        }

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        if ( ! $slot ) {

            wp_die(
                'The audition slot associated with this reservation could not be found.'
            );

        }

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        if ( ! $room ) {

            wp_die(
                'The audition room associated with this reservation could not be found.'
            );

        }

        $event =
            EZAU_Event::get(
                $room->event_id
            );

        if ( ! $event ) {

            wp_die(
                'The audition event associated with this reservation could not be found.'
            );

        }

        if (
            EZAU_Reservation::STATUS_CONFIRMED ===
            $reservation->status
        ) {

            wp_safe_redirect(
                add_query_arg(
                    array(
                        'ezau_confirm' => 1,
                    ),
                    remove_query_arg(
                        array(
                            'ezau_action',
                            'token',
                        )
                    )
                )
            );

            exit;

        }

        if (
            EZAU_Reservation::STATUS_EXPIRED ===
            $reservation->status
        ) {

            wp_safe_redirect(
                add_query_arg(
                    array(
                        'ezau_action' => 'verify',
                        'token' => $token,
                    )
                )
            );

            exit;

        }

        if (
            EZAU_Reservation::STATUS_CANCELLED ===
            $reservation->status
        ) {

            wp_safe_redirect(
                add_query_arg(
                    array(
                        'ezau_action' => 'verify',
                        'token' => $token,
                    )
                )
            );

            exit;

        }

        if (
            EZAU_Reservation::STATUS_PENDING !==
            $reservation->status
        ) {

            wp_die(
                'Invalid verification link.'
            );

        }

        if (
            $slot->status !== EZAU_Slot::STATUS_PENDING
        ) {

            wp_die(
                'This audition slot is no longer available for verification.'
            );

        }

        $result =
            EZAU_Reservation::verify(
                $token
            );

        if (
            ! $result['success']
        ) {

            wp_safe_redirect(
                add_query_arg(
                    array(
                        'ezau_action' => 'verify',
                        'token' => $token,
                    ),
                    remove_query_arg(
                        array(
                            'ezau_confirm',
                            'ezau_verify_sent',
                        )
                    )
                )
            );

            exit;

        }

        $confirmation_email_sent =
            EZAU_Mailer::send_reservation_confirmation(
                $result['reservation']->id
            );

        wp_safe_redirect(
            add_query_arg(
                $confirmation_email_sent
                    ? array(
                        'ezau_confirm' => 1,
                    )
                    : array(
                        'ezau_confirm' => 1,
                        'ezau_confirm_email_failed' => 1,
                    ),
                remove_query_arg(
                    array(
                        'ezau_action',
                        'token',
                    )
                )
            )
        );

        exit;

    }

    public function process_public_cancellation()
    {

        if (
            ! isset(
                $_POST['ezau_action']
            ) ||
            sanitize_key( wp_unslash( $_POST['ezau_action'] ?? '' ) ) !==
                'cancel_reservation'
        ) {

            return;

        }

        if (
            ! isset(
                $_POST['ezau_nonce']
            ) ||
            ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['ezau_nonce']
                    )
                ),
                'ezau_public_cancel'
            )
        ) {

            wp_die(
                'Security check failed.'
            );

        }

        $token =
            sanitize_text_field(
                wp_unslash(
                    $_POST['token'] ?? ''
                )
            );

        if ( ! $token ) {

            wp_die(
                'Invalid reservation link.'
            );

        }

        $reservation =
            EZAU_Reservation::get_by_token(
                $token
            );

        if (
            ! $reservation
        ) {

            wp_die(
                'Reservation not found.'
            );

        }

        $slot =
            EZAU_Slot::get(
                $reservation->slot_id
            );

        if ( ! $slot ) {

            wp_die(
                'The audition slot associated with this reservation could not be found.'
            );

        }

        $room =
            EZAU_Room::get(
                $slot->room_id
            );

        if ( ! $room ) {

            wp_die(
                'The audition room associated with this reservation could not be found.'
            );

        }

        $settings =
            EZAU_Event_Settings::get(
                $room->event_id
            );

        if ( ! $settings ) {

            wp_die(
                'The event settings associated with this reservation could not be found.'
            );

        }

        if (
            ! $settings->allow_cancellation
        ) {

            wp_safe_redirect(

                add_query_arg(

                    array(

                        'ezau_action' => 'cancel',

                        'token' => $token,

                    )

                )

            );

            exit;

        }

        if (
            EZAU_Reservation::STATUS_CANCELLED ===
            $reservation->status
        ) {

            $this->render_verification_error(

                'Reservation Already Cancelled',

                array(

                    'This reservation has already been cancelled and can no longer be cancelled again.',

                )

            );

            exit;

        }

        if (
            ! EZAU_Reservation::cancel(
                $reservation
            )
        ) {

            wp_die(
                'Unable to cancel reservation.'
            );

        }

        $cancellation_email_sent =
            EZAU_Mailer::send_reservation_cancellation(
                $reservation->id
            );

        wp_safe_redirect(
            add_query_arg(
                $cancellation_email_sent
                    ? array(
                        'ezau_cancelled' => 1,
                    )
                    : array(
                        'ezau_cancelled' => 1,
                        'ezau_cancel_email_failed' => 1,
                    ),
                remove_query_arg(
                    array(
                        'ezau_action',
                        'token',
                    )
                )
            )
        );

        exit;

    }
    
}