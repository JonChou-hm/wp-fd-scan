<?php
/**
 * Text widget (rich text).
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

$content = wp_kses_post((string) ($settings['content'] ?? ''));
if (!empty($settings['drop_cap'])) {
    $attrs = preg_replace('/class="/', 'class="zx-text--drop-cap ', $attrs, 1);
}
echo wp_kses('<div ' . $attrs . '>' . $content . '</div>', \Zadex\Frontend\Kses::allowed_html());
