<?php

/**
 * @link       http://southcorner.io/
 * @since      1.0.0
 *
 * @package    Guestofy
 * @subpackage Guestofy/admin
 */

defined( 'ABSPATH' ) || exit;

/**
 * @package    Guestofy
 * @subpackage Guestofy/admin
 * @author     Southcorner Web Development <mike@southcorner.io>
 */
class Guestofy_Admin_Assets
{

    public static function init()
    {
        $self = new self();

        add_action( 'admin_enqueue_scripts', array( $self, 'admin_styles' ) );
        add_action( 'admin_enqueue_scripts', array( $self, 'admin_scripts' ) );
        add_action( 'admin_enqueue_scripts', array( $self, 'localize_admin_scripts' ) );
    }

    /**
     * Register and enqueue scripts.
     *
     * @since 1.2.0
     *
     * @return void
     */
    public function admin_scripts()
    {

        $screen_id = get_current_screen()->id;

        // Register scripts
        wp_register_script( 'reservations_settings', GUESTOFY_ASSETS_DIR . 'js/admin/settings.min.js', array(), GUESTOFY_VERSION, true );
        wp_register_script( 'reservations_room_editor', plugin_dir_url( dirname( __FILE__ ) ) . 'assets/js/admin/room-editor.min.js', array( 'jquery' ), GUESTOFY_VERSION, true );

        switch ( $screen_id ) {
            case 'room':
                wp_enqueue_script( 'reservations_room_editor' );
                break;
            case 'guestofy_page_rv-settings':
                wp_enqueue_script( 'reservations_settings' );
                break;
        }

    }

    /**
     * Localize the scripts.
     *
     * @since 1.3.0
     *
     * @return void
     */
    public function localize_admin_scripts()
    {
        $l10n = array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'restUrl' => rest_url(),
            'nonce' => wp_create_nonce( 'wp_rest' ),
            'addOnsUrl' => admin_url( 'admin.php?page=rv-dashboard-addons' ),

            'save' => __('Save', 'guestofy-restaurant-reservations'),
            'type' => __('Type', 'guestofy-restaurant-reservations'),
            'shape' => __('Shape', 'guestofy-restaurant-reservations'),
            'create' => __('Create', 'guestofy-restaurant-reservations'),
            'preview' => __('Preview', 'guestofy-restaurant-reservations'),
            'capacity' => __('Capacity', 'guestofy-restaurant-reservations'),
            'addTable' => __('Add Table', 'guestofy-restaurant-reservations'),
            'roomName' => __('Room Name', 'guestofy-restaurant-reservations'),
            'onlyTable' => __('Only Table', 'guestofy-restaurant-reservations'),
            'tableNumber' => __('Table number', 'guestofy-restaurant-reservations'),
            'tablePlusSeats' => __('Table + Seats', 'guestofy-restaurant-reservations'),
            'setBackground' => __('Set Background', 'guestofy-restaurant-reservations'),
            'deleteSelection' => __('Delete Selection', 'guestofy-restaurant-reservations'),
            'tableDescription' => __('Table Description', 'guestofy-restaurant-reservations'),
            'unsavedChanges' => __('You have unsaved changes.', 'guestofy-restaurant-reservations'),
            'tableNumberUsed' => __('Table number is already used.', 'guestofy-restaurant-reservations'),
            'dayNames' => array(
                1 => __('Monday', 'guestofy-restaurant-reservations'),
                2 => __('Tuesday', 'guestofy-restaurant-reservations'),
                3 => __('Wednesday', 'guestofy-restaurant-reservations'),
                4 => __('Thursday', 'guestofy-restaurant-reservations'),
                5 => __('Friday', 'guestofy-restaurant-reservations'),
                6 => __('Saturday', 'guestofy-restaurant-reservations'),
                7 => __('Sunday', 'guestofy-restaurant-reservations'),
            ),
            'days' => __( 'Days', 'guestofy-restaurant-reservations' ),
            'emails' => __( 'Emails', 'guestofy-restaurant-reservations' ),
            'license' => __( 'License', 'guestofy-restaurant-reservations' ),
            'exports' => __( 'Exports', 'guestofy-restaurant-reservations' ),
            'timeSlotExceptions' => __( 'Time slot exceptions', 'guestofy-restaurant-reservations' ),
            'add' => __( 'Add', 'guestofy-restaurant-reservations' ),
            'from' => __( 'From', 'guestofy-restaurant-reservations' ),
            'to' => __( 'To', 'guestofy-restaurant-reservations' ),
            'time' => __( 'Time', 'guestofy-restaurant-reservations' ),
            'times' => __( 'Times', 'guestofy-restaurant-reservations' ),
            'description' => __( 'description', 'guestofy-restaurant-reservations' ),
            'actions' => __( 'Actions', 'guestofy-restaurant-reservations' ),
            'startDate' => __( 'Start Date', 'guestofy-restaurant-reservations' ),
            'endDate' => __( 'End Date', 'guestofy-restaurant-reservations' ),
            'date' => __( 'Date', 'guestofy-restaurant-reservations' ),
            'dates' => __( 'Dates', 'guestofy-restaurant-reservations' ),
            'or' => __( 'or', 'guestofy-restaurant-reservations' ),
            'all' => __( 'All', 'guestofy-restaurant-reservations' ),
            'name' => __( 'Name', 'guestofy-restaurant-reservations' ),
            'pax' => __( 'Pax', 'guestofy-restaurant-reservations' ),
            'email' => __( 'Email', 'guestofy-restaurant-reservations' ),
            'timeSlots' => __( 'Time Slots', 'guestofy-restaurant-reservations' ),
            'room' => __( 'Room', 'guestofy-restaurant-reservations' ),
            'foodAndDrinks' => __( 'Food/Drinks', 'guestofy-restaurant-reservations' ),
            'tableAndSeats' => __( 'Table/Seats', 'guestofy-restaurant-reservations' ),
            'subject' => __( 'Subject', 'guestofy-restaurant-reservations' ),
            'message' => __( 'Message', 'guestofy-restaurant-reservations' ),
            'time' => __( 'Time', 'guestofy-restaurant-reservations' ),
            'maxReservationTime' => __( 'Max. reservation time', 'guestofy-restaurant-reservations' ),
            'maxReservationTimeDescription' => __( 'At this time, reservations are not allowed to be placed anymore for the same day.', 'guestofy-restaurant-reservations' ),
            'interval' => __( 'Interval', 'guestofy-restaurant-reservations' ),
            'exportRule' => __( 'Export rule', 'guestofy-restaurant-reservations' ),
            'status' => __( 'Status', 'guestofy-restaurant-reservations' ),
            'daily' => __( 'Daily', 'guestofy-restaurant-reservations' ),
            'sendTo' => __( 'Send to', 'guestofy-restaurant-reservations' ),
            'customerName' => __( 'Customer Name', 'guestofy-restaurant-reservations' ),
            'timeBuffer' => __( 'Time buffer', 'guestofy-restaurant-reservations' ),
            'timeBufferDescription' => __( 'The maximum time in minutes a customer can reserve before the time slot is disabled for selection', 'guestofy-restaurant-reservations' ),
            'newReservation' => __( 'New Reservation', 'guestofy-restaurant-reservations' ),
            'phone' => __( 'Phone', 'guestofy-restaurant-reservations' ),
            'confirmationEmail' => __( 'Confirmation Email', 'guestofy-restaurant-reservations' ),
            'reviewEmail' => __( 'Review Email', 'guestofy-restaurant-reservations' ),
            'confirmedReservations' => __( 'Confirmed Reservations', 'guestofy-restaurant-reservations' ),
            'trashedReservations' => __( 'Trashed Reservations', 'guestofy-restaurant-reservations' ),
            'breaks' => __( 'Breaks', 'guestofy-restaurant-reservations' ),
            'rooms' => __( 'Rooms', 'guestofy-restaurant-reservations' ),
            'disabledTables' => __( 'Disabled Tables', 'guestofy-restaurant-reservations' ),
            'confirmedReservationUrl' => __( 'Confirmed Reservation URL', 'guestofy-restaurant-reservations' ),
            'confirmedReservationUrlDescription' => __( 'The URL of the page the customer will see when confirming a reservation', 'guestofy-restaurant-reservations' ),
            'unconfirmedEmail' => __( 'Unconfirmed Email', 'guestofy-restaurant-reservations' ),
            'availablePlaceholdersConfirmationEmail' => __( 'Available Placeholders: {name}, {date}, {room} and {seats}', 'guestofy-restaurant-reservations' ),
            'availablePlaceholdersUnconfirmedEmail' => __( 'Available Placeholders: {name}, {date}, {room}, {seats} and {confirm_url}', 'guestofy-restaurant-reservations' ),
            'noTimeslotsFound' => __( 'No timeslots found', 'guestofy-restaurant-reservations' ),
            'noRoomsFound' => __( 'No rooms found', 'guestofy-restaurant-reservations' ),
            'unconfirmedReservations' => __( 'Unconfirmed Reservations', 'guestofy-restaurant-reservations' ),
            'getGuestofyBasic' => __( 'Get Guestofy Basic', 'guestofy-restaurant-reservations' ),
        );

        wp_localize_script( 'reservations_room_editor', 'Reservations', $l10n );
        wp_localize_script( 'reservations_settings', 'Reservations', $l10n );
    }

    /**
     * Register and enqueue styles.
     *
     * @since 1.2.0
     *
     * @return void
     */
    public function admin_styles()
    {

        $screen_id = get_current_screen()->id;

        // Register styles
        wp_register_style( 'reservations_admin_styles', plugin_dir_url( dirname( __FILE__ ) ) . 'assets/css/admin.min.css', array(), GUESTOFY_VERSION );

        switch ( $screen_id ) {
            case 'room':
                wp_enqueue_style( 'reservations_admin_styles' );
                break;
            case 'guestofy_page_rv-settings':
                wp_enqueue_style( 'reservations_admin_styles' );
                break;
            case 'toplevel_page_rv-dashboard':
                wp_enqueue_style( 'reservations_admin_styles' );
                break;
        }

    }

}

// Start
Guestofy_Admin_Assets::init();
