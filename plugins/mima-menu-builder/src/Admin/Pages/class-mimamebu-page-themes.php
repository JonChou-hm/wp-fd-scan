<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin page: Themes
 */
class Mimamebu_Page_Themes {

    public function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'mima-menu-builder' ) );
        }

        // Legacy implementation lives here.
        require MIMAMEBU_PATH . 'includes/theme-page.php';
    }
}
