<?php
/**
 * Global template tags.
 *
 * Deliberately has no `namespace` declaration. A function declared inside
 * `namespace DaftPlug\Rankify\Features;` becomes
 * `DaftPlug\Rankify\Features\rankify_breadcrumbs()`, which is useless as a
 * template tag — a theme calling `rankify_breadcrumbs()` would fatal. PHP
 * cannot switch namespace mid-file without wrapping everything in braces, so
 * the global functions live in their own file instead.
 */

if (!defined('ABSPATH')) {
  exit();
}

if (!function_exists('rankify_breadcrumbs')) {
  /**
   * Print or return the breadcrumb trail.
   *
   * @param bool $echo Print when true, return the markup when false.
   * @return string|null
   */
  function rankify_breadcrumbs($echo = true)
  {
    if (!class_exists('\DaftPlug\Rankify\Features\Breadcrumbs')) {
      return $echo ? null : '';
    }

    $markup = \DaftPlug\Rankify\Features\Breadcrumbs::render();

    if (!$echo) {
      return $markup;
    }

    echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render().
    return null;
  }
}

if (!function_exists('crownify_breadcrumbs')) {
  /**
   * Print or return the breadcrumb trail.
   *
   * Alias of rankify_breadcrumbs(). Themes that already call the old name
   * keep working; new themes can call this one.
   *
   * @param bool $echo Print when true, return the markup when false.
   * @return string|null
   */
  function crownify_breadcrumbs($echo = true)
  {
    return rankify_breadcrumbs($echo);
  }
}
