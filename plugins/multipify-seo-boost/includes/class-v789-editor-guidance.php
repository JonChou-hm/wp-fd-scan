<?php
if (!defined('ABSPATH')) exit;
/** Lightweight, editor-only guidance. Does not alter saved SEO metadata or scores. */
class MPSEO_V789_Editor_Guidance {
 static function init(){add_action('admin_enqueue_scripts',[__CLASS__,'assets']);}
 static function assets($hook){
  if(!in_array($hook,['post.php','post-new.php'],true))return;
  $screen=function_exists('get_current_screen')?get_current_screen():null;
  if(!$screen||$screen->base!=='post'||!post_type_exists($screen->post_type))return;
  if(!current_user_can('edit_posts')&&!current_user_can('edit_products'))return;
  wp_enqueue_style('mpseo-v789-editor',plugins_url('assets/editor-guidance.css',MPSEO_FILE),[],MPSEO_VERSION);
  wp_enqueue_script('mpseo-v789-editor',plugins_url('assets/editor-guidance.js',MPSEO_FILE),['jquery'],MPSEO_VERSION,true);
 }
}
