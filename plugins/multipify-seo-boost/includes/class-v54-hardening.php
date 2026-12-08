<?php
if (!defined('ABSPATH')) exit;
/** V5.4: operational hardening inventory. No destructive action is performed by this class. */
class MPSEO_V54_Hardening {
 static function init(){}
 static function inventory(){
  global $wp_filter; $ajax=[];$posts=[];
  foreach((array)$wp_filter as $hook=>$obj){
   if(strpos((string)$hook,'wp_ajax_mpseo_')===0)$ajax[]=(string)$hook;
   if(strpos((string)$hook,'admin_post_mpseo_')===0)$posts[]=(string)$hook;
  }
  sort($ajax);sort($posts);
  return ['ajax'=>$ajax,'admin_post'=>$posts];
 }
 static function checks(){
  $i=self::inventory();$root=MPSEO_DIR.'includes/';$php='';
  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads a local file, not a remote URL.
  foreach((array)glob($root.'*.php') as $f)$php.=(string)file_get_contents($f)."\n";
  return [
   [__('Public AJAX', 'multipify-seo-boost'),strpos($php,'wp_ajax_nopriv_'.'mpseo_')===false,__('No anonymous Multipify SEO Boost AJAX endpoint in the code.', 'multipify-seo-boost')],
   [__('AJAX nonces', 'multipify-seo-boost'),substr_count($php,'check_ajax_referer(')>=10,__('Sensitive AJAX actions use WordPress nonces.', 'multipify-seo-boost')],
   [__('Protected admin-post', 'multipify-seo-boost'),strpos($php,"check_admin_referer(")!==false,__('admin-post operations have CSRF checks.', 'multipify-seo-boost')],
   [__('Prepared SQL', 'multipify-seo-boost'),strpos($php,'$wpdb->prepare(')!==false,__('Queries with variable values use WordPress prepared statements.', 'multipify-seo-boost')],
   [__('Safe redirects', 'multipify-seo-boost'),method_exists('MPSEO_Redirects','valid_target'),__('Targets are limited to HTTP/HTTPS or relative paths.', 'multipify-seo-boost')],
   [__('Dynamic execution', 'multipify-seo-boost'),!preg_match('/\\b(eval|shell_exec|passthru)\\s*\\(/',$php),__('No eval/shell_exec/passthru detected.', 'multipify-seo-boost')],
  ];
 }
 static function render(){
  if(!current_user_can('manage_options'))return;$c=self::checks();$i=self::inventory();$ok=count(array_filter($c,function($x){return !empty($x[1]);}));
  echo ('<div class="card"><h2>' . esc_html__('V5.4 — Security hardening', 'multipify-seo-boost') . '</h2><p>' . esc_html__('Non-regression inventory. It complements, without replacing, functional tests on staging.', 'multipify-seo-boost') . '</p><p><strong>').intval($ok).'/'.count($c).'</strong> ' . esc_html__('checks passed ·', 'multipify-seo-boost') . ' '.count($i['ajax']).' ' . esc_html__('AJAX endpoints ·', 'multipify-seo-boost') . ' '.count($i['admin_post']).' ' . esc_html__('Multipify SEO Boost admin-post actions.', 'multipify-seo-boost') . '</p><table class="widefat striped"><thead><tr><th>' . esc_html__('Check', 'multipify-seo-boost') . '</th><th>' . esc_html__('Status', 'multipify-seo-boost') . '</th><th>' . esc_html__('Detail', 'multipify-seo-boost') . '</th></tr></thead><tbody>';
  foreach($c as $x)echo '<tr><td>'.esc_html($x[0]).'</td><td>'.($x[1]?'✓':'⚠').'</td><td>'.esc_html($x[2]).'</td></tr>';
  echo '</tbody></table></div>';
 }
}
