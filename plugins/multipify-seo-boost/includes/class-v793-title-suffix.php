<?php
if (!defined('ABSPATH')) exit;
/** Suffixe virtuel : ne modifie jamais les méta-titres enregistrés. */
final class MPSEO_V793_Title_Suffix {
 const MAX=70;
 static function init(){add_filter('document_title_parts',[__CLASS__,'title_parts'],999);add_action('admin_enqueue_scripts',[__CLASS__,'assets']);}
 static function active($type){return MPSEO_Core::setting('title_suffix_enabled','0')==='1' && MPSEO_Core::setting('title_suffix_'.$type,'0')==='1' && trim(MPSEO_Core::setting('title_suffix_text',''))!=='';}
 static function apply($title,$type){
  $title=trim((string)$title);if(!self::active($type))return $title;
  $suffix=trim(MPSEO_Core::setting('title_suffix_text',''));
  if(!$suffix)return $title;
  // Idempotent: avoid duplicate suffixes if a template already includes it.
  if(mb_substr($title,-mb_strlen($suffix))===$suffix)return mb_substr($title,0,self::MAX);
  $space=' ';$available=self::MAX-mb_strlen($suffix)-mb_strlen($space);
  if($available<1)return mb_substr($title,0,self::MAX);
  return rtrim(mb_substr($title,0,$available)).$space.$suffix;
 }
 static function title_parts($parts){
  $type='';$base='';
  if(is_singular()){$post=get_queried_object();if($post instanceof WP_Post){$type=in_array($post->post_type,['product','page','post'],true)?$post->post_type:'';if($type)$base=get_post_meta($post->ID,MPSEO_Meta::T,true)?:$post->post_title;}}
  elseif(is_category()||is_tag()||is_tax()){$term=get_queried_object();if($term instanceof WP_Term){$type='term';$base=get_term_meta($term->term_id,MPSEO_Taxonomy_SEO::TITLE,true);if(!$base && class_exists('MPSEO_Templates'))$base=MPSEO_Templates::term_value($term,'title');if(!$base)$base=$term->name;}}
  if($type && self::active($type)){
   $parts['title']=self::apply($base,$type);
   // WordPress appends site name/tagline from other title parts: avoid double suffix and exceeding 70 chars.
   unset($parts['site'],$parts['tagline']);
  }
  return $parts;
 }
 static function assets($hook){
  if(!in_array($hook,['post.php','post-new.php','term.php','edit-tags.php'],true))return;
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $type='';if(in_array($hook,['post.php','post-new.php'],true)){$p=isset($_GET['post'])?get_post(absint($_GET['post'])):null;$type=$p?$p->post_type:(isset($_GET['post_type'])?sanitize_key($_GET['post_type']):'post');}
  else $type='term';
  if(!self::active($type))return;
  wp_register_style('mpseo-title-suffix-style',false,[],MPSEO_VERSION);wp_enqueue_style('mpseo-title-suffix-style');wp_add_inline_style('mpseo-title-suffix-style','.mpseo-suffix-preview{margin:8px 0 12px;padding:10px 13px;background:#effaf4;border:1px solid #bbebd1;border-radius:9px;font-size:13px;line-height:1.55;overflow-wrap:anywhere}');
  wp_enqueue_script('mpseo-title-suffix',plugins_url('assets/title-suffix.js',MPSEO_FILE),[],MPSEO_VERSION,true);
  wp_add_inline_script('mpseo-title-suffix','window.mpseoTitleSuffix='.wp_json_encode(['suffix'=>trim(MPSEO_Core::setting('title_suffix_text','')),'max'=>self::MAX,'type'=>$type]).';','before');
 }
}
