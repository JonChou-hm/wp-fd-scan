<?php
/**
 * ReordeRe Lite subscription email (plain text). Override: yourtheme/woocommerce/emails/plain/rorder-lite-subscription-email.php.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

echo '= ' . esc_html(wp_strip_all_tags($email_heading)) . " =\n\n";

echo esc_html(wp_strip_all_tags(wptexturize($body))) . "\n\n";

if ($details) {
    echo "----------------------------------------\n";
    foreach ($details as $label => $value) {
        echo esc_html(wp_strip_all_tags($label . ': ' . $value)) . "\n";
    }
    echo "----------------------------------------\n\n";
}

if ($button) {
    echo esc_html($button['text']) . ': ' . esc_url_raw($button['url']) . "\n\n";
}

if ($additional_content) {
    echo esc_html(wp_strip_all_tags(wptexturize($additional_content))) . "\n\n";
}

echo wp_kses_post(apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text')));
