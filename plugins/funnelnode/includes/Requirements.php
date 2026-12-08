<?php
declare(strict_types=1);

namespace FunnelNode;

defined('ABSPATH') || exit;

final class Requirements
{
    private const MIN_PHP = '8.1';
    private const MIN_WP  = '6.3';

    public static function met(): bool
    {
        return version_compare(PHP_VERSION, self::MIN_PHP, '>=')
            && version_compare(get_bloginfo('version'), self::MIN_WP, '>=');
    }

    public static function render_notice(): void
    {
        $message = sprintf(
            /* translators: 1: required PHP version, 2: required WP version */
            __(
                'FunnelNode requires PHP %1$s+ and WordPress %2$s+. The plugin has been halted.',
                'funnelnode'
            ),
            self::MIN_PHP,
            self::MIN_WP
        );

        printf('<div class="notice notice-error"><p>%s</p></div>', esc_html($message));
    }
}
