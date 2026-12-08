<?php
defined("ABSPATH") or exit;

echo "Hi,\n\n";

echo esc_html__("Great news! You've just received a new affiliate application for your Affiliate Program", 'relay-affiliate-marketing') . ".\n\n";

echo esc_html__('Affiliate Details', 'relay-affiliate-marketing') . ":\n";
echo esc_html__("Applicant's Name", 'relay-affiliate-marketing') . ": {{affiliate_name}}\n";
echo esc_html__("Applicant's Email", 'relay-affiliate-marketing') . ": {{affiliate_email}}\n\n";

echo esc_html__("To review the application and see more details, please head over to your affiliate dashboard. You can make a decision on whether to approve or decline the application directly from there.", 'relay-affiliate-marketing') . "\n\n";

echo esc_html__("Access Dashboard", 'relay-affiliate-marketing') . ": {{admin_dashboard}}\n\n";

echo esc_html__("Best regards", 'relay-affiliate-marketing') . ",\n";
echo "{{store_name}}\n";
