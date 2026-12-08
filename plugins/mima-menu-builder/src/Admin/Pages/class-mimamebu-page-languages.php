<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin page: Languages
 *
 * Thin OOP wrapper for the legacy page implementation.
 */
class Mimamebu_Page_Languages {

    public function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'mima-menu-builder' ) );
        }

        require MIMAMEBU_PATH . 'includes/languages-page.php';
    }
}
