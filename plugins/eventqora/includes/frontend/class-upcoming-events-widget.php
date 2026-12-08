<?php

if (!defined('ABSPATH')) {
    exit;
}


class EVQRA_Upcoming_Events_Widget extends WP_Widget {

    public function __construct() {
        parent::__construct(
            'evqra_upcoming_events_widget',
            'Upcoming Events (EventQora)',
            ['description' => 'Displays a list of upcoming events from EventQora.']
        );
        add_action('widgets_init', function () {
            register_widget('EVQRA_Upcoming_Events_Widget');
        });
    }

    public function widget($args, $instance) {
        echo wp_kses_post($args['before_widget']);
        if (!empty($instance['title'])) {
            echo wp_kses_post($args['before_title'] . apply_filters('widget_title', $instance['title']) . $args['after_title']);
        }

        $count = !empty($instance['count']) ? absint($instance['count']) : 5;

        $occurrences = EVQRA_Occurrence_Engine::upcoming($count);

        if ($occurrences) {
            echo '<ul class="evqra-widget-events">';
            foreach ($occurrences as $occurrence) {
                $id = absint($occurrence->event_id);
                echo '<li><a href="' . esc_url(get_permalink($id)) . '">' . esc_html(get_the_title($id)) . '</a><br>';
                echo '<small>' . esc_html(wp_date(get_option('date_format'), $occurrence->start_local->getTimestamp(), EVQRA_Core::timezone()));
                if (get_post_meta($id, '_evqra_event_time', true)) {
                    echo ' @ ' . esc_html(wp_date(get_option('time_format'), $occurrence->start_local->getTimestamp(), EVQRA_Core::timezone()));
                }
                echo '</small></li>';
            }
            echo '</ul>';
        } else {
            echo '<p>' . esc_html__('No upcoming events found.', 'eventqora') . '</p>';
        }

        echo wp_kses_post($args['after_widget']);
    }

    public function form($instance) {
        $title = $instance['title'] ?? __('Upcoming Events', 'eventqora');
        $count = $instance['count'] ?? 5;
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php esc_html_e('Title:', 'eventqora'); ?></label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>"
                   name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text"
                   value="<?php echo esc_attr($title); ?>" />
        </p>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('count')); ?>"><?php esc_html_e('Number of events to show:', 'eventqora'); ?></label>
            <input class="tiny-text" id="<?php echo esc_attr($this->get_field_id('count')); ?>"
                   name="<?php echo esc_attr($this->get_field_name('count')); ?>" type="number" step="1" min="1"
                   value="<?php echo esc_attr($count); ?>" size="3" />
        </p>
        <?php
    }

    public function update($new_instance, $old_instance) {
        return [
            'title' => sanitize_text_field($new_instance['title']),
            'count' => absint($new_instance['count']),
        ];
    }
}

new EVQRA_Upcoming_Events_Widget();
