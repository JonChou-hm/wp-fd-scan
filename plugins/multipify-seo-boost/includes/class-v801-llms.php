<?php
if (!defined('ABSPATH')) exit;
/**
 * /llms.txt for AI search engines (llmstxt.org format), generated on demand and cached.
 * Only public, indexable content is listed. A physical llms.txt file always takes precedence.
 */
class MPSEO_V801_Llms {
 const CACHE='mpseo_llms_txt'; const LIMIT=50;
 static function init(){
  add_action('parse_request',[__CLASS__,'serve'],0);
  add_action('save_post',[__CLASS__,'flush']);add_action('deleted_post',[__CLASS__,'flush']);
  add_action('update_option_'.MPSEO_Core::SETTINGS,[__CLASS__,'flush']);
 }
 static function enabled(){return MPSEO_Core::setting('llms_enabled','1')==='1';}
 static function flush(){delete_transient(self::CACHE);}
 static function serve(){
  if(!self::enabled())return;
  $uri=isset($_SERVER['REQUEST_URI'])?sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])):'';
  $path=(string)wp_parse_url($uri,PHP_URL_PATH);
  $home=(string)wp_parse_url(home_url('/'),PHP_URL_PATH);
  if($path!==rtrim($home,'/').'/llms.txt')return;
  if(file_exists(ABSPATH.'llms.txt'))return;
  $body=get_transient(self::CACHE);
  if(!is_string($body)||$body===''){$body=self::build();set_transient(self::CACHE,$body,12*HOUR_IN_SECONDS);}
  status_header(200);
  header('Content-Type: text/plain; charset=utf-8');
  header('X-Robots-Tag: noindex');
  header('Cache-Control: public, max-age=3600');
  echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain document; every value is stripped of tags and line breaks in clean().
  exit;
 }
 static function clean($s,$max=300){$s=wp_strip_all_tags(html_entity_decode((string)$s,ENT_QUOTES,'UTF-8'));$s=trim(preg_replace('/\s+/u',' ',$s));return mb_substr($s,0,$max);}
 static function indexable($post){
  if(post_password_required($post))return false;
  if(get_post_meta($post->ID,MPSEO_Meta::N,true)==='1')return false;
  $ov=get_post_meta($post->ID,MPSEO_Meta::OV,true);
  if($ov==='noindex')return false;
  $type=in_array($post->post_type,['post','page','product'],true)?$post->post_type:'';
  if($type && $ov!=='index' && MPSEO_Core::setting('content_'.$type.'_noindex','0')==='1')return false;
  return true;
 }
 static function build(){
  $name=self::clean(MPSEO_Core::setting('company_name',get_bloginfo('name'))?:get_bloginfo('name'),120);
  $out="# ".$name."\n\n";
  $tag=self::clean(get_bloginfo('description'),300);
  if($tag!=='')$out.="> ".$tag."\n\n";
  $sections=['page'=>__('Pages', 'multipify-seo-boost'),'product'=>__('Products', 'multipify-seo-boost'),'post'=>__('Posts', 'multipify-seo-boost')];
  foreach($sections as $type=>$label){
   if(!post_type_exists($type)||!is_post_type_viewable($type))continue;
   $posts=get_posts(['post_type'=>$type,'post_status'=>'publish','posts_per_page'=>self::LIMIT,'orderby'=>$type==='page'?'menu_order':'modified','order'=>$type==='page'?'ASC':'DESC','no_found_rows'=>true,'has_password'=>false]);
   $lines='';
   foreach($posts as $p){
    if(!self::indexable($p))continue;
    $title=self::clean(get_post_meta($p->ID,MPSEO_Meta::T,true)?:get_the_title($p),140);
    if($title==='')continue;
    $desc=self::clean(get_post_meta($p->ID,MPSEO_Meta::D,true)?:($p->post_excerpt?:wp_trim_words($p->post_content,28,'…')),220);
    $lines.='- ['.str_replace([']','['],'',$title).']('.esc_url_raw(get_permalink($p)).')'.($desc!==''?': '.$desc:'')."\n";
   }
   if($lines!=='')$out.='## '.$label."\n\n".$lines."\n";
  }
  $sitemap=MPSEO_Sitemaps::config()['mode']==='multipify'?home_url('/seo-sitemap.xml'):home_url('/wp-sitemap.xml');
  $out.="## Optional\n\n- [Sitemap XML](".esc_url_raw($sitemap).(__('): full list of indexable URLs', 'multipify-seo-boost') . '
');
  return $out;
 }
}
