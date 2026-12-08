<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

include_once(plugin_dir_path(__FILE__) . 'emailtemplate.php');

// Define the email "From" address
add_filter('wp_mail_from', function($email) {
    return esc_html(get_option('digages_direct_payments_email_address')); // Replace with your desired email address
});

// Define the email "From" name
add_filter('wp_mail_from_name', function($name) {
    return esc_html(get_option('digages_direct_payments_email_from')); // Replace with your desired name
});

// Send the email to the admin
$admin_email = esc_html($record['email']); // Use sanitized admin email
$sitename = esc_html(get_bloginfo('name'));
$admin_subject = 'Receipt from ' . $sitename;
$admin_message = '<p>' . $headerdetails . '</p>'; // nl2br for new lines

// Set the email headers to send HTML content
$headers = array('Content-Type: text/html; charset=UTF-8');

// Attempt to send the email to admin
$admin_mail_sent = wp_mail($admin_email, $admin_subject, $admin_message, $headers, $attachments);

// Log the result for debugging
if ($admin_mail_sent) {
} else {
}

// Remove the custom filters to avoid affecting other emails
remove_filter('wp_mail_from', 'custom_mail_from');
remove_filter('wp_mail_from_name', 'custom_mail_from_name');
?>