<?php

namespace Zeventra\Admin;
use Zeventra\Admin\PluginOptions\Framework;
use Zeventra\Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'Zeventra\Admin\Init' ) ) {
    return;
}

class PluginOptions {

    private static $_instance = null;

    public $helper;

    public static function get_instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

    public function __construct() {
        $this->init();
        $this->helper = new Helper();
    }

    public function init() {
        $this->load_framework();
        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
    }

    /**
     * Settings pages require `manage_event_settings` (granted to administrators)
     * or `manage_options` as a fallback so administrators are never locked out.
     *
     * @return bool
     */
    private function user_can_manage_event_settings() {
        return current_user_can( 'manage_event_settings' ) || current_user_can( 'manage_options' );
    }

    /**
     * Available Shortcodes page requires `manage_event_shortcodes` or `manage_options`.
     *
     * @return bool
     */
    private function user_can_manage_event_shortcodes() {
        return current_user_can( 'manage_event_shortcodes' ) || current_user_can( 'manage_options' );
    }

    public function add_admin_menu() {
        add_submenu_page(
            'zeventra',
            __( 'Plugin Settings', 'zeventra' ),
            __( 'Plugin Settings', 'zeventra' ),
            'manage_event_settings',
            'zeventra-settings',
            [ $this, 'render_settings_page' ]
        );
        add_submenu_page(
            'zeventra',
            __( 'Available Shortcodes', 'zeventra' ),
            __( 'Available Shortcodes', 'zeventra' ),
            'manage_event_shortcodes',
            'zozo-event-available-shortcodes',
            [ $this, 'render_available_shortcodes_page' ]
        );
    }

    public function load_framework() {
        require_once ( ZEVENTRA_PLUGIN_DIR . 'admin/plugin-options/framework.php' );
        Framework::$option_name= 'zozo_eventcalendar';
    }

    public function load_config() {
        require_once ( ZEVENTRA_PLUGIN_DIR . 'admin/plugin-options/config.php' );
    }

    public function render_settings_page() {
        if ( ! $this->user_can_manage_event_settings() ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'zeventra' ) );
        }

        $screen = get_current_screen();
        $current_page = $screen->base;

        ?>
        <div class="wrap zozo-admin-wrap">
            <?php 
                if ( isset( $_POST['save_zozo_eventbuilder_options'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['save_zozo_eventbuilder_options'] ) ), 'zozo_eventbuilder_options' ) ) {
                    if ( $this->user_can_manage_event_settings() && isset( $_POST['zozo_eventcalendar'] ) ) {
                        $eventbuilder_data = map_deep( wp_unslash( $_POST['zozo_eventcalendar'] ), 'sanitize_text_field' );

                        // Page Templates assignments store page IDs (0 = automatic detection).
                        $page_template_keys = array(
                            'zozo_booking_form_page',
                            'zozo_booking_payment_page',
                            'zozo_booking_success_page',
                            'zozo_login_page',
                            'zozo_register_page',
                            'zozo_full_calendar_page',
                        );
                        foreach ( $page_template_keys as $page_opt_key ) {
                            if ( array_key_exists( $page_opt_key, $eventbuilder_data ) ) {
                                $eventbuilder_data[ $page_opt_key ] = (string) absint( $eventbuilder_data[ $page_opt_key ] );
                            }
                        }

                        // Preserve non-UI keys still read by frontend (legacy / programmatic).
                        $existing_opts = get_option( 'zozo_eventcalendar', array() );
                        if ( is_array( $existing_opts ) ) {
                            foreach ( array( 'lazy_load', 'load_more' ) as $preserve_key ) {
                                if ( ! array_key_exists( $preserve_key, $eventbuilder_data ) && array_key_exists( $preserve_key, $existing_opts ) ) {
                                    $eventbuilder_data[ $preserve_key ] = $existing_opts[ $preserve_key ];
                                }
                            }
                        }

                        update_option( 'zozo_eventcalendar', $eventbuilder_data );
                    }
                }
                Framework::$zozo_eventbuilder = get_option( 'zozo_eventcalendar', array() );

                $this->load_config();
            ?>
            <form action="#" method="post" enctype="multipart/form-data" id="zozo-eventbuilder-options-form">
                <?php wp_nonce_field( 'zozo_eventbuilder_options', 'save_zozo_eventbuilder_options' ); ?>
                <div class="zozo-eventbuilder-settings-wrap">
                    <div class="zozo-eventbuilder-header-bar">
                        <div class="zozo-eventbuilder-header-left">
                            <div class="eventbuilder-admin-logo-inline">
                                <img src="<?php echo esc_url( ZEVENTRA_PLUGIN_URL . 'admin/assets/images/icon.png' ); ?>" alt="<?php echo esc_attr__( 'Zeventra', 'zeventra' ); ?>">
					        </div>
                            <h6 class="title">
                                <?php esc_html_e( 'Plugin Settings', 'zeventra' ); ?>
                                <span class="eventbuilder-version"><?php echo esc_html( ZEVENTRA_VERSION ); ?></span>
                            </h6>
                        </div>
                        <div class="zozo-eventbuilder-header-right">
                            <div class="nav-theme-options">
                                <?php $this->helper->render_admin_nav_links( $current_page ); ?>
                            </div>
                        </div>
                    </div>
                    <div class="zozo-eventbuilder-inner-wrap mb-4">
                        <div class="zozo-eventbuilder-content-wrap">
                            <div class="eventbuilder-tab">
                                <div class="eventbuilder-tab-list">
                                    <ul class="tablinks-list">
                                        <?php echo Framework::put_section(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kses'd in put_section(). ?>
                                    </ul>
                                </div>
                                <div class="eventbuilder-tab-content">
                                    <?php echo Framework::put_fields(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kses'd + trusted panels in put_fields(). ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <input class="eventbuilder-submit button button-primary" type="submit" value="<?php echo esc_attr__( 'Save Settings', 'zeventra' ); ?>" />
                </div>
            </form>
        </div>
        <?php
    }

    public function render_available_shortcodes_page() {
        if ( ! $this->user_can_manage_event_shortcodes() ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'zeventra' ) );
        }

        $screen = get_current_screen();
        $current_page = $screen->base;

        ?>
        <div class="wrap zozo-admin-wrap">
            <div class="zozo-eventbuilder-settings-wrap">
                <div class="zozo-eventbuilder-header-bar">
                    <div class="zozo-eventbuilder-header-left">
                        <div class="eventbuilder-admin-logo-inline">
                            <img src="<?php echo esc_url( ZEVENTRA_PLUGIN_URL . 'admin/assets/images/icon.png' ); ?>" alt="<?php echo esc_attr__( 'Zeventra', 'zeventra' ); ?>">
				        </div>
                        <h6 class="title">
                            <?php esc_html_e( 'Available Shortcodes', 'zeventra' ); ?>
                            <span class="eventbuilder-version"><?php echo esc_html( ZEVENTRA_VERSION ); ?></span>
                        </h6>
                    </div>
                    <div class="zozo-eventbuilder-header-right">
                        <div class="nav-theme-options">
                            <?php $this->helper->render_admin_nav_links( $current_page ); ?>
                        </div>
                    </div>
                </div>
                <div class="zozo-eventbuilder-inner-wrap mb-4">
                    <div class="zozo-eventbuilder-content-wrap">
                        <div class="available-shortcodes-content">
                            <div class="available-shortcodes-content-inner">
                                <h6><?php esc_html_e( 'Available Shortcodes', 'zeventra' ); ?></h6>
                                <p><?php esc_html_e( 'Here are the available shortcodes for the Zeventra plugin.', 'zeventra' ); ?></p>
                                <div class="available-shortcodes-list">
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[event_builder_full_calendar]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Interactive FullCalendar (month/week/day). Optional attributes: view (default dayGridMonth), category, tag, label, organizer, location.', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[event_builder_full_calendar2 view="timetable"]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Timetable layout of events (event_builder_full_calendar2 view).', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[event_builder_full_calendar2 view="cover"]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Cover-style event showcase (event_builder_full_calendar2 view).', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[event_builder_full_calendar2 view="countdown"]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Countdown timer to an upcoming event (event_builder_full_calendar2 view).', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[event_builder_full_calendar2 view="yearly"]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Yearly overview of events (event_builder_full_calendar2 view).', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[event_builder_full_calendar2 view="timeline"]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Timeline layout of events (event_builder_full_calendar2 view).', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[zeventra_grid_view]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Grid card layout of events (event_builder_full_calendar2 view).', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[zeventra_list_view]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'List layout of events (event_builder_full_calendar2 view).', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[zozo_event_booking_form]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Event booking form. Place on a page; the form loads the event from the event_id query parameter.', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[zozo_event_rsvp_form]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Event RSVP form (Yes / Maybe / No). On a single event page the event is detected automatically; optional attribute: event_id. Does not create bookings or tickets.', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[zozo_event_payment]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Booking payment page. Used after booking submission when payment is required.', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[zozo_payment_success]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Payment success / booking confirmation page shown after a completed payment.', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[zozo_login_form]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Frontend login form for attendees.', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[zozo_register_form]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Frontend registration form. Creates a Subscriber account.', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shortcode-item">
                                        <div class="shortcode-item-inner">
                                            <div class="shortcode-item-inner-content">
                                                <code>[zozo_user_button]</code>
                                                <button onclick="zozoCopy(this)">Copy</button>
                                            </div>
                                            <div class="shortcode-item-inner-description">
                                                <p><?php esc_html_e( 'Login link when logged out, or account button when logged in. Optional attribute: url (login destination).', 'zeventra' ); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

}

PluginOptions::get_instance();