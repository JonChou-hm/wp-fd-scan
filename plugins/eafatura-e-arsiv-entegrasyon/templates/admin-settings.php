<?php

namespace EAEE\Admin;

use EAEE\Repository\Options;
use WP_Error;

if (!defined('ABSPATH')) exit;

// Bağlantı Eafatura.com panelinden kaldırılmış olabilir: önbellek 15 dakikadan eskiyse ya da "kaldırılmış" işareti varsa sayfa açılırken bir kez
// sorulur (Http yanıta göre işareti koyar/kaldırır). Böylece panelden kaldırma da yeniden bağlama da sayfa yenilenince görünür.
$last_updated = get_transient('eaee_last_api_update_time');
$fresh = (Options::linkRemoved() || !$last_updated || (time() - (int) $last_updated) > 15 * MINUTE_IN_SECONDS)
    ? Options::refreshCustomerData()
    : null;
$link_removed = Options::linkRemoved();
$customer = is_array($fresh) ? $fresh : ($link_removed ? [] : Options::getCustomerData());
$last_updated = get_transient('eaee_last_api_update_time');
$woo_keys_revoked = Options::get('eaee_woo_keys_revoked', 'no') === 'yes';
$is_integrated = isset($customer['integration_status']) && $customer['integration_status'] === true && !$woo_keys_revoked && !$link_removed;

$selected_shipping_company = isset($customer['selected_shipping_company']) ? trim((string) $customer['selected_shipping_company']) : '';
$shipping_enabled_flag = !in_array($selected_shipping_company, ['', '-'], true);
$selected_shipping_company_key = '';

if ($selected_shipping_company !== '') {
    $shipping_company_normalized = function_exists('mb_strtolower')
        ? mb_strtolower($selected_shipping_company, 'UTF-8')
        : strtolower($selected_shipping_company);

    if (strpos($shipping_company_normalized, 'mng') !== false) {
        $selected_shipping_company_key = 'mng';
    } elseif (strpos($shipping_company_normalized, 'aras') !== false) {
        $selected_shipping_company_key = 'aras';
    } elseif (strpos($shipping_company_normalized, 'yurti') !== false) {
        $selected_shipping_company_key = 'yurtici';
    }
}

$show_shipping_stats = ($shipping_enabled_flag);
$grid_class = $show_shipping_stats ? '' : 'is-single';


$manual_invoice_kargo_enabled = Options::get('eaee_manual_invoice_kargo_enabled', 'no');
$log_tracking_enabled = Options::get('eaee_log_tracking_enabled', 'no');
$order_notify_bacs = Options::get('eaee_order_notify_bacs', 'no');
$order_notify_cod = Options::get('eaee_order_notify_cod', 'no');
$product_trends_enabled = Options::get('eaee_product_trends_enabled', 'yes');
$invoice_type_placement = \EAEE\Woo\InvoiceTypeFields::placement();
// Ödeme sayfası türü ve çakışan eklenti uyarısı (yardımcı bilgi: hata verirse satır uyarısız çizilir).
$invoice_type_checkout_block = false;
$invoice_type_block_supported = true;
$invoice_type_other_plugin = null;
$invoice_type_section_up = null;
try {
    $invoice_type_checkout_block = \EAEE\Woo\InvoiceTypeFields::checkoutIsBlock();
    $invoice_type_block_supported = \EAEE\Woo\InvoiceTypeFields::blockSupported();
    $invoice_type_other_plugin = \EAEE\Woo\InvoiceTypeFields::otherTaxFieldPlugin();
    if ($invoice_type_checkout_block && $invoice_type_placement !== \EAEE\Woo\InvoiceTypeFields::PLACE_OFF) {
        $invoice_type_section_up = \EAEE\Woo\InvoiceTypeFields::orderSectionIsUp();
    }
} catch (\Throwable $e) {
    $invoice_type_other_plugin = null;
}
// Blok sayfada açıkken alanlar hep ayrı bölümde: seçili düğme gerçekte olanı gösterir.
$invoice_type_selected = \EAEE\Woo\InvoiceTypeFields::effectivePlacement($invoice_type_checkout_block, $invoice_type_placement);
$eaee_terms_pending = Options::get('eaee_terms_pending', 'no'); ?>
<div id="eaee-dashboard-app">

    <?php if ($is_integrated) : ?>

        <div class="eaee-alert-bar is-success">
            <span class="dashicons dashicons-yes-alt"></span>
            <span><?php esc_html_e('Tebrikler! Sisteminiz Eafatura ile tam entegre çalışıyor.', 'eafatura-e-arsiv-entegrasyon'); ?></span>
        </div>
        <?php if ($customer['banned']): ?>
            <div class="eaee-alert-bar is-danger">
                <span class="dashicons dashicons-no-alt"></span>
                <span><?php esc_html_e('Eafatura lisansınız durdurulduğu için eklenti aracılığıyla herhangi bir işlem yapmanız malesef mümkün değildir. Lütfen lisans yenileme yapınız.', 'eafatura-e-arsiv-entegrasyon'); ?></span>
            </div>
        <?php endif; ?>

        <div class="ea-header">
            <div class="ea-header-left">
                <img src="<?php echo esc_url(EAEE_URL . 'assets/admin/images/ea1x_logo.png'); ?>" alt="Eafatura" class="ea-logo" />
                <div class="ea-title-group">
                    <h1><?php esc_html_e('Eafatura Kontrol Paneli', 'eafatura-e-arsiv-entegrasyon'); ?></h1>
                    <p><?php esc_html_e('Entegrasyon durumunuza genel bakış.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                </div>
            </div>
            <div class="ea-header-right">
                <a href="https://wa.me/efatura?text=<?php echo urlencode('Merhaba! WordPress eklentisiyle ilgili destek talebim var.'); ?>" target="_blank" class="ea-button is-secondary"><span class="dashicons dashicons-editor-help"></span> <?php esc_html_e('Destek', 'eafatura-e-arsiv-entegrasyon'); ?></a>
                <a href="https://www.eafatura.com/" target="_blank" class="ea-button is-primary"><span class="dashicons dashicons-id"></span> <?php esc_html_e('Eafatura.com', 'eafatura-e-arsiv-entegrasyon'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=eafatura-kargo-ayarlari')); ?>" class="ea-button is-primary">
                    <span class="dashicons dashicons-migrate"></span>
                    <?php esc_html_e('Kargo Ayarları', 'eafatura-e-arsiv-entegrasyon'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=eafatura-urun-yoneticisi')); ?>" class="ea-button is-primary">
                    <span class="dashicons dashicons-products"></span>
                    <?php esc_html_e('Ürün Yöneticisi', 'eafatura-e-arsiv-entegrasyon'); ?>
                </a>
            </div>
        </div>
        <?php
        if ($eaee_terms_pending === 'yes'): ?>

            <div class="ea-term-card">



                <div class="ea-term-content">
                    <div class="ea-term-icon">
                        <span class="dashicons dashicons-info"></span>
                    </div>
                    <h3 class="ea-term-title"><b>Hizmet Kullanım Sözleşmesi Güncellendi</b></h3>

                    <p>
                        Hizmet Kullanım Sözleşmemiz
                        <strong><?= esc_html($customer['term_date']); ?></strong>
                        tarihinde güncellenmiştir.
                        WooCommerce entegrasyonunuzu kullanmaya devam edebilmeniz için
                        lütfen güncel sözleşmeyi inceleyip onaylamanız gerekmektedir.
                    </p>

                    <a
                        href="<?= esc_url($customer['term_url']); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="ea-term-link">
                        <em class="icon ni ni-file-text"></em>
                        Sözleşmeyi Görüntüle
                    </a>

                    <div class="ea-term-approve">

                        <label class="ea-checkbox" for="approveTermsCheckbox">
                            <input
                                type="checkbox"
                                id="approveTermsCheckbox">

                            <span>
                                <a href="<?= esc_url($customer['term_url']); ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"><b>Hizmet Kullanım Sözleşmesi</b></a> okudum ve onaylıyorum.
                            </span>
                        </label>

                        <a
                            id="approveTermsButton"
                            href="<?= esc_url($customer['term_sign_url']); ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="ea-term-button disabled"
                            aria-disabled="true">
                            Sözleşmeyi Onayla
                        </a>
                    </div>

                </div>

            </div>

        <?php endif; ?>
        <div class="ea-stats-grid">
            <div class="ea-stat-card" data-metric="license_status">
                <div class="ea-stat-icon <?php echo $customer['banned'] ? 'is-red' : 'is-green'; ?>" id="license_status"><span class="dashicons dashicons-shield-alt"></span></div>
                <div class="ea-stat-content">
                    <label><?php esc_html_e('Lisans Durumu', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                    <span class="ea-stat-value"><?php echo empty($customer['banned']) ? 'Aktif' : 'Deaktif'; ?></span>
                </div>
            </div>
            <div class="ea-stat-card" data-metric="account_type">
                <div class="ea-stat-icon is-blue"><span class="dashicons dashicons-admin-users"></span></div>
                <div class="ea-stat-content">
                    <label><?php esc_html_e('Hesap Türü', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                    <span class="ea-stat-value">
                        <?php $account_type = $customer['account_type'] ?? null; ?>
                        <span id="accountTypeText"><?php echo esc_html($account_type ?: '--'); ?></span>

                        <span class="ea-badge ea-badge-success<?php echo ($account_type === 'GİB E-ARŞİV' && !empty($customer['gib_status'])) ? '' : ' hidden'; ?>" id="gibStatusSuccess">
                            <span class="ea-badge-text">
                                <?php echo esc_html__('Bağlı', 'eafatura-e-arsiv-entegrasyon'); ?>
                                <small class="ea-badge-subtext"><?php echo esc_html__('Bağlantıyı kesmek için tıklayın', 'eafatura-e-arsiv-entegrasyon'); ?></small>
                            </span>
                            <span class="ea-spinner" aria-hidden="true"></span>
                        </span>

                        <span class="ea-badge ea-badge-danger<?php echo ($account_type === 'GİB E-ARŞİV' && isset($customer['gib_status']) && $customer['gib_status'] === false) ? '' : ' hidden'; ?>" id="gibStatusDanger">
                            <?php echo esc_html__('Bağlantı Kapalı', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </span>
                    </span>
                </div>
            </div>
            <div class="ea-stat-card" data-metric="license_type">
                <div class="ea-stat-icon is-purple"><span class="dashicons dashicons-privacy"></span></div>
                <div class="ea-stat-content">
                    <label><?php esc_html_e('Lisans Türü', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                    <span class="ea-stat-value"><?php echo esc_html($customer['license_type']); ?></span>
                </div>
            </div>
            <div class="ea-stat-card" data-metric="expire_days">
                <div class="ea-stat-icon is-orange"><span class="dashicons dashicons-calendar-alt"></span></div>
                <div class="ea-stat-content">
                    <label><?php esc_html_e('Kalan Kullanım', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                    <span class="ea-stat-value">
                        <?php echo isset($customer['expire']) ? esc_html($customer['expire']) : null; ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="ea-main-content">

            <?php
            $period_options = [];
            $now = new \DateTime('first day of this month');
            $tr_months = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

            for ($i = 0; $i < 12; $i++) {
                $year    = $now->format('Y');
                $month   = $now->format('m');
                $lastDay = $now->format('t');

                $value = "{$year}-{$month}-01_{$year}-{$month}-{$lastDay}";
                $label = $tr_months[(int) $month] . ' ' . $year;

                $period_options[] = [
                    'value' => $value,
                    'label' => $label,
                ];

                $now->modify('-1 month');
            }

            $default_period = $period_options[0]['value'] ?? (date('Y-m-01') . '_' . date('Y-m-t'));
            ?>

            <div class="ea-split-card">
                <div class="ea-split-grid <?php echo esc_attr($grid_class); ?>">

                    <div class="ea-split-panel" id="eaee-invoice-stats">
                        <div class="ea-split-panel-header">
                            <div class="ea-split-panel-title">
                                <h3><?php esc_html_e('Fatura İstatistiği', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                <p><?php esc_html_e('Seçilen döneme göre toplamlar.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                            </div>
                            <div class="ea-filter-wrapper">
                                <span class="ea-mini-dot"></span>
                                <select class="ea-filter-select" id="eaee-invoice-period">
                                    <?php foreach ($period_options as $opt) : ?>
                                        <option value="<?php echo esc_attr($opt['value']); ?>" <?php selected($opt['value'], $default_period); ?>>
                                            <?php echo esc_html($opt['label']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="ea-kpi-row ea-kpi-row-4">
                            <div class="ea-kpi">
                                <label><?php esc_html_e('Toplam Fatura', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                <strong id="eaee_kpi_invoice_count">--</strong>
                            </div>
                            <div class="ea-kpi">
                                <label><?php esc_html_e('Toplam KDV', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                <strong id="eaee_kpi_invoice_vat_total">--</strong>
                            </div>
                            <div class="ea-kpi">
                                <label><?php esc_html_e('Toplam Tutar', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                <strong id="eaee_kpi_invoice_grand_total">--</strong>
                            </div>
                        </div>
                    </div>

                    <?php if ($show_shipping_stats) : ?>
                        <div class="ea-split-panel" id="eaee-shipping-cost-stats" data-shipping-company-key="<?php echo esc_attr($selected_shipping_company_key); ?>">
                            <div class="ea-split-panel-header">
                                <div class="ea-split-panel-title">
                                    <h3 id="eaee-shipping-slider-title"><?php esc_html_e('Kargo Maliyet İstatistiği', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                    <p class="ea-shipping-slider-description" id="eaee-shipping-slider-description"><?php esc_html_e('Seçilen döneme göre toplamlar.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                </div>
                                <div class="ea-filter-wrapper">
                                    <span class="ea-mini-dot"></span>
                                    <select class="ea-filter-select" id="eaee-shipping-period">
                                        <?php foreach ($period_options as $opt) : ?>
                                            <option value="<?php echo esc_attr($opt['value']); ?>" <?php selected($opt['value'], $default_period); ?>>
                                                <?php echo esc_html($opt['label']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="ea-shipping-slider" id="eaee-shipping-slider" data-active-slide="0">
                                <div class="ea-shipping-slider-track" id="eaee-shipping-slider-track">
                                    <div class="ea-shipping-slide is-active" data-slide-index="0">
                                        <div class="ea-kpi-row">
                                            <div class="ea-kpi">
                                                <label><?php esc_html_e('Toplam Kargo', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <strong id="eaee_kpi_ship_count">--</strong>
                                            </div>
                                            <div class="ea-kpi">
                                                <label><?php esc_html_e('Toplam KDV', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <strong id="eaee_kpi_ship_vat_total">--</strong>
                                            </div>
                                            <div class="ea-kpi">
                                                <label><?php esc_html_e('Toplam Masraf', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <strong id="eaee_kpi_ship_grand_total">--</strong>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="ea-shipping-slide" data-slide-index="1">
                                        <div class="ea-kpi-row">
                                            <div class="ea-kpi">
                                                <label><?php esc_html_e('Toplam Nakit', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <strong id="eaee_kpi_cod_cash_total">--</strong>
                                            </div>
                                            <div class="ea-kpi">
                                                <label><?php esc_html_e('Toplam K. Kartı', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <strong id="eaee_kpi_cod_card_total">--</strong>
                                            </div>
                                            <div class="ea-kpi">
                                                <label><?php esc_html_e('Genel Toplam', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <strong id="eaee_kpi_cod_grand_total">--</strong>
                                            </div>
                                        </div>
                                        <div class="ea-shipping-live-actions">
                                            <button type="button" class="ea-button is-secondary" id="eaee-refresh-cod-live-btn" data-shipping-company-key="<?php echo esc_attr($selected_shipping_company_key); ?>">
                                                <span class="dashicons dashicons-update"></span>
                                                <span class="ea-button-text"><?php esc_html_e('Bu Ayın Verilerini Güncelle', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div class="ea-shipping-slider-nav" aria-label="<?php esc_attr_e('Kargo istatistikleri görünümü', 'eafatura-e-arsiv-entegrasyon'); ?>">
                                    <button type="button" class="ea-shipping-slider-dot is-active" data-slide-target="0" aria-label="<?php esc_attr_e('Kargo maliyet istatistiklerini göster', 'eafatura-e-arsiv-entegrasyon'); ?>"></button>
                                    <button type="button" class="ea-shipping-slider-dot" data-slide-target="1" aria-label="<?php esc_attr_e('Kapıda ödeme komisyon istatistiklerini göster', 'eafatura-e-arsiv-entegrasyon'); ?>"></button>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
            <?php echo ProductTrendsCard::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sınıf içinde kaçışlanır 
            ?>
            <div class="ea-card">
                <div class="ea-card-header">
                    <div class="ea-card-header-main">
                        <h2><?php esc_html_e('Lisans & Hesap Detayları', 'eafatura-e-arsiv-entegrasyon'); ?></h2>
                        <p><?php esc_html_e('Mevcut lisans anahtarınızı yönetin ve hesap bilgilerinizi görüntüleyin.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                    </div>
                    <div class="ea-card-header-actions">
                        <button type="button" class="button ea-refresh-button" id="eaee-refresh-data-btn">
                            <span class="dashicons dashicons-update-alt"></span>
                            <span class="button-text"><?php esc_html_e('Verileri Güncelle', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                        </button>
                        <?php if ($last_updated) : ?>
                            <span class="ea-last-updated" id="eaee-last-updated-text">
                                <?php printf(
                                    /* translators: %s: İnsan tarafından okunabilir zaman farkı (ör. 5 dakika, 2 saat, 3 gün) */
                                    esc_html__(
                                        'Son güncelleme: %s önce',
                                        'eafatura-e-arsiv-entegrasyon'
                                    ),
                                    esc_html(human_time_diff($last_updated))
                                );
                                ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="ea-card-body">
                    <form id="eaee-toggles-form" method="post" action="<?php echo esc_url(admin_url('admin.php?page=eafatura')); ?>">
                        <?php wp_nonce_field('eaee_save_toggles', 'eaee_toggles_nonce'); ?>
                        <input type="hidden" name="eaee_action" value="save_toggles">
                        <noscript><button type="submit" class="button"><?php esc_html_e('Kaydet', 'eafatura-e-arsiv-entegrasyon'); ?></button></noscript>
                    </form>
                    <div class="ea-setting-row">
                        <div class="ea-setting-label">
                            <h3><?php esc_html_e('Lisans Sahibi', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                            <p><?php esc_html_e('Lisansın kayıtlı olduğu kişi veya kurum.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                        </div>
                        <div class="ea-setting-field">
                            <span class="ea-field-static-text" data-metric="customer_name"><?php echo esc_html($customer['customer'] ?? '-'); ?></span>
                        </div>
                    </div>

                    <div class="ea-setting-row">
                        <div class="ea-setting-label">
                            <h3><?php esc_html_e('Lisans ID/Anahtarı', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                            <p><?php esc_html_e('API entegrasyonu için kullanılan anahtarınız.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                        </div>
                        <div class="ea-setting-field">
                            <input type="password" id="eaee_license_key" class="ea-input" readonly value="<?php echo esc_attr(Options::getLicenseId()); ?>" />
                            <button type="button" class="ea-button is-secondary is-icon" id="eaee-toggle-visibility">
                                <span class="dashicons dashicons-visibility"></span>
                            </button>
                        </div>
                    </div>
                    <div class="ea-setting-row">
                        <div class="ea-setting-label">
                            <h3><?php esc_html_e('Kargo Firması', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                            <p><?php esc_html_e('Varsayılan kargo firması. Barkod Oluştur özelliği bu kargo firması ile çalışır.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                        </div>
                        <div class="ea-setting-field">
                            <span class="ea-field-static-text" data-metric="shipping_company_name"><?php echo esc_html($customer['selected_shipping_company'] ?? '-'); ?></span>
                        </div>
                    </div>

                    <div class="ea-setting-row">
                        <div class="ea-setting-label">
                            <h3><?php esc_html_e('Yeni Siparişleri Eafatura API\'ye Bildir', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                            <p><?php esc_html_e('Seçtiğiniz ödeme yöntemlerine sahip yeni siparişler Eafatura API\'ye gönderilir. Hiçbiri seçilmezse bildirim gönderilmez.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                        </div>
                        <div class="ea-setting-field">
                            <label class="eaee-radio-label">
                                <input type="hidden" name="eaee_order_notify_bacs" value="no" form="eaee-toggles-form">
                                <input type="checkbox" name="eaee_order_notify_bacs" value="yes" form="eaee-toggles-form" <?php checked($order_notify_bacs, 'yes'); ?> onchange="this.form.submit();">
                                <?php esc_html_e('Havale / EFT Siparişleri', 'eafatura-e-arsiv-entegrasyon'); ?>
                            </label>
                            <label class="eaee-radio-label">
                                <input type="hidden" name="eaee_order_notify_cod" value="no" form="eaee-toggles-form">
                                <input type="checkbox" name="eaee_order_notify_cod" value="yes" form="eaee-toggles-form" <?php checked($order_notify_cod, 'yes'); ?> onchange="this.form.submit();">
                                <?php esc_html_e('Kapıda Ödemeli Siparişler', 'eafatura-e-arsiv-entegrasyon'); ?>
                            </label>
                        </div>
                    </div>

                    <div class="ea-setting-row">
                        <div class="ea-setting-label">
                            <h3><?php esc_html_e('Manuel Fatura & Kargo', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                            <p><?php esc_html_e('Sipariş detaylarında manuel fatura ve kargo oluşturma butonlarını gösterir. Farklı eklentilerin WooCommerce Siparişler sayfanızdaki sütunları baskılamasından dolayı gözükmeyen Eafatura Eklentisi sütunlarına alternatif, sipariş seçerek fatura veya kargo barkodu oluşturmanızı sağlar.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                        </div>
                        <div class="ea-setting-field">
                            <label class="eaee-radio-label">
                                <input type="radio" name="eaee_manual_invoice_kargo_enabled" value="yes" form="eaee-toggles-form" <?php checked($manual_invoice_kargo_enabled, 'yes'); ?> onchange="this.form.submit();">
                                <?php esc_html_e('Aç', 'eafatura-e-arsiv-entegrasyon'); ?>
                            </label>
                            <label class="eaee-radio-label">
                                <input type="radio" name="eaee_manual_invoice_kargo_enabled" value="no" form="eaee-toggles-form" <?php checked($manual_invoice_kargo_enabled, 'no'); ?> onchange="this.form.submit();">
                                <?php esc_html_e('Kapat', 'eafatura-e-arsiv-entegrasyon'); ?>
                            </label>
                        </div>
                    </div>

                    <div class="ea-setting-row">
                        <div class="ea-setting-label">
                            <h3><?php esc_html_e('Hata İzleme', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                            <p><?php esc_html_e('Eklentiyi kullanırken aldığınız hatalar teknik nedenlerden kaynaklanıyorsa bunları izleyebilir isterseniz Eafatura Kurumsal WhatsApp Destek Hattına tek tıkla bildirebilirsiniz.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                        </div>
                        <div class="ea-setting-field">
                            <label class="eaee-radio-label">
                                <input type="radio" name="eaee_log_tracking_enabled" value="yes" form="eaee-toggles-form" <?php checked($log_tracking_enabled, 'yes'); ?> onchange="this.form.submit();">
                                <?php esc_html_e('Aç', 'eafatura-e-arsiv-entegrasyon'); ?>
                            </label>
                            <label class="eaee-radio-label">
                                <input type="radio" name="eaee_log_tracking_enabled" value="no" form="eaee-toggles-form" <?php checked($log_tracking_enabled, 'no'); ?> onchange="this.form.submit();">
                                <?php esc_html_e('Kapat', 'eafatura-e-arsiv-entegrasyon'); ?>
                            </label>
                        </div>
                    </div>

                    <div class="ea-setting-row">
                        <div class="ea-setting-label">
                            <h3><?php esc_html_e('Ürün Trend Rozetleri', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                            <p><?php esc_html_e('WooCommerce sipariş listesine "Ürün Trendi" sütunu ekler: siparişteki ürün önceki döneme göre yükselişte veya düşüşte mi, ciroya katkısı yüzde kaç? Veri yalnızca WooCommerce faturalarınızdan hesaplanır ve günde 2 kez arka planda güncellenir. Ciro tutarlarını yalnızca yöneticiler görür.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                        </div>
                        <div class="ea-setting-field">
                            <label class="eaee-radio-label">
                                <input type="radio" name="eaee_product_trends_enabled" value="yes" form="eaee-toggles-form" <?php checked($product_trends_enabled, 'yes'); ?> onchange="this.form.submit();">
                                <?php esc_html_e('Aç', 'eafatura-e-arsiv-entegrasyon'); ?>
                            </label>
                            <label class="eaee-radio-label">
                                <input type="radio" name="eaee_product_trends_enabled" value="no" form="eaee-toggles-form" <?php checked($product_trends_enabled, 'no'); ?> onchange="this.form.submit();">
                                <?php esc_html_e('Kapat', 'eafatura-e-arsiv-entegrasyon'); ?>
                            </label>
                        </div>
                    </div>

                    <div class="ea-setting-row">
                        <div class="ea-setting-label">
                            <h3><?php esc_html_e('Ödeme Sayfasında Fatura Alanları', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                            <p><?php esc_html_e('Ödeme sayfanızın yapı türüne göre ödeme ekranınıza fatura alanları eklenir.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                            <?php $invoice_type_hint = \EAEE\Woo\InvoiceTypeFields::placementHint($invoice_type_placement, $invoice_type_checkout_block, $invoice_type_section_up); ?>
                            <?php if ($invoice_type_hint !== '') : ?>
                                <p><?php echo esc_html($invoice_type_hint); ?></p>
                            <?php endif; ?>
                            <?php if ($invoice_type_section_up === false) : ?>
                                <p><button type="submit" form="eaee-toggles-form" class="button button-small"><?php esc_html_e('Bölümü yerleştir', 'eafatura-e-arsiv-entegrasyon'); ?></button></p>
                            <?php endif; ?>
                            <?php if ($invoice_type_placement !== \EAEE\Woo\InvoiceTypeFields::PLACE_OFF) : ?>
                                <?php if (\EAEE\Services\TaxIdSeal::available()) : ?>
                                    <p><?php esc_html_e('TC ve vergi numaraları şifreli saklanır: yalnız Eafatura çözebilir, sipariş ekranında maskeli görünür (12*******90). Müşteri hesabına kaydedilmez.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                <?php else : ?>
                                    <p><strong><?php esc_html_e('TC ve vergi numaraları şifrelenemiyor (eklentide şifreleme anahtarı yok ya da sunucunuzda sodium çalışmıyor): numaralar düz saklanır. Eafatura destek ile iletişime geçin.', 'eafatura-e-arsiv-entegrasyon'); ?></strong></p>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($invoice_type_checkout_block && !$invoice_type_block_supported) : ?>
                                <p><strong><?php echo esc_html(sprintf(__('Blok ödeme sayfasında bu özellik WooCommerce %s ve üstünde çalışır; WooCommerce\'i güncelleyin.', 'eafatura-e-arsiv-entegrasyon'), \EAEE\Woo\InvoiceTypeFields::BLOCK_MIN_WC)); ?></strong></p>
                            <?php endif; ?>
                            <?php if ($invoice_type_other_plugin !== null) : ?>
                                <p><strong><?php echo esc_html(sprintf(__('Son siparişlerinizde başka bir eklentinin TC/VKN alanı görülüyor (%s). Bu özelliği açarsanız ödeme sayfasında iki kez sorulabilir: önce o eklentinin alanını kapatın.', 'eafatura-e-arsiv-entegrasyon'), $invoice_type_other_plugin)); ?></strong></p>
                            <?php endif; ?>
                        </div>
                        <div class="ea-setting-field">
                            <?php
                            // Seçenekler ödeme sayfası türüne göre: blokta Açık / Kapalı, klasikte fatura bilgilerinde / ayrı bölümde / kapalı.
                            $invoice_type_choices = \EAEE\Woo\InvoiceTypeFields::placementChoices($invoice_type_checkout_block);
                            foreach ($invoice_type_choices as $invoice_type_value => $invoice_type_label) :
                            ?>
                                <label class="eaee-radio-label">
                                    <input type="radio" name="<?php echo esc_attr(\EAEE\Woo\InvoiceTypeFields::OPTION_PLACEMENT); ?>" value="<?php echo esc_attr($invoice_type_value); ?>" form="eaee-toggles-form" <?php checked($invoice_type_selected, $invoice_type_value); ?> onchange="this.form.submit();">
                                    <?php echo esc_html($invoice_type_label); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="ea-card-footer">
                    <div class="ea-footer-note">
                        <span class="dashicons dashicons-info"></span>
                        <span><?php esc_html_e('Lisansı kaldırmak, eklentiyi devre dışı bırakmaz; sizi yeniden kurulum ekranına yönlendirir. Eafatura.com\'daki bu sitenin bağlantı kaydı, sitenizdeki Eafatura otomatik fatura webhook\'ları ve Eafatura\'nın sitenize erişimi için oluşturulan WooCommerce API anahtarları silinir.', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                    </div>
                    <form method="post" onsubmit="return confirm('<?php esc_attr_e('Lisansı kaldırmak istediğinizden emin misiniz? Eafatura bağlantınız kaldırılır, bu siteden otomatik fatura kesilmez ve erişim anahtarları iptal edilir. Bu işlem geri alınamaz.', 'eafatura-e-arsiv-entegrasyon'); ?>');">
                        <?php wp_nonce_field('eaee_save_settings', 'eaee_settings_nonce'); ?>
                        <button type="submit" name="eaee_submit" value="del" class="ea-button is-danger">
                            <span class="dashicons dashicons-trash"></span>
                            <?php esc_html_e('Lisansı Kaldır', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>

    <?php elseif ($link_removed) : ?>

        <div class="eaee-integration-prompt">
            <div class="eaee-prompt-icon">
                <span class="dashicons dashicons-warning"></span>
            </div>
            <h2 class="eaee-prompt-title"><?php esc_html_e('Eafatura Bağlantısı Kaldırılmış', 'eafatura-e-arsiv-entegrasyon'); ?></h2>
            <p class="eaee-prompt-text">
                <center><?php esc_html_e('Bu sitenin Eafatura bağlantısı Eafatura.com panelinden kaldırılmış (ya da hesap bulunamadı). Eklenti şu an fatura ve kargo barkodu oluşturamaz, sipariş listesindeki Eafatura düğmeleri gizlendi.', 'eafatura-e-arsiv-entegrasyon'); ?></center>
            </p>
            <p class="eaee-prompt-text">
                <center><?php esc_html_e('Yeniden bağlamak için Eafatura.com panelinde WooCommerce → Kolay Kurulum adımını tamamlayıp bu sayfayı yenileyin. Bu siteyi Eafatura ile kullanmayacaksanız lisansı kaldırın; sitenizdeki Eafatura anahtarları ve webhook\'ları da silinir.', 'eafatura-e-arsiv-entegrasyon'); ?></center>
            </p>
            <div class="eaee-prompt-action" style="padding-top: 15px;">
                <a class="button button-primary button-hero" href="https://www.eafatura.com/panel/woocommerce/kolay-kurulum" target="_blank" rel="noopener noreferrer">
                    <span class="dashicons dashicons-external"></span>
                    <span class="button-text"><?php esc_html_e('Eafatura.com Kolay Kurulum', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                </a>

                <form method="post" style="padding-top: 10px;" onsubmit="return confirm('<?php esc_attr_e('Lisansı kaldırmak istediğinizden emin misiniz? Sitenizdeki Eafatura anahtarları ve webhook\'ları silinir. Bu işlem geri alınamaz.', 'eafatura-e-arsiv-entegrasyon'); ?>');">
                    <?php wp_nonce_field('eaee_save_settings', 'eaee_settings_nonce'); ?>
                    <button type="submit" name="eaee_submit" value="del" class="button button-secondary">
                        <span class="dashicons dashicons-trash"></span>
                        <?php esc_html_e('Lisansı Kaldır', 'eafatura-e-arsiv-entegrasyon'); ?>
                    </button>
                </form>
            </div>
        </div>

    <?php else : ?>

        <div class="eaee-integration-prompt">
            <div class="eaee-prompt-icon">
                <span class="dashicons dashicons-warning"></span>
            </div>
            <h2 class="eaee-prompt-title"><?php esc_html_e('Bağlantıyı Yenileyin', 'eafatura-e-arsiv-entegrasyon'); ?></h2>
            <?php if ($woo_keys_revoked) : ?>
                <p class="eaee-prompt-text">
                    <center><strong><?php esc_html_e('Lisansı kaldırırken Eafatura\'nın sitenize erişim anahtarları iptal edildi.', 'eafatura-e-arsiv-entegrasyon'); ?></strong></center>
                </p>
            <?php endif; ?>
            <p class="eaee-prompt-text">
                <center><?php esc_html_e('Eafatura bu siteye bağlanamıyor: sitenizde Eafatura\'nın WooCommerce anahtarı yok ya da geçersiz. "Bağlantıyı Yenile" yeni bir anahtar oluşturur ve Eafatura\'ya kaydeder.', 'eafatura-e-arsiv-entegrasyon'); ?></center>
            </p>
            <p class="eaee-prompt-text">
                <center><?php esc_html_e('Otomatik fatura, KDV, sanal POS ve diğer ayarlarınız değişmez; bunlar Eafatura.com panelinde (WooCommerce → Kolay Kurulum) yönetilir.', 'eafatura-e-arsiv-entegrasyon'); ?></center>
            </p>
            <div class="eaee-prompt-action" style="padding-top: 15px;">
                <button type="button" class="button button-primary button-hero" id="eaee-renew-connection-btn">
                    <span class="dashicons dashicons-update"></span>
                    <span class="button-text"><?php esc_html_e('Bağlantıyı Yenile', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                </button>

                <form method="post" style="padding-top: 10px;">
                    <?php wp_nonce_field('eaee_save_settings', 'eaee_settings_nonce'); ?>
                    <button type="submit" name="eaee_submit" value="back" class="button button-secondary">
                        <span class="dashicons dashicons-undo"></span>
                        <?php esc_html_e('Kurulum Ekranına Dön', 'eafatura-e-arsiv-entegrasyon'); ?>
                    </button>
                </form>
            </div>
            <div id="eaee-renew-connection-notice" class="eaee-alert-bar is-hidden" role="alert" style="margin: 16px auto 0; max-width: 640px;">
                <span class="dashicons"></span>
                <span class="eaee-renew-connection-text"></span>
            </div>
        </div>

    <?php endif; ?>
</div>