<?php

/**
 *  Manuel Processes
 */

if (!defined('ABSPATH')) {
    exit;
}

$transient_name_prefix = 'eaee_admin_notice_';
$transient_success_name = $transient_name_prefix . 'success';
$transient_error_name = $transient_name_prefix . 'error';

$success_message = get_transient($transient_success_name);
$error_message = get_transient($transient_error_name);
$shipping_is_enabled = eaee_has_shipping_settings();

if ($success_message) {
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($success_message) . '</p></div>';
    delete_transient($transient_success_name);
}
if ($error_message) {
    echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($error_message) . '</p></div>';
    delete_transient($transient_error_name);
}



?>

<div id="eaee-manual-invoice-kargo-app" class="eaee-wrap">

    <div class="ea-header">
        <div class="ea-header-left">
            <img src="<?php echo esc_url(EAEE_URL . 'assets/admin/images/ea1x_logo.png'); ?>" alt="Eafatura" class="ea-logo" />
            <div class="ea-title-group">
                <h1><?php esc_html_e('Manuel Fatura & Kargo', 'eafatura-e-arsiv-entegrasyon'); ?></h1>
                <p><?php esc_html_e('Siparişleriniz için manuel fatura ve kargo barkodu oluşturun.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
            </div>
        </div>
    </div>

    <div id="eaee-dynamic-notice-area">

    </div>

    <div class="ea-main-content">
        <div class="ea-card">
            <div class="ea-card-header">
                <h2><?php esc_html_e('İşlem Seçin', 'eafatura-e-arsiv-entegrasyon'); ?></h2>
                <p><?php esc_html_e('Aşağıdaki seçeneklerden birini kullanarak fatura veya kargo barkodu oluşturabilirsiniz.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
            </div>
            <div class="ea-card-body">

                <div class="eaee-accordion">
                    <div class="eaee-accordion-header" id="invoiceAccordionHeader">
                        <h3><span class="dashicons dashicons-media-text"></span> <?php esc_html_e('Manuel Fatura Oluştur', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                        <span class="dashicons dashicons-arrow-down-alt2"></span>
                    </div>
                    <div class="eaee-accordion-content" id="invoiceAccordionContent">
                        <p><?php esc_html_e('Belirli bir WooCommerce siparişi için e-fatura/e-arşiv fatura oluşturur.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" class="eaee-action-form" data-type="invoice">
                            <input type="hidden" name="action" value="eaee_manual_create_invoice">
                            <?php wp_nonce_field('eaee_manual_invoice_kargo_action', 'nonce'); ?>

                            <table class="form-table">
                                <tbody>
                                    <tr>
                                        <th scope="row">
                                            <label for="eaee_invoice_order_id"><?php esc_html_e('Sipariş Seç', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                        </th>
                                        <td>
                                            <select
                                                class="wc-order-search eaee-select2"
                                                name="order_id"
                                                id="eaee_invoice_order_id"
                                                data-placeholder="<?php esc_attr_e('Sipariş ID, e-posta veya müşteri adı ile arayın…', 'eafatura-e-arsiv-entegrasyon'); ?>"
                                                data-allow_clear="true"
                                                data-action="eaee_search_orders"
                                                style="width: 100%;"
                                                required>
                                            </select>
                                            <p class="description"><?php esc_html_e('Fatura oluşturmak istediğiniz siparişi arayıp seçin.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <p class="submit">
                                <button type="submit" class="button button-primary eaee-action-button" disabled data-original-text="<?php esc_attr_e('Faturayı Oluştur', 'eafatura-e-arsiv-entegrasyon'); ?>">
                                    <span class="dashicons dashicons-media-text"></span>
                                    <?php esc_html_e('Faturayı Oluştur', 'eafatura-e-arsiv-entegrasyon'); ?>
                                </button>
                            </p>
                        </form>
                    </div>
                </div>

                <div class="eaee-accordion"
                    <?php echo !$shipping_is_enabled
                        ? 'onclick="alert(\'Herhangi bir kargo entegrasyonunuz gözükmüyor.\');"'
                        : ''; ?>>
                    <div class="eaee-accordion-header" id="shippingAccordionHeader">
                        <h3><span class="dashicons dashicons-image-rotate"></span> <?php esc_html_e('Manuel Kargo Barkodu Oluştur', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                        <span class="dashicons dashicons-arrow-down-alt2"></span>
                    </div>
                    <?php if ($shipping_is_enabled): ?>
                        <div class="eaee-accordion-content" id="shippingAccordionContent">
                            <p><?php esc_html_e('Belirli bir WooCommerce siparişi için kargo barkodu oluşturur ve kargo firmasına gönderir.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                            <form method="post"
                                action="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                                class="eaee-action-form"
                                data-type="invoice"> <input type="hidden" name="action" value="eaee_manual_create_shipping_label">
                                <?php wp_nonce_field('eaee_manual_invoice_kargo_action', 'nonce'); ?>

                                <table class="form-table">
                                    <tbody>
                                        <tr>
                                            <th scope="row">
                                                <label for="eaee_shipping_order_id"><?php esc_html_e('Sipariş Seç', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                            </th>
                                            <td>
                                                <select
                                                    class="wc-order-search eaee-select2"
                                                    name="order_id"
                                                    id="eaee_shipping_order_id"
                                                    data-placeholder="<?php esc_attr_e('Sipariş ID, e-posta veya müşteri adı ile arayın…', 'eafatura-e-arsiv-entegrasyon'); ?>"
                                                    data-allow_clear="true"
                                                    data-action="eaee_search_orders"
                                                    style="width: 100%;"
                                                    required>
                                                </select>
                                                <p class="description"><?php esc_html_e('Kargo barkodu oluşturmak istediğiniz siparişi arayıp seçin.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                            </td>
                                        </tr>
                                        <?php if (\EAEE\Services\ShippingCarriers::needsChoice()) :
                                            $eaee_carriers = \EAEE\Services\ShippingCarriers::available();
                                            $eaee_default_carrier = \EAEE\Services\ShippingCarriers::defaultCode();
                                        ?>
                                            <tr>
                                                <th scope="row">
                                                    <label for="eaee_shipping_company"><?php esc_html_e('Kargo Firması', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                </th>
                                                <td>
                                                    <select name="company" id="eaee_shipping_company" style="min-width: 220px;">
                                                        <?php foreach ($eaee_carriers as $eaee_carrier) : ?>
                                                            <option value="<?php echo esc_attr($eaee_carrier['code']); ?>" <?php selected($eaee_default_carrier, $eaee_carrier['code']); ?>>
                                                                <?php echo esc_html($eaee_carrier['label']); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <p class="description"><?php esc_html_e('Barkod seçtiğiniz firmayla oluşturulur. Müşterinin ödeme ekranında seçtiği kargo yöntemini sipariş detayından kontrol edebilirsiniz.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                                <p class="submit">
                                    <button type="submit" class="button button-primary eaee-action-button" disabled data-original-text="<?php esc_attr_e('Kargo Barkodunu Oluştur', 'eafatura-e-arsiv-entegrasyon'); ?>">
                                        <span class="dashicons dashicons-image-rotate"></span>
                                        <?php esc_html_e('Kargo Barkodunu Oluştur', 'eafatura-e-arsiv-entegrasyon'); ?>
                                    </button>
                                </p>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </div>
</div>