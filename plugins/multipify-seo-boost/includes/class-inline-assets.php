<?php
if (!defined('ABSPATH')) exit;
/**
 * Small page-specific scripts and styles, added through the WordPress script and style queues
 * (wp_add_inline_script / wp_add_inline_style) instead of being printed directly in the page.
 */
final class MPSEO_Inline_Assets {
 private static $n = 0;
 /** Adds a script printed in the footer, after its dependencies. */
 static function script($code, $deps = ['jquery']) {
  $handle = 'mpseo-inline-' . (++self::$n);
  wp_register_script($handle, false, (array) $deps, MPSEO_VERSION, true);
  wp_enqueue_script($handle);
  wp_add_inline_script($handle, (string) $code);
 }
 /** Adds a stylesheet (printed in the head, or in the footer when the page has already started). */
 static function style($css) {
  $handle = 'mpseo-inline-css-' . (++self::$n);
  wp_register_style($handle, false, [], MPSEO_VERSION);
  wp_enqueue_style($handle);
  wp_add_inline_style($handle, (string) $css);
 }
 /** JSON-LD structured data: printed by WordPress, with "<" and ">" escaped so the data cannot close the script element. */
 static function json_ld($data) {
  $json = wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
  if (!is_string($json) || $json === '') return;
  wp_print_inline_script_tag($json, ['type' => 'application/ld+json']);
 }
}
