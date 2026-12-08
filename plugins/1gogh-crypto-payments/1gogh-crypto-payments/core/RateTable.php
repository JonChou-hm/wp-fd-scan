<?php

namespace OneGoghPay\Core;

/**
 * The merchant's own exchange rates: how many units of a store currency make one US dollar.
 *
 * Entered by hand, one per line — "UAH=46", "EUR = 0.92", "PLN 3,95". USD needs no line.
 */
class RateTable
{
    const BASE_CURRENCY = 'USD';
    const USD_DECIMALS = 2;
    const LINE_PATTERN = '/^([A-Za-z]{3,10})\s*[=:\s]\s*([0-9]+(?:[.,][0-9]+)?)$/';

    /** @var array<string, float> currency code => units per 1 USD */
    private $rates = [];

    /** @var list<string> lines that could not be read */
    private $invalidLines = [];

    /**
     * @param string $text
     */
    public function __construct(string $text)
    {
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }

            if (!preg_match(self::LINE_PATTERN, $line, $match) || (float) str_replace(',', '.', $match[2]) <= 0) {
                $this->invalidLines[] = $line;
                continue;
            }

            $this->rates[strtoupper($match[1])] = (float) str_replace(',', '.', $match[2]);
        }
    }

    /**
     * @return list<string>
     */
    public function invalidLines(): array
    {
        return $this->invalidLines;
    }

    /**
     * @param string $currency
     * @return bool
     */
    public function supports(string $currency): bool
    {
        return $this->rateFor($currency) !== null;
    }

    /**
     * @param string $currency
     * @return float|null units of $currency per 1 USD; 1.0 for USD itself
     */
    public function rateFor(string $currency)
    {
        $currency = strtoupper(trim($currency));
        if ($currency === self::BASE_CURRENCY) {
            return 1.0;
        }

        return isset($this->rates[$currency]) ? $this->rates[$currency] : null;
    }

    /**
     * Convert a store amount to the USD amount the invoice is issued for, rounded to cents.
     *
     * @param float|string $amount
     * @param string $currency
     * @return string|null "10.00"; null when the currency has no rate
     */
    public function toUsd($amount, string $currency)
    {
        $rate = $this->rateFor($currency);
        if ($rate === null) {
            return null;
        }

        return self::formatUsd((float) $amount / $rate);
    }

    /**
     * @param float|string $amount
     * @return string
     */
    public static function formatUsd($amount): string
    {
        return number_format(round((float) $amount, self::USD_DECIMALS), self::USD_DECIMALS, '.', '');
    }
}
