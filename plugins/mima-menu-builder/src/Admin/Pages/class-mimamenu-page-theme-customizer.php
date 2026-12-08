<?php
if (!defined('ABSPATH')) exit;

class MimaMenu_Page_Theme_Customizer {
    public function render() {
        if (!mimamenu_user_can_manage_plugin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mima-menu-builder'));
        }

        require MIMAMENU_PATH . 'includes/theme-customizer-page.php';
    }
}
