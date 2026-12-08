<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

// Hook to add the admin menu.
add_action( 'admin_menu', 'digages_dp_direct_payment_admin_menu' );

/**
 * Create the "Direct Payment" menu and submenus.
 */
function digages_dp_direct_payment_admin_menu() {
    // Add the top-level menu.
    add_menu_page(
        'Direct Payments', // Page title
        'Direct Payments', // Menu title
        'manage_options',                        // Capability
        'direct-payment',                        // Menu slug
        'digages_dp_direct_payment_main_page', 
        plugin_dir_url(__FILE__) . '../assets/img/menulogo.svg', 
        2
    );

    // Remove the automatic first submenu added by WordPress.
    remove_submenu_page( 'direct-payment', 'direct-payment' );

    // Add the "Dashboard" submenu (previously the first submenu).
    add_submenu_page(
        'direct-payment',                        // Parent slug
        'Dashboard',    // Page title
        'Dashboard',    // Menu title
        'manage_options',                        // Capability
        'direct-payment',                        // Menu slug (same as the parent menu for consistency)
        'digages_dp_direct_payment_main_page'              // Callback function
    );
 
        // Submenu for managing forms
        add_submenu_page(
            'direct-payment',                        // Parent slug
            'Forms',      // Page title
            'Forms',      // Menu title
            'manage_options',             // Capability
            'digages-manage-forms',       // Menu Slug
            'digages_render_manage_forms' // Callback
        );
    
        
        // // Submenu for adding forms
        // add_submenu_page(
        //     'direct-payment',                        // Parent slug
        //     'Add New',      // Page title
        //     'Add New',      // Menu title
        //     'manage_options',             // Capability
        //     'digages-custom-forms',        // Menu Slug
        //     'digages_render_form_creator', // Callback
        // );
    

    // Add the "Settings" submenu.
    add_submenu_page(
        'direct-payment',                        // Parent slug
        'Settings',      // Page title
        'Settings',      // Menu title
        'manage_options',                        // Capability
        'direct-payment-settings',               // Menu slug
        'digages_dp_direct_payment_settings_page'           // Callback function
    );

    
    // Add the "About" submenu.
    add_submenu_page(
        'direct-payment',                        // Parent slug
        'Help Center',      // Page title
        'Help Center',      // Menu title
        'manage_options',                        // Capability
        'direct-payment-about',               // Menu slug
        'digages_dp_direct_payment_about_page'           // Callback function
    );

    
    // Add the "View" submenu.
    add_submenu_page(
        'direct-payment',                        // Parent slug
        'View',      // Page title
        'View',      // Menu title
        'manage_options',                        // Capability
        'direct-payment-view-form',               // Menu slug
        'digages_render_view_form'           // Callback function
    );

    // Add the "View" submenu.
    add_submenu_page(
        'direct-payment',                        // Parent slug
        'View',      // Page title
        'Preview',      // Menu title
        'manage_options',                        // Capability
        'direct-payment-preview-email',               // Menu slug
        'digages_render_preview_email'           // Callback function
    );



}

?>