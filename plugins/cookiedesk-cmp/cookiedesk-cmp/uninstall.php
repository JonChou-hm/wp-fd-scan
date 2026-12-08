<?php

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/** Public per-site settings are intentionally retained for reinstall; no account secrets or consent records are owned here. */

// The domain is confirmed in CookieDesk once; the code is not needed after removal.
delete_option('cookiedesk_cmp_site_verification');
