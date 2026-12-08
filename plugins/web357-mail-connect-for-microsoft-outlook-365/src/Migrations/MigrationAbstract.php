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

abstract class MigrationAbstract implements MigrationInterface
{
    protected function createOrUpdateTable(string $sql): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        // dbDelta() returns an array of queries applied; an empty array means the table
        // already matches the schema (no changes needed) — that is a valid success state.
        dbDelta($sql);
    }
}
