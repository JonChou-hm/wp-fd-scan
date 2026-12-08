<?php
defined("ABSPATH") or exit;

echo esc_html__("Fantastic news! An affiliate sale has just been made on your store.", 'relay-affiliate-marketing') . "\n\n";

echo esc_html__("Sale Highlights", 'relay-affiliate-marketing') . ":\n";
echo esc_html__("Here are some details", 'relay-affiliate-marketing') . ":\n\n";

echo esc_attr__("Sale Amount", 'relay-affiliate-marketing') . ": {{order_amount}}\n";
echo esc_attr__("Affiliate", 'relay-affiliate-marketing') . ": {{affiliate_name}}\n\n";

echo esc_html__(
	     "This sale not only boosts your revenue but also strengthens your affiliate partnerships. To see more details and track all affiliate sales, check your dashboard.",
	     'relay-affiliate-marketing'
     ) . "\n\n";

echo esc_attr__("View Dashboard", 'relay-affiliate-marketing') . ": {{affiliate_dashboard}} (" .
     esc_attr__("to the", 'relay-affiliate-marketing') . " {{store_name}})\n\n";

echo esc_attr__("Best regards", 'relay-affiliate-marketing') . ",\n";
echo "{{store_name}}\n";
