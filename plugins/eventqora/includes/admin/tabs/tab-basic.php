<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$evqra_event_timezone = $meta('_evqra_event_timezone', wp_timezone_string());
$evqra_event_all_day  = $meta('_evqra_event_all_day');
$evqra_rrule          = $meta('_evqra_event_rrule');
$evqra_start_date     = $meta('_evqra_event_date');
$evqra_start_day      = $evqra_start_date ? (int) gmdate('j', strtotime($evqra_start_date)) : 1;
$evqra_start_month    = $evqra_start_date ? (int) gmdate('n', strtotime($evqra_start_date)) : 1;
$evqra_start_weekday  = $evqra_start_date ? strtoupper(substr(gmdate('D', strtotime($evqra_start_date)), 0, 2)) : 'MO';
?>

<div id="evqra-tab-basic" class="evqra-settings-tab evqra-basic-tab">
    <div class="evqra-editor-intro">
        <div class="evqra-editor-intro-icon" aria-hidden="true">
            <span class="dashicons dashicons-calendar-alt"></span>
        </div>
        <div>
            <h3><?php esc_html_e('Build your event', 'eventqora'); ?></h3>
            <p><?php esc_html_e('Set the schedule first. EventQora will use the same event and occurrence data across calendars, search, exports and the public event page.', 'eventqora'); ?></p>
        </div>
    </div>

    <section class="evqra-editor-card evqra-schedule-card" aria-labelledby="evqra-schedule-heading">
        <div class="evqra-card-heading">
            <div>
                <span class="evqra-card-eyebrow"><?php esc_html_e('Schedule', 'eventqora'); ?></span>
                <h3 id="evqra-schedule-heading"><?php esc_html_e('Date & time', 'eventqora'); ?></h3>
                <p><?php esc_html_e('Choose when the event starts and ends. For multi-day events, use different start and end dates.', 'eventqora'); ?></p>
            </div>
            <span class="evqra-card-icon dashicons dashicons-clock" aria-hidden="true"></span>
        </div>

        <div class="evqra-schedule-grid">
            <div class="evqra-schedule-column">
                <div class="evqra-field-row">
                    <label class="evqra-label" for="evqra_event_date"><?php esc_html_e('Starts', 'eventqora'); ?></label>
                    <div class="evqra-datetime-row">
                        <div class="evqra-field evqra-field-date">
                            <span class="evqra-field-prefix dashicons dashicons-calendar-alt" aria-hidden="true"></span>
                            <input type="date" id="evqra_event_date" name="evqra_event_date" value="<?php echo esc_attr($meta('_evqra_event_date')); ?>" class="evqra-input" />
                        </div>
                        <div class="evqra-field evqra-field-time">
                            <span class="evqra-field-prefix dashicons dashicons-clock" aria-hidden="true"></span>
                            <input type="time" id="evqra_event_time" name="evqra_event_time" value="<?php echo esc_attr($meta('_evqra_event_time')); ?>" class="evqra-input" />
                        </div>
                    </div>
                    <p class="description"><?php esc_html_e('The event begins at this local date and time.', 'eventqora'); ?></p>
                </div>
            </div>

            <div class="evqra-schedule-column">
                <div class="evqra-field-row">
                    <label class="evqra-label" for="evqra_event_end_date"><?php esc_html_e('Ends', 'eventqora'); ?></label>
                    <div class="evqra-datetime-row">
                        <div class="evqra-field evqra-field-date">
                            <span class="evqra-field-prefix dashicons dashicons-calendar-alt" aria-hidden="true"></span>
                            <input type="date" id="evqra_event_end_date" name="evqra_event_end_date" value="<?php echo esc_attr($meta('_evqra_event_end_date')); ?>" class="evqra-input" />
                        </div>
                        <div class="evqra-field evqra-field-time">
                            <span class="evqra-field-prefix dashicons dashicons-clock" aria-hidden="true"></span>
                            <input type="time" id="evqra_event_end_time" name="evqra_event_end_time" value="<?php echo esc_attr($meta('_evqra_event_end_time')); ?>" class="evqra-input" />
                        </div>
                    </div>
                    <p class="description"><?php esc_html_e('EventQora uses the real end time for the event page and calendar exports.', 'eventqora'); ?></p>
                </div>
            </div>
        </div>

        <div class="evqra-schedule-options">
            <div class="evqra-field-row evqra-field-row-inline">
                <label class="evqra-label" for="evqra_event_timezone"><?php esc_html_e('Time zone', 'eventqora'); ?></label>
                <div class="evqra-field evqra-field-wide">
                    <select id="evqra_event_timezone" name="evqra_event_timezone" class="evqra-input">
                        <?php echo wp_kses(wp_timezone_choice($evqra_event_timezone), ['option' => ['value' => true, 'selected' => true]]); ?>
                    </select>
                    <p class="description"><?php esc_html_e('The event timezone is stored with the event so recurring occurrences and exports stay consistent.', 'eventqora'); ?></p>
                </div>
            </div>

            <label class="evqra-toggle-row" for="evqra_event_all_day">
                <input type="checkbox" id="evqra_event_all_day" name="evqra_event_all_day" value="1" <?php checked($evqra_event_all_day, '1'); ?> />
                <span class="evqra-toggle-content">
                    <strong><?php esc_html_e('All-day event', 'eventqora'); ?></strong>
                    <span><?php esc_html_e('Hide the time portion on the public event page when the event lasts the whole day.', 'eventqora'); ?></span>
                </span>
            </label>
        </div>
    </section>

    <?php do_action('evqra_event_basic_settings_after_schedule', $post); ?>

    <section class="evqra-editor-card evqra-featured-card" aria-labelledby="evqra-featured-heading">
        <div class="evqra-featured-toggle">
            <div class="evqra-featured-icon dashicons dashicons-star-filled" aria-hidden="true"></div>
            <div class="evqra-featured-copy">
                <h3 id="evqra-featured-heading"><?php esc_html_e('Featured event', 'eventqora'); ?></h3>
                <p><?php esc_html_e('Highlight this event in featured-event views and promotional areas.', 'eventqora'); ?></p>
            </div>
            <label class="evqra-switch" for="evqra_event_featured">
                <input type="checkbox" id="evqra_event_featured" name="evqra_event_featured" value="1" <?php checked($meta('_evqra_event_featured'), '1'); ?> />
                <span class="evqra-switch-track" aria-hidden="true"><span class="evqra-switch-thumb"></span></span>
                <span class="screen-reader-text"><?php esc_html_e('Mark as featured event', 'eventqora'); ?></span>
            </label>
        </div>
    </section>
</div>
