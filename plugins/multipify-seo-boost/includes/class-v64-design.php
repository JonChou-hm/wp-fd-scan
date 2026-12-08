<?php
if (!defined('ABSPATH')) exit;
/** V6.4 - shared application chrome and dashboard design system. */
class MPSEO_V64_Design {
 static function init(){add_filter('admin_body_class',[__CLASS__,'body_class']);add_action('admin_notices',[__CLASS__,'global_nav'],1);}
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
 static function is_mpseo(){return is_admin() && isset($_GET['page']) && strpos(sanitize_key(wp_unslash(is_string($_GET['page']) ? $_GET['page'] : '')),'mpseo-')===0;}
 static function body_class($classes){return self::is_mpseo()?$classes.' mpseo-admin-app':$classes;}
 static function nav_items(){return [
  ['mpseo-dashboard',__('Home', 'multipify-seo-boost'),'dashicons-dashboard'],['mpseo-bulk',__('Content', 'multipify-seo-boost'),'dashicons-admin-page'],['mpseo-audit',__('Audit', 'multipify-seo-boost'),'dashicons-search'],['mpseo-statistics',__('Statistics', 'multipify-seo-boost'),'dashicons-chart-line'],['mpseo-redirects',__('Redirects', 'multipify-seo-boost'),'dashicons-randomize'],['mpseo-settings',__('Settings', 'multipify-seo-boost'),'dashicons-admin-generic']
 ];}
 static function groups(){return [
  __('Content', 'multipify-seo-boost')=>[['mpseo-bulk',__('Bulk editor', 'multipify-seo-boost')],['mpseo-links',__('Internal links', 'multipify-seo-boost')],['mpseo-media',__('Media', 'multipify-seo-boost')],['mpseo-content-decay',__('To refresh', 'multipify-seo-boost')],['mpseo-revisions',__('SEO revisions', 'multipify-seo-boost')],['mpseo-templates',__('SEO templates', 'multipify-seo-boost')],],
  __('Analysis', 'multipify-seo-boost')=>[['mpseo-audit',__('SEO audit', 'multipify-seo-boost')],['mpseo-health',__('SEO health', 'multipify-seo-boost')],['mpseo-pagespeed','PageSpeed'],['mpseo-performance',__('Opportunities', 'multipify-seo-boost')],['mpseo-statistics',__('Statistics', 'multipify-seo-boost')]],
  __('Technical SEO', 'multipify-seo-boost')=>[['mpseo-redirects',__('Redirects & 404', 'multipify-seo-boost')],['mpseo-automations',__('Automations', 'multipify-seo-boost')],['mpseo-indexing',__('Indexing & robots', 'multipify-seo-boost')],['mpseo-indexing-inspector',__('Indexing control', 'multipify-seo-boost')],['mpseo-technical',__('Technical SEO', 'multipify-seo-boost')],['mpseo-schema-archives',__('Schema & archives', 'multipify-seo-boost')],['mpseo-schema-graph',__('Schema graph', 'multipify-seo-boost')]],
  __('Configuration', 'multipify-seo-boost')=>[['mpseo-settings',__('General settings', 'multipify-seo-boost')],['mpseo-setup',__('Setup wizard', 'multipify-seo-boost')],['mpseo-connections',__('Connections', 'multipify-seo-boost')],['mpseo-local',__('Local SEO', 'multipify-seo-boost')],['mpseo-import',__('SEO import', 'multipify-seo-boost')],['mpseo-tools',__('SEO tools', 'multipify-seo-boost')],['mpseo-access',__('Access & permissions', 'multipify-seo-boost')],['mpseo-security',__('Security', 'multipify-seo-boost')],['mpseo-diagnostics',__('Diagnostics', 'multipify-seo-boost')],['mpseo-features',__('Modules', 'multipify-seo-boost')],['mpseo-notifications',__('Notifications', 'multipify-seo-boost')]]
 ];}
 static function global_nav(){
  if(!self::is_mpseo())return;
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $current=sanitize_key(wp_unslash(isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : ''));
  echo '<div class="mpseo-global-nav"><a class="mpseo-global-brand" href="'.esc_url(admin_url('admin.php?page=mpseo-dashboard')).'"><span class="mpseo-brand-mark">S</span><span><b>Multipify SEO Boost</b><small>PRO</small></span></a><nav aria-label="' . esc_attr__('Multipify SEO Boost main navigation', 'multipify-seo-boost') . '">';
  foreach(self::nav_items() as $i){
   if(!current_user_can(self::capability_for($i[0])))continue;
   $active=$current===$i[0]?' is-active':'';
   echo '<a class="'.esc_attr($active).'" href="'.esc_url(admin_url('admin.php?page='.$i[0])).'"><span class="dashicons '.esc_attr($i[2]).'"></span>'.esc_html($i[1]).'</a>';
  }
  echo ('</nav></div><div class="mpseo-tool-finder"><label for="mpseo-tool-search">' . esc_html__('Find a tool', 'multipify-seo-boost') . '</label><input type="search" id="mpseo-tool-search" placeholder="' . esc_attr__('Search: media, links, indexing…', 'multipify-seo-boost') . '" autocomplete="off" aria-controls="mpseo-tool-results"><div id="mpseo-tool-results" role="status" aria-live="polite"></div></div><div class="mpseo-section-navigation" aria-label="' . esc_attr__('Multipify SEO Boost tools', 'multipify-seo-boost') . '">');
  $visible_groups=[];
  foreach(self::groups() as $group=>$items){
   $permitted=[];$active=false;
   foreach($items as $i){if(!current_user_can(self::capability_for($i[0])))continue;$permitted[]=$i;if($current===$i[0])$active=true;}
   if($permitted)$visible_groups[]=[$group,$permitted,$active];
  }
  foreach($visible_groups as $entry){
   list($group,$items,$active)=$entry;
   echo '<details class="mpseo-section-group"'.($active?' open':'').'><summary>'.esc_html($group).'<span class="dashicons dashicons-arrow-down-alt2"></span></summary><div class="mpseo-section-links">';
   foreach($items as $i){$selected=$current===$i[0]?' aria-current="page"':'';echo '<a'.esc_attr($selected).' href="'.esc_url(admin_url('admin.php?page='.$i[0])).'">'.esc_html($i[1]).'</a>';}
   echo '</div></details>';
  }
  echo '</div>';
 }
 static function capability_for($slug){
  if(strpos($slug,'mpseo-speed')===0)return 'manage_options';
  if(in_array($slug,['mpseo-ai','mpseo-ai-usage'],true))return MPSEO_Access::CAP_AI;
  if(in_array($slug,['mpseo-audit','mpseo-pagespeed'],true))return MPSEO_Access::CAP_AUDIT;
  if(in_array($slug,['mpseo-redirects','mpseo-automations'],true))return MPSEO_Access::CAP_REDIRECTS;
  if(in_array($slug,['mpseo-settings','mpseo-file-editor','mpseo-setup','mpseo-connections','mpseo-local','mpseo-import','mpseo-tools','mpseo-access','mpseo-security','mpseo-diagnostics','mpseo-license','mpseo-plans','mpseo-features','mpseo-notifications','mpseo-templates','mpseo-indexing','mpseo-indexing-inspector','mpseo-technical','mpseo-schema-archives','mpseo-schema-graph'],true))return MPSEO_Access::CAP_SETTINGS;
  return MPSEO_Access::CAP_MANAGE;
 }
 static function score_class($score){return $score>=80?'good':($score>=60?'mid':'bad');}
}
