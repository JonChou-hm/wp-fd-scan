<?php
defined("ABSPATH") or exit;

echo esc_html__('Hello', 'relay-affiliate-marketing') . ' {{affiliate_name}}' . "\n\n";

echo esc_html__("We're pleased to inform you that your recent affiliate commission payout has been processed!", 'relay-affiliate-marketing') . "\n\n";

echo esc_html__('Details', 'relay-affiliate-marketing') . ":\n";
echo esc_html__('Amount', 'relay-affiliate-marketing') . ': {{payout_amount}}' . "\n";
echo esc_html__('Processed Date', 'relay-affiliate-marketing') . ': {{payout_date}}' . "\n";
echo esc_html__('Payment Method', 'relay-affiliate-marketing') . ': {{payment_source}}' . "\n";

// Conditionally include coupon code
if (strtolower($email_relay_data['payment_source']) === 'coupon' && !empty($email_relay_data['coupon_code'])) {
	echo esc_html__('Coupon Code', 'relay-affiliate-marketing') . ': {{coupon_code}}' . "\n";
}

echo esc_html__('Additional Notes', 'relay-affiliate-marketing') . ': {{payout_affiliate_notes}}' . "\n\n";

echo esc_html__("If you have any questions about your payout or if there's anything else we can help you with, please don't hesitate to reach out.", 'relay-affiliate-marketing') . "\n\n";

echo esc_html__("Thank you for your continued partnership. We're excited about what we can achieve together!", 'relay-affiliate-marketing') . "\n\n";

echo esc_html__('Best regards', 'relay-affiliate-marketing') . ",\n";
echo esc_html__('Team', 'relay-affiliate-marketing') . ' {{store_name}}' . "\n";
