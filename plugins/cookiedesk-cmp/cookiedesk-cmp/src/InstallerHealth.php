<?php

declare(strict_types=1);

namespace CookieDesk\WordPress;

final class InstallerHealth
{
    /** Scans only WordPress enqueued/registered resources; hardcoded theme scripts remain unknown. */
    public static function manualBootstrapHandles(): array
    {
        $matches = [];
        if (! function_exists('wp_scripts')) {
            return $matches;
        }
        $scripts = wp_scripts();
        $registered = (array) ($scripts->registered ?? []);
        $queue = array_values((array) ($scripts->queue ?? []));
        $visited = [];
        // Inspect only queued handles and recursively queued dependencies.
        // Merely registered but never enqueued scripts must not suppress bootstrap.
        while ($queue !== [] && count($visited) < 300) {
            $handle = array_shift($queue);
            if (! is_string($handle) || isset($visited[$handle]) || ! isset($registered[$handle])) {
                continue;
            }
            $visited[$handle] = true;
            $entry = $registered[$handle];
            foreach ((array) ($entry->deps ?? []) as $dependency) {
                if (is_string($dependency)) {
                    $queue[] = $dependency;
                }
            }
            $registeredScript = $entry;
            $source = $registeredScript->src ?? null;
            if (! is_string($source)) {
                continue;
            }
            $path = wp_parse_url(html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_PATH);
            if (is_string($path) && preg_match('~/(?:cookiedesk|cookiedesk-bootstrap)\.js$~D', $path)) {
                $matches[] = preg_replace('/[^A-Za-z0-9_.-]/', '_', substr((string) $handle, 0, 60));
            }
            if (count($matches) >= 12) {
                break;
            }
        }

        return array_values(array_unique($matches));
    }

    /** @return array<string,mixed> */
    public static function report(mixed $stored, mixed $legacy): array
    {
        try {
            $settings = Settings::fromStorage($stored, $legacy);
            $configuration = $settings->configuration;
            $valid = true;
        } catch (\InvalidArgumentException) {
            $configuration = null;
            $valid = false;
        }
        $manual = self::manualBootstrapHandles();
        $active = is_object($configuration) && $configuration->enabled;
        $publicHttps = false;
        if (function_exists('home_url')) {
            try {
                $publicHttps = str_starts_with(Pairing::siteOrigin(home_url('/')), 'https://');
            } catch (\InvalidArgumentException) {
                $publicHttps = false;
            }
        } else {
            $publicHttps = is_ssl(); // isolated unit fixture without full WordPress.
        }
        $items = [
            'configured' => ($valid && $active) ? 'pass' : 'needs_action',
            'https' => $publicHttps ? 'pass' : 'needs_action',
            'duplicate_enqueued_bootstrap' => $manual === [] ? 'not_detected' : 'needs_action',
            'front_end_verified' => 'not_verified',
            'cache_order' => 'needs_owner_review',
            'consent_api' => ConsentInterop::apiPresent() ? 'requires_live_verification' : 'companion_missing',
            'woocommerce' => CommerceInterop::installed() ? 'requires_checkout_and_attribution_test' : 'not_installed',
            'inline_hardcoded_tags' => 'not_verified',
            'script_modules' => 'needs_owner_review',
            'google_consent_mode' => 'needs_owner_review',
        ];

        return ['schema_version' => 1, 'adapter_version' => Plugin::VERSION,
            'state' => ! $valid ? 'invalid_configuration' : (! $active ? 'not_connected' : ($manual === [] ? 'needs_live_verification' : 'manual_embed_conflict')),
            'checks' => $items, 'known_manual_handles' => $manual, 'blog_id' => get_current_blog_id(),
            'verification_required' => 'CookieDesk Installation: check real preconsent/reject/accept and network/storage',
            'legal_conclusion' => false, 'ready_proves_blocking' => false];
    }
}
