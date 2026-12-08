<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

?>
<div id="evqra-tab-booking" class="evqra-settings-tab evqra-booking-tab">
    <div class="evqra-editor-intro">
        <div class="evqra-editor-intro-icon" aria-hidden="true">
            <span class="dashicons dashicons-tickets-alt"></span>
        </div>
        <div>
            <h3><?php esc_html_e('Registration & booking', 'eventqora'); ?></h3>
            <p><?php esc_html_e('Control when registrations open, how visitors register, and whether booking cancellations are available.', 'eventqora'); ?></p>
        </div>
    </div>

    <section class="evqra-editor-card evqra-booking-card" aria-labelledby="evqra-booking-window-heading">
        <div class="evqra-card-heading">
            <div>
                <span class="evqra-card-eyebrow"><?php esc_html_e('Booking window', 'eventqora'); ?></span>
                <h3 id="evqra-booking-window-heading"><?php esc_html_e('When can people register?', 'eventqora'); ?></h3>
                <p><?php esc_html_e('Leave a date empty when you do not want to enforce a booking boundary.', 'eventqora'); ?></p>
            </div>
            <span class="evqra-card-icon dashicons dashicons-calendar-alt" aria-hidden="true"></span>
        </div>

        <?php
        $evqra_booking_mode = $meta('_evqra_booking_mode');
        // Backward compatibility: older imports stored the ticketing mode as "tickets".
        if ($evqra_booking_mode === 'tickets') {
            $evqra_booking_mode = 'ticket';
        }
        ?>

        <div class="evqra-booking-grid evqra-booking-grid--three">
            <div class="evqra-booking-field">
                <label class="evqra-label" for="evqra_booking_start"><?php esc_html_e('Booking starts', 'eventqora'); ?></label>
                <input type="datetime-local" id="evqra_booking_start" name="evqra_booking_start" value="<?php echo esc_attr($meta('_evqra_booking_start')); ?>" class="evqra-input" />
                <p class="description"><?php esc_html_e('Optional. Registration opens at this event-local time.', 'eventqora'); ?></p>
            </div>

            <div class="evqra-booking-field">
                <label class="evqra-label" for="evqra_booking_end"><?php esc_html_e('Booking ends', 'eventqora'); ?></label>
                <input type="datetime-local" id="evqra_booking_end" name="evqra_booking_end" value="<?php echo esc_attr($meta('_evqra_booking_end')); ?>" class="evqra-input" />
                <p class="description"><?php esc_html_e('Optional. Registration closes at this event-local time.', 'eventqora'); ?></p>
            </div>

            <div class="evqra-booking-field">
                <label class="evqra-label" for="evqra_booking_mode"><?php esc_html_e('Booking mode', 'eventqora'); ?></label>
                <select name="evqra_booking_mode" id="evqra_booking_mode" class="evqra-input">
                    <option value="disabled" <?php selected($evqra_booking_mode, 'disabled'); ?>><?php esc_html_e('Disabled', 'eventqora'); ?></option>
                    <option value="ticket" <?php selected($evqra_booking_mode, 'ticket'); ?>><?php esc_html_e('Ticketing', 'eventqora'); ?></option>
                    <option value="internal" <?php selected($evqra_booking_mode, 'internal'); ?>><?php esc_html_e('On-site registration', 'eventqora'); ?></option>
                    <option value="external" <?php selected($meta('_evqra_booking_mode'), 'external'); ?>><?php esc_html_e('External registration link', 'eventqora'); ?></option>
                </select>
                <p class="description"><?php esc_html_e('Choose how visitors register for this event.', 'eventqora'); ?></p>
            </div>
        </div>

        <label class="evqra-booking-toggle" for="evqra_allow_cancellation">
            <input type="checkbox" id="evqra_allow_cancellation" name="evqra_allow_cancellation" value="1" <?php checked($meta('_evqra_allow_cancellation'), '1'); ?> />
            <span>
                <strong><?php esc_html_e('Allow booking cancellation', 'eventqora'); ?></strong>
                <small><?php esc_html_e('Let attendees cancel their booking when the booking workflow permits it.', 'eventqora'); ?></small>
            </span>
        </label>
    </section>


</div>
