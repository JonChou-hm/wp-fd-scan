<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

include_once(plugin_dir_path(__FILE__) . 'emailtemplate.php');

// Send the email to the admin
//$admin_email = get_option('admin_email');  // Get the WordPress admin email
$admin_email = esc_html($record['email']);
//esc_attr(get_option('digages_direct_payments_email_address'));
$sitename= esc_html( get_bloginfo( 'name' ) );
//$admin_email = "tumazfresh@gmail.com";  // Get the WordPress admin email
$admin_subject = 'Receipt from ' . $sitename;
$admin_message = '<p>' . $headerdetails . '</p>'; // nl2br for new lines

// Set the email headers to send HTML
$headers = array('Content-Type: text/html; charset=UTF-8');


    // Attempt to send the email to admin
    $admin_mail_sent = wp_mail($admin_email, $admin_subject, $admin_message, $headers, $attachments);

    if ($admin_mail_sent) { 
        // Email was sent successfully
    } else {
        // Email failed to send 
    }
    ?>