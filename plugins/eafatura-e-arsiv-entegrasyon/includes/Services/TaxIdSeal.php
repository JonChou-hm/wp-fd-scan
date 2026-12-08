<?php

namespace EAEE\Services;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * TC/VKN mührü (2.1.8.2; Eafatura tarafı: app/Services/TaxIdSeal). Ödeme sayfasında toplanan numara Eafatura'nın AÇIK anahtarıyla
 * mühürlenir (libsodium "sealed box"). Sitede sodium eklentisi yoksa WordPress çekirdeği (wp-includes/compat.php, 5.2+) saf PHP
 * `sodium_compat` kütüphanesini yükler: `sodium_crypto_box_seal` her sitede vardır. WordPress'te sır yoktur:
 * mühürü yalnız Eafatura sunucusu açar; mağazanın veritabanı ya da yedeği sızsa da numara okunamaz. Sipariş ekranında maskeli hâli
 * (`12*******90`) görünür. Biçim: `eaee1:<anahtar kimliği>:<base64>`.
 *
 * Anahtar: Eafatura sunucusunda `php spark taxid:keygen` üretir; açık anahtar ve kimliği buraya konur (gizli değildir). Anahtar
 * yoksa ya da sodium çalışmazsa mühürlenmez: numara düz yazılır (fatura yine çalışır), ayar ekranı uyarır.
 */
final class TaxIdSeal
{
    public const PREFIX = 'eaee1';

    /** Eafatura açık anahtarının kimliği (SHA-256'nın ilk 12 hanesi). Sunucuda 2026-11-12 22:07 üretildi (taxid:keygen). */
    public const KEY_ID = '608d0e7fc441';

    /** Eafatura açık anahtarı (base64, 32 bayt; gizli değildir, özel anahtar yalnız Eafatura sunucusunda). */
    public const PUBLIC_KEY = 'pb9bPYMhNhaTu6RuFHTXH5u6gGE0j2zP8MIgDxQ4e2Y=';

    public static function available(): bool
    {
        return self::publicKey() !== null && function_exists('sodium_crypto_box_seal');
    }

    /** @return string|null ham açık anahtar; kimlikle uyuşmuyorsa null (yanlış kopyalanmış anahtarla mühürlenmesin) */
    private static function publicKey(): ?string
    {
        $raw = base64_decode(self::PUBLIC_KEY, true);
        if (!is_string($raw) || strlen($raw) !== 32 || self::KEY_ID === '') {
            return null;
        }

        return substr(hash('sha256', $raw), 0, 12) === self::KEY_ID ? $raw : null;
    }

    /**
     * Numarayı mühürler; mühürlenemezse null (çağıran düz yazar).
     *
     * @param string|null $publicKey ham açık anahtar (yalnız testler; yoksa sabitler)
     */
    public static function seal(string $digits, ?string $publicKey = null): ?string
    {
        $key = $publicKey ?? self::publicKey();
        if ($key === null || !function_exists('sodium_crypto_box_seal')) {
            return null;
        }
        try {
            return self::PREFIX . ':' . substr(hash('sha256', $key), 0, 12) . ':' . base64_encode(sodium_crypto_box_seal($digits, $key));
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function isSealed(string $value): bool
    {
        return strpos($value, self::PREFIX . ':') === 0;
    }

    /** İlk 2 ve son 2 hane görünür: 12345678901 → 12*******01. */
    public static function mask(string $digits): string
    {
        $length = strlen($digits);
        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return substr($digits, 0, 2) . str_repeat('*', $length - 4) . substr($digits, -2);
    }

    public static function isMasked(string $value): bool
    {
        return strpos($value, '*') !== false;
    }
}
