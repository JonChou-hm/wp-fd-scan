<?php

namespace PopupControl\REST;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * @todo Expose GET /wp-json/popup-control/v1/site returning
 * { site_id, domain, plugin_version, connected } so an external system
 * can verify the plugin is installed and check connection status.
 */
class SiteController
{
}
