<?php

/**
 * Translation admin pages and settings.
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Sub-modules loaded in dependency order:
require_once __DIR__ . '/translation-admin/pages.php';
require_once __DIR__ . '/translation-admin/bridge.php';
require_once __DIR__ . '/translation-admin/handlers.php';
// Site Templates screen: per-language block templates, menus and patterns.
require_once __DIR__ . '/translation-admin/site-templates.php';
require_once __DIR__ . '/translation-admin/post-types.php';
require_once __DIR__ . '/translation-admin/assets.php';
require_once __DIR__ . '/translation-admin/translations.php';
require_once __DIR__ . '/translation-admin/settings.php';
require_once __DIR__ . '/translation-admin/wizard-logic.php';
require_once __DIR__ . '/translation-admin/wizard-render.php';
require_once __DIR__ . '/translation-admin/settings-page.php';
require_once __DIR__ . '/translation-admin/render.php';
require_once __DIR__ . '/translation-admin/row-actions.php';
require_once __DIR__ . '/translation-admin/list-table.php';
require_once __DIR__ . '/translation-admin/media-translate.php';
require_once __DIR__ . '/translation-admin/term-form.php';
require_once __DIR__ . '/translation-admin/dashboard.php';