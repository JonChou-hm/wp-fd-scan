<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EVQRA_Upcoming_Events_Shortcode {
    public function __construct() {
        add_shortcode('evqra_upcoming_events', [$this, 'render_upcoming']);
    }

    public function render_upcoming($atts) {
        $atts = shortcode_atts(['count' => 5], $atts, 'evqra_upcoming_events');
        $occurrences = EVQRA_Occurrence_Engine::upcoming(max(1, absint($atts['count'])));
        ob_start();
        if ($occurrences) {
            echo '<ul class="evqra-upcoming-events">';
            foreach ($occurrences as $occurrence) {
                $id = absint($occurrence->event_id);
                echo '<li>';
                echo '<a href="' . esc_url(get_permalink($id)) . '"><strong>' . esc_html(get_the_title($id)) . '</strong></a><br>';
                echo esc_html(wp_date(get_option('date_format'), $occurrence->start_local->getTimestamp(), EVQRA_Core::timezone()));
                if (get_post_meta($id, '_evqra_event_time', true)) {
                    echo ' @ ' . esc_html(wp_date(get_option('time_format'), $occurrence->start_local->getTimestamp(), EVQRA_Core::timezone()));
                }
                echo '</li>';
            }
            echo '</ul>';
        } else {
            echo '<p>' . esc_html__('No upcoming events found.', 'eventqora') . '</p>';
        }
        return ob_get_clean();
    }
}
new EVQRA_Upcoming_Events_Shortcode();
