<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once EZAU_PLUGIN_DIR . 'admin/class-events.php';
require_once EZAU_PLUGIN_DIR . 'admin/class-dashboard.php';
require_once EZAU_PLUGIN_DIR . 'admin/class-event-settings.php';
require_once EZAU_PLUGIN_DIR . 'admin/class-setup-assistant.php';

require_once EZAU_PLUGIN_DIR . 'admin/list-tables/class-rooms-list-table.php';
require_once EZAU_PLUGIN_DIR . 'admin/list-tables/class-slots-list-table.php';

require_once EZAU_PLUGIN_DIR . 'includes/core/class-event.php';
require_once EZAU_PLUGIN_DIR . 'includes/core/class-room.php';
require_once EZAU_PLUGIN_DIR . 'includes/core/class-slot.php';
require_once EZAU_PLUGIN_DIR . 'includes/core/class-reservation.php';

require_once EZAU_PLUGIN_DIR . 'includes/frontend/class-public-page.php';
require_once EZAU_PLUGIN_DIR . 'includes/support/class-form-state.php';
require_once EZAU_PLUGIN_DIR . 'includes/services/class-event-health.php';


class EZAU_Admin {

    public function __construct() {

        add_action(
            'admin_menu',
            array( $this, 'register_menu' )
        );

        add_action(
            'admin_init',
            array( $this, 'process_actions' )
        );

        add_action(
            'admin_enqueue_scripts',
            array(
                $this,
                'enqueue_admin_assets',
            )
        );

        add_action(
            'in_admin_header',
            array(
                $this,
                'render_admin_brand_header',
            )
        );

    }
    
    /**
     * Render the EZ Auditions branded admin header.
     */
    public function render_admin_brand_header() {

        if ( ! $this->is_ezauditions_screen( '' ) ) {

            return;

        }

        ?>

        <div class="eza-admin-brand-header">

            <div class="eza-admin-brand-header__inner">

                <div class="eza-admin-brand-header__logo">

                    <img
                        src="<?php
                        echo esc_url(
                            EZAU_PLUGIN_URL .
                            'assets/images/ez-auditions-logo.png'
                        );
                        ?>"
                        alt="EZ Auditions"
                    />

                </div>

                <span class="eza-admin-brand-header__version">

                    <?php
                    echo esc_html(
                        'v' . EZAU_VERSION
                    );
                    ?>

                </span>

            </div>

        </div>

        <?php

    }

    /**
     * Enqueue admin assets.
     */
    public function enqueue_admin_assets( $hook_suffix ) {

        if ( ! $this->is_ezauditions_screen( $hook_suffix ) ) {

            return;

        }

        wp_enqueue_style(
            'ez-auditions-admin',
            EZAU_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            EZAU_VERSION
        );
        
        $admin_js_file = EZAU_PLUGIN_DIR . 'assets/js/admin.js';
        $admin_js_version = file_exists( $admin_js_file )
            ? filemtime( $admin_js_file )
            : EZAU_VERSION;

        wp_enqueue_script(
            'ez-auditions-admin',
            EZAU_PLUGIN_URL . 'assets/js/admin.js',
            array(),
            $admin_js_version,
            true
        );

        if (
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
            isset( $_GET['page'] ) &&
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
            'eza-setup-assistant' === sanitize_key( wp_unslash( $_GET['page'] ) )
        ) {

            wp_enqueue_script(
                'eza-dirty-form',
                EZAU_PLUGIN_URL . 'assets/js/dirty-form.js',
                array(),
                EZAU_VERSION,
                true
            );

        }

    }

    /**
     * Determine whether the current admin screen belongs to EZ Auditions.
     *
     * @param string $hook_suffix Current WordPress admin hook suffix.
     * @return bool
     */
    private function is_ezauditions_screen( $hook_suffix ) {

        $allowed_pages = array(
            'ez-auditions',
            'eza-setup-assistant',
            'eza-events',
            'eza-event-new',
            'eza-event-edit',
            'eza-rooms',
            'eza-room-new',
            'eza-room-edit',
            'eza-slots',
            'eza-slot-new',
            'eza-slot-edit',
            'eza-slot-generate',
            'eza-reservation-new',
            'eza-reservation-edit',
            'eza-settings',
            'eza-feedback',
        );

        if (
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
            isset( $_GET['page'] )
        ) {

            $page = sanitize_key(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                wp_unslash( $_GET['page'] )
            );

            if ( in_array( $page, $allowed_pages, true ) ) {

                return true;

            }

        }

        return false;

    }

    public function register_menu() {

        add_menu_page(
            'EZ Auditions',
            'EZ Auditions',
            'manage_options',
            'ez-auditions',
            array( $this, 'dashboard_page' ),
            'dashicons-clock',
            30
        );

        add_submenu_page(
            'ez-auditions',
            'Dashboard',
            'Dashboard',
            'manage_options',
            'ez-auditions',
            array( $this, 'dashboard_page' )
        );
        
        add_submenu_page(
            'ez-auditions',
            'Setup Assistant',
            'Setup Assistant',
            'manage_options',
            'eza-setup-assistant',
            array( $this, 'setup_assistant_page' )
        );


        add_submenu_page(
            'ez-auditions',
            'Events',
            'Events',
            'manage_options',
            'eza-events',
            array( $this, 'events_page' )
        );

        add_submenu_page(
            null,
            'New Event',
            'New Event',
            'manage_options',
            'eza-event-new',
            array( $this, 'new_event_page' )
        );

        add_submenu_page(
            null,
            'Edit Event',
            'Edit Event',
            'manage_options',
            'eza-event-edit',
            array( $this, 'edit_event_page' )
        );
        add_submenu_page(
            null,
            'Rooms',
            'Rooms',
            'manage_options',
            'eza-rooms',
            array( $this, 'rooms_page' )
        );
        
        add_submenu_page(
            null,
            'New Room',
            'New Room',
            'manage_options',
            'eza-room-new',
            array( $this, 'new_room_page' )
        );
        
        add_submenu_page(
            null,
            'Edit Room',
            'Edit Room',
            'manage_options',
            'eza-room-edit',
            array( $this, 'edit_room_page' )
        );
        
        add_submenu_page(
            null,
            'Slots',
            'Slots',
            'manage_options',
            'eza-slots',
            array( $this, 'slots_page' )
        );
        
        add_submenu_page(
            null,
            'New Slot',
            'New Slot',
            'manage_options',
            'eza-slot-new',
            array( $this, 'new_slot_page' )
        );
        
        add_submenu_page(
            null,
            'Edit Slot',
            'Edit Slot',
            'manage_options',
            'eza-slot-edit',
            array( $this, 'edit_slot_page' )
        );
        
        add_submenu_page(
            null,
            'Generate Slots',
            'Generate Slots',
            'manage_options',
            'eza-slot-generate',
            array( $this, 'generate_slots_page' )
        );
        
        add_submenu_page(
            null,
            'New Reservation',
            'New Reservation',
            'manage_options',
            'eza-reservation-new',
            array( $this, 'new_reservation_page' )
        );
        
        add_submenu_page(
            null,
            'Edit Reservation',
            'Edit Reservation',
            'manage_options',
            'eza-reservation-edit',
            array( $this, 'edit_reservation_page' )
        );
        
        add_submenu_page(
            'ez-auditions',
            'Settings',
            'Settings',
            'manage_options',
            'eza-settings',
            array( $this, 'settings_page' )
        );

        add_submenu_page(
            'ez-auditions',
            'Suggest a Feature',
            'Suggest a Feature',
            'manage_options',
            'eza-feedback',
            array( 'EZAU_Feedback', 'render_page' )
        );

    }
        
    /**
     * Display the Setup Assistant.
     */
    public function setup_assistant_page() {

        $assistant = new EZAU_Setup_Assistant();

        $step = $assistant->get_current_step();

        echo '<div class="wrap">';

        require EZAU_PLUGIN_DIR .
            'admin/views/setup-assistant/' .
            $step .
            '.php';

        echo '</div>';

    }

    public function process_actions() {

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $this->process_create_actions();

        $this->process_update_actions();

        $this->process_delete_actions();

        $this->process_export_actions();

    }

    private function process_create_actions() {

        // Create event.
        if (
            (
                (
                    isset( $_GET['page'] ) &&
                    $_GET['page'] === 'eza-event-new'
                )
                ||
                (
                    isset( $_GET['page'] ) &&
                    $_GET['page'] === 'eza-setup-assistant'
                    &&
                    isset( $_POST['ezau_setup_action'] )
                    &&
                    $_POST['ezau_setup_action'] === 'event'
                )
            )
            &&
            isset( $_POST['ezau_nonce'] )
        ) {

            $setup_assistant = ! empty(
                $_POST['ezau_setup_assistant']
            );

            $nonce_action = $setup_assistant
                ? 'ezau_setup_event'
                : 'ezau_save_event';

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    $nonce_action
                )
            ) {
                wp_die( 'Security check failed. C1' );
            }

            $error = EZAU_Event_Validator::validate(
                EZAU_Form_Helpers::sanitize_post_data( $_POST )
            );

            if ( $error ) {

                EZAU_Form_State::save(

                    'event_new',

                    array(

                        'title' => sanitize_text_field(
                            wp_unslash(
                                $_POST['title'] ?? ''
                            )
                        ),

                        'location' => sanitize_text_field(
                            wp_unslash(
                                $_POST['location'] ?? ''
                            )
                        ),

                        'description' => sanitize_textarea_field(
                            wp_unslash(
                                $_POST['description'] ?? ''
                            )
                        ),

                        'status' => sanitize_text_field(
                            wp_unslash(
                                $_POST['status'] ?? ''
                            )
                        ),

                        'signup_open' => sanitize_text_field(
                            wp_unslash(
                                $_POST['signup_open'] ?? ''
                            )
                        ),

                        'signup_close' => sanitize_text_field(
                            wp_unslash(
                                $_POST['signup_close'] ?? ''
                            )
                        ),

                    )

                );

                $redirect = $setup_assistant
                    ? admin_url(
                        'admin.php?page=eza-setup-assistant&step=event'
                    )
                    : admin_url(
                        'admin.php?page=eza-event-new'
                    );

                EZAU_Form_State::redirect_with_error(

                    $redirect,

                    $error

                );

            }

            $event_data = array(

                'title' => sanitize_text_field(
                    wp_unslash(
                        $_POST['title']
                    )
                ),

                'location' => sanitize_text_field(
                    wp_unslash(
                        $_POST['location']
                    )
                ),

                'description' => sanitize_textarea_field(
                    wp_unslash(
                        $_POST['description']
                    )
                ),

                'status' => sanitize_text_field(
                    wp_unslash(
                        $_POST['status']
                    )
                ),

                'signup_open' => sanitize_text_field(
                    wp_unslash(
                        $_POST['signup_open']
                    )
                ),

                'signup_close' => sanitize_text_field(
                    wp_unslash(
                        $_POST['signup_close']
                    )
                ),

            );

            $event_id = intval(
                $_POST['event_id'] ?? 0
            );

            $is_new_event =
                empty( $event_id );

            if ( $event_id ) {

                EZAU_Event::update(

                    $event_id,

                    $event_data

                );

            } else {

                $event_id =
                    EZAU_Event::create(
                        $event_data
                    );

            }

            if ( $event_id ) {

                if ( $is_new_event ) {

                    EZAU_Activity::log(

                        EZAU_Activity::TYPE_EVENT_CREATED,

                        'Created event.',

                        $event_id,

                        $event_data['title']

                    );

                }

                if ( $setup_assistant ) {

                    wp_safe_redirect(

                        admin_url(

                            'admin.php?page=eza-setup-assistant'
                            . '&step=rooms'
                            . '&event_id=' . $event_id

                        )

                    );

                } else {

                    wp_safe_redirect(

                        admin_url(

                            'admin.php?page=eza-events&message=created'

                        )

                    );

                }

                exit;

            }

        }

        // Create room.
        if (
            (
                (
                    isset( $_GET['page'] ) &&
                    $_GET['page'] === 'eza-room-new'
                )
                ||
                (
                    isset( $_GET['page'] ) &&
                    $_GET['page'] === 'eza-setup-assistant'
                    &&
                    isset( $_POST['ezau_setup_action'] )
                    &&
                    $_POST['ezau_setup_action'] === 'room'
                )
            )
            &&
            isset( $_POST['ezau_nonce'] )
        ) {

            $setup_assistant = ! empty(
                $_POST['ezau_setup_assistant']
            );

            $nonce_action = $setup_assistant
                ? 'ezau_setup_room'
                : 'ezau_save_room';

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    $nonce_action
                )
            ) {
                wp_die( 'Security check failed. C2' );
            }

            $error = EZAU_Room_Validator::validate(
                EZAU_Form_Helpers::sanitize_post_data( $_POST )
            );

            if ( $error ) {

                EZAU_Form_State::save(
                    'room_new',
                    EZAU_Form_Helpers::sanitize_post_data( $_POST )
                );

                $redirect = $setup_assistant
                    ? admin_url(
                        'admin.php?page=eza-setup-assistant'
                        . '&step=rooms'
                        . '&event_id=' . intval(
                        wp_unslash(
                            $_POST['event_id'] ?? 0
                        )
                    )
                    )
                    : admin_url(
                        'admin.php?page=eza-room-new&event_id=' .
                        intval(
                        wp_unslash(
                            $_POST['event_id'] ?? 0
                        )
                    )
                    );

                EZAU_Form_State::redirect_with_error(
                    $redirect,
                    $error
                );

            }

            $room_id = EZAU_Room::create(
                array(
                    'event_id'    => intval(
                        wp_unslash(
                            $_POST['event_id'] ?? 0
                        )
                    ),
                    'name' => sanitize_text_field(
                        wp_unslash( $_POST['name'] ?? '' )
                    ),
                    'description' => sanitize_textarea_field(
                        wp_unslash( $_POST['description'] ?? '' )
                    ),
                )
            );

            if ( $room_id ) {

                if ( $setup_assistant ) {

                    wp_safe_redirect(
                        admin_url(
                            'admin.php?page=eza-setup-assistant'
                            . '&step=rooms'
                            . '&event_id=' .
                            intval(
                        wp_unslash(
                            $_POST['event_id'] ?? 0
                        )
                    )
                            . '&message=room-added'
                        )
                    );

                } else {

                    wp_safe_redirect(
                        admin_url(
                            'admin.php?page=eza-rooms'
                            . '&event_id=' .
                            intval(
                        wp_unslash(
                            $_POST['event_id'] ?? 0
                        )
                    )
                            . '&message=room-created'
                        )
                    );

                }

                exit;

            }

        }

        // Create slot.
        if (
            isset( $_GET['page'] ) &&
            $_GET['page'] === 'eza-slot-new' &&
            isset( $_POST['ezau_nonce'] )
        ) {

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_save_slot'
                )
            ) {
                wp_die( 'Security check failed. C3' );
            }

            $error = EZAU_Slot_Validator::validate(
                EZAU_Form_Helpers::sanitize_post_data( $_POST )
            );

            if ( $error ) {

                EZAU_Form_State::save(
                    'slot_new',
                    EZAU_Form_Helpers::sanitize_post_data( $_POST )
                );

                EZAU_Form_State::redirect_with_error(
                    admin_url(
                        'admin.php?page=eza-slot-new&room_id=' .
                        intval(
                        wp_unslash(
                            $_POST['room_id'] ?? 0
                        )
                    )
                    ),
                    $error
                );

            }

            $slot_id = EZAU_Slot::create(
                array(
                    'room_id'          => intval(
                        wp_unslash(
                            $_POST['room_id'] ?? 0
                        )
                    ),
                    'slot_time'        => sanitize_text_field(
                        wp_unslash(
                            $_POST['slot_time'] ?? ''
                        )
                    ),
                    'duration_minutes' => intval(
                        wp_unslash(
                            $_POST['duration_minutes'] ?? 0
                        )
                    ),
                    'status'           => sanitize_key(
                        wp_unslash(
                            $_POST['status'] ??
                                EZAU_Slot::STATUS_AVAILABLE
                        )
                    ),
                )
            );

            if ( ! $slot_id ) {

                EZAU_Form_State::redirect_with_error(
                    admin_url(
                        'admin.php?page=eza-slot-new&room_id=' .
                        intval(
                        wp_unslash(
                            $_POST['room_id'] ?? 0
                        )
                    )
                    ),
                    'Unable to create the slot. It may overlap another slot or contain invalid data.'
                );

            }

            if ( $slot_id ) {

                wp_safe_redirect(
                    admin_url(
                        'admin.php?page=eza-slots&room_id=' .
                        intval(
                        wp_unslash(
                            $_POST['room_id'] ?? 0
                        )
                    ) .
                        '&message=slot-created'
                    )
                );

                exit;

            }

        }

        // Create reservation.
        if (
            isset( $_GET['page'] ) &&
            $_GET['page'] === 'eza-reservation-new' &&
            isset( $_POST['ezau_nonce'] )
        ) {

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_save_reservation'
                )
            ) {
                wp_die( 'Security check failed. C4' );
            }

            $error = EZAU_Reservation_Validator::validate(

                EZAU_Form_Helpers::sanitize_post_data( $_POST ),

                'admin'

            );

            if ( $error ) {

                EZAU_Form_State::save(
                    'reservation',
                    EZAU_Form_Helpers::sanitize_post_data( $_POST )
                );

                EZAU_Form_State::redirect_with_error(
                    admin_url(
                        'admin.php?page=eza-reservation-new&slot_id=' .
                        intval(
                        wp_unslash(
                            $_POST['slot_id'] ?? 0
                        )
                    )
                    ),
                    $error
                );

            }

            $reservation_id = EZAU_Reservation::create(
                array(

                    'slot_id' =>
                        intval(
                            wp_unslash(
                                $_POST['slot_id'] ?? 0
                            )
                        ),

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

                )
            );

            if ( $reservation_id ) {

                $reservation =
                    EZAU_Reservation::get(
                        $reservation_id
                    );

                $confirmation_email_sent = null;

                if (
                    ! empty( sanitize_text_field( wp_unslash( $_POST['send_email'] ?? '' ) ) ) &&
                    $reservation &&
                    EZAU_Reservation::STATUS_CONFIRMED === $reservation->status &&
                    ! empty( $reservation->email ) &&
                    is_email( $reservation->email )
                ) {

                    $confirmation_email_sent =
                        EZAU_Mailer::send_reservation_confirmation(
                            $reservation_id
                        );

                }

                $slot =
                    EZAU_Slot::get(
                        intval(
                            wp_unslash(
                                $_POST['slot_id'] ?? 0
                            )
                        )
                    );

                if ( ! $slot ) {

                    wp_die(
                        'Slot not found.'
                    );

                }

                $message =
                    false === $confirmation_email_sent
                        ? 'reserved-email-failed'
                        : 'reserved';

                wp_safe_redirect(
                    admin_url(
                        'admin.php?page=eza-slots&room_id=' .
                        $slot->room_id .
                        '&message=' .
                        $message
                    )
                );

                exit;

            }

            wp_die(
                'Unable to save reservation.'
            );

        }

        // Generate slots.
        if (
            (
                (
                    isset( $_GET['page'] ) &&
                    $_GET['page'] === 'eza-slot-generate'
                )
                ||
                (
                    isset( $_GET['page'] ) &&
                    $_GET['page'] === 'eza-setup-assistant' &&
                    isset( $_POST['ezau_setup_action'] ) &&
                    $_POST['ezau_setup_action'] === 'generate_slots'
                )
            )
            &&
            isset( $_POST['ezau_nonce'] )
        ) {

            $setup_assistant = ! empty(
                $_POST['ezau_setup_assistant']
            );

            $nonce_action = $setup_assistant
                ? 'ezau_setup_generate_slots'
                : 'ezau_generate_slots';

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    $nonce_action
                )
            ) {
                wp_die( 'Security check failed. C5' );
            }

            $error = EZAU_Generate_Slots_Validator::validate(
                EZAU_Form_Helpers::sanitize_post_data( $_POST )
            );

            if ( $error ) {

                EZAU_Form_State::save(
                    'generate_slots',
                    EZAU_Form_Helpers::sanitize_post_data( $_POST )
                );

                if ( $setup_assistant ) {

                    EZAU_Form_State::redirect_with_error(
                        admin_url(
                            'admin.php?page=eza-setup-assistant'
                            . '&step=slots'
                            . '&event_id=' . intval(
                        wp_unslash(
                            $_POST['event_id'] ?? 0
                        )
                    )
                        ),
                        $error
                    );

                }

                EZAU_Form_State::redirect_with_error(
                    admin_url(
                        'admin.php?page=eza-slot-generate'
                        . '&room_id=' . intval(
                            wp_unslash(
                                $_POST['room_id'] ?? 0
                            )
                        )
                    ),
                    $error
                );

            }

            $generation_result = EZAU_Slot::generate(
                array(
                    'room_id'      => intval(
                        wp_unslash(
                            $_POST['room_id'] ?? 0
                        )
                    ),
                    'slot_date'  => sanitize_text_field(
                        wp_unslash( $_POST['slot_date'] ?? '' )
                    ),

                    'start_time' => sanitize_text_field(
                        wp_unslash( $_POST['start_time'] ?? '' )
                    ),

                    'end_time' => sanitize_text_field(
                        wp_unslash( $_POST['end_time'] ?? '' )
                    ),
                    
                    'duration'     => intval(
                        wp_unslash(
                            $_POST['duration'] ?? 0
                        )
                    ),
                    
                    'break_every'  => intval(
                        wp_unslash(
                            $_POST['break_every'] ?? 0
                        )
                    ),
                    
                    'break_length' => intval(
                        wp_unslash(
                            $_POST['break_length'] ?? 0
                        )
                    ),
                )
            );

            if ( is_wp_error( $generation_result ) ) {

                EZAU_Form_State::redirect_with_error(
                    $setup_assistant
                        ? admin_url(
                            'admin.php?page=eza-setup-assistant'
                            . '&step=slots&event_id=' . intval(
                        wp_unslash(
                            $_POST['event_id'] ?? 0
                        )
                    )
                        )
                        : admin_url(
                            'admin.php?page=eza-slot-generate'
                            . '&room_id=' . intval(
                        wp_unslash(
                            $_POST['room_id'] ?? 0
                        )
                    )
                        ),
                    $generation_result->get_error_message()
                );

            }

            $generated_count = intval(
                $generation_result
            );

            if ( $setup_assistant ) {

                wp_safe_redirect(
                    admin_url(
                        'admin.php?page=eza-setup-assistant'
                        . '&step=slots'
                        . '&event_id=' . intval(
                        wp_unslash(
                            $_POST['event_id'] ?? 0
                        )
                    )
                        . '&message=slots-generated&count=' . $generated_count
                    )
                );

            } else {

                wp_safe_redirect(
                    admin_url(
                        'admin.php?page=eza-slots'
                        . '&room_id=' . intval(
                            wp_unslash(
                                $_POST['room_id'] ?? 0
                            )
                        )
                        . '&message=generated&count=' . $generated_count
                    )
                );

            }

            exit;

        }
        
        // Reservation Page.
        if (
            isset( $_GET['page'] ) &&
            $_GET['page'] === 'eza-setup-assistant' &&
            isset( $_POST['ezau_setup_action'] ) &&
            $_POST['ezau_setup_action'] === 'reservation_page' &&
            isset( $_POST['ezau_nonce'] )
        ) {

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_setup_reservation_page'
                )
            ) {

                wp_die(
                    'Security check failed. C6'
                );

            }

            $event_id = intval(
                        wp_unslash(
                            $_POST['event_id'] ?? 0
                        )
                    );

            $event = EZAU_Event::get(
                $event_id
            );

            if ( ! $event ) {

                wp_die(
                    'Event not found.'
                );

            }

            $result = $this->update_reservation_page(

                $event,

                EZAU_Form_Helpers::sanitize_post_data( $_POST )

            );

            if ( is_wp_error( $result ) ) {

                wp_die(

                    esc_html(
                        $result->get_error_message()
                    )

                );

            }

            if ( false === $result ) {

                wp_die(
                    'Unable to update the Reservation Page.'
                );

            }

            wp_safe_redirect(

                admin_url(

                    'admin.php?page=eza-setup-assistant'
                    . '&step=review'
                    . '&event_id=' . $event_id

                )

            );

            exit;

        }
        
    }
    
    /**
     * Apply Reservation Page settings to an event.
     *
     * @param object $event Event object.
     * @param array  $data  Submitted form data.
     * @return bool|WP_Error
     */
    private function update_reservation_page(
        $event,
        $data
    ) {

        $reservation_page_mode = sanitize_key(
            $data['reservation_page_mode']
                ?? 'later'
        );

        $public_page_id = 0;

        switch ( $reservation_page_mode ) {

            case 'create':

                $page_title = sanitize_text_field(

                    $data['new_page_title']
                        ?? ''

                );

                $public_page_id =
                    EZAU_Public_Page::create(

                        $event,

                        $page_title

                    );

                if (

                    is_wp_error(
                        $public_page_id
                    )

                ) {

                    return $public_page_id;

                }

                EZAU_Activity::log(

                    EZAU_Activity::TYPE_RESERVATION_PAGE_CREATED,

                    'Created Reservation Page',

                    $event->id

                );

                break;

            case 'existing':

                $public_page_id = intval(

                    $data['public_page_id']
                        ?? 0

                );

                if (

                    $public_page_id &&
                    $public_page_id != $event->public_page_id

                ) {

                    EZAU_Activity::log(

                        EZAU_Activity::TYPE_RESERVATION_PAGE_LINKED,

                        'Linked Reservation Page',

                        $event->id

                    );

                }

                break;

            case 'later':

            default:

                if ( ! empty( $event->public_page_id ) ) {

                    EZAU_Activity::log(

                        EZAU_Activity::TYPE_RESERVATION_PAGE_UNLINKED,

                        'Removed Reservation Page',

                        $event->id

                    );

                }

                $public_page_id = 0;

                break;

        }
        
        return EZAU_Event::update(

            $event->id,

            array(

                'title'          => $event->title,
                'location'       => $event->location,
                'public_page_id' => $public_page_id,
                'reservation_page_mode' =>
                    $reservation_page_mode,
                'description'    => $event->description,
                'status'         => $event->status,
                'signup_open' =>
                    EZAU_Event::format_datetime_local(
                        $event->signup_open
                    ),

                'signup_close' =>
                    EZAU_Event::format_datetime_local(
                        $event->signup_close
                    ),

            )

        );

    }
    
    private function process_update_actions() {

        // Update Event.
        if (
            isset( $_GET['page'] ) &&
            $_GET['page'] === 'eza-event-edit' &&
            isset( $_GET['id'] ) &&
            isset( $_POST['ezau_action'] ) &&
            $_POST['ezau_action'] === 'update_event' &&
            isset( $_POST['ezau_nonce'] )
        ) {

            $id = intval(
                $_GET['id']
            );

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_update_event'
                )
            ) {

                wp_die(
                    'Security check failed. U1'
                );

            }

            $error = EZAU_Event_Validator::validate(
                EZAU_Form_Helpers::sanitize_post_data( $_POST )
            );

            if ( $error ) {

                EZAU_Form_State::save(
                    'event_edit_' . $id,
                    EZAU_Form_Helpers::sanitize_post_data( $_POST )
                );

                EZAU_Form_State::redirect_with_error(
                    admin_url(
                        'admin.php?page=eza-event-edit&id=' .
                        $id
                    ),
                    $error
                );

            }

            $success = EZAU_Event::update(

                $id,

                array(

                    'title' => sanitize_text_field(
                        wp_unslash(
                            $_POST['title'] ?? ''
                        )
                    ),

                    'location' => sanitize_text_field(
                        wp_unslash(
                            $_POST['location'] ?? ''
                        )
                    ),

                    'description' => sanitize_textarea_field(
                        wp_unslash(
                            $_POST['description'] ?? ''
                        )
                    ),

                    'status' => sanitize_text_field(
                        wp_unslash(
                            $_POST['status'] ?? ''
                        )
                    ),

                    'signup_open' => sanitize_text_field(
                        wp_unslash(
                            $_POST['signup_open'] ?? ''
                        )
                    ),

                    'signup_close' => sanitize_text_field(
                        wp_unslash(
                            $_POST['signup_close'] ?? ''
                        )
                    ),

                )

            );

            if ( ! $success ) {

                EZAU_Form_State::redirect_with_error(
                    admin_url(
                        'admin.php?page=eza-event-edit&id=' .
                        $id
                    ),
                    'Unable to update the event. Please check the event information and try again.'
                );

            }

            if ( $success ) {

                wp_safe_redirect(
                    admin_url(
                        'admin.php?page=eza-events&message=updated'
                    )
                );

                exit;

            }

        }
        
        // Update Reservation Page.
        if (
            isset( $_GET['page'] ) &&
            $_GET['page'] === 'eza-event-edit' &&
            isset( $_POST['ezau_action'] ) &&
            $_POST['ezau_action'] === 'update_reservation_page' &&
            isset( $_POST['ezau_nonce'] )
        ) {
            
            
           if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_update_reservation_page'
                )
            ) {

                wp_die(
                    'Security check failed. U2'
                );

            }

            $event_id = intval(
                        wp_unslash(
                            $_POST['event_id'] ?? 0
                        )
                    );

            $event = EZAU_Event::get(
                $event_id
            );

            if ( ! $event ) {

                wp_die(
                    'Event not found.'
                );

            }

            $result = $this->update_reservation_page(
                $event,
                EZAU_Form_Helpers::sanitize_post_data( $_POST )
            );

            if ( is_wp_error( $result ) ) {

                wp_die(
                    esc_html(
                        $result->get_error_message()
                    )
                );

            }

            if ( false === $result ) {

                wp_die(
                    'Unable to update the Reservation Page.'
                );

            }

            wp_safe_redirect(
                add_query_arg(
                    array(
                        'page' => 'eza-event-edit',
                        'id' => $event->id,
                        'message' => 'reservation-page-updated',
                    ),
                    admin_url( 'admin.php' )
                )
            );

            exit;

        }
        
        // Update Event Settings.
        if (
            isset( $_POST['ezau_action'] ) &&
            $_POST['ezau_action'] ===
                'update_event_settings' &&
            isset( $_POST['ezau_nonce'] )
        ) {

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_update_event_settings'
                )
            ) {

                wp_die(
                    'Security check failed. U3'
                );

            }

            $event_id =
                intval(
                        wp_unslash(
                            $_POST['event_id'] ?? 0
                        )
                    );

            EZAU_Event_Settings::save(

                $event_id,

                array(

                    // Public Display.
                    'show_event_title' =>
                        isset(
                            $_POST['show_event_title']
                        ) ? 1 : 0,

                    'show_description' =>
                        isset(
                            $_POST['show_description']
                        ) ? 1 : 0,

                    'show_room_names' =>
                        isset(
                            $_POST['show_room_names']
                        ) ? 1 : 0,

                    'show_reserved_names' =>
                        isset(
                            $_POST['show_reserved_names']
                        ) ? 1 : 0,

                    // Reservation Form.
                    'show_phone' =>
                        isset(
                            $_POST['show_phone']
                        ) ? 1 : 0,

                    'require_phone' =>
                        isset(
                            $_POST['require_phone']
                        ) ? 1 : 0,

                    'show_notes' =>
                        isset(
                            $_POST['show_notes']
                        ) ? 1 : 0,

                    // Reservation Rules.
                    'require_email_verification' =>
                        isset(
                            $_POST['require_email_verification']
                        ) ? 1 : 0,

                    'allow_cancellation' =>
                        isset(
                            $_POST['allow_cancellation']
                        ) ? 1 : 0,

                    'allow_changes' =>
                        isset(
                            $_POST['allow_changes']
                        ) ? 1 : 0,

                )

            );

            wp_safe_redirect(

                admin_url(

                    'admin.php?page=eza-event-edit'
                    . '&id=' . $event_id
                    . '&message=settings-updated'

                )

            );

            exit;

        }
        
        // Update room.
        if (
            isset( $_GET['page'] ) &&
            $_GET['page'] === 'eza-room-edit' &&
            isset( $_GET['id'] ) &&
            isset( $_POST['ezau_nonce'] )
        ) {

            $id = intval( $_GET['id'] );

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_update_room'
                )
            ) {
                wp_die( 'Security check failed. U4' );
            }

            $room = EZAU_Room::get( $id );

            if ( ! $room ) {

                wp_die( 'Room not found.' );

            }

            $error = EZAU_Room_Validator::validate(
                EZAU_Form_Helpers::sanitize_post_data( $_POST )
            );

            if ( $error ) {

                EZAU_Form_State::save(
                    'room_edit_' . $id,
                    EZAU_Form_Helpers::sanitize_post_data( $_POST )
                );

                EZAU_Form_State::redirect_with_error(
                    admin_url(
                        'admin.php?page=eza-room-edit&id=' .
                        $id
                    ),
                    $error
                );

            }

            $success = EZAU_Room::update(
                $id,
                array(
                    'name' => sanitize_text_field(
                        wp_unslash( $_POST['name'] ?? '' )
                    ),

                    'description' => sanitize_textarea_field(
                        wp_unslash( $_POST['description'] ?? '' )
                    ),
                )
            );

            if ( $success ) {

                wp_safe_redirect(
                    admin_url(
                        'admin.php?page=eza-rooms&event_id=' .
                        $room->event_id .
                        '&message=room-updated'
                    )
                );

                exit;

            }

        }

        // Update slot.
        if (
            isset( $_GET['page'] ) &&
            $_GET['page'] === 'eza-slot-edit' &&
            isset( $_GET['id'] ) &&
            isset( $_POST['ezau_nonce'] )
        ) {

            $id = intval( $_GET['id'] );

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_update_slot'
                )
            ) {
                wp_die( 'Security check failed. U5' );
            }

            $slot = EZAU_Slot::get( $id );

            if ( ! $slot ) {

                wp_die( 'Slot not found.' );

            }

            if ( EZAU_Reservation::get_by_slot( $id ) ) {

                EZAU_Form_State::redirect_with_error(
                    admin_url(
                        'admin.php?page=eza-slot-edit&id=' .
                        $id
                    ),
                    'This slot has an active reservation and cannot be edited. Cancel the reservation first.'
                );

            }

            $validation_data = EZAU_Form_Helpers::sanitize_post_data( $_POST );
            $validation_data['slot_id'] = $id;
            $validation_data['room_id'] = $slot->room_id;

            $error = EZAU_Slot_Validator::validate(
                $validation_data
            );

            if ( $error ) {

                EZAU_Form_State::save(
                    'slot_edit_' . $id,
                    EZAU_Form_Helpers::sanitize_post_data( $_POST )
                );

                EZAU_Form_State::redirect_with_error(
                    admin_url(
                        'admin.php?page=eza-slot-edit&id=' .
                        $id
                    ),
                    $error
                );

            }

            $success = EZAU_Slot::update(
                $id,
                array(
                    'slot_time'        => sanitize_text_field(
                        wp_unslash(
                            $_POST['slot_time'] ?? ''
                        )
                    ),
                    'duration_minutes' => intval(
                        wp_unslash(
                            $_POST['duration_minutes'] ?? 0
                        )
                    ),
                    'status'           => sanitize_text_field(
                        wp_unslash(
                            $_POST['status'] ?? ''
                        )
                    ),
                )
            );

            if ( $success ) {

                wp_safe_redirect(
                    admin_url(
                        'admin.php?page=eza-slots&room_id=' .
                        $slot->room_id .
                        '&message=slot-updated'
                    )
                );

                exit;

            }

        }

        // Update reservation.
        if (
            isset( $_GET['page'] ) &&
            $_GET['page'] === 'eza-reservation-edit' &&
            isset( $_GET['id'] ) &&
            isset( $_POST['ezau_nonce'] )
        ) {

            $id = intval( $_GET['id'] );

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_update_reservation'
                )
            ) {
                wp_die( 'Security check failed. U6' );
            }

            $error = EZAU_Reservation_Validator::validate(

                        EZAU_Form_Helpers::sanitize_post_data( $_POST ),

                        'admin'

                    );

            if ( $error ) {

                EZAU_Form_State::save(
                    'reservation_edit_' . $id,
                    EZAU_Form_Helpers::sanitize_post_data( $_POST )
                );

                EZAU_Form_State::redirect_with_error(
                    admin_url(
                        'admin.php?page=eza-reservation-edit&id=' .
                        $id
                    ),
                    $error
                );

            }

            $success = EZAU_Reservation::update(
                $id,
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

            if ( $success ) {

                $reservation = EZAU_Reservation::get(
                    $id
                );

                $update_email_sent = null;

                if (
                    ! empty( sanitize_text_field( wp_unslash( $_POST['send_update_email'] ?? '' ) ) ) &&
                    $reservation &&
                    EZAU_Reservation::STATUS_CONFIRMED === $reservation->status &&
                    ! empty( $reservation->email ) &&
                    is_email( $reservation->email )
                ) {

                    $update_email_sent =
                        EZAU_Mailer::send_reservation_update(
                            $id
                        );

                }

                $slot = EZAU_Slot::get(
                    $reservation->slot_id
                );

                $message =
                    false === $update_email_sent
                        ? 'reservation-updated-email-failed'
                        : 'reservation-updated';

                wp_safe_redirect(
                    admin_url(
                        'admin.php?page=eza-slots&room_id=' .
                        $slot->room_id .
                        '&message=' .
                        $message
                    )
                );

                exit;

            }

        }

    }
    
    private function process_delete_actions() {

        // Delete event.
        if (
            isset( $_POST['ezau_action'] ) &&
            $_POST['ezau_action'] === 'delete_event' &&
            isset( $_POST['event_id'] ) &&
            isset( $_POST['ezau_nonce'] )
        ) {

            if (
                ! wp_verify_nonce(

                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),

                    'ezau_delete_event'

                )
            ) {

                wp_die(
                    'Security check failed.'
                );

            }

            $event_id =
                intval(

                    wp_unslash(
                        $_POST['event_id']
                    )

                );

            $deleted =
                EZAU_Event::delete(
                    $event_id
                );

            wp_safe_redirect(

                admin_url(

                    'admin.php?page=eza-events&message=' .
                    ( $deleted ? 'deleted' : 'delete-blocked' )

                )

            );

            exit;

        }
        
		// Delete room.
		if (
			isset( $_POST['ezau_action'] ) &&
			$_POST['ezau_action'] === 'delete_room' &&
			isset( $_POST['room_id'] ) &&
			isset( $_POST['event_id'] ) &&
			isset( $_POST['ezau_nonce'] )
		) {

			if (
				! wp_verify_nonce(

					sanitize_text_field(
						wp_unslash(
							$_POST['ezau_nonce']
						)
					),

					'ezau_delete_room'

				)
			) {

				wp_die(
					'Security check failed.'
				);

			}

			$room_id =
				intval(
					wp_unslash(
						$_POST['room_id']
					)
				);

			$event_id =
				intval(
					wp_unslash(
						$_POST['event_id']
					)
				);

			$deleted =
				EZAU_Room::delete(
					$room_id
				);

			if (
				isset( $_POST['setup_assistant'] ) &&
				'1' === sanitize_text_field( wp_unslash( $_POST['setup_assistant'] ?? '' ) )
			) {

				wp_safe_redirect(

					admin_url(

						'admin.php?page=eza-setup-assistant'
						. '&step=rooms'
						. '&event_id=' . $event_id
						. '&message=' .
                    ( $deleted ? 'room-deleted' : 'room-delete-blocked' )

					)

				);

				exit;

			}

			wp_safe_redirect(

				admin_url(

					'admin.php?page=eza-rooms&event_id=' .
					$event_id .
					'&message=' .
					( $deleted ? 'room-deleted' : 'room-delete-blocked' )

				)

			);

			exit;

		}
        
        // Delete slot.
        if (
            isset( $_POST['ezau_action'] ) &&
            $_POST['ezau_action'] === 'delete_slot' &&
            isset( $_POST['slot_id'] ) &&
            isset( $_POST['room_id'] ) &&
            isset( $_POST['ezau_nonce'] )
        ) {

            if (
                ! wp_verify_nonce(

                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),

                    'ezau_delete_slot'

                )
            ) {

                wp_die(
                    'Security check failed.'
                );

            }

            $slot_id =
                intval(
                    wp_unslash(
                        $_POST['slot_id']
                    )
                );

            $room_id =
                intval(
                    wp_unslash(
                        $_POST['room_id']
                    )
                );

            $deleted =
                EZAU_Slot::delete(
                    $slot_id
                );

            wp_safe_redirect(

                admin_url(

                    'admin.php?page=eza-slots&room_id=' .
                    $room_id .
                    '&message=' .
                    ( $deleted ? 'slot-deleted' : 'slot-delete-blocked' )

                )

            );

            exit;

        }
        
        // Delete all slots for a room (Setup Assistant).
        if (
            isset( $_POST['ezau_action'] ) &&
            $_POST['ezau_action'] === 'delete_slots' &&
            isset( $_POST['room_id'] ) &&
            isset( $_POST['event_id'] ) &&
            isset( $_POST['ezau_nonce'] )
        ) {

            if (
                ! wp_verify_nonce(

                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),

                    'ezau_delete_slots'

                )
            ) {

                wp_die(
                    'Security check failed.'
                );

            }

            $room_id =
                intval(

                    wp_unslash(
                        $_POST['room_id']
                    )

                );

            $event_id =
                intval(

                    wp_unslash(
                        $_POST['event_id']
                    )

                );

            $deleted =
                EZAU_Slot::delete_by_room(
                    $room_id
                );

            wp_safe_redirect(

                admin_url(

                    'admin.php?page=eza-setup-assistant'
                    . '&step=slots'
                    . '&event_id=' . $event_id
                    . '&message=' .
                    ( $deleted ? 'slots-deleted' : 'slots-delete-blocked' )

                )

            );

            exit;

        }

        // Manually confirm a pending reservation.
        if (
            isset( $_POST['ezau_action'] ) &&
            $_POST['ezau_action'] === 'admin_manual_confirm_reservation' &&
            isset( $_POST['reservation_id'] ) &&
            isset( $_POST['ezau_nonce'] )
        ) {

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_manual_confirm_reservation'
                )
            ) {

                wp_die(
                    'Security check failed. MC1'
                );

            }

            $reservation_id =
                intval(
                    wp_unslash(
                        $_POST['reservation_id']
                    )
                );

            $reservation =
                EZAU_Reservation::get(
                    $reservation_id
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
                    'Slot not found.'
                );

            }

            if ( EZAU_Reservation::STATUS_PENDING !== $reservation->status ) {

                wp_safe_redirect(
                    admin_url(
                        'admin.php?page=eza-slots&room_id=' .
                        $slot->room_id .
                        '&message=reservation-manual-confirm-failed'
                    )
                );

                exit;

            }

            $confirmed =
                EZAU_Reservation::manually_confirm(
                    $reservation_id
                );

            if ( ! $confirmed ) {

                wp_safe_redirect(
                    admin_url(
                        'admin.php?page=eza-slots&room_id=' .
                        $slot->room_id .
                        '&message=reservation-manual-confirm-failed'
                    )
                );

                exit;

            }

            $confirmation_email_sent = null;

            if (
                ! empty( sanitize_text_field( wp_unslash( $_POST['send_email'] ?? '' ) ) ) &&
                ! empty( $reservation->email ) &&
                is_email( $reservation->email )
            ) {

                $confirmation_email_sent =
                    EZAU_Mailer::send_reservation_confirmation(
                        $reservation_id
                    );

            }

            $message =
                false === $confirmation_email_sent
                    ? 'reservation-manually-confirmed-email-failed'
                    : 'reservation-manually-confirmed';

            wp_safe_redirect(
                admin_url(
                    'admin.php?page=eza-slots&room_id=' .
                    $slot->room_id .
                    '&message=' .
                    $message
                )
            );

            exit;

        }

        // Cancel reservation.
        if (
            isset( $_POST['ezau_action'] ) &&
            $_POST['ezau_action'] === 'admin_cancel_reservation' &&
            isset( $_POST['reservation_id'] ) &&
            isset( $_POST['ezau_nonce'] )
        ) {
            

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_cancel_reservation'
                )
            ) {

                wp_die(
                    'Security check failed. CA1'
                );

            }

            $reservation_id =
                intval(
                    wp_unslash(
                        $_POST['reservation_id']
                    )
                );

            $reservation =
                EZAU_Reservation::get(
                    $reservation_id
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
                    'Slot not found.'
                );

            }
            
            $success =
                EZAU_Reservation::cancel(
                    $reservation
                );

            if ( $success ) {

                $cancellation_email_sent = null;

                if ( ! empty( sanitize_text_field( wp_unslash( $_POST['send_email'] ?? '' ) ) ) ) {

                    $cancellation_email_sent =
                        EZAU_Mailer::send_reservation_cancellation(
                            $reservation->id
                        );

                }

                $message =
                    false === $cancellation_email_sent
                        ? 'reservation-cancelled-email-failed'
                        : 'reservation-cancelled';

                wp_safe_redirect(

                    admin_url(

                        'admin.php?page=eza-slots&room_id=' .
                        $slot->room_id .
                        '&message=' .
                        $message

                    )

                );

                exit;

            }

            wp_die(
                'Unable to cancel reservation.'
            );

        }
        
    }

    private function process_export_actions() {

        /*
         * Export event schedule.
         */
        if (
            isset( $_GET['page'] ) &&
            $_GET['page'] === 'eza-events' &&
            isset( $_GET['action'] ) &&
            $_GET['action'] === 'export-event-schedule' &&
            isset( $_GET['event_id'] )
        ) {

            $event_id =
                intval(
                    $_GET['event_id']
                );

            if (
                isset( $_GET['_wpnonce'] ) &&
                wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_GET['_wpnonce']
                        )
                    ),
                    'ezau_export_event_schedule_' .
                    $event_id
                )
            ) {

                EZAU_Export::download_event_schedule(
                    $event_id
                );

            }

            wp_die(
                'Security check failed.'
            );

        }

        /*
         * Export room schedule.
         */
        if (
            isset( $_GET['page'] ) &&
            in_array(
                $_GET['page'],
                array(
                    'eza-rooms',
                    'eza-slots',
                ),
                true
            ) &&
            isset( $_GET['action'] ) &&
            $_GET['action'] === 'export-room-schedule' &&
            isset( $_GET['room_id'] )
        ) {

            $room_id =
                intval(
                    $_GET['room_id']
                );

            if (
                isset( $_GET['_wpnonce'] ) &&
                wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_GET['_wpnonce']
                        )
                    ),
                    'ezau_export_room_schedule_' .
                    $room_id
                )
            ) {

                EZAU_Export::download_room_schedule(
                    $room_id
                );

            }

            wp_die(
                'Security check failed.'
            );

        }

    }
    
    /**
     * Dashboard page.
     */
    public function dashboard_page() {

        $dashboard = new EZAU_Dashboard();

        $dashboard->render();

    }
    
    /**
     * Plugin settings page.
     */
    public function settings_page() {

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if (
            isset(
                $_POST['ezau_nonce']
            )
        ) {

            if (
                ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['ezau_nonce']
                        )
                    ),
                    'ezau_save_settings'
                )
            ) {

                wp_die(
                    'Security check failed. B2'
                );

            }

            update_option(

                'ezau_style_mode',

                sanitize_key(

                    wp_unslash(
                        $_POST['style_mode'] ?? ''
                    )

                )

            );

            ?>

            <div class="notice notice-success is-dismissible">

                <p>

                    Settings saved.

                </p>

            </div>

            <?php

        }

        $style_mode =
            EZAU_Settings::get_style_mode();

        ?>

        <div class="wrap">

            <h1>

                EZ Auditions Settings

            </h1>

            <form method="post">

                <?php

                wp_nonce_field(
                    'ezau_save_settings',
                    'ezau_nonce'
                );

                ?>

                <table class="form-table">

                    <tr>

                        <th scope="row">

                            Frontend Style

                        </th>

                        <td>

                            <label>

                                <input
                                    type="radio"
                                    name="style_mode"
                                    value="ezauditions"
                                    <?php checked(
                                        $style_mode,
                                        'ezauditions'
                                    ); ?>
                                >

                                <strong>

                                    EZ Auditions Theme

                                </strong>

                            </label>

                            <p class="description">

                                Recommended. Uses EZ Auditions’
                                built-in styles to provide a consistent
                                appearance regardless of your WordPress
                                theme.

                            </p>

                            <br>

                            <label>

                                <input
                                    type="radio"
                                    name="style_mode"
                                    value="theme"
                                    <?php checked(
                                        $style_mode,
                                        'theme'
                                    ); ?>
                                >

                                <strong>

                                    Use Theme Styles

                                </strong>

                            </label>

                            <p class="description">

                                Uses your active Wordpress theme's typography,
                                buttons, and form styling instead of
                                EZ Auditions’ built-in design.

                            </p>

                        </td>

                    </tr>

                </table>

                <?php

                submit_button(
                    'Save Settings'
                );

                ?>

            </form>

        </div>

        <?php

    }
    
    public function events_page() {

        $events = new EZAU_Events();
        $events->render();

    }
    
    /**
     * New Event page.
     */
    public function new_event_page() {

        $form_data = EZAU_Form_State::get(
            'event_new'
        );

        echo '<div class="wrap">';

        $this->render_breadcrumbs(

            array(

                'Events' => admin_url(
                    'admin.php?page=eza-events'
                ),

                'New Event' => null,

            )

        );

        EZAU_UI::page_header(
            'New Event'
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        if ( isset( $_GET['ezau_error'] ) ) {

            EZAU_UI::notice_error(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                sanitize_text_field(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                        $_GET['ezau_error']
                    )
                )
            );

        }

        EZAU_UI::form_container_start();

        ?>

        <form method="post">

            <?php

            wp_nonce_field(
                'ezau_save_event',
                'ezau_nonce'
            );

            require
                EZAU_PLUGIN_DIR .
                'admin/views/forms/event.php';
                
            EZAU_UI::summary_card(

                array(

                    'status' => 'info',

                    'heading' => 'What\'s Next?',

                    'description' =>
                        'After creating this event, you can continue configuring it by adding audition rooms, creating audition slots, and creating or connecting a Reservation Page.',

                )

            );

            EZAU_UI::action_bar(

                array(

                    'label' => 'Create Event',

                ),

                array(

                    array(

                        'label' => 'Cancel',

                        'url'   => admin_url(
                            'admin.php?page=eza-events'
                        ),

                    ),

                )

            );

            ?>

        </form>

        <?php

        EZAU_UI::form_container_end();

        $this->render_event_status_script();

        echo '</div>';

    }

    /**
     * Edit Event page.
     */
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    public function edit_event_page() {

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        $id = isset( $_GET['id'] )
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
            ? intval( $_GET['id'] )
            : 0;

        $event = EZAU_Event::get(
            $id
        );

        if ( ! $event ) {

            echo '<div class="wrap">';
            echo '<h1>Event Not Found</h1>';
            echo '</div>';

            return;

        }

        $form_data = EZAU_Form_State::get(
            'event_edit_' . $id
        );

        $form_data = array(

            'title' =>

                $form_data['title']
                    ?? $event->title,

            'location' =>

                $form_data['location']
                    ?? $event->location,

            'public_page_id' =>

                intval(
                    $form_data['public_page_id']
                        ?? $event->public_page_id
                ),

            'description' =>

                $form_data['description']
                    ?? $event->description,

            'status' =>

                $form_data['status']
                    ?? $event->status,

            'signup_open' =>

                $form_data['signup_open']
                    ?? (
                        ! empty( $event->signup_open )
                            ? EZAU_Event::format_datetime_local(
                                $event->signup_open
                            )
                            : ''
                    ),

            'signup_close' =>

                $form_data['signup_close']
                    ?? (
                        ! empty( $event->signup_close )
                            ? EZAU_Event::format_datetime_local(
                                $event->signup_close
                            )
                            : ''
                    ),

        );

        echo '<div class="wrap">';

        $this->render_breadcrumbs(

            array(

                'Events' => admin_url(
                    'admin.php?page=eza-events'
                ),

                $event->title => admin_url(
                    'admin.php?page=eza-events'
                ),

                'Edit Event' => null,

            )

        );

        EZAU_UI::page_header(
            'Edit Event'
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        if ( isset( $_GET['ezau_error'] ) ) {

            EZAU_UI::notice_error(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                sanitize_text_field(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                        $_GET['ezau_error']
                    )
                )
            );

        }
        
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        
        if (
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
            isset( $_GET['message'] ) &&
            'reservation-page-updated' ===
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                $_GET['message']
        ) {

            EZAU_UI::notice_success(
                'Reservation Page updated successfully.'
            );

        }
        
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        
        if (
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
            isset( $_GET['message'] ) &&
            'settings-updated' ===
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                $_GET['message']
        ) {

            EZAU_UI::notice_success(
                'Event Settings updated successfully.'
            );

        }

        EZAU_UI::form_container_start();

        ?>

        <form method="post">

            <?php

            wp_nonce_field(
                'ezau_update_event',
                'ezau_nonce'
            );

            ?>

            <input
                type="hidden"
                name="ezau_action"
                value="update_event"
            >

            <input
                type="hidden"
                name="id"
                value="<?php
                echo esc_attr(
                    $id
                );
                ?>"
            >

            <?php

            require
                EZAU_PLUGIN_DIR .
                'admin/views/forms/event.php';

            EZAU_Reservation_Page_Status::render_card(
                $event
            );

            ?>

            <hr>

            <p>

                <button
                    type="button"
                    class="button eza-event-settings-button"
                    id="eza-event-settings-button"
                    data-eza-modal="eza-event-settings-modal"
                >

                    Event Settings&hellip;

                </button>

            </p>

            <?php

            EZAU_UI::action_bar(

                array(

                    'label' => 'Update Event',

                ),

                array(

                    array(

                        'label' => 'Cancel',

                        'url' => admin_url(
                            'admin.php?page=eza-events'
                        ),

                    ),

                )

            );

            ?>

        </form>

        <?php

        EZAU_Reservation_Page_Status::render_modal(
            $event
        );
        
        EZAU_Event_Settings_Modal::render(
            $event
        );
        
        EZAU_UI::form_container_end();

        $this->render_event_status_script();

        echo '</div>';

    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    public function rooms_page() {

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
    $event_id = isset( $_GET['event_id'] )
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        ? intval( $_GET['event_id'] )
        : 0;

    $event = EZAU_Event::get( $event_id );

    if ( ! $event ) {

        echo '<div class="wrap">';

        EZAU_UI::notice_error(
            'Event not found.'
        );

        echo '</div>';

        return;

    }

    $table = new EZAU_Rooms_List_Table(
        $event_id
    );

    $table->prepare_items();

    echo '<div class="wrap">';

    $this->render_breadcrumbs(

        array(

            'Events' => admin_url(
                'admin.php?page=eza-events'
            ),

            $event->title => admin_url(
                'admin.php?page=eza-events'
            ),

            'Rooms' => null,

        )

    );

    EZAU_UI::page_header(
        'Rooms: ' . $event->title,
        '',
        
        array(

            array(

                'label' => 'Add Room',

                'url' => admin_url(
                    'admin.php?page=eza-room-new&event_id=' .
                    $event_id
                ),

            ),

        )
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    );

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    if ( isset( $_GET['message'] ) ) {

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        switch ( $_GET['message'] ) {

            case 'room-created':

                EZAU_UI::notice_success(
                    'Room created successfully.'
                );

                break;

            case 'room-updated':

                EZAU_UI::notice_success(
                    'Room updated successfully.'
                );

                break;

            case 'room-deleted':

                EZAU_UI::notice_success(
                    'Room deleted successfully.'
                );

                break;

            case 'room-delete-blocked':

                EZAU_UI::notice_error(
                    'This room cannot be deleted because it has current pending or confirmed reservations. Cancel or allow those reservations to expire before deleting the room.'
                );

                break;

        }

    }

    echo '<form method="post">';

    $table->display();

    echo '</form>';

    echo '</div>';

    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    public function new_room_page() {

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        $event_id = isset( $_GET['event_id'] )
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
            ? intval( $_GET['event_id'] )
            : 0;

        $event = EZAU_Event::get(
            $event_id
        );

        if ( ! $event ) {

            EZAU_UI::page_header(
                'Event Not Found'
            );

            return;

        }

    $form_data = EZAU_Form_State::get(
        'room_new'
    );

    $this->render_breadcrumbs(

        array(

            'Events' => admin_url(
                'admin.php?page=eza-events'
            ),

            $event->title => admin_url(
                'admin.php?page=eza-events'
            ),

            'Rooms' => admin_url(
                'admin.php?page=eza-rooms&event_id=' .
                $event->id
            ),

            'Add Room' => null,

        )

    );

    EZAU_UI::page_header(
        'Add Room: ' .
        $event->title
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        if ( isset( $_GET['ezau_error'] ) ) {

            EZAU_UI::notice_error(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                sanitize_text_field(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                        $_GET['ezau_error']
                    )
                )
            );

        }
        
        EZAU_UI::form_container_start();

        ?>

        <form method="post">

            <?php

            wp_nonce_field(
                'ezau_save_room',
                'ezau_nonce'
            );

            ?>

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
                'admin/views/forms/room.php';

            EZAU_UI::action_bar(

                array(

                    'label' => 'Save Room',

                ),

                array(

                    array(

                        'label' => 'Cancel',

                        'url' => admin_url(
                            'admin.php?page=eza-events'
                        ),

                    ),

                )

            );

            ?>

        </form>

        <?php
        
        EZAU_UI::form_container_end();

    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    public function edit_room_page() {

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        $id = isset( $_GET['id'] )
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
            ? intval( $_GET['id'] )
            : 0;

        $room = EZAU_Room::get(
            $id
        );

        if ( ! $room ) {

            EZAU_UI::page_header(
                'Room Not Found'
            );

            EZAU_UI::notice_error(
                'Room not found.'
            );

            return;

        }

        $event = EZAU_Event::get(
            $room->event_id
        );

        $form_data = EZAU_Form_State::get(
            'room_edit_' . $id
        );

        $form_data = array(

            'name' =>

                $form_data['name']
                    ?? $room->name,

            'description' =>

                $form_data['description']
                    ?? $room->description,

        );

        echo '<div class="wrap">';

        $this->render_breadcrumbs(

            array(

                'Events' => admin_url(
                    'admin.php?page=eza-events'
                ),

                $event->title => admin_url(
                    'admin.php?page=eza-events'
                ),

                'Rooms' => admin_url(
                    'admin.php?page=eza-rooms&event_id=' .
                    $event->id
                ),

                'Edit Room' => null,

            )

        );

        EZAU_UI::page_header(

            'Edit Room',

            'Update the room information used for this audition event.'

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        if ( isset( $_GET['ezau_error'] ) ) {

            EZAU_UI::notice_error(

                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                sanitize_text_field(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                        $_GET['ezau_error']
                    )
                )

            );

        }
        
        EZAU_UI::form_container_start();

        ?>

        <form method="post">

            <?php

            wp_nonce_field(
                'ezau_update_room',
                'ezau_nonce'
            );

            ?>

            <input
                type="hidden"
                name="id"
                value="<?php
                echo esc_attr(
                    $id
                );
                ?>"
            >

            <?php

            require
                EZAU_PLUGIN_DIR .
                'admin/views/forms/room.php';

            EZAU_UI::action_bar(

                array(

                    'label' => 'Update Room',

                ),

                array(

                    array(

                        'label' => 'Cancel',

                        'url' => admin_url(
                            'admin.php?page=eza-rooms&event_id=' .
                            $room->event_id
                        ),

                    ),

                )

            );

            ?>

        </form>

        <?php
        
        EZAU_UI::form_container_end();

        echo '</div>';

    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    public function slots_page() {

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        $room_id = isset( $_GET['room_id'] )
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
            ? intval( $_GET['room_id'] )
            : 0;

        $room = EZAU_Room::get(
            $room_id
        );

        if ( ! $room ) {

            EZAU_UI::page_header(
                'Room Not Found'
            );

            EZAU_UI::notice_error(
                'Room not found.'
            );

            return;

        }

        $event = EZAU_Event::get(
            $room->event_id
        );

        $table = new EZAU_Slots_List_Table(
            $room_id
        );

        $table->prepare_items();

        echo '<div class="wrap">';

        $this->render_breadcrumbs(

            array(

                'Events' => admin_url(
                    'admin.php?page=eza-events'
                ),

                $event->title => admin_url(
                    'admin.php?page=eza-events'
                ),

                $room->name => admin_url(
                    'admin.php?page=eza-rooms&event_id=' .
                    $event->id
                ),

                'Audition Slots' => null,

            )

        );

        EZAU_UI::page_header(

            'Slots: ' . $room->name,

            'Manage the audition slots for this room.',

            array(

                array(

                    'label' => 'Generate Slots',

                    'url' => admin_url(
                        'admin.php?page=eza-slot-generate&room_id=' .
                        $room_id
                    ),

                ),

                array(

                    'label' => 'Add Individual Slot',

                    'url' => admin_url(
                        'admin.php?page=eza-slot-new&room_id=' .
                        $room_id
                    ),

                ),

                array(

                    'label' => 'Export Room Schedule',

                    'url' => wp_nonce_url(

                        admin_url(
                            'admin.php?page=eza-slots' .
                            '&action=export-room-schedule' .
                            '&room_id=' . $room_id
                        ),

                        'ezau_export_room_schedule_' .
                        $room_id

                    ),

                ),

            )

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        if ( isset( $_GET['message'] ) ) {

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
            switch ( $_GET['message'] ) {

                case 'slot-created':

                    EZAU_UI::notice_success(
                        'Slot created successfully.'
                    );

                    break;

                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                case 'generated':

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.

                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                    $generated_count = isset( $_GET['count'] )
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                        ? intval( $_GET['count'] )
                        : 0;

                    EZAU_UI::notice_success(
                        sprintf(
                            '%d audition slot%s generated successfully.',
                            $generated_count,
                            1 === $generated_count ? '' : 's'
                        )
                    );

                    break;

                case 'slot-deleted':

                    EZAU_UI::notice_success(
                        'Slot deleted successfully.'
                    );

                    break;

                case 'slot-delete-blocked':

                    EZAU_UI::notice_error(
                        'This slot cannot be deleted because it has a current pending or confirmed reservation. Cancel or allow the reservation to expire before deleting the slot.'
                    );

                    break;

                case 'slot-updated':

                    EZAU_UI::notice_success(
                        'Slot updated successfully.'
                    );

                    break;

                case 'reserved':

                    EZAU_UI::notice_success(
                        'Reservation created successfully.'
                    );

                    break;

                case 'reserved-email-failed':

                    EZAU_UI::notice_warning(
                        'Reservation created successfully, but the confirmation email could not be sent. See Recent Activity for details.'
                    );

                    break;

                case 'reservation-manually-confirmed':

                    EZAU_UI::notice_success(
                        'Reservation manually confirmed successfully.'
                    );

                    break;

                case 'reservation-manually-confirmed-email-failed':

                    EZAU_UI::notice_warning(
                        'Reservation manually confirmed successfully, but the confirmation email could not be sent. See Recent Activity for details.'
                    );

                    break;

                case 'reservation-manual-confirm-failed':

                    EZAU_UI::notice_error(
                        'This reservation could not be manually confirmed. It may have expired or already been confirmed or cancelled.'
                    );

                    break;

                case 'reservation-updated':

                    EZAU_UI::notice_success(
                        'Reservation updated successfully.'
                    );

                    break;

                case 'reservation-updated-email-failed':

                    EZAU_UI::notice_warning(
                        'Reservation updated successfully, but the update email could not be sent. See Recent Activity for details.'
                    );

                    break;

                case 'reservation-cancelled':

                    EZAU_UI::notice_success(
                        'Reservation cancelled.'
                    );

                    break;

                case 'reservation-cancelled-email-failed':

                    EZAU_UI::notice_warning(
                        'Reservation cancelled successfully, but the cancellation email could not be sent. See Recent Activity for details.'
                    );

                    break;

            }

        }

        echo '<form method="post">';

        $table->display();

        echo '</form>';

        foreach ( $table->items as $slot ) {

            EZAU_Confirm_Reservation_Modal::render(
                $slot
            );

            EZAU_Cancel_Reservation_Modal::render(
                $slot
            );

        }

        echo '</div>';

    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    public function new_slot_page() {

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        $room_id = isset( $_GET['room_id'] )
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
            ? intval( $_GET['room_id'] )
            : 0;

        $room = EZAU_Room::get(
            $room_id
        );

        if ( ! $room ) {

            EZAU_UI::page_header(
                'Room Not Found'
            );

            return;

        }

        $event = EZAU_Event::get(
            $room->event_id
        );

        if ( ! $event ) {

            EZAU_UI::page_header(
                'Event Not Found'
            );

            return;

        }

        $form_data = EZAU_Form_State::get(
            'slot_new'
        );

        $this->render_breadcrumbs(

            array(

                'Events' => admin_url(
                    'admin.php?page=eza-events'
                ),

                $event->title => admin_url(
                    'admin.php?page=eza-events'
                ),

                $room->name => admin_url(
                    'admin.php?page=eza-rooms&event_id=' .
                    $event->id
                ),

                'Audition Slots' => admin_url(
                    'admin.php?page=eza-slots&room_id=' .
                    $room->id
                ),

                'Add Slot' => null,

            )

        );

        EZAU_UI::page_header(
            'Add Slot: ' .
            $room->name
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        if ( isset( $_GET['ezau_error'] ) ) {

            EZAU_UI::notice_error(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                sanitize_text_field(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                        $_GET['ezau_error']
                    )
                )
            );

        }
        
        EZAU_UI::form_container_start();

        ?>

        <form method="post">

            <?php

            wp_nonce_field(
                'ezau_save_slot',
                'ezau_nonce'
            );

            ?>

            <input
                type="hidden"
                name="room_id"
                value="<?php
                echo esc_attr(
                    $room_id
                );
                ?>"
            >

            <?php

            $show_status = true;

            require
                EZAU_PLUGIN_DIR .
                'admin/views/forms/slot.php';

            EZAU_UI::action_bar(

                array(

                    'label' => 'Save Slot',

                ),

                array(

                    array(

                        'label' => 'Cancel',

                        'url' => admin_url(
                            'admin.php?page=eza-slots&room_id=' .
                            $room_id
                        ),

                    ),

                )

            );

            ?>

        </form>

        <?php
        
        EZAU_UI::form_container_end();

    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    public function edit_slot_page() {

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        $id = isset( $_GET['id'] )
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
            ? intval( $_GET['id'] )
            : 0;

        $slot = EZAU_Slot::get(
            $id
        );

        if ( ! $slot ) {

            EZAU_UI::page_header(
                'Slot Not Found'
            );

            return;

        }

        $room = EZAU_Room::get(
            $slot->room_id
        );

        $event = EZAU_Event::get(
            $room->event_id
        );

        $active_reservation = EZAU_Reservation::get_by_slot( $id );

        $form_data = EZAU_Form_State::get(
            'slot_edit_' . $id
        );

        $form_data = array(

            'slot_time' =>

                $form_data['slot_time']
                    ?? ( false !== EZAU_Date_Time::timestamp( $slot->slot_time )
                        ? wp_date(
                            'Y-m-d\TH:i',
                            EZAU_Date_Time::timestamp( $slot->slot_time )
                        )
                        : '' ),

            'duration_minutes' =>

                $form_data['duration_minutes']
                    ?? $slot->duration_minutes,

            'status' =>

                $form_data['status']
                    ?? $slot->status,

        );

        echo '<div class="wrap">';

        $this->render_breadcrumbs(

            array(

                'Events' => admin_url(
                    'admin.php?page=eza-events'
                ),

                $event->title => admin_url(
                    'admin.php?page=eza-events'
                ),

                $room->name => admin_url(
                    'admin.php?page=eza-rooms&event_id=' .
                    $event->id
                ),

                'Audition Slots' => admin_url(
                    'admin.php?page=eza-slots&room_id=' .
                    $room->id
                ),

                'Edit Slot' => null,

            )

        );

        EZAU_UI::page_header(

            'Edit Slot',

            'Update an individual audition slot.'

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        if ( isset( $_GET['ezau_error'] ) ) {

            EZAU_UI::notice_error(

                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                sanitize_text_field(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                        $_GET['ezau_error']
                    )
                )

            );

        }
        
        EZAU_UI::form_container_start();

        ?>

        <form method="post">

            <?php

            wp_nonce_field(
                'ezau_update_slot',
                'ezau_nonce'
            );

            ?>

            <input
                type="hidden"
                name="id"
                value="<?php
                echo esc_attr(
                    $id
                );
                ?>"
            >

            <?php

            $show_status = true;
            $has_active_reservation = (bool) $active_reservation;

            require
                EZAU_PLUGIN_DIR .
                'admin/views/forms/slot.php';

            EZAU_UI::action_bar(

                array(

                    'label' => 'Update Slot',

                ),

                array(

                    array(

                        'label' => 'Cancel',

                        'url' => admin_url(
                            'admin.php?page=eza-slots&room_id=' .
                            $slot->room_id
                        ),

                    ),

                )

            );

            ?>

        </form>

        <?php
        
        EZAU_UI::form_container_end();

        echo '</div>';

    }
    
    /**
     * Generate slots page.
     */
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    public function generate_slots_page() {

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        $room_id = isset( $_GET['room_id'] )
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
            ? intval( $_GET['room_id'] )
            : 0;

        $room = EZAU_Room::get( $room_id );

        if ( ! $room ) {

            echo '<div class="wrap">';
            echo '<h1>Room Not Found</h1>';
            echo '</div>';

            return;

        }

        $event = EZAU_Event::get(
            $room->event_id
        );

        $form_data = EZAU_Form_State::get(
            'generate_slots'
        );

        echo '<div class="wrap">';

        $this->render_breadcrumbs(

            array(

                'Events' => admin_url(
                    'admin.php?page=eza-events'
                ),

                $event->title => admin_url(
                    'admin.php?page=eza-events'
                ),

                $room->name => admin_url(
                    'admin.php?page=eza-rooms&event_id=' .
                    $event->id
                ),

                'Audition Slots' => admin_url(
                    'admin.php?page=eza-slots&room_id=' .
                    $room->id
                ),

                'Generate Slots' => null,

            )

        );

        EZAU_UI::page_header(
            'Generate Slots: ' .
            $room->name
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        if ( isset( $_GET['ezau_error'] ) ) {

            EZAU_UI::notice_error(
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                sanitize_text_field(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                        $_GET['ezau_error']
                    )
                )
            );

        }

        EZAU_UI::form_container_start();

        ?>

        <form method="post">

            <?php

            wp_nonce_field(
                'ezau_generate_slots',
                'ezau_nonce'
            );

            ?>

            <input
                type="hidden"
                name="room_id"
                value="<?php echo esc_attr(
                    $room_id
                ); ?>"
            >

            <?php

            require
                EZAU_PLUGIN_DIR .
                'admin/views/forms/generate-slots.php';

            ?>

            <div
                id="eza-slot-preview"
                style="
                    visibility:hidden;
                    min-height:90px;
                    margin:20px 0;
                    padding:12px 16px;
                    border:1px solid #ccd0d4;
                    border-left:4px solid #2271b1;
                    background:#fff;
                    box-sizing:border-box;
                    max-width:500px;
                "
            ></div>

            <?php

            EZAU_Form_Helpers::render_form_action_bar(
                'Generate Slots',
                array(

                    array(
                        'label' => 'Cancel',
                        'url'   => admin_url(
                            'admin.php?page=eza-slots&room_id=' .
                            $room_id
                        ),
                    ),

                )
            );

            ?>

        </form>

        <?php

        EZAU_UI::form_container_end();

        EZAU_Form_Helpers::render_slot_preview_script();

        echo '</div>';

    }
    

    /**
     * Render a dashboard metric card.
     *
     * @param string $title Card title.
     * @param int    $value Card value.
     * @param string $color Optional value color.
     */
    private function render_dashboard_card(
        $title,
        $value,
        $color = '#23282d'
    ) {

        ?>

        <div
            style="
                background:#fff;
                border:1px solid #ccd0d4;
                border-radius:8px;
                box-shadow:0 1px 3px rgba(0,0,0,.08);
                padding:22px;
                text-align:center;
                min-height:145px;
                display:flex;
                flex-direction:column;
                justify-content:center;
            "
        >

            <div
                style="
                    font-size:13px;
                    text-transform:uppercase;
                    letter-spacing:.05em;
                    color:#646970;
                    margin-bottom:10px;
                "
            >
                <?php echo esc_html( $title ); ?>
            </div>

            <div
                style="
                    font-size:42px;
                    font-weight:700;
                    line-height:1;
                    color:<?php echo esc_attr( $color ); ?>;
                "
            >
                <?php echo esc_html( $value ); ?>
            </div>

        </div>

        <?php

    }
    

    /**
     * Render the event status script.
     */
    private function render_event_status_script() {

        // Event status behavior is handled by the enqueued admin script.

    }
    
    private function render_breadcrumbs( $items ) {

    echo '<p style="margin: 8px 0 15px;">';

    $last = array_key_last( $items );

    foreach ( $items as $label => $url ) {

        if ( $url ) {

            echo '<a href="' .
                esc_url( $url ) .
                '">' .
                esc_html( $label ) .
                '</a>';

        } else {

            echo '<strong>' .
                esc_html( $label ) .
                '</strong>';

        }

        if ( $label !== $last ) {
            echo ' &raquo; ';
        }

    }

    echo '</p>';

    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    public function new_reservation_page() {

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        $slot_id = isset( $_GET['slot_id'] )
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
            ? intval( $_GET['slot_id'] )
            : 0;

        $slot = EZAU_Slot::get(
            $slot_id
        );

        if ( ! $slot ) {

            EZAU_UI::page_header(
                'Slot Not Found'
            );

            EZAU_UI::notice_error(
                'Slot not found.'
            );

            return;

        }

        $room = EZAU_Room::get(
            $slot->room_id
        );

        $event = EZAU_Event::get(
            $room->event_id
        );

        $form_data = EZAU_Form_State::get(
            'reservation'
        );

        echo '<div class="wrap">';

        $this->render_breadcrumbs(

            array(

                'Events' => admin_url(
                    'admin.php?page=eza-events'
                ),

                $event->title => admin_url(
                    'admin.php?page=eza-events'
                ),

                $room->name => admin_url(
                    'admin.php?page=eza-rooms&event_id=' .
                    $event->id
                ),

                'Audition Slots' => admin_url(
                    'admin.php?page=eza-slots&room_id=' .
                    $room->id
                ),

                'New Reservation' => null,

            )

        );

        EZAU_UI::page_header(

            'Reserve Slot',

            'Create a reservation for the selected audition slot.'

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        if ( isset( $_GET['ezau_error'] ) ) {

            EZAU_UI::notice_error(

                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                sanitize_text_field(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                        $_GET['ezau_error']
                    )
                )

            );

        }



        ?>

        <p>

            <strong>

                Time:

            </strong>

            <?php

            echo esc_html(
                EZAU_Date_Time::format_slot_date(
                    $slot->slot_time
                )
            );

            ?>

            &nbsp;

            <?php

            echo esc_html(
                EZAU_Date_Time::format_slot_time(
                    $slot->slot_time
                )
            );

            ?>

        </p>
        
        <?php
        
        EZAU_UI::form_container_start();
        
        ?>

        <form method="post">

            <?php

            wp_nonce_field(
                'ezau_save_reservation',
                'ezau_nonce'
            );

            ?>

            <input
                type="hidden"
                name="slot_id"
                value="<?php
                echo esc_attr(
                    $slot_id
                );
                ?>"
            >

            <?php

            require
                EZAU_PLUGIN_DIR .
                'admin/views/forms/reservation.php';

            EZAU_UI::action_bar(

                array(

                    'label' => 'Save Reservation',

                ),

                array(

                    array(

                        'label' => 'Back',

                        'url' => admin_url(
                            'admin.php?page=eza-slots&room_id=' .
                            $room->id
                        ),

                    ),

                )

            );

            ?>

        </form>

        <?php
        
        EZAU_UI::form_container_end();

        echo '</div>';

    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
    public function edit_reservation_page() {

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        $id = isset( $_GET['id'] )
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
            ? intval( $_GET['id'] )
            : 0;

        $reservation = EZAU_Reservation::get(
            $id
        );

        if ( ! $reservation ) {

            EZAU_UI::page_header(
                'Reservation Not Found'
            );

            EZAU_UI::notice_error(
                'Reservation not found.'
            );

            return;

        }

        $slot = EZAU_Slot::get(
            $reservation->slot_id
        );

        $room = EZAU_Room::get(
            $slot->room_id
        );

        $event = EZAU_Event::get(
            $room->event_id
        );

        $form_data = EZAU_Form_State::get(
            'reservation_edit_' . $id
        );

        $form_data = array(

            'first_name' =>

                $form_data['first_name']
                    ?? $reservation->first_name,

            'last_name' =>

                $form_data['last_name']
                    ?? $reservation->last_name,

            'email' =>

                $form_data['email']
                    ?? $reservation->email,

            'phone' =>

                $form_data['phone']
                    ?? EZAU_Reservation::format_phone(
                        $reservation->phone
                    ),

            'notes' =>

                $form_data['notes']
                    ?? $reservation->notes,

            'send_update_email' =>

                ! empty( $form_data['send_update_email'] ),

        );

        echo '<div class="wrap">';

        $this->render_breadcrumbs(

            array(

                'Events' => admin_url(
                    'admin.php?page=eza-events'
                ),

                $event->title => admin_url(
                    'admin.php?page=eza-events'
                ),

                $room->name => admin_url(
                    'admin.php?page=eza-rooms&event_id=' .
                    $event->id
                ),

                'Audition Slots' => admin_url(
                    'admin.php?page=eza-slots&room_id=' .
                    $room->id
                ),

                'Edit Reservation' => null,

            )

        );

        EZAU_UI::page_header(

            'Edit Reservation',

            'Update the reservation information for this audition slot.'

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
        if ( isset( $_GET['ezau_error'] ) ) {

            EZAU_UI::notice_error(

                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                sanitize_text_field(
                    wp_unslash(
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce is not applicable.
                        $_GET['ezau_error']
                    )
                )

            );

        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        if ( isset( $_GET['message'] ) ) {

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
            switch ( sanitize_key( wp_unslash( $_GET['message'] ) ) ) {

            }

        }

        ?>

        <p>

            <strong>

                Time:

            </strong>

            <?php

            echo esc_html(
                EZAU_Date_Time::format_slot_date(
                    $slot->slot_time
                )
            );

            ?>

            &nbsp;

            <?php

            echo esc_html(
                EZAU_Date_Time::format_slot_time(
                    $slot->slot_time
                )
            );

            ?>

        </p>
                
        <?php
        
        EZAU_UI::form_container_start();
        
        ?>

        <form method="post">

            <?php

            wp_nonce_field(
                'ezau_update_reservation',
                'ezau_nonce'
            );

            ?>

            <input
                type="hidden"
                name="id"
                value="<?php
                echo esc_attr(
                    $id
                );
                ?>"
            >

            <?php

            require
                EZAU_PLUGIN_DIR .
                'admin/views/forms/reservation.php';

            $delete_url = wp_nonce_url(

                admin_url(

                    'admin.php?page=eza-reservation-edit' .
                    '&action=delete-reservation' .
                    '&id=' . $reservation->id

                ),

                'ezau_delete_reservation_' .
                $reservation->id

            );

            EZAU_UI::action_bar(

                array(

                    'label' => 'Update Reservation',

                    'class' => 'eza-reservation-update-submit',

                ),

                array(

                    array(

                        'label' => 'Back',

                        'url' => admin_url(
                            'admin.php?page=eza-slots&room_id=' .
                            $room->id
                        ),

                    ),

                )

            );

            ?>

        </form>

        <?php
        
        EZAU_UI::form_container_end();

        ?>


        <?php

        echo '</div>';

    }
    
}