<?php

/**
 * Multilingual core and routing helpers.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

define('FLUENTOR_MULTILINGUAL_OPTION', 'fluentor_multilingual_settings');
define('FLUENTOR_POST_LANGUAGE_META', '_fluentor_language');
define('FLUENTOR_POST_TRANSLATION_GROUP_META', '_fluentor_translation_group');
define('FLUENTOR_TERM_LANGUAGE_META', '_fluentor_language');
define('FLUENTOR_TERM_TRANSLATION_GROUP_META', '_fluentor_translation_group');
define('FLUENTOR_SOURCE_SIGNATURE_META', '_fluentor_source_signature');
define('FLUENTOR_TRANSLATION_SOURCE_POST_META', '_fluentor_translation_source_post');
define('FLUENTOR_TRANSLATION_SOURCE_LANG_META', '_fluentor_translation_source_language');
define('FLUENTOR_TRANSLATION_OUTDATED_META', '_fluentor_translation_outdated');
define('FLUENTOR_HIDE_DEFAULT_LANGUAGE_MIGRATION_OPTION', 'fluentor_hide_default_language_migrated');
$GLOBALS['fluentor_theme_builder_resolution_state'] = [
    'template_swap_hook_fired' => false,
    'template_resolution_summary' => [],
    'selected_template_id' => 0,
];
$GLOBALS['fluentor_linking_post_translations'] = false;

// Sub-modules loaded in dependency order:
require_once __DIR__ . '/multilingual/resolution.php';
require_once __DIR__ . '/multilingual/runtime.php';
require_once __DIR__ . '/multilingual/languages.php';
require_once __DIR__ . '/multilingual/posts.php';
require_once __DIR__ . '/multilingual/translate.php';
require_once __DIR__ . '/multilingual/swap.php';
require_once __DIR__ . '/multilingual/terms.php';
require_once __DIR__ . '/multilingual/url-helpers.php';
require_once __DIR__ . '/multilingual/rewrite.php';
require_once __DIR__ . '/multilingual/request.php';
require_once __DIR__ . '/multilingual/locale.php';
require_once __DIR__ . '/multilingual/query-scope.php';
require_once __DIR__ . '/multilingual/urls.php';
require_once __DIR__ . '/multilingual/slugs.php';
require_once __DIR__ . '/multilingual/seo.php';
require_once __DIR__ . '/multilingual/seo-bridge.php';
require_once __DIR__ . '/multilingual/nav-menu.php';
require_once __DIR__ . '/multilingual/blocks.php';
// Per-language template parts, templates, navigation menus and synced
// patterns for block themes.
require_once __DIR__ . '/multilingual/block-variants.php';
require_once __DIR__ . '/multilingual/woocommerce.php';
require_once __DIR__ . '/multilingual/forms.php';
require_once __DIR__ . '/multilingual/jobs.php';
