<?php

if (!defined('ABSPATH')) exit;


// Register the menu
add_action('admin_menu', 'mhmb_register_admin_menu');
function mhmb_register_admin_menu() {
    // Main Menu (no position given, so WordPress places it below the core menu items)
    add_menu_page(
        __( 'Moustafahesham Mentor Bookings', 'moustafahesham-mentor-bookings' ),
        'Mentor Bookings',
        'manage_options',
        'moustafahesham-mentor-bookings',
        'mhmb_render_help',
        'dashicons-groups'
    );

    // Add Mentor Classes taxonomy to the Mentor Bookings menu
    add_submenu_page(
        'moustafahesham-mentor-bookings',                         // Parent menu slug
        __( 'Mentor Classes', 'moustafahesham-mentor-bookings' ),  // Page title
        __( 'Mentor Classes', 'moustafahesham-mentor-bookings' ),  // Menu title
        'manage_options',                                 // Capability
        'edit-tags.php?taxonomy=mhmb_class&post_type=mhmb_mentor' // The taxonomy screen URL
    );

    // Settings submenu
    add_submenu_page(
        'moustafahesham-mentor-bookings', // Parent slug
        __( 'Mentor Bookings - Settings', 'moustafahesham-mentor-bookings' ), // Page title
        __( 'Settings', 'moustafahesham-mentor-bookings' ), // Menu title
        'manage_options', // Capability
        'mhmb-settings', // Menu slug
        'mhmb_render_settings' // Callback function
    );

    // Help submenu
    add_submenu_page(
        'moustafahesham-mentor-bookings', // Parent slug
        __( 'Mentor Bookings - Help', 'moustafahesham-mentor-bookings' ), // Page title
        __( 'Help', 'moustafahesham-mentor-bookings' ), // Menu title
        'manage_options', // Capability
        'mhmb-help', // Menu slug
        'mhmb_render_help' // Callback function
    );
}

// Callback to render the instructions page
function mhmb_render_help() {
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__( 'Moustafahesham Mentor Bookings – Help', 'moustafahesham-mentor-bookings' ); ?></h1>

        <div class="notice notice-info inline">
            <p><?php echo esc_html__( "To let a user manage their own mentor profile and bookings (via the shortcodes below), assign them the WordPress Author role or higher — Subscriber and Contributor accounts don't have the post-editing permissions this plugin relies on. Users > All Users > select the user > change their Role.", 'moustafahesham-mentor-bookings' ); ?></p>
        </div>

        <p><?php echo esc_html__( "Use the following shortcode to render the form for updating a mentor's calendar:", 'moustafahesham-mentor-bookings' ); ?></p>
        <pre><code>[mhmb_update_mentor_calendar mentor_id="123"]</code></pre>

        <p><?php echo esc_html__( "Use the following shortcode to render a mentor's calendar:", 'moustafahesham-mentor-bookings' ); ?></p>
        <pre><code>[mhmb_mentor_calendar mentor_id="123"]</code></pre>

        <p><?php echo esc_html__( "Use the following shortcode to render bookings of a mentor:", 'moustafahesham-mentor-bookings' ); ?></p>
        <pre><code>[mhmb_mentor_bookings mentor_id="123"]</code></pre>
        <br>

        <p><?php echo esc_html__( 'Use the following shortcodes to render different mentor insights and percentages:', 'moustafahesham-mentor-bookings' ); ?></p>
        <code>[mhmb_sessions_pending mentor_id="123"]</code>
        <code>[mhmb_sessions_payment mentor_id="123"]</code>
        <code>[mhmb_sessions_confirmed mentor_id="123"]</code>
        <code>[mhmb_sessions_cancelled mentor_id="123"]</code>
        <code>[mhmb_sessions_completed mentor_id="123"]</code>
        <br><br>
        <?php
        printf(
            /* translators: 1: literal placeholder pattern "mhmb_{first}_{last}", 2: literal result pattern "{first}/{last} * 100" */
            esc_html__( 'Note that the following are in the form: %1$s, those will return: %2$s', 'moustafahesham-mentor-bookings' ),
            '<code>mhmb_{first}_{last}</code>',
            '<code>{first}/{last} * 100</code>'
        );
        ?>
        <br><br>
        <code>[mhmb_payment_pending mentor_id="123"]</code>
        <code>[mhmb_confirmed_pending mentor_id="123"]</code>
        <code>[mhmb_cancelled_pending mentor_id="123"]</code>
        <code>[mhmb_completed_pending mentor_id="123"]</code>
        <code>[mhmb_confirmed_payment mentor_id="123"]</code>
        <code>[mhmb_completed_payment mentor_id="123"]</code>
        <code>[mhmb_completed_confirmed mentor_id="123"]</code>
        <br><br>


        <h2><?php echo esc_html__( 'Note', 'moustafahesham-mentor-bookings' ); ?></h2>
        <ul>
            <p><?php /* translators: %s: the literal placeholder "123" */ printf( esc_html__( 'Replace %s with the actual Mentor Post ID.', 'moustafahesham-mentor-bookings' ), '<code>123</code>' ); ?></p>
        </ul>
    </div>
    <?php
}

// Render the Settings Page
function mhmb_render_settings() {
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__( 'Moustafahesham Mentor Bookings - Settings', 'moustafahesham-mentor-bookings' ); ?></h1>
                <form method="post" action="options.php" style="position:relative;">
                    <?php
                    settings_fields('mhmb_settings_group'); // Settings group
                    do_settings_sections('mhmb-settings'); // Settings sections
                    ?>

                    <!-- Floating Save Button -->
                    <div class="mhmb-save-top">
                        <?php submit_button( __( 'Save Changes', 'moustafahesham-mentor-bookings' ) ); ?>
                    </div>
                </form>
    </div>
    <?php
}

// Register Plugin Settings
add_action('admin_init', 'mhmb_register_plugin_settings');
function mhmb_register_plugin_settings() {
    // Register the settings group, with real sanitization for every field.
    register_setting( 'mhmb_settings_group', 'mhmb_settings', array(
        'sanitize_callback' => 'mhmb_sanitize_settings',
    ) );

    // Add Settings Sections
    add_settings_section(
        'mhmb_general_section',  // ID
        '',                      // Leave the title empty
        function() {
            echo '<h2 style="font-weight:bold;">' . esc_html__( 'General Settings', 'moustafahesham-mentor-bookings' ) . '</h2>';
        },
        'mhmb-settings'
    );

    add_settings_section(
        'mhmb_color_section',
        '',
        function() {
            echo '<h2 style="font-weight:bold;">' . esc_html__( 'Color Settings', 'moustafahesham-mentor-bookings' ) . '</h2>';
        },
        'mhmb-settings'
    );

    // Add Settings Fields
    add_settings_field(
        'mhmb_admin_email',
        __( 'Admin Email', 'moustafahesham-mentor-bookings' ),
        'mhmb_admin_email_callback',
        'mhmb-settings',
        'mhmb_general_section'
    );

    add_settings_field(
        'mhmb_timezone',
        __( 'Timezone', 'moustafahesham-mentor-bookings' ),
        'mhmb_timezone_callback',
        'mhmb-settings',
        'mhmb_general_section'
    );

    add_settings_field(
        'mhmb_loggedin',
        __( 'Client Logged In', 'moustafahesham-mentor-bookings' ),
        'mhmb_loggedin_callback',
        'mhmb-settings',
        'mhmb_general_section'
    );

    add_settings_field(
        'mhmb_remove_data_on_uninstall',
        __( 'Remove Data on Uninstall', 'moustafahesham-mentor-bookings' ),
        'mhmb_remove_data_on_uninstall_callback',
        'mhmb-settings',
        'mhmb_general_section'
    );

    add_settings_field(
        'mhmb_primary_color',
        __( 'Primary Plugin Color', 'moustafahesham-mentor-bookings' ),
        'mhmb_primary_color_callback',
        'mhmb-settings',
        'mhmb_color_section'
    );

    add_settings_field(
        'mhmb_secondary_color',
        __( 'Secondary Plugin Color', 'moustafahesham-mentor-bookings' ),
        'mhmb_secondary_color_callback',
        'mhmb-settings',
        'mhmb_color_section'
    );

    add_settings_field(
        'mhmb_light_color',
        __( 'Light Plugin Color', 'moustafahesham-mentor-bookings' ),
        'mhmb_light_color_callback',
        'mhmb-settings',
        'mhmb_color_section'
    );

    add_settings_field(
        'mhmb_lightest_color',
        __( 'Lightest Plugin Color', 'moustafahesham-mentor-bookings' ),
        'mhmb_lightest_color_callback',
        'mhmb-settings',
        'mhmb_color_section'
    );

    add_settings_field(
        'mhmb_dark_color',
        __( 'Dark Plugin Color', 'moustafahesham-mentor-bookings' ),
        'mhmb_dark_color_callback',
        'mhmb-settings',
        'mhmb_color_section'
    );

    add_settings_field(
        'mhmb_darkest_color',
        __( 'Darkest Plugin Color', 'moustafahesham-mentor-bookings' ),
        'mhmb_darkest_color_callback',
        'mhmb-settings',
        'mhmb_color_section'
    );

    add_settings_field(
        'mhmb_currency_symbol',
        __( 'Currency Symbol', 'moustafahesham-mentor-bookings' ),
        'mhmb_currency_symbol_callback',
        'mhmb-settings',
        'mhmb_general_section'
    );

    add_settings_field(
        'mhmb_currency_placement',
        __( 'Currency Placement', 'moustafahesham-mentor-bookings' ),
        'mhmb_currency_placement_callback',
        'mhmb-settings',
        'mhmb_general_section'
    );

    // Email Messages with toggle for Admin/Client/Mentor and different types
    add_settings_section(
        'mhmb_email_messages_section',
        '',
        function() {
            echo '<h2 style="font-weight:bold;">' . esc_html__( 'Email Messages', 'moustafahesham-mentor-bookings' ) . '</h2>';
        },
        'mhmb-settings'
    );

    $message_types = [
        'initial'      => __( 'Initial Booking', 'moustafahesham-mentor-bookings' ),
        'confirmation' => __( 'After Confirmation', 'moustafahesham-mentor-bookings' ),
        'cancellation' => __( 'After Cancellation', 'moustafahesham-mentor-bookings' ),
        'completed'    => __( 'After Completion', 'moustafahesham-mentor-bookings' ),
    ];

    $roles = ['client', 'admin', 'mentor'];

    $role_labels = [
        'client' => __( 'Client', 'moustafahesham-mentor-bookings' ),
        'admin'  => __( 'Admin', 'moustafahesham-mentor-bookings' ),
        'mentor' => __( 'Mentor', 'moustafahesham-mentor-bookings' ),
    ];

    // Default templates
    $default_templates = [
        'client' => [
            'initial' => __( "Hello {client_name},\n\nThanks for booking a session with {mentor_name}.\nFrom: {start_time}\nTo: {end_time}\n({timezone})\n\nWe will contact you once the mentor confirms.\n\nBest regards.", 'moustafahesham-mentor-bookings' ),
            'confirmation' => __( "Hello {client_name},\n\nYour session with {mentor_name} has been confirmed.\nFrom: {start_time}\nTo: {end_time}\n({timezone})\n\nThank you.", 'moustafahesham-mentor-bookings' ),
            'cancellation' => __( "Hello {client_name},\n\nYour booking with {mentor_name} from {start_time} to {end_time} ({timezone}) was cancelled.\n\nPlease feel free to book another slot.\n\nBest regards.", 'moustafahesham-mentor-bookings' ),
            'completed' => __( "Hello {client_name},\n\nYour session with {mentor_name} has been completed.\n\nThank you.", 'moustafahesham-mentor-bookings' ),
        ],
        'admin' => [
            'initial' => __( "Name: {client_name}\nEmail: {client_email}\nPhone: {client_phone}\nFrom: {start_time}\nTo: {end_time}\n({timezone})\nMessage: '{client_message}'", 'moustafahesham-mentor-bookings' ),
            'confirmation' => __( "Name: {client_name}\nEmail: {client_email}\nPhone: {client_phone}\nSession confirmed from: {start_time} to {end_time} ({timezone})", 'moustafahesham-mentor-bookings' ),
            'cancellation' => __( "Name: {client_name}\nEmail: {client_email}\nPhone: {client_phone}\nSession cancelled from: {start_time} to {end_time} ({timezone})", 'moustafahesham-mentor-bookings' ),
            'completed' => __( "Name: {client_name}\nEmail: {client_email}\nPhone: {client_phone}\nSession completed from: {start_time} to {end_time} ({timezone})", 'moustafahesham-mentor-bookings' ),
        ],
        'mentor' => [
            'initial' => __( "Name: {client_name}\nEmail: {client_email}\nPhone: {client_phone}\nFrom: {start_time}\nTo: {end_time}\n({timezone})\nMessage: '{client_message}'", 'moustafahesham-mentor-bookings' ),
            'confirmation' => __( "Name: {client_name}\nEmail: {client_email}\nPhone: {client_phone}\nSession confirmed from: {start_time} to {end_time} ({timezone})", 'moustafahesham-mentor-bookings' ),
            'cancellation' => __( "Name: {client_name}\nEmail: {client_email}\nPhone: {client_phone}\nSession cancelled from: {start_time} to {end_time} ({timezone})", 'moustafahesham-mentor-bookings' ),
            'completed' => __( "Name: {client_name}\nEmail: {client_email}\nPhone: {client_phone}\nSession completed from: {start_time} to {end_time} ({timezone})", 'moustafahesham-mentor-bookings' ),
        ],
    ];


    foreach ($message_types as $type_key => $type_label) {
        $field_id = "mhmb_{$type_key}_messages";

        add_settings_field(
            $field_id,
            esc_html($type_label),
            function() use ($type_key, $type_label, $roles, $role_labels, $default_templates) {

                $options = get_option('mhmb_settings');
                if (!is_array($options)) $options = []; // ensure array

                // Main booking type foldable
                echo '<details class="mhmb-message-group" open style="margin-bottom:15px; border:1px solid #ddd; padding:10px; border-radius:5px;">';

                echo '<summary style="font-weight:bold;font-size:1.1em; cursor:pointer;">' . esc_html( $type_label ) . '</summary>';

                foreach ($roles as $role) {
                    $message_id = "mhmb_{$role}_{$type_key}_message";
                    $enabled_key = $message_id . '_enabled';
                    $enabled = isset($options[$enabled_key]) ? $options[$enabled_key] : 1;
                    $value = isset($options[$message_id]) ? $options[$message_id] : $default_templates[$role][$type_key];

                    $placeholders = ['{client_name}', '{mentor_name}', '{start_time}', '{end_time}', '{timezone}'];
                    if ($type_key === 'initial') $placeholders[] = '{client_message}';

                    // Nested foldable for role (no duplicated title on the left)
                    echo '<details style="margin-left:20px; margin-top:10px; padding-left:0;">';
                    echo '<summary style="cursor:pointer;">' . esc_html($role_labels[$role]) . '</summary>';

                    // Email box + checkbox
                    echo '<div style="margin-top:5px; background:#f9f9f9; padding:8px; border-radius:3px;">';
                    echo '<label style="display:block;">';
                    echo '<input type="checkbox" class="mhmb-toggle-message" data-target="' . esc_attr($message_id) . '" name="mhmb_settings[' . esc_attr($enabled_key) . ']" value="1" ' . checked(1, $enabled, false) . ' /> ' . esc_html__( 'Enable', 'moustafahesham-mentor-bookings' );
                    echo '</label>';
                    echo '<textarea id="' . esc_attr($message_id) . '" name="mhmb_settings[' . esc_attr($message_id) . ']" class="large-text" rows="6" ' . ($enabled ? '' : 'disabled') . '>' . esc_textarea($value) . '</textarea>';
                    echo '<p class="description">' . esc_html__( 'Placeholders:', 'moustafahesham-mentor-bookings' ) . ' ';
                    foreach ($placeholders as $ph) echo '<code>' . esc_html($ph) . '</code> ';
                    echo '</p>';
                    echo '</div>';

                    echo '</details>'; // End role foldable
                }

                echo '</details>'; // End booking type foldable
            },
            'mhmb-settings',
            'mhmb_email_messages_section'
        );
    }
}

// Callback for Admin Email Field
function mhmb_admin_email_callback() {
    $options = get_option('mhmb_settings');
    echo '<input type="email" name="mhmb_settings[mhmb_admin_email]" value="' . esc_attr($options['mhmb_admin_email'] ?? '') . '" class="regular-text" />';
    echo '<p class="description">' . esc_html__( 'Enter the email where you want to receive mentor booking notifications.', 'moustafahesham-mentor-bookings' ) . '</p>';
}

// Callback for Timezone Field
function mhmb_timezone_callback() {
    $options = get_option('mhmb_settings');
    $current = $options['mhmb_timezone'] ?? 'Africa/Cairo';

    echo '<select id="mhmb_timezone" name="mhmb_settings[mhmb_timezone]">';
    echo wp_timezone_choice( $current, get_user_locale() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core function, already escapes its own output
    echo '</select>';
}

// Callback for Logged-in Users Field
function mhmb_loggedin_callback() {
    $options = get_option('mhmb_settings');
    $checked = isset($options['mhmb_loggedin']) && $options['mhmb_loggedin'] ? 'checked' : '';

    echo '<input type="checkbox" id="mhmb_loggedin" name="mhmb_settings[mhmb_loggedin]" value="1" ' . esc_attr($checked) . ' />';
    echo '<p class="description">' . esc_html__( 'Check if you want to allow only logged-in users to book.', 'moustafahesham-mentor-bookings' ) . '</p>';
}

// Callback for the "remove data on uninstall" opt-in
function mhmb_remove_data_on_uninstall_callback() {
    $options = get_option('mhmb_settings');
    $checked = ! empty( $options['mhmb_remove_data_on_uninstall'] ) ? 'checked' : '';

    echo '<input type="checkbox" id="mhmb_remove_data_on_uninstall" name="mhmb_settings[mhmb_remove_data_on_uninstall]" value="1" ' . esc_attr($checked) . ' />';
    echo '<p class="description">' . esc_html__( 'Permanently delete all mentors, bookings, and plugin settings when the plugin is uninstalled. Leave unchecked to keep your data if you reinstall later.', 'moustafahesham-mentor-bookings' ) . '</p>';
}

// Callbacks for Color Fields
function mhmb_primary_color_callback() {
    $options = get_option('mhmb_settings');
    echo '<input type="color" id="mhmb_primary_color" name="mhmb_settings[mhmb_primary_color]" value="' . esc_attr($options['mhmb_primary_color'] ?? '#3D60AC') . '" class="regular-text" />';
    echo '<button type="button" class="mhmb-reset-color" data-target="mhmb_primary_color" data-default="#3D60AC">' . esc_html__( 'Reset', 'moustafahesham-mentor-bookings' ) . '</button>';
}

function mhmb_secondary_color_callback() {
    $options = get_option('mhmb_settings');
    echo '<input type="color" id="mhmb_secondary_color" name="mhmb_settings[mhmb_secondary_color]" value="' . esc_attr($options['mhmb_secondary_color'] ?? '#4D88C7') . '" class="regular-text" />';
    echo '<button type="button" class="mhmb-reset-color" data-target="mhmb_secondary_color" data-default="#4D88C7">' . esc_html__( 'Reset', 'moustafahesham-mentor-bookings' ) . '</button>';
}

function mhmb_light_color_callback() {
    $options = get_option('mhmb_settings');
    echo '<input type="color" id="mhmb_light_color" name="mhmb_settings[mhmb_light_color]" value="' . esc_attr($options['mhmb_light_color'] ?? '#DBEBF2') . '" class="regular-text" />';
    echo '<button type="button" class="mhmb-reset-color" data-target="mhmb_light_color" data-default="#DBEBF2">' . esc_html__( 'Reset', 'moustafahesham-mentor-bookings' ) . '</button>';
}

function mhmb_lightest_color_callback() {
    $options = get_option('mhmb_settings');
    echo '<input type="color" id="mhmb_lightest_color" name="mhmb_settings[mhmb_lightest_color]" value="' . esc_attr($options['mhmb_lightest_color'] ?? '#ffffff') . '" class="regular-text" />';
    echo '<button type="button" class="mhmb-reset-color" data-target="mhmb_lightest_color" data-default="#ffffff">' . esc_html__( 'Reset', 'moustafahesham-mentor-bookings' ) . '</button>';
}

function mhmb_dark_color_callback() {
    $options = get_option('mhmb_settings');
    echo '<input type="color" id="mhmb_dark_color" name="mhmb_settings[mhmb_dark_color]" value="' . esc_attr($options['mhmb_dark_color'] ?? '#4d4d4d') . '" class="regular-text" />';
    echo '<button type="button" class="mhmb-reset-color" data-target="mhmb_dark_color" data-default="#4d4d4d">' . esc_html__( 'Reset', 'moustafahesham-mentor-bookings' ) . '</button>';
}

function mhmb_darkest_color_callback() {
    $options = get_option('mhmb_settings');
    echo '<input type="color" id="mhmb_darkest_color" name="mhmb_settings[mhmb_darkest_color]" value="' . esc_attr($options['mhmb_darkest_color'] ?? '#000000') . '" class="regular-text" />';
    echo '<button type="button" class="mhmb-reset-color" data-target="mhmb_darkest_color" data-default="#000000">' . esc_html__( 'Reset', 'moustafahesham-mentor-bookings' ) . '</button>';
}

// Callback for Currency Symbol
function mhmb_currency_symbol_callback() {
    $options = get_option('mhmb_settings');
    echo '<input type="text" name="mhmb_settings[mhmb_currency_symbol]" value="' . esc_attr($options['mhmb_currency_symbol'] ?? '') . '" class="regular-text" />';
    echo '<p class="description">' . esc_html__( 'Enter the currency symbol', 'moustafahesham-mentor-bookings' ) . '</p>';
}

// Callback for Currency Placement
function mhmb_currency_placement_callback() {
    $options = get_option('mhmb_settings');
    $placement = $options['mhmb_currency_placement'] ?? 'after_space';
    ?>
    <select name="mhmb_settings[mhmb_currency_placement]">
        <option value="before_space" <?php selected($placement, 'before_space'); ?>><?php echo esc_html__( 'Before with space ($ 100)', 'moustafahesham-mentor-bookings' ); ?></option>
        <option value="after_space" <?php selected($placement, 'after_space'); ?>><?php echo esc_html__( 'After with space (100 $)', 'moustafahesham-mentor-bookings' ); ?></option>
        <option value="before_no_space" <?php selected($placement, 'before_no_space'); ?>><?php echo esc_html__( 'Before without space ($100)', 'moustafahesham-mentor-bookings' ); ?></option>
        <option value="after_no_space" <?php selected($placement, 'after_no_space'); ?>><?php echo esc_html__( 'After without space (100$)', 'moustafahesham-mentor-bookings' ); ?></option>
    </select>
    <?php
}

// Sanitization callback for settings — the single source of truth for what gets
// written to the `mhmb_settings` option (wired as register_setting()'s sanitize_callback).
function mhmb_sanitize_settings($input) {
    $sanitized = array();

    if (isset($input['mhmb_admin_email'])) {
        $sanitized['mhmb_admin_email'] = sanitize_email($input['mhmb_admin_email']);
    }

    if (isset($input['mhmb_timezone'])) {
        $sanitized['mhmb_timezone'] = sanitize_text_field($input['mhmb_timezone']);
    }

    $sanitized['mhmb_loggedin'] = isset($input['mhmb_loggedin']) ? 1 : 0;
    $sanitized['mhmb_remove_data_on_uninstall'] = isset($input['mhmb_remove_data_on_uninstall']) ? 1 : 0;

    if (isset($input['mhmb_currency_symbol'])) {
        $sanitized['mhmb_currency_symbol'] = sanitize_text_field($input['mhmb_currency_symbol']);
    }

    if (isset($input['mhmb_currency_placement'])) {
        $valid_placements = array('before_space', 'after_space', 'before_no_space', 'after_no_space');
        $sanitized['mhmb_currency_placement'] = in_array($input['mhmb_currency_placement'], $valid_placements, true)
            ? $input['mhmb_currency_placement']
            : 'after_space';
    }

    // Sanitize color fields
    $color_fields = array('mhmb_primary_color', 'mhmb_secondary_color', 'mhmb_light_color', 'mhmb_lightest_color', 'mhmb_dark_color', 'mhmb_darkest_color');
    foreach ($color_fields as $field) {
        if (isset($input[$field])) {
            $sanitized[$field] = sanitize_hex_color($input[$field]);
        }
    }

    // Sanitize text areas (email messages)
    $textarea_fields = array(
        'mhmb_client_initial_message', 'mhmb_admin_initial_message', 'mhmb_mentor_initial_message',
        'mhmb_client_confirmation_message', 'mhmb_admin_confirmation_message', 'mhmb_mentor_confirmation_message',
        'mhmb_client_cancellation_message', 'mhmb_admin_cancellation_message', 'mhmb_mentor_cancellation_message',
        'mhmb_client_completed_message', 'mhmb_admin_completed_message', 'mhmb_mentor_completed_message'
    );
    foreach ($textarea_fields as $field) {
        if (isset($input[$field])) {
            $sanitized[$field] = sanitize_textarea_field($input[$field]);
        }
    }

    // Sanitize boolean/enabled fields — ensure unchecked boxes are saved as 0
    $roles = array('client', 'admin', 'mentor');
    $types = array('initial', 'confirmation', 'cancellation', 'completed');
    foreach ($roles as $role) {
        foreach ($types as $type) {
            $key = "mhmb_{$role}_{$type}_message_enabled";
            $sanitized[$key] = isset($input[$key]) ? 1 : 0;
        }
    }

    return $sanitized;
}
