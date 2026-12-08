<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay;

use Buckmerce\NelloPay\Exception\ConfigurationException;

/**
 * The two Nello Pay environments. Hosts are fixed constants so no request data or setting can
 * redirect API traffic (SSRF protection); the hosted checkout a customer is sent to must live
 * on the same registrable domain (open-redirect protection).
 */
final class NelloPayEnvironment
{
    public const SANDBOX = 'sandbox';
    public const PRODUCTION = 'production';

    /** docs/api/NELLO_PAY_CHECKOUT.md §2. */
    private const HOSTS = array(
        self::SANDBOX => 'https://checkout.sandbox.neonomics.io',
        self::PRODUCTION => 'https://checkout.neonomics.io',
    );

    /** Registrable domain of every documented hosted-checkout URL. */
    private const CHECKOUT_DOMAIN = 'neonomics.io';

    private function __construct(public readonly string $name)
    {
    }

    /** @throws ConfigurationException */
    public static function from_string(string $name): self
    {
        if (! isset(self::HOSTS[$name])) {
            throw new ConfigurationException('Unsupported Nello Pay environment.');
        }
        return new self($name);
    }

    public static function is_valid(string $name): bool
    {
        return isset(self::HOSTS[$name]);
    }

    public function base_url(): string
    {
        return self::HOSTS[$this->name];
    }

    public function is_production(): bool
    {
        return self::PRODUCTION === $this->name;
    }

    /**
     * Whether a URL returned by Nello Pay may be handed to the customer's browser: HTTPS, no
     * credentials, no unusual port, and a host on the Nello Pay checkout domain.
     */
    public static function is_checkout_url(string $url): bool
    {
        if ('' === $url || strlen($url) > 2000 || 1 === preg_match('/[\x00-\x20\x7F]/', $url)) {
            return false;
        }
        $parts = wp_parse_url($url);
        if (! is_array($parts) || 'https' !== strtolower((string) ($parts['scheme'] ?? '')) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (isset($parts['port']) && 443 !== (int) $parts['port']) {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        return self::CHECKOUT_DOMAIN === $host || str_ends_with($host, '.' . self::CHECKOUT_DOMAIN);
    }
}
