<?php

defined('ABSPATH') || exit;
echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html(wp_strip_all_tags($email_heading)) . "\n";
echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";
echo sprintf(esc_html__('Merhaba %s,', 'eafatura-e-arsiv-entegrasyon'), esc_html($order->get_billing_first_name())) . "\n\n";

echo esc_html(strtr(
    (string) get_option('eaee_shipped_email_message', 'Siparişiniz kargoya verildi! Detayları aşağıda görüntüleyebilirsiniz.'),
    ['%%' => '%', '%s' => (string) $order->get_billing_first_name()]
)) . "\n\n";

$tracking_code = $order->get_meta('eafatura_shipping_tracking_code');
if (!empty($tracking_code)) {
    echo "******************* KARGO TAKİP BİLGİLERİ *******************\n";
    $tracking_company = $order->get_meta('eafatura_shipping_company');
    if ($tracking_company) echo "Kargo Firması: " . $tracking_company . "\n";
    echo "Takip Kodu: " . $tracking_code . "\n";
    $url = $order->get_meta('eafatura_shipping_tracking_url');
    if ($url) echo "Takip Linki: " . $url . " \n";
    echo "*************************************************************\n\n";
}
ob_start();
wc_get_template('emails/plain/email-order-details.php', [
    'order' => $order,
    'sent_to_admin' => $sent_to_admin,
    'plain_text' => $plain_text,
    'email' => $email,
]);
echo ob_get_clean();

ob_start();
wc_get_template('emails/plain/email-order-meta.php', [
    'order' => $order,
    'sent_to_admin' => $sent_to_admin,
    'plain_text' => $plain_text,
    'email' => $email,
]);
echo ob_get_clean();

ob_start();
wc_get_template('emails/plain/email-customer-details.php', [
    'order' => $order,
    'sent_to_admin' => $sent_to_admin,
    'plain_text' => $plain_text,
    'email' => $email,
]);
echo ob_get_clean();

echo "\n----------------------------------------\n\n";
echo wp_kses_post(wpautop(wptexturize(apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text')))));
