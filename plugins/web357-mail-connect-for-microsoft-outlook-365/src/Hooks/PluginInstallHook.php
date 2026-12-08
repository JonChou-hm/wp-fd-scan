<?php

/* ======================================================
 # Web357 Mail Connect for Microsoft Outlook 365 for WordPress - v1.0.4 (free version)
 # -------------------------------------------------------
 # Author: Web357
 # Copyright © 2014-2026 Web357. All rights reserved.
 # License: GNU/GPLv3, http://www.gnu.org/licenses/gpl-3.0.html
 # Website: https://www.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin
 # Demo: 
 # Support: https://www.web357.com/support
 # Last modified: Monday 07 December 2026, 09:29:01 PM
 ========================================================= */

declare(strict_types=1);

namespace Web357\WP\MicrosoftOutlook365MailConnect\Hooks;

defined('ABSPATH') || exit;

use ReflectionClass;
use Throwable;
use Web357\WP\MicrosoftOutlook365MailConnect\Migrations\MigrationInterface;
use Web357\WP\MicrosoftOutlook365MailConnect\MO365MCEngine;

class PluginInstallHook extends HookAbstract
{
    /** @var bool */
    private bool $hasMigrationTableBeenCreated = false;

    /**
     * Register the plugin install hook.
     */
    public function register(): void
    {
        /* plugin updates */
        if (MO365MCEngine::$pluginSettings->pluginVersion !== MO365MCEngine::$pluginVersion && (is_admin() || defined('WP_CLI'))) {
            add_action('plugins_loaded', [$this, 'onPluginUpdate'], 10, 0);
        }
    }

    /**
     * Handle the plugin installation.
     * This method is called when the plugin is installed.
     *
     * @return void
     */
    public static function onPluginInstall(): void
    {
        $instance = new PluginInstallHook();
        $instance->runMigrations();
    }

    /**
     * Handle the plugin update.
     * This method is called when the plugin is updated.
     *
     * @return void
     */
    public function onPluginUpdate(): void
    {
        $this->runMigrations();
    }

    /**
     * Handle plugin deactivation.
     *
     * @return void
     */
    public static function onPluginDeactivate(): void
    {
        // No schedules to clear for now
    }

    /**
     * Handle the plugin uninstallation.
     * This method is called when the plugin is uninstalled.
     *
     * @return void
     */
    public static function onPluginUninstall(): void
    {
        $allPlugins = array_keys(get_plugins());
        foreach ($allPlugins as $pluginName) {
            if ((strpos($pluginName, '/web357-mail-connect-for-microsoft-outlook-365-pro.php') !== false && MO365MCEngine::$pluginName === 'web357-mail-connect-for-microsoft-outlook-365') || (strpos($pluginName, '/web357-mail-connect-for-microsoft-outlook-365.php') !== false && MO365MCEngine::$pluginName === 'web357-mail-connect-for-microsoft-outlook-365-pro')) {
                return;
            }
        }

        global $wpdb;
        $tableNames = [
            $wpdb->prefix . 'web357_mail365_migrations',
            $wpdb->prefix . 'web357_mail365_mail_log',
        ];
        foreach ($tableNames as $tableName) {
            // $tableName is built from $wpdb->prefix and a fixed suffix (no user input); table teardown on uninstall.
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query("DROP TABLE IF EXISTS {$tableName}");
        }

        MO365MCEngine::$pluginSettings->deleteSettings();
    }

    /**
     * Discover, filter and run all pending Migration classes in order.
     */
    public function runMigrations(): void
    {
        $migrationsDir = dirname(plugin_dir_path(__FILE__)) . '/Migrations/';
        $migrationFiles = glob($migrationsDir . 'Migration*.php') ?: [];

        $migrationFiles = array_filter($migrationFiles, static function (string $file): bool {
            return strpos($file, 'MigrationAbstract.php') === false
                && strpos($file, 'MigrationInterface.php') === false;
        });
        sort($migrationFiles, SORT_STRING);

        foreach ($migrationFiles as $file) {
            $baseClassName = basename($file, '.php');

            if ($this->hasMigrationBeenApplied($baseClassName)) {
                continue;
            }

            $className = 'Web357\\WP\\MicrosoftOutlook365MailConnect\\Migrations\\' . $baseClassName;
            $reflection = new ReflectionClass($className);
            if (!$reflection->implementsInterface(MigrationInterface::class)) {
                continue;
            }

            /** @var MigrationInterface $instance */
            $instance = $reflection->newInstance();
            try {
                $instance->update();
                $this->markMigrationAsApplied($baseClassName);
            } catch (Throwable $e) {
                return;
            }
        }

        MO365MCEngine::$pluginSettings->updateSettings(['pluginVersion' => MO365MCEngine::$pluginVersion]);
    }

    /**
     * Check whether a migration has already been applied.
     */
    private function hasMigrationBeenApplied(string $migrationName): bool
    {
        global $wpdb;
        $table = $wpdb->prefix . 'web357_mail365_migrations';

        // $table is built from $wpdb->prefix and a fixed suffix (no user input); values are bound via prepare().
        // Migration bookkeeping runs at install/upgrade time; no read-through cache to maintain.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if (!$this->hasMigrationTableBeenCreated) {
            $this->hasMigrationTableBeenCreated = $wpdb->get_var(
                    $wpdb->prepare('SHOW TABLES LIKE %s', $table)
                ) === $table;
        }

        $applied = $this->hasMigrationTableBeenCreated
            && (bool)$wpdb->get_var(
                $wpdb->prepare("SELECT COUNT(id) FROM {$table} WHERE migration = %s", $migrationName)
            );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $applied;
    }

    /**
     * Record that a migration has been applied.
     */
    private function markMigrationAsApplied(string $migrationName): void
    {
        global $wpdb;
        // Custom plugin table written via $wpdb->insert(), which escapes all values; install-time bookkeeping.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert(
            $wpdb->prefix . 'web357_mail365_migrations',
            [
                'migration' => $migrationName,
                'created_at' => current_time('mysql'),
            ]
        );
    }
}
