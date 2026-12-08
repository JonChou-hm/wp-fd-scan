<?php
defined("ABSPATH") or exit;

echo esc_html__('Hey', 'relay-affiliate-marketing') . ' {{affiliate_name}}' . "\n\n";

echo esc_html__("Hope this message finds you well. We've got some exciting news for you - you've just earned a commission!", 'relay-affiliate-marketing') . "\n\n";

echo esc_attr__('Commission', 'relay-affiliate-marketing') . ': {{commission_amount}}' . "\n";
echo esc_attr__('Order Id', 'relay-affiliate-marketing') . ': #{{woo_order_id}}' . "\n";
echo esc_attr__('Sale Date', 'relay-affiliate-marketing') . ': {{sale_date}}' . "\n\n";

echo esc_html__("See more details at", 'relay-affiliate-marketing') . ': {{affiliate_dashboard}}' . "\n\n";

echo esc_html__("Your hard work is paying off, and we couldn't be happier to share this success with you. Your commission will be processed and paid out according to our payment schedule, so keep an eye on your account", 'relay-affiliate-marketing') . "\n\n";

echo esc_html__("Looking forward to celebrating more wins together. Keep up the fantastic work!", 'relay-affiliate-marketing') . "\n\n";

if (isset($commission_type) && $commission_type === 'bonus') {
	echo esc_attr__('This commission has been awarded as a special bonus for this order, recognizing additional criteria or performance achievements', 'relay-affiliate-marketing') . "\n\n";
}

echo esc_attr__('Cheers', 'relay-affiliate-marketing') . ",\n";
echo esc_attr__('Team', 'relay-affiliate-marketing') . "\n";
echo '{{store_name}}' . "\n";
