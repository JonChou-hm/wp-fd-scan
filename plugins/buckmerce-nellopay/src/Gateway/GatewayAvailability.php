<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Gateway;

use Buckmerce\NelloPay\Settings\Settings;

/**
 * Decides whether NEW Pay by Bank payments can be offered. Pure: every input is explicit,
 * which keeps the rules unit-testable and reusable by diagnostics.
 *
 * Accepting new payments and maintaining existing ones are separate concerns: a disabled or
 * incomplete gateway hides Pay by Bank at checkout, but webhooks and the processing of
 * existing payments keep running.
 */
final class GatewayAvailability
{
    public const DISABLED = 'disabled';
    public const INVALID_ENVIRONMENT = 'invalid_environment';
    public const MISSING_API_KEY = 'missing_api_key';
    public const MISSING_WEBHOOK_KEY = 'missing_webhook_key';
    public const MISSING_MARKET = 'missing_market';
    public const UNSUPPORTED_CURRENCY = 'unsupported_currency';
    public const PRODUCTION_REQUIRES_HTTPS = 'production_requires_https';

    /** @return list<string> Problems independent of the cart/order that block new payments. */
    public static function configuration_problems(Settings $settings): array
    {
        $problems = array();
        if (! $settings->enabled()) {
            $problems[] = self::DISABLED;
        }
        foreach (self::setup_problems($settings) as $problem) {
            $problems[] = $problem;
        }
        return $problems;
    }

    /** @return list<string> Configuration problems other than the on/off switch. */
    public static function setup_problems(Settings $settings): array
    {
        $problems = array();
        if (! $settings->environment_is_valid()) {
            $problems[] = self::INVALID_ENVIRONMENT;
        }
        if (! $settings->has_api_key()) {
            $problems[] = self::MISSING_API_KEY;
        }
        if (! $settings->has_webhook_key()) {
            // Without an authenticated webhook no payment could ever be confirmed.
            $problems[] = self::MISSING_WEBHOOK_KEY;
        }
        if (null === $settings->market()) {
            $problems[] = self::MISSING_MARKET;
        }
        return $problems;
    }

    /** @return list<string> Empty when the gateway may be offered for a new payment. */
    public static function problems(Settings $settings, string $currency, bool $https): array
    {
        $problems = self::configuration_problems($settings);
        $market = $settings->market();
        if (null !== $market && ! $market->accepts_currency($currency)) {
            $problems[] = self::UNSUPPORTED_CURRENCY;
        }
        if ($settings->environment_is_valid() && $settings->environment()->is_production() && ! $https) {
            $problems[] = self::PRODUCTION_REQUIRES_HTTPS;
        }
        return $problems;
    }

    public static function site_uses_https(): bool
    {
        return function_exists('wc_site_is_https') ? wc_site_is_https() : 'https' === wp_parse_url(home_url(), PHP_URL_SCHEME);
    }
}
