<?php

/**
 * Translation provider adapters and safe Elementor translation helpers.
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
define( 'FLUENTOR_LAST_PROVIDER_ERROR_OPTION', 'fluentor_last_translation_provider_error' );
/**
 * Active translated-post insert context.
 *
 * @var array
 */
$GLOBALS['fluentor_translation_insert_context'] = [];
// Sub-modules loaded in dependency order:
require_once __DIR__ . '/translation-providers/context.php';
require_once __DIR__ . '/translation-providers/providers.php';
require_once __DIR__ . '/translation-providers/text.php';
require_once __DIR__ . '/translation-providers/cache.php';
require_once __DIR__ . '/translation-providers/dispatch.php';
require_once __DIR__ . '/translation-providers/metrics.php';
require_once __DIR__ . '/translation-providers/endpoints.php';
require_once __DIR__ . '/translation-providers/usage.php';
require_once __DIR__ . '/translation-providers/blocks.php';
require_once __DIR__ . '/translation-providers/translate.php';
require_once __DIR__ . '/translation-providers/meta.php';
require_once __DIR__ . '/translation-providers/acf-bridge.php';
require_once __DIR__ . '/translation-providers/acf-labels.php';
require_once __DIR__ . '/translation-providers/pods.php';
require_once __DIR__ . '/translation-providers/preview.php';