<?php

namespace Zeventra\Frontend;

if (!defined('ABSPATH')) exit;

use Zeventra\Helper;
use Zeventra_EB_Booking_Functions;
use Zeventra_EB_Booking_Pages;

class Shortcodes {

    public function __construct() {
        add_shortcode('event_builder_full_calendar', array($this, 'zozo_ec_calendar_shortcode'));
        add_shortcode('event_builder_full_calendar2', array($this, 'zozo_ecv_calendar_shortcode'));
        add_shortcode('zeventra_grid_view', array($this, 'zeventra_grid_view_shortcode'));
        add_shortcode('zeventra_list_view', array($this, 'zeventra_list_view_shortcode'));

        add_action('wp_footer', array($this, 'zozo_eb_append_event_modal'));

        add_action('wp_enqueue_scripts', array($this, 'zozo_eb_enqueue_fontawesome_zozo_modal'));

        add_action('wp_ajax_zozo_calendar_booking_modal',array($this,'booking_modal',));
        add_action('wp_ajax_nopriv_zozo_calendar_booking_modal',array($this,'booking_modal'));
    }

    public function booking_modal() {
        check_ajax_referer( 'zozo_frontend_event', 'nonce' );

        $event_id = absint( isset( $_POST['event_id'] ) ? wp_unslash( $_POST['event_id'] ) : 0 );
        if ( ! $event_id ) {
            wp_send_json_error();
        }

        if ( 'zozo_event' !== get_post_type( $event_id ) ) {
            wp_send_json_error(
                array( 'msg' => __( 'Invalid event.', 'zeventra' ) )
            );
        }

        $price = (float) get_post_meta( $event_id, '_zozo_ticket_price', true );
        $available = 0;
        $max = 0;

        if ( class_exists( 'Zeventra_EB_Booking_Functions' ) ) {
            $price = Zeventra_EB_Booking_Functions::get_event_ticket_price( $event_id );
            $available = Zeventra_EB_Booking_Functions::get_available_seats( $event_id );
            $max = Zeventra_EB_Booking_Functions::get_max_bookable_quantity( $event_id ); 
        }

        $available_display = ( PHP_INT_MAX === $available ) ? $max : (int) $available;
        $booking_type = $price > 0 ? 'paid' : 'free';
        $payment_required = ( $price > 0 );
        $has_payment_method = false;

        $booking_window_state   = 'open';
        $is_logged_in           = is_user_logged_in();
        $is_sold_out            = ( $max < 1 );
        $booking_window_message = '';
        // Authoritative closed/unavailable copy (mirrors booking form page).
        $booking_closed_message = '';

        if ( class_exists( 'Zeventra_EB_Booking_Functions' ) ) {
            $booking_type           = Zeventra_EB_Booking_Functions::derive_booking_type_from_price( $price );
            $payment_required       = Zeventra_EB_Booking_Functions::is_payment_required( $booking_type, $price );
            $has_payment_method     = Zeventra_EB_Booking_Functions::has_available_payment_method();
            $booking_window_state   = Zeventra_EB_Booking_Functions::get_booking_window_state( $event_id );
            $booking_window_message = Zeventra_EB_Booking_Functions::get_booking_window_message( $booking_window_state );

            if ( ! Zeventra_EB_Booking_Functions::is_booking_enabled( $event_id ) ) {
                $booking_closed_message = __( 'Booking is not available for this event.', 'zeventra' );
            } elseif ( ! Zeventra_EB_Booking_Functions::is_booking_open( $event_id ) ) {
                $booking_closed_message = __( 'Bookings are currently closed.', 'zeventra' );
            } elseif (
                function_exists( 'zozo_eb_is_booking_available_by_occurrence' )
                && ! zozo_eb_is_booking_available_by_occurrence( $event_id )
            ) {
                $booking_closed_message = __( 'Booking is not available for this event.', 'zeventra' );
            }
        }

        $block_paid_booking = ( $payment_required && ! $has_payment_method );

        $symbol = function_exists( 'zozo_eb_get_event_currency_symbol' ) ? zozo_eb_get_event_currency_symbol( $event_id ) : '$';

        $formatted_price = __( 'Free', 'zeventra' );
        
        if ( $payment_required ) {
            if ( function_exists( 'zozo_eb_format_event_price' ) ) {
                $formatted_price = zozo_eb_format_event_price( $price, $event_id );
            } else {
                $formatted_price = number_format_i18n( $price, 2 );
            }
        }

        ob_start();
        ?>
            <div class="zozo-calendar-booking">
                <div class="zozo-booking-header">
                    <h4 class="zozo-booking-subtitle">
                        <?php esc_html_e( 'Complete your ticket booking below.', 'zeventra' ); ?>
                    </h4>
                </div>
                <?php if ( '' !== $booking_closed_message ) : ?>
                    <div class="zozo-booking-notice">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <?php echo esc_html( $booking_closed_message ); ?>
                    </div>
                <?php elseif ( '' !== $booking_window_message ) : ?>
                    <div class="zozo-booking-notice">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <?php echo esc_html( $booking_window_message ); ?>
                    </div>
                <?php elseif ( ! $is_logged_in ) : ?>
                    <div class="zozo-booking-notice">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <?php echo esc_html__( 'You must be logged in to book this event.', 'zeventra' ); ?>
                        <button type="button" class="zozo-booking-open-login" data-zozo-login-context="booking" data-event-id="<?php echo esc_attr( (string) $event_id ); ?>" data-zozo-booking-refresh="modal">
                            <?php esc_html_e( 'Log in', 'zeventra' ); ?>
                        </button>
                    </div>
                <?php elseif ( $is_sold_out ) : ?>
                    <div class="zozo-booking-notice"><i class="fa-solid fa-triangle-exclamation"></i><?php esc_html_e( 'Sold Out', 'zeventra' ); ?></div>
                <?php else : ?>
                    <div class="zozo-ticket-summary">
                        <div class="zozo-ticket-summary-row">
                            <span><?php esc_html_e('Ticket Price', 'zeventra'); ?></span>
                            <strong class="zozo-ticket-price"><?php echo esc_html( $formatted_price ); ?></strong>
                        </div>
                        <div class="zozo-ticket-summary-row">
                            <span><?php esc_html_e('Quantity', 'zeventra'); ?></span>
                            <strong class="zozo-ticket-qty-text">1</strong>
                        </div>
                        <div class="zozo-ticket-summary-row total">
                            <span><?php echo esc_html( $payment_required ? __( 'Total', 'zeventra' ) : __( 'Payment', 'zeventra' ) ); ?></span>
                            <strong class="zozo-ticket-total" data-price="<?php echo esc_attr( $price ); ?>" data-symbol="<?php echo esc_attr( $symbol ); ?>" data-free="<?php echo $payment_required ? '0' : '1'; ?>" >
                                <?php echo esc_html( $payment_required ? $formatted_price : __( 'Not required', 'zeventra' ) ); ?>
                            </strong>
                        </div>
                        <div class="zozo-ticket-summary-row">
                            <span><?php esc_html_e( 'Available Tickets', 'zeventra' ); ?></span>
                            <strong class="zozo-available"><?php echo esc_html( $available_display ); ?></strong>
                        </div>
                    </div>
                    <div class="zozo-ticket-qty-section">
                        <div class="zozo-ticket-qty-wrap">
                            <button type="button" class="minus"><i class="fas fa-minus"></i></button>
                            <input type="number" id="zozo-ticket-qty" value="1" min="1" max="<?php echo esc_attr( $max ); ?>">
                            <button type="button" class="plus"><i class="fas fa-plus"></i></button>
                        </div>
                    </div>
                    <?php if ( $block_paid_booking ) : ?>
                        <div class="zozo-booking-notice">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <?php esc_html_e( 'No payment method is currently available for this event. Please contact the administrator or try again later.', 'zeventra' ); ?>
                        </div>
                    <?php else :
                        $booking_url = '';
                        if ( class_exists( 'Zeventra_EB_Booking_Pages' ) ) {
                            $booking_url = Zeventra_EB_Booking_Pages::get_booking_form_url( $event_id, 1 );
                        }
                        if ( '' === $booking_url ) {
                            $booking_url = add_query_arg(
                                array(
                                    'event_id' => $event_id,
                                    'qty'      => 1,
                                ),
                                home_url( '/' )
                            );
                        }
                    ?>
                        <div class="zozo-booking-footer">
                            <a
                                href="<?php echo esc_url( $booking_url ); ?>"
                                class="zozo-proceed-booking"
                                id="zozo-proceed-booking"
                                data-max-qty="<?php echo esc_attr( $max ); ?>"
                            >
                                <?php esc_html_e( 'Proceed to Booking', 'zeventra' ); ?>
                            </a>
                            <p class="zozo-booking-note">
                                <?php esc_html_e( 'Secure booking. Your tickets will be reserved after successful checkout.', 'zeventra' ); ?>
                            </p>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php
        wp_send_json_success(ob_get_clean());
    }

    public function zozo_ec_calendar_shortcode($atts) {

        $atts = shortcode_atts(
            [
                'view'          => 'dayGridMonth',
                'category'      => '',
                'tag'           => '',
                'label'         => '',
                'organizer'     => '',
                'location'      => '',
                'id'            => 'event-builder-full-calendar',
                'height'        => '',
                'views'         => '',
                'popup_layout'  => 'default',
                // Default classic = existing Zeventra / FC v6-standard appearance.
                'theme'         => 'classic',
            ],
            $atts,
            'event_builder_full_calendar'
        );

        $calendar_theme = class_exists( '\Zeventra\Assets' )
            ? \Zeventra\Assets::normalize_fullcalendar_theme( $atts['theme'] )
            : 'classic';

        if ( class_exists( '\Zeventra\Assets' ) ) {
            \Zeventra\Assets::get_instance()->request_calendar_assets( $calendar_theme );
        }

        $calendar_filters = [
            'category'  => sanitize_title( sanitize_text_field( $atts['category'] ) ),
            'tag'       => sanitize_title( sanitize_text_field( $atts['tag'] ) ),
            'label'     => sanitize_title( sanitize_text_field( $atts['label'] ) ),
            'organizer' => sanitize_title( sanitize_text_field( $atts['organizer'] ) ),
            'location'  => sanitize_title( sanitize_text_field( $atts['location'] ) ),
        ];

        $calendar_id = sanitize_html_class( sanitize_text_field( $atts['id'] ) );
        if ( '' === $calendar_id ) {
            $calendar_id = 'event-builder-full-calendar';
        }

        $calendar_height = absint( $atts['height'] );

        $allowed_view_map = [
            'dayGridMonth' => 'dayGridMonth',
            'dayGridWeek'  => 'dayGridWeek',
            'dayGridDay'   => 'dayGridDay',
            'listMonth'    => 'listMonth',
            'month'        => 'dayGridMonth',
            'week'         => 'dayGridWeek',
            'day'          => 'dayGridDay',
            'daily'        => 'dayGridDay',
            'list'         => 'listMonth',
        ];

        $views_raw = array_filter( array_map( 'trim', explode( ',', (string) $atts['views'] ) ) );
        $views_sanitized = [];
        foreach ( $views_raw as $view_token ) {
            $key = sanitize_text_field( $view_token );
            if ( isset( $allowed_view_map[ $key ] ) ) {
                $views_sanitized[] = $allowed_view_map[ $key ];
            }
        }
        $views_sanitized = array_values( array_unique( $views_sanitized ) );
        // Empty views = all supported (shortcode default / backward compatible).
        if ( empty( $views_sanitized ) ) {
            $views_sanitized = [ 'dayGridMonth', 'dayGridWeek', 'dayGridDay', 'listMonth' ];
        }

        $popup_layout = sanitize_key( $atts['popup_layout'] );
        if ( ! in_array( $popup_layout, [ 'default', 'compact', 'wide' ], true ) ) {
            $popup_layout = 'default';
        }

        $modal_id = ( 'event-builder-full-calendar' === $calendar_id )
            ? 'zozo-event-details-modal'
            : 'zozo-event-details-modal-' . $calendar_id;

        ob_start(); ?>
        
        <div class="zozo-calendar-wrapper zozo-fc-popup-layout-<?php echo esc_attr( $popup_layout ); ?>">
            <!-- full-calendar -->
            <div class="zozo-full-calendar-container">

                <div id="<?php echo esc_attr( $calendar_id ); ?>"
                    class="event-builder-full-calendar"
                    data-theme="<?php echo esc_attr( $calendar_theme ); ?>"
                    data-default-view="<?php echo esc_attr( $atts['view'] ); ?>"
                    data-views="<?php echo esc_attr( implode( ',', $views_sanitized ) ); ?>"
                    data-popup-layout="<?php echo esc_attr( $popup_layout ); ?>"
                    <?php if ( $calendar_height > 0 ) : ?>
                        data-height="<?php echo esc_attr( (string) $calendar_height ); ?>"
                    <?php endif; ?>
                    <?php foreach ( $calendar_filters as $filter_key => $filter_slug ) : ?>
                        <?php if ( '' !== $filter_slug ) : ?>
                            data-<?php echo esc_attr( $filter_key ); ?>="<?php echo esc_attr( $filter_slug ); ?>"
                        <?php endif; ?>
                    <?php endforeach; ?>
                >
                </div>

            </div>

            <!-- Event Details Modal (scoped inside wrapper for Elementor styling) -->
            <div id="<?php echo esc_attr( $modal_id ); ?>"
                class="zozo-modal zozo-event-details-modal zozo-fc-popup-<?php echo esc_attr( $popup_layout ); ?>"
                style="display:none;">
                <div class="zozo-modal-content1">
                    <h2 class="zozo-event-title-modal" id="zozo-event-title-modal"><?php echo esc_html( 'Event Details' ); ?></h2>
                    <span class="zozo-modal-close xmark1">&times;</span>
                    <div class="zozo-event-thumbnail">

                        <img
                            id="zozo-event-image"
                            class="zozo-event-image"
                            src=""
                            alt="<?php esc_attr_e( 'Event Image', 'zeventra' ); ?>"
                        >

                    </div>
                    <h2 id="zozo-event-title" class="zozo-event-title"></h2>
                    <div id="zozo-event-datetime" class="zozo-event-datetime">
                        <span class="zozo-event-date"></span>
                        <span class="zozo-event-time"></span>
                    </div>
                    <p id="zozo-event-excerpt" class="zozo-event-excerpt"></p>
                    <div class="zozo-event-buttons">

                        <a
                            id="zozo-event-readmore"
                            href="#"
                            class="button readmore-btn zozo-event-readmore"
                        >
                            <?php esc_html_e( 'Read More', 'zeventra' ); ?>
                        </a>

                        <a
                            id="zozo-event-edit"
                            href="#"
                            class="button zozo-event-edit"
                            style="display:none;"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <?php esc_html_e( 'Edit Event', 'zeventra' ); ?>
                        </a>

                    </div>

                </div>
            </div>
        </div>
        
        <?php
        return ob_get_clean();
    }

    public function zozo_eb_append_event_modal() {
        global $post;

        if ( empty( $post ) ||
            ( ! has_shortcode( $post->post_content, 'event_builder_full_calendar' ) &&
             ! has_shortcode( $post->post_content, 'event_builder_full_calendar2' ) ) ) {
            return;
        }

        // Login modal remains available for booking flows for all visitors.
        self::login_modal();

        $can_create_events = function_exists( 'zozo_eb_current_user_can_create_events' )
            && zozo_eb_current_user_can_create_events();

        if ( $can_create_events ) {
        ?>

        <!-- Event Add/Edit Modal (capability-gated) — essential fields only -->
        <div id="zozo-event-modal" class="zozo-modal" style="display:none;">
        <div class="zozo-modal-content">
            <span class="zozo-modal-close">&times;</span>

            <form id="zozo-event-form" enctype="multipart/form-data">
            <h2 class="modal-title"><i class="fa-solid fa-calendar-plus"></i> <?php esc_html_e( 'Add Event', 'zeventra' ); ?></h2>
            <p class="modal-subtitle"><?php esc_html_e( 'Fill in your event details below.', 'zeventra' ); ?></p>

            <h4 class="section-title"><?php esc_html_e( 'Event Details', 'zeventra' ); ?></h4>
            <div class="zozo-grid">
                <div class="zozo-field full-width">
                <label for="zozo_fc_post_title"><i class="fa-solid fa-heading"></i> <?php esc_html_e( 'Event Title', 'zeventra' ); ?> <span class="required">*</span></label>
                <input id="zozo_fc_post_title" type="text" name="post_title" placeholder="<?php echo esc_attr__( 'e.g. Conference 2025', 'zeventra' ); ?>" required>
                </div>

                <div class="zozo-field pad">
                <label for="zozo_fc_event_color"><i class="fa-solid fa-palette"></i> <?php esc_html_e( 'Event Color', 'zeventra' ); ?></label>
                <input id="zozo_fc_event_color" type="color" name="zozo_event_color" value="#2196f3">
                <small><?php esc_html_e( 'Select a color for your event.', 'zeventra' ); ?></small>
                </div>

                <div class="zozo-field pad">
                <label for="zozo_fc_event_image"><i class="fa-solid fa-image"></i> <?php esc_html_e( 'Event Image', 'zeventra' ); ?></label>
                <input id="zozo_fc_event_image" type="file" name="zozo_event_image" accept="image/*">
                <small><?php esc_html_e( 'Upload an event image (JPG/PNG).', 'zeventra' ); ?></small>
                </div>

                <div class="zozo-field full-width">
                <label for="zozo_event_content"><i class="fa-solid fa-align-left"></i> <?php esc_html_e( 'Event Description', 'zeventra' ); ?></label>
                <textarea
                    id="zozo_event_content"
                    name="zozo_event_content"
                    rows="4"
                    placeholder="<?php echo esc_attr__( 'Enter event description...', 'zeventra' ); ?>"
                ></textarea>
                </div>
            </div>

            <h4 class="section-title"><?php esc_html_e( 'Date & Time', 'zeventra' ); ?></h4>
            <div class="zozo-grid">
                <div class="zozo-field">
                <label for="zozo_fc_start_date"><i class="fa-solid fa-calendar-day"></i> <?php esc_html_e( 'Start Date', 'zeventra' ); ?> <span class="required">*</span></label>
                <input id="zozo_fc_start_date" type="date" name="zozo_start_date" required>
                </div>

                <div class="zozo-field">
                <label for="zozo_fc_end_date"><i class="fa-solid fa-calendar-check"></i> <?php esc_html_e( 'End Date', 'zeventra' ); ?></label>
                <input id="zozo_fc_end_date" type="date" name="zozo_end_date">
                </div>

                <div class="zozo-field">
                <label for="zozo_fc_start_time"><i class="fa-solid fa-hourglass-start"></i> <?php esc_html_e( 'Start Time', 'zeventra' ); ?></label>
                <input id="zozo_fc_start_time" type="time" name="zozo_start_time">
                </div>

                <div class="zozo-field">
                <label for="zozo_fc_end_time"><i class="fa-solid fa-hourglass-end"></i> <?php esc_html_e( 'End Time', 'zeventra' ); ?></label>
                <input id="zozo_fc_end_time" type="time" name="zozo_end_time">
                </div>
            </div>

            <p class="zozo-fc-admin-hint">
                <?php esc_html_e( 'For additional details, edit this event in the WordPress admin after saving.', 'zeventra' ); ?>
            </p>
            <p class="zozo-fc-admin-edit-wrap" hidden>
                <a
                    class="zozo-fc-admin-edit-link"
                    href="#"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-label="<?php echo esc_attr__( 'Edit additional details in WordPress admin', 'zeventra' ); ?>"
                ></a>
            </p>

            <input type="hidden" name="action" value="zozo_save_frontend_event">

            <div class="modal-actions">
                <button type="submit" class="btn-primary">
                <i class="fa-solid fa-floppy-disk"></i> <?php esc_html_e( 'Save Event', 'zeventra' ); ?>
                </button>
            </div>
            </form>
        </div>
        </div>
        <?php
        } // $can_create_events
        ?>

        <div id="zozo-booking-modal" class="zozo-booking-modal">

            <div class="zozo-booking-modal-overlay"></div>

            <div class="zozo-booking-modal-content">

                <button
                    type="button"
                    class="zozo-booking-close">
                    <i class="fa-solid fa-xmark"></i>
                </button>

                <div id="zozo-booking-modal-body"></div>

            </div>

        </div>
        <?php
        do_action( 'zozo_booking_modal_printed' );
    }

    /**
     * Frontend login modal for logged-out visitors (calendar save + booking flows).
     *
     * Subtitle text is updated in JS based on context (booking vs calendar).
     */
    public static function login_modal() {

        static $rendered = false;

        if ( $rendered ) {
            return;
        }

        $rendered = true;
        ?>
        <div id="zozo-calendar-login-modal" class="zozo-modal" style="display:none;" data-zozo-login-modal="1">
            <div class="zozo-modal-content">
                <span class="zozo-modal-close">&times;</span>
                <h2 class="modal-title"><i class="fa-solid fa-right-to-bracket"></i> <?php esc_html_e( 'Login Required', 'zeventra' ); ?></h2>
                <p class="modal-subtitle"><?php esc_html_e( 'Please log in to continue.', 'zeventra' ); ?></p>
                <form id="zozo-calendar-login-form" class="zozo-login-form">
                    <?php wp_nonce_field( 'zozo_login_action', 'zozo_login_nonce' ); ?>
                    <p>
                        <label><?php esc_html_e( 'Username or Email', 'zeventra' ); ?></label>
                        <input type="text" name="zozo_login_user" required>
                    </p>
                    <p>
                        <label><?php esc_html_e( 'Password', 'zeventra' ); ?></label>
                        <?php
                        if ( function_exists( 'zozo_is_get_password_field_html' ) ) {
                            echo wp_kses( zozo_is_get_password_field_html(
                                array(
                                    'name'         => 'zozo_login_pass',
                                    'autocomplete' => 'current-password',
                                    'required'     => true,
                                )
                            ), Helper::get_allowed_tags() );
                        } else {
                            ?>
                            <input type="password" name="zozo_login_pass" required autocomplete="current-password">
                            <?php
                        }
                        ?>
                    </p>
                    <p class="zozo-calendar-login-error" style="display:none;color:red;"></p>
                    <div class="modal-actions">
                        
                        <button type="submit" class="btn-primary">
                            <i class="fa-solid fa-right-to-bracket"></i> <?php esc_html_e( 'Login', 'zeventra' ); ?>
                        </button>
                    </div>
                </form>
                <?php if ( function_exists( 'zozo_is_user_registration_enabled' ) && zozo_is_user_registration_enabled() ) : ?>
                <p><a href="<?php echo esc_url( zozo_eb_get_register_page_url() ); ?>"><?php esc_html_e( 'Register New Account', 'zeventra' ); ?></a></p>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    public function zeventra_list_view_shortcode($atts) {
        if ( class_exists( '\Zeventra_EB_List_View' ) ) {
            return \Zeventra_EB_List_View::render_shortcode( is_array( $atts ) ? $atts : array() );
        }

        ob_start();
        ?>
            <div class="zozo-view-list">
                <?php include ZEVENTRA_PLUGIN_DIR . 'inc/views/zozo-list-view.php'; ?>
            </div>
        <?php
        return ob_get_clean();
    }
    
    public function zeventra_grid_view_shortcode($atts) {
        if ( class_exists( '\Zeventra_EB_Grid_View' ) ) {
            return \Zeventra_EB_Grid_View::render_shortcode( is_array( $atts ) ? $atts : array() );
        }

        ob_start();
        ?>
        <div class="zozo-view-grid">
            <?php
            include ZEVENTRA_PLUGIN_DIR . 'inc/views/zozo-grid-view.php';
            ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public function zozo_ecv_calendar_shortcode($atts) {
        $atts = shortcode_atts(
            [
                'view'  => 'calendar',
                'theme' => 'classic',
            ],
            $atts,
            'event_builder_full_calendar2'
        );
        $view = strtolower( $atts['view'] );
        $calendar_theme = class_exists( '\Zeventra\Assets' )
            ? \Zeventra\Assets::normalize_fullcalendar_theme( $atts['theme'] )
            : 'classic';

        if ( class_exists( '\Zeventra\Assets' ) ) {
            \Zeventra\Assets::get_instance()->request_calendar_assets( $calendar_theme );
        }

        ob_start();
        ?>
        <div class="zozo-view-<?php echo esc_attr($view); ?>">
            <?php
            switch ($view) {
                case 'calendar':
                case 'daygridmonth':
                    echo '<div id="event-builder-full-calendar" class="event-builder-full-calendar" data-theme="' . esc_attr( $calendar_theme ) . '" data-default-view="' . esc_attr( $view ) . '"></div>';
                    break;
                case 'timetable':
                    include ZEVENTRA_PLUGIN_DIR. 'inc/views/zozo-timetable-view.php';
                    break;
                case 'cover':
                    include ZEVENTRA_PLUGIN_DIR. 'inc/views/zozo-cover-view.php';
                    break;
                case 'countdown':
                    include ZEVENTRA_PLUGIN_DIR. 'inc/views/zozo-countdown-view.php';
                    break;
                case 'yearly':
                    include ZEVENTRA_PLUGIN_DIR. 'inc/views/zozo-yearly-view.php';
                    break;
                case 'timeline':
                    include ZEVENTRA_PLUGIN_DIR. 'inc/views/zozo-timeline-view.php';
                    break;
                default:
                    echo '<p>' . esc_html__( 'Invalid view selected.', 'zeventra' ) . '</p>';
            }
            ?>
        </div>
        <?php
    return ob_get_clean();
    }


    public function zozo_eb_enqueue_fontawesome_zozo_modal() {

        global $post;

        if (
            empty( $post )
            || (
                ! has_shortcode( $post->post_content, 'event_builder_full_calendar' )
                && ! has_shortcode( $post->post_content, 'event_builder_full_calendar2' )
            )
        ) {
            return;
        }

        if (
            wp_style_is( 'zozo-ec-fontawesome', 'enqueued' )
            || wp_style_is( 'zozo-font-awesome-el', 'enqueued' )
            || wp_style_is( 'font-awesome', 'enqueued' )
        ) {
            return;
        }

        wp_enqueue_style(
            'font-awesome',
            ZEVENTRA_PLUGIN_URL . 'libraries/fontawesome/css/all.min.css',
            [],
            '7.0.1'
        );
    }

}

new Shortcodes();