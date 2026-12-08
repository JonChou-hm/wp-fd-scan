<?php
if (!defined('ABSPATH')) exit;
class MPSEO_Health {
 const OPT='mpseo_health_report';
 static function init(){
  add_action('wp_ajax_mpseo_health_refresh',[__CLASS__,'ajax_refresh']);
  add_action('mpseo_daily_health_event',[__CLASS__,'refresh']);
  add_action('admin_notices',[__CLASS__,'notice']);
  add_action('admin_post_mpseo_hide_health_notice',[__CLASS__,'hide_notice']);
  self::sync_schedule();
 }
 static function sync_schedule(){
  $enabled=!class_exists('MPSEO_V39_Automations') || MPSEO_V39_Automations::enabled('daily_health');
  if(!$enabled){wp_clear_scheduled_hook('mpseo_daily_health_event');return;}
  if(!wp_next_scheduled('mpseo_daily_health_event'))wp_schedule_event(time()+HOUR_IN_SECONDS,'daily','mpseo_daily_health_event');
 }
 static function refresh(){
  global $wpdb; $issues=[]; $score=100;
  $posts=get_posts(['post_type'=>'any','post_status'=>'publish','posts_per_page'=>300,'fields'=>'ids']);
  $missing_title=$missing_desc=$missing_kw=$noindex=0;
  foreach($posts as $id){
   if(!get_post_meta($id,'_mpseo_title',true))$missing_title++;
   if(!get_post_meta($id,'_mpseo_desc',true))$missing_desc++;
   if(!get_post_meta($id,'_mpseo_kw',true))$missing_kw++;
   if(get_post_meta($id,'_mpseo_noindex',true))$noindex++;
  }
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
  $e404=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}mpseo_404");
  // Store raw check results; the text is built at display time in the viewer's language.
  $checks=[
   ['https',is_ssl(),0],
   ['permalinks',get_option('permalink_structure')!=='',0],
   ['title',$missing_title===0,$missing_title],
   ['desc',$missing_desc===0,$missing_desc],
   ['kw',$missing_kw===0,$missing_kw],
   ['noindex',$noindex===0,$noindex],
   ['e404',$e404===0,$e404],
  ];
  foreach($checks as $c){if(!$c[1]){$score-=10;$issues[]=['id'=>$c[0],'n'=>(int)$c[2]];}}
  $report=['score'=>max(0,$score),'issues'=>$issues,'posts'=>count($posts),'updated'=>current_time('mysql')]; update_option(self::OPT,$report,false); return $report;
 }
 static function ajax_refresh(){check_ajax_referer('mpseo','nonce');if(!MPSEO_Access::can(MPSEO_Access::CAP_AUDIT))wp_send_json_error(__('Permission denied', 'multipify-seo-boost'));wp_send_json_success(self::refresh());}
 static function report(){$r=get_option(self::OPT);if(!is_array($r)||!isset($r['issues'])||(isset($r['issues'][0])&&!isset($r['issues'][0]['id'])))return self::refresh();return $r;}
 /** Name and message of a stored issue, in the current language. */
 static function issue_text($i){
  $n=(int)($i['n']??0);
  switch($i['id']??''){
   case 'https': return [ 'HTTPS', __('The site should use HTTPS.', 'multipify-seo-boost') ];
   case 'permalinks': return [ __('Permalinks', 'multipify-seo-boost'), __('Enable readable permalinks.', 'multipify-seo-boost') ];
   /* translators: %d: number of items. */
   case 'title': return [ __('SEO title', 'multipify-seo-boost'), sprintf(__('Items without a custom SEO title: %d', 'multipify-seo-boost'),$n) ];
   /* translators: %d: number of items. */
   case 'desc': return [ __('Meta descriptions', 'multipify-seo-boost'), sprintf(__('Items without a meta description: %d', 'multipify-seo-boost'),$n) ];
   /* translators: %d: number of items. */
   case 'kw': return [ __('Target keywords', 'multipify-seo-boost'), sprintf(__('Items without a target keyword: %d', 'multipify-seo-boost'),$n) ];
   /* translators: %d: number of items. */
   case 'noindex': return [ __('Indexability', 'multipify-seo-boost'), sprintf(__('Items set to noindex: %d', 'multipify-seo-boost'),$n) ];
   /* translators: %d: number of 404 errors. */
   case 'e404': return [ __('404 errors', 'multipify-seo-boost'), sprintf(__('404 errors recorded: %d', 'multipify-seo-boost'),$n) ];
  }
  return [ (string)($i['name']??''), (string)($i['message']??'') ];
 }
 static function notice(){if(!current_user_can('manage_options'))return;
  // The plugin's own screens already show the health score; only nag elsewhere, and only on the WP dashboard.
  $screen=function_exists('get_current_screen')?get_current_screen():null;if(!$screen||$screen->id!=='dashboard')return;
  if(get_user_meta(get_current_user_id(),'mpseo_hide_health_notice',true)==='1')return;
  $r=get_option(self::OPT);if(!$r||$r['score']>=70)return;echo ('<div class="notice notice-warning"><p><b>' . esc_html__('Multipify SEO Boost:', 'multipify-seo-boost') . '</b> ' . esc_html__('SEO health score', 'multipify-seo-boost') . ' ').intval($r['score']).'/100. <a href="'.esc_url(admin_url('admin.php?page=mpseo-health')).'">' . esc_html__('See priorities', 'multipify-seo-boost') . '</a>. <a href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=mpseo_hide_health_notice'),'mpseo_hide_health_notice')).'">' . esc_html__('Do not show again', 'multipify-seo-boost') . '</a></p></div>';}
 static function hide_notice(){if(!current_user_can('manage_options'))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_hide_health_notice');update_user_meta(get_current_user_id(),'mpseo_hide_health_notice','1');wp_safe_redirect(admin_url());exit;}
 static function page(){ $r=self::report(); echo ('<div class="wrap mpseo"><h1>' . esc_html__('SEO health', 'multipify-seo-boost') . '</h1><div class="hero"><h2>' . esc_html__('Overall score:', 'multipify-seo-boost') . ' ').intval($r['score']).'/100</h2><p>' . esc_html__('Daily automatic checks of the main settings and local SEO signals.', 'multipify-seo-boost') . '</p><p><button class="button button-primary" id="mpseo-health-refresh">' . esc_html__('Recalculate', 'multipify-seo-boost') . '</button> <small>' . esc_html__('Last analysis:', 'multipify-seo-boost') . ' '.esc_html($r['updated']).'</small></p></div><div class="card"><h2>' . esc_html__('Priorities', 'multipify-seo-boost') . '</h2><div id="mpseo-health-list">'; if(!$r['issues']) echo ('<div class="mpseo-okbox">' . esc_html__('No priority issue detected.', 'multipify-seo-boost') . '</div>'); foreach($r['issues'] as $i){$t=self::issue_text($i);echo '<div class="mpseo-alert"><b>'.esc_html($t[0]).'</b> — '.esc_html($t[1]).'</div>';} echo '</div></div></div>'; 
  MPSEO_Inline_Assets::script('jQuery(function($){$(\'#mpseo-health-refresh\').on(\'click\',function(){var b=$(this);b.prop(\'disabled\',true).text(\''.esc_js(__('Analyzing…', 'multipify-seo-boost')).'\');$.post(MPSEO.ajax,{action:\'mpseo_health_refresh\',nonce:MPSEO.nonce},function(){location.reload();});});});');
  }
}
