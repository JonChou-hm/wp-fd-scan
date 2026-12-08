<?php
if (!defined('ABSPATH')) exit;
class MPSEO_Author_SEO {
 static function init(){add_action('show_user_profile',[__CLASS__,'fields']);add_action('edit_user_profile',[__CLASS__,'fields']);add_action('personal_options_update',[__CLASS__,'save']);add_action('edit_user_profile_update',[__CLASS__,'save']);/* Author JSON-LD is emitted by the unified schema graph. */}
 static function fields($u){if(!current_user_can('edit_user',$u->ID))return;wp_nonce_field('mpseo_author_profile_save','mpseo_author_profile_nonce');echo ('<h2>' . esc_html__('Multipify SEO Boost — E-E-A-T', 'multipify-seo-boost') . '</h2><table class="form-table"><tr><th>' . esc_html__('Job title / expertise', 'multipify-seo-boost') . '</th><td><input class="regular-text" name="mpseo_author_role" value="').esc_attr(get_user_meta($u->ID,'mpseo_author_role',true)).'"></td></tr><tr><th>' . esc_html__('Professional profile URL', 'multipify-seo-boost') . '</th><td><input class="regular-text" type="url" name="mpseo_author_url" value="'.esc_attr(get_user_meta($u->ID,'mpseo_author_url',true)).'"></td></tr><tr><th>' . esc_html__('Expertise / topics', 'multipify-seo-boost') . '</th><td><input class="regular-text" name="mpseo_author_knows" value="'.esc_attr(get_user_meta($u->ID,'mpseo_author_knows',true)).'"><p class="description">' . esc_html__('Separate topics with commas.', 'multipify-seo-boost') . '</p></td></tr></table>';}
 static function save($id){
  if(!current_user_can('edit_user',$id))return;
  if(!isset($_POST['mpseo_author_profile_nonce']) || !is_string($_POST['mpseo_author_profile_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mpseo_author_profile_nonce'])),'mpseo_author_profile_save'))return;
  $fields=['mpseo_author_role','mpseo_author_url','mpseo_author_knows'];
  foreach($fields as $field){
   if(!isset($_POST[$field]) || !is_string($_POST[$field]))continue;
   $raw=sanitize_text_field(wp_unslash($_POST[$field]));
   $clean=$field==='mpseo_author_url'?esc_url_raw($raw,['http','https']):sanitize_text_field($raw);
   update_user_meta($id,$field,$clean);
  }
 }
 static function schema(){if(!is_author())return;$u=get_queried_object();$j=['@context'=>'https://schema.org','@type'=>'Person','name'=>$u->display_name,'url'=>get_author_posts_url($u->ID)];$role=get_user_meta($u->ID,'mpseo_author_role',true);$url=get_user_meta($u->ID,'mpseo_author_url',true);$knows=get_user_meta($u->ID,'mpseo_author_knows',true);if($role)$j['jobTitle']=$role;if($url)$j['sameAs']=[$url];if($knows)$j['knowsAbout']=array_map('trim',explode(',',$knows));MPSEO_Inline_Assets::json_ld($j);}
}
