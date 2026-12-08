<?php
/**
 * Template widget (T192): the elements of a saved library template or a theme template (Zadex\ProContent\TemplateEmbed:
 * published only, recursion guard, template CSS once per request).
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

use Zadex\ProContent\TemplateEmbed;
use Zadex\Theme\Widgets\ThemeData;

$template_id = (int) ($settings['template_id'] ?? 0);
$zx_preview = ThemeData::is_preview();
$inner = $template_id > 0 ? TemplateEmbed::render($template_id, $renderer, $zx_preview) : '';
if ($inner === '') {
    if (!$zx_preview) {
        return; // nothing on the live site
    }
    $inner = '<span class="zx-theme-empty">' . esc_html($template_id > 0 ? __('This template is not available (deleted, not published or it contains this page).', 'zadex') : __('Choose a template.', 'zadex')) . '</span>';
}
echo wp_kses('<div ' . $attrs . ' data-zx-template="' . esc_attr((string) $template_id) . '">' . $inner . '</div>', \Zadex\Frontend\Kses::allowed_html());
