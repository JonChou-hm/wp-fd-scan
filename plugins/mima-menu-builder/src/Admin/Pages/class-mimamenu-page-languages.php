<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin page: Languages
 *
 * Thin OOP wrapper for the legacy page implementation.
 */
class MimaMenu_Page_Languages {

    public function render() {
        if ( ! mimamenu_user_can_manage_plugin() ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'mima-menu-builder' ) );
        }

        require MIMAMENU_PATH . 'includes/languages-page.php';
    }
}
