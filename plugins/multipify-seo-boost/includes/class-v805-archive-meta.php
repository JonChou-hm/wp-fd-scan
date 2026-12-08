<?php
if (!defined('ABSPATH')) exit;
/**
 * Fills the gaps of the per-content modules:
 * - Blog home page: SEO title, meta description, canonical, Open Graph and X cards.
 * - Archives (terms without a custom canonical, authors, post type archives, posts page): paginated canonical.
 * - og:locale everywhere, article:published_time / modified_time on posts.
 */
class MPSEO_V805_Archive_Meta {
 static function init(){
  add_action('wp_head',[__CLASS__,'head'],3);
  add_filter('document_title_parts',[__CLASS__,'home_title'],60);
 }
 static function og(){return MPSEO_Core::setting('social_enabled','1')==='1'&&MPSEO_Core::setting('social_open_graph','1')==='1';}
 static function tw(){return MPSEO_Core::setting('social_enabled','1')==='1'&&MPSEO_Core::setting('social_twitter','1')==='1';}
 static function is_blog_home(){return is_front_page()&&is_home();}
 static function home_title_text(){$t=trim((string)MPSEO_Core::setting('home_title',''));if($t==='')return '';return MPSEO_Templates_Vars::apply($t);}
 static function home_desc_text(){$d=trim((string)MPSEO_Core::setting('home_description',''));return $d!==''?MPSEO_Templates_Vars::apply($d):wp_strip_all_tags(get_bloginfo('description'));}
 static function home_title($parts){
  if(!self::is_blog_home())return $parts;
  $t=self::home_title_text();
  if($t!==''){$out=['title'=>$t];if(isset($parts['page']))$out['page']=$parts['page'];return $out;}
  return $parts;
 }
 /** Current page URL for an archive base, without query strings (tracking parameters never leak in). */
 static function paged($base){
  global $wp_rewrite;
  $n=max((int)get_query_var('paged'),(int)get_query_var('page'));
  if($n<2)return $base;
  return $wp_rewrite->using_permalinks()?trailingslashit($base).user_trailingslashit($wp_rewrite->pagination_base.'/'.$n,'paged'):add_query_arg('paged',$n,$base);
 }
 static function line($html){echo $html."\n";} // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every caller passes markup built with esc_attr()/esc_url().
 static function head(){
  if(is_feed()||is_404()||is_search())return;
  if(self::og())self::line('<meta property="og:locale" content="'.esc_attr(get_locale()).'">');
  if(is_singular('post')&&self::og()){
   $p=get_queried_object();
   if($p instanceof WP_Post){
    self::line('<meta property="article:published_time" content="'.esc_attr(get_post_time('c',true,$p)).'">');
    self::line('<meta property="article:modified_time" content="'.esc_attr(get_post_modified_time('c',true,$p)).'">');
   }
  }
  if(self::is_blog_home()){self::home();return;}
  $canonical='';
  if(is_home()&&!is_front_page()){$id=(int)get_option('page_for_posts');if($id)$canonical=self::paged(get_permalink($id));}
  elseif(is_category()||is_tag()||is_tax()){
   $term=get_queried_object();
   if($term instanceof WP_Term&&!get_term_meta($term->term_id,MPSEO_Taxonomy_SEO::CANON,true)){$l=get_term_link($term);if(!is_wp_error($l))$canonical=self::paged($l);}
  }
  elseif(is_author()){
   $u=get_queried_object();
   if($u instanceof WP_User){
    $canonical=self::paged(get_author_posts_url($u->ID));
    $bio=wp_strip_all_tags((string)get_the_author_meta('description',$u->ID));
    if($bio!=='')self::line('<meta name="description" content="'.esc_attr(wp_html_excerpt($bio,160,'…')).'">');
    if(self::og()){
     self::line('<meta property="og:type" content="profile">');
     self::line('<meta property="og:title" content="'.esc_attr($u->display_name).'">');
     self::line('<meta property="og:url" content="'.esc_url($canonical).'">');
     self::line('<meta property="og:site_name" content="'.esc_attr(get_bloginfo('name')).'">');
    }
   }
  }
  elseif(is_post_type_archive()){$l=get_post_type_archive_link((string)get_query_var('post_type')?:get_post_type());if($l)$canonical=self::paged($l);}
  if($canonical)self::line('<link rel="canonical" href="'.esc_url($canonical).'">');
 }
 static function home(){
  $url=self::paged(home_url('/'));
  $title=self::home_title_text();if($title==='')$title=trim(get_bloginfo('name').' – '.get_bloginfo('description'),' –');
  $desc=self::home_desc_text();
  $image=esc_url_raw((string)MPSEO_Core::setting('social_default_image',''),['https']);
  if($desc!=='')self::line('<meta name="description" content="'.esc_attr($desc).'">');
  self::line('<link rel="canonical" href="'.esc_url($url).'">');
  if(self::og()){
   self::line('<meta property="og:type" content="website">');
   self::line('<meta property="og:site_name" content="'.esc_attr(get_bloginfo('name')).'">');
   self::line('<meta property="og:title" content="'.esc_attr($title).'">');
   if($desc!=='')self::line('<meta property="og:description" content="'.esc_attr($desc).'">');
   self::line('<meta property="og:url" content="'.esc_url($url).'">');
   if($image)self::line('<meta property="og:image" content="'.esc_url($image).'">');
  }
  if(self::tw()){
   $card=MPSEO_Core::setting('social_twitter_card','summary_large_image');
   self::line('<meta name="twitter:card" content="'.esc_attr(in_array($card,['summary','summary_large_image'],true)?$card:'summary_large_image').'">');
   self::line('<meta name="twitter:title" content="'.esc_attr($title).'">');
   if($desc!=='')self::line('<meta name="twitter:description" content="'.esc_attr($desc).'">');
   if($image)self::line('<meta name="twitter:image" content="'.esc_url($image).'">');
  }
 }
}
/** Minimal variables for the home page fields: %site%, %tagline%, %sep%, %year%. */
class MPSEO_Templates_Vars {
 static function apply($s){
  return trim(strtr((string)$s,['%site%'=>get_bloginfo('name'),'%tagline%'=>get_bloginfo('description'),'%sep%'=>(class_exists('MPSEO_V52_Options')?MPSEO_V52_Options::sep():'–'),'%year%'=>wp_date('Y')]));
 }
}
