<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Integrity;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * FREE distribution information, NOT a publisher signature verifier.
 *
 * PRO 0.1.50 calls RuntimeVerifier::verify() when rendering its combined
 * diagnostics. Keep the public class and return shape stable.
 * The FREE ZIP SHA-256 and optional publisher attestation live outside
 * the WordPress.org distribution in independently verifiable release evidence.
 */
final class RuntimeVerifier
{
    private const PAGE = 'aist-integrity';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu'], 120);
    }

    public static function menu(): void
    {
        add_submenu_page(
            'ai-seo-toolkit',
            __('Build Information (FREE)', 'pirat-ai-discovery-toolkit'),
            __('Build Information (FREE)', 'pirat-ai-discovery-toolkit'),
            'manage_options',
            self::PAGE,
            [self::class, 'render']
        );
    }

    public static function verify(): array
    {
        return [
            'status'            => 'UNSIGNED_FREE',
            'build_fingerprint' => defined('AIST_BUILD_FINGERPRINT')
                ? (string) AIST_BUILD_FINGERPRINT : '',
            'manifest'          => 'EXTERNAL_ONLY',
            'signature'         => 'NOT_APPLICABLE',
            'payload'           => 'EXTERNAL_ONLY',
            'critical'          => 'EXTERNAL_ONLY',
            'source_commit'     => 'See external release evidence',
        ];
    }

    public static function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to view build information.', 'pirat-ai-discovery-toolkit'));
        }
        $result = self::verify();
        echo '<div class="wrap"><h1>'
            . esc_html__('P-I-R-@-T™ FREE Build Information', 'pirat-ai-discovery-toolkit')
            . '</h1>';
        echo '<p>'
            . esc_html__('This WordPress.org FREE build does not contain a publisher signature or perform local publisher-signature verification. The build fingerprint is an informational label, not proof of authenticity. Check official WordPress.org distribution checksums or independently published release evidence.', 'pirat-ai-discovery-toolkit')
            . '</p>';
        echo '<table class="widefat striped"><tbody>';
        self::row('Mode', (string) $result['status']);
        self::row('Build fingerprint (informational)', (string) $result['build_fingerprint']);
        self::row('Publisher signature', (string) $result['signature']);
        self::row('Independent verification', (string) $result['source_commit']);
        echo '</tbody></table></div>';
    }

    private static function row(string $label, string $value): void
    {
        echo '<tr><th scope="row">' . esc_html($label)
            . '</th><td><code>' . esc_html($value) . '</code></td></tr>';
    }
}
