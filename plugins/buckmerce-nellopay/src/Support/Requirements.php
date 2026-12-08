<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Support;

final class Requirements
{
    /** The oldest releases every gate of .github/workflows/quality.yml runs against (ADR-0013). */
    public const MIN_PHP = '8.1';
    public const MIN_WORDPRESS = '6.6';
    public const MIN_WOOCOMMERCE = '8.7';

    public function is_met(): bool
    {
        return version_compare(PHP_VERSION, self::MIN_PHP, '>=')
            && version_compare((string) get_bloginfo('version'), self::MIN_WORDPRESS, '>=')
            && defined('WC_VERSION')
            && version_compare((string) WC_VERSION, self::MIN_WOOCOMMERCE, '>=');
    }

    public function register_notice(): void
    {
        add_action(
            'admin_notices',
            static function (): void {
                if (! current_user_can('activate_plugins') || ! NoticeScope::applies()) {
                    return;
                }
                echo '<div class="notice notice-error"><p>' . esc_html__('Bank Payments via Nello Pay requires PHP 8.1+, WordPress 6.6+ and WooCommerce 8.7+.', 'buckmerce-nellopay') . '</p></div>';
            }
        );
    }
}
