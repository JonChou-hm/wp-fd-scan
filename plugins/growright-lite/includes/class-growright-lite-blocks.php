<?php
defined( 'ABSPATH' ) || exit;

final class GroWright_Lite_Blocks {
    private GroWright_Lite_Portal $portal;

    public function __construct() {
        $this->portal = new GroWright_Lite_Portal( false );
        add_action( 'init', array( $this, 'register' ) );
    }

    public function register(): void {
        wp_register_script( 'growright-lite-blocks', GROWRIGHT_LITE_URL . 'assets/blocks.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ), GROWRIGHT_LITE_VERSION, true );
        register_block_type( 'growright-lite/customer-portal', array(
            'api_version' => 3, 'editor_script' => 'growright-lite-blocks',
            'render_callback' => array( $this, 'render_portal' ),
            'attributes' => array( 'heading' => array( 'type' => 'string', 'default' => 'Create Order' ) ),
            'supports' => array( 'align' => array( 'wide', 'full' ), 'html' => false ),
        ) );
        register_block_type( 'growright-lite/availability', array(
            'api_version' => 3, 'editor_script' => 'growright-lite-blocks',
            'render_callback' => array( $this, 'render_availability' ),
            'attributes' => array( 'heading' => array( 'type' => 'string', 'default' => 'Current Availability' ) ),
            'supports' => array( 'align' => array( 'wide', 'full' ), 'html' => false ),
        ) );
        register_block_type( 'growright-lite/customer-dashboard', array(
            'api_version' => 3, 'editor_script' => 'growright-lite-blocks',
            'render_callback' => array( $this, 'render_dashboard' ),
            'attributes' => array( 'heading' => array( 'type' => 'string', 'default' => 'Customer Dashboard' ) ),
            'supports' => array( 'align' => array( 'wide', 'full' ), 'html' => false ),
        ) );
    }

    public function render_portal( array $attributes ): string { return $this->portal->portal_markup( sanitize_text_field( $attributes['heading'] ?? 'Create Order' ) ); }
    public function render_availability( array $attributes ): string { return $this->portal->availability_markup( sanitize_text_field( $attributes['heading'] ?? 'Current Availability' ) ); }
    public function render_dashboard( array $attributes ): string { return $this->portal->dashboard_markup( sanitize_text_field( $attributes['heading'] ?? 'Customer Dashboard' ) ); }
}
