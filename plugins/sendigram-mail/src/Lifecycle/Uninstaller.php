<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Lifecycle;

/**
 * Full removal of the plugin data.
 */
class Uninstaller
{
    public static function uninstall(): void
    {
        self::deleteOptions();
        self::clearTransients();
        self::dropTables();

        // Multisite: per-site handling is a future extension.
    }

    private static function deleteOptions(): void
    {
        $options = [
            'sendigram_mail_settings',
            'sendigram_mail_version',
            'sendigram_mail_db_version',
            'sendigram_mail_sync_state',
        ];
        foreach ($options as $option) {
            delete_option($option);
        }
    }

    private static function clearTransients(): void
    {
        delete_transient('sendigram_mail_account');
        delete_transient('sendigram_mail_sync_options');
    }

    /**
     * Drops custom tables. No tables yet — a placeholder for future migrations.
     */
    private static function dropTables(): void
    {
        \SendigramMail\Sync\ImportLog::dropTable();
    }
}
