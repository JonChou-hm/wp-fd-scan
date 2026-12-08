<?php
namespace Zadex\Payments;

defined('ABSPATH') || exit;

/**
 * PayPal Standard buttons (T193, widget `paypal-button`): "Buy now", "Donate" and "Subscribe" as a plain HTML
 * form POSTed to paypal.com (or the sandbox). No API credentials are involved: the page only carries the
 * receiving account (email or merchant id) and the item details, exactly like PayPal's own button generator.
 */
final class PayPal
{
    public const ACTION_LIVE = 'https://www.paypal.com/cgi-bin/webscr';
    public const ACTION_SANDBOX = 'https://www.sandbox.paypal.com/cgi-bin/webscr';
    /** Currencies PayPal accepts for payments. */
    public const CURRENCIES = ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'JPY', 'CHF', 'SEK', 'NOK', 'DKK', 'PLN', 'CZK', 'HUF', 'NZD', 'SGD', 'HKD', 'MXN', 'BRL', 'ILS', 'CNY', 'MYR', 'PHP', 'THB', 'TWD'];
    /** Currencies without decimals at PayPal. */
    private const ZERO_DECIMAL = ['JPY', 'HUF', 'TWD'];
    public const TYPES = ['buy' => '_xclick', 'donate' => '_donations', 'subscribe' => '_xclick-subscriptions'];
    /** Billing period unit => max interval count. */
    public const PERIODS = ['D' => 90, 'W' => 52, 'M' => 24, 'Y' => 5];

    /**
     * Form action + hidden fields for the widget settings, or null when the receiving account is missing / invalid
     * or the amount required by the type is missing.
     *
     * @param array<string, mixed> $s
     * @return array{action: string, fields: array<string, string>}|null
     */
    public static function form(array $s, string $page_url = ''): ?array
    {
        $business = self::business($s['business'] ?? '');
        if ($business === '') {
            return null;
        }
        $type = isset($s['type']) && is_string($s['type']) && isset(self::TYPES[$s['type']]) ? $s['type'] : 'buy';
        $currency = self::currency($s['currency'] ?? 'USD');
        $amount = self::amount($s['amount'] ?? '', $currency);
        if ($amount === '' && $type !== 'donate') {
            return null;
        }
        $name = self::text($s['item_name'] ?? '', 127);
        $fields = [
            'cmd'           => self::TYPES[$type],
            'business'      => $business,
            'item_name'     => $name !== '' ? $name : ($type === 'donate' ? __('Donation', 'zadex') : __('Payment', 'zadex')),
            'currency_code' => $currency,
            'charset'       => 'utf-8',
        ];
        $number = self::text($s['item_number'] ?? '', 127);
        if ($number !== '') {
            $fields['item_number'] = $number;
        }
        if ($type === 'subscribe') {
            $unit = isset($s['period']) && is_string($s['period']) && isset(self::PERIODS[$s['period']]) ? $s['period'] : 'M';
            $count = max(1, min(self::PERIODS[$unit], (int) ($s['period_count'] ?? 1)));
            $fields['a3'] = $amount;
            $fields['p3'] = (string) $count;
            $fields['t3'] = $unit;
            $fields['src'] = '1';
            $times = (int) ($s['billing_cycles'] ?? 0);
            if ($times >= 2) {
                $fields['srt'] = (string) min(52, $times);
            }
            $fields['no_note'] = '1';
        } else {
            if ($amount !== '') {
                $fields['amount'] = $amount;
            }
            if ($type === 'buy') {
                $qty = max(1, min(999, (int) ($s['quantity'] ?? 1)));
                if ($qty > 1) {
                    $fields['quantity'] = (string) $qty;
                }
                if (!empty($s['buyer_quantity'])) {
                    $fields['undefined_quantity'] = '1';
                }
            }
        }
        $shipping = ['optional' => '0', 'none' => '1', 'required' => '2'];
        $fields['no_shipping'] = $shipping[is_string($s['shipping'] ?? null) ? $s['shipping'] : ''] ?? '1';
        $return = self::url($s['return_url'] ?? null);
        $cancel = self::url($s['cancel_url'] ?? null);
        if ($return === '' && $page_url !== '') {
            $return = $page_url;
        }
        if ($cancel === '' && $page_url !== '') {
            $cancel = $page_url;
        }
        if ($return !== '') {
            $fields['return'] = $return;
            $fields['rm'] = '1'; // GET back to the return URL
        }
        if ($cancel !== '') {
            $fields['cancel_return'] = $cancel;
        }
        return ['action' => !empty($s['sandbox']) ? self::ACTION_SANDBOX : self::ACTION_LIVE, 'fields' => $fields];
    }

    /** Email address or 13-character merchant account id ('' when neither). */
    public static function business($v): string
    {
        $v = is_string($v) ? trim($v) : '';
        if ($v === '') {
            return '';
        }
        if (preg_match('/^[A-Z0-9]{13}$/', $v)) {
            return $v;
        }
        return filter_var($v, FILTER_VALIDATE_EMAIL) !== false && strlen($v) <= 127 ? $v : '';
    }

    public static function currency($v): string
    {
        $v = is_string($v) ? strtoupper(trim($v)) : '';
        return in_array($v, self::CURRENCIES, true) ? $v : 'USD';
    }

    /** Positive amount formatted with the currency's decimals ('' when not a positive number). */
    public static function amount($v, string $currency): string
    {
        if (is_string($v)) {
            $v = str_replace(',', '.', trim($v));
        }
        if (!is_numeric($v) || (float) $v <= 0) {
            return '';
        }
        $n = min(1000000.0, (float) $v);
        return number_format($n, in_array($currency, self::ZERO_DECIMAL, true) ? 0 : 2, '.', '');
    }

    /** @param mixed $v url control value or string */
    public static function url($v): string
    {
        $url = is_array($v) ? (string) ($v['url'] ?? '') : (is_string($v) ? $v : '');
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return '';
        }
        return function_exists('esc_url_raw') ? esc_url_raw($url) : $url;
    }

    private static function text($v, int $max): string
    {
        $v = is_scalar($v) ? trim(wp_strip_all_tags((string) $v)) : '';
        return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
    }
}
