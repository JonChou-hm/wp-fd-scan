<?php

namespace EAEE\Admin;

use EAEE\Repository\Options;
use EAEE\Services\EafaturaApi;
use EAEE\Services\ProductTrends;
use EAEE\Services\RequestSigner;

if (!defined('ABSPATH')) exit;

class Menu
{
    public static function init()
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_menu', [self::class, 'addMenuBadge'], 999);
        add_action('admin_init', [self::class, 'handleLicenseRemoval']);
        add_action('admin_init', [self::class, 'handleSettingsToggles']);
    }

    public static function handleSettingsToggles(): void
    {
        if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $action = isset($_POST['eaee_action']) ? sanitize_key(wp_unslash($_POST['eaee_action'])) : '';
        if ($action !== 'save_toggles') {
            return;
        }

        if (!current_user_can('manage_options')) {
            return;
        }

        $nonce = isset($_POST['eaee_toggles_nonce']) ? sanitize_text_field(wp_unslash($_POST['eaee_toggles_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'eaee_save_toggles')) {
            wp_die(
                esc_html__('Güvenlik kontrolü başarısız. Lütfen sayfayı yenileyip tekrar deneyin.', 'eafatura-e-arsiv-entegrasyon'),
                esc_html__('Güvenlik Hatası', 'eafatura-e-arsiv-entegrasyon'),
                ['response' => 403]
            );
        }

        $read = static function (string $param, string $option, string $default = 'no'): string {
            $value = isset($_POST[$param])
                ? sanitize_text_field(wp_unslash($_POST[$param]))
                : (string) Options::get($option, $default);

            return $value === 'yes' ? 'yes' : 'no';
        };

        $log_before = Options::get('eaee_log_tracking_enabled', 'no');
        $log_after  = $read('eaee_log_tracking_enabled', 'eaee_log_tracking_enabled');

        Options::set('eaee_manual_invoice_kargo_enabled', $read('eaee_manual_invoice_kargo_enabled', 'eaee_manual_invoice_kargo_enabled'));
        Options::set('eaee_log_tracking_enabled', $log_after);
        Options::set('eaee_order_notify_bacs', $read('eaee_order_notify_bacs', 'eaee_order_notify_bacs'));
        Options::set('eaee_order_notify_cod', $read('eaee_order_notify_cod', 'eaee_order_notify_cod'));
        // Fatura Tipi yerleşimi: fatura bilgilerinde (klasik) / ayrı bölüm / kapalı (gönderilmediyse eski değer kalır).
        $placement = isset($_POST[\EAEE\Woo\InvoiceTypeFields::OPTION_PLACEMENT])
            ? sanitize_key(wp_unslash($_POST[\EAEE\Woo\InvoiceTypeFields::OPTION_PLACEMENT]))
            : \EAEE\Woo\InvoiceTypeFields::placement();
        $placement = in_array($placement, \EAEE\Woo\InvoiceTypeFields::PLACES, true) ? $placement : \EAEE\Woo\InvoiceTypeFields::PLACE_OFF;
        Options::set(\EAEE\Woo\InvoiceTypeFields::OPTION_PLACEMENT, $placement);
        // Açıksa blok ödeme sayfasında alanların tek yeri olan "Sipariş ek bilgileri" bölümü kargo ve ödeme seçeneklerinin üstüne
        // taşınır, başlığı "Fatura Bilgileri" olur (klasik sayfada hiçbir şey yapmaz). Yardımcı adım: hata verirse ayar yine kaydedilir,
        // ayar ekranı bölümün yerini gösterir.
        if ($placement !== \EAEE\Woo\InvoiceTypeFields::PLACE_OFF) {
            try {
                \EAEE\Woo\InvoiceTypeFields::moveOrderSectionUp();
            } catch (\Throwable $e) {
                // ayar ekranı "taşınamadı" der
            }
        }

        $trends_before = Options::get(ProductTrends::OPTION_ENABLED, 'yes') === 'yes';
        $trends_after  = $read(ProductTrends::OPTION_ENABLED, ProductTrends::OPTION_ENABLED, 'yes') === 'yes';
        Options::set(ProductTrends::OPTION_ENABLED, $trends_after ? 'yes' : 'no');
        if ($trends_after !== $trends_before) {
            ProductTrends::onToggled($trends_after);
        }

        if ($log_after === 'yes' && $log_before !== 'yes') {
            eaee_install_logs_table();
        }

        wp_safe_redirect(admin_url('admin.php?page=eafatura'));
        exit;
    }

    /**
     * "del" = Lisansı Kaldır (onaylı): Eafatura'daki bağlantı kaydı sildirilir, bu lisansın sitedeki Eafatura webhook'ları silinir, sonra yerel
     * ayarlar ve anahtarlar. Sıra önemli: Eafatura kaydı silme isteğini yalnız imzalı kabul eder, imza sitedeki anahtarla atılır.
     * "back" = Kurulum Ekranına Dön (entegrasyon kurulmamışken): yalnız yereli temizler, Eafatura'ya ve webhook'lara dokunmaz.
     */
    public static function handleLicenseRemoval(): void
    {
        $action = isset($_POST['eaee_submit']) ? sanitize_key(wp_unslash($_POST['eaee_submit'])) : '';
        if ($action !== 'del' && $action !== 'back') {
            return;
        }

        check_admin_referer('eaee_save_settings', 'eaee_settings_nonce');

        if (!current_user_can('manage_options')) {
            return;
        }

        delete_option('eaee_removal_notice');
        $license_id = Options::getLicenseId();
        if ($action === 'del' && $license_id !== '') {
            $remote = EafaturaApi::remove_woo_integration();
            eaee_delete_eafatura_webhooks($license_id);

            // 936-1: bu site zaten hiçbir kayda bağlı değil (ör. yönetici sıfırladı) = silinecek bir şey yok.
            $not_bound = is_scalar($remote['error'] ?? null) && strpos((string) $remote['error'], '936-1') !== false;
            if (empty($remote['ok']) && !$not_bound) {
                // Kurulum ekranında bir kez gösterilir. Webhook'lar silindiği için bu siteden fatura tetiklenmez.
                update_option('eaee_removal_notice', is_scalar($remote['error'] ?? null) ? (string) $remote['error'] : '', false);
            }
        }

        foreach ([
            'eaee_license_id',
            'eafatura_uuid',
            'eaee_yurtici_normal_saved',
            'eaee_yurtici_tahsilatli_saved',
            'eaee_aras_normal_saved',
            'eaee_aras_tahsilatli_saved',
            'eaee_mng_normal_saved',
            'eaee_mng_tahsilatli_saved',
            'eaee_terms_pending',
        ] as $option) {
            delete_option($option);
        }
        delete_transient('eaee_customer_data_cache');
        delete_transient('eaee_last_api_update_time');
        ProductTrends::purge();
        RequestSigner::forget();
        Options::clearLinkRemoved();

        $revoked = eaee_delete_wc_api_keys('Eafatura.com')
            + eaee_delete_wc_api_keys('Eafatura Otomatik Entegrasyon Anahtarı');

        if ($revoked > 0) {
            update_option('eaee_woo_keys_revoked', 'yes');
        }

        wp_safe_redirect(admin_url('admin.php?page=eafatura-onboarding'));
        exit;
    }

    public static function addMenuBadge(): void
    {
        if (Options::get('eaee_terms_pending', 'no') !== 'yes') {
            return;
        }

        global $menu;

        foreach ($menu as &$item) {

            if (isset($item[2]) && $item[2] === 'eafatura') {

                $item[0] .= ' <span class="update-plugins count-1"><span class="plugin-count">1</span></span>';
                break;
            }
        }
    }

    public static function menu()
    {
        $has_license = Options::getLicenseId();

        if (!$has_license) {
            // Lisans YOKSA:
            // Sadece tek bir "Eafatura Kurulum" menüsü oluştur ve doğrudan onboarding sayfasına yönlendir.
            add_menu_page(
                __('Eafatura Kurulum', 'eafatura-e-arsiv-entegrasyon'),
                __('Eafatura Kurulum', 'eafatura-e-arsiv-entegrasyon'),
                'manage_options',
                'eafatura-onboarding',
                [self::class, 'onboardingPage'],
                EAEE_URL . 'assets/admin/images/mb_logo_icon.svg', // <-- ikon
                20                                                  // <-- position
            );
        } else {

            // Lisans VARSA:
            // Ana "Eafatura" menüsünü oluştur. Bu menüye tıklayınca varsayılan olarak ilk alt menü açılacak.
            add_menu_page(
                __('Eafatura Ayarları', 'eafatura-e-arsiv-entegrasyon'),
                __('Eafatura.com', 'eafatura-e-arsiv-entegrasyon'),
                'manage_options',
                'eafatura',
                [self::class, 'settingsPage'],
                EAEE_URL . 'assets/admin/images/mb_logo_icon.svg',
                20
            );

            add_submenu_page(
                'eafatura',
                __('Genel Ayarlar', 'eafatura-e-arsiv-entegrasyon'),
                __('Genel Ayarlar', 'eafatura-e-arsiv-entegrasyon'),
                'manage_options',
                'eafatura',
                [self::class, 'settingsPage']
            );

            add_submenu_page(
                'eafatura',
                __('Ürün Yöneticisi', 'eafatura-e-arsiv-entegrasyon'),
                __('Ürün Yöneticisi', 'eafatura-e-arsiv-entegrasyon'),
                'manage_options',
                'eafatura-urun-yoneticisi',
                function () {
                    do_action('eaee_product_management_enqueue_assets');
                    require_once EAEE_PATH . 'templates/product-management.php';
                    eaee_render_product_management_page();
                }
            );

            add_submenu_page(
                'eafatura',
                __('Kargo Ayarları', 'eafatura-e-arsiv-entegrasyon'),
                __('Kargo Ayarları', 'eafatura-e-arsiv-entegrasyon'),
                'manage_options',
                'eafatura-kargo-ayarlari',
                function () {
                    do_action('eaee_shipping_settings_enqueue_assets');
                    require_once EAEE_PATH . 'templates/shipping-settings.php';
                }
            );

            $manual_invoice_kargo_enabled = Options::get('eaee_manual_invoice_kargo_enabled', 'no');

            if ($manual_invoice_kargo_enabled === 'yes') {
                add_submenu_page(
                    'eafatura',
                    __('Manuel Fatura & Kargo', 'eafatura-e-arsiv-entegrasyon'),
                    __('Manuel Fatura & Kargo', 'eafatura-e-arsiv-entegrasyon'),
                    'manage_options',
                    'eafatura-manuel-islem',
                    function () {
                        do_action('eaee_manual_page_enqueue_assets');
                        include EAEE_PATH . 'templates/manual-processes.php';
                    }
                );
            }

            $log_tracking_enabled = Options::get('eaee_log_tracking_enabled', 'no');
            if ($log_tracking_enabled === 'yes') {
                add_submenu_page(
                    'eafatura',
                    __('Hata İzleme', 'eafatura-e-arsiv-entegrasyon'),
                    __('Hata İzleme', 'eafatura-e-arsiv-entegrasyon'),
                    'manage_options',
                    'eaee-dev-logs',
                    [self::class, 'renderDevLogsPage']
                );
            }


            add_submenu_page(
                null,
                __('Kargo Etiketi Yazdır', 'eafatura-e-arsiv-entegrasyon'),
                __('Kargo Etiketi Yazdır', 'eafatura-e-arsiv-entegrasyon'),
                'manage_options',
                'eaee_shipping_label',
                [__CLASS__, 'render_shipping_label_print_page']
            );
        }
    }

    public static function renderDevLogsPage()
    {
        // İstersen ortak admin CSS/JS’yi yükle
        do_action('eaee_log_tracker_assets');

        $tpl = EAEE_PATH . 'templates/log-tracker.php';
        if (file_exists($tpl)) {
            include $tpl;

            if (function_exists('eaee_render_dev_logs_page')) {
                eaee_render_dev_logs_page();
                return;
            }
            // Fonksiyon bulunamadıysa uyarı ver
            echo '<div class="wrap"><h1>Geliştirme Logları</h1><p>Şablon yüklendi fakat <code>eaee_render_dev_logs_page()</code> bulunamadı.</p></div>';
            return;
        }

        echo '<div class="wrap"><h1>Geliştirme Logları</h1><p>Şablon bulunamadı.</p></div>';
    }
    public static function render_shipping_label_print_page()
    {
        require_once EAEE_PATH . 'templates/shipping-label-page.php';
    }

    public static function settingsPage()
    {
        do_action('eaee_settings_enqueue_assets');

        $tpl = EAEE_PATH . 'templates/admin-settings.php';
        if (file_exists($tpl)) {
            include $tpl;
            return;
        }
        echo '<div class="wrap"><h1>Eafatura Ayarları</h1>';
        echo '<p>Şablon bulunamadı: <code>' . esc_html($tpl) . '</code></p>';
        echo '<p>Lütfen <strong>templates/admin-settings.php</strong> dosyasını ekleyin.</p></div>';
    }

    public static function onboardingPage()
    {
        do_action('eaee_onboarding_enqueue_assets');
        \EAEE\Admin\Onboarding::render();
    }
}
