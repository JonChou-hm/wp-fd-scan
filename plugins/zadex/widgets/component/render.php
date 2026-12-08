<?php
/**
 * Component instance (T168 / T210): renders the saved component tree (post type `zadex_component`) with this
 * instance's overrides; the instance attributes go on the component's root element (no wrapper). A missing or
 * recursive component renders nothing on the live site (a placeholder in editor previews).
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

echo wp_kses(\Zadex\Components\InstanceRenderer::render($renderer, $element, $settings, $attrs), \Zadex\Frontend\Kses::allowed_html());
