<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Checkout;

use Buckmerce\NelloPay\NelloPay\Market;
use Buckmerce\NelloPay\Payment\PaymentSnapshot;
use Buckmerce\NelloPay\Support\ExactJson;

/**
 * Builds the body of POST /api/v1/checkout-requests exclusively from server-side data: the
 * immutable snapshot, the WooCommerce order and merchant settings
 * (docs/api/NELLO_PAY_CHECKOUT.md §3). No customer name, email address or postal address is sent.
 */
final class CheckoutRequest
{
    public const ORDER_NUMBER_PLACEHOLDER = '{order_number}';
    public const DEFAULT_REMITTANCE_TEMPLATE = 'Order {order_number}';
    public const CLIENT_NAME_MAX = 70;

    /**
     * @param array{success:string, fail:string, cancel:string} $urls
     * @param array<string, mixed>                              $options Optional fields, already reduced by optional_fields().
     * @return array<string, mixed>
     */
    public static function build(PaymentSnapshot $snapshot, Market $market, string $language, string $remittance_info, string $client_name, array $urls, array $options = array()): array
    {
        $body = array(
            // Correlation only: order ID and a random attempt reference, no personal data.
            'referenceId' => $snapshot->reference(),
            'amount' => ExactJson::number($snapshot->amount),
            'currency' => $snapshot->currency,
            'country' => $market->country,
            'language' => in_array($language, Market::LANGUAGES, true) ? $language : Market::DEFAULT_LANGUAGE,
            'remittanceInfo' => $remittance_info,
            'successUrl' => $urls['success'],
            'failUrl' => $urls['fail'],
            'cancelUrl' => $urls['cancel'],
            // The customer returns to the store by themselves after a successful payment.
            'autoRedirect' => true,
        );
        $client_name = self::client_name($client_name);
        if ('' !== $client_name) {
            $body['clientName'] = $client_name;
        }
        // Optional fields never replace what the snapshot, the order and the settings decide.
        return $body + self::optional_fields($options);
    }

    /**
     * The optional checkout fields a store may add (filter buckmerce_nellopay_checkout_options):
     * a receiving account other than the one saved in the Merchant Portal, its address, and the
     * branding identifiers Neonomics issues. Everything else — and everything malformed — is
     * dropped, so the amount, the currency, the reference and the return addresses can never be
     * changed this way.
     *
     * @param mixed $options
     * @return array<string, mixed>
     */
    public static function optional_fields($options): array
    {
        if (! is_array($options)) {
            return array();
        }
        $fields = array();
        $account = self::creditor_account($options['creditorAccount'] ?? null);
        if (array() !== $account) {
            $fields['creditorAccount'] = $account;
        }
        if (is_array($options['creditorAddress'] ?? null)) {
            $address = array();
            foreach (array('creditorStreetName', 'creditorBuildingNumber', 'creditorPostalCode', 'creditorCity', 'creditorCountry') as $key) {
                $value = is_string($options['creditorAddress'][$key] ?? null) ? self::client_name($options['creditorAddress'][$key]) : '';
                if ('' !== $value) {
                    $address[$key] = $value;
                }
            }
            if (array() !== $address) {
                $fields['creditorAddress'] = $address;
            }
        }
        foreach (array('customerLogoName', 'whiteLabel') as $key) {
            if (is_string($options[$key] ?? null) && 1 === preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $options[$key])) {
                $fields[$key] = $options[$key];
            }
        }
        return $fields;
    }

    /**
     * creditorName plus an IBAN or a BBAN (and, with a Swedish BBAN, a BIC).
     *
     * @param mixed $account
     * @return array<string, string>
     */
    private static function creditor_account($account): array
    {
        if (! is_array($account) || ! is_string($account['creditorName'] ?? null)) {
            return array();
        }
        $name = self::client_name($account['creditorName']);
        $iban = is_string($account['iban'] ?? null) ? strtoupper(preg_replace('/\s+/', '', $account['iban']) ?? '') : '';
        $bban = is_string($account['bban'] ?? null) ? (preg_replace('/\s+/', '', $account['bban']) ?? '') : '';
        $result = array('creditorName' => $name);
        if (1 === preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{9,30}$/', $iban)) {
            $result['iban'] = $iban;
        } elseif (1 === preg_match('/^[0-9]{5,30}$/', $bban)) {
            $result['bban'] = $bban;
            $bic = is_string($account['bic'] ?? null) ? strtoupper(trim($account['bic'])) : '';
            if (1 === preg_match('/^[A-Z0-9]{8}(?:[A-Z0-9]{3})?$/', $bic)) {
                $result['bic'] = $bic;
            }
        }
        return '' === $name || 1 === count($result) ? array() : $result;
    }

    /**
     * The unstructured payment message. Banks limit both its length (140 characters in general,
     * 10 in Sweden, 20 at a Danish bank) and its characters, so the text is reduced to the
     * characters every bank accepts and, when the merchant's template does not fit the market,
     * replaced by the order number alone.
     */
    public static function remittance_info(string $template, string $order_number, int $max): string
    {
        $number = self::bank_text($order_number);
        $template = '' === trim($template) ? self::DEFAULT_REMITTANCE_TEMPLATE : $template;
        $text = self::bank_text(str_replace(self::ORDER_NUMBER_PLACEHOLDER, $number, $template));
        if ('' === $text || strlen($text) > $max) {
            $text = $number;
        }
        if (strlen($text) > $max) {
            // Keep the end of a long order number: it is the part that distinguishes orders.
            $text = ltrim(substr($text, -$max));
        }
        return '' === $text ? 'Order' : $text;
    }

    /** The store name shown to the customer inside Nello Pay. */
    public static function client_name(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F<>]+/u', ' ', wp_strip_all_tags($name)) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        return function_exists('mb_substr') ? trim(mb_substr($name, 0, self::CLIENT_NAME_MAX)) : trim(substr($name, 0, self::CLIENT_NAME_MAX));
    }

    /** Letters, digits, spaces and the punctuation of the SEPA basic character set. */
    private static function bank_text(string $value): string
    {
        $value = wp_strip_all_tags($value);
        $value = function_exists('remove_accents') ? remove_accents($value) : $value;
        $value = preg_replace('/[^A-Za-z0-9 \/\-?:().,\'+]/', ' ', $value) ?? '';
        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }
}
