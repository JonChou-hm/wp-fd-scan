<?php
/**
 * Admin Menu Registration
 *
 * @package    24TT_Unrestricted_Forms
 * @subpackage 24TT_Unrestricted_Forms/admin
 * @since      1.1.0
 */

// SECURITY FIRST: Prevent Direct Access
if ( ! defined( 'ABSPATH' ) ) {
    exit( 'Direct script access denied.' );
}

/**
 * TT24_Admin_Menu Class
 * Responsible for hooking into WordPress and creating the dashboard navigation.
 * Adheres strictly to WordPress native UI standards to ensure seamless integration.
 */
class TT24_Admin_Menu {

    /**
     * Initialize the admin menu hooks.
     * @since 1.0.0
     * @return void
     */
    public function init() {
        // Hook into the 'admin_menu' action to register our custom pages
        add_action( 'admin_menu', array( $this, 'register_menus' ) );
    }

    /**
     * Register the main menu and submenus.
     * Uses our custom capabilities to enforce strict security and data privacy.
     * @since 1.1.0
     * @return void
     */
    public function register_menus() {
        // 1. The Main Menu Item (Parent)
        // Now defaults to the new Dashboard/Welcome screen!
        add_menu_page(
            __( '24TT Unrestricted Forms', '24tt-unrestricted-forms' ), // Page title
            __( '24TT Forms', '24tt-unrestricted-forms' ),              // Menu title 
            'manage_tt24_forms',                                        // SECURITY
            'tt24-forms',                                               // Menu slug
            array( $this, 'render_dashboard_page' ),                    // NEW: Points to dashboard
            'dashicons-feedback',                                       // Native icon
            85                                                          // Position
        );

        // 2. Submenu: Dashboard (Duplicates parent slug to act as default screen)
        add_submenu_page(
            'tt24-forms',
            __( 'Dashboard', '24tt-unrestricted-forms' ),
            __( 'Dashboard', '24tt-unrestricted-forms' ),
            'manage_tt24_forms',
            'tt24-forms',
            array( $this, 'render_dashboard_page' )
        );

        // 3. Submenu: All Forms (Given a new slug so it's a distinct page)
        add_submenu_page(
            'tt24-forms',
            __( 'All Forms', '24tt-unrestricted-forms' ),
            __( 'All Forms', '24tt-unrestricted-forms' ),
            'manage_tt24_forms',
            'tt24-forms-all',                                           // NEW SLUG
            array( $this, 'render_forms_page' )
        );

        // 4. Submenu: Add New Form (The Builder)
        add_submenu_page(
            'tt24-forms',
            __( 'Add New Form', '24tt-unrestricted-forms' ),
            __( 'Add New', '24tt-unrestricted-forms' ),
            'manage_tt24_forms',
            'tt24-forms-builder',
            array( $this, 'render_builder_page' )
        );

        // 5. Submenu: Entries (Data Ownership Dashboard)
        add_submenu_page(
            'tt24-forms',
            __( 'Form Entries', '24tt-unrestricted-forms' ),
            __( 'Entries', '24tt-unrestricted-forms' ),
            'view_tt24_entries',
            'tt24-forms-entries',
            array( $this, 'render_entries_page' )
        );
    }

    /**
     * Callback to render the new Dashboard/Welcome page.
     * @since 1.1.0
     * @return void
     */
    public function render_dashboard_page() {
        if ( ! current_user_can( 'manage_tt24_forms' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', '24tt-unrestricted-forms' ) );
        }

        $view_file = TT24_FORMS_ADMIN_PATH . 'views/view-dashboard.php';
        if ( file_exists( $view_file ) ) {
            require_once $view_file;
        } else {
            echo '<div class="wrap"><p>' . esc_html__( 'Error: Dashboard view file not found.', '24tt-unrestricted-forms' ) . '</p></div>';
        }
    }

    /**
     * Callback to render the "All Forms" page.
     * @since 1.0.0
     * @return void
     */
    public function render_forms_page() {
        if ( ! current_user_can( 'manage_tt24_forms' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', '24tt-unrestricted-forms' ) );
        }

        $view_file = TT24_FORMS_ADMIN_PATH . 'views/view-forms.php';
        if ( file_exists( $view_file ) ) {
            require_once $view_file;
        } else {
            echo '<div class="wrap"><p>' . esc_html__( 'Error: Forms view file not found.', '24tt-unrestricted-forms' ) . '</p></div>';
        }
    }

    /**
     * Callback to render the Drag-and-Drop Builder page.
     * @since 1.0.0
     * @return void
     */
    public function render_builder_page() {
        if ( ! current_user_can( 'manage_tt24_forms' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', '24tt-unrestricted-forms' ) );
        }

        $view_file = TT24_FORMS_ADMIN_PATH . 'views/view-builder.php';
        if ( file_exists( $view_file ) ) {
            require_once $view_file;
        } else {
            echo '<div class="wrap"><p>' . esc_html__( 'Error: Builder view file not found.', '24tt-unrestricted-forms' ) . '</p></div>';
        }
    }

    /**
     * Callback to render the Entries view page.
     * @since 1.0.0
     * @return void
     */
    public function render_entries_page() {
        if ( ! current_user_can( 'view_tt24_entries' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', '24tt-unrestricted-forms' ) );
        }

        $view_file = TT24_FORMS_ADMIN_PATH . 'views/view-entries.php';
        if ( file_exists( $view_file ) ) {
            require_once $view_file;
        } else {
            echo '<div class="wrap"><p>' . esc_html__( 'Error: Entries view file not found.', '24tt-unrestricted-forms' ) . '</p></div>';
        }
    }
}

// Instantiate and initialize the class securely
$tt24_admin_menu = new TT24_Admin_Menu();
$tt24_admin_menu->init();