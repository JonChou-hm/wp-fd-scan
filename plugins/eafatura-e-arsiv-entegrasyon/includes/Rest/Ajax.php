<?php

namespace EAEE\Rest;

use EAEE\Repository\Options;
use EAEE\Services\EafaturaApi;

if (!defined('ABSPATH')) exit;

class Ajax
{
    public static function init()
    {
        add_action('wp_ajax_eaee_create_invoice', [self::class, 'createInvoice']);
        add_action('wp_ajax_eaee_create_barcode', [self::class, 'createBarcode']);
        add_action('wp_ajax_eaee_onb_existing', [self::class, 'handle_existing_license']);
        add_action('wp_ajax_eaee_onb_register', [self::class, 'handle_new_user_registration']);
        add_action('wp_ajax_eaee_get_marketplace_comments', [self::class, 'getMarketplaceCommentsAjaxHandler']); // <-- YENİ SATIR

        add_action('wp_ajax_eaee_manual_create_invoice', [self::class, 'handleManualCreateInvoice']);
        add_action('wp_ajax_eaee_manual_create_shipping_label', [self::class, 'handleManualCreateShippingLabel']);
        add_action('wp_ajax_eaee_toggle_pack_status', [__CLASS__, 'eaee_toggle_pack_status']);
        add_action('wp_ajax_eaee_get_dashboard_stats', ['EAEE\\Admin\\DashboardAjax', 'getStats']);
        add_action('wp_ajax_eaee_refresh_cod_live', ['EAEE\\Admin\\DashboardAjax', 'refreshCodLive']);
    }



    public static function eaee_toggle_pack_status()
    {
        self::checkCapabilitiesAndNonce();
        $order_id = self::getOrderId();

        $order = wc_get_order($order_id);
        if (! $order) {
            wp_send_json_error(['message' => __('Sipariş bulunamadı.', 'eafatura-e-arsiv-entegrasyon')]);
        }

        $current = $order->get_status();

        $new_status = ($current === 'ea-packed') ? 'processing' : 'ea-packed';

        $order->update_status($new_status);
        $order->save();

        $label = wc_get_order_status_name($new_status);

        $badge_html = sprintf(
            '<mark class="order-status status-%1$s"><span>%2$s</span></mark>',
            esc_attr($new_status),
            esc_html($label)
        );

        wp_send_json_success([
            'new_status' => $new_status,
            'badge_html' => $badge_html,
        ]);
    }
    public static function handleManualCreateInvoice()
    {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (empty($nonce) || ! wp_verify_nonce($nonce, 'eaee_manual_invoice_kargo_action')) {
            wp_send_json_error(['message' => __('Nonce doğrulama hatası.', 'eafatura-e-arsiv-entegrasyon')]);
            wp_die();
        }

        $order_id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;

        if (!$order_id) {
            wp_send_json_error(['message' => __('Geçerli bir sipariş ID\'si bulunamadı.', 'eafatura-e-arsiv-entegrasyon')]);
            wp_die();
        }

        $api_response_raw = EafaturaApi::createWooInvoice($order_id);

        if (is_wp_error($api_response_raw)) {
            set_transient('eaee_manual_action_notice', ['type' => 'error', 'message' => $api_response_raw->get_error_message()], 30);
            wp_send_json_error(['message' => $api_response_raw->get_error_message()]);
            wp_die();
        }

        $api_response_body = is_array($api_response_raw['json'] ?? null) ? $api_response_raw['json'] : [];
        $is_success = (bool)($api_response_body['success'] ?? false);
        $message = $api_response_body['message'] ?? ($api_response_body['data']['message'] ?? '');


        if ($is_success) {
            // Fatura isteği başarılı olduysa sipariş meta verisini güncelle
            if ($order = wc_get_order($order_id)) {
                $order->update_meta_data('eafatura_pdf_url', 'invoice_waiting');
                $order->save();
            }
            set_transient('eaee_manual_action_notice', ['type' => 'success', 'message' => $message], 30);
            wp_send_json_success(['message' => $message]);
            wp_die();
        } else {
            // API'den success false geldiyse hata mesajı göster
            $error_message = $message ?: ($api_response_raw['error'] ?? '') ?: __('Fatura oluşturulurken bir hata oluştu.', 'eafatura-e-arsiv-entegrasyon');
            set_transient('eaee_manual_action_notice', ['type' => 'error', 'message' => $error_message], 30);
            wp_send_json_error(['message' => $error_message]);
            wp_die();
        }
    }

    public static function handleManualCreateShippingLabel()
    {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (empty($nonce) || ! wp_verify_nonce($nonce, 'eaee_manual_invoice_kargo_action')) {
            wp_send_json_error(['message' => __('Nonce doğrulama hatası.', 'eafatura-e-arsiv-entegrasyon')]);
            wp_die();
        }

        $order_id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;

        if (!$order_id) {
            wp_send_json_error(['message' => __('Geçerli bir sipariş ID\'si bulunamadı.', 'eafatura-e-arsiv-entegrasyon')]);
            wp_die();
        }




        $requested_company = self::requestedCarrier();
        if ($requested_company === false) {
            wp_send_json_error(['message' => __('Geçersiz kargo firması.', 'eafatura-e-arsiv-entegrasyon')]);
            wp_die();
        }

        $api_response_raw = EafaturaApi::createWooBarcode($order_id, $requested_company);

        if (is_wp_error($api_response_raw)) {
            set_transient('eaee_manual_action_notice', ['type' => 'error', 'message' => $api_response_raw->get_error_message()], 30);
            wp_send_json_error(['message' => $api_response_raw->get_error_message()]);
            wp_die();
        }

        $api_response_body = is_array($api_response_raw['json'] ?? null) ? $api_response_raw['json'] : [];
        $is_success = (bool)($api_response_body['success'] ?? false);
        $message = $api_response_body['message'] ?? ($api_response_body['data']['message'] ?? '');
        $barcode = $api_response_body['eafatura_shipping_barcode'] ?? ($api_response_body['data']['eafatura_shipping_barcode'] ?? '');
        $company = $api_response_body['eafatura_shipping_company'] ?? ($api_response_body['data']['eafatura_shipping_company'] ?? '');
        $codAmount = $api_response_body['eafatura_shipping_cod_amount'] ?? ($api_response_body['data']['eafatura_shipping_cod_amount'] ?? '');
        $codType = $api_response_body['eafatura_shipping_cod_type'] ?? ($api_response_body['data']['eafatura_shipping_cod_type'] ?? '');
        $view_url = $api_response_body['view_url'] ?? ($api_response_body['data']['view_url'] ?? '');


        if ($is_success || ($barcode && $company)) { // Başarı veya barkod/firma bilgisi varsa başarılı say
            // Kargo barkodu isteği başarılı olduysa sipariş meta verilerini güncelle
            if ($order = wc_get_order($order_id)) {
                if ($barcode) $order->update_meta_data('eafatura_shipping_barcode', (string)$barcode);
                if ($company) $order->update_meta_data('eafatura_shipping_company', (string)$company);
                if ($codAmount) $order->update_meta_data('eafatura_shipping_cod_amount', (string)$codAmount);
                if ($codType) $order->update_meta_data('eafatura_shipping_cod_type', (string)$codType);
                $order->save();
            }

            set_transient('eaee_manual_action_notice', ['type' => 'success', 'message' => $message ?: __('Kargo barkodu başarıyla oluşturuldu!', 'eafatura-e-arsiv-entegrasyon')], 30);
            wp_send_json_success([
                'message'  => $message ?: __('Kargo barkodu başarıyla oluşturuldu!', 'eafatura-e-arsiv-entegrasyon'),
                'view_url' => (string)$view_url
            ]);
            wp_die();
        } else {
            // API'den success false geldiyse hata mesajı göster
            $error_message = $message ?: ($api_response_raw['error'] ?? '') ?: __('Kargo barkodu oluşturulurken bir hata oluştu.', 'eafatura-e-arsiv-entegrasyon');
            set_transient('eaee_manual_action_notice', ['type' => 'error', 'message' => $error_message], 30);
            wp_send_json_error(['message' => $error_message]);
            wp_die();
        }
    }
    /**
     * Pazar yeri yorum isteğini Eafatura API'sine iletmek için AJAX isteğini işler.
     * Eafatura, yorumları asenkron olarak WooCommerce API ile geri gönderecektir.
     */
    public static function getMarketplaceCommentsAjaxHandler()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Yetkisiz işlem', 'eafatura-e-arsiv-entegrasyon')]);
        }
        check_ajax_referer('eaee_mapping_nonce', 'nonce');

        $marketplace_type = sanitize_text_field(wp_unslash($_POST['marketplace'] ?? ''));
        $marketplace_product_id = sanitize_text_field(wp_unslash($_POST['marketplace_product_id'] ?? ''));
        $product_id = sanitize_text_field(wp_unslash($_POST['product_id'] ?? ''));

        if (empty($marketplace_type) || empty($marketplace_product_id) || empty($product_id)) {
            wp_send_json_error(['message' => __('Pazar yeri veya ürün ID eksik.', 'eafatura-e-arsiv-entegrasyon')]);
        }

        $api_response = \EAEE\Services\EafaturaApi::getMarketplaceComments($marketplace_type, $marketplace_product_id, $product_id);

        if (is_wp_error($api_response)) {
            wp_send_json_error(['message' => $api_response->get_error_message()]);
        } elseif (isset($api_response['success']) && $api_response['success'] === true) {
            $message_to_send = $api_response['count'] ?? __('Pazar yeri yorum isteği başarıyla gönderildi.', 'eafatura-e-arsiv-entegrasyon');

            wp_send_json_success([
                'message' => $message_to_send,
                'marketplace' => $marketplace_type,
                'marketplace_product_id' => $marketplace_product_id,
            ]);
        } else {
            $error_message = $api_response['message'] ?? __('Pazar yeri yorum isteği gönderilirken bir hata oluştu.', 'eafatura-e-arsiv-entegrasyon');
            wp_send_json_error(['message' => $error_message]);
        }
    }

    private static function checkCapabilitiesAndNonce(string $nonce_action = 'eaee_row_action'): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Yetkisiz işlem', 'eafatura-e-arsiv-entegrasyon')]);
        }
        check_ajax_referer($nonce_action);
    }

    /**
     * Sipariş ID'sini döndürür
     */
    private static function getOrderId(): int
    {
        // Nonce doğrulaması bu metodu çağıran fonksiyonlarda (check_ajax_referer veya manuel wp_verify_nonce) yapılıyor.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the calling methods before reading $_POST.
        $id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;
        if (!$id) wp_send_json_error(['message' => __('Geçersiz sipariş', 'eafatura-e-arsiv-entegrasyon')]);
        return $id;
    }

    private static function labelUrl(int $order_id): string
    {
        return admin_url('admin.php?page=eaee_shipping_label&order_id=' . $order_id . '&_wpnonce=' . wp_create_nonce('kargo_barkodu_nonce'));
    }

    public static function createInvoice()
    {
        self::checkCapabilitiesAndNonce();
        $order_id = self::getOrderId();

        $order = wc_get_order($order_id);
        if (!$order) {
            wp_send_json_error(['message' => __('Sipariş bulunamadı.', 'eafatura-e-arsiv-entegrasyon')]);
        }

        $existing_invoice = trim((string) $order->get_meta('eafatura_pdf_url'));
        if ($existing_invoice !== '') {
            $waiting = ($existing_invoice === 'invoice_waiting');
            wp_send_json_success([
                'state'       => $waiting ? 'waiting' : 'ready',
                'already'     => true,
                'invoice_url' => $waiting ? '' : $existing_invoice,
                'message'     => $waiting
                    ? __('Bu sipariş için fatura isteği daha önce alındı, PDF hazırlanıyor.', 'eafatura-e-arsiv-entegrasyon')
                    : __('Bu sipariş için fatura zaten oluşturulmuş.', 'eafatura-e-arsiv-entegrasyon'),
            ]);
        }

        $res  = \EAEE\Services\EafaturaApi::createWooInvoice($order_id);
        $body = is_array($res['json'] ?? null) ? $res['json'] : [];
        $ok      = (bool)($body['success'] ?? $body['success'] ?? false);
        $message = $body['message'] ?? ($body['data']['message'] ?? '');
        if ($ok) {
            $order->update_meta_data('eafatura_pdf_url', 'invoice_waiting');
            $order->save();
            wp_send_json_success([
                'state'   => 'waiting',
                'message' => $message ?: __('Fatura isteği alındı, PDF hazırlanıyor.', 'eafatura-e-arsiv-entegrasyon'),
            ]);
        }
        $err = $res['error'] ?? $message ?: __('İşlem başarısız', 'eafatura-e-arsiv-entegrasyon');
        wp_send_json_error([
            'message'   => is_scalar($err) ? (string)$err : wp_json_encode($err, JSON_UNESCAPED_UNICODE),
            'uncertain' => eaee_api_response_uncertain($res),
        ]);
    }

    private static function requestedCarrier()
    {
        if (!isset($_POST['company'])) {
            return null;
        }

        $company = is_string($_POST['company']) ? sanitize_key(wp_unslash($_POST['company'])) : '';
        if ($company === '') {
            return is_string($_POST['company']) ? null : false;
        }

        return \EAEE\Services\ShippingCarriers::isAvailable($company) ? $company : false;
    }

    /** Çıkış şubesi penceresinden gelen ikincil şube kodu; Ana Şube'de (ya da alan yoksa) null. */
    private static function requestedBranch(): ?string
    {
        // Nonce createBarcode() başında doğrulanıyor.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!isset($_POST['branch_code']) || !is_string($_POST['branch_code'])) {
            return null;
        }

        $code = trim(sanitize_text_field(wp_unslash($_POST['branch_code'])));

        return $code === '' ? null : substr($code, 0, 60);
    }

    /** Çıkış şubesi penceresi gösterildi mi: '1' = müşteri seçti (Ana Şube dahil), '0' = sorulmadı, alan yok = null. */
    private static function branchConfirmed(): ?bool
    {
        // Nonce createBarcode() başında doğrulanıyor.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!isset($_POST['branch_confirmed']) || !is_string($_POST['branch_confirmed'])) {
            return null;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        return trim(wp_unslash($_POST['branch_confirmed'])) === '1';
    }

    public static function createBarcode()
    {
        self::checkCapabilitiesAndNonce();
        $order_id = self::getOrderId();

        $order = wc_get_order($order_id);
        if (!$order) {
            wp_send_json_error(['message' => __('Sipariş bulunamadı.', 'eafatura-e-arsiv-entegrasyon')]);
        }

        if (trim((string) $order->get_meta('eafatura_shipping_barcode')) !== '' && trim((string) $order->get_meta('eafatura_shipping_company')) !== '') {
            wp_send_json_success([
                'already'  => true,
                'view_url' => self::labelUrl($order_id),
                'message'  => __('Bu sipariş için gönderi barkodu zaten oluşturulmuş.', 'eafatura-e-arsiv-entegrasyon'),
            ]);
        }

        $company_code = self::requestedCarrier();
        if ($company_code === false) {
            wp_send_json_error(['message' => __('Geçersiz kargo firması.', 'eafatura-e-arsiv-entegrasyon')]);
        }

        $res  = \EAEE\Services\EafaturaApi::createWooBarcode($order_id, $company_code, self::requestedBranch(), self::branchConfirmed());
        $body = is_array($res['json'] ?? null) ? $res['json'] : [];
        $ok        = (bool) (
            $body['success']
            ?? ($body['data']['success'] ?? false)
        );
        $message   = $body['message'] ?? ($body['data']['message'] ?? '');
        $barcode   = $body['eafatura_shipping_barcode'] ?? ($body['data']['eafatura_shipping_barcode'] ?? '');
        $company   = $body['eafatura_shipping_company'] ?? ($body['data']['eafatura_shipping_company'] ?? '');
        $codAmount = $body['eafatura_shipping_cod_amount'] ?? ($body['data']['eafatura_shipping_cod_amount'] ?? '');
        $codType   = $body['eafatura_shipping_cod_type'] ?? ($body['data']['eafatura_shipping_cod_type'] ?? '');
        // İkincil çıkış şubesi seçildiyse backend şube ADINI döner; yazdırılabilir barkodda basılır (Ana Şube'de gelmez).
        $branchName = $body['eafatura_shipping_branch_name'] ?? ($body['data']['eafatura_shipping_branch_name'] ?? '');
        $view_url  = $body['view_url'] ?? ($body['data']['view_url'] ?? '');
        // Eafatura PROVASI (yalnız Eafatura'nın iç deneme hesabında açılır): barkod açılmadı; siparişe barkod, durum ya da not yazılmaz.
        if ($ok && !empty($body['simulated'])) {
            wp_send_json_success([
                'simulated' => true,
                'message'   => is_scalar($message) && (string) $message !== '' ? (string) $message : __('PROVA: barkod oluşturulmuş sayıldı.', 'eafatura-e-arsiv-entegrasyon'),
            ]);
        }
        if ($ok || ($barcode && $company)) {
            if ($barcode) $order->update_meta_data('eafatura_shipping_barcode', (string)$barcode);
            if ($company) $order->update_meta_data('eafatura_shipping_company', (string)$company);
            if ($codAmount) $order->update_meta_data('eafatura_shipping_cod_amount', (string)$codAmount);
            if ($codType) $order->update_meta_data('eafatura_shipping_cod_type', (string)$codType);
            if (is_scalar($branchName) && trim((string) $branchName) !== '') {
                $order->update_meta_data('eafatura_shipping_branch_name', sanitize_text_field((string) $branchName));
            }
            $auto_packed    = (int) get_option('eaee_auto_packed_active', 0);
            $shipped_status = (int) get_option('eaee_enable_shipped_status', 0);

            if ($auto_packed && $shipped_status) {
                $order->update_status('ea-packed');
            }
            $order->save();
            if (!$view_url) {
                $view_url = self::labelUrl($order_id);
            }
            wp_send_json_success([
                'view_url' => (string)$view_url,
                'message'  => $message ?: __('Barkod oluşturuldu', 'eafatura-e-arsiv-entegrasyon'),
            ]);
        }
        // Eafatura hesapta ikincil çıkış şubesi olduğunu söylüyor ama pencere açılmadan gelindi (şube bilgisi önbellekte yoktu/eskiydi):
        // barkod OLUŞTURULMADI; arayüz pencereyi açıp isteği şube seçimiyle yeniden gönderir.
        if (($body['error_code'] ?? '') === 'branch_required' && is_array($body['branch'] ?? null)) {
            $ask_company = is_scalar($body['branch']['company'] ?? null) ? trim((string) $body['branch']['company']) : '';
            $ask_code    = is_scalar($body['branch']['code'] ?? null) ? trim((string) $body['branch']['code']) : '';
            $ask_name    = is_scalar($body['branch']['name'] ?? null) ? trim((string) $body['branch']['name']) : '';

            if ($ask_code !== '' && $ask_name !== '') {
                // Sonraki sayfa yüklemelerinde düğmeler baştan şube bilgisiyle çizilsin.
                delete_transient('eaee_customer_data_cache');
                try {
                    \EAEE\Repository\Options::refreshCustomerData();
                } catch (\Throwable $e) {
                    // Tazeleme başarısızsa önbellek zaten silindi; bir sonraki sayfa yüklemesinde yeniden çekilir.
                }

                wp_send_json_error([
                    'message'         => __('Çıkış şubenizi seçmeniz gerekiyor.', 'eafatura-e-arsiv-entegrasyon'),
                    'branch_required' => true,
                    'branch'          => [
                        'company'       => $ask_company,
                        'company_label' => \EAEE\Services\ShippingCarriers::label($ask_company),
                        'code'          => $ask_code,
                        'name'          => $ask_name,
                    ],
                ]);
            }
        }

        $err = $res['error'] ?? $message ?: __('İşlem başarısız', 'eafatura-e-arsiv-entegrasyon');

        // Seçilen çıkış şubesi Eafatura'daki kayıtla uyuşmuyor: şube bilgisi eskimiş demektir, önbelleği tazele.
        if (($body['error_code'] ?? '') === 'sender_branch_invalid') {
            delete_transient('eaee_customer_data_cache');
            try {
                \EAEE\Repository\Options::refreshCustomerData();
            } catch (\Throwable $e) {
                // Tazeleme başarısızsa önbellek zaten silindi; bir sonraki sayfa yüklemesinde yeniden çekilir.
            }
            $err = (is_scalar($err) ? (string) $err : '') . ' ' . __('Şube bilgileriniz güncellendi, sayfayı yenileyip tekrar deneyin.', 'eafatura-e-arsiv-entegrasyon');
        }

        wp_send_json_error([
            'message'   => is_scalar($err) ? (string)$err : wp_json_encode($err, JSON_UNESCAPED_UNICODE),
            'uncertain' => eaee_api_response_uncertain($res),
        ]);
    }

    public static function handle_new_user_registration()
    {
        check_ajax_referer('eaee_onb_nonce', '_wpnonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Yetkisiz istek.']);
        }
        $form_data = [
            'first_name'        => sanitize_text_field(wp_unslash($_POST['first_name'] ?? '')),
            'last_name'         => sanitize_text_field(wp_unslash($_POST['last_name'] ?? '')),
            'password'          => eaee_sanitize_secret(wp_unslash($_POST['password'] ?? ''), false),
            'email'             => sanitize_email(wp_unslash($_POST['email'] ?? '')),
            'phone'             => sanitize_text_field(wp_unslash($_POST['phone'] ?? '')),
            'taxno'             => sanitize_text_field(wp_unslash($_POST['taxno'] ?? '')),
            'efatura'           => sanitize_key(wp_unslash($_POST['efatura'] ?? 'hayir')),
            'efatura_email'     => sanitize_email(wp_unslash($_POST['efatura_email'] ?? '')),
            'efatura_password'  => eaee_sanitize_secret(wp_unslash($_POST['efatura_password'] ?? '')),
            'gib_user'          => sanitize_text_field(wp_unslash($_POST['gib_user'] ?? '')),
            'gib_password'      => eaee_sanitize_secret(wp_unslash($_POST['gib_password'] ?? '')),
            'tax_rate'      => sanitize_text_field(wp_unslash($_POST['tax_rate'] ?? '')),
            'terms' => isset($_POST['terms']) ? 1 : 0,
        ];
        // Sipariş durumu eşleştirmelerini de forma ekle
        $status_groups = ['new', 'inprogress', 'shipped', 'delivered'];
        foreach ($status_groups as $group) {
            $post_key = 'eaee_status_' . $group;
            // $_POST'tan gelen değerler dizi ise hepsini sanitize et
            $raw_values = isset($_POST[$post_key]) ? (array) wp_unslash($_POST[$post_key]) : [];
            $form_data[$post_key] = array_map('sanitize_text_field', $raw_values);
        }
        if ($form_data['password'] === '') {
            wp_send_json_error(['message' => __('Şifre alanı zorunludur.', 'eafatura-e-arsiv-entegrasyon')]);
        }
        $keys = eaee_create_rest_api_keys();
        if (!$keys) {
            wp_send_json_error([
                'message' => 'REST API anahtarı oluşturulamadı.'
            ]);
        }
        $new_key_id = (int) ($keys['key_id'] ?? 0);
        $form_data['woocommerce_consumer_key']    = $keys['consumer_key'];
        $form_data['woocommerce_consumer_secret'] = $keys['consumer_secret'];
        $form_data['woocommerce_site_url']        = home_url();
        $res = EafaturaApi::register_new_user($form_data);
        if (isset($res['ok'], $res['json']['success']) && $res['ok'] && $res['json']['success'] === true) {
            $content = $res['json']['content'] ?? [];
            $license_id = $content['license_id'] ?? '';
            if ($license_id) {
                Options::setLicenseId($license_id);
                Options::set(sanitize_key('eafatura_uuid'), sanitize_text_field($content['uuid']));
                Options::setCustomerData($content);
                // Eafatura bu anahtarı yeni hesabın WooCommerce bağlantısı olarak kaydetti: istekler onunla imzalanır.
                \EAEE\Services\RequestSigner::rememberConsumerKey((string) $keys['consumer_key']);
                eaee_delete_wc_api_keys('Eafatura.com', $new_key_id, get_current_user_id());
                delete_option('eaee_woo_keys_revoked');
                wp_send_json_success(['message' => __('Hesap başarıyla oluşturuldu! Yönlendiriliyorsunuz...', 'eafatura-e-arsiv-entegrasyon')]);
            } else {
                wp_send_json_error(['message' => __('API\'den geçerli bir lisans anahtarı alınamadı.', 'eafatura-e-arsiv-entegrasyon')]);
            }
        } else {
            if (eaee_api_response_rejected($res)) {
                eaee_remove_created_wc_api($new_key_id);
            }
            $error_message = $res['json']['message'] ?? ($res['error'] ?? __('Kayıt sırasında bilinmeyen bir hata oluştu.', 'eafatura-e-arsiv-entegrasyon'));
            wp_send_json_error(['message' => $error_message]);
        }
    }

    /**
     * Mevcut lisansı doğrular
     */
    public static function handle_existing_license()
    {
        check_ajax_referer('eaee_onb_nonce', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Yetkisiz istek.', 'eafatura-e-arsiv-entegrasyon')]);
        }

        try {
            $license = sanitize_text_field(wp_unslash($_POST['license'] ?? ''));

            if (empty($license)) {
                wp_send_json_error(['message' => __('Lütfen lisans anahtarınızı girin.', 'eafatura-e-arsiv-entegrasyon')]);
            }

            $res = EafaturaApi::checkApiKey($license);

            if (isset($res['ok'], $res['json']['success']) && $res['ok'] && $res['json']['success'] === true) {

                $content = $res['json']['content'] ?? [];

                // 1. Lisansı kalıcı olarak kaydet
                Options::setLicenseId($license);
                Options::set(sanitize_key('eafatura_uuid'), sanitize_text_field($content['uuid']));

                // 2. Genel müşteri verilerini (kargo hariç) Options sınıfı üzerinden önbelleğe (transient) al
                $customer_data_for_transient = $content;
                if (isset($customer_data_for_transient['shipping_settings'])) {
                    unset($customer_data_for_transient['shipping_settings']);
                }
                Options::setCustomerData($customer_data_for_transient);

                if (!empty($content['shipping_settings']) && is_array($content['shipping_settings'])) {
                    $allowed_shipping_keys = [
                        'eaee_yurtici_normal_saved',
                        'eaee_yurtici_tahsilatli_saved',
                        'eaee_mng_normal_saved',
                        'eaee_mng_tahsilatli_saved',
                        'eaee_aras_normal_saved',
                        'eaee_aras_tahsilatli_saved',
                        'eaee_shipping_company',
                    ];

                    // Silinmesi gerekenleri başlangıçta tüm allowed listeye koy
                    $to_delete = array_fill_keys($allowed_shipping_keys, true);

                    foreach ($content['shipping_settings'] as $key => $value) {
                        if (in_array($key, $allowed_shipping_keys, true)) {
                            update_option(sanitize_key($key), sanitize_text_field($value));
                            unset($to_delete[$key]); // gelen key => silme listeden çıkar
                        }
                    }

                    // Geriye kalanlar API'den gelmeyen -> sil
                    foreach (array_keys($to_delete) as $key) {
                        delete_option($key);
                    }
                }

                eaee_delete_legacy_shipping_credentials();

                // Eafatura'nın kayıtlı anahtarı bu sitede duruyor (ör. bağlantı panelden yeniden kuruldu): eski "anahtarlar iptal edildi" işareti geçersiz.
                if (\EAEE\Services\RequestSigner::canSign()) {
                    delete_option('eaee_woo_keys_revoked');
                }
                delete_option('eaee_removal_notice');
                Options::clearLinkRemoved();

                wp_send_json_success(['message' => __('Lisans doğrulandı ve ayarlarınız yüklendi. Yönlendiriliyorsunuz...', 'eafatura-e-arsiv-entegrasyon')]);
            } elseif (!empty($res['json']['content']['signature_required']) && !\EAEE\Services\RequestSigner::canSign()) {
                // Lisans bu siteye bağlı (Eafatura önce lisansı ve siteyi doğrular, imzayı ondan sonra ister) ama sitede Eafatura'nın WooCommerce
                // anahtarı yok (ör. önceki "Lisansı Kaldır" sildi): istek imzalanamaz. Lisans kaydedilir; ayarlar sayfasındaki "Entegrasyonu Otomatik
                // Başlat" yeni anahtarı oluşturur, Eafatura onu bağlantı testiyle doğrulayıp kaydeder.
                Options::setLicenseId($license);
                delete_option('eafatura_uuid');
                delete_transient('eaee_customer_data_cache');
                delete_option('eaee_removal_notice');
                Options::clearLinkRemoved();

                wp_send_json_success(['message' => __('Lisansınız bu siteye bağlı ancak sitenizde Eafatura bağlantı anahtarı bulunamadı. Açılan sayfada "Bağlantıyı Yenile" düğmesine basın. Yönlendiriliyorsunuz...', 'eafatura-e-arsiv-entegrasyon')]);
            } else {
                $error_message = $res['json']['message'] ?? ($res['error'] ?? __('Doğrulama başarısız. Lütfen anahtarınızı kontrol edin.', 'eafatura-e-arsiv-entegrasyon'));
                wp_send_json_error(['message' => $error_message]);
            }
        } catch (\Exception $e) {
            wp_send_json_error(['message' => 'Sunucuda bir hata oluştu: ' . $e->getMessage()]);
        }
    }
}
