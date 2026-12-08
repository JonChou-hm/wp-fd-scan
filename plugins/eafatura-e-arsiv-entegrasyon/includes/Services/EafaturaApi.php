<?php

namespace EAEE\Services;

use EAEE\Repository\Options;

if (!defined('ABSPATH')) exit;

use WP_Error;

class EafaturaApi
{
    private const BASE = 'https://www.eafatura.com/api/wp-extension';

    public static function getDashboardStatsByPeriod(string $period)
    {
        $url = self::BASE . '/dashboard-stats?period=' . rawurlencode($period);

        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL'     => get_site_url(),
            'X-Uuid'       => get_option('eafatura_uuid'),
            'Content-Type' => 'application/json',
        ];

        return Http::get($url, $headers);
    }

    public static function getDashboardStatsByDays(int $days)
    {
        $url = self::BASE . '/dashboard-stats?days=' . (int)$days;

        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL'     => get_site_url(),
            'X-Uuid'       => get_option('eafatura_uuid'),
            'Content-Type' => 'application/json',
        ];

        return Http::get($url, $headers);
    }

    public static function getProductTrends(int $limit = 300, int $days = 30)
    {
        $url = self::BASE . '/product-trends?limit=' . max(1, min(500, $limit)) . '&days=' . max(7, min(90, $days));

        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL'     => get_site_url(),
            'X-Uuid'       => get_option('eafatura_uuid'),
            'Content-Type' => 'application/json',
        ];

        return Http::get($url, $headers, 20);
    }

    public static function update_default_company(string $company)
    {
        $url = self::BASE . '/update-default-shipping';
        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL' => get_site_url(),
            'X-Uuid' => get_option('eafatura_uuid')
        ];
        $payload = [
            'company'  => $company
        ];

        return Http::postJson($url, $payload, $headers);
    }


    public static function disconnect_gib()
    {
        $url = self::BASE . '/secure-logout';

        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL'     => get_site_url(),
            'X-Uuid'       => get_option('eafatura_uuid'),
            'Content-Type' => 'application/json',
        ];

        return Http::get($url, $headers);
    }

    public static function set_statuses(int $enable_status)
    {
        $url = self::BASE . '/get-woo-statuses?status=' . $enable_status;

        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL'     => get_site_url(),
            'X-Uuid'       => get_option('eafatura_uuid'),
            'Content-Type' => 'application/json',
        ];

        return Http::get($url, $headers);
    }
    /**
     * Pazar yerinden ürün yorumlarının çekilmesi için Eafatura API'sine istek gönderir.
     * Bu işlem asenkrondur; yorumlar daha sonra WooCommerce API ile geri gönderilecektir.
     * @param string $marketplace      'trendyol' veya 'hepsiburada'.
     * @param string $marketplace_product_id Pazar yerindeki ürün ID'si.
     */
    public static function getMarketplaceComments(string $marketplace, string $marketplace_product_id, string $woocommerce_product_id): array|WP_Error
    {
        $url = self::BASE . '/get-marketplace-comments';

        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL'     => get_site_url(),
            'X-Uuid'       => get_option('eafatura_uuid'),
            'Content-Type' => 'application/json',
        ];

        $payload = [
            'marketplace' => sanitize_text_field($marketplace),
            'product_id'  => sanitize_text_field($marketplace_product_id),
            'woocommerce_pid' => sanitize_text_field($woocommerce_product_id),
        ];

        $res = Http::postJson($url, $payload, $headers);

        if (is_wp_error($res)) {
            return $res;
        }

        if (isset($res['ok']) && $res['ok'] === true && isset($res['json'])) {
            return $res['json'];
        }

        $error_message = $res['error'] ?? ($res['json']['message'] ?? __('Pazar yeri yorum isteği gönderilirken bilinmeyen bir hata oluştu.', 'eafatura-e-arsiv-entegrasyon'));
        return new WP_Error('eaee_marketplace_comments_request_error', $error_message);
    }
    /**
     * Kargo API bilgilerini Eafatura Backendine kaydeder veya siler.
     * @param string $type      Entegrasyon türü (örn: 'yurtici_tahsilatli', 'mng_normal').
     * @param array  $credentials Formdan gelen API bilgileri.
     * @param bool   $is_delete Silme işlemi mi yapılıyor?
     */
    public static function save_shipping_credentials(string $type, array $credentials, bool $is_delete = false)
    {
        $url = self::BASE . '/save-shipping-credentials';
        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL' => get_site_url(),
            'X-Uuid' => get_option('eafatura_uuid')
        ];
        $payload = [
            'integrationType'  => $type,
            'credentials'      => $credentials,
            'delete'           => $is_delete,
        ];

        return Http::postJson($url, $payload, $headers);
    }

    public static function checkApiKey(?string $license_key = null): array
    {
        $key_to_check = $license_key ?? Options::getLicenseId();
        $headers = [
            'X-License-Id' => $key_to_check,
            'Site-URL' => get_site_url(),
            'Content-Type' => 'application/json',
        ];

        $url = self::BASE . '/check-api-key';
        $res = Http::get($url, $headers);

        return $res;
    }

    /** Ajax tarafının çağıracağı, JSON-safe payload üreten PUBLIC API */
    public static function prepareOrderPayload(int $order_id): int
    {
        return $order_id;
    }

    public static function strMsg($val): string
    {
        if (is_string($val)) return $val;
        if (is_scalar($val)) return (string) $val;
        return wp_json_encode($val, JSON_UNESCAPED_UNICODE);
    }

    public static function createWooInvoice(int $order_id): array
    {
        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL' => get_site_url(),
            'X-Uuid' => get_option('eafatura_uuid')
        ];

        return Http::postJson(self::BASE . '/create-woo-invoice', [
            'order_id' => $order_id
        ], $headers);
    }



    /**
     * @param string|null $branch_code İkincil gönderi şubesi seçildiyse kodu; Ana Şube'de null (alan isteğe hiç eklenmez).
     * @param bool|null   $branch_confirmed Çıkış şubesi penceresi gösterildi mi (true: müşteri seçti, Ana Şube dahil; false: sorulmadı).
     *                                      null (manuel/toplu ekranlar): alan gönderilmez, sunucu şube sormaz.
     */
    public static function createWooBarcode(int $order_id, ?string $company = null, ?string $branch_code = null, ?bool $branch_confirmed = null): array
    {
        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL' => get_site_url(),
            'X-Uuid' => get_option('eafatura_uuid')
        ];
        $body = ['order_id' => $order_id];
        if ($company !== null && $company !== '') {
            $body['company'] = $company;
        }
        if ($branch_code !== null && $branch_code !== '') {
            $body['branch_code'] = $branch_code;
        }
        if ($branch_confirmed !== null) {
            $body['branch_confirmed'] = $branch_confirmed ? 1 : 0;
        }

        return Http::postJson(self::BASE . '/create-woo-barcode', $body, $headers);
    }

    public static function create_woocommerce_api_keys()
    {
        global $wpdb;

        $user_id = get_current_user_id();
        if (!$user_id) {
            return new WP_Error('no_user', 'API anahtarı oluşturmak için geçerli bir kullanıcı bulunamadı.');
        }

        $description = 'Eafatura Otomatik Entegrasyon Anahtarı';

        $consumer_key    = 'ck_' . wc_rand_hash();
        $consumer_secret = 'cs_' . wc_rand_hash();

        $data = [
            'user_id'         => $user_id,
            'description'     => $description,
            'permissions'     => 'read_write',
            'consumer_key'    => wc_api_hash($consumer_key),
            'consumer_secret' => $consumer_secret,
            'truncated_key'   => substr($consumer_key, -7),
            'last_access'     => null
        ];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert(
            $wpdb->prefix . 'woocommerce_api_keys',
            $data,
            ['%d', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        if ($wpdb->last_error) {
            return new WP_Error('db_error', 'API anahtarları oluşturulurken veritabanı hatası oluştu: ' . $wpdb->last_error);
        }

        return [
            'key_id'          => (int) $wpdb->insert_id,
            'consumer_key'    => $consumer_key,
            'consumer_secret' => $consumer_secret,
        ];
    }

    /**
     * Ürünün KDV oranını Eafatura Backendine gönderir veya siler.
     * @param string|int $product_identifier Ürünün SKU'su veya ID'si.
     * @param string     $tax_rate           Girilen KDV oranı.
     * @param string     $identity_type      Tanımlayıcının türü ('sku' veya 'id').
     * @param bool       $is_delete          Silme işlemi mi yapılıyor?
     */
    public static function update_product_tax_rate($product_identifier, string $tax_rate, string $identity_type, bool $is_delete = false)
    {
        $url = self::BASE . '/update-woo-product-tax';
        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL' => get_site_url(),
            'X-Uuid' => get_option('eafatura_uuid')
        ];
        $payload = [
            'productIdentifier' => $product_identifier,
            'taxRate'           => $tax_rate,
            'identityType'      => $identity_type,
            'delete'            => $is_delete,
        ];

        return Http::postJson($url, $payload, $headers);
    }

    /**
     * "Bağlantıyı Yenile": sitedeki yeni Eafatura anahtarını Eafatura'ya kaydettirir. Eafatura anahtarı hesaba bağlı site adresinde dener ve
     * YALNIZ anahtarı değiştirir; otomatik fatura, KDV, sanal POS gibi ayarlar Eafatura.com panelinde kalır.
     */
    public static function renew_woo_keys(string $woo_consumer_key, string $woo_consumer_secret): array
    {
        return Http::postJson(self::BASE . '/renew-woo-keys', [
            'wooConsumerKey'    => $woo_consumer_key,
            'wooConsumerSecret' => $woo_consumer_secret,
        ], [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL'     => get_site_url(),
        ], 45);
    }

    /**
     * "Lisansı Kaldır": bu sitenin Eafatura'daki WooCommerce bağlantı kaydını sildirir. İmzalı olmalı (Eafatura bu işlemi imzasız kabul etmez),
     * bu yüzden sitedeki anahtarlar silinmeden ÖNCE çağrılır. Sitedeki webhook'ları eklenti kendisi siler.
     */
    public static function remove_woo_integration(): array
    {
        return Http::postJson(self::BASE . '/remove-woo-integration', [], [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL'     => get_site_url(),
        ], 20);
    }

    /**
     * === EAFATURA YENİ KULLANICI HESABI FONKSİYONU ===
     * @param array $user_data Formdan gelen kullanıcı bilgileri.
     * @return array|WP_Error API'den dönen yanıt.
     */
    public static function register_new_user(array $user_data)
    {
        // Eafatura.com Backend URL
        $url = self::BASE . '/register-new-user';

        $headers = [
            'Site-URL' => get_site_url()
        ];

        $payload = [
            'userData'  => $user_data
        ];

        return Http::postJson($url, $payload);
    }

    public static function queueWooOfflinePaymentSms(array $payload): array
    {
        $headers = [
            'X-License-Id' => Options::getLicenseId(),
            'Site-URL'     => get_site_url(),
            'X-Uuid'       => get_option('eafatura_uuid'),
        ];

        return Http::postJson(
            self::BASE . '/queue-woo-order-sms',
            $payload,
            $headers,
            20
        );
    }
}
