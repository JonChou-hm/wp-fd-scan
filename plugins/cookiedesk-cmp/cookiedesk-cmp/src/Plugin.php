<?php

declare(strict_types=1);

namespace CookieDesk\WordPress;

// Standalone PHP contract tests may load Plugin.php directly.
require_once __DIR__.'/InstallerHealth.php';
require_once __DIR__.'/ConsentInterop.php';
require_once __DIR__.'/CommerceInterop.php';
require_once __DIR__.'/CacheInterop.php';

final class Plugin
{
    public const VERSION = '0.5.5';

    public const HEAD_PRIORITY = -1000000;

    private bool $registered = false;

    private bool $headRendered = false;

    private readonly TagAdapter $tags;

    public function __construct(
        private readonly ?Configuration $configuration,
        ResourceRules $rules,
        private readonly string $healthUrl,
        private readonly bool $resourceControlEnabled,
    ) {
        $this->tags = new TagAdapter($rules, $configuration?->enabled === true);
    }

    public function register(): void
    {
        if ($this->registered || ! $this->resourceControlEnabled) {
            return;
        }
        $this->registered = true;
        $this->tags->register();
        add_action('wp_head', [$this, 'renderHead'], self::HEAD_PRIORITY);
        add_action('wp_head', [$this->tags, 'reviewScriptModules'], 2);
        add_action('wp_footer', [$this->tags, 'reviewScriptModules'], 9);
        add_action('wp_footer', [$this, 'renderDiagnostics'], PHP_INT_MAX);
    }

    public function headMarkup(?string $nonce = null): string
    {
        if (! $this->resourceControlEnabled) {
            return '';
        }
        $markup = '';
        $attributes = $this->configuration?->bootstrapAttributes() ?? [];
        $manual = InstallerHealth::manualBootstrapHandles();
        if ($attributes !== [] && $manual === []) {
            if ($nonce !== null && $nonce !== '') {
                $attributes['nonce'] = $nonce;
            }
            $markup = self::scriptMarkup($attributes);
        }

        if ($attributes !== [] && $manual === []) {
            // Read-only GTM Consent Mode bridge, immediately after the synchronous
            // bootstrap. Idempotent when a site already has this integration.
            $markup .= self::scriptMarkup([
                'src' => $this->configuration->cmpOrigin.'/integrations/cookiedesk-gtm-bridge.v1.js',
                'data-cookiedesk-wp-bridge' => '1',
                ...($nonce !== null && $nonce !== '' ? ['nonce' => $nonce] : []),
            ]);
        }

        return $markup.self::scriptMarkup([
            'src' => preg_replace('~/health\.js$~D', '/resources.js', $this->healthUrl).'?ver='.self::VERSION,
            ...($nonce !== null && $nonce !== '' ? ['nonce' => $nonce] : []),
        ]).self::scriptMarkup([
            'src' => $this->healthUrl.'?ver='.self::VERSION,
            'defer' => true,
            'data-cookiedesk-wp-health' => '1.2.0',
            'data-cookiedesk-wp-adapter-version' => self::VERSION,
            'data-cookiedesk-state' => $attributes === [] ? 'configuration_invalid' : ($manual !== [] ? 'manual_embed_conflict' : 'runtime_pending'),
            ...($nonce !== null && $nonce !== '' ? ['nonce' => $nonce] : []),
        ]);
    }

    public function renderHead(): void
    {
        if ($this->headRendered) {
            return;
        }
        $this->headRendered = true;
        $nonce = apply_filters('cookiedesk_cmp_bootstrap_nonce', null);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with wp_get_script_tag(), which escapes every attribute.
        echo $this->headMarkup(is_string($nonce) ? $nonce : null);
    }

    public function renderDiagnostics(): void
    {
        $diagnostics = wp_json_encode([
            'version' => '1.2.0', 'adapter_version' => self::VERSION,
            'review_required' => $this->tags->reviewRequired(),
            'wp_consent_api' => ConsentInterop::diagnostic(),
            'woocommerce' => CommerceInterop::diagnostic(),
            'cache_compatibility' => CacheInterop::report(),
            'legal_conclusion' => false,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if (is_string($diagnostics)) {
            wp_print_inline_script_tag($diagnostics, ['type' => 'application/json', 'id' => 'cookiedesk-cmp-wordpress-diagnostics']);
        }
    }

    /** @param array<string, string|bool> $attributes */
    private static function scriptMarkup(array $attributes): string
    {
        // Rocket Loader exclusion must precede src; optimizer hints are defense in depth.
        return wp_get_script_tag([
            'data-cfasync' => 'false', 'data-no-optimize' => '1', 'data-noptimize' => '1',
            ...$attributes,
        ]);
    }
}
