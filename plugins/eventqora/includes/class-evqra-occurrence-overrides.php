<?php

/**
 * Admin and domain helpers for occurrence-level exceptions.
 *
 * Time, venue, capacity and cancellation overrides are kept in the
 * occurrence index. Organizer and note overrides are kept as event metadata
 * so the existing 2.0.x schema remains compatible and no destructive
 * migration is required for this module.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Occurrence_Overrides {
    private const META_KEY = '_evqra_occurrence_override_map';

    public function __construct() {
        add_action('save_post_evqra_event', [$this, 'save'], 20, 3);
        add_action('admin_notices', [$this, 'admin_notice']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function enqueue_assets($hook) {
        if ($hook !== 'post.php' && $hook !== 'post-new.php') return;
        global $post;
        if (!$post instanceof WP_Post || $post->post_type !== 'evqra_event') return;
        wp_enqueue_style('evqra-occurrence-overrides-admin', EVQRA_PLUGIN_URL . 'assets/css/admin-occurrence-overrides.css', [], EVQRA_PLUGIN_VERSION);
    }

    /**
     * Render the occurrence-management tab inside the existing Event Settings box.
     * Keeping this as a tab avoids a second metabox and keeps occurrence editing
     * in the same workflow as the schedule/ticketing controls.
     */
    public static function render($post) {
        if (!current_user_can('edit_post', $post->ID)) {
            echo '<p>' . esc_html__('You do not have permission to edit occurrence overrides.', 'eventqora') . '</p>';
            return;
        }

        wp_nonce_field('evqra_occurrence_overrides_save', 'evqra_occurrence_overrides_nonce');
        $event_timezone = EVQRA_Core::event_timezone($post->ID);
        $start = new DateTime('now', $event_timezone);
        $end = (clone $start)->modify('+12 months');
        $rows = EVQRA_Occurrence_Engine::get_for_event($post->ID, $start, $end);
        $rows = array_slice($rows, 0, 24);
        $override_map = self::get_override_map($post->ID);
        $venues = get_posts([
            'post_type' => 'evqra_venue',
            'post_status' => 'publish',
            'posts_per_page' => 100,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);
        $organizers = get_posts([
            'post_type' => 'evqra_organizer',
            'post_status' => 'publish',
            'posts_per_page' => 100,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);

        echo '<div class="evqra-occurrence-admin">';
        echo '<div class="evqra-occurrence-admin__intro"><span class="dashicons dashicons-update" aria-hidden="true"></span><div><strong>' . esc_html__('Manage each generated occurrence independently.', 'eventqora') . '</strong><p>' . esc_html__('Change or cancel one date without changing the recurring event or its other occurrences.', 'eventqora') . '</p></div></div>';

        if (!$rows) {
            echo '<div class="evqra-occurrence-admin__empty">';
            echo '<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>';
            echo '<h3>' . esc_html__('No occurrences to manage yet', 'eventqora') . '</h3>';
            echo '<p>' . esc_html__('Save this event after setting a recurrence rule. EventQora will then generate the upcoming occurrences here.', 'eventqora') . '</p>';
            echo '</div>';
            echo '</div>';
            return;
        }

        echo '<div class="evqra-occurrence-summary">';
        echo '<span><strong>' . esc_html(count($rows)) . '</strong> ' . esc_html__('upcoming occurrences shown', 'eventqora') . '</span>';
        echo '<span>' . esc_html__('Showing the first 24 generated occurrences', 'eventqora') . '</span>';
        echo '</div>';

        echo '<div class="evqra-occurrence-scroll"><div class="evqra-occurrence-grid" role="table" aria-label="' . esc_attr__('Occurrence overrides', 'eventqora') . '">';
        echo '<div class="evqra-occurrence-head" role="row">';
        foreach ([__('Scheduled occurrence','eventqora'),__('Status','eventqora'),__('Start','eventqora'),__('End','eventqora'),__('Venue','eventqora'),__('Organizer','eventqora'),__('Capacity','eventqora'),__('Note','eventqora'),__('Actions','eventqora')] as $heading) {
            echo '<div role="columnheader">' . esc_html($heading) . '</div>';
        }
        echo '</div>';

        foreach ($rows as $index => $row) {
            $key = sanitize_key($row->occurrence_key);
            $map = isset($override_map[$key]) && is_array($override_map[$key]) ? $override_map[$key] : [];
            $organizer_id = absint($map['organizer_id'] ?? $row->effective_organizer_id ?? get_post_meta($post->ID, '_evqra_event_organizer_id', true));
            $note = sanitize_text_field($map['note'] ?? '');
            $is_modified = $row->status === 'modified';
            $is_cancelled = $row->status === 'cancelled';
            $display_start = $row->start_local->setTimezone($event_timezone);
            $display_end = $row->end_local->setTimezone($event_timezone);
            $start_value = $is_modified ? $display_start->format('Y-m-d\\TH:i') : '';
            $end_value = $is_modified ? $display_end->format('Y-m-d\\TH:i') : '';
            $venue_id = absint($row->override_venue_id);
            $capacity = isset($row->override_capacity) && $row->override_capacity !== null ? absint($row->override_capacity) : '';

            echo '<div class="evqra-occurrence-row ' . ($is_cancelled ? 'is-cancelled' : ($is_modified ? 'is-modified' : '')) . '" role="row">';
            echo '<div role="cell"><strong>' . esc_html(wp_date(get_option('date_format'), $row->start_local->getTimestamp(), $event_timezone)) . '</strong><span class="evqra-occurrence-sub">' . esc_html(wp_date(get_option('time_format'), $row->start_local->getTimestamp(), $event_timezone)) . '</span><input type="hidden" name="evqra_occurrences[' . esc_attr($index) . '][key]" value="' . esc_attr($key) . '"></div>';
            echo '<div role="cell"><select name="evqra_occurrences[' . esc_attr($index) . '][status]" class="widefat"><option value="scheduled" ' . selected($row->status, 'scheduled', false) . '>' . esc_html__('Scheduled', 'eventqora') . '</option><option value="modified" ' . selected($row->status, 'modified', false) . '>' . esc_html__('Modified', 'eventqora') . '</option><option value="cancelled" ' . selected($row->status, 'cancelled', false) . '>' . esc_html__('Cancelled', 'eventqora') . '</option></select></div>';
            echo '<div role="cell"><input type="datetime-local" name="evqra_occurrences[' . esc_attr($index) . '][start]" value="' . esc_attr($start_value) . '"><span class="evqra-occurrence-sub">' . esc_html($event_timezone->getName()) . '</span></div>';
            echo '<div role="cell"><input type="datetime-local" name="evqra_occurrences[' . esc_attr($index) . '][end]" value="' . esc_attr($end_value) . '"></div>';
            echo '<div role="cell"><select name="evqra_occurrences[' . esc_attr($index) . '][venue]" class="widefat"><option value="">' . esc_html__('Use event venue', 'eventqora') . '</option>';
            foreach ($venues as $venue) echo '<option value="' . absint($venue->ID) . '" ' . selected($venue_id, $venue->ID, false) . '>' . esc_html($venue->post_title) . '</option>';
            echo '</select></div>';
            echo '<div role="cell"><select name="evqra_occurrences[' . esc_attr($index) . '][organizer]" class="widefat"><option value="">' . esc_html__('Use event organizer', 'eventqora') . '</option>';
            foreach ($organizers as $organizer) echo '<option value="' . absint($organizer->ID) . '" ' . selected($organizer_id, $organizer->ID, false) . '>' . esc_html($organizer->post_title) . '</option>';
            echo '</select></div>';
            echo '<div role="cell"><input type="number" min="0" step="1" name="evqra_occurrences[' . esc_attr($index) . '][capacity]" value="' . esc_attr($capacity) . '" placeholder="' . esc_attr__('Default', 'eventqora') . '"></div>';
            echo '<div role="cell"><input type="text" name="evqra_occurrences[' . esc_attr($index) . '][note]" value="' . esc_attr($note) . '" maxlength="200" placeholder="' . esc_attr__('Optional note', 'eventqora') . '"></div>';
            echo '<div role="cell" class="evqra-occurrence-actions"><label class="evqra-occurrence-reset"><input type="checkbox" name="evqra_occurrences[' . esc_attr($index) . '][reset]" value="1"><span>' . esc_html__('Reset', 'eventqora') . '</span></label></div>';
            echo '</div>';
        }

        echo '</div></div>';
        echo '<div class="evqra-occurrence-admin__footer"><p>' . esc_html__('Cancelled occurrences remain stored and can be restored. Reset returns an occurrence to the recurring event defaults.', 'eventqora') . '</p></div>';
        echo '</div>';
    }

    public function save($post_id, $post, $update) {
        if (!$update || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
        $nonce = filter_input(INPUT_POST, 'evqra_occurrence_overrides_nonce', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        if (!$nonce || !wp_verify_nonce($nonce, 'evqra_occurrence_overrides_save')) return;
        if (!current_user_can('edit_post', $post_id)) return;
        $occurrences = filter_input(INPUT_POST, 'evqra_occurrences', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY);
        if (!is_array($occurrences)) return;

        $event_timezone = EVQRA_Core::event_timezone($post_id);
        $map = self::get_override_map($post_id);
        $errors = [];

        foreach ($occurrences as $item) {
            $key = sanitize_key($item['key'] ?? '');
            if (!$key) continue;

            if (!empty($item['reset'])) {
                EVQRA_Occurrence_Engine::reset_override($post_id, $key);
                unset($map[$key]);
                continue;
            }

            $status = sanitize_key($item['status'] ?? 'scheduled');
            $status = in_array($status, ['scheduled', 'modified', 'cancelled'], true) ? $status : 'scheduled';
            $start = self::normalize_local_datetime($item['start'] ?? '', $event_timezone);
            $end = self::normalize_local_datetime($item['end'] ?? '', $event_timezone);

            if ($status === 'modified' && (!$start || !$end || $end <= $start)) {
                $errors[] = $key;
                continue;
            }

            $venue_id = absint($item['venue'] ?? 0);
            $capacity_raw = trim((string) ($item['capacity'] ?? ''));
            $capacity = $capacity_raw === '' ? null : max(0, absint($capacity_raw));
            $has_extra = (bool) ($start || $end || $venue_id || $capacity !== null || !empty($item['organizer']) || trim((string) ($item['note'] ?? '')));
            $effective_status = $status;
            if ($status === 'scheduled' && $has_extra) $effective_status = 'modified';

            EVQRA_Occurrence_Engine::save_override($post_id, $key, [
                'status' => $effective_status,
                'override_start_utc' => $start ? $start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null,
                'override_end_utc' => $end ? $end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null,
                'override_venue_id' => $venue_id,
                'override_capacity' => $capacity,
            ]);

            $organizer_id = absint($item['organizer'] ?? 0);
            $note = sanitize_text_field($item['note'] ?? '');
            if ($organizer_id || $note !== '') {
                $map[$key] = ['organizer_id' => $organizer_id, 'note' => $note];
            } else {
                unset($map[$key]);
            }
        }

        if ($map) update_post_meta($post_id, self::META_KEY, $map);
        else delete_post_meta($post_id, self::META_KEY);

        if ($errors) set_transient('evqra_occurrence_override_errors_' . get_current_user_id(), $errors, 60);
    }

    public function admin_notice() {
        if (!is_admin()) return;
        $key = 'evqra_occurrence_override_errors_' . get_current_user_id();
        $errors = get_transient($key);
        if (!$errors) return;
        delete_transient($key);
        echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('Some occurrence overrides were not saved because the modified start/end values were invalid. Please review those rows and save again.', 'eventqora') . '</p></div>';
    }

    public static function get_override_map($event_id) {
        $value = get_post_meta(absint($event_id), self::META_KEY, true);
        return is_array($value) ? $value : [];
    }

    public static function get_effective_organizer_id($event_id, $occurrence_key) {
        $map = self::get_override_map($event_id);
        if (isset($map[$occurrence_key]['organizer_id']) && absint($map[$occurrence_key]['organizer_id'])) return absint($map[$occurrence_key]['organizer_id']);
        return absint(get_post_meta(absint($event_id), '_evqra_event_organizer_id', true));
    }

    public static function get_note($event_id, $occurrence_key) {
        $map = self::get_override_map($event_id);
        return isset($map[$occurrence_key]['note']) ? sanitize_text_field($map[$occurrence_key]['note']) : '';
    }

    private static function normalize_local_datetime($value, DateTimeZone $timezone) {
        $value = sanitize_text_field((string) $value);
        if (!$value) return null;
        try {
            return new DateTimeImmutable(str_replace('T', ' ', $value), $timezone);
        } catch (Exception $e) {
            return null;
        }
    }
}

new EVQRA_Occurrence_Overrides();

