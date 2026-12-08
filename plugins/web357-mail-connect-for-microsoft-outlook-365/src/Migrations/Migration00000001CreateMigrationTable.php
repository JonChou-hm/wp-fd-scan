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

namespace Web357\WP\MicrosoftOutlook365MailConnect\Migrations;

defined('ABSPATH') || exit;

class Migration00000001CreateMigrationTable extends MigrationAbstract
{
    public function update(): void
    {
        global $wpdb;
        $tableName = $wpdb->prefix . 'web357_mail365_migrations';
        $charsetCollate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$tableName} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                migration varchar(255) NOT NULL,
                created_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY migration (migration(191))
            ) {$charsetCollate};";

        $this->createOrUpdateTable($sql);
    }
}
