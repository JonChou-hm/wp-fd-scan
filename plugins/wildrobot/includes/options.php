<?php

/**
 * Wildrobot Options
 *
 * Simple wrapper functions for WordPress options.
 * All user-configurable settings are stored here.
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

/**
 * Get the default options.
 *
 * @return array Default option values.
 */
function wildrobot_get_defaults(): array
{
    return [
        "api_key" => "",
        "debug" => false,
        "profrakt_api_key" => "",
        "profrakt_env" => "production", // 'production' or 'test'
        "profrakt_managership_id" => "",
        "profrakt_managerships" => [],
        "profrakt_agreements" => [],
        "cost_price_source" => "", // "", "auto", "wc_cog", "alg_wc_cog", "booster", "atum", "wc_core", "custom"
        "cost_price_custom_meta_key" => "",
        "default_package_weight" => "", // kg, empty = require product weights
        "shipping_method_configs" => [], // Profrakt config per shipping method instance_id
        "return_address" => [
            "company" => "",
            "contact" => "",
            "address1" => "",
            "address2" => "",
            "postcode" => "",
            "city" => "",
            "country" => "NO",
            "phone" => "",
            "email" => "",
        ],
        "automation_rules" => [], // Order automation rules
        "consignment_created_status" => "", // Order status to set after a consignment is created (empty = no change)
    ];
}

/**
 * Get all options merged with defaults.
 *
 * @return array All options with defaults applied.
 */
function wildrobot_get_options(): array
{
    $defaults = wildrobot_get_defaults();
    $options = get_option("wildrobot_options", []);

    return array_merge($defaults, $options);
}

/**
 * Get a single option value.
 *
 * @param string $key     Option key.
 * @param mixed  $default Optional. Default value if not set.
 * @return mixed Option value or default.
 */
function wildrobot_get_option(string $key, $default = null)
{
    $options = wildrobot_get_options();

    if (array_key_exists($key, $options)) {
        return $options[$key];
    }

    // Fallback to default from defaults array if $default not provided
    if ($default === null) {
        $defaults = wildrobot_get_defaults();
        return $defaults[$key] ?? null;
    }

    return $default;
}

/**
 * Update a single option value.
 *
 * @param string $key   Option key.
 * @param mixed  $value Option value.
 * @return bool True if updated, false otherwise.
 */
function wildrobot_update_option(string $key, $value): bool
{
    $options = get_option("wildrobot_options", []);
    $options[$key] = $value;

    return update_option("wildrobot_options", $options);
}

/**
 * Update multiple options at once.
 *
 * @param array $new_options Array of key => value pairs to update.
 * @return bool True if updated, false otherwise.
 */
function wildrobot_update_options(array $new_options): bool
{
    $options = get_option("wildrobot_options", []);
    $options = array_merge($options, $new_options);

    return update_option("wildrobot_options", $options);
}

/**
 * Delete a single option.
 *
 * @param string $key Option key to delete.
 * @return bool True if updated, false otherwise.
 */
function wildrobot_delete_option(string $key): bool
{
    $options = get_option("wildrobot_options", []);

    if (array_key_exists($key, $options)) {
        unset($options[$key]);
        return update_option("wildrobot_options", $options);
    }

    return false;
}

/**
 * Check if debug mode is enabled.
 *
 * Checks both the constant (environment-based) and the option (user toggle).
 *
 * @return bool True if debug is enabled.
 */
function wildrobot_is_debug(): bool
{
    // Constant takes precedence for environment-based debugging
    if (defined("WILDROBOT_DEBUG") && WILDROBOT_DEBUG) {
        return true;
    }

    return (bool) wildrobot_get_option("debug", false);
}

/**
 * Check if SSL verification should be enabled for API requests.
 *
 * Only disables SSL in local/development environments (based on constant),
 * never based on the user-configurable debug toggle.
 *
 * @return bool True if SSL should be verified.
 */
function wildrobot_should_verify_ssl(): bool
{
    if (!defined("WILDROBOT_ENV") || !in_array(WILDROBOT_ENV, ["local", "development"], true)) {
        return true;
    }

    // Even in dev environments, never skip verification against the real API.
    $host = wp_parse_url(WILDROBOT_BACKEND_URL, PHP_URL_HOST) ?: "";
    return str_ends_with($host, ".wildrobot.no");
}

/**
 * Get the backend URL.
 *
 * Always returns the constant - backend URL is environment-dependent.
 *
 * @return string Backend API URL.
 */
function wildrobot_get_backend_url(): string
{
    return WILDROBOT_BACKEND_URL;
}

/**
 * Get the API key.
 *
 * @return string API key or empty string if not set.
 */
function wildrobot_get_api_key(): string
{
    return (string) wildrobot_get_option("api_key", "");
}

/**
 * Check if API key is configured.
 *
 * @return bool True if API key is set.
 */
function wildrobot_has_api_key(): bool
{
    return !empty(wildrobot_get_api_key());
}

/**
 * Get the Profrakt API key.
 *
 * @return string Profrakt API key or empty string if not set.
 */
function wildrobot_get_profrakt_api_key(): string
{
    return (string) wildrobot_get_option("profrakt_api_key", "");
}

/**
 * Check if Profrakt API key is configured.
 *
 * @return bool True if Profrakt API key is set.
 */
function wildrobot_has_profrakt_api_key(): bool
{
    return !empty(wildrobot_get_profrakt_api_key());
}

/**
 * Mask a secret for display: only its last four characters remain.
 *
 * @param string $secret The secret (API key, token).
 * @return string Masked hint, or an empty string when there is no secret.
 */
function wildrobot_mask_secret(string $secret): string
{
    if ($secret === "") {
        return "";
    }

    return "••••" . substr($secret, -4);
}

/**
 * Get settings values for frontend/API responses.
 *
 * Never contains a secret: credentials are reported as `hasApiKey` plus a
 * masked hint, and the Profrakt sender list is reduced to display fields.
 *
 * @return array Settings formatted for frontend consumption.
 */
function wildrobot_get_settings_for_frontend(): array
{
    return [
        "debug" => wildrobot_is_debug(),
        "backendUrl" => wildrobot_get_backend_url(),
        "hasApiKey" => wildrobot_has_api_key(),
        "env" => WILDROBOT_ENV,
        "costPriceSource" => wildrobot_get_option("cost_price_source", ""),
        "defaultPackageWeight" => wildrobot_get_option("default_package_weight", ""),
        "profrakt" => [
            "hasApiKey" => wildrobot_has_profrakt_api_key(),
            "apiKeyHint" => wildrobot_mask_secret(wildrobot_get_profrakt_api_key()),
            "env" => wildrobot_get_option("profrakt_env", "production"),
            "managerships" => Wildrobot_Profrakt_Senders::sanitize(
                wildrobot_get_option("profrakt_managerships", []),
            ),
            "selectedManagership" => wildrobot_get_option(
                "profrakt_managership_id",
                "",
            ),
            "agreements" => wildrobot_get_option("profrakt_agreements", []),
        ],
    ];
}
