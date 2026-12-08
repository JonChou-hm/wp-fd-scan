<?php

namespace EAEE\Services;

if (!defined('ABSPATH')) exit;

class ShippingCarriers
{
    /**
     * `min_desi`: firmaya giden desinin alt sınırı (Eafatura kargo motoru: `MngCarrier::MIN_DESI`, `ArasCarrier::MIN_DESI`; desi = yukarı
     * yuvarlanmış kg, en az bu, ağırlık yoksa bu). null = firmaya desi gitmez (Yurtiçi: şubede ölçülür).
     *
     * @var array<string,array{label:string,short:string,flags:string[],aliases:string[],min_desi:?int}>
     */
    private const CARRIERS = [
        'yurtici' => [
            'label'   => 'Yurtiçi Kargo',
            'short'   => 'Yurtiçi',
            'flags'   => ['eaee_yurtici_normal_saved', 'eaee_yurtici_tahsilatli_saved'],
            'aliases' => ['yurtici', 'yurticikargo'],
            'min_desi' => null,
        ],
        'mng' => [
            'label'   => 'DHL eCommerce',
            'short'   => 'DHL',
            'flags'   => ['eaee_mng_normal_saved', 'eaee_mng_tahsilatli_saved'],
            'aliases' => ['mng', 'mngkargo', 'dhl', 'dhlecommerce'],
            'min_desi' => 2,
        ],
        'aras' => [
            'label'   => 'Aras Kargo',
            'short'   => 'Aras',
            'flags'   => ['eaee_aras_normal_saved', 'eaee_aras_tahsilatli_saved'],
            'aliases' => ['aras', 'araskargo'],
            'min_desi' => 2,
        ],
    ];

    /** @var array<string,array{code:string,label:string,short:string}>|null */
    private static $available = null;

    public static function flush(): void
    {
        self::$available = null;
    }

    public static function available(): array
    {
        if (self::$available !== null) {
            return self::$available;
        }

        $saved = function_exists('eaee_get_shipping_settings') ? eaee_get_shipping_settings() : [];
        $out = [];
        foreach (self::CARRIERS as $code => $carrier) {
            foreach ($carrier['flags'] as $flag) {
                if (!empty($saved[$flag])) {
                    $out[$code] = ['code' => $code, 'label' => $carrier['label'], 'short' => $carrier['short']];
                    break;
                }
            }
        }

        return self::$available = $out;
    }

    public static function needsChoice(): bool
    {
        return count(self::available()) >= 2;
    }

    public static function isAvailable(string $code): bool
    {
        return isset(self::available()[$code]);
    }

    /** Yalnızca tek firma kayıtlıysa onun kodu (butonda firma seçimi gerekmeyen hesap). */
    public static function soleCode(): ?string
    {
        $available = self::available();

        return count($available) === 1 ? (string) array_key_first($available) : null;
    }

    /**
     * Firmanın ikincil gönderi şubesi (Eafatura panelinde tanımlıysa): Barkod Oluştur'da "Çıkış Şubenizi Seçiniz" penceresi açılır.
     * Bilgi get-customer-data yanıtındaki `shipping_branches` alanından gelir (müşteri verisiyle birlikte önbellekte tutulur).
     *
     * @return array{code:string,name:string}|null
     */
    public static function secondarySender(string $code): ?array
    {
        if (!self::isAvailable($code)) {
            return null;
        }

        $customer = get_transient('eaee_customer_data_cache');
        $branch   = is_array($customer) ? ($customer['shipping_branches'][$code] ?? null) : null;
        if (!is_array($branch)) {
            return null;
        }

        $branch_code = is_scalar($branch['code'] ?? null) ? trim((string) $branch['code']) : '';
        $branch_name = is_scalar($branch['name'] ?? null) ? trim((string) $branch['name']) : '';

        return $branch_code !== '' && $branch_name !== '' ? ['code' => $branch_code, 'name' => $branch_name] : null;
    }

    /** Firmaya giden desinin alt sınırı; null = bu firmaya desi gitmez ya da firma bilinmiyor. */
    public static function minDesi(string $code): ?int
    {
        return self::CARRIERS[$code]['min_desi'] ?? null;
    }

    public static function label(string $code): string
    {
        return self::CARRIERS[$code]['label'] ?? '';
    }

    public static function defaultName(): string
    {
        $customer = get_transient('eaee_customer_data_cache');
        $name = is_array($customer) ? trim((string) ($customer['selected_shipping_company'] ?? '')) : '';

        return $name === '-' ? '' : $name;
    }

    public static function defaultCode(): ?string
    {
        $customer = get_transient('eaee_customer_data_cache');
        $name = is_array($customer) ? (string) ($customer['selected_shipping_company'] ?? '') : '';
        if ($name === '' || $name === '-') {
            return null;
        }

        return self::codeFromText($name, array_keys(self::available()));
    }

    public static function detect($order): ?string
    {
        $codes = array_keys(self::available());
        if ($codes === [] || !is_object($order) || !method_exists($order, 'get_shipping_methods')) {
            return null;
        }

        $found = [];
        foreach ($order->get_shipping_methods() as $line) {
            foreach (['get_method_title', 'get_name'] as $getter) {
                if (!is_object($line) || !method_exists($line, $getter)) {
                    continue;
                }
                $code = self::codeFromText((string) $line->$getter(), $codes);
                if ($code !== null) {
                    $found[$code] = true;
                }
            }
        }

        return count($found) === 1 ? (string) array_key_first($found) : null;
    }

    public static function differsFromDefault($order): bool
    {
        if (!self::needsChoice()) {
            return false;
        }

        $default = self::defaultCode();
        if ($default === null) {
            return false;
        }

        $detected = self::detect($order);

        return $detected !== null && $detected !== $default;
    }

    private static function codeFromText(string $text, array $allowed): ?string
    {
        $tokens = self::tokens($text);
        $matches = [];
        foreach ($allowed as $code) {
            foreach (self::CARRIERS[$code]['aliases'] ?? [] as $alias) {
                if (in_array($alias, $tokens, true)) {
                    $matches[$code] = true;
                    break;
                }
            }
        }

        return count($matches) === 1 ? (string) array_key_first($matches) : null;
    }

    private static function tokens(string $text): array
    {
        $text = strtr($text, [
            'ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'I' => 'i', 'İ' => 'i',
            'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u',
        ]);
        $text = mb_strtolower($text, 'UTF-8');

        return array_values(array_filter(preg_split('/[^a-z0-9]+/', $text) ?: []));
    }
}
