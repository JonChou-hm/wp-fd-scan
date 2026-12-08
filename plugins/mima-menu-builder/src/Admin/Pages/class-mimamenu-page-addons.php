<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin page: Add-ons
 *
 * This is a thin OOP wrapper around the legacy procedural view.
 * It keeps the plugin structure consistent while we migrate incrementally.
 */
class MimaMenu_Page_Addons {

    public function render() {
        if ( ! mimamenu_user_can_manage_plugin() ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'mima-menu-builder' ) );
        }

        require MIMAMENU_PATH . 'includes/addons-page.php';
    }
}
