<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

function digages_direct_email_default_settings() {
    // Define default settings
    $default_email_settings = [
        'email_notifications', // Enable email notifications 
        'enable_reciepts' // Enable customer receipts
    ];

    $adminemailad = sanitize_email(get_option('admin_email'));
    $sitenameo = esc_html(get_bloginfo('name')); 
    $footertext = '© '. $sitenameo .' - Powered by <a href="https://digages.com/direct-payments-wp">Direct Payments WP</a>';

    // Save default options to the database
    update_option('digages_direct_email_settings', $default_email_settings);
    
    // Set other defaults (e.g., From Name, From Address, etc.)
    update_option('digages_direct_payments_email_from', $sitenameo);
    update_option('digages_direct_payments_email_address', $adminemailad);
    update_option('digages_direct_email_notifications_id', $adminemailad);
    update_option('digages_direct_payments_business_logo', '');
    update_option('digages_direct_payments_support_email', $adminemailad);
    update_option('digages_direct_payments_footer_text', $footertext);
    update_option('digages_direct_payments_email_accent_color', '#222222');
    update_option('digages_direct_payments_link_color', '#222222');
}
?>
