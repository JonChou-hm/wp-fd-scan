<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Frontend event display helpers. Event retrieval is centralized in EVQRA_Event_Query/AJAX.
 */
class EVQRA_Event_Display {
    public function __construct() {
        add_shortcode('evqra_single_event', [$this, 'evqra_render_single_event']);
    }

    public function evqra_render_single_event($atts) {
        $atts = shortcode_atts(['id' => get_the_ID()], $atts, 'evqra_single_event');
        $event_id = absint($atts['id']);
        if (!$event_id || get_post_type($event_id) !== 'evqra_event') {
            return '<p>' . esc_html__('Invalid event ID.', 'eventqora') . '</p>';
        }
        ob_start();
        include EVQRA_PLUGIN_DIR . 'shortcodes/single-event-template.php';
        return ob_get_clean();
    }
}
new EVQRA_Event_Display();
