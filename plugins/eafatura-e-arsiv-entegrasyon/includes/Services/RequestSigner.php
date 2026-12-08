<?php

namespace EAEE\Services;

use EAEE\Repository\Options;

if (!defined('ABSPATH')) exit;

/**
 * Eafatura API isteklerinin imzası (2.1.8.0). Eafatura tarafındaki karşılığı: App\Services\WooCommerce\PluginRequestAuth.
 *
 * Gizli anahtar, Eafatura bağlantısının WooCommerce REST anahtarının gizli kısmıdır (wp_woocommerce_api_keys.consumer_secret); aynı anahtar
 * Eafatura'da da kayıtlıdır, satıcının bir şey girmesi gerekmez. Hangi satır olduğu, Eafatura'nın yanıtlarda gönderdiği X-Eafatura-Key-Hint
 * başlığından öğrenilir (consumer key'in son 7 karakteri = WooCommerce truncated_key). Anahtar bulunamazsa istek imzasız gider; Eafatura bu
 * sitede daha önce imza görmediyse kabul eder, gördüyse yeni ipucuyla birlikte reddeder ve Http bir kez imzalı tekrar dener.
 */
class RequestSigner
{
    const SCHEME        = 'eaee-v1';
    const OPTION_HINT   = 'eaee_wc_key_hint';
    const OPTION_OFFSET = 'eaee_clock_offset';

    /** @var array<string, array{hint:string,secret:string}|null> */
    private static array $keys = [];

    /**
     * İmza başlıkları (anahtar yoksa yalnız sürüm başlığı).
     *
     * @return array<string,string>
     */
    public static function headers(string $method, string $url, string $body, string $license_id): array
    {
        $headers = ['X-Eafatura-Plugin' => defined('EAEE_VER') ? (string) EAEE_VER : ''];

        $key = self::key();
        if ($key === null || $license_id === '') {
            return $headers;
        }

        $timestamp = time() + (int) Options::get(self::OPTION_OFFSET, 0);
        $canonical = implode("\n", [
            self::SCHEME,
            strtoupper($method),
            self::endpoint($url),
            (string) $timestamp,
            $license_id,
            hash('sha256', $body),
        ]);

        $headers['X-Eafatura-Timestamp'] = (string) $timestamp;
        $headers['X-Eafatura-Key']       = $key['hint'];
        $headers['X-Eafatura-Signature'] = base64_encode(hash_hmac('sha256', $canonical, $key['secret'], true));

        return $headers;
    }

    public static function isSigned(array $headers): bool
    {
        return isset($headers['X-Eafatura-Signature']);
    }

    /** Adres yolunun son parçası (https://…/api/wp-extension/create-woo-invoice → create-woo-invoice). */
    public static function endpoint(string $url): string
    {
        $path  = (string) wp_parse_url($url, PHP_URL_PATH);
        $parts = explode('/', trim($path, '/'));

        return (string) end($parts);
    }

    /**
     * Yanıttan anahtar ipucunu ve saat farkını öğrenir.
     *
     * @param array|\WP_Error $response wp_remote_* yanıtı
     * @return bool bir şey değiştiyse true (imzalı tekrar denemeye değer)
     */
    public static function learn($response, ?array $json): bool
    {
        $changed = false;

        $hint = '';
        if (is_array($json) && isset($json['content']) && is_array($json['content']) && !empty($json['content']['wc_key_hint'])) {
            $hint = (string) $json['content']['wc_key_hint'];
        } elseif (!is_wp_error($response)) {
            $hint = self::headerValue($response, 'x-eafatura-key-hint');
        }
        $hint = self::cleanHint($hint);
        if ($hint !== '' && $hint !== self::cleanHint((string) Options::get(self::OPTION_HINT, ''))) {
            Options::set(self::OPTION_HINT, $hint);
            $changed = true;
        }

        $server_time = 0;
        if (is_array($json) && isset($json['content']) && is_array($json['content']) && isset($json['content']['server_time']) && is_numeric($json['content']['server_time'])) {
            $server_time = (int) $json['content']['server_time'];
        } elseif (!is_wp_error($response)) {
            $date        = self::headerValue($response, 'date');
            $server_time = $date !== '' ? (int) strtotime($date) : 0;
        }
        if ($server_time > 0) {
            $offset = $server_time - time();
            $offset = abs($offset) > 60 ? $offset : 0;
            $stored = (int) Options::get(self::OPTION_OFFSET, 0);
            if (abs($offset - $stored) > 30) {
                Options::set(self::OPTION_OFFSET, $offset);
                $changed = true;
            }
        }

        return $changed;
    }

    /** Eafatura'nın az önce kabul ettiği yeni anahtar (bağlantı kaydı / yeni hesap): sonraki istekler onunla imzalanır. */
    public static function rememberConsumerKey(string $consumer_key): void
    {
        $hint = self::cleanHint(substr($consumer_key, -7));
        if ($hint !== '') {
            Options::set(self::OPTION_HINT, $hint);
        }
    }

    /** Sitede, Eafatura'nın bildirdiği anahtar satırı var mı (istekler imzalanabiliyor mu)? */
    public static function canSign(): bool
    {
        return self::key() !== null;
    }

    /** "Lisansı Kaldır": anahtar ipucu unutulur (anahtarlar siliniyor; yeni bağlantı kendi ipucunu öğretir). */
    public static function forget(): void
    {
        delete_option(self::OPTION_HINT);
        self::$keys = [];
    }

    private static function cleanHint(string $hint): string
    {
        $hint = trim($hint);

        return preg_match('/^[A-Za-z0-9]{7}$/', $hint) ? $hint : '';
    }

    private static function headerValue($response, string $name): string
    {
        $value = wp_remote_retrieve_header($response, $name);
        if (is_array($value)) {
            $value = reset($value);
        }

        return is_string($value) ? trim($value) : '';
    }

    /** @return array{hint:string,secret:string}|null */
    private static function key(): ?array
    {
        $hint = self::cleanHint((string) Options::get(self::OPTION_HINT, ''));
        if ($hint === '') {
            return null;
        }
        if (array_key_exists($hint, self::$keys)) {
            return self::$keys[$hint];
        }

        $secret = null;
        global $wpdb;
        if (isset($wpdb) && class_exists('WooCommerce')) {
            $table = $wpdb->prefix . 'woocommerce_api_keys';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WooCommerce anahtar tablosu, önbelleğe alınmaz.
            $secret = $wpdb->get_var($wpdb->prepare("SELECT consumer_secret FROM {$table} WHERE truncated_key = %s ORDER BY key_id DESC LIMIT 1", $hint));
        }

        self::$keys[$hint] = is_string($secret) && $secret !== '' ? ['hint' => $hint, 'secret' => $secret] : null;

        return self::$keys[$hint];
    }
}
