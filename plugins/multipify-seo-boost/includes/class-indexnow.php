<?php
if (!defined('ABSPATH')) exit;

/**
 * IndexNow (Bing, Yandex, Seznam, Naver…).
 * - Serves the key verification file /{key}.txt (required, otherwise every submission is rejected).
 * - Notifies publications, updates and removals of indexable URLs, batched once per request, non-blocking.
 * - Generates a key automatically when the automation is enabled without one.
 */
class MPSEO_IndexNow {
 private static $queue=[];
 public static function init(){
  add_action('transition_post_status',[__CLASS__,'transition'],10,3);
  add_action('parse_request',[__CLASS__,'serve_key'],0);
  add_action('shutdown',[__CLASS__,'flush']);
 }
 public static function enabled(){return !class_exists('MPSEO_V39_Automations')||MPSEO_V39_Automations::enabled('indexnow_publish');}
 public static function key(){
  $key=trim((string)MPSEO_Core::setting('indexnow'));
  if($key!==''&&preg_match('/^[a-zA-Z0-9-]{8,128}$/',$key))return $key;
  if($key!==''||!self::enabled())return '';
  // No key yet: create one (32 hex characters) and store it in the settings.
  $key=bin2hex(random_bytes(16));
  $o=(array)get_option(MPSEO_Core::SETTINGS,[]);$o['indexnow']=$key;update_option(MPSEO_Core::SETTINGS,$o);
  return $key;
 }
 public static function serve_key(){
  $key=trim((string)MPSEO_Core::setting('indexnow'));
  if($key===''||!preg_match('/^[a-zA-Z0-9-]{8,128}$/',$key))return;
  $uri=isset($_SERVER['REQUEST_URI'])?sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])):'';
  $home=rtrim((string)wp_parse_url(home_url('/'),PHP_URL_PATH),'/');
  if((string)wp_parse_url($uri,PHP_URL_PATH)!==$home.'/'.$key.'.txt')return;
  status_header(200);
  header('Content-Type: text/plain; charset=utf-8');
  header('X-Robots-Tag: noindex');
  echo esc_html($key);
  exit;
 }
 public static function transition($new,$old,$post){
  if(!($post instanceof WP_Post)||!self::enabled())return;
  if(wp_is_post_revision($post->ID)||wp_is_post_autosave($post->ID)||!is_post_type_viewable($post->post_type))return;
  if($new==='publish'){
   if(class_exists('MPSEO_Sitemaps')&&!MPSEO_Sitemaps::post_indexable($post->ID))return;
   self::queue(get_permalink($post));
  }elseif($old==='publish'){
   // Unpublished, trashed or made private: tell engines the URL changed (it now returns 404/410).
   self::queue(get_permalink($post));
  }
 }
 public static function queue($url){
  if(!$url)return;
  $host=wp_parse_url(home_url('/'),PHP_URL_HOST);
  if(!$host||wp_parse_url($url,PHP_URL_HOST)!==$host)return;
  // Throttle: the same URL at most once every 10 minutes.
  $t='mpseo_inow_'.md5($url);
  if(get_transient($t))return;
  set_transient($t,1,10*MINUTE_IN_SECONDS);
  self::$queue[$url]=true;
 }
 public static function flush(){
  if(!self::$queue)return;
  $key=self::key();
  if($key==='')return;
  $urls=array_slice(array_keys(self::$queue),0,10000);self::$queue=[];
  wp_safe_remote_post('https://api.indexnow.org/indexnow',[
   'timeout'=>5,'blocking'=>false,
   'headers'=>['Content-Type'=>'application/json; charset=utf-8'],
   'body'=>wp_json_encode(['host'=>wp_parse_url(home_url('/'),PHP_URL_HOST),'key'=>$key,'keyLocation'=>home_url('/'.$key.'.txt'),'urlList'=>$urls]),
  ]);
 }
}
