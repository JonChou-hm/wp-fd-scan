<?php
defined( 'ABSPATH' ) || exit;

class Clavyz_Easy_Mobile_Menu_Placement_Widget extends \Elementor\Widget_Base {
    public function get_name(): string { return 'clavyz-easy-mobile-menu'; }
    public function get_title(): string { return __( 'Clavyz Easy Mobile Menu', 'clavyz-easy-mobile-menu-lite' ); }
    public function get_icon(): string { return 'eicon-nav-menu'; }
    public function get_categories(): array { return array( 'clavyz' ); }
    protected function is_dynamic_content(): bool { return true; }

    protected function render(): void {
        if ( wp_installing() ) {
            return;
        }
        $elementor = \Elementor\Plugin::$instance;
        $preview = ( isset( $elementor->editor ) && $elementor->editor->is_edit_mode() )
            || ( isset( $elementor->preview ) && $elementor->preview->is_preview_mode() );
        echo clavyz_easy_mobile_menu_placement( $preview, $this->get_id() ); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The renderer escapes individual text and attribute values. */
    }
}

// Existing Elementor documents store the original widget type in their JSON.
class Clavyz_Easy_Mobile_Menu_Legacy_Widget extends Clavyz_Easy_Mobile_Menu_Placement_Widget {
    public function get_name(): string { return 'vizy-mobile-menu'; }
    public function show_in_panel(): bool { return false; }
}
