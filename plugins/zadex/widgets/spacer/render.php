<?php
/**
 * Spacer widget: an empty block whose height comes from the generated CSS.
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

echo wp_kses('<div ' . $attrs . ' aria-hidden="true"></div>', \Zadex\Frontend\Kses::allowed_html());
