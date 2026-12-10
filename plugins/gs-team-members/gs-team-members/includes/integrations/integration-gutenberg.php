<?php

namespace GSTEAM;

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Gutenberg shortcode-picker block (select a saved shortcode by ID).
 *
 * For the full inline builder, see Integration_Gutenberg_Builder.
 */
class Integration_Gutenberg {

	private static $_instance = null;
        
    public static function get_instance() {

        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }

        return self::$_instance;
        
    }

    public function __construct() {

        add_action( 'init', [ $this, 'load_block_script' ] );

        add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_block_editor_assets' ] );
        
    }

    public function enqueue_block_editor_assets() {
		
		plugin()->scripts->wp_enqueue_style_all( 'public', ['gs-team-divi-public'] );
		
        plugin()->scripts->wp_enqueue_script_all( 'public', ['gs-cpb-scroller'] );

        add_fs_script( 'gs-team-public' );

    }

    public function load_block_script() {

        wp_register_style( 'gs-team-block-editor', false, [], GSTEAM_VERSION );
        wp_add_inline_style( 'gs-team-block-editor', $this->get_block_css() );

        wp_register_script(
            'gs-team-block',
            GSTEAM_PLUGIN_URI . '/includes/integrations/assets/gutenberg/gutenberg-widget.min.js',
            [
                'wp-blocks',
                'wp-element',
                'wp-block-editor',
                'wp-components',
                'wp-i18n',
                'wp-data',
                'wp-server-side-render',
                'jquery',
            ],
            GSTEAM_VERSION,
            true
        );

        $gs_team_block = array(
            'select_shortcode' => __( 'GS Team Shortcode', 'gsteam' ),
            'edit_description_text' => __( 'Edit this shortcode', 'gsteam' ),
            'edit_link_text' => __( 'Edit', 'gsteam' ),
            'create_description_text' => __( 'Create new shortcode', 'gsteam' ),
            'create_link_text' => __( 'Create', 'gsteam' ),
            'edit_button_text' => __( 'Edit shortcode', 'gsteam' ),
            'create_button_text' => __( 'New shortcode', 'gsteam' ),
            'empty_text' => __( 'No shortcodes yet. Create one to show your team here.', 'gsteam' ),
            'edit_link' => admin_url( "edit.php?post_type=gs_team&page=gs-team-shortcode#/shortcode/" ),
            'create_link' => admin_url( 'edit.php?post_type=gs_team&page=gs-team-shortcode#/shortcode' ),
            'gs_team_shortcodes' => array_values( (array) $this->get_shortcode_list() ),
            'plugin_icon' => GSTEAM_PLUGIN_URI . '/assets/img/icon.svg',
		);
		wp_localize_script( 'gs-team-block', 'gs_team_block', $gs_team_block );

        register_block_type( GSTEAM_PLUGIN_DIR . 'includes/integrations/assets/gutenberg/blocks/shortcodes', array(
            'editor_style' => 'gs-team-block-editor',
            'attributes' => [
                'shortcode' => [
                    'type'    => 'string',
                    'default' => $this->get_default_item()
                ],
                'align' => [
                    'type'=> 'string',
                    'default'=> 'wide'
                ]
            ],
            'render_callback' => [$this, 'shortcodes_dynamic_render_callback']
        ));

    }

    public function shortcodes_dynamic_render_callback( $block_attributes ) {

        $shortcode_id = ( ! empty($block_attributes) && ! empty($block_attributes['shortcode']) ) ? absint( $block_attributes['shortcode'] ) : $this->get_default_item();

        return do_shortcode( sprintf( '[gsteam id="%u"]', esc_attr($shortcode_id) ) );

    }

    public function get_block_css() {

        ob_start(); ?>

        .gsteam-members--toolbar {
            box-sizing: border-box;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px 14px;
            margin: 0 0 16px;
            padding: 12px 14px;
            background: #f6f7fb;
            border: 1px solid #dfe2ee;
            border-radius: 10px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 13px;
            line-height: 1.4;
            color: #1d2327;
        }

        .gsteam-members--toolbar-brand {
            display: flex;
            align-items: center;
            gap: 8px;
            flex: none;
        }

        .gsteam-members--toolbar-brand svg {
            width: 24px;
            height: 24px;
            flex: none;
        }

        .gsteam-members--toolbar-brand label {
            margin: 0;
            font-size: 13px;
            font-weight: 600;
            color: #1d2327;
        }

        .gsteam-members--toolbar select.gsteam-members--toolbar-select {
            box-sizing: border-box;
            flex: 1 1 200px;
            min-width: 160px;
            max-width: 320px;
            height: 34px;
            margin: 0;
            padding: 0 32px 0 10px;
            background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2350575e' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E") no-repeat right 10px center;
            border: 1px solid #c9cdd9;
            border-radius: 6px;
            font-size: 13px;
            line-height: 32px;
            color: #1d2327;
            -webkit-appearance: none;
            appearance: none;
            cursor: pointer;
        }

        .gsteam-members--toolbar select.gsteam-members--toolbar-select:focus {
            border-color: #5e6be5;
            box-shadow: 0 0 0 1px #5e6be5;
            outline: none;
        }

        .gsteam-members--toolbar-empty {
            color: #50575e;
        }

        .gsteam-members--toolbar-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-left: auto;
        }

        .gsteam-members--toolbar a.gsteam-members--toolbar-btn {
            display: inline-flex;
            align-items: center;
            height: 32px;
            padding: 0 12px;
            background: #fff;
            border: 1px solid #c9cdd9;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 500;
            color: #1d2327;
            text-decoration: none;
            white-space: nowrap;
        }

        .gsteam-members--toolbar a.gsteam-members--toolbar-btn:hover,
        .gsteam-members--toolbar a.gsteam-members--toolbar-btn:focus {
            border-color: #5e6be5;
            color: #5e6be5;
        }

        .gsteam-members--toolbar a.gsteam-members--toolbar-btn.is-primary {
            background: #5e6be5;
            border-color: #5e6be5;
            color: #fff;
        }

        .gsteam-members--toolbar a.gsteam-members--toolbar-btn.is-primary:hover,
        .gsteam-members--toolbar a.gsteam-members--toolbar-btn.is-primary:focus {
            background: #4b57d1;
            border-color: #4b57d1;
            color: #fff;
        }

        .gs-team-block--des span {
            display: block;
            margin-top: 8px;
        }

        .gs-team-block--des a {
            margin-left: 4px;
        }

        <?php return ob_get_clean();
    
    }

    protected function get_shortcode_list() {

        return get_shortcodes();

    }

    protected function get_default_item() {

        $shortcodes = get_shortcodes();

        if ( !empty($shortcodes) ) {
            return $shortcodes[0]['id'];
        }

        return '';

    }

}
