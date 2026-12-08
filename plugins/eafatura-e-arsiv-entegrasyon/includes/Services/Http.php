<?php

namespace EAEE\Services;

use EAEE\Repository\Options;

if (!defined('ABSPATH')) exit;

class Http
{
    private static ?string $last_url = null;

    public static function get(string $url, array $headers = [], int $timeout = 45): array
    {
        return self::send('GET', $url, null, $headers, $timeout);
    }

    public static function postJson(string $url, array $body, array $headers = [], int $timeout = 45): array
    {
        $json = wp_json_encode($body, JSON_UNESCAPED_UNICODE);

        return self::send('POST', $url, is_string($json) ? $json : '', array_merge(['Content-Type' => 'application/json'], $headers), $timeout);
    }

    /**
     * İstek imzalanır (RequestSigner, 2.1.8.0): gövde bir kez kodlanır, imza tam olarak gönderilen gövdeye atılır. Eafatura imza isterse
     * (yanıtta content.signature_required) yanıttaki anahtar ipucu/saatle bir kez daha denenir.
     */
    private static function send(string $method, string $url, ?string $body, array $headers, int $timeout, bool $retried = false): array
    {
        self::$last_url = $url;

        $base = array_merge([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36 EafaturaClient/1.0'
        ], $headers);
        $license = isset($headers['X-License-Id']) && is_scalar($headers['X-License-Id']) ? (string) $headers['X-License-Id'] : '';
        $signed  = array_merge($base, RequestSigner::headers($method, $url, (string) $body, $license));

        $args = [
            'method'    => $method,
            'timeout'   => $timeout,
            'headers'   => $signed,
            'sslverify' => true,
        ];
        if ($body !== null) {
            $args['body'] = $body;
        }

        $res = $method === 'GET' ? wp_remote_get($url, $args) : wp_remote_post($url, $args);

        $json = is_wp_error($res) ? null : json_decode((string) wp_remote_retrieve_body($res), true);
        $learned = RequestSigner::learn($res, is_array($json) ? $json : null);

        if (!$retried && is_array($json) && isset($json['content']) && is_array($json['content']) && !empty($json['content']['signature_required'])) {
            $next = RequestSigner::headers($method, $url, (string) $body, $license);
            if ($learned || (RequestSigner::isSigned($next) && !RequestSigner::isSigned($signed))) {
                return self::send($method, $url, $body, $headers, $timeout, true);
            }
        }

        self::trackLinkState($license, is_array($json) ? $json : null);

        return self::normalize($res);
    }

    /**
     * Bağlantı panelden kaldırıldıysa eklenti bağlı görünmesin: Eafatura kayıtlı lisans için "site bağlı değil" / "hesap yok" derse işaret konur
     * ve müşteri önbelleği silinir; aynı lisansla gelen başarılı yanıt işareti kaldırır. "Zaten Üyeyim"de denenen (henüz kaydedilmemiş) lisans
     * işarete dokunmaz.
     */
    private static function trackLinkState(string $license, ?array $json): void
    {
        if ($license === '' || $json === null || $license !== Options::getLicenseId()) {
            return;
        }

        if (($json['success'] ?? null) === true) {
            Options::clearLinkRemoved();
            return;
        }

        $code    = is_string($json['error_code'] ?? null) ? $json['error_code'] : '';
        $message = is_string($json['message'] ?? null) ? $json['message'] : '';
        if (in_array($code, ['site_not_bound', 'license_not_found'], true) || strpos($message, 'Code: 936-1') !== false) {
            if (!Options::linkRemoved()) {
                update_option(Options::OPTION_LINK_REMOVED, time(), false);
            }
            delete_transient(Options::CUSTOMER_DATA_TRANSIENT);
        }
    }

    /**
     * Tek noktadan normalize + güvenli loglama
     */
    private static function normalize($res): array
    {
        if (is_wp_error($res)) {
            self::safeLog('error', 'HTTP request failed (WP_Error)', [
                'endpoint'  => self::$last_url,
                'error'     => $res->get_error_message(),
            ]);
            return ['ok' => false, 'code' => 0, 'json' => null, 'error' => self::transportMessage($res->get_error_message())];
        }

        $code = (int) wp_remote_retrieve_response_code($res);
        $body = (string) wp_remote_retrieve_body($res);
        $json = json_decode($body, true);

        $is_successful = (is_array($json) && isset($json['success']) && $json['success'] === true);

        if (is_array($json) && isset($json['log_event']) && is_array($json['log_event'])) {
            $log_level   = $json['log_event']['level'] ?? 'info';
            $log_message = $json['log_event']['message'] ?? 'API log event triggered.';

            self::safeLog($log_level, $log_message, [
                'endpoint'      => self::$last_url,
                'http_code'     => $code,
                'full_response' => $json,
            ]);
        } else if (is_array($json) && isset($json['success']) && $json['success'] === false) {
            self::safeLog('error', 'API reported a failure (success:false)', [
                'endpoint'  => self::$last_url,
                'http_code' => $code,
                'body_snip' => substr($body, 0, 500)
            ]);
        } else if (!$is_successful) {
            self::safeLog('error', 'API response invalid or failed (HTTP ' . $code . ')', [
                'endpoint'  => self::$last_url,
                'http_code' => $code,
                'body_snip' => substr($body, 0, 500)
            ]);
        }

        return [
            'ok'    => $is_successful,
            'code'  => $code,
            'json'  => $json,
            'error' => $is_successful ? null : self::extractError($json, $code),
        ];
    }

    private static function extractError($json, int $code): string
    {
        if (is_array($json)) {
            $candidates = [$json['message'] ?? null];

            $err          = $json['error'] ?? null;
            $candidates[] = is_array($err) ? ($err['message'] ?? null) : $err;

            if (isset($json['data']) && is_array($json['data'])) {
                $candidates[] = $json['data']['message'] ?? null;
            }

            $messages = $json['messages'] ?? null;
            if (is_array($messages)) {
                $flat = [];
                array_walk_recursive($messages, static function ($v) use (&$flat) {
                    if (is_string($v) && trim($v) !== '') {
                        $flat[] = $v;
                    }
                });
                $candidates[] = $flat ? implode(' ', $flat) : null;
            } else {
                $candidates[] = $messages;
            }

            foreach ($candidates as $candidate) {
                $message = self::cleanMessage($candidate);
                if ($message !== '') {
                    return self::humanizeCode($message);
                }
            }
        }

        return self::statusMessage($code, is_array($json));
    }

    private static function cleanMessage($value): string
    {
        if (!is_string($value)) {
            return '';
        }

        $message = wp_strip_all_tags($value);
        $message = trim((string) preg_replace('/\s+/u', ' ', $message));

        if ($message === '' || ctype_digit($message)) {
            return '';
        }

        if (function_exists('mb_strlen') && mb_strlen($message, 'UTF-8') > 300) {
            $message = mb_substr($message, 0, 300, 'UTF-8') . '…';
        }

        return $message;
    }

    private static function humanizeCode(string $message): string
    {
        if (preg_match('/^missing_field:\s*(\S+)$/', $message, $m)) {
            /* translators: %s: eksik alanın adı */
            return sprintf(__('Zorunlu alan eksik: %s', 'eafatura-e-arsiv-entegrasyon'), $m[1]);
        }

        if ($message === 'unsupported_integration_type') {
            return __('Desteklenmeyen kargo entegrasyon türü.', 'eafatura-e-arsiv-entegrasyon');
        }

        if (preg_match('/^[a-z0-9]+(?:_[a-z0-9]+)+$/', $message)) {
            /* translators: %s: sunucunun döndürdüğü hata kodu */
            return sprintf(__('Sunucu hata kodu: %s', 'eafatura-e-arsiv-entegrasyon'), $message);
        }

        return $message;
    }

    private static function statusMessage(int $code, bool $has_json): string
    {
        if ($code === 401 || $code === 403) {
            /* translators: %d: HTTP durum kodu */
            return sprintf(__('Eafatura sunucusu isteği yetkilendirmedi (HTTP %d). Lisans anahtarınızı ve site adresinizi kontrol edin.', 'eafatura-e-arsiv-entegrasyon'), $code);
        }
        if ($code === 404) {
            return __('Eafatura sunucusunda istenen adres bulunamadı (HTTP 404). Eklentiyi güncellemeyi deneyin.', 'eafatura-e-arsiv-entegrasyon');
        }
        if ($code === 408 || $code === 504 || $code === 524) {
            /* translators: %d: HTTP durum kodu */
            return sprintf(__('Eafatura sunucusu zamanında yanıt vermedi (HTTP %d). Lütfen tekrar deneyin.', 'eafatura-e-arsiv-entegrasyon'), $code);
        }
        if ($code === 429) {
            return __('Çok fazla istek gönderildi (HTTP 429). Lütfen biraz bekleyip tekrar deneyin.', 'eafatura-e-arsiv-entegrasyon');
        }
        if ($code >= 500) {
            /* translators: %d: HTTP durum kodu */
            return sprintf(__('Eafatura sunucusu şu anda yanıt veremiyor (HTTP %d). Lütfen daha sonra tekrar deneyin.', 'eafatura-e-arsiv-entegrasyon'), $code);
        }
        if ($code >= 400) {
            /* translators: %d: HTTP durum kodu */
            return sprintf(__('Eafatura sunucusu isteği reddetti (HTTP %d).', 'eafatura-e-arsiv-entegrasyon'), $code);
        }

        return $has_json
            ? __('Eafatura sunucusu işlemi kabul etmedi.', 'eafatura-e-arsiv-entegrasyon')
            : __('Eafatura sunucusundan geçersiz yanıt alındı.', 'eafatura-e-arsiv-entegrasyon');
    }

    private static function transportMessage(string $raw): string
    {
        if (stripos($raw, 'cURL error 28') !== false || stripos($raw, 'timed out') !== false) {
            return __('Eafatura sunucusu zamanında yanıt vermedi. Lütfen tekrar deneyin.', 'eafatura-e-arsiv-entegrasyon');
        }

        $detail = self::cleanMessage($raw);

        /* translators: %s: teknik bağlantı hatası */
        return $detail !== ''
            ? sprintf(__('Eafatura sunucusuna ulaşılamadı: %s', 'eafatura-e-arsiv-entegrasyon'), $detail)
            : __('Eafatura sunucusuna ulaşılamadı.', 'eafatura-e-arsiv-entegrasyon');
    }

    private static function safeLog(string $level, string $message, array $context = []): void
    {
        $enabled = function_exists('get_option')
            ? Options::get('eaee_log_tracking_enabled', 'no') === 'yes'
            : true;

        if (!$enabled) {
            return;
        }

        if (class_exists('\EAEE\Logging\Logger')) {
            // @phpstan-ignore-next-line
            \EAEE\Logging\Logger::log($level, $message, $context);
            return;
        }

        $line = sprintf(
            '[EAEE][%s] %s | %s',
            strtoupper($level),
            $message,
            wp_json_encode($context, JSON_UNESCAPED_UNICODE)
        );
    }
}
