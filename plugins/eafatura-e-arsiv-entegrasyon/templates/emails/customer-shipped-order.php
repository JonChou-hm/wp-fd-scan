<?php

defined('ABSPATH') || exit;
do_action('woocommerce_email_header', $email_heading, $email); ?>

<p style="font-size: 16px; color: #333; margin-bottom: 10px;"><?php printf(esc_html__('Merhaba %s,', 'eafatura-e-arsiv-entegrasyon'), esc_html($order->get_billing_first_name())); ?></p>

<?php
$eaee_shipped_message = strtr(
    (string) get_option('eaee_shipped_email_message', 'Siparişiniz kargoya verildi! Detayları aşağıda görüntüleyebilirsiniz.'),
    ['%%' => '%', '%s' => (string) $order->get_billing_first_name()]
);
?>
<p style="font-size: 14px; color: #555; margin-bottom: 20px;"><?php echo esc_html($eaee_shipped_message); ?></p>

<?php
$tracking_code = $order->get_meta('eafatura_shipping_tracking_code');
if (!empty($tracking_code)) {
    $tracking_company = $order->get_meta('eafatura_shipping_company');
    $tracking_url = $order->get_meta('eafatura_shipping_tracking_url');
?>
    <div style="margin: 20px 0; padding: 20px; background-color: #ffffff; border: 1px solid #e0e0e0; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); max-width: 600px;">
        <h3 style="font-size: 18px; color: #007bff; margin: 0 0 15px 0; border-bottom: 1px solid #eee; padding-bottom: 10px;">Kargo Takip Bilgileri</h3>
        <table style="width: 100%; border-collapse: collapse; font-size: 14px; color: #555;">
            <?php if ($tracking_company): ?>
                <tr>
                    <td style="padding: 8px 0; font-weight: bold; width: 150px;">Kargo Firması:</td>
                    <td style="padding: 8px 0;"><?php echo esc_html($tracking_company); ?></td>
                </tr>
            <?php endif; ?>
            <tr>
                <td style="padding: 8px 0; font-weight: bold; width: 150px;">Takip Kodu:</td>
                <td style="padding: 8px 0;">
                    <span style="background-color: #f0f0f0; padding: 4px 8px; border-radius: 4px; font-family: monospace;"><?php echo esc_html($tracking_code); ?></span>
                </td>
            </tr>
        </table>
        <?php if ($tracking_url): ?>
            <a href="<?php echo esc_url($tracking_url); ?>" target="_blank" style="display: inline-block; margin-top: 15px; background-color: #007bff; color: #ffffff; text-decoration: none; padding: 10px 20px; border-radius: 5px; font-weight: bold; transition: background-color 0.3s;">Kargom Nerede?</a>
        <?php endif; ?>
    </div>
<?php
}
?>

<?php
wc_get_template('emails/email-order-details.php', [
    'order' => $order,
    'sent_to_admin' => $sent_to_admin,
    'plain_text' => $plain_text,
    'email' => $email,
]);
wc_get_template('emails/email-order-meta.php', [
    'order' => $order,
    'sent_to_admin' => $sent_to_admin,
    'plain_text' => $plain_text,
    'email' => $email,
]);
wc_get_template('emails/email-customer-details.php', [
    'order' => $order,
    'sent_to_admin' => $sent_to_admin,
    'plain_text' => $plain_text,
    'email' => $email,
]);

echo wp_kses_post(wpautop(wptexturize($additional_content)));
?>

<?php do_action('woocommerce_email_footer', $email); ?>