<?php
/** Widget runtime registry and conditional frontend asset loader. */
if(!defined('ABSPATH')) exit;

/**
 * Widget scripts that are safe to omit when their saved markup is absent.
 *
 * New standalone widget assets should be registered here instead of being
 * enqueued globally. Markers are searched across the current layout and every
 * active HiBuilder layout that can render with it.
 */
function hibuilder_widget_asset_registry(){
 $registry = [
  'carousel' => [
   'handle' => 'hibuilder-carousel-layout',
   'file' => 'assets/js/carousel-layout.js',
   'markers' => ['hb-carousel'],
  ],
  'countdown' => [
   'handle' => 'hibuilder-countdown',
   'file' => 'assets/js/countdown.js',
   'markers' => ['hb-countdown'],
  ],
  'text-ticker' => [
   'handle' => 'hibuilder-text-ticker',
   'file' => 'assets/js/text-ticker.js',
   'markers' => ['hb-marquee-text'],
  ],
  'before-after' => [
   'handle' => 'hibuilder-before-after',
   'file' => 'assets/js/before-after.js',
   'markers' => ['hb-before-after'],
  ],
 ];
 return apply_filters('hibuilder_widget_asset_registry', $registry);
}

/** Include reusable templates embedded by shortcode in any active layout. */
function hibuilder_widget_frontend_layout_ids(){
 $ids = function_exists('hibuilder_frontend_layout_ids') ? hibuilder_frontend_layout_ids() : [];
 $post = get_post(get_queried_object_id());
 $sources = $post instanceof WP_Post ? [(string) $post->post_content] : [];
 foreach($ids as $post_id) $sources[] = (string) get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true);
 while($sources){
  $source = array_shift($sources);
  if(!preg_match_all('/\[hibuilder_template\s+[^\]]*\bid\s*=\s*["\']?(\d+)/i', $source, $matches)) continue;
  foreach(array_map('absint', $matches[1]) as $template_id){
   if(!$template_id || get_post_type($template_id) !== 'hibuilder_global' || in_array($template_id, $ids, true)) continue;
   $ids[] = $template_id;
   $sources[] = (string) get_post_meta($template_id, HIBUILDER_LAYOUT_META_KEY, true);
  }
 }
 return array_values(array_unique(array_filter(array_map('absint', $ids))));
}

function hibuilder_frontend_layout_markup(){
 $layouts = [];
 foreach(hibuilder_widget_frontend_layout_ids() as $post_id){
  $layout = get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true);
  if(is_string($layout) && $layout !== '') $layouts[] = $layout;
 }
 return implode("\n", $layouts);
}

function hibuilder_widget_asset_is_used($asset, $layout){
 foreach((array) ($asset['markers'] ?? []) as $marker){
  if($marker !== '' && strpos($layout, $marker) !== false) return true;
 }
 return false;
}

/** Enqueue all widget scripts in the editor and only used scripts publicly. */
function hibuilder_enqueue_widget_frontend_assets($load_all = false){
 $base_path = plugin_dir_path(__DIR__);
 $base_url = plugin_dir_url(__DIR__);
 $layout = $load_all ? '' : hibuilder_frontend_layout_markup();
 $handles = [];
 foreach(hibuilder_widget_asset_registry() as $asset){
  if(empty($asset['handle']) || empty($asset['file'])) continue;
  if(!$load_all && !hibuilder_widget_asset_is_used($asset, $layout)) continue;
  $relative_file = ltrim((string) $asset['file'], '/\\');
  $file = $base_path.$relative_file;
  if(!is_readable($file)) continue;
  $dependencies = isset($asset['dependencies']) ? (array) $asset['dependencies'] : [];
  wp_enqueue_script($asset['handle'], $base_url.$relative_file, $dependencies, (string) filemtime($file), true);
  $handles[] = $asset['handle'];
 }
 return $handles;
}
