<?php
if (!defined('ABSPATH')) exit;
/**
 * Import from Yoast SEO, Rank Math, All in One SEO and SEOPress (+ redirects from Redirection and Rank Math).
 * - Titles/descriptions that are only variables stay dynamic (Multipify templates apply); custom ones are resolved
 *   to plain text, so no "%%title%%" ever reaches the page.
 * - Also imports focus keyword, noindex, canonical and Open Graph fields.
 * - Never overwrites a Multipify value; resumable by ID cursor; processes up to ~20 s per click.
 */
class MPSEO_Importers {
 const BATCH=200;
 const STATE='mpseo_import_state';
 const LOG='mpseo_import_log';
 const BUDGET=20;
 static function init(){add_action('admin_post_mpseo_import_seo',[__CLASS__,'run']);add_action('admin_post_mpseo_import_reset',[__CLASS__,'reset']);}
 static function sources(){return [
  'yoast'=>'Yoast SEO','rankmath'=>'Rank Math','aioseo'=>'All in One SEO','seopress'=>'SEOPress',
  'redirection'=>__('Redirects — Redirection plugin', 'multipify-seo-boost'),'rankmath_redirects'=>__('Redirects — Rank Math', 'multipify-seo-boost'),
 ];}
 /** Rough count of what each source holds, to preselect the right one. */
 static function detect(){
  global $wpdb;$out=[];
  $meta=['yoast'=>'_yoast_wpseo_%','rankmath'=>'rank_math_%','seopress'=>'_seopress_%'];
  foreach($meta as $k=>$like){
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off admin detection.
   $out[$k]=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT post_id) FROM %i WHERE meta_key LIKE %s',$wpdb->postmeta,$like));
  }
  foreach(['aioseo'=>'aioseo_posts','redirection'=>'redirection_items','rankmath_redirects'=>'rank_math_redirections'] as $k=>$t){
   $table=$wpdb->prefix.$t;
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off admin detection.
   $out[$k]=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table?(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',$table)):0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off admin detection.
  }
  return $out;
 }
 static function page(){
  if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));
  $state=get_option(self::STATE,[]);$log=(array)get_option(self::LOG,[]);$found=self::detect();
  arsort($found);$best=key($found);if(!$found[$best])$best='yoast';
  if(!empty($state['source']))$best=$state['source'];
  echo ('<div class="wrap mpseo mpseo-premium-page mpseo-import-premium"><header class="mpseo-premium-hero"><span class="mpseo-premium-eyebrow">' . esc_html__('DATA MIGRATION', 'multipify-seo-boost') . '</span><h1>' . esc_html__('Import your SEO', 'multipify-seo-boost') . '</h1><p>' . esc_html__('Recover titles, descriptions, keywords, noindex, canonicals, social data and redirects from your previous plugin, without ever overwriting values already saved in Multipify.', 'multipify-seo-boost') . '</p></header>');
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  if(isset($_GET['mpseo_import_done'])){$done=absint($_GET['mpseo_import_done']);$w=absint($_GET['mpseo_import_written']??0);$n=absint($_GET['mpseo_import_batch']??0);echo '<div class="notice notice-'.($done?'success':'info').' inline"><p>'.esc_html($done?((esc_html__('Import complete:', 'multipify-seo-boost') . ' ').$w.' '.__('field(s) written out of', 'multipify-seo-boost').' '.$n.' ' . esc_html__('item(s) scanned in this pass.', 'multipify-seo-boost')):((esc_html__('Pass complete:', 'multipify-seo-boost') . ' ').$n.' ' . esc_html__('item(s) scanned,', 'multipify-seo-boost') . ' '.$w.' '.__('field(s) written. Click “Continue” to proceed.', 'multipify-seo-boost'))).'</p></div>';} // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice values.
  echo ('<div class="card"><h2>' . esc_html__('Data detected on this site', 'multipify-seo-boost') . '</h2><ul class="mpseo-import-detect">');
  foreach(self::sources() as $k=>$label)echo '<li><strong>'.esc_html($label).'</strong> : '.($found[$k]?esc_html(number_format_i18n($found[$k]).' '.(strpos($k,'redirect')!==false?__('redirect(s)', 'multipify-seo-boost'):__('item(s)', 'multipify-seo-boost'))):'<span class="mpseo-muted">' . esc_html__('no data', 'multipify-seo-boost') . '</span>').'</li>';
  echo ('</ul></div><div class="card"><h2>' . esc_html__('Start the import', 'multipify-seo-boost') . '</h2><p>' . esc_html__('Run a dry run first: nothing is written and you see how many fields would be imported. The import processes up to 20 seconds per click and resumes where it stopped.', 'multipify-seo-boost') . '</p>');
  if(!empty($state['source']))echo ('<p><strong>' . esc_html__('Import in progress:', 'multipify-seo-boost') . '</strong> ').esc_html(self::sources()[$state['source']]??$state['source']).' — '.intval($state['written']??0).' '.esc_html__('field(s) written /', 'multipify-seo-boost').' '.intval($state['scanned']??0).' ' . esc_html__('item(s) scanned.', 'multipify-seo-boost') . '</p>';
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('mpseo_import_seo');
  echo '<input type="hidden" name="action" value="mpseo_import_seo"><p><select name="source">';
  foreach(self::sources() as $k=>$label)echo '<option value="'.esc_attr($k).'" '.selected($best,$k,false).'>'.esc_html($label.($found[$k]?' ('.number_format_i18n($found[$k]).')':'')).'</option>';
  echo ('</select> <label><input type="checkbox" name="dry_run" value="1"> ' . esc_html__('Dry run without writing', 'multipify-seo-boost') . '</label> <button class="button button-primary">').(!empty($state['source'])?esc_html__('Continue the import', 'multipify-seo-boost'):esc_html__('Start the import', 'multipify-seo-boost')).'</button></p></form>';
  if(!empty($state))echo '<p><a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=mpseo_import_reset'),'mpseo_import_reset')).'">' . esc_html__('Start over from the beginning', 'multipify-seo-boost') . '</a></p>';
  echo ('</div><div class="card"><h2>' . esc_html__('Recent log', 'multipify-seo-boost') . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__('Date', 'multipify-seo-boost') . '</th><th>' . esc_html__('Source', 'multipify-seo-boost') . '</th><th>' . esc_html__('Mode', 'multipify-seo-boost') . '</th><th>' . esc_html__('Scanned', 'multipify-seo-boost') . '</th><th>' . esc_html__('Written', 'multipify-seo-boost') . '</th><th>' . esc_html__('Status', 'multipify-seo-boost') . '</th></tr></thead><tbody>');
  if(!$log)echo ('<tr><td colspan="6">' . esc_html__('No import yet.', 'multipify-seo-boost') . '</td></tr>');
  foreach(array_slice(array_reverse($log),0,20) as $r)echo '<tr><td>'.esc_html(wp_date(esc_html__('Y-m-d H:i', 'multipify-seo-boost'),(int)$r['time'])).'</td><td>'.esc_html(self::sources()[$r['source']]??$r['source']).'</td><td>'.(!empty($r['dry'])?esc_html__('Dry run', 'multipify-seo-boost'):esc_html__('Import', 'multipify-seo-boost')).'</td><td>'.intval($r['scanned']).'</td><td>'.intval($r['written']).'</td><td>'.esc_html($r['status']).'</td></tr>';
  echo '</tbody></table></div></div>';
 }

 /* ---------- Variables ---------- */
 static function vars_for($post){
  $cats=get_the_category($post->ID);$cat=$cats?$cats[0]->name:'';
  $excerpt=$post->post_excerpt!==''?$post->post_excerpt:wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)),30,'…');
  return ['title'=>get_the_title($post),'site'=>get_bloginfo('name'),'tagline'=>get_bloginfo('description'),'sep'=>'–','excerpt'=>$excerpt,'category'=>$cat,'year'=>wp_date('Y'),'author'=>get_the_author_meta('display_name',$post->post_author),'date'=>get_the_date('',$post)];
 }
 /** Token tables per source: token => key in vars_for(), or '' to drop. */
 static function tokens($source){
  $common=['title'=>'title','sitename'=>'site','sitetitle'=>'site','sitedesc'=>'tagline','tagline'=>'tagline','sep'=>'sep','excerpt'=>'excerpt','excerpt_only'=>'excerpt','post_excerpt'=>'excerpt','category'=>'category','primary_category'=>'category','currentyear'=>'year','name'=>'author','post_author'=>'author','date'=>'date','post_title'=>'title','_category_title'=>'category','page'=>'','pagenumber'=>'','pagetotal'=>'','focuskw'=>'','focus_keyword'=>''];
  if($source==='aioseo')return ['post_title'=>'title','site_title'=>'site','blog_title'=>'site','separator_sa'=>'sep','post_excerpt'=>'excerpt','post_excerpt_only'=>'excerpt','categories'=>'category','category'=>'category','tagline'=>'tagline','site_description'=>'tagline','current_year'=>'year','author_name'=>'author','post_date'=>'date','page_number'=>'','description'=>'excerpt'];
  return $common;
 }
 /**
  * Returns '' when the value is only variables (keep Multipify's dynamic template), otherwise plain text.
  */
 static function resolve($value,$post,$source){
  $value=trim((string)$value);
  if($value==='')return '';
  $map=self::tokens($source);$vars=self::vars_for($post);
  $pattern=$source==='aioseo'?'/#([a-z_]+)/':($source==='yoast'||$source==='seopress'?'/%%([a-z_]+)%%/':'/%([a-z_]+)%/');
  $rest=trim(preg_replace('/[\s\-–—|•·:»›\/,.]+/u','',preg_replace($pattern,'',$value)));
  if($rest==='')return '';
  $out=preg_replace_callback($pattern,function($m)use($map,$vars){$k=$map[$m[1]]??'';return $k!==''?(string)($vars[$k]??''):'';},$value);
  return trim(preg_replace('/\s+/u',' ',preg_replace('/(\s*[–\-|]\s*){2,}/u',' – ',$out)),' –-|');
 }

 /* ---------- Writing ---------- */
 static function set($id,$key,$value,$dry,$type='text'){
  $value=is_string($value)?trim($value):$value;
  if($value===''||$value===null||get_post_meta($id,$key,true)!=='')return 0;
  if($type==='url'){$value=esc_url_raw($value,['http','https']);if(!$value)return 0;}
  elseif($type==='area')$value=sanitize_textarea_field($value);
  elseif($type==='flag')$value='1';
  else $value=sanitize_text_field($value);
  if($value==='')return 0;
  if(!$dry)update_post_meta($id,$key,$value);
  return 1;
 }
 static function put($id,$f,$dry){
  $w=0;
  $w+=self::set($id,MPSEO_Meta::T,$f['title']??'',$dry);
  $w+=self::set($id,MPSEO_Meta::D,$f['desc']??'',$dry,'area');
  $w+=self::set($id,MPSEO_Meta::K,$f['kw']??'',$dry);
  if(!empty($f['noindex'])&&get_post_meta($id,MPSEO_Meta::N,true)!=='1'){$w++;if(!$dry)update_post_meta($id,MPSEO_Meta::N,'1');}
  if(class_exists('MPSEO_Advanced_SEO'))$w+=self::set($id,MPSEO_Advanced_SEO::CAN,$f['canonical']??'',$dry,'url');
  if(class_exists('MPSEO_V41_Social')){
   $w+=self::set($id,MPSEO_V41_Social::OGT,$f['og_title']??'',$dry);
   $w+=self::set($id,MPSEO_V41_Social::OGD,$f['og_desc']??'',$dry,'area');
   $w+=self::set($id,MPSEO_V41_Social::OGI,$f['og_image']??'',$dry,'url');
  }
  return $w;
 }
 static function fields_from_meta($source,$post){
  $m=function($k)use($post){$v=get_post_meta($post->ID,$k,true);return is_string($v)?$v:'';};
  $r=function($v)use($post,$source){return self::resolve($v,$post,$source);};
  switch($source){
   case 'yoast':return ['title'=>$r($m('_yoast_wpseo_title')),'desc'=>$r($m('_yoast_wpseo_metadesc')),'kw'=>$m('_yoast_wpseo_focuskw'),'noindex'=>$m('_yoast_wpseo_meta-robots-noindex')==='1','canonical'=>$m('_yoast_wpseo_canonical'),'og_title'=>$r($m('_yoast_wpseo_opengraph-title')),'og_desc'=>$r($m('_yoast_wpseo_opengraph-description')),'og_image'=>$m('_yoast_wpseo_opengraph-image')];
   case 'rankmath':$robots=get_post_meta($post->ID,'rank_math_robots',true);$kw=explode(',',$m('rank_math_focus_keyword'));
    return ['title'=>$r($m('rank_math_title')),'desc'=>$r($m('rank_math_description')),'kw'=>trim($kw[0]),'noindex'=>is_array($robots)&&in_array('noindex',$robots,true),'canonical'=>$m('rank_math_canonical_url'),'og_title'=>$r($m('rank_math_facebook_title')),'og_desc'=>$r($m('rank_math_facebook_description')),'og_image'=>$m('rank_math_facebook_image')];
   case 'seopress':return ['title'=>$r($m('_seopress_titles_title')),'desc'=>$r($m('_seopress_titles_desc')),'kw'=>trim(explode(',',$m('_seopress_analysis_target_kw'))[0]),'noindex'=>$m('_seopress_robots_index')==='yes','canonical'=>$m('_seopress_robots_canonical'),'og_title'=>$r($m('_seopress_social_fb_title')),'og_desc'=>$r($m('_seopress_social_fb_desc')),'og_image'=>$m('_seopress_social_fb_img')];
  }
  return [];
 }
 static function state($source,$cursor,$scanned,$written,$dry,$done=false){
  $s=['source'=>$source,'cursor'=>$cursor,'scanned'=>$scanned,'written'=>$written,'dry'=>$dry?1:0,'updated'=>time(),'done'=>$done?1:0];
  if($done)delete_option(self::STATE);else update_option(self::STATE,$s,false);
  $log=(array)get_option(self::LOG,[]);
  $log[]=['time'=>time(),'source'=>$source,'dry'=>$dry?1:0,'scanned'=>$scanned,'written'=>$written,'status'=>$done?__('done', 'multipify-seo-boost'):__('to be continued', 'multipify-seo-boost')];
  if(count($log)>100)$log=array_slice($log,-100);
  update_option(self::LOG,$log,false);
  return $s;
 }
 /** One batch. Returns [seen, written, last cursor]. */
 static function batch($source,$cursor,$dry){
  global $wpdb;$seen=0;$written=0;$last=$cursor;
  if(in_array($source,['yoast','rankmath','seopress'],true)){
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- keyset pagination during a one-off migration.
   $ids=array_map('intval',$wpdb->get_col($wpdb->prepare("SELECT ID FROM %i WHERE ID > %d AND post_type NOT IN ('revision','nav_menu_item','attachment') ORDER BY ID ASC LIMIT %d",$wpdb->posts,$cursor,self::BATCH)));
   if($ids)_prime_post_caches($ids,false,true);
   foreach($ids as $id){$seen++;$last=$id;$p=get_post($id);if($p)$written+=self::put($id,self::fields_from_meta($source,$p),$dry);}
  }elseif($source==='aioseo'){
   $table=$wpdb->prefix.'aioseo_posts';
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off migration.
   if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table)return [0,0,$cursor];
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- keyset pagination during a one-off migration.
   $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE post_id > %d ORDER BY post_id ASC LIMIT %d',$table,$cursor,self::BATCH));
   foreach($rows as $row){
    $seen++;$last=max($last,(int)$row->post_id);$p=get_post((int)$row->post_id);if(!$p)continue;
    $kp=json_decode((string)($row->keyphrases??''),true);
    $written+=self::put($p->ID,[
     'title'=>self::resolve($row->title??'',$p,'aioseo'),'desc'=>self::resolve($row->description??'',$p,'aioseo'),
     'kw'=>is_array($kp)?(string)($kp['focus']['keyphrase']??''):'',
     'noindex'=>empty($row->robots_default)&&!empty($row->robots_noindex),'canonical'=>(string)($row->canonical_url??''),
     'og_title'=>self::resolve($row->og_title??'',$p,'aioseo'),'og_desc'=>self::resolve($row->og_description??'',$p,'aioseo'),'og_image'=>(string)($row->og_image_custom_url??''),
    ],$dry);
   }
  }elseif($source==='redirection'||$source==='rankmath_redirects'){
   return self::batch_redirects($source,$cursor,$dry);
  }
  return [$seen,$written,$last];
 }
 static function batch_redirects($source,$cursor,$dry){
  global $wpdb;$seen=0;$written=0;$last=$cursor;
  $table=$wpdb->prefix.($source==='redirection'?'redirection_items':'rank_math_redirections');
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off migration.
  if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table)return [0,0,$cursor];
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- keyset pagination during a one-off migration.
  $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d',$table,$cursor,self::BATCH));
  $rt=MPSEO_Redirects::table('redirects');
  foreach($rows as $row){
   $seen++;$last=(int)$row->id;$rules=[];
   if($source==='redirection'){
    if(($row->status??'enabled')!=='enabled'||($row->action_type??'url')!=='url'||($row->match_type??'url')!=='url')continue;
    $rules[]=[!empty($row->regex)?'regex':'exact',(string)$row->url,(string)$row->action_data,(int)$row->action_code];
   }else{
    if(($row->status??'active')!=='active')continue;
    $sources=maybe_unserialize($row->sources);
    foreach((array)$sources as $s){
     $pat=(string)($s['pattern']??'');if($pat==='')continue;$cmp=$s['comparison']??'exact';
     if($cmp==='exact')$rules[]=['exact','/'.ltrim($pat,'/'),(string)$row->url_to,(int)$row->header_code];
     elseif($cmp==='regex')$rules[]=['regex',$pat,(string)$row->url_to,(int)$row->header_code];
     elseif($cmp==='start')$rules[]=['regex','^/'.preg_quote(ltrim($pat,'/'),'~'),(string)$row->url_to,(int)$row->header_code];
     elseif($cmp==='end')$rules[]=['regex',preg_quote($pat,'~').'$',(string)$row->url_to,(int)$row->header_code];
     elseif($cmp==='contains')$rules[]=['regex',preg_quote($pat,'~'),(string)$row->url_to,(int)$row->header_code];
    }
   }
   foreach($rules as [$type,$src,$target,$code]){
    if(!in_array($code,[301,302,307,308],true))$code=301;
    $target=MPSEO_Redirects::valid_target($target);if(!$target)continue;
    if($type==='exact'){$src=MPSEO_Redirects::path_only($src);if(!$src||$src==='/')continue;}
    elseif(!MPSEO_Redirects::regex_ok($src))continue;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- duplicate check before insert during migration.
    if($wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE source=%s AND match_type=%s LIMIT 1',$rt,$src,$type)))continue;
    $written++;
    if(!$dry)$wpdb->insert($rt,['source'=>$src,'target'=>$target,'code'=>$code,'match_type'=>$type]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- plugin custom table.
   }
  }
  if(!$dry&&$written)MPSEO_Redirects::clear_rule_cache();
  return [$seen,$written,$last];
 }
 static function run(){
  if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));
  check_admin_referer('mpseo_import_seo');
  $source=isset($_POST['source'])&&is_string($_POST['source'])?sanitize_key(wp_unslash($_POST['source'])):'';
  $dry=isset($_POST['dry_run'])&&is_scalar($_POST['dry_run'])&&sanitize_text_field(wp_unslash((string)$_POST['dry_run']))==='1';
  if(!isset(self::sources()[$source]))wp_die(esc_html__('Unsupported source.', 'multipify-seo-boost'));
  $old=get_option(self::STATE,[]);
  $resume=!empty($old['source'])&&$old['source']===$source&&(bool)($old['dry']??0)===$dry;
  $cursor=$resume?absint($old['cursor']??0):0;$scanned=$resume?absint($old['scanned']??0):0;$total=$resume?absint($old['written']??0):0;
  $start=microtime(true);$seen_run=0;$written_run=0;$done=false;
  do{
   [$seen,$written,$cursor]=self::batch($source,$cursor,$dry);
   $seen_run+=$seen;$written_run+=$written;
   if($seen<self::BATCH){$done=true;break;}
  }while(microtime(true)-$start<self::BUDGET);
  self::state($source,$cursor,$scanned+$seen_run,$total+$written_run,$dry,$done);
  wp_safe_redirect(add_query_arg(['page'=>'mpseo-import','mpseo_import_done'=>$done?1:0,'mpseo_import_batch'=>$seen_run,'mpseo_import_written'=>$written_run],admin_url('admin.php')));
  exit;
 }
 static function reset(){if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_import_reset');delete_option(self::STATE);wp_safe_redirect(admin_url('admin.php?page=mpseo-import'));exit;}
}
