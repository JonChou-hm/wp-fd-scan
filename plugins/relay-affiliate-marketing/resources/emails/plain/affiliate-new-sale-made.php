<?php
defined("ABSPATH") or exit;

echo esc_html__("🎉 Great News! A Sale Has Been Made Through Your Referral", 'relay-affiliate-marketing') . "\n\n";

echo esc_html__("A new sale has been successfully made using your referral link! Here are the details:", 'relay-affiliate-marketing') . "\n\n";

echo esc_html__("Order Id", 'relay-affiliate-marketing') . ': {{order_id}}' . "\n";
echo esc_html__("Sale Amount", 'relay-affiliate-marketing') . ': {{order_amount}}' . "\n";
echo esc_html__("Customer Name", 'relay-affiliate-marketing') . ': {{customer_name}}' . "\n";
echo esc_html__("Customer Email", 'relay-affiliate-marketing') . ': {{customer_email}}' . "\n\n";

echo esc_html__("Keep up the amazing work and continue sharing your referral link to maximize your earnings.", 'relay-affiliate-marketing') . "\n\n";

echo esc_html__("View Your Dashboard", 'relay-affiliate-marketing') . ': {{affiliate_dashboard}}' . "\n\n";

echo esc_html__("Best regards,", 'relay-affiliate-marketing') . "\n";
echo '{{store_name}}' . "\n";
