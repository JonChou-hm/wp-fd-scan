<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin page: Themes
 */
class MimaMenu_Page_Themes {

    public function render() {
        if ( ! mimamenu_user_can_manage_plugin() ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'mima-menu-builder' ) );
        }

        // Legacy implementation lives here.
        require MIMAMENU_PATH . 'includes/theme-page.php';
    }
}
