<?php
/**
 * Toggle widget: same markup as the accordion (multiple open, all closed by default).
 * The accordion template reads `$element['type'] === 'toggle'` to pick those options.
 *
 * @var array  $settings
 * @var string $attrs
 * @var array  $element
 * @var \Zadex\Frontend\Renderer $renderer
 */
if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables are local to Zadex\Frontend\Renderer::include_template().

include __DIR__ . '/../accordion/render.php';
