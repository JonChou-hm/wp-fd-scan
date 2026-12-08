<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin page: Reception Display
 */
class MimaMenu_Page_Screensaver {

    public function render() {
        if ( ! mimamenu_user_can_manage_plugin() ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'mima-menu-builder' ) );
        }

        require MIMAMENU_PATH . 'includes/screensaver-page.php';
    }
}
