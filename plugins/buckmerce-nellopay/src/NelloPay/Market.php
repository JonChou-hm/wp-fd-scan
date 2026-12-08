<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay;

/**
 * A Nello Pay market: the country whose banks are offered, with its documented local currency
 * and limits (docs/api/nello-pay/market-specific-variables.md). Only the local currency of a
 * market is supported, so the market decides which order currency Pay by Bank accepts.
 */
final class Market
{
    /** Interface languages of the hosted checkout; anything else falls back to English. */
    public const LANGUAGES = array('EN', 'NB', 'FI', 'DA', 'SV');
    public const DEFAULT_LANGUAGE = 'EN';

    /**
     * remittance_max is the longest unstructured payment message every bank of the market
     * accepts: Sweden allows 10 characters for same-day payments, and the Danish limit is the
     * bank-specific limit of 20 characters (Lunar) rather than the general 140.
     */
    private const MARKETS = array(
        'NO' => array('currency' => 'NOK', 'remittance_max' => 140),
        'SE' => array('currency' => 'SEK', 'remittance_max' => 10),
        'DK' => array('currency' => 'DKK', 'remittance_max' => 20),
        'FI' => array('currency' => 'EUR', 'remittance_max' => 140),
    );

    private function __construct(
        public readonly string $country,
        public readonly string $currency,
        public readonly int $remittance_max
    ) {
    }

    public static function for_country(string $country): ?self
    {
        $country = strtoupper(trim($country));
        if (! isset(self::MARKETS[$country])) {
            return null;
        }
        return new self($country, self::MARKETS[$country]['currency'], self::MARKETS[$country]['remittance_max']);
    }

    public static function is_valid(string $country): bool
    {
        return isset(self::MARKETS[strtoupper(trim($country))]);
    }

    /** @return list<string> */
    public static function countries(): array
    {
        return array_keys(self::MARKETS);
    }

    /** @return array<string, string> Country code => translated label with the market currency. */
    public static function labels(): array
    {
        return array(
            'NO' => __('Norway (NOK)', 'buckmerce-nellopay'),
            'SE' => __('Sweden (SEK)', 'buckmerce-nellopay'),
            'DK' => __('Denmark (DKK)', 'buckmerce-nellopay'),
            'FI' => __('Finland (EUR)', 'buckmerce-nellopay'),
        );
    }

    public function accepts_currency(string $currency): bool
    {
        return $this->currency === strtoupper(trim($currency));
    }

    /** Hosted-checkout language for a WordPress locale such as nb_NO, sv_SE or fi. */
    public static function language_for_locale(string $locale): string
    {
        $language = strtolower(substr($locale, 0, 2));
        return match ($language) {
            'nb', 'nn', 'no' => 'NB',
            'fi' => 'FI',
            'da' => 'DA',
            'sv' => 'SV',
            default => self::DEFAULT_LANGUAGE,
        };
    }
}
