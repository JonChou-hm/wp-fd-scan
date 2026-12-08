<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail;

/**
 * Plugin runtime entry point (singleton).
 */
final class Plugin
{
    /** @var Plugin|null */
    private static $instance = null;

    private function __construct()
    {
    }

    private function __clone()
    {
    }

    /**
     * Returns the single instance and boots the runtime on first access.
     */
    public static function instance(): Plugin
    {
        if (self::$instance === null) {
            self::$instance = new self();
            self::$instance->boot();
        }

        return self::$instance;
    }

    /**
     * Registers runtime hooks. Extension point for future modules
     * (admin, settings, Sendigram API).
     */
    private function boot(): void
    {
        Lifecycle\Activator::maybeUpgradeSchema();

        // REST works outside the admin context, so register it unconditionally.
        (new Rest\ConnectionController())->register();
        (new Rest\SyncController())->register();
        (new Rest\WebhookController())->register();

        // Background sync runner: cron has no admin context, so register always.
        (new Sync\Runner())->register();
        (new Sync\Reconciler())->register();

        if (is_admin()) {
            (new Admin\AdminMenu())->register();
            (new Admin\Assets())->register();
        }
    }
}
