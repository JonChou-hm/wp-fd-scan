<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly


function digages_register_settingsx() { 
    register_setting(
        'digages_direct_payment_settings_group',
        'digages_direct_payments_settings',
        array(
            'sanitize_callback' => function($input) {
                if (empty($input)) {
                    return array();
                }
                
                // If input is serialized, unserialize it
                $data = is_serialized($input) ? unserialize($input) : $input;
                
                // Convert to array if not already
                $data = (array) $data;
                
                // Sanitize each value
                return array_map('sanitize_text_field', $data);
            }
        )
    );

    
    register_setting(
        'digages_direct_payment_settings_group',
        'digages_direct_payments_telegram_id',
        array(
            'sanitize_callback' => 'sanitize_text_field',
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

/**
 * When the default currency (digages_direct_payments_currencies) is changed:
 * 1. Ensure the new default is in digages_dp_fiat_currencies.
 * 2. Update any forms that were using the old default currency to the new one.
 */
function digages_dp_on_default_currency_changed( $old_currency, $new_currency ) {
    if ( $old_currency === $new_currency ) {
        return;
    }

    // 1. Sync digages_dp_fiat_currencies: add new default if missing
    $fiat_currencies = get_option( 'digages_dp_fiat_currencies', array() );
    if ( ! is_array( $fiat_currencies ) ) {
        $fiat_currencies = array();
    }
    // Ensure new default is first in the list
    $fiat_currencies = array_diff( $fiat_currencies, array( $new_currency ) );
    array_unshift( $fiat_currencies, $new_currency );
    update_option( 'digages_dp_fiat_currencies', array_values( $fiat_currencies ) );

    // 2. Update all forms that used the old default currency to the new default currency
    $forms = get_option( 'digages_dp_saved_forms', array() );
    if ( is_array( $forms ) && ! empty( $forms ) ) {
        $updated = false;
        foreach ( $forms as $form_id => &$form ) {
            if ( isset( $form['fields']['currency'] ) && $form['fields']['currency'] === $old_currency ) {
                $form['fields']['currency'] = $new_currency;
                $updated = true;
            }
        }
        unset( $form );
        if ( $updated ) {
            update_option( 'digages_dp_saved_forms', $forms );
        }
    }
}
add_action( 'update_option_digages_direct_payments_currencies', 'digages_dp_on_default_currency_changed', 10, 2 );


function digages_register_emailsettingsx() {
    $digages_sanitize_email_list = function($input) {
        $emails = array_map('trim', explode(',', sanitize_text_field($input)));
        $emails = array_filter(array_map('sanitize_email', $emails), 'is_email');
        return implode(',', $emails);
    };
    $digages_sanitize_settings_array = function($input) {
        if (empty($input)) {
            return array();
        }

        return array_map('sanitize_text_field', (array) $input);
    };
    $digages_sanitize_business_logo = function($input) {
        $url = esc_url_raw($input);
        if (empty($url)) {
            return '';
        }

        $path = parse_url($url, PHP_URL_PATH);
        $extension = $path ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : '';

        if (!in_array($extension, array('jpg', 'jpeg', 'png'), true)) {
            return '';
        }

        return $url;
    };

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
        'digages_direct_email_notifications_id',
        array(
            'sanitize_callback' => $digages_sanitize_email_list,
        )
    );
    register_setting(
        'digages_direct_payment_emailsettings_group',
        'digages_direct_email_settings',
        array(
            'sanitize_callback' => $digages_sanitize_settings_array,
        )
    );
    register_setting(
        'digages_direct_payment_emailsettings_group',
        'digages_direct_payments_business_logo',
        array(
            'sanitize_callback' => $digages_sanitize_business_logo,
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
