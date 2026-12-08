<?php
if (!defined('ABSPATH')) exit;
/** V6.0 - production-readiness checks and explicit endpoint policy. */
class MPSEO_V60_Production {
 static function init(){}
 static function endpoint_policy(){return [
  
  
  'mpseo_audit_start'=>MPSEO_Access::CAP_AUDIT,
  'mpseo_audit_url'=>MPSEO_Access::CAP_AUDIT,
  'mpseo_audit_links'=>MPSEO_Access::CAP_AUDIT,
  'mpseo_audit_bulk_fix'=>MPSEO_Access::CAP_EDIT,
  'mpseo_audit_fix_meta'=>MPSEO_Access::CAP_EDIT,
  'mpseo_content_scan'=>MPSEO_Access::CAP_EDIT,
  'mpseo_link_suggestions'=>MPSEO_Access::CAP_EDIT,
  'mpseo_links_rebuild'=>MPSEO_Access::CAP_AUDIT,
  'mpseo_media_fill_alt'=>MPSEO_Access::CAP_MANAGE,
  'mpseo_health_refresh'=>MPSEO_Access::CAP_AUDIT,
  'mpseo_v50_audit_start'=>MPSEO_Access::CAP_AUDIT,
  'mpseo_v50_audit_step'=>MPSEO_Access::CAP_AUDIT,
  'mpseo_v50_audit_status'=>MPSEO_Access::CAP_AUDIT,
  'mpseo_v50_audit_cancel'=>MPSEO_Access::CAP_AUDIT,
  
  
  'mpseo_setup_save'=>MPSEO_Access::CAP_SETTINGS,
  'mpseo_pagespeed'=>MPSEO_Access::CAP_MANAGE,
  'mpseo_stats_refresh'=>MPSEO_Access::CAP_MANAGE,
 ];}
 static function checks(){
  global $wpdb;
  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads a local file, not a remote URL.
  $root=MPSEO_DIR.'includes/';$all='';foreach(glob($root.'*.php') as $f)$all.=@file_get_contents($f)."\n";
  $ajax=[];foreach(array_keys($GLOBALS['wp_filter']??[]) as $hook)if(strpos((string)$hook,'wp_ajax_mpseo_')===0)$ajax[]=substr((string)$hook,8);
  $policy=self::endpoint_policy();$unmapped=array_values(array_diff($ajax,array_keys($policy)));
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
  $tables=[MPSEO_Redirects::table('redirects'),MPSEO_Redirects::table('404'),MPSEO_V49_Scalability::table()];$db=true;foreach($tables as $t){if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))!==$t)$db=false;}
  return [
   [__('PHP version', 'multipify-seo-boost'),version_compare(PHP_VERSION,'8.0','>='),'PHP '.PHP_VERSION.(' ' . __('(8.0 minimum required).', 'multipify-seo-boost'))],
   [__('Public AJAX', 'multipify-seo-boost'),strpos($all,'wp_ajax_nopriv_'.'mpseo_')===false,__('No anonymous Multipify SEO Boost AJAX endpoint expected.', 'multipify-seo-boost')],
   [__('Endpoint policy', 'multipify-seo-boost'),empty($unmapped),empty($unmapped)?__('Sensitive endpoints mapped.', 'multipify-seo-boost'):(__('To review:', 'multipify-seo-boost') . ' ').implode(', ',$unmapped)],
   [__('Dedicated capabilities', 'multipify-seo-boost'),strpos($all,'MPSEO_Access::CAP_AUDIT')!==false && strpos($all,'MPSEO_Access::CAP_AI')!==false,__('Sensitive operations use Multipify SEO Boost capabilities.', 'multipify-seo-boost')],
   [__('Critical tables', 'multipify-seo-boost'),$db,__('Redirect and Link Assistant tables present.', 'multipify-seo-boost')],
   [__('DB schema', 'multipify-seo-boost'),MPSEO_V59_Migrations::current()>=MPSEO_V59_Migrations::TARGET,__('Versioned migrations applied.', 'multipify-seo-boost')],
   [__('Supported PHP', 'multipify-seo-boost'),version_compare(PHP_VERSION,'7.4','>='),__('PHP 7.4+ required.', 'multipify-seo-boost')],
  ];
 }
 static function render(){if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))return;$c=self::checks();$ok=count(array_filter($c,function($x){return !empty($x[1]);}));echo ('<div class="card"><h2>' . esc_html__('V6.0 — Production readiness', 'multipify-seo-boost') . '</h2><p><strong>').intval($ok).'/'.count($c).'</strong> ' . esc_html__('runtime checks passed. This step hardens permissions and verifies critical components before going live.', 'multipify-seo-boost') . '</p><table class="widefat striped"><tbody>';foreach($c as $x)echo '<tr><td>'.esc_html($x[0]).'</td><td>'.($x[1]?'✓':'⚠').'</td><td>'.esc_html($x[2]).'</td></tr>';echo ('</tbody></table><p class="description">' . esc_html__('A green result does not replace an acceptance test on staging with the WordPress, WooCommerce, PHP, theme and plugin versions actually used.', 'multipify-seo-boost') . '</p></div>');}
}
