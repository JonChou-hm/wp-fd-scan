<?php
if (!defined('ABSPATH')) exit;
/** V5.7 lifecycle and runtime consistency checks. */
class MPSEO_V57_Lifecycle {
 static function init(){ add_action('admin_post_mpseo_v57_selftest',[__CLASS__,'run']); }
 static function checks(){
  global $wpdb;
  $redirects=$wpdb->prefix.'mpseo_redirects'; $links=$wpdb->prefix.'mpseo_link_index';
  $checks=[];
  $checks[]=[__('DB/capabilities version', 'multipify-seo-boost'),get_option('mpseo_access_caps_version')===MPSEO_VERSION,__('Capabilities were synchronized for the current version.', 'multipify-seo-boost')];
  $checks[]=[__('Health cron', 'multipify-seo-boost'),wp_next_scheduled('mpseo_daily_health_event')!==false,__('The daily health check is scheduled.', 'multipify-seo-boost')];
  
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
  $checks[]=[__('Redirects table', 'multipify-seo-boost'),$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($redirects)))===$redirects,__('Redirects table available.', 'multipify-seo-boost')];
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
  $checks[]=[__('Link Assistant index', 'multipify-seo-boost'),$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($links)))===$links,__('Persistent link index available.', 'multipify-seo-boost')];
  $checks[]=[__('Rewrites', 'multipify-seo-boost'),get_option('mpseo_rewrite_version')===MPSEO_VERSION,__('SEO rules were migrated for the current version.', 'multipify-seo-boost')];
  return $checks;
 }
 static function run(){if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_v57_selftest');update_option('mpseo_v57_selftest',['time'=>time(),'checks'=>self::checks()],false);wp_safe_redirect(admin_url('admin.php?page=mpseo-diagnostics&v57_tested=1'));exit;}
 static function render(){if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))return;$checks=self::checks();$ok=count(array_filter($checks,function($c){return !empty($c[1]);}));$last=get_option('mpseo_v57_selftest',[]);echo ('<div class="card"><h2>' . esc_html__('V5.7 — Lifecycle', 'multipify-seo-boost') . '</h2><p>' . esc_html__('Activation/migration, cron, table and rewrite rule checks.', 'multipify-seo-boost') . '</p><p><strong>').intval($ok).'/'.count($checks).'</strong> ' . esc_html__('checks passed.', 'multipify-seo-boost') . ' <a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=mpseo_v57_selftest'),'mpseo_v57_selftest')).'">' . esc_html__('Run and remember', 'multipify-seo-boost') . '</a></p><table class="widefat striped"><thead><tr><th>' . esc_html__('Check', 'multipify-seo-boost') . '</th><th>' . esc_html__('Status', 'multipify-seo-boost') . '</th><th>' . esc_html__('Detail', 'multipify-seo-boost') . '</th></tr></thead><tbody>';foreach($checks as $c)echo '<tr><td>'.esc_html($c[0]).'</td><td>'.($c[1]?'✓':'⚠').'</td><td>'.esc_html($c[2]).'</td></tr>';echo '</tbody></table>';if(!empty($last['time']))echo ('<p>' . esc_html__('Last check:', 'multipify-seo-boost') . ' ').esc_html(wp_date(esc_html__('Y-m-d H:i', 'multipify-seo-boost'),(int)$last['time'])).'.</p>';echo '</div>';}
}
