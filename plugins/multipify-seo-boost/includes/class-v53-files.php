<?php
if (!defined('ABSPATH')) exit;
/**
 * V53 URLs and files:
 * - RSS sitemap (/sitemap.rss) and Google News sitemap (/news-sitemap.xml).
 * - Removal of the /category/ base, with 301 from the old addresses.
 * - File editor: full robots.txt editor and .htaccess editor (backup, validation, automatic restore).
 */
final class MPSEO_V53_Files {
 const ROBOTS='mpseo_v53_robots',BACKUPS='mpseo_v53_htaccess_backups',FLUSH='mpseo_v53_flush';
 static function init(){
  add_action('init',[__CLASS__,'rewrites'],25);
  add_action('init',[__CLASS__,'maybe_flush'],99);
  add_filter('query_vars',[__CLASS__,'vars']);
  add_action('template_redirect',[__CLASS__,'serve'],1);
  add_filter('robots_txt',[__CLASS__,'robots_lines'],40,2);
  add_filter('robots_txt',[__CLASS__,'robots_custom'],999,2);
  add_filter('category_link',[__CLASS__,'category_link'],10,1);
  add_filter('category_rewrite_rules',[__CLASS__,'category_rules']);
  foreach(['created_category','edited_category','delete_category'] as $h)add_action($h,[__CLASS__,'request_flush']);
  add_action('update_option_mpseo_settings',[__CLASS__,'settings_changed'],10,2);
  add_action('admin_menu',[__CLASS__,'menu'],60);
  add_action('admin_post_mpseo_v53_robots',[__CLASS__,'save_robots']);
  add_action('admin_post_mpseo_v53_htaccess',[__CLASS__,'save_htaccess']);
 }
 static function on($k){return class_exists('MPSEO_V52_Options')&&MPSEO_V52_Options::on($k);}
 static function request_flush(){update_option(self::FLUSH,1,false);}
 static function maybe_flush(){if(get_option(self::FLUSH)||get_option('mpseo_v53_rewrite_ver')!==MPSEO_VERSION){delete_option(self::FLUSH);update_option('mpseo_v53_rewrite_ver',MPSEO_VERSION,false);flush_rewrite_rules(false);}}
 static function settings_changed($old,$new){if((($old['remove_category_base']??'0')!==($new['remove_category_base']??'0')))self::request_flush();}
 static function rewrites(){
  add_rewrite_rule('^sitemap\.rss$','index.php?mpseo_rss_sitemap=1','top');
  add_rewrite_rule('^news-sitemap\.xml$','index.php?mpseo_news_sitemap=1','top');
 }
 static function vars($v){$v[]='mpseo_rss_sitemap';$v[]='mpseo_news_sitemap';$v[]='mpseo_cat_redirect';return $v;}

 /* ===================== Sitemaps ===================== */
 static function types(){
  $types=class_exists('MPSEO_Sitemaps')?(array)MPSEO_Sitemaps::config()['types']:[];
  $types=array_values(array_filter($types,'post_type_exists'));
  return $types?:['post','page'];
 }
 static function serve(){
  if(get_query_var('mpseo_cat_redirect')){
   $path=trim(sanitize_text_field((string)get_query_var('mpseo_cat_redirect')),'/');
   wp_safe_redirect(home_url(user_trailingslashit($path)),301);exit;
  }
  if(get_query_var('mpseo_rss_sitemap')){
   if(!self::on('rss_sitemap')){status_header(404);nocache_headers();return;}
   $posts=get_posts(['post_type'=>self::types(),'post_status'=>'publish','posts_per_page'=>50,'orderby'=>'modified','order'=>'DESC','has_password'=>false,'no_found_rows'=>true]);
   header('Content-Type: application/rss+xml; charset=UTF-8');header('X-Robots-Tag: noindex, follow');
   echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>';
   echo '<title>'.esc_xml(get_bloginfo('name')).'</title><link>'.esc_url(home_url('/')).'</link><description>'.esc_xml(get_bloginfo('description')).'</description>';
   echo '<atom:link href="'.esc_url(home_url('/sitemap.rss')).'" rel="self" type="application/rss+xml"/><lastBuildDate>'.esc_xml(gmdate(DATE_RSS)).'</lastBuildDate>';
   foreach($posts as $p){
    if(get_post_meta($p->ID,MPSEO_Meta::N,true)||get_post_meta($p->ID,MPSEO_Meta::OV,true)==='noindex')continue;
    echo '<item><title>'.esc_xml(get_the_title($p)).'</title><link>'.esc_url(get_permalink($p)).'</link><guid isPermaLink="true">'.esc_url(get_permalink($p)).'</guid><pubDate>'.esc_xml(get_post_modified_time(DATE_RSS,true,$p)).'</pubDate></item>';
   }
   echo '</channel></rss>';exit;
  }
  if(get_query_var('mpseo_news_sitemap')){
   if(!self::on('news_sitemap')){status_header(404);nocache_headers();return;}
   $posts=get_posts(['post_type'=>'post','post_status'=>'publish','posts_per_page'=>1000,'date_query'=>[['after'=>'48 hours ago']],'has_password'=>false,'no_found_rows'=>true]);
   $name=trim((string)MPSEO_V52_Options::get('news_publication'))?:get_bloginfo('name');
   $lang=strtolower((string)strtok(get_locale(),'_'));
   header('Content-Type: application/xml; charset=UTF-8');header('X-Robots-Tag: noindex, follow');
   echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">';
   foreach($posts as $p){
    if(get_post_meta($p->ID,MPSEO_Meta::N,true)||get_post_meta($p->ID,MPSEO_Meta::OV,true)==='noindex')continue;
    echo '<url><loc>'.esc_url(get_permalink($p)).'</loc><news:news><news:publication><news:name>'.esc_xml($name).'</news:name><news:language>'.esc_xml($lang).'</news:language></news:publication><news:publication_date>'.esc_xml(get_post_time('c',true,$p)).'</news:publication_date><news:title>'.esc_xml(get_the_title($p)).'</news:title></news:news></url>';
   }
   echo '</urlset>';exit;
  }
 }
 static function robots_lines($out,$public){
  if(!$public)return $out;
  $add='';
  if(self::on('rss_sitemap'))$add.='Sitemap: '.home_url('/sitemap.rss')."\n";
  if(self::on('news_sitemap'))$add.='Sitemap: '.home_url('/news-sitemap.xml')."\n";
  return $add!==''?rtrim((string)$out)."\n".$add:$out;
 }

 /* ===================== Category base ===================== */
 static function base(){$b=trim((string)get_option('category_base'),'/');return $b!==''?$b:'category';}
 static function category_base_active(){return self::on('remove_category_base')&&(string)get_option('permalink_structure')!=='';}
 static function category_link($link){
  if(!self::category_base_active())return $link;
  return preg_replace('~/'.preg_quote(self::base(),'~').'/~','/',$link,1);
 }
 static function category_rules($rules){
  if(!self::category_base_active())return $rules;
  $new=[];
  $cats=get_categories(['hide_empty'=>false]);
  foreach($cats as $c){
   $path=$c->slug;
   if($c->parent){$anc=get_ancestors($c->term_id,'category','taxonomy');foreach($anc as $a){$t=get_term($a,'category');if($t&&!is_wp_error($t))$path=$t->slug.'/'.$path;}}
   $q=preg_quote($path,'#');
   $new['('.$q.')/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$']='index.php?category_name=$matches[1]&feed=$matches[2]';
   $new['('.$q.')/page/?([0-9]{1,})/?$']='index.php?category_name=$matches[1]&paged=$matches[2]';
   $new['('.$q.')/?$']='index.php?category_name=$matches[1]';
  }
  // Old addresses: /category/slug/ → /slug/ (301).
  $new[preg_quote(self::base(),'#').'/(.+)$']='index.php?mpseo_cat_redirect=$matches[1]';
  return $new;
 }

 /* ===================== File editor ===================== */
 static function menu(){add_submenu_page('mpseo-dashboard',__('File editor','multipify-seo-boost'),__('File editor','multipify-seo-boost'),'manage_options','mpseo-file-editor',[__CLASS__,'page']);}
 static function robots_option(){$o=get_option(self::ROBOTS,[]);return wp_parse_args(is_array($o)?$o:[],['enabled'=>0,'content'=>'']);}
 static function robots_custom($out,$public){
  $o=self::robots_option();
  if(empty($o['enabled'])||trim((string)$o['content'])==='')return $out;
  return rtrim((string)$o['content'])."\n";
 }
 /** robots.txt as WordPress and the other modules generate it (without the custom version). */
 static function generated_robots(){
  remove_filter('robots_txt',[__CLASS__,'robots_custom'],999);
  // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook, called on purpose.
  ob_start();do_action('do_robotstxt');$public=(int)get_option('blog_public');
  $out="User-agent: *\n";
  if(!$public)$out.="Disallow: /\n";else{$admin_path=(string)wp_parse_url(admin_url(),PHP_URL_PATH);$ajax_path=(string)wp_parse_url(admin_url('admin-ajax.php'),PHP_URL_PATH);$out.='Disallow: '.($admin_path!==''?$admin_path:'/')."\n".'Allow: '.$ajax_path."\n";}
  $out=apply_filters('robots_txt',$out,$public); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, used to preview the generated file.
  ob_end_clean();
  add_filter('robots_txt',[__CLASS__,'robots_custom'],999,2);
  return (string)$out;
 }
 static function htaccess_path(){if(!function_exists('get_home_path'))require_once ABSPATH.'wp-admin/includes/file.php';return get_home_path().'.htaccess';}
 static function fs(){
  if(!function_exists('WP_Filesystem'))require_once ABSPATH.'wp-admin/includes/file.php';
  global $wp_filesystem;
  if(!$wp_filesystem&&!WP_Filesystem(false,false,true))return null;
  return $wp_filesystem;
 }
 static function apache(){
  $soft=isset($_SERVER['SERVER_SOFTWARE'])&&is_string($_SERVER['SERVER_SOFTWARE'])?strtolower(sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE']))):'';
  return file_exists(self::htaccess_path())||strpos($soft,'apache')!==false||strpos($soft,'litespeed')!==false;
 }
 static function page(){
  if(!current_user_can('manage_options'))wp_die(esc_html__('Access denied','multipify-seo-boost'));
  $o=self::robots_option();$generated=self::generated_robots();
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
  $msg=isset($_GET['mpseo_msg'])?sanitize_key(wp_unslash($_GET['mpseo_msg'])):'';
  $msgs=['robots'=>[__('robots.txt saved.','multipify-seo-boost'),'success'],'robots_reset'=>[__('robots.txt reset: WordPress generates it again.','multipify-seo-boost'),'success'],
   'ht'=>[__('.htaccess saved. A backup of the previous version was kept.','multipify-seo-boost'),'success'],'ht_restored'=>[__('.htaccess restored from the backup.','multipify-seo-boost'),'success'],
   'ht_auto'=>[__('Your site stopped responding after the change: the previous .htaccess was restored automatically.','multipify-seo-boost'),'error'],
   'ht_block'=>[__('Refused: the “# BEGIN WordPress” block is missing. Keep it, or confirm that you really want to remove it.','multipify-seo-boost'),'error'],
   'ht_fail'=>[__('The .htaccess file could not be written (permissions).','multipify-seo-boost'),'error']];
  echo '<div class="wrap mpseo mpseo-file-editor">';
  if(isset($msgs[$msg]))echo '<div class="notice notice-'.esc_attr($msgs[$msg][1]).' is-dismissible"><p>'.esc_html($msgs[$msg][0]).'</p></div>';
  // robots.txt
  echo '<section class="mpseo-v46-card" style="margin-bottom:18px"><div class="mpseo-v46-card-heading"><h2><span class="dashicons dashicons-media-text"></span> robots.txt</h2><a href="'.esc_url(home_url('/robots.txt')).'" target="_blank" rel="noopener">'.esc_html__('Open the current file','multipify-seo-boost').' ↗</a></div>';
  if(file_exists(ABSPATH.'robots.txt'))echo '<div class="notice notice-warning inline"><p>'.esc_html__('A physical robots.txt file exists at the root of your site: it replaces the one generated by WordPress and this editor has no effect until it is deleted.','multipify-seo-boost').'</p></div>';
  echo '<p>'.esc_html__('By default WordPress and Multipify generate the file automatically (sitemaps, AI crawlers, extra rules). Enable the custom version to write it entirely yourself.','multipify-seo-boost').'</p>';
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="mpseo_v53_robots">';wp_nonce_field('mpseo_v53_robots');
  echo '<p><label><input type="checkbox" name="enabled" value="1" '.checked(!empty($o['enabled']),true,false).'> '.esc_html__('Use my custom robots.txt','multipify-seo-boost').'</label></p>';
  echo '<textarea name="content" rows="14" class="large-text code" spellcheck="false">'.esc_textarea(trim((string)$o['content'])!==''?$o['content']:$generated).'</textarea>';
  echo '<p class="description">'.esc_html__('Careful: “Disallow: /” under “User-agent: *” blocks your whole site in Google.','multipify-seo-boost').'</p>';
  echo '<p style="display:flex;gap:8px;flex-wrap:wrap"><button class="button button-primary" type="submit" name="do" value="save">'.esc_html__('Save robots.txt','multipify-seo-boost').'</button><button class="button" type="submit" name="do" value="reset">'.esc_html__('Return to the automatic version','multipify-seo-boost').'</button></p></form>';
  echo '<details><summary>'.esc_html__('Automatic version generated now','multipify-seo-boost').'</summary><pre style="background:#f6f7fb;padding:12px;border-radius:8px;white-space:pre-wrap">'.esc_html($generated).'</pre></details></section>';
  // .htaccess
  echo '<section class="mpseo-v46-card"><div class="mpseo-v46-card-heading"><h2><span class="dashicons dashicons-admin-tools"></span> .htaccess</h2></div>';
  if(!self::apache()){echo '<p>'.esc_html__('Your server does not use .htaccess files (for example Nginx): redirects and rules are configured on the server side.','multipify-seo-boost').'</p></section></div>';return;}
  $path=self::htaccess_path();$content=file_exists($path)?(string)file_get_contents($path):''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file read.
  $backups=(array)get_option(self::BACKUPS,[]);
  echo '<div class="notice notice-warning inline"><p>'.esc_html__('An error in this file can make your whole site unavailable. Multipify keeps a backup and restores it automatically if the site stops responding.','multipify-seo-boost').'</p></div>';
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="mpseo_v53_htaccess">';wp_nonce_field('mpseo_v53_htaccess');
  echo '<textarea name="content" rows="18" class="large-text code" spellcheck="false">'.esc_textarea($content).'</textarea>';
  echo '<p><label><input type="checkbox" name="force" value="1"> '.esc_html__('I know what I am doing (allow removing the WordPress block)','multipify-seo-boost').'</label></p>';
  echo '<p style="display:flex;gap:8px;flex-wrap:wrap"><button class="button button-primary" type="submit" name="do" value="save">'.esc_html__('Save .htaccess','multipify-seo-boost').'</button>';
  if($backups){$last=end($backups);echo '<button class="button" type="submit" name="do" value="restore">'.esc_html(sprintf(/* translators: %s: date. */__('Restore the backup of %s','multipify-seo-boost'),wp_date(get_option('date_format').' '.get_option('time_format'),(int)$last['time']))).'</button>';}
  echo '</p></form></section></div>';
 }
 static function save_robots(){
  if(!current_user_can('manage_options'))wp_die(esc_html__('Access denied','multipify-seo-boost'));
  check_admin_referer('mpseo_v53_robots');
  $do=isset($_POST['do'])&&is_string($_POST['do'])?sanitize_key(wp_unslash($_POST['do'])):'save';
  if($do==='reset'){delete_option(self::ROBOTS);$m='robots_reset';}
  else{
   $content=isset($_POST['content'])&&is_string($_POST['content'])?sanitize_textarea_field(wp_unslash($_POST['content'])):'';
   update_option(self::ROBOTS,['enabled'=>!empty($_POST['enabled'])?1:0,'content'=>mb_substr($content,0,20000)],false);$m='robots';
  }
  wp_safe_redirect(add_query_arg(['page'=>'mpseo-file-editor','mpseo_msg'=>$m],admin_url('admin.php')));exit;
 }
 static function save_htaccess(){
  if(!current_user_can('manage_options'))wp_die(esc_html__('Access denied','multipify-seo-boost'));
  check_admin_referer('mpseo_v53_htaccess');
  $back=function($m){wp_safe_redirect(add_query_arg(['page'=>'mpseo-file-editor','mpseo_msg'=>$m],admin_url('admin.php')));exit;};
  if(!self::apache())$back('ht_fail');
  $fs=self::fs();$path=self::htaccess_path();if(!$fs)$back('ht_fail');
  $old=$fs->exists($path)?(string)$fs->get_contents($path):'';
  $do=isset($_POST['do'])&&is_string($_POST['do'])?sanitize_key(wp_unslash($_POST['do'])):'save';
  $backups=(array)get_option(self::BACKUPS,[]);
  if($do==='restore'){$last=end($backups);if(!$last)$back('ht_fail');if(!$fs->put_contents($path,(string)$last['content'],FS_CHMOD_FILE))$back('ht_fail');$back('ht_restored');}
  // Raw file content: only line endings are normalized (sanitizing would break the rules).
  $new=isset($_POST['content'])&&is_string($_POST['content'])?str_replace("\r\n","\n",wp_unslash($_POST['content'])):''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- server configuration file written verbatim by an administrator (manage_options + nonce).
  if(stripos($old,'# BEGIN WordPress')!==false&&stripos($new,'# BEGIN WordPress')===false&&empty($_POST['force']))$back('ht_block');
  $backups[]=['time'=>time(),'content'=>$old];update_option(self::BACKUPS,array_slice($backups,-3),false);
  if(!$fs->put_contents($path,$new,FS_CHMOD_FILE))$back('ht_fail');
  // Safety: if the home page no longer answers, restore the previous file.
  $r=wp_safe_remote_get(home_url('/'),['timeout'=>15,'redirection'=>2]);
  if(!is_wp_error($r)&&wp_remote_retrieve_response_code($r)>=500){$fs->put_contents($path,$old,FS_CHMOD_FILE);$back('ht_auto');}
  $back('ht');
 }
}
MPSEO_V53_Files::init();
