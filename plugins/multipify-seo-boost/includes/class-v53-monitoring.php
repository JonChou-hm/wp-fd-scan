<?php
if (!defined('ABSPATH')) exit;
/**
 * V53 monitoring:
 * - Weekly / monthly SEO report by email (HTML).
 * - Daily SEO alerts by email and Slack (each problem is reported once until it is solved).
 * - SEO tests in Tools › Site Health.
 * - Noindex badge in the admin bar.
 * - WordPress Abilities API (WordPress 6.9+): read SEO data and health, update SEO title / description.
 */
final class MPSEO_V53_Monitoring {
 const STATE='mpseo_v53_alert_state',LAST='mpseo_v53_report_last';
 static function init(){
  add_action('init',[__CLASS__,'schedule'],30);
  add_action('mpseo_v53_daily',[__CLASS__,'daily']);
  add_action('admin_post_mpseo_v53_test_report',[__CLASS__,'test_report']);
  add_filter('site_status_tests',[__CLASS__,'site_health']);
  add_action('admin_bar_menu',[__CLASS__,'noindex_badge'],95);
  add_action('wp_abilities_api_categories_init',[__CLASS__,'ability_category']);
  add_action('wp_abilities_api_init',[__CLASS__,'abilities']);
  add_action('mpseo_settings_section_after',[__CLASS__,'test_button']);
 }
 static function on($k){return !class_exists('MPSEO_V52_Options')||MPSEO_V52_Options::on($k);}
 static function get($k){return class_exists('MPSEO_V52_Options')?MPSEO_V52_Options::get($k):'';}
 static function schedule(){if(!wp_next_scheduled('mpseo_v53_daily'))wp_schedule_event(strtotime('tomorrow 07:00')?:time()+DAY_IN_SECONDS,'daily','mpseo_v53_daily');}
 static function recipients(){$r=trim((string)self::get('report_recipients'));$list=$r!==''?array_map('trim',explode(',',$r)):[get_option('admin_email')];return array_values(array_filter($list,'is_email'));}

 /* ===================== Data ===================== */
 static function snapshot(){
  $health=class_exists('MPSEO_Health')?MPSEO_Health::refresh():[];
  $issues=[];foreach((array)($health['issues']??[]) as $i){if(is_array($i)&&class_exists('MPSEO_Health')){$t=MPSEO_Health::issue_text($i);$issues[]=$t[0].' — '.$t[1];}}
  global $wpdb;$t404=$wpdb->prefix.'mpseo_404';$new404=0;$top404=[];
  // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the plugin's own log table for a report.
  if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t404))===$t404){
   $new404=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE last_seen >= %s',$t404,gmdate('Y-m-d H:i:s',time()-DAY_IN_SECONDS)));
   $top404=$wpdb->get_results($wpdb->prepare('SELECT url,hits FROM %i ORDER BY hits DESC LIMIT 5',$t404),ARRAY_A)?:[];
  }
  // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
  $gsc=get_option('mpseo_gsc_cache',[]);$g=$gsc['summary']['rows'][0]??null;
  return ['score'=>(int)($health['score']??0),'issues'=>$issues,'new404'=>$new404,'top404'=>$top404,'gsc'=>$g,
   'posts'=>(int)(wp_count_posts('post')->publish??0)+(int)(wp_count_posts('page')->publish??0)];
 }

 /* ===================== Report ===================== */
 static function report_html($s){
  $row=function($l,$v){return '<tr><td style="padding:8px 12px;border-bottom:1px solid #eef0f6;color:#475569">'.esc_html($l).'</td><td style="padding:8px 12px;border-bottom:1px solid #eef0f6;font-weight:700;text-align:right">'.esc_html((string)$v).'</td></tr>';};
  $color=$s['score']>=80?'#16a34a':($s['score']>=50?'#d97706':'#dc2626');
  $o='<div style="font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;background:#f4f5fb;padding:24px"><div style="max-width:600px;margin:auto;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #e5e7f2">';
  $o.='<div style="background:linear-gradient(120deg,#2f80ff,#8b5cf6);color:#fff;padding:24px 28px"><div style="font-size:12px;letter-spacing:.12em;text-transform:uppercase;opacity:.85">Multipify SEO Boost</div><div style="font-size:22px;font-weight:800;margin-top:6px">'.esc_html__('Your SEO report','multipify-seo-boost').'</div><div style="opacity:.9;margin-top:4px">'.esc_html(get_bloginfo('name').' — '.wp_date(get_option('date_format'))).'</div></div>';
  $o.='<div style="padding:24px 28px"><div style="display:flex;align-items:center;gap:16px"><div style="font-size:40px;font-weight:800;color:'.$color.'">'.intval($s['score']).'<span style="font-size:18px;color:#94a3b8">/100</span></div><div style="color:#475569">'.esc_html__('SEO health score','multipify-seo-boost').'</div></div>';
  $o.='<table style="width:100%;border-collapse:collapse;margin-top:16px">'.$row(__('Published pages and posts','multipify-seo-boost'),$s['posts']).$row(__('Points to check','multipify-seo-boost'),count($s['issues'])).$row(__('New 404 errors (24 h)','multipify-seo-boost'),$s['new404']);
  if($s['gsc'])$o.=$row(__('Google clicks (28 days)','multipify-seo-boost'),number_format_i18n((float)($s['gsc']['clicks']??0))).$row(__('Google impressions (28 days)','multipify-seo-boost'),number_format_i18n((float)($s['gsc']['impressions']??0))).$row(__('Average position','multipify-seo-boost'),number_format_i18n((float)($s['gsc']['position']??0),1));
  $o.='</table>';
  if($s['issues']){$o.='<h3 style="margin:22px 0 8px;font-size:15px">'.esc_html__('To check first','multipify-seo-boost').'</h3><ul style="margin:0;padding-left:18px;color:#334155">';foreach(array_slice($s['issues'],0,6) as $i)$o.='<li style="margin:4px 0">'.esc_html($i).'</li>';$o.='</ul>';}
  if($s['top404']){$o.='<h3 style="margin:22px 0 8px;font-size:15px">'.esc_html__('Most visited missing pages','multipify-seo-boost').'</h3><ul style="margin:0;padding-left:18px;color:#334155">';foreach($s['top404'] as $r)$o.='<li style="margin:4px 0"><code>'.esc_html($r['url']).'</code> — '.intval($r['hits']).'</li>';$o.='</ul>';}
  $o.='<p style="margin-top:24px"><a href="'.esc_url(admin_url('admin.php?page=mpseo-dashboard')).'" style="display:inline-block;background:#4f46e5;color:#fff;text-decoration:none;padding:12px 20px;border-radius:10px;font-weight:700">'.esc_html__('Open the SEO dashboard','multipify-seo-boost').'</a></p></div></div>';
  $o.='<p style="text-align:center;color:#94a3b8;font-size:12px;margin-top:14px">'.esc_html__('You receive this email because SEO reports are enabled in Multipify SEO Boost › Settings › Reports & alerts.','multipify-seo-boost').'</p></div>';
  return $o;
 }
 static function send_report(){
  $to=self::recipients();if(!$to)return false;
  $html=self::report_html(self::snapshot());
  /* translators: %s: site name. */
  $subject=sprintf(__('SEO report — %s','multipify-seo-boost'),wp_specialchars_decode(get_bloginfo('name'),ENT_QUOTES));
  $ok=wp_mail($to,$subject,$html,['Content-Type: text/html; charset=UTF-8']);
  if($ok)update_option(self::LAST,time(),false);
  return $ok;
 }
 static function test_report(){
  if(!current_user_can('manage_options'))wp_die(esc_html__('Access denied','multipify-seo-boost'));
  check_admin_referer('mpseo_v53_test_report');
  $ok=self::send_report();
  wp_safe_redirect(add_query_arg(['page'=>'mpseo-settings','section'=>'reports','mpseo_report'=>$ok?'sent':'failed'],admin_url('admin.php')));exit;
 }
 static function test_button($section){
  if($section!=='reports'||!current_user_can('manage_options'))return;
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
  $flag=isset($_GET['mpseo_report'])?sanitize_key(wp_unslash($_GET['mpseo_report'])):'';
  if($flag==='sent')echo '<div class="notice notice-success inline"><p>'.esc_html__('Test report sent.','multipify-seo-boost').'</p></div>';
  if($flag==='failed')echo '<div class="notice notice-error inline"><p>'.esc_html__('The email could not be sent. Check the email configuration of your site (SMTP).','multipify-seo-boost').'</p></div>';
  echo '<p><a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=mpseo_v53_test_report'),'mpseo_v53_test_report')).'">'.esc_html__('Send a test report now','multipify-seo-boost').'</a></p>';
 }

 /* ===================== Daily: report + alerts ===================== */
 static function daily(){
  if(self::on('report_enabled')){
   $last=(int)get_option(self::LAST,0);$every=self::get('report_frequency')==='monthly'?30:7;
   if(time()-$last>=($every*DAY_IN_SECONDS)-HOUR_IN_SECONDS)self::send_report();
  }
  if(self::on('alerts_enabled'))self::check_alerts();
 }
 /** Current problems: id => message. */
 static function problems(){
  $p=[];
  if(self::on('alert_visibility')&&!get_option('blog_public'))$p['visibility']=__('Your site asks search engines not to index it (Settings › Reading › “Discourage search engines”).','multipify-seo-boost');
  $s=self::snapshot();$state=(array)get_option(self::STATE,[]);
  if(self::on('alert_score_drop')&&isset($state['score'])&&$s['score']<=(int)$state['score']-10)
   /* translators: 1: previous score, 2: current score. */
   $p['score']=sprintf(__('The SEO health score dropped from %1$d to %2$d.','multipify-seo-boost'),(int)$state['score'],$s['score']);
  /* translators: %d: number of 404 errors. */
  if(self::on('alert_404_spike')&&$s['new404']>50)$p['404']=sprintf(__('%d new not-found pages (404) in the last 24 hours.','multipify-seo-boost'),$s['new404']);
  if(self::on('alert_sitemap')){
   $url=class_exists('MPSEO_Sitemaps')&&MPSEO_Sitemaps::enabled()?home_url('/seo-sitemap.xml'):home_url('/wp-sitemap.xml');
   $r=wp_safe_remote_get($url,['timeout'=>15,'redirection'=>3]);
   /* translators: %s: sitemap URL. */
   if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200||stripos((string)wp_remote_retrieve_body($r),'<?xml')===false)$p['sitemap']=sprintf(__('The XML sitemap does not respond correctly: %s','multipify-seo-boost'),$url);
  }
  return [$p,$s['score']];
 }
 static function check_alerts(){
  list($problems,$score)=self::problems();
  $state=(array)get_option(self::STATE,[]);$sent=(array)($state['sent']??[]);
  $new=array_diff_key($problems,$sent);
  if($new)self::notify($new);
  update_option(self::STATE,['score'=>$score,'sent'=>array_intersect_key($sent+$new,$problems),'checked'=>time()],false);
  return $new;
 }
 static function notify($messages){
  $site=wp_specialchars_decode(get_bloginfo('name'),ENT_QUOTES);
  /* translators: %s: site name. */
  $title=sprintf(__('SEO alert — %s','multipify-seo-boost'),$site);
  if(self::on('alerts_email')&&($to=self::recipients())){
   $body='<div style="font-family:Arial,sans-serif"><h2 style="color:#b91c1c">'.esc_html($title).'</h2><ul>';foreach($messages as $m)$body.='<li style="margin:6px 0">'.esc_html($m).'</li>';
   $body.='</ul><p><a href="'.esc_url(admin_url('admin.php?page=mpseo-dashboard')).'">'.esc_html__('Open the SEO dashboard','multipify-seo-boost').'</a></p></div>';
   wp_mail($to,$title,$body,['Content-Type: text/html; charset=UTF-8']);
  }
  $hook=(string)self::get('alerts_slack');
  if($hook!==''){
   $text='*'.$title."*\n• ".implode("\n• ",$messages)."\n<".admin_url('admin.php?page=mpseo-dashboard').'|'.__('Open the SEO dashboard','multipify-seo-boost').'>';
   if(wp_http_validate_url($hook)&&strtolower((string)wp_parse_url($hook,PHP_URL_SCHEME))==='https')wp_safe_remote_post($hook,['timeout'=>10,'redirection'=>0,'headers'=>['Content-Type'=>'application/json'],'body'=>wp_json_encode(['text'=>$text])]);
  }
 }

 /* ===================== Site Health ===================== */
 static function site_health($tests){
  if(!self::on('site_health_tests'))return $tests;
  $tests['direct']['mpseo_visibility']=['label'=>__('Search engine visibility','multipify-seo-boost'),'test'=>[__CLASS__,'test_visibility']];
  $tests['direct']['mpseo_sitemap']=['label'=>__('XML sitemap','multipify-seo-boost'),'test'=>[__CLASS__,'test_sitemap']];
  $tests['direct']['mpseo_permalinks']=['label'=>__('SEO-friendly permalinks','multipify-seo-boost'),'test'=>[__CLASS__,'test_permalinks']];
  $tests['direct']['mpseo_conflicts']=['label'=>__('Only one SEO plugin','multipify-seo-boost'),'test'=>[__CLASS__,'test_conflicts']];
  $tests['direct']['mpseo_health']=['label'=>__('Multipify SEO health score','multipify-seo-boost'),'test'=>[__CLASS__,'test_score']];
  return $tests;
 }
 static function result($id,$ok,$label,$desc,$link='',$recommended=false){
  return ['label'=>$label,'status'=>$ok?'good':($recommended?'recommended':'critical'),'badge'=>['label'=>'SEO','color'=>$ok?'blue':'red'],'description'=>'<p>'.esc_html($desc).'</p>','actions'=>$link?'<p><a href="'.esc_url($link).'">'.esc_html__('Open in Multipify SEO','multipify-seo-boost').'</a></p>':'','test'=>$id];
 }
 static function test_visibility(){$ok=(bool)get_option('blog_public');return self::result('mpseo_visibility',$ok,$ok?__('Search engines can index your site','multipify-seo-boost'):__('Your site is hidden from search engines','multipify-seo-boost'),$ok?__('Search engines are allowed to index your content.','multipify-seo-boost'):__('Uncheck “Discourage search engines from indexing this site” in Settings › Reading.','multipify-seo-boost'),$ok?'':admin_url('options-reading.php'));}
 static function test_sitemap(){
  $mode=class_exists('MPSEO_Sitemaps')?MPSEO_Sitemaps::config()['mode']:'wordpress';$ok=$mode!=='off';
  return self::result('mpseo_sitemap',$ok,$ok?__('An XML sitemap is published','multipify-seo-boost'):__('No XML sitemap is published','multipify-seo-boost'),$ok?__('Search engines can find all your pages through the sitemap.','multipify-seo-boost'):__('Enable the WordPress or Multipify sitemap so Google finds all your pages.','multipify-seo-boost'),admin_url('admin.php?page=mpseo-indexing'),true);
 }
 static function test_permalinks(){$ok=(string)get_option('permalink_structure')!=='';return self::result('mpseo_permalinks',$ok,$ok?__('Your URLs are readable','multipify-seo-boost'):__('Your URLs use ?p=123','multipify-seo-boost'),$ok?__('Readable permalinks help visitors and search engines.','multipify-seo-boost'):__('Choose a readable structure such as “Post name” in Settings › Permalinks.','multipify-seo-boost'),$ok?'':admin_url('options-permalink.php'),true);}
 static function test_conflicts(){
  $known=['wordpress-seo/wp-seo.php'=>'Yoast SEO','seo-by-rank-math/rank-math.php'=>'Rank Math','all-in-one-seo-pack/all_in_one_seo_pack.php'=>'All in One SEO','wp-seopress/seopress.php'=>'SEOPress','autodescription/autodescription.php'=>'The SEO Framework'];
  $active=(array)get_option('active_plugins',[]);$found=[];foreach($known as $f=>$n){if(in_array($f,$active,true))$found[]=$n;}
  $ok=!$found;
  /* translators: %s: plugin names. */
  return self::result('mpseo_conflicts',$ok,$ok?__('No other SEO plugin is active','multipify-seo-boost'):__('Several SEO plugins are active','multipify-seo-boost'),$ok?__('Your titles, descriptions and structured data are output only once.','multipify-seo-boost'):sprintf(__('Deactivate %s to avoid duplicate titles, descriptions and structured data.','multipify-seo-boost'),implode(', ',$found)),$ok?'':admin_url('plugins.php'),true);
 }
 static function test_score(){
  $r=class_exists('MPSEO_Health')?MPSEO_Health::report():[];$score=(int)($r['score']??0);$ok=$score>=70;
  /* translators: %d: score out of 100. */
  return self::result('mpseo_health',$ok,sprintf(__('SEO health score: %d/100','multipify-seo-boost'),$score),$ok?__('Your main SEO settings are in good shape.','multipify-seo-boost'):__('Several SEO points need attention: open the priorities to fix them.','multipify-seo-boost'),admin_url('admin.php?page=mpseo-priorities'),true);
 }

 /* ===================== Admin bar noindex badge ===================== */
 static function noindex_badge($bar){
  if(is_admin()||!self::on('admin_bar_noindex')||!is_admin_bar_showing()||!current_user_can('edit_posts'))return;
  $robots=apply_filters('wp_robots',[]); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, read only.
  $hidden=!get_option('blog_public')||!empty($robots['noindex']);
  if(!$hidden)return;
  $title='<span style="display:inline-block;padding:0 8px;border-radius:9px;background:#dc2626;color:#fff;font-weight:700;font-size:11px;line-height:20px">NOINDEX</span>';
  $bar->add_node(['id'=>'mpseo-noindex','title'=>$title,'href'=>is_singular()&&current_user_can('edit_post',get_queried_object_id())?get_edit_post_link(get_queried_object_id()):admin_url('admin.php?page=mpseo-technical'),'meta'=>['title'=>!get_option('blog_public')?__('The whole site is hidden from search engines (Settings › Reading).','multipify-seo-boost'):__('This page is hidden from search engines (noindex).','multipify-seo-boost')]]);
 }

 /* ===================== Abilities API (WordPress 6.9+) ===================== */
 static function ability_category(){
  if(function_exists('wp_register_ability_category'))wp_register_ability_category('multipify-seo',['label'=>'Multipify SEO','description'=>__('SEO data and actions of Multipify SEO Boost.','multipify-seo-boost')]);
 }
 static function abilities(){
  if(!function_exists('wp_register_ability'))return;
  $can_manage=function(){return current_user_can('manage_options');};
  wp_register_ability('multipify-seo/get-health',['label'=>__('Get the SEO health report','multipify-seo-boost'),'description'=>__('Returns the SEO health score and the points to check.','multipify-seo-boost'),'category'=>'multipify-seo',
   'output_schema'=>['type'=>'object'],'execute_callback'=>function(){$s=self::snapshot();return ['score'=>$s['score'],'issues'=>$s['issues'],'new_404'=>$s['new404']];},'permission_callback'=>$can_manage,'meta'=>['annotations'=>['readonly'=>true]]]);
  wp_register_ability('multipify-seo/get-post-seo',['label'=>__('Get the SEO data of a content','multipify-seo-boost'),'description'=>__('SEO title, meta description, focus keyword and score of a post, page or product.','multipify-seo-boost'),'category'=>'multipify-seo',
   'input_schema'=>['type'=>'object','properties'=>['post_id'=>['type'=>'integer','minimum'=>1]],'required'=>['post_id']],'output_schema'=>['type'=>'object'],
   'execute_callback'=>function($in){$id=(int)($in['post_id']??0);$p=get_post($id);if(!$p)return new WP_Error('not_found',__('Content not found.','multipify-seo-boost'));return ['post_id'=>$id,'title'=>(string)get_post_meta($id,MPSEO_Meta::T,true),'description'=>(string)get_post_meta($id,MPSEO_Meta::D,true),'keyword'=>(string)get_post_meta($id,MPSEO_Meta::K,true),'score'=>class_exists('MPSEO_V763_Score_Index')?(int)get_post_meta($id,MPSEO_V763_Score_Index::KEY,true):null,'url'=>get_permalink($p)];},
   'permission_callback'=>function($in){return current_user_can('edit_post',(int)($in['post_id']??0));},'meta'=>['annotations'=>['readonly'=>true]]]);
  wp_register_ability('multipify-seo/update-post-seo',['label'=>__('Update the SEO title and description','multipify-seo-boost'),'description'=>__('Saves a new SEO title and/or meta description for a content.','multipify-seo-boost'),'category'=>'multipify-seo',
   'input_schema'=>['type'=>'object','properties'=>['post_id'=>['type'=>'integer','minimum'=>1],'title'=>['type'=>'string','maxLength'=>120],'description'=>['type'=>'string','maxLength'=>320]],'required'=>['post_id']],'output_schema'=>['type'=>'object'],
   'execute_callback'=>function($in){$id=(int)$in['post_id'];if(!get_post($id))return new WP_Error('not_found',__('Content not found.','multipify-seo-boost'));if(isset($in['title']))update_post_meta($id,MPSEO_Meta::T,sanitize_text_field((string)$in['title']));if(isset($in['description']))update_post_meta($id,MPSEO_Meta::D,sanitize_textarea_field((string)$in['description']));return ['updated'=>true,'post_id'=>$id];},
   'permission_callback'=>function($in){return current_user_can('edit_post',(int)($in['post_id']??0));},'meta'=>['annotations'=>['destructive'=>false]]]);
 }
}
MPSEO_V53_Monitoring::init();
