<?php
if (!defined('ABSPATH')) exit;
/** Security hardening and runtime security diagnostics. */
class MPSEO_V52_Security {
 const EVENT_OPT='mpseo_security_events';
 static function init(){ add_action('admin_post_mpseo_security_clear',[__CLASS__,'clear_log']); }
 static function throttle($scope,$limit=10,$window=60){
  $uid=get_current_user_id(); if(!$uid)return new WP_Error('mpseo_auth',__('Authentication required.', 'multipify-seo-boost'));
  $key='mpseo_rl_'.md5($scope.'|'.$uid); $row=get_transient($key); if(!is_array($row))$row=['n'=>0,'start'=>time()];
  if(time()-(int)$row['start']>=$window)$row=['n'=>0,'start'=>time()]; $row['n']=(int)$row['n']+1; set_transient($key,$row,$window);
  if($row['n']>$limit){self::log('rate_limit',$scope);return new WP_Error('mpseo_rate_limit',__('Too many requests. Try again in a minute.', 'multipify-seo-boost'));} return true;
 }
 static function log($type,$message=''){ $rows=(array)get_option(self::EVENT_OPT,[]); $rows[]=['time'=>time(),'type'=>sanitize_key($type),'message'=>sanitize_text_field($message),'user'=>get_current_user_id()]; update_option(self::EVENT_OPT,array_slice($rows,-100),false); }
 static function clear_log(){if(!current_user_can('manage_options'))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_security_clear');delete_option(self::EVENT_OPT);wp_safe_redirect(admin_url('admin.php?page=mpseo-security'));exit;}
 static function checks(){
  $items=[];
  $items[]=[__('Site HTTPS', 'multipify-seo-boost'),is_ssl(),__('The back office and sensitive exchanges should use HTTPS.', 'multipify-seo-boost')];
  $items[]=[__('PHP error display', 'multipify-seo-boost'),!defined('WP_DEBUG_DISPLAY')||!WP_DEBUG_DISPLAY,__('WP_DEBUG_DISPLAY is on: avoid displaying errors in production.', 'multipify-seo-boost')];
  $items[]=[__('WordPress file editor', 'multipify-seo-boost'),defined('DISALLOW_FILE_EDIT')&&DISALLOW_FILE_EDIT,__('Recommended in production: define(\'DISALLOW_FILE_EDIT\', true).', 'multipify-seo-boost')];
  
  
  $items[]=[__('Deletion on uninstall', 'multipify-seo-boost'),MPSEO_Core::setting('delete_data_on_uninstall','0')!=='1',__('Data deletion is disabled by default, which avoids accidental loss.', 'multipify-seo-boost')];
  return $items;
 }
 static function page(){
  if(!current_user_can('manage_options'))return;
  $checks=self::checks(); $raw=(array)get_option(self::EVENT_OPT,[]); $events=array_reverse($raw);
  $ok=count(array_filter($checks,function($item){return !empty($item[1]);}));
  $total=count($checks); $needs=max(0,$total-$ok);
  echo '<div class="wrap mpseo mpseo-utility-page mpseo-v782-security">';
  echo ('<header class="mpseo-premium-hero"><span class="mpseo-premium-eyebrow">' . esc_html__('PROTECTION & LOG', 'multipify-seo-boost') . '</span><h1>' . esc_html__('Security center', 'multipify-seo-boost') . '</h1><p>' . esc_html__('Check the important settings and see plugin events from a single place.', 'multipify-seo-boost') . '</p></header>');
  echo '<div class="mpseo-v782-metrics">';
  foreach([[__('Passing checks', 'multipify-seo-boost'),$ok.'/'.$total,__('Site configuration', 'multipify-seo-boost')],[__('To check', 'multipify-seo-boost'),$needs,__('Settings that need your attention', 'multipify-seo-boost')],[__('Recorded events', 'multipify-seo-boost'),count($raw),__('100 events maximum', 'multipify-seo-boost')]] as $metric){
   echo '<div class="mpseo-v782-metric"><span>'.esc_html($metric[0]).'</span><strong>'.esc_html((string)$metric[1]).'</strong><small>'.esc_html($metric[2]).'</small></div>';
  }
  echo ('</div><section class="mpseo-v782-panel"><div class="mpseo-v782-heading"><div><h2>' . esc_html__('Configuration checks', 'multipify-seo-boost') . '</h2><p>' . esc_html__('These checks cover the configuration, not every vulnerability of the site.', 'multipify-seo-boost') . '</p></div><a class="button" href="').esc_url(admin_url('admin.php?page=mpseo-diagnostics')).'">' . esc_html__('Full diagnostics', 'multipify-seo-boost') . '</a></div>';
  echo '<div class="mpseo-v782-checks">';
  foreach($checks as $item){$pass=!empty($item[1]);echo '<div class="mpseo-v782-check"><span class="mpseo-v782-indicator '.($pass?'is-good':'is-warning').'">'.($pass?'✓':'!').'</span><div><strong>'.esc_html($item[0]).'</strong><p>'.esc_html($item[2]).'</p></div><span class="mpseo-v782-pill '.($pass?'is-good':'is-warning').'">'.($pass?esc_html__('Compliant', 'multipify-seo-boost'):esc_html__('To check', 'multipify-seo-boost')).'</span></div>';}
  echo '</div></section>';
  echo ('<section class="mpseo-v782-panel"><div class="mpseo-v782-heading"><div><h2>' . esc_html__('Security log', 'multipify-seo-boost') . '</h2><p>' . esc_html__('History of the plugin’s technical events. No API key or AI prompt content is intentionally logged here.', 'multipify-seo-boost') . '</p></div></div>');
  echo ('<div class="mpseo-v782-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__('Date', 'multipify-seo-boost') . '</th><th>' . esc_html__('Event', 'multipify-seo-boost') . '</th><th>' . esc_html__('Detail', 'multipify-seo-boost') . '</th><th>' . esc_html__('User', 'multipify-seo-boost') . '</th></tr></thead><tbody>');
  foreach(array_slice($events,0,100) as $event){
   if(!is_array($event))continue;
   $when=isset($event['time'])?absint($event['time']):0;
   echo '<tr><td>'.esc_html($when?wp_date(esc_html__('Y-m-d H:i', 'multipify-seo-boost'),$when):'—').'</td><td><strong>'.esc_html((string)($event['type']??'—')).'</strong></td><td>'.esc_html((string)($event['message']??'')).'</td><td>'.esc_html((string)absint($event['user']??0)).'</td></tr>';
  }
  if(!$events)echo ('<tr><td colspan="4" class="mpseo-v782-empty">' . esc_html__('No event recorded yet.', 'multipify-seo-boost') . '</td></tr>');
  echo '</tbody></table></div>';
  echo ('<div class="mpseo-v782-footer"><p>' . esc_html__('Clearing the log is permanent and does not change the SEO settings.', 'multipify-seo-boost') . '</p><form method="post" action="').esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="mpseo_security_clear">';
  wp_nonce_field('mpseo_security_clear');
  echo ('<button type="submit" class="button">' . esc_html__('Clear the log', 'multipify-seo-boost') . '</button></form></div></section>');
  echo ('<p class="mpseo-v782-disclaimer">' . esc_html__('This dashboard does not replace a WordPress security audit or a server monitoring tool.', 'multipify-seo-boost') . '</p></div>');
 }
}
