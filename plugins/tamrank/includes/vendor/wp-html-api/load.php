<?php
/**
 * Load the isolated, version-pinned WordPress HTML processor.
 *
 * WordPress 6.0 has no HTML API. Reusing one prefixed copy on every supported
 * version avoids changing source-proof behavior with the host WordPress.
 * WordPress core's compat.php supplies the PHP 8 string polyfills on PHP 7.4.
 * No parser instances, hooks, filters or network requests are created here.
 *
 * @package TamRank
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-wp-token-map.php';
require_once __DIR__ . '/html5-named-character-references.php';
require_once __DIR__ . '/class-wp-html-attribute-token.php';
require_once __DIR__ . '/class-wp-html-span.php';
require_once __DIR__ . '/class-wp-html-doctype-info.php';
require_once __DIR__ . '/class-wp-html-text-replacement.php';
require_once __DIR__ . '/class-wp-html-decoder.php';
require_once __DIR__ . '/class-wp-html-tag-processor.php';
require_once __DIR__ . '/class-wp-html-unsupported-exception.php';
require_once __DIR__ . '/class-wp-html-active-formatting-elements.php';
require_once __DIR__ . '/class-wp-html-open-elements.php';
require_once __DIR__ . '/class-wp-html-token.php';
require_once __DIR__ . '/class-wp-html-stack-event.php';
require_once __DIR__ . '/class-wp-html-processor-state.php';
require_once __DIR__ . '/class-wp-html-processor.php';
