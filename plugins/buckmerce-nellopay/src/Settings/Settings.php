<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Settings;

use Buckmerce\NelloPay\NelloPay\Checkout\CheckoutRequest;
use Buckmerce\NelloPay\NelloPay\Market;
use Buckmerce\NelloPay\NelloPay\NelloPayEnvironment;
use Buckmerce\NelloPay\NelloPay\Webhook\WebhookAuthenticator;

/**
 * Immutable, validated view of the gateway settings option. All other code
 * reads configuration through this class instead of the raw option array.
 */
final class Settings
{
    public const OPTION = 'woocommerce_buckmerce_nellopay_settings';
    public const GATEWAY_ID = 'buckmerce_nellopay';
    /** Stored keys never contain whitespace; anything longer than this is not a key. */
    public const API_KEY_MAX = 200;

    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(): self
    {
        $stored = function_exists('get_option') ? get_option(self::OPTION, array()) : array();
        return new self(is_array($stored) ? $stored : array());
    }

    /** @param array<string, mixed> $values */
    public static function from_array(array $values): self
    {
        return new self($values);
    }

    /** Whether the merchant accepts NEW Pay by Bank payments. Existing payments are maintained regardless. */
    public function enabled(): bool
    {
        return 'yes' === ($this->values['enabled'] ?? 'no');
    }

    public function title(): string
    {
        $title = $this->string('title');
        return '' !== $title ? $title : __('Pay by Bank', 'buckmerce-nellopay');
    }

    public function description(): string
    {
        $description = $this->string('description');
        return '' !== $description ? $description : __('Securely pay directly from your bank account.', 'buckmerce-nellopay');
    }

    public function environment_name(): string
    {
        $environment = $this->string('environment');
        return NelloPayEnvironment::is_valid($environment) ? $environment : NelloPayEnvironment::SANDBOX;
    }

    public function environment_is_valid(): bool
    {
        return NelloPayEnvironment::is_valid($this->string('environment', NelloPayEnvironment::SANDBOX));
    }

    public function environment(): NelloPayEnvironment
    {
        return NelloPayEnvironment::from_string($this->environment_name());
    }

    public function is_production(): bool
    {
        return NelloPayEnvironment::PRODUCTION === $this->environment_name();
    }

    /** Server-side only. Never render, log or send this value to the browser. */
    public function api_key(): string
    {
        return $this->string('api_key');
    }

    public function has_api_key(): bool
    {
        return '' !== $this->api_key();
    }

    /** Printable ASCII without spaces: what the settings screen and the REST API accept as an API key. */
    public static function is_acceptable_api_key(#[\SensitiveParameter] string $key): bool
    {
        return strlen($key) <= self::API_KEY_MAX && 1 === preg_match('/^[\x21-\x7E]+$/', $key);
    }

    /**
     * The key Nello Pay repeats in the "api-key" header of every webhook request (the merchant
     * enters the same value in the Merchant Portal). Server-side only.
     */
    public function webhook_key(): string
    {
        return $this->string('webhook_key');
    }

    public function has_webhook_key(): bool
    {
        return WebhookAuthenticator::is_acceptable_key($this->webhook_key());
    }

    /** Non-secret identity of the configured Nello Pay account. */
    public function account_fingerprint(): string
    {
        return AccountIdentity::fingerprint($this->api_key());
    }

    /** Two-letter code of the Nello Pay market, or '' when none is selected. */
    public function country(): string
    {
        $country = strtoupper($this->string('country'));
        return Market::is_valid($country) ? $country : '';
    }

    public function market(): ?Market
    {
        return Market::for_country($this->country());
    }

    /** The store name shown to the customer inside Nello Pay. */
    public function client_name(): string
    {
        $name = $this->string('client_name');
        if ('' === $name && function_exists('get_bloginfo')) {
            $name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        }
        return CheckoutRequest::client_name($name);
    }

    /** Template of the payment message; {order_number} is replaced by the order number. */
    public function remittance_template(): string
    {
        $template = $this->string('remittance_template');
        return '' === $template ? CheckoutRequest::DEFAULT_REMITTANCE_TEMPLATE : $template;
    }

    public function debug(): bool
    {
        return 'yes' === ($this->values['debug'] ?? 'no');
    }

    private function string(string $key, string $default = ''): string
    {
        $value = $this->values[$key] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }
}
