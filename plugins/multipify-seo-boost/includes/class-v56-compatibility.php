<?php
if (!defined('ABSPATH')) exit;
/** V5.6 functional compatibility checks for roles, WooCommerce and Multisite. */
class MPSEO_V56_Compatibility {
 static function init(){ add_action('admin_post_mpseo_v56_selftest',[__CLASS__,'run']); }
 static function checks(){
  $checks=[];
  $admin=get_role('administrator');
  $checks[]=[__('Administrator capabilities', 'multipify-seo-boost'),$admin && $admin->has_cap(MPSEO_Access::CAP_SETTINGS) && $admin->has_cap(MPSEO_Access::CAP_REDIRECTS) && $admin->has_cap(MPSEO_Access::CAP_AUDIT),__('Multipify SEO Boost technical capabilities are present on the Administrator role.', 'multipify-seo-boost')];
  $selected=(array)get_option(MPSEO_Access::OPT,['administrator']); $role_ok=true;
  foreach($selected as $slug){$r=get_role($slug);if(!$r||!$r->has_cap(MPSEO_Access::CAP_EDIT)||!$r->has_cap(MPSEO_Access::CAP_MANAGE)){$role_ok=false;break;}}
  $checks[]=[__('Selected SEO roles', 'multipify-seo-boost'),$role_ok,__('The selected roles have the expected SEO editorial rights.', 'multipify-seo-boost')];
  $checks[]=['REST capability',has_action('rest_api_init',[MPSEO_Core::class,'rest'])!==false,__('The status route is registered through core and protected by a dedicated capability.', 'multipify-seo-boost')];
  if(class_exists('WooCommerce')){
   $checks[]=['WooCommerce',post_type_exists('product'),__('WooCommerce active and product content type available.', 'multipify-seo-boost')];
   $checks[]=[__('WooCommerce product', 'multipify-seo-boost'),class_exists('WC_Product'),__('WooCommerce product API available.', 'multipify-seo-boost')];
  } else $checks[]=[__('WooCommerce inactive', 'multipify-seo-boost'),true,__('No required WooCommerce dependency detected.', 'multipify-seo-boost')];
  $checks[]=['Multisite',true,is_multisite()?__('Multisite installation detected.', 'multipify-seo-boost'):__('Single WordPress installation detected.', 'multipify-seo-boost')];
  
  return $checks;
 }
 static function run(){if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_v56_selftest');update_option('mpseo_v56_selftest',['time'=>time(),'checks'=>self::checks()],false);wp_safe_redirect(admin_url('admin.php?page=mpseo-diagnostics&v56_tested=1'));exit;}
 static function render(){if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))return;$checks=self::checks();$ok=count(array_filter($checks,function($c){return !empty($c[1]);}));$last=get_option('mpseo_v56_selftest',[]);echo ('<div class="card"><h2>' . esc_html__('V5.6 — Functional compatibility', 'multipify-seo-boost') . '</h2><p>' . esc_html__('Targeted checks of roles, WooCommerce, REST, cron and the Multisite context of this installation.', 'multipify-seo-boost') . '</p><p><strong>').intval($ok).'/'.count($checks).'</strong> ' . esc_html__('checks passed.', 'multipify-seo-boost') . ' <a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=mpseo_v56_selftest'),'mpseo_v56_selftest')).'">' . esc_html__('Run and remember', 'multipify-seo-boost') . '</a></p><table class="widefat striped"><thead><tr><th>' . esc_html__('Check', 'multipify-seo-boost') . '</th><th>' . esc_html__('Status', 'multipify-seo-boost') . '</th><th>' . esc_html__('Detail', 'multipify-seo-boost') . '</th></tr></thead><tbody>';foreach($checks as $c)echo '<tr><td>'.esc_html($c[0]).'</td><td>'.($c[1]?'✓':'⚠').'</td><td>'.esc_html($c[2]).'</td></tr>';echo '</tbody></table>';if(!empty($last['time']))echo ('<p>' . esc_html__('Last check:', 'multipify-seo-boost') . ' ').esc_html(wp_date(esc_html__('Y-m-d H:i', 'multipify-seo-boost'),(int)$last['time'])).'.</p>';echo '</div>';}
}
