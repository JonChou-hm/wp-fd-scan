<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Frontend event view and EventQora template controller.
 */
class EVQRA_Event_View_Controller {

    public function __construct() {
        add_shortcode( 'evqra_events', [ $this, 'render_event_view' ] );
        add_filter( 'template_include', [ $this, 'use_evqra_profile_templates' ], 30 );
    }

    public function render_event_view( $atts ) {
        $atts = shortcode_atts(
            [
                'view' => 'list',
            ],
            $atts
        );

        $view = sanitize_key( $atts['view'] );
        ob_start();

        $template = EVQRA_PLUGIN_DIR . "templates/views/{$view}.php";
        if ( file_exists( $template ) ) {
            include $template;
        } else {
            echo '<p>' . esc_html__( 'Event view not found.', 'eventqora' ) . '</p>';
        }

        return ob_get_clean();
    }

    /**
     * Ensure EventQora profile and category detail views are not replaced by theme
     * single/taxonomy templates. Event singles are handled by the existing
     * event template loader in the plugin bootstrap.
     *
     * @param string $template Current WordPress template.
     * @return string
     */
    public function use_evqra_profile_templates( $template ) {
        $templates = [
            'evqra_venue'     => EVQRA_PLUGIN_DIR . 'templates/single-evqra_venue.php',
            'evqra_organizer' => EVQRA_PLUGIN_DIR . 'templates/single-evqra_organizer.php',
        ];

        foreach ( $templates as $post_type => $custom_template ) {
            if ( is_singular( $post_type ) && file_exists( $custom_template ) ) {
                return $custom_template;
            }
        }

        if ( is_tax( 'evqra_event_category' ) ) {
            $custom_template = EVQRA_PLUGIN_DIR . 'templates/taxonomy-evqra_event_category.php';
            if ( file_exists( $custom_template ) ) {
                return $custom_template;
            }
        }

        return $template;
    }
}

new EVQRA_Event_View_Controller();
