<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Lifecycle;

use SendigramMail\Support\Requirements;
use SendigramMail\Sync\ImportLog;
use SendigramMail\Sync\Reconciler;
use SendigramMail\Sync\SyncState;

/**
 * Plugin activation logic (register_activation_hook).
 */
class Activator
{
    public static function activate(): void
    {
        $requirements = Requirements::fromEnvironment();
        if (!$requirements->isSatisfied()) {
            self::bail($requirements->getErrorMessage());
        }

        self::setDefaultOptions();
        ImportLog::createTable();
        Reconciler::schedule();
        self::storeVersions();
        self::resetStrandedSync();

        // Extension point: future activation of the Sendigram connection.
    }

    /**
     * Aborts activation: deactivates the plugin and shows a message.
     */
    private static function bail(string $message): void
    {
        deactivate_plugins(plugin_basename(SENDIGRAM_MAIL_FILE));
        wp_die(
            esc_html($message),
            esc_html__('Plugin activation error', 'sendigram-mail'),
            ['back_link' => true]
        );
    }

    /**
     * Creates the default options without overwriting existing ones (important on reactivation).
     */
    private static function setDefaultOptions(): void
    {
        if (get_option('sendigram_mail_settings', null) === null) {
            add_option('sendigram_mail_settings', self::defaultSettings());
        }
    }

    /**
     * @return array<string,mixed>
     */
    private static function defaultSettings(): array
    {
        return [
            'api_key' => '',
            'connection_active' => false,
        ];
    }

    /**
     * Stores the plugin and DB schema versions for future migrations.
     */
    private static function storeVersions(): void
    {
        update_option('sendigram_mail_version', SENDIGRAM_MAIL_VERSION);

        if (get_option('sendigram_mail_db_version', null) === null) {
            add_option('sendigram_mail_db_version', SENDIGRAM_MAIL_DB_VERSION);
        }
    }

    /**
     * Runs schema migrations on plugin load when the stored DB version trails
     * the code. register_activation_hook does not fire on a plugin-file update,
     * so this covers silent upgrades. Cheap: one option read then early return.
     */
    public static function maybeUpgradeSchema(): void
    {
        $stored = (int) get_option('sendigram_mail_db_version', 0);
        if ($stored >= (int) SENDIGRAM_MAIL_DB_VERSION) {
            return;
        }

        ImportLog::createTable();
        Reconciler::schedule();
        update_option('sendigram_mail_db_version', SENDIGRAM_MAIL_DB_VERSION);
    }

    /**
     * Resets a sync run left in a non-terminal state by a prior deactivation.
     * Deactivation unschedules the batch cron, so a queued/running run would
     * otherwise stay stuck forever — blocking new runs via the already-running
     * guard — because no batch is left to advance or cancel it.
     */
    private static function resetStrandedSync(): void
    {
        $state = new SyncState();
        if ($state->isRunning()) {
            $state->update(['status' => 'cancelled', 'message' => '']);
        }
    }
}
