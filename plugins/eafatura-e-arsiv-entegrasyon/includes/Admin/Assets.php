<?php

namespace EAEE\Admin;

use EAEE\Repository\Options;
use EAEE\Services\EafaturaApi;
use Error;

if (!defined('ABSPATH')) exit;

class Assets
{
    public static function init()
    {
        add_action('eaee_onboarding_enqueue_assets', [self::class, 'onboardingAssets']);
        add_action('eaee_settings_enqueue_assets', [self::class, 'settingsAssets']);
        add_action('admin_enqueue_scripts', [self::class, 'generalAdminAssets']);
        add_action('wp_ajax_eaee_renew_connection', [self::class, 'renew_connection_callback']);
        add_action('eaee_shipping_settings_enqueue_assets', [self::class, 'shippingSettingsAssets']);
        add_action('wp_ajax_eaee_save_shipping_settings', [self::class, 'save_shipping_settings_callback']);
        add_action('wp_ajax_eaee_clear_shipping_settings', [self::class, 'clear_shipping_settings_callback']);
        add_action('eaee_log_tracker_assets', [self::class, 'logTrackerAssets']);
        add_action('wp_ajax_eaee_save_special_features', [self::class, 'eaee_save_special_features_ajax']);


        // Yeni Endpointler
        add_action('wp_ajax_eaee_search_orders', [self::class, 'ajax_search_orders']);
        add_action('eaee_product_management_enqueue_assets', [self::class, 'productManagementAssets']);
        add_action('eaee_manual_page_enqueue_assets', [self::class, 'manualPageAssets']);
        add_action('wp_ajax_eaee_save_default_shipping', [self::class, 'save_default_shipping_callback']);


        // AJAX işleyicileri
        add_action('wp_ajax_eaee_save_product_mapping', [self::class, 'save_product_mapping_callback']);
        add_action('wp_ajax_eaee_refresh_customer_data', [self::class, 'refresh_customer_data_callback']);

        // GİB bağlantısını keser (Secure Logout)
        add_action('wp_ajax_eaee_disconnect_gib', [self::class, 'disconnect_gib_callback']);
    }
    public static function eaee_save_special_features_ajax()
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => 'Yetkisiz erişim']);
        }

        check_ajax_referer('eaee_shipping_nonce', 'nonce');

        // Kargoya Verildi / Paketlendi özel statüleri (aç/kapa)
        $enable_status = isset($_POST['eaee_enable_shipped_status'])
            ? (int) sanitize_text_field(wp_unslash($_POST['eaee_enable_shipped_status']))
            : 0;

        if (isset($_POST['eaee_enable_shipped_status'])) {
            EafaturaApi::set_statuses($enable_status);
        }

        // Kargoya verildi e-postası (aç/kapa)
        $enable_email = isset($_POST['eaee_enable_shipped_email'])
            ? (int) sanitize_text_field(wp_unslash($_POST['eaee_enable_shipped_email']))
            : 0;

        // E-posta mesajı
        $message = isset($_POST['eaee_shipped_email_message'])
            ? sanitize_textarea_field(wp_unslash($_POST['eaee_shipped_email_message']))
            : '';

        $auto_packed = isset($_POST['eaee_auto_packed_active'])
            ? (int) sanitize_text_field(wp_unslash($_POST['eaee_auto_packed_active']))
            : 0;
        if (! $enable_status) {
            $auto_packed = 0;
        }

        $reflect_weight_data = isset($_POST['eaee_reflect_weight_data'])
            ? sanitize_text_field(wp_unslash($_POST['eaee_reflect_weight_data']))
            : 'no';

        update_option('eaee_enable_shipped_status', $enable_status ? 1 : 0);
        update_option('eaee_enable_shipped_email',  $enable_email ? 1 : 0);
        update_option('eaee_auto_packed_active',    $auto_packed ? 1 : 0);
        update_option('eaee_reflect_weight_data',   $reflect_weight_data === 'yes' ? 'yes' : 'no');
        update_option('eaee_shipped_email_message', $message);

        if (isset($_POST['eaee_status_shipped_bg'])) {
            $val = sanitize_hex_color(wp_unslash($_POST['eaee_status_shipped_bg']));
            update_option('eaee_status_shipped_bg', $val ?: '#c8d7e1');
        }

        if (isset($_POST['eaee_status_shipped_text'])) {
            $val = sanitize_hex_color(wp_unslash($_POST['eaee_status_shipped_text']));
            update_option('eaee_status_shipped_text', $val ?: '#003d66');
        }

        if (isset($_POST['eaee_status_packed_bg'])) {
            $val = sanitize_hex_color(wp_unslash($_POST['eaee_status_packed_bg']));
            update_option('eaee_status_packed_bg', $val ?: '#d9d9d9');
        }

        if (isset($_POST['eaee_status_packed_text'])) {
            $val = sanitize_hex_color(wp_unslash($_POST['eaee_status_packed_text']));
            update_option('eaee_status_packed_text', $val ?: '#333333');
        }

        if (function_exists('eaee_generate_status_css')) {
            eaee_generate_status_css();
        }

        wp_send_json_success();
    }
    private static function refreshCustomerCache(): void
    {
        delete_transient('eaee_customer_data_cache');

        try {
            \EAEE\Repository\Options::refreshCustomerData();
        } catch (\Throwable $e) {
        }
    }

    public static function save_default_shipping_callback()
    {
        check_ajax_referer('eaee_shipping_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => 'Yetkisiz işlem.'], 403);
        }

        $default_integration = explode('_', sanitize_key($_POST['default_integration'] ?? ''))[0];

        if ($default_integration === '') {
            wp_send_json_error(['message' => 'Geçerli bir kargo firması seçilmedi.']);
        }

        if (!in_array($default_integration, ['yurtici', 'mng', 'aras'], true)) {
            wp_send_json_error(['message' => 'Geçersiz kargo firması.']);
        }

        // Eafatura API'ye varsayılan firmayı bildir
        $apiRes = \EAEE\Services\EafaturaApi::update_default_company($default_integration);

        if (!is_array($apiRes) || empty($apiRes['ok'])) {
            wp_send_json_error([
                'message' => $apiRes['error'] ?? 'Eafatura sunucusuna varsayılan kargo bilgisi iletilirken hata oluştu.'
            ]);
        }

        // *** ÖNEMLİ: Şablonda okuduğun option'a yaz ***
        update_option('eaee_default_shipping_integration', $default_integration);

        // Eğer başka yerde halen eaee_shipping_company kullanıyorsan, istersen senkron tut:
        update_option('eaee_shipping_company', $default_integration);

        self::refreshCustomerCache();

        wp_send_json_success(['message' => 'Varsayılan kargo entegrasyonu başarıyla güncellendi.']);
    }

    public static function disconnect_gib_callback()
    {
        check_ajax_referer('eaee_settings_nonce', 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Yetkisiz işlem.', 'eafatura-e-arsiv-entegrasyon')]);
        }

        // Eafatura API çağrısı
        $apiRes = \EAEE\Services\EafaturaApi::disconnect_gib();

        if (is_wp_error($apiRes)) {
            wp_send_json_error(['message' => $apiRes->get_error_message()]);
        }

        if (empty($apiRes['ok']) || empty($apiRes['json']['success'])) {
            $msg = $apiRes['json']['message'] ?? $apiRes['error'] ?? __('Bağlantı kesilemedi.', 'eafatura-e-arsiv-entegrasyon');
            wp_send_json_error(['message' => $msg]);
        }

        // Yerel cache/state tazele
        delete_transient('eaee_customer_data_cache');
        delete_transient('eaee_last_api_update_time');
        \EAEE\Repository\Options::refreshCustomerData();

        wp_send_json_success(['message' => __('Bağlantı başarıyla kesildi.', 'eafatura-e-arsiv-entegrasyon')]);
    }


    public static function shippingSettingsAssets()
    {
        wp_enqueue_style(
            'eaee-shipping-settings-style',
            EAEE_URL . 'assets/admin/css/shipping-settings-min.css',
            [],
            file_exists(EAEE_PATH . 'assets/admin/css/shipping-settings-min.css') ? filemtime(EAEE_PATH . 'assets/admin/css/shipping-settings-min.css') : EAEE_VER
        );

        wp_enqueue_script(
            'eaee-shipping-settings-js',
            EAEE_URL . 'assets/admin/js/shipping-settings-min.js',
            ['jquery', 'wp-color-picker'],
            file_exists(EAEE_PATH . 'assets/admin/js/shipping-settings-min.js') ? filemtime(EAEE_PATH . 'assets/admin/js/shipping-settings-min.js') : EAEE_VER,
            true
        );
        wp_localize_script('eaee-shipping-settings-js', 'eaee_shipping_vars', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('eaee_shipping_nonce')
        ]);
    }

    public static function ajax_search_orders()
    {
        $nonce = isset($_REQUEST['security']) ? sanitize_text_field(wp_unslash($_REQUEST['security'])) : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'search-orders')) {
            wp_send_json_error(['message' => 'Invalid nonce']);
        }

        if (!current_user_can('edit_shop_orders') && !current_user_can('manage_woocommerce') && !current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized']);
        }

        $term  = isset($_REQUEST['term']) ? sanitize_text_field(wp_unslash($_REQUEST['term'])) : '';
        $limit = 20;

        if ($term === '') {
            wp_send_json([]);
        }

        $results = [];

        if (ctype_digit($term)) {
            $order = wc_get_order((int)$term);
            if ($order) {
                $results[(string)$order->get_id()] = sprintf(
                    '#%d — %s (%s) — %s',
                    $order->get_id(),
                    $order->get_formatted_billing_full_name() ?: __('İsim yok', 'eafatura-e-arsiv-entegrasyon'),
                    $order->get_billing_email() ?: __('E-posta yok', 'eafatura-e-arsiv-entegrasyon'),
                    wc_get_order_status_name($order->get_status())
                );
                wp_send_json($results);
            }
        }

        $query_args = [
            'limit'        => $limit,
            'orderby'      => 'date',
            'order'        => 'DESC',
            'status'       => array_keys(wc_get_order_statuses()),
            'type'         => 'shop_order',
            'return'       => 'objects',
            'paginate'     => false,
            's'            => $term,
        ];

        $orders = wc_get_orders($query_args);

        if (empty($orders)) {
            $meta_keys = ['_billing_email', '_billing_first_name', '_billing_last_name', '_billing_company'];
            $meta_queries = [];
            foreach ($meta_keys as $mk) {
                $meta_queries[] = [
                    'key'     => $mk,
                    'value'   => $term,
                    'compare' => 'LIKE',
                ];
            }
            $orders = wc_get_orders([
                'limit'       => $limit,
                'meta_query'  => ['relation' => 'OR'] + $meta_queries,
                'status'      => array_keys(wc_get_order_statuses()),
                'type'        => 'shop_order',
                'orderby'     => 'date',
                'order'       => 'DESC',
                'return'      => 'objects',
            ]);
        }

        foreach ($orders as $order) {
            /** @var WC_Order $order */
            $results[(string)$order->get_id()] = sprintf(
                '#%d — %s (%s) — %s',
                $order->get_id(),
                $order->get_formatted_billing_full_name() ?: __('İsim yok', 'eafatura-e-arsiv-entegrasyon'),
                $order->get_billing_email() ?: __('E-posta yok', 'eafatura-e-arsiv-entegrasyon'),
                wc_get_order_status_name($order->get_status())
            );
        }

        wp_send_json($results);
    }

    public static function save_shipping_settings_callback()
    {
        check_ajax_referer('eaee_shipping_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Yetkisiz işlem.']);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
        $post = wp_unslash($_POST); // Input kopasını al, bundan sonra $_POST'a direkt dokunma.

        $integration_type = isset($post['integration_type']) ? sanitize_key($post['integration_type']) : '';

        $raw_form = isset($post['data']) ? (string) $post['data'] : '';
        $parsed_form = [];
        parse_str($raw_form, $parsed_form);

        $form_data = [];
        foreach ((array) $parsed_form as $field => $value) {
            $field = sanitize_key((string) $field);
            if ($field === '') {
                continue;
            }
            $form_data[$field] = ($field === 'sender_name')
                ? sanitize_text_field($value)
                : eaee_sanitize_secret($value);
        }

        if (empty($integration_type) || empty($form_data)) {
            wp_send_json_error(['message' => 'Eksik veri.']);
        }

        $res = EafaturaApi::save_shipping_credentials($integration_type, $form_data);

        if (isset($res['ok'], $res['json']['success']) && $res['ok'] && $res['json']['success'] === true) {

            update_option('eaee_shipping_company', explode('_', $integration_type)[0]);
            update_option('eaee_' . $integration_type . '_saved', true);

            self::refreshCustomerCache();

            wp_send_json_success();
        } else {
            $error_message = $res['json']['message'] ?? ($res['error'] ?? 'Bilinmeyen API hatası.');
            wp_send_json_error(['message' => $error_message]);
        }
    }

    /**
     * Kaydedilmiş kargo ayarlarını temizler.
     */
    public static function clear_shipping_settings_callback()
    {
        check_ajax_referer('eaee_shipping_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Yetkisiz işlem.']);
        }

        $integration_type = sanitize_key($_POST['integration_type'] ?? '');
        if (empty($integration_type)) {
            wp_send_json_error(['message' => 'Eksik veri.']);
        }

        // 1. ADIM: Önce Eafatura API'sine silme isteğini gönder
        $res = EafaturaApi::save_shipping_credentials($integration_type, [], true);

        // 2. ADIM: API'den gelen yanıtı kontrol et
        if (isset($res['ok'], $res['json']['success']) && $res['ok'] && $res['json']['success'] === true) {
            // 3. ADIM: Sadece API isteği başarılı olursa, yerel veritabanındaki seçenekleri sil
            eaee_delete_legacy_shipping_credentials();

            // Başarı bayrağını da sil
            delete_option('eaee_' . $integration_type . '_saved');

            $provider = explode('_', $integration_type)[0];
            if (!get_option('eaee_' . $provider . '_normal_saved') && !get_option('eaee_' . $provider . '_tahsilatli_saved')) {
                foreach (['eaee_default_shipping_integration', 'eaee_shipping_company'] as $legacy) {
                    if (explode('_', (string) get_option($legacy, ''))[0] === $provider) {
                        delete_option($legacy);
                    }
                }
            }

            self::refreshCustomerCache();

            wp_send_json_success();
        } else {
            // API isteği başarısız olursa, hata mesajını kullanıcıya göster
            $error_message = $res['json']['message'] ?? ($res['error'] ?? 'Ayarlar Eafatura sunucusundan silinirken bir hata oluştu.');
            wp_send_json_error(['message' => $error_message]);
        }
    }

    /**
     * "Bağlantıyı Yenile" (2.1.8.2; eski "Entegrasyonu Otomatik Başlat" formunun yerine): sitede Eafatura anahtarı yok ya da geçersizken yeni anahtar
     * oluşturulur ve Eafatura'ya kaydettirilir. Eafatura YALNIZ anahtarı değiştirir; otomatik fatura, KDV, sanal POS ve şifreleme ayarları
     * Eafatura.com panelinde kalır (eski form bunları her seferinde eziyordu).
     */
    public static function renew_connection_callback()
    {
        check_ajax_referer('eaee_settings_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Yetkisiz işlem.', 'eafatura-e-arsiv-entegrasyon')]);
        }

        $keys = EafaturaApi::create_woocommerce_api_keys();
        if (is_wp_error($keys)) {
            wp_send_json_error(['message' => __('WooCommerce API anahtarı oluşturulamadı: ', 'eafatura-e-arsiv-entegrasyon') . $keys->get_error_message()]);
        }

        $new_key_id = (int) ($keys['key_id'] ?? 0);
        $res        = EafaturaApi::renew_woo_keys((string) $keys['consumer_key'], (string) $keys['consumer_secret']);

        if (empty($res['ok'])) {
            // Eafatura açıkça reddettiyse yeni anahtar silinir; yanıt alınamadıysa (işlem tamamlanmış olabilir) bırakılır.
            if (eaee_api_response_rejected($res)) {
                eaee_remove_created_wc_api($new_key_id);
            }
            $message = $res['json']['message'] ?? $res['error'] ?? __('Eafatura sunucusu ile iletişim kurulamadı.', 'eafatura-e-arsiv-entegrasyon');
            wp_send_json_error(['message' => is_scalar($message) ? (string) $message : '']);
        }

        // Eafatura yeni anahtarı kaydetti: sonraki istekler (aşağıdaki yenileme dahil) onunla imzalanır; aynı adlı eski anahtarlar silinir.
        \EAEE\Services\RequestSigner::rememberConsumerKey((string) $keys['consumer_key']);
        eaee_delete_wc_api_keys('Eafatura Otomatik Entegrasyon Anahtarı', $new_key_id);
        delete_option('eaee_woo_keys_revoked');
        delete_transient(Options::CUSTOMER_DATA_TRANSIENT);
        Options::refreshCustomerData();

        $message = $res['json']['message'] ?? __('Eafatura bağlantınız yenilendi.', 'eafatura-e-arsiv-entegrasyon');
        wp_send_json_success([
            'message' => is_scalar($message) ? (string) $message : '',
            'warning' => !empty($res['json']['content']['warning']),
        ]);
    }

    public static function refresh_customer_data_callback()
    {
        check_ajax_referer('eaee_settings_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Yetkisiz işlem.']);
        }

        // ✅ Dashboard stats cache’i temizle
        if (class_exists('\\EAEE\\Admin\\DashboardAjax')) {
            \EAEE\Admin\DashboardAjax::clearDashboardCache();
        }

        $fresh_data = Options::refreshCustomerData();

        if (!is_wp_error($fresh_data) && !empty($fresh_data)) {
            wp_send_json_success($fresh_data);
        } else {
            $error_message = is_wp_error($fresh_data) ? $fresh_data->get_error_message() : 'API\'den veri alınamadı.';
            wp_send_json_error(['message' => $error_message]);
        }
    }

    /**
     * Tüm alanları yerel olarak kaydeder. Sadece KDV alanı güncelleniyorsa
     * ek olarak Eafatura API'sine istek gönderir.
     */
    public static function save_product_mapping_callback()
    {
        check_ajax_referer('eaee_mapping_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Yetkisiz işlem.']);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
        $post = wp_unslash($_POST);

        $product_id      = isset($post['product_id']) ? intval($post['product_id']) : 0;
        $field_to_update = isset($post['field_to_update']) ? sanitize_key($post['field_to_update']) : '';
        $field_value     = isset($post['field_value']) ? sanitize_text_field(trim((string) $post['field_value'])) : '';
        $is_delete       = isset($post['is_delete']) && 'true' === (string) $post['is_delete'];

        if (empty($product_id) || !($product = wc_get_product($product_id)) || empty($field_to_update)) {
            wp_send_json_error(['message' => 'Geçersiz veya eksik parametreler.']);
        }

        $meta_key = '_eaee_' . $field_to_update;

        // KDV Oranı alanı için özel işlem (API'ye gönderim)
        // KDV Oranı alanı için özel işlem (API'ye gönderim)
        if ($field_to_update === 'tax_rate') {
            $identifier = $product->get_sku() ?: $product_id;
            $identity_type = $product->get_sku() ? 'sku' : 'id';

            $api_response = EafaturaApi::update_product_tax_rate($identifier, $field_value, $identity_type, $is_delete);

            // --- BURADAN İTİBAREN DEĞİŞİYOR ---

            if (is_wp_error($api_response)) {
                wp_send_json_error(['message' => $api_response->get_error_message()]);
            }
            // KONTROL 1: Başarı durumunu 'ok' anahtarıyla kontrol et
            elseif (isset($api_response['ok']) && $api_response['ok'] === true) {
                // Başarılı yanıttaki veriyi ['json'] içinden al
                $saved_value = $api_response['json']['content']['taxRate'] ?? $field_value;
                update_post_meta($product_id, $meta_key, $saved_value);
                wp_send_json_success([
                    'message' => __('Ürün KDV oranı başarıyla kaydedildi.', 'eafatura-e-arsiv-entegrasyon'),
                    'saved_value' => $saved_value
                ]);
            }
            // Hata durumu
            else {
                // KONTROL 2: Hata mesajını ['json']['message'] yolundan al
                $error_message = $api_response['json']['message'] ?? $api_response['error'] ?? __('KDV oranı Eafatura sunucusuna gönderilirken bilinmeyen bir hata oluştu.', 'eafatura-e-arsiv-entegrasyon');
                wp_send_json_error(['message' => $error_message]);
            }
        }

        if ($field_to_update === 'trendyol_id') {
            if ($is_delete) {
                delete_post_meta($product_id, $meta_key);
                wp_send_json_success([
                    'message'     => __('Trendyol ID silindi.', 'eafatura-e-arsiv-entegrasyon'),
                    'saved_value' => '',
                ]);
            }

            if ($field_value === '' || !ctype_digit($field_value)) {
                wp_send_json_error(['message' => __('Trendyol ID yalnızca rakamlardan oluşmalıdır.', 'eafatura-e-arsiv-entegrasyon')]);
            }

            update_post_meta($product_id, $meta_key, $field_value);
            wp_send_json_success([
                'message'     => __('Trendyol ID kaydedildi.', 'eafatura-e-arsiv-entegrasyon'),
                'saved_value' => $field_value,
            ]);
        }

        wp_send_json_error(['message' => __('Desteklenmeyen alan.', 'eafatura-e-arsiv-entegrasyon')]);
    }

    public static function onboardingAssets()
    {
        wp_enqueue_style(
            'eaee-onb-style',
            EAEE_URL . 'assets/admin/css/onboarding-min.css',
            [],
            file_exists(EAEE_PATH . 'assets/admin/css/onboarding-min.css') ? filemtime(EAEE_PATH . 'assets/admin/css/onboarding-min.css') : EAEE_VER
        );
        wp_enqueue_script(
            'eaee-onb-js',
            EAEE_URL . 'assets/admin/js/onboarding-min.js',
            ['jquery'],
            file_exists(EAEE_PATH . 'assets/admin/js/onboarding-min.js') ? filemtime(EAEE_PATH . 'assets/admin/js/onboarding-min.js') : EAEE_VER,
            true
        );
        wp_localize_script('eaee-onb-js', 'EAEE_ONB', [
            'ajax'     => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('eaee_onb_nonce'),
            'redirect' => admin_url('admin.php?page=eafatura'),
            'i18n'     => [
                'required'        => __('Tüm alanlar zorunludur.', 'eafatura-e-arsiv-entegrasyon'),
                'error'           => __('Bir hata oluştu, lütfen tekrar deneyin.', 'eafatura-e-arsiv-entegrasyon'),
                'error_network'   => __('Ağ hatası. Lütfen internet bağlantınızı kontrol edin.', 'eafatura-e-arsiv-entegrasyon'),
                'done'            => __('Başarılı! Yönlendiriliyorsunuz...', 'eafatura-e-arsiv-entegrasyon'),
            ],
        ]);
    }

    public static function logTrackerAssets()
    {
        wp_enqueue_style(
            'eaee-settings-style',
            EAEE_URL . 'assets/admin/css/log-tracker-min.css',
            [],
            file_exists(EAEE_PATH . 'assets/admin/css/log-tracker-min.css') ? filemtime(EAEE_PATH . 'assets/admin/css/log-tracker-min.css') : EAEE_VER
        );

        wp_enqueue_script(
            'eaee-settings-js',
            EAEE_URL . 'assets/admin/js/log-tracker-min.js',
            ['jquery'],
            file_exists(EAEE_PATH . 'assets/admin/js/log-tracker-min.js') ? filemtime(EAEE_PATH . 'assets/admin/js/log-tracker-min.js') : EAEE_VER,
            true
        );

        wp_localize_script('eaee-settings-js', 'eaee_settings_vars', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('eaee_settings_nonce')
        ]);
    }

    public static function settingsAssets()
    {
        // CSS
        wp_enqueue_style(
            'eaee-settings-style',
            EAEE_URL . 'assets/admin/css/admin-settings-min.css',
            [],
            file_exists(EAEE_PATH . 'assets/admin/css/admin-settings-min.css') ? filemtime(EAEE_PATH . 'assets/admin/css/admin-settings-min.css') : EAEE_VER
        );


        // Custom JS
        wp_enqueue_script(
            'eaee-settings-js',
            EAEE_URL . 'assets/admin/js/admin-settings-min.js',
            ['jquery'],
            file_exists(EAEE_PATH . 'assets/admin/js/admin-settings-min.js') ? filemtime(EAEE_PATH . 'assets/admin/js/admin-settings-min.js') : EAEE_VER,
            true
        );

        $base_vars = [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('eaee_settings_nonce'),
        ];

        wp_localize_script('eaee-settings-js', 'eaee_settings_vars', $base_vars);
    }

    public static function generalAdminAssets($hook_suffix)
    {
        if ($hook_suffix === 'toplevel_page_eafatura') {
            wp_enqueue_style(
                'eaee-settings-style',
                EAEE_URL . 'assets/admin/css/admin-settings-min.css',
                [],
                file_exists(EAEE_PATH . 'assets/admin/css/admin-settings-min.css') ? filemtime(EAEE_PATH . 'assets/admin/css/admin-settings-min.css') : EAEE_VER
            );

            wp_enqueue_script(
                'eaee-settings-js',
                EAEE_URL . 'assets/admin/js/admin-settings-min.js',
                ['jquery'],
                file_exists(EAEE_PATH . 'assets/admin/js/admin-settings-min.js') ? filemtime(EAEE_PATH . 'assets/admin/js/admin-settings-min.js') : EAEE_VER,
                true
            );

            wp_localize_script('eaee-settings-js', 'eaee_settings_vars', [
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('eaee_settings_nonce')
            ]);
        }

        $screen    = function_exists('get_current_screen') ? get_current_screen() : null;
        $screen_id = $screen ? $screen->id : '';

        $is_shipping_label_page =
            (isset($_GET['page']) && sanitize_key($_GET['page']) === 'eaee_shipping_label')
            || ($screen_id && strpos($screen_id, 'eaee_shipping_label') !== false)
            || ($hook_suffix === 'admin_page_eaee_shipping_label')
            || ($hook_suffix === 'eafatura_page_eaee_shipping_label')
            || ($hook_suffix === 'woocommerce_page_eaee_shipping_label');

        if ($is_shipping_label_page) {
            // CSS
            wp_enqueue_style(
                'eaee-shipping-label-style',
                EAEE_URL . 'assets/admin/css/shipping-label-min.css',
                [],
                file_exists(EAEE_PATH . 'assets/admin/css/shipping-label-min.css') ? filemtime(EAEE_PATH . 'assets/admin/css/shipping-label-min.css') : EAEE_VER
            );

            wp_enqueue_script(
                'eaee-jsbarcode',
                EAEE_URL . 'assets/admin/vendor/js/jsBarcode.js',
                [],
                '3.12.1',
                true
            );

            wp_enqueue_script(
                'eaee-shipping-label-js',
                EAEE_URL . 'assets/admin/js/shipping-label-min.js',
                ['jquery', 'eaee-jsbarcode'],
                file_exists(EAEE_PATH . 'assets/admin/js/shipping-label-min.js') ? filemtime(EAEE_PATH . 'assets/admin/js/shipping-label-min.js') : EAEE_VER,
                true
            );
        }

        // --- SİPARİŞ LİSTESİ (HPOS + klasik) ---
        $wc_order_screen_ids = [
            'woocommerce_page_wc-orders',
            'woocommerce_page_wc-orders--orders',
            'woocommerce_page_wc-orders--shop-order',
        ];

        $is_classic_orders = (
            $hook_suffix === 'edit.php'
            && isset($_GET['post_type'])
            && sanitize_key($_GET['post_type']) === 'shop_order'
        );

        $is_hpos_orders = in_array($screen_id, $wc_order_screen_ids, true);

        if ($is_hpos_orders || $is_classic_orders) {
            $orders_js_path = EAEE_PATH . 'assets/admin/js/orders-actions-min.js';
            $orders_js_ver  = file_exists($orders_js_path) ? filemtime($orders_js_path) : EAEE_VER;

            wp_enqueue_script(
                'eaee-orders-actions',
                EAEE_URL . 'assets/admin/js/orders-actions-min.js',
                ['jquery'],
                $orders_js_ver,
                true
            );

            // Toplu gönderi barkodu: toplu eylemden dönüldüyse pencerenin planı (BulkBarcode). Yardımcıdır: hata verirse liste eskisi gibi açılır.
            $bulk_plan = null;
            try {
                if (class_exists('\\EAEE\\Admin\\BulkBarcode')) {
                    $bulk_plan = \EAEE\Admin\BulkBarcode::pendingPlan();
                }
            } catch (\Throwable $e) {
                $bulk_plan = null;
            }

            wp_localize_script('eaee-orders-actions', 'EAEE_ORDERS', [
                'ajax'  => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('eaee_row_action'),
                'bulk'  => $bulk_plan,
                'i18n'  => [
                    'creating' => __('Oluşturuluyor…', 'eafatura-e-arsiv-entegrasyon'),
                    'error'    => __('İşlem başarısız.', 'eafatura-e-arsiv-entegrasyon'),
                ],
            ]);

            $orders_css_path = EAEE_PATH . 'assets/admin/css/admin-min.css';
            if (file_exists($orders_css_path)) {
                wp_enqueue_style(
                    'eaee-orders-style',
                    EAEE_URL . 'assets/admin/css/admin-min.css',
                    [],
                    filemtime($orders_css_path)
                );
            }

            $upload_dir = wp_upload_dir();
            $file       = trailingslashit($upload_dir['basedir']) . 'eafatura-e-arsiv-entegrasyon/status-colors.css';
            $url        = trailingslashit($upload_dir['baseurl']) . 'eafatura-e-arsiv-entegrasyon/status-colors.css';

            if (file_exists($file)) {
                wp_enqueue_style(
                    'eaee-status-colors',
                    $url,
                    [],
                    filemtime($file)
                );
            }
        }
    }
    public static function manualPageAssets()
    {

        if (defined('WC_PLUGIN_FILE')) {
            $wc_base = plugins_url('', WC_PLUGIN_FILE);
            $wc_ver  = defined('WC_VERSION') ? WC_VERSION : '1.0.0';

            if (!wp_script_is('selectWoo', 'registered')) {
                wp_register_script(
                    'selectWoo',
                    $wc_base . '/assets/js/selectWoo/selectWoo.full.min-min.js',
                    array('jquery'),
                    $wc_ver,
                    true
                );
            }

            if (!wp_script_is('wc-enhanced-select', 'registered')) {
                wp_register_script(
                    'wc-enhanced-select',
                    $wc_base . '/assets/js/admin/wc-enhanced-select.min-min.js',
                    array('jquery', 'selectWoo'),
                    $wc_ver,
                    true
                );
            }

            if (!wp_style_is('select2', 'registered')) {
                wp_register_style(
                    'select2',
                    $wc_base . '/assets/css/select2.css',
                    array(),
                    $wc_ver
                );
            }

            if (wp_script_is('selectWoo', 'registered')) {
                wp_enqueue_script('selectWoo');
            }
            if (wp_script_is('wc-enhanced-select', 'registered')) {
                wp_enqueue_script('wc-enhanced-select');

                if (!wp_script_is('wc-enhanced-select', 'done')) { /* no-op; sadece okunabilirlik */
                }
                wp_localize_script('wc-enhanced-select', 'wc_enhanced_select_params', array(
                    'ajax_url'               => admin_url('admin-ajax.php'),
                    'search_products_nonce'  => wp_create_nonce('search-products'),
                    'search_customers_nonce' => wp_create_nonce('search-customers'),
                    'search_orders_nonce'    => wp_create_nonce('search-orders'),
                    'i18n_no_matches'        => __('Eşleşme bulunamadı', 'eafatura-e-arsiv-entegrasyon'),
                    'i18n_searching'         => __('Aranıyor…', 'eafatura-e-arsiv-entegrasyon'),
                    'i18n_load_more'         => __('Daha fazla sonuç yükleniyor…', 'eafatura-e-arsiv-entegrasyon'),
                ));
            }
            if (wp_style_is('select2', 'registered')) {
                wp_enqueue_style('select2');
            }
        }

        $css_path = EAEE_PATH . 'assets/admin/css/admin-manual-page-min.css';
        wp_enqueue_style(
            'eaee-admin-manual-page-style',
            EAEE_URL . 'assets/admin/css/admin-manual-page-min.css',
            [],
            file_exists($css_path) ? filemtime($css_path) : EAEE_VER
        );

        $js_path = EAEE_PATH . 'assets/admin/js/admin-manual-page-min.js';
        wp_enqueue_script(
            'eaee-admin-manual-page-script',
            EAEE_URL . 'assets/admin/js/admin-manual-page-min.js',
            ['jquery'],
            file_exists($js_path) ? filemtime($js_path) : EAEE_VER,
            true
        );

        wp_localize_script('eaee-admin-manual-page-script', 'eaee_manual_page_data', [
            'ajax_url'            => admin_url('admin-ajax.php'),
            'search_orders_nonce' => wp_create_nonce('search-orders'),
            'i18n_confirm_action' => __('Onaylıyorum', 'eafatura-e-arsiv-entegrasyon'),
            'i18n_processing'     => __('İşleniyor...', 'eafatura-e-arsiv-entegrasyon'),
            'i18n_unknown_error'  => __('Bilinmeyen bir hata oluştu.', 'eafatura-e-arsiv-entegrasyon'),
            'i18n_invoice_created' => __('Fatura Oluşturuldu', 'eafatura-e-arsiv-entegrasyon'),
            'i18n_invoice_failed' => __('Fatura Oluşturulamadı', 'eafatura-e-arsiv-entegrasyon'),
            'i18n_barcode_created' => __('Barkod Oluşturuldu', 'eafatura-e-arsiv-entegrasyon'),
            'i18n_barcode_failed' => __('Barkod Oluşturulamadı', 'eafatura-e-arsiv-entegrasyon'),
        ]);
    }


    public static function productManagementAssets()
    {
        wp_enqueue_style(
            'eaee-product-management-style',
            EAEE_URL . 'assets/admin/css/product-management-min.css',
            [],
            file_exists(EAEE_PATH . 'assets/admin/css/product-management-min.css') ? filemtime(EAEE_PATH . 'assets/admin/css/product-management-min.css') : EAEE_VER
        );

        wp_enqueue_script(
            'eaee-product-management-js',
            EAEE_URL . 'assets/admin/js/product-management-min.js',
            ['jquery'],
            file_exists(EAEE_PATH . 'assets/admin/js/product-management-min.js') ? filemtime(EAEE_PATH . 'assets/admin/js/product-management-min.js') : EAEE_VER,
            true
        );

        wp_localize_script('eaee-product-management-js', 'eaee_vars', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('eaee_mapping_nonce'),
        ]);
    }
}
