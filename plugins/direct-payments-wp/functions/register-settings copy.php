
<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly


function digages_register_settingsx() {
    register_setting(
        'digages_direct_payment_settings_group',
        'digages_direct_payments_settings',
        array(
            'sanitize_callback' => 'sanitize_text_field', // Sanitizes single-line text inputs
        )
    );
    register_setting(
        'digages_direct_payment_settings_group',
        'digages_direct_payments_accent_color',
        array(
            'sanitize_callback' => 'sanitize_hex_color', // Sanitizes color inputs
        )
    );
    register_setting(
        'digages_direct_payment_settings_group',
        'digages_direct_payments_cancel_pending',
        array(
            'sanitize_callback' => 'sanitize_text_field',
        )
    );
    register_setting(
        'digages_direct_payment_settings_group',
        'digages_direct_payments_cancel_pending_days',
        array(
            'sanitize_callback' => 'absint', // Ensures the value is an integer
        )
    );
    register_setting(
        'digages_direct_payment_settings_group',
        'digages_direct_payments_currencies',
        array(
            'sanitize_callback' => 'sanitize_text_field',
        )
    );
    register_setting(
        'digages_direct_payment_settings_group',
        'digages_direct_payments_paybutton',
        array(
            'sanitize_callback' => 'sanitize_text_field',
        )
    );
}
add_action('admin_init', 'digages_register_settingsx');


function digages_register_emailsettingsx() {

    register_setting(
        'digages_direct_payment_emailsettings_group',
        'digages_direct_payments_email_from',
        array(
            'sanitize_callback' => 'sanitize_text_field', // Sanitizes single-line text inputs
        )
    );
    register_setting(
        'digages_direct_payment_emailsettings_group',
        'digages_direct_payments_email_address',
        array(
            'sanitize_callback' => 'sanitize_email', // Sanitizes email addresses
        )
    );
    register_setting(
        'digages_direct_payment_emailsettings_group',
        'digages_direct_email_settings',
        array(
            'sanitize_callback' => 'sanitize_textarea_field', // Sanitizes multi-line text
        )
    );
    register_setting(
        'digages_direct_payment_emailsettings_group',
        'digages_direct_payments_business_logo',
        array(
            'sanitize_callback' => 'esc_url_raw', // Sanitizes URLs for logo uploads
        )
    );
    register_setting(
        'digages_direct_payment_emailsettings_group',
        'digages_direct_payments_support_email',
        array(
            'sanitize_callback' => 'sanitize_email', // Sanitizes email addresses
        )
    );
    register_setting(
        'digages_direct_payment_emailsettings_group',
        'digages_direct_payments_footer_text',
        array(
            'sanitize_callback' => 'sanitize_textarea_field', // Sanitizes footer text fields
        )
    );
    register_setting(
        'digages_direct_payment_emailsettings_group',
        'digages_direct_payments_email_accent_color',
        array(
            'sanitize_callback' => 'sanitize_hex_color', // Sanitizes hex color codes
        )
    );
    register_setting(
        'digages_direct_payment_emailsettings_group',
        'digages_direct_payments_link_color',
        array(
            'sanitize_callback' => 'sanitize_hex_color', // Sanitizes hex color codes
        )
    );
}
add_action('admin_init', 'digages_register_emailsettingsx');


?>