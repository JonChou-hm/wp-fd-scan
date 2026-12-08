<?php
if (!defined('ABSPATH')) exit;

$order_id = isset($_GET['order_id']) ? absint(wp_unslash($_GET['order_id'])) : 0;
$nonce    = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

if (empty($order_id) || !wp_verify_nonce($nonce, 'kargo_barkodu_nonce') || !current_user_can('manage_woocommerce')) {
    wp_die(esc_html__('Geçersiz istek veya yetkisiz erişim.', 'eafatura-e-arsiv-entegrasyon'));
}
$order = wc_get_order($order_id);
if (!$order) wp_die(esc_html__('Sipariş bulunamadı.', 'eafatura-e-arsiv-entegrasyon'));

$barcode_data     = trim((string)$order->get_meta('eafatura_shipping_barcode'));
$shipping_company = (string)($order->get_meta('eafatura_shipping_company') ?: 'Kargo Firması');
if (!$barcode_data) wp_die(esc_html__('Bu sipariş için kargo barkodu bulunamadı.', 'eafatura-e-arsiv-entegrasyon'));

$cod_amount = (string)$order->get_meta('eafatura_shipping_cod_amount');
$cod_type   = (string)$order->get_meta('eafatura_shipping_cod_type');
// İkincil çıkış şubesiyle oluşturulan barkodlarda şube adı (Ana Şube'de ve eski barkodlarda boş).
$branch_name = trim((string)$order->get_meta('eafatura_shipping_branch_name'));
$tahsilat   = (stripos($shipping_company, 'tahsilat') !== false);

$logo = '';
if (stripos($shipping_company, 'yurt') !== false) $logo = EAEE_URL . 'assets/admin/images/shipping/yurtici.png';
elseif (stripos($shipping_company, 'mng') !== false) $logo = EAEE_URL . 'assets/admin/images/shipping/dhl.png';
elseif (stripos($shipping_company, 'dhl') !== false) $logo = EAEE_URL . 'assets/admin/images/shipping/dhl.png';
elseif (stripos($shipping_company, 'aras') !== false) $logo = EAEE_URL . 'assets/admin/images/shipping/aras.png';

$sender_name = get_bloginfo('name');
$sender_url  = esc_url_raw(get_site_url());

$ship_from_billing = trim((string) $order->get_shipping_address_1()) === ''
    && trim((string) $order->get_billing_address_1()) !== '';

$recipient_name = trim((string) $order->get_formatted_shipping_full_name());
if ($recipient_name === '') {
    $recipient_name = trim((string) $order->get_formatted_billing_full_name());
}

if ($ship_from_billing) {
    $recipient_address_1    = (string) $order->get_billing_address_1();
    $recipient_address_2    = (string) $order->get_billing_address_2();
    $recipient_city         = (string) $order->get_billing_city();
    $recipient_state        = (string) $order->get_billing_state();
    $recipient_postcode     = (string) $order->get_billing_postcode();
    $recipient_country_code = (string) $order->get_billing_country();
} else {
    $recipient_address_1    = (string) $order->get_shipping_address_1();
    $recipient_address_2    = (string) $order->get_shipping_address_2();
    $recipient_city         = (string) $order->get_shipping_city();
    $recipient_state        = (string) $order->get_shipping_state();
    $recipient_postcode     = (string) $order->get_shipping_postcode();
    $recipient_country_code = (string) $order->get_shipping_country();
}

$recipient_phone = method_exists($order, 'get_shipping_phone') ? trim((string) $order->get_shipping_phone()) : '';
if ($recipient_phone === '') {
    $recipient_phone = trim((string) $order->get_billing_phone());
}

$recipient_address_lines = trim(implode(' ', array_filter([$recipient_address_1, $recipient_address_2])));
$recipient_city_state_post = trim(implode(' / ', array_filter([$recipient_city, eaee_woo_state_function($recipient_state), $recipient_postcode])));

$countries = WC()->countries->get_countries();
$recipient_country_name = (!empty($recipient_country_code) && isset($countries[$recipient_country_code])) ? $countries[$recipient_country_code] : '';

$order_date = wc_format_datetime($order->get_date_created(), 'Y-m-d H:i');
$order_no   = $order->get_order_number();

// ARAS: tek parçalık örnek (gerekirse çoğalt)
$pieces = [];
if (stripos($shipping_company, 'aras') !== false) {
    $pieces[] = $barcode_data . '01';
}
?>
<div class="eaee-toolbar">
    <button class="eaee-btn" data-action="print" type="button"><?php esc_html_e('Yazdır', 'eafatura-e-arsiv-entegrasyon'); ?></button>
</div>

<main class="sheet">
    <section class="label" aria-label="<?php echo esc_attr($shipping_company . ' etiketi'); ?>">
        <div class="row">
            <?php if ($logo): ?><img class="logo" src="<?php echo esc_url($logo); ?>" alt="logo"><?php endif; ?>
            <div class="title"><?php echo esc_html($shipping_company); ?></div>
        </div>

        <?php if ($tahsilat || ($cod_amount && $cod_type)): ?>
            <div class="row badges">
                <?php if ($tahsilat): ?><span class="chip chip-warn"><?php esc_html_e('TAHSİLATLI', 'eafatura-e-arsiv-entegrasyon'); ?></span><?php endif; ?>
                <?php if ($cod_amount && $cod_type): ?>
                    <span class="chip"><?php printf(esc_html__('Ödeme: %1$s • %2$s', 'eafatura-e-arsiv-entegrasyon'), esc_html($cod_type), esc_html($cod_amount)); ?></span>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="h"><?php esc_html_e('Gönderici', 'eafatura-e-arsiv-entegrasyon'); ?></div>
            <div class="b">
                <div class="strong"><?php echo esc_html($sender_name); ?></div>
                <div class="muted"><?php echo esc_html($sender_url); ?></div>
                <?php if ($branch_name !== ''): ?>
                    <div><strong><?php esc_html_e('Çıkış Şubesi', 'eafatura-e-arsiv-entegrasyon'); ?>:</strong> <?php echo esc_html($branch_name); ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="h"><?php esc_html_e('Alıcı', 'eafatura-e-arsiv-entegrasyon'); ?></div>
            <div class="b">
                <div class="strong"><?php echo esc_html($recipient_name); ?></div>
                <?php if ($recipient_address_lines): ?><div><?php echo esc_html($recipient_address_lines); ?></div><?php endif; ?>
                <?php if ($recipient_city_state_post): ?><div><?php echo esc_html($recipient_city_state_post); ?></div><?php endif; ?>
                <?php if ($recipient_country_name): ?><div><?php echo esc_html($recipient_country_name); ?></div><?php endif; ?>
                <?php if ($recipient_phone): ?><div class="muted"><small><?php esc_html_e('Tel:', 'eafatura-e-arsiv-entegrasyon'); ?> <?php echo esc_html($recipient_phone); ?></small></div><?php endif; ?>
            </div>
        </div>

        <div class="meta">
            <span><strong><?php esc_html_e('Sipariş No', 'eafatura-e-arsiv-entegrasyon'); ?>:</strong> #<?php echo esc_html($order_no); ?></span>
            <span class="muted"><?php esc_html_e('Oluşturma', 'eafatura-e-arsiv-entegrasyon'); ?>: <?php echo esc_html($order_date); ?></span>
        </div>

        <div class="barcode">
            <svg class="bc" data-value="<?php echo esc_attr($barcode_data); ?>" role="img" aria-label="<?php echo esc_attr($barcode_data); ?>"></svg>
            <div class="bc-text"><?php echo esc_html($barcode_data); ?></div>
        </div>

        <?php if ($pieces): ?>
            <div class="pieces">
                <?php foreach ($pieces as $p): ?>
                    <div class="piece">
                        <svg class="bc" data-value="<?php echo esc_attr($p); ?>" role="img" aria-label="<?php echo esc_attr($p); ?>"></svg>
                        <div class="bc-text"><?php echo esc_html($p); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="footer">
            <span class="badge"><?php echo esc_html($shipping_company); ?></span>
            <span class="note"><?php esc_html_e('Teslimatta kimlik ibrazı gerekebilir.', 'eafatura-e-arsiv-entegrasyon'); ?></span>
        </div>
    </section>
</main>