<?php

/**
 * Wildrobot Constants
 *
 * Environment-aware constants and static configuration values.
 * These values are determined at runtime based on environment.
 *
 * @link       https://wildrobot.no
 * @since      1.1.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

// Plugin version
if (!defined("WILDROBOT_VERSION")) {
    define("WILDROBOT_VERSION", "1.4.11");
}

// Environment detection (WordPress 5.5+)
// Set WP_ENVIRONMENT_TYPE in wp-config.php: define('WP_ENVIRONMENT_TYPE', 'local');
if (!defined("WILDROBOT_ENV")) {
    define("WILDROBOT_ENV", wp_get_environment_type());
}

// Backend URL based on environment.
// Defaults to production unless explicitly overridden. Dev setups (Docker,
// tunnels) must define WILDROBOT_BACKEND_URL in wp-config.php —
// WP_ENVIRONMENT_TYPE alone never reroutes API traffic, because hosts like
// LocalWP set 'local' on real merchant sites.
if (!defined("WILDROBOT_BACKEND_URL")) {
    $backend_url =
        WILDROBOT_ENV === "staging"
            ? "https://staging-api.wildrobot.no"
            : "https://api.wildrobot.no"; // production
    define("WILDROBOT_BACKEND_URL", $backend_url);
}

// Debug mode constant (can also check via options for runtime toggle)
if (!defined("WILDROBOT_DEBUG")) {
    define(
        "WILDROBOT_DEBUG",
        WILDROBOT_ENV === "local" || WILDROBOT_ENV === "development",
    );
}
