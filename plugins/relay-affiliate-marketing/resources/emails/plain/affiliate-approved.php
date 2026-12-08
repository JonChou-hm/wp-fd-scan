<?php
defined("ABSPATH") or exit;

echo esc_html__("Congratulations! Your Affiliate Application Has Been Approved", 'relay-affiliate-marketing') . "\n\n";

echo esc_html__("Hey {{affiliate_name}}", 'relay-affiliate-marketing') . ",\n\n";

echo esc_html__("Good news - your affiliate application is approved! Let's make this quick", 'relay-affiliate-marketing') . ":\n\n";

echo esc_html__("Dashboard", 'relay-affiliate-marketing') . ": ";
echo esc_html__("Check your", 'relay-affiliate-marketing') . " ";
echo esc_html__('Affiliate Dashboard', 'relay-affiliate-marketing') . " ({{affiliate_dashboard}}) ";
echo esc_html__('for links and earnings', 'relay-affiliate-marketing') . ".\n\n";

echo esc_html__("Earnings", 'relay-affiliate-marketing') . ": ";
echo esc_html__("See your commission details at your ", 'relay-affiliate-marketing');
echo esc_html__('Affiliate Dashboard', 'relay-affiliate-marketing') . " ({{affiliate_dashboard}})\n\n";

echo esc_html__('Questions', 'relay-affiliate-marketing') . "?: ";
echo esc_html__("Just reply to this email. We're here to help", 'relay-affiliate-marketing') . "\n\n";

echo esc_html__("Excited to see what we'll achieve together! Welcome aboard!", 'relay-affiliate-marketing') . "\n\n";

echo esc_attr__('Cheers', 'relay-affiliate-marketing') . ",\n";
echo esc_attr__('Team', 'relay-affiliate-marketing') . " {{store_name}}\n";
