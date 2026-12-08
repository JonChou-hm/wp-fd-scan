<?php
if (!defined('ABSPATH')) exit;

// Handle form submission
add_action('init', 'mhmb_handle_update_mentor_calendar_form', 20);
function mhmb_handle_update_mentor_calendar_form() {
    if (!isset($_POST['mhmb_update_mentor_calendar_submit'])) {
        return;
    }

    // Verify nonce
    if (!isset($_POST['mhmb_update_mentor_calendar_nonce'])) {
        return;
    }
    $nonce = sanitize_text_field(wp_unslash($_POST['mhmb_update_mentor_calendar_nonce']));
    if (!wp_verify_nonce($nonce, 'mhmb_update_mentor_calendar')) {
        return;
    }

    $mentor_id = isset($_POST['mentor_id']) ? intval($_POST['mentor_id']) : 0;

    // Verify this is actually a mentor post, and the user can edit it
    if (get_post_type($mentor_id) !== 'mhmb_mentor' || !current_user_can('edit_post', $mentor_id)) {
        wp_die( esc_html__( 'You do not have permission to edit this mentor.', 'moustafahesham-mentor-bookings' ) );
    }

    $mentor = MHMB_Mentor::get_mentor($mentor_id);
    if ( ! $mentor ) {
        wp_die( esc_html__( 'Mentor not found.', 'moustafahesham-mentor-bookings' ) );
    }

    // Update email
    if (isset($_POST['mhmb_mentor_email'])) {
        $mentor->set_email(sanitize_email(wp_unslash($_POST['mhmb_mentor_email'])));
    }

    // Update available days
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- array_map('intval', ...) sanitizes every element
    $available_days = isset($_POST['mhmb_available_days']) ? array_map('intval', wp_unslash($_POST['mhmb_available_days'])) : array();
    $mentor->set_available_days($available_days);

    // Update availability window
    if (isset($_POST['mhmb_availability_start'])) {
        $mentor->set_availability_start(intval(wp_unslash($_POST['mhmb_availability_start'])));
    }
    if (isset($_POST['mhmb_availability_end'])) {
        $mentor->set_availability_end(intval(wp_unslash($_POST['mhmb_availability_end'])));
    }

    // Update individual days toggle
    $individual_days = isset($_POST['mhmb_individual_days']) ? true : false;
    $mentor->set_individual_days($individual_days);

    // Update hours
    if ($individual_days) {
        // Save individual day hours - clear all first
        for ($clear_day = 0; $clear_day <= 6; $clear_day++) {
            $mentor->set_day_hours($clear_day, array());
        }

        // Now save the hours for each day
        for ($day = 0; $day <= 6; $day++) {
            $hours = array();

            // Check if this day has hours data
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized within the loop
            if (isset($_POST["mhmb_day_{$day}_hours"]) && is_array($_POST["mhmb_day_{$day}_hours"])) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized within the loop
                $day_hours = wp_unslash($_POST["mhmb_day_{$day}_hours"]);

                // Make sure we have start_time array
                if (isset($day_hours['start_time']) && is_array($day_hours['start_time'])) {
                    foreach ($day_hours['start_time'] as $index => $start_time) {
                        if (!empty($start_time)) {
                            $hours[] = array(
                                'start_time' => sanitize_text_field(wp_date('h:i a', strtotime($start_time))),
                                'session_duration' => isset($day_hours['session_duration'][$index]) ? intval($day_hours['session_duration'][$index]) : 0,
                                'session_rate' => isset($day_hours['session_rate'][$index]) ? intval($day_hours['session_rate'][$index]) : 0
                            );
                        }
                    }
                }
            }

            // Only save if there are hours for this day
            if (!empty($hours)) {
                $mentor->set_day_hours($day, $hours);
            }
        }
    } else {
        // Save common hours
        $hours = array();

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized within the loop
        if (isset($_POST['mhmb_common_hours']) && is_array($_POST['mhmb_common_hours'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized within the loop
            $common_hours = wp_unslash($_POST['mhmb_common_hours']);

            // Make sure we have start_time array
            if (isset($common_hours['start_time']) && is_array($common_hours['start_time'])) {
                foreach ($common_hours['start_time'] as $index => $start_time) {
                    if (!empty($start_time)) {
                        $hours[] = array(
                            'start_time' => sanitize_text_field(wp_date('h:i a', strtotime($start_time))),
                            'session_duration' => isset($common_hours['session_duration'][$index]) ? intval($common_hours['session_duration'][$index]) : 0,
                            'session_rate' => isset($common_hours['session_rate'][$index]) ? intval($common_hours['session_rate'][$index]) : 0
                        );
                    }
                }
            }
        }

        $mentor->set_hours($hours);
    }

    // Redirect to prevent form resubmission
    wp_safe_redirect(add_query_arg('updated', '1', wp_get_referer()));
    exit;
}

add_shortcode('mhmb_update_mentor_calendar', 'mhmb_update_mentor_calendar_shortcode');
function mhmb_update_mentor_calendar_shortcode($atts) {
    $atts = shortcode_atts(array(
        'mentor_id' => get_the_ID(),
    ), $atts);

    $mentor_id = intval($atts['mentor_id']);
    $mentor_post = get_post($mentor_id);

    if (!$mentor_post || $mentor_post->post_type !== 'mhmb_mentor') {
        return '<div class="notice notice-error"><p><strong>' . esc_html__('Mentor does not exist,', 'moustafahesham-mentor-bookings') . '</strong> ' . esc_html__('check the provided ID.', 'moustafahesham-mentor-bookings') . '</p></div>';
    }

    // Check if user can edit this mentor
    if (!current_user_can('edit_post', $mentor_id)) {
        return '<div class="notice notice-error"><p><strong>' . esc_html__('You do not have permission to edit this mentor.', 'moustafahesham-mentor-bookings') . '</strong></p></div>';
    }

    $mentor = MHMB_Mentor::get_mentor($mentor_id);
    if ( ! $mentor ) {
        return '<div class="notice notice-error"><p><strong>' . esc_html__('Mentor does not exist,', 'moustafahesham-mentor-bookings') . '</strong> ' . esc_html__('check the provided ID.', 'moustafahesham-mentor-bookings') . '</p></div>';
    }

    $email = $mentor->get_email();
    $available_days = $mentor->get_available_days();
    $availability_start = $mentor->get_availability_start();
    $availability_end = $mentor->get_availability_end();
    $individual_days = $mentor->is_individual_days();
    $common_hours = $mentor->get_hours();

    ob_start();

    // Show success message
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only, no action taken
    $was_updated = isset($_GET['updated']) && sanitize_text_field(wp_unslash($_GET['updated'])) === '1';
    if ($was_updated) {
        echo '<div class="notice notice-success"><p><strong>' . esc_html__('Calendar updated successfully!', 'moustafahesham-mentor-bookings') . '</strong></p></div>';
    }
    ?>

    <form method="post" id="mhmb-update-mentor-calendar-form" class="mhmb-frontend-form">
        <?php wp_nonce_field('mhmb_update_mentor_calendar', 'mhmb_update_mentor_calendar_nonce'); ?>
        <input type="hidden" name="mentor_id" value="<?php echo esc_attr($mentor_id); ?>">

        <div class="mhmb-form-section">
            <h3><?php echo esc_html__('Contact Information', 'moustafahesham-mentor-bookings'); ?></h3>
            <div class="mhmb-form-field">
                <label for="mhmb_mentor_email"><?php echo esc_html__('Email', 'moustafahesham-mentor-bookings'); ?></label>
                <input type="email" id="mhmb_mentor_email" name="mhmb_mentor_email" value="<?php echo esc_attr($email); ?>" required>
            </div>
        </div>

        <div class="mhmb-form-section">
            <h3><?php echo esc_html__('Available Days', 'moustafahesham-mentor-bookings'); ?></h3>
            <div class="mhmb-form-field">
                <?php
                $days = array(
                    __( 'Sunday', 'moustafahesham-mentor-bookings' ),
                    __( 'Monday', 'moustafahesham-mentor-bookings' ),
                    __( 'Tuesday', 'moustafahesham-mentor-bookings' ),
                    __( 'Wednesday', 'moustafahesham-mentor-bookings' ),
                    __( 'Thursday', 'moustafahesham-mentor-bookings' ),
                    __( 'Friday', 'moustafahesham-mentor-bookings' ),
                    __( 'Saturday', 'moustafahesham-mentor-bookings' ),
                );
                foreach ($days as $index => $day) :
                    $checked = in_array($index, $available_days) ? 'checked' : '';
                ?>
                    <label>
                        <input type="checkbox" name="mhmb_available_days[]" value="<?php echo esc_attr($index); ?>" <?php echo esc_attr($checked); ?>>
                        <?php echo esc_html($day); ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="mhmb-form-section">
            <h3><?php echo esc_html__('Availability Window', 'moustafahesham-mentor-bookings'); ?></h3>
            <div class="mhmb-form-field">
                <label for="mhmb_availability_start"><?php echo esc_html__('Start (days from today)', 'moustafahesham-mentor-bookings'); ?></label>
                <input type="number" id="mhmb_availability_start" name="mhmb_availability_start" value="<?php echo esc_attr($availability_start); ?>" min="1" required>
            </div>
            <div class="mhmb-form-field">
                <label for="mhmb_availability_end"><?php echo esc_html__('End (days from today)', 'moustafahesham-mentor-bookings'); ?></label>
                <input type="number" id="mhmb_availability_end" name="mhmb_availability_end" value="<?php echo esc_attr($availability_end); ?>" min="1" required>
            </div>
        </div>

        <div class="mhmb-form-section">
            <h3><?php echo esc_html__('Time Slots Configuration', 'moustafahesham-mentor-bookings'); ?></h3>
            <div class="mhmb-form-field">
                <label>
                    <input type="checkbox" id="mhmb_individual_days" name="mhmb_individual_days" value="1" <?php checked($individual_days, true); ?>>
                    <?php echo esc_html__('Set different hours for each day', 'moustafahesham-mentor-bookings'); ?>
                </label>
            </div>

            <!-- Common Hours Section -->
            <div id="mhmb-common-hours-section" class="mhmb-hours-section" style="display: <?php echo $individual_days ? 'none' : 'block'; ?>;">
                <h4><?php echo esc_html__('Common Time Slots', 'moustafahesham-mentor-bookings'); ?></h4>
                <div id="mhmb-common-hours-repeater">
                    <?php
                    if (!empty($common_hours)) {
                        foreach ($common_hours as $index => $hour) :
                    ?>
                        <div class="mhmb-hour-row">
                            <input type="time" name="mhmb_common_hours[start_time][]" value="<?php echo esc_attr(mhmb_convert_time_to_24h($hour['start_time'])); ?>" class="mhmb-required-field">
                            <input type="number" name="mhmb_common_hours[session_duration][]" value="<?php echo esc_attr($hour['session_duration']); ?>" placeholder="<?php echo esc_attr__('Duration (mins)', 'moustafahesham-mentor-bookings'); ?>" min="30" max="360" step="15" class="mhmb-required-field">
                            <input type="number" name="mhmb_common_hours[session_rate][]" value="<?php echo esc_attr($hour['session_rate']); ?>" placeholder="<?php echo esc_attr__('Rate', 'moustafahesham-mentor-bookings') . ' (' . esc_html(get_option('mhmb_settings')['mhmb_currency_symbol'] ?? '') . ')'; ?>" min="0" class="mhmb-required-field">
                            <button type="button" class="mhmb-remove-hour"><?php echo esc_html__('Remove', 'moustafahesham-mentor-bookings'); ?></button>
                        </div>
                    <?php
                        endforeach;
                    } else {
                        echo '<div class="mhmb-hour-row">
                            <input type="time" name="mhmb_common_hours[start_time][]" class="mhmb-required-field">
                            <input type="number" name="mhmb_common_hours[session_duration][]" placeholder="' . esc_attr__('Duration (mins)', 'moustafahesham-mentor-bookings') . '" min="30" max="360" step="15" class="mhmb-required-field">
                            <input type="number" name="mhmb_common_hours[session_rate][]" placeholder="' . esc_attr__('Rate', 'moustafahesham-mentor-bookings') . ' (' . esc_html(get_option('mhmb_settings')['mhmb_currency_symbol'] ?? '') . ')" min="0" class="mhmb-required-field">
                            <button type="button" class="mhmb-remove-hour">' . esc_html__('Remove', 'moustafahesham-mentor-bookings') . '</button>
                        </div>';
                    }
                    ?>
                </div>
                <button type="button" id="mhmb-add-common-hour"><?php echo esc_html__('Add Time Slot', 'moustafahesham-mentor-bookings'); ?></button>
            </div>

            <!-- Individual Days Sections -->
            <?php foreach ($days as $day_index => $day_name) : ?>
                <div id="mhmb-day-<?php echo esc_attr($day_index); ?>-section" class="mhmb-hours-section mhmb-individual-day-section" data-day="<?php echo esc_attr($day_index); ?>" style="display: <?php echo ($individual_days && in_array($day_index, $available_days)) ? 'block' : 'none'; ?>;">
                    <h4><?php echo esc_html($day_name) . ' ' . esc_html__('Time Slots', 'moustafahesham-mentor-bookings'); ?></h4>
                    <div id="mhmb-day-<?php echo esc_attr($day_index); ?>-hours-repeater">
                        <?php
                        $day_hours = $mentor->get_day_hours($day_index);
                        if (!empty($day_hours)) {
                            foreach ($day_hours as $hour) :
                        ?>
                            <div class="mhmb-hour-row">
                                <input type="time" name="mhmb_day_<?php echo esc_attr($day_index); ?>_hours[start_time][]" value="<?php echo esc_attr(mhmb_convert_time_to_24h($hour['start_time'])); ?>" class="mhmb-required-field">
                                <input type="number" name="mhmb_day_<?php echo esc_attr($day_index); ?>_hours[session_duration][]" value="<?php echo esc_attr($hour['session_duration']); ?>" placeholder="<?php echo esc_attr__('Duration (mins)', 'moustafahesham-mentor-bookings'); ?>" min="30" max="360" step="15" class="mhmb-required-field">
                                <input type="number" name="mhmb_day_<?php echo esc_attr($day_index); ?>_hours[session_rate][]" value="<?php echo esc_attr($hour['session_rate']); ?>" placeholder="<?php echo esc_attr__('Rate', 'moustafahesham-mentor-bookings') . ' (' . esc_html(get_option('mhmb_settings')['mhmb_currency_symbol'] ?? '') . ')'; ?>" min="0" class="mhmb-required-field">
                                <button type="button" class="mhmb-remove-hour"><?php echo esc_html__('Remove', 'moustafahesham-mentor-bookings'); ?></button>
                            </div>
                        <?php
                            endforeach;
                        } else {
                            echo '<div class="mhmb-hour-row">
                                <input type="time" name="mhmb_day_' . esc_attr($day_index) . '_hours[start_time][]" class="mhmb-required-field">
                                <input type="number" name="mhmb_day_' . esc_attr($day_index) . '_hours[session_duration][]" placeholder="' . esc_attr__('Duration (mins)', 'moustafahesham-mentor-bookings') . '" min="30" max="360" step="15" class="mhmb-required-field">
                                <input type="number" name="mhmb_day_' . esc_attr($day_index) . '_hours[session_rate][]" placeholder="' . esc_attr__('Rate', 'moustafahesham-mentor-bookings') . ' (' . esc_html(get_option('mhmb_settings')['mhmb_currency_symbol'] ?? '') . ')" min="0" class="mhmb-required-field">
                                <button type="button" class="mhmb-remove-hour">' . esc_html__('Remove', 'moustafahesham-mentor-bookings') . '</button>
                            </div>';
                        }
                        ?>
                    </div>
                    <button type="button" class="mhmb-add-day-hour" data-day="<?php echo esc_attr($day_index); ?>"><?php echo esc_html__('Add Time Slot', 'moustafahesham-mentor-bookings'); ?></button>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="mhmb-form-actions">
            <button type="submit" name="mhmb_update_mentor_calendar_submit" class="button button-primary"><?php echo esc_html__('Update Calendar', 'moustafahesham-mentor-bookings'); ?></button>
        </div>
    </form>

    <?php
    wp_localize_script( 'mhmb-update-form', 'mhmbUpdateFormData', array(
        'currencySymbol' => get_option( 'mhmb_settings' )['mhmb_currency_symbol'] ?? '',
        'i18n'            => array(
            'durationPlaceholder' => __( 'Duration (mins)', 'moustafahesham-mentor-bookings' ),
            'ratePlaceholder'     => __( 'Rate', 'moustafahesham-mentor-bookings' ),
            'remove'              => __( 'Remove', 'moustafahesham-mentor-bookings' ),
            'invalidEmail'        => __( 'Please enter a valid email address.', 'moustafahesham-mentor-bookings' ),
            'invalidWindow'       => __( 'Availability window cannot end before it starts.', 'moustafahesham-mentor-bookings' ),
            'okLabel'             => __( 'OK', 'moustafahesham-mentor-bookings' ),
        ),
    ) );

    return ob_get_clean();
}
