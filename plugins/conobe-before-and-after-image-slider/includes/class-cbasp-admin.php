<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class CBASP_Admin {
    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array($this, 'add_menu') );
        add_action( 'admin_enqueue_scripts', array($this, 'enqueue') );
    }

    public function add_menu() {
        add_menu_page(
            __( 'Before & After', 'conobe-before-and-after-image-slider' ),
            __( 'Before & After', 'conobe-before-and-after-image-slider' ),
            'edit_posts',
            'cbasp-generator',
            array($this, 'render_generator_page'),
            'dashicons-images-alt2',
            30
        );
        add_submenu_page(
            'cbasp-generator',
            __( 'Generator', 'conobe-before-and-after-image-slider' ),
            __( 'Generator', 'conobe-before-and-after-image-slider' ),
            'edit_posts',
            'cbasp-generator',
            array($this, 'render_generator_page')
        );
        add_submenu_page(
            'cbasp-generator',
            __( 'Upgrade to PRO', 'conobe-before-and-after-image-slider' ),
            __( 'Upgrade to PRO', 'conobe-before-and-after-image-slider' ),
            'edit_posts',
            'cbasp-upgrade',
            array($this, 'render_upgrade_page')
        );
    }

    public function enqueue( $hook ) {
        if ( false !== strpos( (string) $hook, 'cbasp-upgrade' ) ) {
            wp_enqueue_style( 'cbasp-upsell' );
        }
        if ( false === strpos( (string) $hook, 'cbasp-generator' ) ) {
            return;
        }
        wp_enqueue_media();
        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_script( 'wp-color-picker' );
        wp_enqueue_style( 'cbasp-admin' );
        wp_enqueue_style( 'cbasp-frontend' );
        wp_enqueue_script( 'cbasp-frontend' );
        wp_enqueue_script( 'cbasp-common' );
        wp_enqueue_script(
            'cbasp-admin-generator',
            CBASP_URL . 'assets/js/admin-generator.js',
            array('jquery', 'wp-color-picker', 'cbasp-common'),
            CBASP_VERSION,
            true
        );
    }

    public function render_generator_page() {
        include CBASP_PATH . 'includes/views/generator-page.php';
    }

    public function render_upgrade_page() {
        include CBASP_PATH . 'includes/views/upsell.php';
    }

}
