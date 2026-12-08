<?php

if (!defined('ABSPATH')) {
    exit;
}


/** Calendar export endpoints. */
class EVQRA_Event_Export {
    public function __construct() {
        add_action('init', [$this, 'handle_ical_download']);
        add_shortcode('evqra_export_buttons', [$this, 'render_export_buttons']);
    }

    public function handle_ical_download() {
        if (empty(filter_input(INPUT_GET, 'evqra_ical', FILTER_SANITIZE_SPECIAL_CHARS)) || !filter_input(INPUT_GET, 'event_id', FILTER_SANITIZE_NUMBER_INT)) return;
        $event_id = absint(filter_input(INPUT_GET, 'event_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
        if (!$event_id || get_post_type($event_id) !== 'evqra_event' || get_post_status($event_id) !== 'publish') return;
        $start = EVQRA_Core::event_datetime($event_id, 'start');
        if (!$start) return;
        $occurrences = EVQRA_Occurrence_Engine::get_for_event($event_id, $start, (clone $start)->modify('+2 years'));
        $output_safe = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\nPRODID:-//EventQora//EventQora 2.0.4//EN\r\n";
        foreach ($occurrences as $occurrence) {
            $output_safe .= "BEGIN:VEVENT\r\n";
            $output_safe .= 'UID:' . EVQRA_Core::ical_escape('event-' . $event_id . '-' . md5($occurrence->occurrence_key) . '@' . wp_parse_url(home_url('/'), PHP_URL_HOST)) . "\r\n";
            $output_safe .= 'DTSTAMP:' . gmdate('Ymd\THis\Z') . "\r\n";
            $output_safe .= 'DTSTART:' . EVQRA_Core::ical_datetime($occurrence->start_local) . "\r\n";
            $output_safe .= 'DTEND:' . EVQRA_Core::ical_datetime($occurrence->end_local) . "\r\n";
            $output_safe .= 'SUMMARY:' . EVQRA_Core::ical_escape(get_the_title($event_id)) . "\r\n";
            $output_safe .= 'DESCRIPTION:' . EVQRA_Core::ical_escape(get_post_field('post_content', $event_id)) . "\r\n";
            $output_safe .= 'URL:' . EVQRA_Core::ical_escape(esc_url_raw(get_permalink($event_id))) . "\r\nEND:VEVENT\r\n";
        }
        $output_safe .= "END:VCALENDAR\r\n";
        nocache_headers();
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename=event-' . $event_id . '.ics');
        header('Content-Length: ' . strlen($output_safe));
        echo wp_kses($output_safe, []);
        exit;
    }

    public function render_export_buttons($atts) {
        $atts = shortcode_atts(['id' => get_the_ID()], $atts, 'evqra_export_buttons');
        $event_id = absint($atts['id']);
        $start = EVQRA_Core::event_datetime($event_id, 'start');
        if (!$event_id || !$start) return '';
        $end = EVQRA_Core::event_datetime($event_id, 'end') ?: (clone $start)->modify('+' . EVQRA_Core::event_duration_seconds($event_id) . ' seconds');
        $google_url = add_query_arg([
            'action' => 'TEMPLATE', 'text' => get_the_title($event_id),
            'dates' => EVQRA_Core::ical_datetime($start) . '/' . EVQRA_Core::ical_datetime($end),
            'details' => get_permalink($event_id),
        ], 'https://calendar.google.com/calendar/render');
        ob_start(); ?>
        <div class="evqra-export-buttons">
            <a href="<?php echo esc_url(add_query_arg(['evqra_ical' => 1, 'event_id' => $event_id], home_url('/'))); ?>" class="button"><?php esc_html_e('Export to iCal', 'eventqora'); ?></a>
            <a href="<?php echo esc_url($google_url); ?>" target="_blank" rel="noopener noreferrer" class="button"><?php esc_html_e('Add to Google Calendar', 'eventqora'); ?></a>
        </div>
        <?php return ob_get_clean();
    }
}
new EVQRA_Event_Export();
