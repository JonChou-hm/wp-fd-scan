<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles user booking profile display.
 */

class EVQRA_User_Profile {
    public function __construct() {
        add_filter('template_include', [$this, 'load_user_profile_template']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function enqueue_assets() {
        // My Bookings assets are enqueued by the centralized frontend loader at a late priority.
        // Keeping this hook empty avoids duplicate handles and lets the dashboard UI reliably win over theme styles.
        return;
    }

    public function load_user_profile_template($template) {
        if (is_page('my-bookings') && is_user_logged_in()) {
            return EVQRA_PLUGIN_DIR . 'templates/user-profile/my-bookings.php';
        }
        return $template;
    }
}
new EVQRA_User_Profile();