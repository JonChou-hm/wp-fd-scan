<?php

declare(strict_types=1);

namespace CookieDesk\WordPress;

use InvalidArgumentException;

final readonly class Configuration
{
    public const SCHEMA_VERSION = 1;

    public const OPTION_NAME = 'cookiedesk_cmp';

    public const ENVIRONMENTS = ['production', 'staging', 'development'];

    private function __construct(
        public bool $enabled,
        public string $publicKey,
        public string $cmpOrigin,
        public string $environment,
    ) {}

    /** @return array{schema_version: int, enabled: bool, public_key: string, cmp_origin: string, environment: string} */
    public static function defaults(): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'enabled' => false,
            'public_key' => '',
            'cmp_origin' => '',
            'environment' => 'production',
        ];
    }

    public static function fromArray(mixed $settings): self
    {
        if (! is_array($settings) || array_diff_key($settings, self::defaults()) !== []
            || array_diff_key(self::defaults(), $settings) !== []
            || $settings['schema_version'] !== self::SCHEMA_VERSION
            || ! is_bool($settings['enabled'])
            || ! is_string($settings['public_key'])
            || ! is_string($settings['cmp_origin'])
            || ! in_array($settings['environment'], self::ENVIRONMENTS, true)) {
            throw new InvalidArgumentException('Invalid CookieDesk adapter configuration.');
        }

        $publicKey = trim($settings['public_key']);
        if (($settings['enabled'] || $publicKey !== '') && preg_match('/^cd_[A-Za-z0-9]{48}$/D', $publicKey) !== 1) {
            throw new InvalidArgumentException('Use the property public key from CookieDesk Deployment.');
        }

        $origin = self::origin(trim($settings['cmp_origin']), $settings['environment'], $settings['enabled']);

        return new self($settings['enabled'], $publicKey, $origin, $settings['environment']);
    }

    /** @return array{schema_version: int, enabled: bool, public_key: string, cmp_origin: string, environment: string} */
    public function toArray(): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'enabled' => $this->enabled,
            'public_key' => $this->publicKey,
            'cmp_origin' => $this->cmpOrigin,
            'environment' => $this->environment,
        ];
    }

    /** @return array<string, string> */
    public function bootstrapAttributes(): array
    {
        if (! $this->enabled) {
            return [];
        }

        return [
            'id' => 'cookiedesk-cmp-bootstrap',
            'src' => $this->cmpOrigin.'/build/cmp/cookiedesk-bootstrap.js',
            'data-cookiedesk-key' => $this->publicKey,
            'data-cookiedesk-adapter' => 'wordpress',
            'data-cookiedesk-environment' => $this->environment,
        ];
    }

    private static function origin(string $origin, string $environment, bool $required): string
    {
        if ($origin === '' && ! $required) {
            return '';
        }

        $parts = wp_parse_url($origin);
        if ($parts === false || filter_var($origin, FILTER_VALIDATE_URL) === false
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ! in_array($parts['path'] ?? '', ['', '/'], true)
            || ! isset($parts['host'], $parts['scheme'])
            || ! in_array($parts['scheme'], ['https', 'http'], true)
            || (isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535))) {
            throw new InvalidArgumentException('Use a CMP origin without credentials, path, query or fragment.');
        }

        $host = strtolower($parts['host']);
        if ($parts['scheme'] !== 'https' && ($environment !== 'development'
            || ! in_array($host, ['localhost', '127.0.0.1', '[::1]'], true))) {
            throw new InvalidArgumentException('HTTPS is required; development HTTP is limited to loopback hosts.');
        }

        return $parts['scheme'].'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
