<?php
namespace Zadex\Payments;

defined('ABSPATH') || exit;

use WP_Error;
use Zadex\Settings;

/**
 * Stripe (T193, widget `stripe-button`).
 *
 *  - "Payment Link" mode: the button is a plain link to a Stripe Payment Link (https only); nothing server side.
 *  - "Checkout" mode: the button asks POST zadex/v1/payments/stripe/checkout; the server reads the product, amount,
 *    currency, quantity and return URLs from the SAVED document (never from the visitor), creates a Checkout
 *    Session with `wp_remote_post` and answers its URL. The secret key lives in the plugin settings
 *    (`zadex_settings.stripe_secret_key`, Zadex > Settings > Payments) and never leaves the server: it is not
 *    printed in the admin form, the editor config or the page.
 */
final class StripeCheckout
{
    public const API = 'https://api.stripe.com/v1/checkout/sessions';
    public const SETTING = 'stripe_secret_key';
    public const CURRENCIES = ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'JPY', 'CHF', 'SEK', 'NOK', 'DKK', 'PLN', 'CZK', 'HUF', 'NZD', 'SGD', 'HKD', 'MXN', 'BRL', 'ILS', 'INR', 'SAR', 'AED', 'EGP', 'MAD', 'TRY', 'ZAR', 'KRW'];
    /** Stripe zero-decimal currencies (amounts are sent in whole units). */
    public const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
    public const MAX_AMOUNT = 999999.99;

    /** The saved secret key ('' when not configured). */
    public static function secret(): string
    {
        $all = get_option(Settings::OPTION, []);
        $v = is_array($all) ? ($all[self::SETTING] ?? '') : '';
        return is_string($v) ? trim($v) : '';
    }

    public static function configured(): bool
    {
        return self::secret() !== '';
    }

    /** Secret / restricted keys only (`sk_test_…`, `sk_live_…`, `rk_…`); '' otherwise. */
    public static function clean_secret($v): string
    {
        $v = is_scalar($v) ? trim((string) $v) : '';
        return preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]{8,247}$/', $v) ? $v : '';
    }

    /** Payment Link URL (https only, no credentials in it); '' otherwise. */
    public static function payment_link($v): string
    {
        $url = is_array($v) ? (string) ($v['url'] ?? '') : (is_string($v) ? $v : '');
        $url = trim($url);
        if (!preg_match('#^https://[^\s/@]+(/[^\s]*)?$#i', $url)) {
            return '';
        }
        return function_exists('esc_url_raw') ? esc_url_raw($url) : $url;
    }

    public static function currency($v): string
    {
        $v = is_string($v) ? strtoupper(trim($v)) : '';
        return in_array($v, self::CURRENCIES, true) ? $v : 'USD';
    }

    /** Amount in the currency's smallest unit (cents), 0 when invalid. */
    public static function minor_units($amount, string $currency): int
    {
        if (is_string($amount)) {
            $amount = str_replace(',', '.', trim($amount));
        }
        if (!is_numeric($amount) || (float) $amount <= 0 || (float) $amount > self::MAX_AMOUNT) {
            return 0;
        }
        return in_array($currency, self::ZERO_DECIMAL, true) ? (int) round((float) $amount) : (int) round((float) $amount * 100);
    }

    /**
     * Form body of the Checkout Session request for the widget settings, or a WP_Error when the product is not
     * configured. `$page_url` is where the button lives (default success / cancel URLs).
     *
     * @param array<string, mixed> $s
     * @return array<string, string>|WP_Error
     */
    public static function session_body(array $s, string $page_url)
    {
        $currency = self::currency($s['currency'] ?? 'USD');
        $amount = self::minor_units($s['amount'] ?? '', $currency);
        $name = is_scalar($s['product_name'] ?? null) ? trim(wp_strip_all_tags((string) $s['product_name'])) : '';
        if ($amount <= 0 || $name === '') {
            return new WP_Error('zadex_stripe_product', __('This payment button is not configured.', 'zadex'), ['status' => 400]);
        }
        $qty = max(1, min(999, (int) ($s['quantity'] ?? 1)));
        $success = PayPal::url($s['success_url'] ?? null);
        $cancel = PayPal::url($s['cancel_url'] ?? null);
        $base = $page_url !== '' ? $page_url : (function_exists('home_url') ? home_url('/') : '');
        $sep = str_contains($base, '?') ? '&' : '?';
        $body = [
            'mode'                                           => 'payment',
            'line_items[0][price_data][currency]'            => strtolower($currency),
            'line_items[0][price_data][unit_amount]'         => (string) $amount,
            'line_items[0][price_data][product_data][name]'  => function_exists('mb_substr') ? mb_substr($name, 0, 250) : substr($name, 0, 250),
            'line_items[0][quantity]'                        => (string) $qty,
            'success_url'                                    => $success !== '' ? $success : $base . $sep . 'zadex_payment=success',
            'cancel_url'                                     => $cancel !== '' ? $cancel : $base . $sep . 'zadex_payment=cancelled',
        ];
        $desc = is_scalar($s['product_description'] ?? null) ? trim(wp_strip_all_tags((string) $s['product_description'])) : '';
        if ($desc !== '') {
            $body['line_items[0][price_data][product_data][description]'] = function_exists('mb_substr') ? mb_substr($desc, 0, 500) : substr($desc, 0, 500);
        }
        if (!empty($s['buyer_quantity'])) {
            $body['line_items[0][adjustable_quantity][enabled]'] = 'true';
            $body['line_items[0][adjustable_quantity][minimum]'] = '1';
            $body['line_items[0][adjustable_quantity][maximum]'] = '99';
        }
        return (array) apply_filters('zadex/payments/stripe_session', $body, $s);
    }

    /**
     * Creates the Checkout Session. Returns the hosted checkout URL or a WP_Error (never the Stripe message
     * itself to visitors; it is passed as error data for logging).
     *
     * @param array<string, string> $body
     * @return string|WP_Error
     */
    public static function create_session(array $body, string $secret)
    {
        $response = wp_remote_post(self::API, [
            'timeout' => 15,
            'headers' => [
                'Authorization'  => 'Bearer ' . $secret,
                'Content-Type'   => 'application/x-www-form-urlencoded',
                'Stripe-Version' => '2024-06-20',
            ],
            'body'    => $body,
        ]);
        $generic = __('The payment could not be started. Please try again later.', 'zadex');
        if ($response instanceof WP_Error) {
            return new WP_Error('zadex_stripe_http', $generic, ['status' => 502, 'detail' => $response->get_error_message()]);
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $json = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300) {
            $detail = is_array($json) && isset($json['error']['message']) && is_string($json['error']['message']) ? $json['error']['message'] : 'HTTP ' . $code;
            return new WP_Error('zadex_stripe_api', $generic, ['status' => 502, 'detail' => $detail]);
        }
        $url = is_array($json) && isset($json['url']) && is_string($json['url']) ? $json['url'] : '';
        if (!str_starts_with($url, 'https://checkout.stripe.com/')) {
            return new WP_Error('zadex_stripe_api', $generic, ['status' => 502, 'detail' => 'unexpected response']);
        }
        return $url;
    }

    /* ---- admin settings (Zadex > Settings, "Payments" section) ---- */

    /** Section of the settings form (inside the existing <form>). The saved key is never printed. */
    public static function render_settings(): void
    {
        $saved = self::configured();
        echo '<h2>' . esc_html__('Payments (Stripe button)', 'zadex') . '</h2>';
        echo '<p class="description">' . esc_html__('Secret key used by Stripe buttons in "Checkout" mode to create Checkout Sessions on the server. It is never shown again after saving. Payment Link buttons need no key.', 'zadex') . '</p>';
        echo '<table class="form-table" role="presentation" data-zx-payments><tr><th scope="row"><label for="zx-stripe-secret">' . esc_html__('Stripe secret key', 'zadex') . '</label></th><td>';
        echo '<input class="regular-text" id="zx-stripe-secret" type="password" name="stripe_secret_key" value="" autocomplete="new-password" placeholder="' . ($saved ? esc_attr__('Saved (leave empty to keep)', 'zadex') : 'sk_live_…') . '">';
        if ($saved) {
            echo '<label style="margin-inline-start:8px"><input type="checkbox" name="stripe_secret_key_clear" value="1"> ' . esc_html__('Remove', 'zadex') . '</label>';
        }
        echo '</td></tr></table>';
    }

    /**
     * Settings form input -> settings values: only present when changed (an empty input keeps the saved key,
     * "Remove" clears it, an invalid key is ignored).
     *
     * @return array<string, string>
     */
    public static function sanitize_settings(array $input): array
    {
        if (!empty($input['stripe_secret_key_clear'])) {
            return [self::SETTING => ''];
        }
        if (array_key_exists('stripe_secret_key', $input)) {
            $clean = self::clean_secret($input['stripe_secret_key']);
            if ($clean !== '') {
                return [self::SETTING => $clean];
            }
        }
        return [];
    }
}
