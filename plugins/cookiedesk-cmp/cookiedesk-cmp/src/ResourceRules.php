<?php

declare(strict_types=1);

namespace CookieDesk\WordPress;

require_once __DIR__.'/CommerceInterop.php';

use InvalidArgumentException;

final readonly class ResourceRules
{
    private const CATEGORIES = ['necessary', 'preferences', 'analytics', 'marketing'];

    private const NECESSARY_HANDLES = [
        'jquery', 'jquery-core', 'jquery-migrate', 'underscore', 'backbone', 'moment',
        'react', 'react-dom', 'lodash', 'comment-reply', 'heartbeat',
        'password-strength-meter', 'zxcvbn-async', 'woocommerce', 'wc-cart',
        'wc-cart-fragments', 'wc-checkout', 'wc-add-to-cart', 'wc-add-to-cart-variation',
        'wc-single-product', 'wc-country-select', 'wc-address-i18n', 'selectWoo',
        'wc-credit-card-form',
    ];

    /** @param array<string, string> $scripts
     * @param  array<string, string>  $styles
     */
    private function __construct(private array $scripts, private array $styles) {}

    /** @return array{schema_version: int, script_overrides: array<string, string>, style_overrides: array<string, string>} */
    public static function defaults(): array
    {
        return ['schema_version' => 1, 'script_overrides' => [], 'style_overrides' => []];
    }

    /** @return array{schema_version: int, script_overrides: array<string, string>, style_overrides: array<string, string>} */
    public function toArray(): array
    {
        return ['schema_version' => 1, 'script_overrides' => $this->scripts, 'style_overrides' => $this->styles];
    }

    public static function fromArray(mixed $settings): self
    {
        if (! is_array($settings) || array_diff_key($settings, self::defaults()) !== []
            || array_diff_key(self::defaults(), $settings) !== [] || $settings['schema_version'] !== 1) {
            throw new InvalidArgumentException('Invalid CookieDesk resource rules.');
        }
        foreach (['script_overrides', 'style_overrides'] as $field) {
            $rules = $settings[$field];
            if (! is_array($rules) || count($rules) > 50) {
                throw new InvalidArgumentException('Resource rules must contain at most 50 handle overrides per type.');
            }
            foreach ($rules as $handle => $category) {
                if (! is_string($handle) || preg_match('/^[A-Za-z0-9_.-]{1,80}$/D', $handle) !== 1
                    || ! in_array($category, self::CATEGORIES, true)
                    || (self::protectedHandle($handle) && $category !== 'necessary')) {
                    throw new InvalidArgumentException('Use valid handles/categories and keep core or commerce handles necessary.');
                }
            }
        }

        return new self($settings['script_overrides'], $settings['style_overrides']);
    }

    public static function quarantineInvalid(mixed $settings): self
    {
        $quarantine = [];
        foreach (['script_overrides', 'style_overrides'] as $field) {
            $quarantine[$field] = [];
            $values = is_array($settings) && is_array($settings[$field] ?? null) ? $settings[$field] : [];
            foreach ($values as $handle => $category) {
                if (is_string($handle) && preg_match('/^[A-Za-z0-9_.-]{1,80}$/D', $handle) === 1 && ! self::protectedHandle($handle)) {
                    $quarantine[$field][$handle] = 'quarantine';
                }
            }
        }

        return new self($quarantine['script_overrides'], $quarantine['style_overrides']);
    }

    public function scriptCategory(string $handle, string $source): ?string
    {
        // Woo's WP Consent listener dereferences the deferred attribution object.
        // Keep its exact verified dependency chain inert together, including inline params.
        if ($this->isCommerceAttributionResource($handle, $source)) {
            return 'marketing';
        }
        if (self::protectedHandle($handle) || self::protectedSource($source)) {
            return 'necessary';
        }
        if (isset($this->scripts[$handle])) {
            return $this->scripts[$handle];
        }
        if ($this->isCommerceAttributionResource($handle, $source)) {
            return 'marketing';
        }

        $parts = wp_parse_url($source);
        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        if (in_array($host, ['www.google-analytics.com', 'google-analytics.com'], true)
            && in_array($path, ['/analytics.js', '/ga.js'], true)) {
            return 'analytics';
        }
        if (in_array($host, ['www.googletagmanager.com', 'googletagmanager.com'], true) && $path === '/gtag/js') {
            $ids = [];
            foreach (explode('&', $parts['query'] ?? '') as $parameter) {
                $pair = explode('=', $parameter, 2);
                if (urldecode($pair[0]) === 'id') {
                    $ids[] = urldecode($pair[1] ?? '');
                }
            }
            $id = count($ids) === 1 ? $ids[0] : null;
            if (is_string($id) && preg_match('/^(?:G|UA)-[A-Z0-9-]+$/D', $id) === 1) {
                return 'analytics';
            }
            if (is_string($id) && preg_match('/^(?:AW|DC)-[A-Z0-9-]+$/D', $id) === 1) {
                return 'marketing';
            }
        }
        if ($host === 'connect.facebook.net' && preg_match('~^/[a-z]{2}_[A-Z]{2}/fbevents\.js$~D', $path) === 1) {
            return 'marketing';
        }

        return null;
    }

    public function styleCategory(string $handle, string $source): ?string
    {
        if (self::protectedHandle($handle) || self::protectedSource($source)) {
            return 'necessary';
        }

        return $this->styles[$handle] ?? null;
    }

    private static function protectedHandle(string $handle): bool
    {
        return in_array($handle, self::NECESSARY_HANDLES, true)
            || CommerceInterop::protectedHandle($handle)
            || str_starts_with($handle, 'wp-') || str_starts_with($handle, 'wc-blocks-');
    }

    private function isCommerceAttributionResource(string $handle, string $source): bool
    {
        if (! defined('WC_PLUGIN_FILE') || ! function_exists('plugins_url')) {
            return false;
        }
        $paths = ['sourcebuster-js' => 'assets/js/sourcebuster/sourcebuster',
            'wc-order-attribution' => 'assets/js/frontend/order-attribution',
            'wp-consent-api-integration' => 'assets/js/frontend/wp-consent-api-integration'];
        if (! isset($paths[$handle])) {
            return false;
        }
        $parts = wp_parse_url($source);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        foreach (['.js', '.min.js'] as $suffix) {
            $expected = wp_parse_url(plugins_url($paths[$handle].$suffix, WC_PLUGIN_FILE));
            if (strtolower($parts['scheme'] ?? '') === strtolower($expected['scheme'] ?? '')
                && strtolower($parts['host'] ?? '') === strtolower($expected['host'] ?? '')
                && ($parts['port'] ?? null) === ($expected['port'] ?? null)
                && ($parts['path'] ?? '') === ($expected['path'] ?? '')) {
                return true;
            }
        }

        return false;
    }

    private static function protectedSource(string $source): bool
    {
        $host = strtolower((string) wp_parse_url($source, PHP_URL_HOST));
        $path = (string) wp_parse_url($source, PHP_URL_PATH);
        $coreOrigin = function_exists('includes_url') ? includes_url() : null;
        $localCore = preg_match('~/wp-includes/(?:js|css)/~', $path) === 1
            && ($host === '' || (is_string($coreOrigin)
                && $host === strtolower((string) wp_parse_url($coreOrigin, PHP_URL_HOST))
                && wp_parse_url($source, PHP_URL_PORT) === wp_parse_url($coreOrigin, PHP_URL_PORT)));

        // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- hosts kept as necessary (never blocked); the plugin loads nothing from them.
        return in_array($host, ['js.stripe.com', 'www.paypal.com', 'www.paypalobjects.com', 'hcaptcha.com', 'js.hcaptcha.com', 'challenges.cloudflare.com'], true)
            || $localCore
            || (in_array($host, ['www.google.com', 'www.recaptcha.net'], true)
                && str_starts_with($path, '/recaptcha/'));
    }
}
