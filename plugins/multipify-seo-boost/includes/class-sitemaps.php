<?php
if (!defined('ABSPATH')) exit;
/**
 * XML sitemaps (v8.1).
 * - Batched SQL with primed post/meta caches: a constant number of queries per sitemap page.
 * - Rendered output cached and invalidated on every content change.
 * - Home page, images (featured, content, WooCommerce gallery), term lastmod, valid video and news sitemaps.
 * - Readable in a browser thanks to an XSL stylesheet.
 */
class MPSEO_Sitemaps {
 const PER_PAGE=1000;
 const OPT='mpseo_sitemap_configuration';
 const VER='mpseo_sitemap_cache_version';
 const MAX_IMAGES=20;

 static function defaults(){return ['mode'=>'wordpress','types'=>['post','page','product'],'taxonomies'=>['category','product_cat'],'images'=>1,'html'=>1,'news'=>0,'video'=>0,'exclude_ids'=>'','exclude_outofstock'=>0];}
 static function config(){$saved=get_option(self::OPT,[]);return wp_parse_args(is_array($saved)?$saved:[],self::defaults());}
 static function enabled(){return self::config()['mode']==='multipify';}
 static function allowed_type($name){return in_array($name,(array)self::config()['types'],true);}
 static function allowed_tax($name){return in_array($name,(array)self::config()['taxonomies'],true);}
 static function excluded_ids(){
  static $ids=null;
  if($ids===null){$ids=array_filter(array_map('absint',preg_split('/[\s,;]+/',(string)self::config()['exclude_ids'])));$ids=array_flip($ids);}
  return $ids;
 }
 static function post_indexable($id){
  $post=get_post($id);
  if(!$post||$post->post_status!=='publish'||$post->post_password!=='')return false;
  if(isset(self::excluded_ids()[(int)$post->ID]))return false;
  $ov=get_post_meta($post->ID,MPSEO_Meta::OV,true);
  if(get_post_meta($post->ID,MPSEO_Meta::N,true)==='1'||$ov==='noindex')return false;
  if(class_exists('MPSEO_Advanced_SEO')){$advanced=MPSEO_Advanced_SEO::values($post->ID);if(!empty($advanced['noindex']))return false;}
  if($post->post_type==='product'&&!self::product_visible($post))return false;
  $group=MPSEO_Templates::content_type($post);
  return $ov==='index'||MPSEO_Core::setting('content_'.$group.'_noindex','0')!=='1';
 }
 /** WooCommerce: hidden catalogue visibility and (optionally) out-of-stock products are left out. */
 static function product_visible($post){
  if(!taxonomy_exists('product_visibility'))return true;
  $terms=wp_get_object_terms($post->ID,'product_visibility',['fields'=>'slugs']);
  if(is_wp_error($terms))return true;
  if(in_array('exclude-from-catalog',$terms,true)&&in_array('exclude-from-search',$terms,true))return false;
  if(!empty(self::config()['exclude_outofstock'])&&in_array('outofstock',$terms,true))return false;
  return true;
 }
 static function term_indexable($id){
  $ov=get_term_meta($id,MPSEO_Taxonomy_SEO::OV,true);
  if(get_term_meta($id,MPSEO_Taxonomy_SEO::NOINDEX,true)==='1'||$ov==='noindex')return false;
  return $ov==='index'||MPSEO_Core::setting('content_term_noindex','0')!=='1';
 }
 static function native_enabled($enabled){return self::config()['mode']==='wordpress'?$enabled:false;}

 static function invalidate_counts(){static $done=false;if($done)return;$done=true;delete_transient('mpseo_sitemap_index_counts');update_option(self::VER,(string)microtime(true),true);}
 /** Meta changes: ignore editor locks and plugin-internal bookkeeping that cannot change a sitemap. */
 static function meta_changed($meta_id,$object_id=0,$key=''){if(in_array((string)$key,['_edit_lock','_edit_last','_wp_old_slug','_mpseo_score_index_v763','_encloseme','_pingme'],true))return;self::invalidate_counts();}
 static function cache_key($name){return 'mpseo_sm_'.md5(get_option(self::VER,'0').'|'.$name.'|'.home_url('/'));}

 static function init(){
  foreach(['save_post','deleted_post','trashed_post','created_term','edited_term','delete_term','update_option_'.self::OPT,'update_option_'.MPSEO_Core::SETTINGS] as $hook)add_action($hook,[__CLASS__,'invalidate_counts']);
  foreach(['updated_post_meta','added_post_meta','deleted_post_meta','updated_term_meta'] as $hook)add_action($hook,[__CLASS__,'meta_changed'],10,3);
  add_action('init',[__CLASS__,'rewrite']);
  add_action('init',[__CLASS__,'maybe_flush'],99);
  add_filter('query_vars',[__CLASS__,'vars']);
  add_action('template_redirect',[__CLASS__,'serve'],0);
  add_filter('robots_txt',[__CLASS__,'robots'],10,2);
  add_filter('wp_sitemaps_enabled',[__CLASS__,'native_enabled'],20);
  add_filter('redirect_canonical',[__CLASS__,'no_trailing_slash'],10,2);
 }
 static function rewrite(){
  add_rewrite_rule('^seo-sitemap\.xml$','index.php?mpseo_map=1','top');
  add_rewrite_rule('^seo-sitemap\.xsl$','index.php?mpseo_map_xsl=1','top');
  add_rewrite_rule('^seo-sitemap-([a-z0-9_-]+)-([0-9]+)\.xml$','index.php?mpseo_map_type=$matches[1]&mpseo_map_page=$matches[2]','top');
  add_rewrite_rule('^seo-taxonomy-([a-z0-9_-]+)-([0-9]+)\.xml$','index.php?mpseo_tax_type=$matches[1]&mpseo_tax_page=$matches[2]','top');
  add_rewrite_rule('^seo-(news|video)-([0-9]+)\.xml$','index.php?mpseo_special=$matches[1]&mpseo_special_page=$matches[2]','top');
  add_rewrite_rule('^seo-news\.xml$','index.php?mpseo_special=news&mpseo_special_page=1','top');
  add_rewrite_rule('^seo-video\.xml$','index.php?mpseo_special=video&mpseo_special_page=1','top');
 }
 /** New rewrite rules after an update are flushed once, without visiting Permalinks. */
 static function maybe_flush(){if(get_option('mpseo_sitemap_rules')!=='3'){flush_rewrite_rules(false);update_option('mpseo_sitemap_rules','3',true);}}
 static function no_trailing_slash($redirect,$requested){return preg_match('#/seo-(sitemap|taxonomy|news|video|images)[a-z0-9_-]*\.(xml|xsl)$#i',(string)wp_parse_url($requested,PHP_URL_PATH))?false:$redirect;}
 static function vars($v){return array_merge($v,['mpseo_map','mpseo_map_xsl','mpseo_map_type','mpseo_map_page','mpseo_tax_type','mpseo_tax_page','mpseo_special','mpseo_special_page']);}
 static function xml_header(){
  status_header(200);
  header('Content-Type: application/xml; charset=utf-8');
  header('X-Robots-Tag: noindex, follow');
  echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<?xml-stylesheet type="text/xsl" href="'.esc_url(home_url('/seo-sitemap.xsl')).'"?>'."\n";
 }
 static function x($s){return esc_xml((string)$s);}
 static function public_types_all(){$out=[];foreach(get_post_types(['public'=>true],'objects') as $o){if($o->name!=='attachment')$out[$o->name]=$o;}return $out;}
 static function public_taxonomies_all(){$out=[];foreach(get_taxonomies(['public'=>true],'objects') as $o){if($o->name!=='post_format')$out[$o->name]=$o;}return $out;}
 static function public_types(){$out=[];foreach(self::public_types_all() as $name=>$o){if(self::allowed_type($name))$out[$name]=$o;}return $out;}
 static function public_taxonomies(){$out=[];foreach(self::public_taxonomies_all() as $name=>$o){if(self::allowed_tax($name))$out[$name]=$o;}return $out;}

 /** Next batch of published ids, with post, meta and term caches primed (three queries per batch). */
 static function id_batch($type,$cursor,$batch){
  global $wpdb;
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- keyset pagination over wp_posts; the rendered sitemap is cached.
  $ids=array_map('intval',$wpdb->get_col($wpdb->prepare("SELECT ID FROM %i WHERE post_type=%s AND post_status='publish' AND post_password='' AND ID>%d ORDER BY ID ASC LIMIT %d",$wpdb->posts,$type,$cursor,$batch)));
  if($ids){_prime_post_caches($ids,$type==='product',true);}
  return $ids;
 }
 static function post_ids_page($type,$page,$limit=self::PER_PAGE){
  $page=max(1,(int)$page);$limit=max(1,min(2000,(int)$limit));
  return self::post_ids_slice($type,($page-1)*$limit,$limit);
 }
 /** Indexable ids from position $skip, at most $limit of them. */
 static function post_ids_slice($type,$skip,$limit){
  $skip=max(0,(int)$skip);$out=[];$cursor=0;$batch=500;
  do{
   $ids=self::id_batch($type,$cursor,$batch);
   if(!$ids)break;
   foreach($ids as $id){$cursor=$id;if(!self::post_indexable($id))continue;if($skip>0){$skip--;continue;}$out[]=$id;if(count($out)>=$limit)return $out;}
  }while(count($ids)===$batch);
  return $out;
 }
 static function count_indexable($type){
  $cache=get_transient('mpseo_sitemap_index_counts');
  if(is_array($cache)&&isset($cache['posts'][$type]))return (int)$cache['posts'][$type];
  $cursor=0;$count=0;$batch=500;
  do{
   $ids=self::id_batch($type,$cursor,$batch);
   if(!$ids)break;
   foreach($ids as $id){$cursor=$id;if(self::post_indexable($id))$count++;}
  }while(count($ids)===$batch);
  if(!is_array($cache))$cache=[];
  $cache['posts'][$type]=$count;
  set_transient('mpseo_sitemap_index_counts',$cache,DAY_IN_SECONDS);
  return $count;
 }
 static function term_ids_page($tax,$page,$limit=self::PER_PAGE){
  $page=max(1,(int)$page);$limit=max(1,min(2000,(int)$limit));
  $skip=($page-1)*$limit;$out=[];$offset=0;$batch=500;
  do{
   $ids=get_terms(['taxonomy'=>$tax,'hide_empty'=>true,'fields'=>'ids','number'=>$batch,'offset'=>$offset,'orderby'=>'term_id','order'=>'ASC','update_term_meta_cache'=>true]);
   if(is_wp_error($ids)||!$ids)break;
   update_termmeta_cache($ids);
   $offset+=count($ids);
   foreach($ids as $id){if(!self::term_indexable((int)$id))continue;if($skip>0){$skip--;continue;}$out[]=(int)$id;if(count($out)>=$limit)return $out;}
  }while(count($ids)===$batch);
  return $out;
 }
 static function count_terms_indexable($tax){
  $cache=get_transient('mpseo_sitemap_index_counts');
  if(is_array($cache)&&isset($cache['terms'][$tax]))return (int)$cache['terms'][$tax];
  $count=0;$offset=0;
  do{
   $ids=get_terms(['taxonomy'=>$tax,'hide_empty'=>true,'fields'=>'ids','number'=>500,'offset'=>$offset,'orderby'=>'term_id','order'=>'ASC']);
   if(is_wp_error($ids)||!$ids)break;
   update_termmeta_cache($ids);$offset+=count($ids);
   foreach($ids as $id)if(self::term_indexable((int)$id))$count++;
  }while(count($ids)===500);
  if(!is_array($cache))$cache=[];
  $cache['terms'][$tax]=$count;
  set_transient('mpseo_sitemap_index_counts',$cache,DAY_IN_SECONDS);
  return $count;
 }
 static function latest_modified($type){
  global $wpdb;
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- single aggregate; the rendered sitemap index is cached.
  $v=$wpdb->get_var($wpdb->prepare("SELECT MAX(post_modified_gmt) FROM %i WHERE post_type=%s AND post_status='publish'",$wpdb->posts,$type));
  return $v?mysql2date('c',$v,false):gmdate('c');
 }
 /** Last modification of the newest published post in each term (one query per sitemap page). */
 static function term_lastmods($ids){
  global $wpdb;
  $ids=array_values(array_filter(array_map('absint',$ids)));
  if(!$ids)return [];
  $ph=implode(',',array_fill(0,count($ids),'%d'));
  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $ph only contains %d placeholders; aggregate with no core API; output is cached.
  $rows=$wpdb->get_results($wpdb->prepare("SELECT tt.term_id, MAX(p.post_modified_gmt) m FROM %i tt INNER JOIN %i tr ON tr.term_taxonomy_id=tt.term_taxonomy_id INNER JOIN %i p ON p.ID=tr.object_id AND p.post_status='publish' WHERE tt.term_id IN ($ph) GROUP BY tt.term_id",array_merge([$wpdb->term_taxonomy,$wpdb->term_relationships,$wpdb->posts],$ids)));
  $out=[];foreach((array)$rows as $r){if($r->m&&$r->m!=='0000-00-00 00:00:00')$out[(int)$r->term_id]=mysql2date('c',$r->m,false);}
  return $out;
 }
 /** Image URLs for a post: featured image, WooCommerce gallery, then images in the content. */
 static function images($post){
  $urls=[];
  $thumb=get_post_thumbnail_id($post);
  if($thumb){$u=wp_get_attachment_image_url($thumb,'full');if($u)$urls[]=$u;}
  if($post->post_type==='product'){$gallery=array_filter(array_map('absint',explode(',',(string)get_post_meta($post->ID,'_product_image_gallery',true))));foreach($gallery as $g){$u=wp_get_attachment_image_url($g,'full');if($u)$urls[]=$u;}}
  if(strpos($post->post_content,'<img')!==false&&preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/i',$post->post_content,$m)){
   foreach($m[1] as $src){
    $src=html_entity_decode($src,ENT_QUOTES,'UTF-8');
    if(strpos($src,'data:')===0)continue;
    if(strpos($src,'//')===0)$src=(is_ssl()?'https:':'http:').$src;elseif(strpos($src,'/')===0)$src=home_url($src);
    // Google accepts images hosted on a CDN; skip only invalid values.
    if(!wp_http_validate_url($src))continue;
    $urls[]=$src;
   }
  }
  return array_slice(array_values(array_unique($urls)),0,self::MAX_IMAGES);
 }

 static function serve(){
  if(get_query_var('mpseo_map_xsl')){self::serve_xsl();exit;}
  $any=get_query_var('mpseo_map')||get_query_var('mpseo_map_type')||get_query_var('mpseo_tax_type')||get_query_var('mpseo_special');
  if(!$any)return;
  if(!self::enabled()){status_header(404);nocache_headers();exit;}
  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only hashed into a cache key.
  $key=self::cache_key(isset($_SERVER['REQUEST_URI'])?sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])):'');
  $cached=get_transient($key);
  if(is_string($cached)&&$cached!==''){self::xml_header();echo $cached;exit;} // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cached XML built with esc_xml().
  ob_start();
  $ok=false;
  if(get_query_var('mpseo_map'))$ok=self::serve_index();
  elseif($type=sanitize_key(get_query_var('mpseo_map_type')))$ok=self::serve_posts($type,max(1,(int)get_query_var('mpseo_map_page')));
  elseif($tax=sanitize_key(get_query_var('mpseo_tax_type')))$ok=self::serve_terms($tax,max(1,(int)get_query_var('mpseo_tax_page')));
  elseif($kind=sanitize_key(get_query_var('mpseo_special')))$ok=self::serve_special($kind,max(1,(int)get_query_var('mpseo_special_page')));
  $body=(string)ob_get_clean();
  if(!$ok){status_header(404);nocache_headers();exit;}
  set_transient($key,$body,12*HOUR_IN_SECONDS);
  self::xml_header();
  echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML built with esc_xml().
  exit;
 }
 /** Builders return false when the requested sitemap does not exist (404). They echo the body without the XML prolog. */
 static function serve_index(){
  $c=self::config();
  echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
  foreach(self::public_types() as $name=>$o){
   $count=self::count_indexable($name)+($name==='page'?1:0);
   $pages=(int)ceil($count/self::PER_PAGE);$last=self::latest_modified($name);
   for($i=1;$i<=$pages;$i++)echo '<sitemap><loc>'.esc_xml(home_url('/seo-sitemap-'.$name.'-'.$i.'.xml')).'</loc><lastmod>'.esc_xml($last).'</lastmod></sitemap>';
  }
  foreach(self::public_taxonomies() as $name=>$o){
   $pages=(int)ceil(self::count_terms_indexable($name)/self::PER_PAGE);
   for($i=1;$i<=$pages;$i++)echo '<sitemap><loc>'.esc_xml(home_url('/seo-taxonomy-'.$name.'-'.$i.'.xml')).'</loc></sitemap>';
  }
  if(!empty($c['news']))echo '<sitemap><loc>'.esc_xml(home_url('/seo-news.xml')).'</loc></sitemap>';
  if(!empty($c['video']))echo '<sitemap><loc>'.esc_xml(home_url('/seo-video.xml')).'</loc></sitemap>';
  echo '</sitemapindex>';
  return true;
 }
 static function url_entry($loc,$lastmod,$images=[]){
  echo '<url><loc>'.esc_xml($loc).'</loc>'.($lastmod?'<lastmod>'.esc_xml($lastmod).'</lastmod>':'');
  foreach($images as $img)echo '<image:image><image:loc>'.esc_xml($img).'</image:loc></image:image>';
  echo '</url>';
 }
 static function serve_posts($type,$page){
  $types=self::public_types();
  if(!isset($types[$type]))return false;
  $with_home=$type==='page';
  // Page 1 of the page sitemap starts with the home page, so later pages shift by one entry.
  $shift=$with_home?1:0;
  $ids=$page===1?self::post_ids_slice($type,0,self::PER_PAGE-$shift):self::post_ids_slice($type,($page-1)*self::PER_PAGE-$shift,self::PER_PAGE);
  if(!$ids&&!($with_home&&$page===1))return false;
  $images=!empty(self::config()['images']);
  if($images){$thumbs=[];foreach($ids as $id){$t=(int)get_post_meta($id,'_thumbnail_id',true);if($t)$thumbs[]=$t;}if($thumbs)_prime_post_caches($thumbs,false,true);}
  echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'.($images?' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"':'').'>';
  if($with_home&&$page===1){
   $front=(int)get_option('page_on_front');
   if(get_option('show_on_front')!=='page'||!$front){
    self::url_entry(home_url('/'),self::latest_modified('post'));
   }
  }
  foreach($ids as $id){
   $post=get_post($id);$url=get_permalink($post);
   if(!$post||!$url)continue;
   self::url_entry($url,get_post_modified_time('c',true,$post),$images?self::images($post):[]);
  }
  echo '</urlset>';
  return true;
 }
 static function serve_terms($tax,$page){
  $taxes=self::public_taxonomies();
  if(!isset($taxes[$tax]))return false;
  $ids=self::term_ids_page($tax,$page);
  if(!$ids)return false;
  $mods=self::term_lastmods($ids);
  echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
  foreach($ids as $id){$url=get_term_link((int)$id,$tax);if(!is_wp_error($url))self::url_entry($url,$mods[$id]??'');}
  echo '</urlset>';
  return true;
 }
 /** Video: YouTube, Vimeo and self-hosted <video>; every entry carries the fields Google requires. */
 static function videos($post){
  $out=[];$c=$post->post_content;
  $title=wp_strip_all_tags(get_the_title($post));
  $raw=get_post_meta($post->ID,MPSEO_Meta::D,true)?:($post->post_excerpt?:$c);
  $raw=preg_replace('#https?://\S+#','',preg_replace('/<[^>]+>/',' ',strip_shortcodes((string)$raw)));
  $desc=wp_trim_words(trim(preg_replace('/\s+/u',' ',wp_strip_all_tags($raw))),40,'…');
  if($desc==='')$desc=$title;
  $thumb=get_the_post_thumbnail_url($post,'full');
  if(preg_match_all('#(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})#',$c,$m)){
   foreach(array_unique($m[1]) as $id)$out[]=['thumb'=>'https://i.ytimg.com/vi/'.$id.'/hqdefault.jpg','player'=>'https://www.youtube.com/embed/'.$id,'content'=>''];
  }
  if($thumb&&preg_match_all('#vimeo\.com/(?:video/)?([0-9]{6,12})#',$c,$m)){
   foreach(array_unique($m[1]) as $id)$out[]=['thumb'=>$thumb,'player'=>'https://player.vimeo.com/video/'.$id,'content'=>''];
  }
  if($thumb&&preg_match_all('#<video[^>]*?\ssrc=["\']([^"\']+\.(?:mp4|webm|mov|m4v))["\']#i',$c,$m)){
   foreach(array_unique($m[1]) as $src)$out[]=['thumb'=>$thumb,'player'=>'','content'=>$src];
  }
  foreach($out as &$v){$v['title']=$title;$v['desc']=$desc;}
  return array_slice($out,0,10);
 }
 static function serve_special($kind,$page){
  $c=self::config();
  if(!in_array($kind,['news','video'],true)||empty($c[$kind])||!self::public_types())return false;
  $types=$kind==='news'?array_values(array_intersect(['post'],array_keys(self::public_types()))):array_keys(self::public_types());
  if(!$types)return false;
  $args=['post_type'=>$types,'post_status'=>'publish','has_password'=>false,'posts_per_page'=>$kind==='news'?1000:self::PER_PAGE,'paged'=>$page,'orderby'=>'date','order'=>'DESC','no_found_rows'=>true,'ignore_sticky_posts'=>true];
  if($kind==='news')$args['date_query']=[['after'=>'48 hours ago','column'=>'post_date_gmt']];
  $q=new WP_Query($args);
  echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'.($kind==='news'?' xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"':' xmlns:video="http://www.google.com/schemas/sitemap-video/1.1"').'>';
  $lang=substr(get_locale(),0,2);$name=get_bloginfo('name');
  foreach($q->posts as $p){
   if(!self::post_indexable($p->ID))continue;
   if($kind==='news'){
    echo '<url><loc>'.esc_xml(get_permalink($p)).'</loc><news:news><news:publication><news:name>'.esc_xml($name).'</news:name><news:language>'.esc_xml($lang).'</news:language></news:publication><news:publication_date>'.esc_xml(get_post_time('c',true,$p)).'</news:publication_date><news:title>'.esc_xml(wp_strip_all_tags(get_the_title($p))).'</news:title></news:news></url>';
    continue;
   }
   $videos=self::videos($p);
   if(!$videos)continue;
   echo '<url><loc>'.esc_xml(get_permalink($p)).'</loc>';
   foreach($videos as $v){
    echo '<video:video><video:thumbnail_loc>'.esc_xml($v['thumb']).'</video:thumbnail_loc><video:title>'.esc_xml($v['title']).'</video:title><video:description>'.esc_xml($v['desc']).'</video:description>';
    if($v['content'])echo '<video:content_loc>'.esc_xml($v['content']).'</video:content_loc>';
    if($v['player'])echo '<video:player_loc>'.esc_xml($v['player']).'</video:player_loc>';
    echo '<video:publication_date>'.esc_xml(get_post_time('c',true,$p)).'</video:publication_date></video:video>';
   }
   echo '</url>';
  }
  echo '</urlset>';
  return true;
 }
 static function robots($out,$public){
  if(self::enabled()&&$public)$out=rtrim($out)."\n\nSitemap: ".home_url('/seo-sitemap.xml')."\n";
  $extra=trim((string)MPSEO_Core::setting('robots_extra'));
  return $extra!==''?rtrim($out)."\n\n".$extra."\n":$out;
 }
 /** Human-readable view of every Multipify sitemap (same origin, no external assets). */
 static function serve_xsl(){
  status_header(200);
  header('Content-Type: text/xsl; charset=utf-8');
  header('X-Robots-Tag: noindex');
  $site=esc_xml(get_bloginfo('name'));
  echo '<?xml version="1.0" encoding="UTF-8"?>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static XSL document.
  $xsl=<<<'XSL'
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1" exclude-result-prefixes="s image news video">
<xsl:output method="html" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html lang="{LANG}" dir="{DIR}"><head><meta charset="utf-8"/><meta name="robots" content="noindex"/><meta name="viewport" content="width=device-width,initial-scale=1"/><title>Sitemap XML – {SITE}</title>
</head><body style="margin:0;font:14px/1.5 -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;color:#1e293b;background:#f5f6fa">
<header style="background:#fff;border-bottom:1px solid #e5e7eb;padding:20px 32px"><h1 style="margin:0;font-size:20px">Sitemap XML · {SITE}</h1><p style="margin:4px 0 0;color:#64748b">{T_INTRO}</p></header><main style="padding:24px 32px">
<xsl:choose>
<xsl:when test="s:sitemapindex">
<p><span style="display:inline-block;background:#efedff;color:#4a3ee0;border-radius:99px;padding:2px 10px;font-weight:600;font-size:12px"><xsl:value-of select="count(s:sitemapindex/s:sitemap)"/> {T_SITEMAPS}</span></p>
<table style="width:100%;border-collapse:collapse;background:#fff;border:1px solid #e5e7eb"><tr><th style="text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#fafbfc;padding:10px 14px;border-bottom:1px solid #e5e7eb">{T_SITEMAP}</th><th style="text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#fafbfc;padding:10px 14px;border-bottom:1px solid #e5e7eb">{T_LASTMOD}</th></tr>
<xsl:for-each select="s:sitemapindex/s:sitemap"><tr><td style="padding:10px 14px;border-bottom:1px solid #f1f5f9;vertical-align:top;word-break:break-all"><a style="color:#4a3ee0;text-decoration:none" href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td style="padding:10px 14px;border-bottom:1px solid #f1f5f9;vertical-align:top;color:#64748b;white-space:nowrap"><xsl:value-of select="concat(substring(s:lastmod,1,10),' ',substring(s:lastmod,12,5))"/></td></tr></xsl:for-each>
</table>
</xsl:when>
<xsl:otherwise>
<p><span style="display:inline-block;background:#efedff;color:#4a3ee0;border-radius:99px;padding:2px 10px;font-weight:600;font-size:12px"><xsl:value-of select="count(s:urlset/s:url)"/> URL</span> <a style="color:#4a3ee0;text-decoration:none" href="seo-sitemap.xml">← {T_INDEX}</a></p>
<table style="width:100%;border-collapse:collapse;background:#fff;border:1px solid #e5e7eb"><tr><th style="text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#fafbfc;padding:10px 14px;border-bottom:1px solid #e5e7eb">{T_URL}</th><th style="text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#fafbfc;padding:10px 14px;border-bottom:1px solid #e5e7eb">{T_IMAGES}</th><th style="text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#fafbfc;padding:10px 14px;border-bottom:1px solid #e5e7eb">{T_LASTMOD}</th></tr>
<xsl:for-each select="s:urlset/s:url"><tr><td style="padding:10px 14px;border-bottom:1px solid #f1f5f9;vertical-align:top;word-break:break-all"><a style="color:#4a3ee0;text-decoration:none" href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td style="padding:10px 14px;border-bottom:1px solid #f1f5f9;vertical-align:top;color:#64748b;white-space:nowrap"><xsl:value-of select="count(image:image)"/></td><td style="padding:10px 14px;border-bottom:1px solid #f1f5f9;vertical-align:top;color:#64748b;white-space:nowrap"><xsl:value-of select="concat(substring(s:lastmod,1,10),' ',substring(s:lastmod,12,5))"/></td></tr></xsl:for-each>
</table>
</xsl:otherwise>
</xsl:choose>
</main></body></html>
</xsl:template>
</xsl:stylesheet>
XSL;
  $t=['{SITE}'=>$site,'{DIR}'=>(is_rtl()?'rtl':'ltr'),'{LANG}'=>esc_xml(substr(determine_locale(),0,2)),
   '{T_INTRO}'=>esc_xml(__('Generated by Multipify SEO. This file is meant for search engines; this view is only for checking it.', 'multipify-seo-boost')),
   '{T_SITEMAP}'=>esc_xml(__('Sitemap', 'multipify-seo-boost')),'{T_SITEMAPS}'=>esc_xml(__('sitemaps', 'multipify-seo-boost')),'{T_LASTMOD}'=>esc_xml(__('Last modified', 'multipify-seo-boost')),
   '{T_URL}'=>esc_xml(__('URL', 'multipify-seo-boost')),'{T_IMAGES}'=>esc_xml(__('Images', 'multipify-seo-boost')),'{T_INDEX}'=>esc_xml(__('Sitemap index', 'multipify-seo-boost'))];
  echo strtr($xsl,$t); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static XSL document; the only variable ($site) is esc_xml()'d above.
 }
}
