<?php

namespace EAEE\Repository;

use EAEE\Services\EafaturaApi;
use WP_Error;

if (!defined('ABSPATH')) exit;

/**
 * Transient API
 * Veriler 6 saat boyunca önbellekte tutulur.
 */
class Options
{
    const CUSTOMER_DATA_TRANSIENT = 'eaee_customer_data_cache';
    const LAST_UPDATE_TRANSIENT   = 'eaee_last_api_update_time';
    const TRANSIENT_EXPIRATION    = 6 * HOUR_IN_SECONDS; // 6 saat

    const PENDING_TERMS_EXPIRATION = 5 * MINUTE_IN_SECONDS;


    /**
     * WordPress'in get_option fonksiyonunu kullanır.
     *
     * @param string $key Seçenek anahtarı.
     * @param mixed $default Varsayılan değer, seçenek bulunamazsa.
     * @return mixed Seçenek değeri veya varsayılan değer.
     */
    public static function get(string $key, $default = null)
    {
        return get_option($key, $default);
    }

    /**
     * @param string $key Seçenek anahtarı.
     * @param mixed $value Kaydedilecek değer.
     * @return bool İşlem başarılıysa true, değilse false.
     */
    public static function set(string $key, $value): bool
    {
        return update_option(
            $key,
            $value
        );
    }

    // --- LİSANS ID FONKSİYONLARI ---
    public static function getLicenseId(): string
    {
        return sanitize_text_field(get_option('eaee_license_id', ''));
    }
    public static function setLicenseId(string $id): bool
    {
        return update_option('eaee_license_id', sanitize_text_field($id));
    }

    // --- BAĞLANTI DURUMU ---
    const OPTION_LINK_REMOVED = 'eaee_link_removed';

    /**
     * Eafatura bu sitenin bağlantısını tanımıyor (Eafatura.com panelinden kaldırıldı ya da hesap yok). Http işaretler, kayıtlı lisansla gelen
     * ilk başarılı yanıt kaldırır. İşaretliyken eklenti bağlı görünmez: ayarlar sayfası durumu söyler, sipariş listesi düğmeleri gizlenir.
     */
    public static function linkRemoved(): bool
    {
        return get_option(self::OPTION_LINK_REMOVED, false) !== false;
    }

    public static function clearLinkRemoved(): void
    {
        if (self::linkRemoved()) {
            delete_option(self::OPTION_LINK_REMOVED);
        }
    }

    // --- MÜŞTERİ VERİSİ FONKSİYONLARI ---

    /**
     * @param array $data API'den gelen müşteri verisi.
     * @return bool Başarılı ise true.
     */
    public static function setCustomerData(array $data): bool
    {
        $pending = self::hasPendingTerms($data);
        self::set('eaee_terms_pending', $pending ? 'yes' : 'no');

        return set_transient(
            self::CUSTOMER_DATA_TRANSIENT,
            $data,
            $pending ? self::PENDING_TERMS_EXPIRATION : self::TRANSIENT_EXPIRATION
        );
    }

    public static function hasPendingTerms(array $data): bool
    {
        return !empty($data['term_sign_url']) && !empty($data['term_date']) && !empty($data['term_url']);
    }

    /**
     * Müşteri verisini önce önbellekten (transient) okumayı dener.
     * Önbellekte yoksa API'den çeker ve önbelleğe alır.
     */
    public static function getCustomerData(): array
    {
        $cached_data = get_transient(self::CUSTOMER_DATA_TRANSIENT);
        if ($cached_data !== false && is_array($cached_data)) {
            return $cached_data;
        }
        $refreshed_data = self::refreshCustomerData();
        // Sadece başarılı sonuçları döndür, hataları dizi olarak döndürme
        return is_wp_error($refreshed_data) ? [] : $refreshed_data;
    }

    /**
     * API'den veriyi zorla çeker, önbelleği günceller ve veriyi döndürür.
     */
    public static function refreshCustomerData()
    {
        $api_response = self::fetchDataFromApi();

        if (is_wp_error($api_response)) {
            return $api_response;
        }

        if (is_array($api_response)) {
            // Lisans "Zaten Üyeyim"de anahtarsız kaydedildiyse (bkz. Ajax::handle_existing_license) kullanıcı kimliği ilk başarılı yanıttan gelir.
            if (!empty($api_response['uuid']) && is_scalar($api_response['uuid'])) {
                self::set('eafatura_uuid', sanitize_text_field((string) $api_response['uuid']));
            }
            self::setCustomerData($api_response);
            set_transient(self::LAST_UPDATE_TRANSIENT, time(), self::TRANSIENT_EXPIRATION);
            return $api_response;
        }

        return new WP_Error('unknown_api_error', 'API\'den beklenmedik bir formatta yanıt alındı.');
    }

    /**
     * Eafatura API'sine istek atarak müşteri verisini çeker.
     */
    private static function fetchDataFromApi()
    {
        $wrapped_response = EafaturaApi::checkApiKey();

        if (is_wp_error($wrapped_response)) {
            return $wrapped_response;
        }

        if (isset($wrapped_response['ok']) && $wrapped_response['ok'] === true && isset($wrapped_response['json']) && is_array($wrapped_response['json'])) {
            $response = $wrapped_response['json'];
        } else {
            $error_message = $wrapped_response['error'] ?? 'API ile iletişim kurulamadı veya yanıt formatı bozuk.';
            return new WP_Error('http_client_error', $error_message);
        }

        if (isset($response['success']) && $response['success'] === true && !empty($response['content'])) {
            return (array) $response['content'];
        }

        $error_message = $response['message'] ?? 'API\'den bilinmeyen bir hata mesajı alındı.';
        return new WP_Error('api_failure', $error_message);
    }
}
