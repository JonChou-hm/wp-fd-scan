<?php
if (!defined('ABSPATH')) exit;
class MPSEO_Diagnostics {
 static function init(){}
 static function checks(){
  global $wpdb; $uploads=wp_upload_dir(); 
  return [
   ['PHP '.PHP_VERSION,version_compare(PHP_VERSION,'7.4','>='),__('PHP 7.4 minimum', 'multipify-seo-boost')],
   ['WordPress '.get_bloginfo('version'),version_compare(get_bloginfo('version'),'6.2','>='),__('WordPress 6.2 minimum', 'multipify-seo-boost')],
   ['HTTPS',is_ssl(),__('HTTPS recommended in production', 'multipify-seo-boost')],
   [__('Permalinks', 'multipify-seo-boost'),(bool)get_option('permalink_structure'),__('A readable permalink structure is recommended', 'multipify-seo-boost')],
   ['DOMDocument',class_exists('DOMDocument'),__('Used by some HTML analyses', 'multipify-seo-boost')],
   ['WP-Cron',!defined('DISABLE_WP_CRON')||!DISABLE_WP_CRON,__('Required for periodic checks', 'multipify-seo-boost')],
   [__('Uploads writing', 'multipify-seo-boost'),empty($uploads['error']),__('WordPress must be able to write to uploads', 'multipify-seo-boost')],
   
   
   
   ['Search Console',MPSEO_Search_Console::configured(),__('Optional: Google OAuth to configure', 'multipify-seo-boost')],
  ];
 }
 static function page(){
  if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))return;
  $checks=self::checks();$ok=0;$required=0;$required_ok=0;
  foreach($checks as $i=>$c){if($c[1])$ok++;if($i<7){$required++;if($c[1])$required_ok++;}}
  echo ('<div class="wrap mpseo mpseo-premium-page mpseo-v781-page"><header class="mpseo-premium-hero"><span class="mpseo-premium-eyebrow">' . esc_html__('APPLICATION HEALTH', 'multipify-seo-boost') . '</span><h1>' . esc_html__('Multipify SEO Boost diagnostics', 'multipify-seo-boost') . '</h1><p>' . esc_html__('Check your hosting compatibility, site settings and connected services.', 'multipify-seo-boost') . '</p></header>');
  echo ('<div class="mpseo-v781-kpis"><div class="mpseo-v781-kpi"><span>' . esc_html__('Environment', 'multipify-seo-boost') . '</span><strong>').intval($required_ok).' / '.intval($required).'</strong><small>' . esc_html__('Successful technical checks', 'multipify-seo-boost') . '</small></div><div class="mpseo-v781-kpi"><span>' . esc_html__('All checks', 'multipify-seo-boost') . '</span><strong>'.intval($ok).' / '.count($checks).'</strong><small>' . esc_html__('Optional services included', 'multipify-seo-boost') . '</small></div><div class="mpseo-v781-kpi"><span>' . esc_html__('PHP version', 'multipify-seo-boost') . '</span><strong>'.esc_html(PHP_VERSION).'</strong><small>' . esc_html__('PHP 8.0 compatibility maintained', 'multipify-seo-boost') . '</small></div></div>';
  echo ('<div class="mpseo-v781-panel"><h2>' . esc_html__('Detailed checks', 'multipify-seo-boost') . '</h2><p class="description">' . esc_html__('Optional services that are not configured do not necessarily mean the plugin is failing.', 'multipify-seo-boost') . '</p><div class="mpseo-v781-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__('Check', 'multipify-seo-boost') . '</th><th>' . esc_html__('Status', 'multipify-seo-boost') . '</th><th>' . esc_html__('Detail', 'multipify-seo-boost') . '</th></tr></thead><tbody>');
  foreach($checks as $i=>$c){$optional=$i>=7;$state=$c[1]?'OK':($optional?__('To configure', 'multipify-seo-boost'):__('To check', 'multipify-seo-boost'));$class=$c[1]?'is-good':($optional?'is-neutral':'is-warning');echo '<tr><td><strong>'.esc_html($c[0]).'</strong>'.($optional?' <small>' . esc_html__('(optional)', 'multipify-seo-boost') . '</small>':'').'</td><td><span class="mpseo-v781-status '.esc_attr($class).'">'.esc_html($state).'</span></td><td>'.esc_html($c[2]).'</td></tr>';}
  echo '</tbody></table></div></div>';
  echo '<div class="mpseo-v781-actions"><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=mpseo-settings')).'">' . esc_html__('Open the settings', 'multipify-seo-boost') . '</a><a class="button" href="'.esc_url(admin_url('admin.php?page=mpseo-connections')).'">' . esc_html__('Manage connections', 'multipify-seo-boost') . '</a><a class="button" href="'.esc_url(admin_url('admin.php?page=mpseo-tools')).'">' . esc_html__('Maintenance tools', 'multipify-seo-boost') . '</a></div>';
  MPSEO_V53_Quality::render(); MPSEO_V54_Hardening::render(); MPSEO_V56_Compatibility::render(); MPSEO_V57_Lifecycle::render(); MPSEO_V58_Data_Integrity::render(); MPSEO_V59_Migrations::render(); MPSEO_V60_Production::render();
  echo ('<p class="description">' . esc_html__('This check does not replace functional tests on a copy of your WordPress site.', 'multipify-seo-boost') . '</p></div>');
 }
}
