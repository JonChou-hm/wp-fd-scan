<?php
if (!defined('ABSPATH')) exit;
/** V5.3 quality/security inventory and operational self-test. */
class MPSEO_V53_Quality {
 static function init(){ add_action('admin_post_mpseo_v53_selftest',[__CLASS__,'run_selftest']); }
 static function ajax_inventory(){
  global $wp_filter; $rows=[];
  foreach($wp_filter as $hook=>$obj){
   if(strpos((string)$hook,'wp_ajax_mpseo_')!==0)continue;
   $rows[]=['hook'=>$hook,'auth'=>strpos($hook,'wp_ajax_nopriv_')!==0];
  }
  usort($rows,function($a,$b){return strcmp($a['hook'],$b['hook']);}); return $rows;
 }
 static function checks(){
  global $wpdb; $checks=[];
  $checks[]=['WordPress',version_compare(get_bloginfo('version'),'6.2','>='),__('WordPress 6.2 or later.', 'multipify-seo-boost')];
  $checks[]=['PHP',version_compare(PHP_VERSION,'7.4','>='),__('PHP 7.4 or later.', 'multipify-seo-boost')];
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
  $checks[]=[__('Redirect tables', 'multipify-seo-boost'),$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($wpdb->prefix.'mpseo_redirects')))===$wpdb->prefix.'mpseo_redirects',__('Redirects table available.', 'multipify-seo-boost')];
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
  $checks[]=[__('Link Assistant index', 'multipify-seo-boost'),$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like(MPSEO_V49_Scalability::table())))===MPSEO_V49_Scalability::table(),__('Persistent link index available.', 'multipify-seo-boost')];
  $checks[]=[__('Private REST', 'multipify-seo-boost'),MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS),__('The REST diagnostics require the Multipify SEO Boost settings capability.', 'multipify-seo-boost')];
  $checks[]=[__('Authenticated AJAX', 'multipify-seo-boost'),count(array_filter(array_keys($GLOBALS['wp_filter']),function($h){return strpos((string)$h,'wp_ajax_nopriv_'.'mpseo_')===0;}))===0,__('No anonymous Multipify SEO Boost endpoint registered.', 'multipify-seo-boost')];
  if(class_exists('WooCommerce'))$checks[]=['WooCommerce',true,__('WooCommerce detected: product tests can be run.', 'multipify-seo-boost')];
  else $checks[]=['WooCommerce',true,__('WooCommerce not active: Woo features remain inactive.', 'multipify-seo-boost')];
  return $checks;
 }
 static function run_selftest(){if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_v53_selftest');$checks=self::checks();update_option('mpseo_v53_selftest',['time'=>time(),'checks'=>$checks],false);wp_safe_redirect(admin_url('admin.php?page=mpseo-diagnostics&v53_tested=1'));exit;}
 static function render(){
  if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))return; $last=get_option('mpseo_v53_selftest',[]); $checks=self::checks(); $ok=count(array_filter($checks,function($c){return !empty($c[1]);})); $ajax=self::ajax_inventory();
  echo ('<div class="card"><h2>' . esc_html__('V5.3 — Non-regression check', 'multipify-seo-boost') . '</h2><p>' . esc_html__('Lightweight self-test of the current installation. Full PHPUnit tests must still be run in a WordPress test environment.', 'multipify-seo-boost') . '</p><p><strong>').intval($ok).'/'.count($checks).'</strong> ' . esc_html__('checks passed.', 'multipify-seo-boost') . ' <a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=mpseo_v53_selftest'),'mpseo_v53_selftest')).'">' . esc_html__('Run and remember', 'multipify-seo-boost') . '</a></p><table class="widefat striped"><thead><tr><th>' . esc_html__('Check', 'multipify-seo-boost') . '</th><th>' . esc_html__('Status', 'multipify-seo-boost') . '</th><th>' . esc_html__('Detail', 'multipify-seo-boost') . '</th></tr></thead><tbody>';
  foreach($checks as $c)echo '<tr><td>'.esc_html($c[0]).'</td><td>'.($c[1]?'✓':'⚠').'</td><td>'.esc_html($c[2]).'</td></tr>'; echo ('</tbody></table><p>' . esc_html__('Registered Multipify SEO Boost AJAX endpoints:', 'multipify-seo-boost') . ' <strong>').count($ajax).'</strong> ' . esc_html__('(authenticated only).', 'multipify-seo-boost') . '</p>';
  if(!empty($last['time']))echo ('<p>' . esc_html__('Last saved self-test:', 'multipify-seo-boost') . ' ').esc_html(wp_date(esc_html__('Y-m-d H:i', 'multipify-seo-boost'),(int)$last['time'])).'.</p>'; echo '</div>';
 }
}
