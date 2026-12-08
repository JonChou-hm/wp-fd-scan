<?php
if (!defined('ABSPATH')) exit;
/**
 * Block editor sidebar: live SEO score in the toolbar, Google preview and the three key fields.
 * It mirrors the classic meta box fields (#mpseo_kw, #mpseo_title, #mpseo_desc), so saving logic is unchanged.
 */
class MPSEO_V803_Editor_Sidebar {
 static function init(){add_action('enqueue_block_editor_assets',[__CLASS__,'assets']);}
 static function assets(){
  $screen=function_exists('get_current_screen')?get_current_screen():null;
  if(!$screen||empty($screen->post_type)||$screen->post_type==='attachment'||!is_post_type_viewable($screen->post_type))return;
  if(!current_user_can(MPSEO_Access::CAP_MANAGE)&&!current_user_can('edit_posts'))return;
  $deps=['wp-plugins','wp-element','wp-data','wp-components','wp-dom-ready'];
  $deps[]=wp_script_is('wp-editor','registered')?'wp-editor':'wp-edit-post';
  if(wp_script_is('wp-edit-post','registered'))$deps[]='wp-edit-post';
  wp_enqueue_script('mpseo-editor-sidebar',plugins_url('assets/editor-sidebar.js',MPSEO_FILE),array_values(array_unique($deps)),MPSEO_VERSION,true);
  wp_enqueue_style('mpseo-editor-sidebar',plugins_url('assets/editor-sidebar.css',MPSEO_FILE),[],MPSEO_VERSION);
  wp_localize_script('mpseo-editor-sidebar','MPSEOSidebar',['site'=>get_bloginfo('name'),'home'=>home_url('/')]);
 }
}
