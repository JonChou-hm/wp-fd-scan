<?php

if (!defined('ABSPATH')) {
    exit;
}

function neuroon_load_bundled_translations() {
    $locale     = determine_locale();
    $bundled    = NEUROON_PLUGIN_DIR . 'languages/neuroon-search-' . $locale . '.mo';
    $downloaded = WP_LANG_DIR . '/plugins/neuroon-search-' . $locale . '.mo';

    unload_textdomain('neuroon-search');

    if (is_readable($bundled)) {
        load_textdomain('neuroon-search', $bundled, $locale);
    }

    if (is_readable($downloaded)) {
        load_textdomain('neuroon-search', $downloaded, $locale);
    }
}

function neuroon_catalogue_decode($path) {
    $decoded = json_decode(file_get_contents($path), true);

    return is_array($decoded) && isset($decoded['locale_data']) && is_array($decoded['locale_data']) ? $decoded : null;
}

function neuroon_catalogue_messages($catalogue) {
    $messages = $catalogue['locale_data']['messages'] ?? array();

    return is_array($messages) ? $messages : array();
}

function neuroon_script_package_path($file) {
    $packageDirectory = WP_LANG_DIR . '/plugins';
    $package          = $packageDirectory . '/' . basename($file);
    $isBundled        = dirname($file) !== $packageDirectory;

    return $isBundled && is_readable($file) && is_readable($package) ? $package : null;
}

function neuroon_merged_script_catalogue($file, $package) {
    $bundled    = neuroon_catalogue_decode($file);
    $downloaded = neuroon_catalogue_decode($package);

    if (null === $bundled || null === $downloaded) {
        return null;
    }

    $bundled['locale_data']['messages'] = neuroon_catalogue_messages($bundled) + neuroon_catalogue_messages($downloaded);

    return wp_json_encode($bundled);
}

function neuroon_merge_bundled_script_translations($translations, $file, ...$arguments) {
    $domain  = $arguments[1] ?? null;
    $package = null === $translations && 'neuroon-search' === $domain && is_string($file)
        ? neuroon_script_package_path($file)
        : null;
    $merged  = null === $package ? null : neuroon_merged_script_catalogue($file, $package);

    return $merged ?? $translations;
}

function neuroon_register_bundled_translations() {
    add_action('init', 'neuroon_load_bundled_translations', 2);
    add_action('change_locale', 'neuroon_load_bundled_translations', 2);
    add_filter('pre_load_script_translations', 'neuroon_merge_bundled_script_translations', 10, 4);
}
