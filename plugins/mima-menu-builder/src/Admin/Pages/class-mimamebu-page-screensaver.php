<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin page: Screen Saver
 */
class Mimamebu_Page_Screensaver {

    public function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'mima-menu-builder' ) );
        }

        require MIMAMEBU_PATH . 'includes/screensaver-page.php';
    }
}
