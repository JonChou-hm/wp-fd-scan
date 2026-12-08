<?php
if (!defined('ABSPATH')) exit;
/** V6.5 - application-wide visual system and screen context. */
class MPSEO_V65_App_UI {
 static function init(){add_filter('admin_body_class',[__CLASS__,'body_class']);}
 static function body_class($classes){
  if(!MPSEO_V64_Design::is_mpseo())return $classes;
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $page=isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
  return $classes.' mpseo-ui-v65 mpseo-screen-'.sanitize_html_class(str_replace('_','-',$page));
 }
 static function section($page){
  $map=[
   'mpseo-statistics'=>'performance','mpseo-performance'=>'performance','mpseo-content-decay'=>'content','mpseo-revisions'=>'content','mpseo-links'=>'content','mpseo-bulk'=>'content','mpseo-media'=>'content',
   'mpseo-audit'=>'technical','mpseo-pagespeed'=>'technical','mpseo-redirects'=>'technical','mpseo-automations'=>'technical','mpseo-indexing'=>'technical',
   'mpseo-settings'=>'settings','mpseo-setup'=>'settings','mpseo-connections'=>'settings','mpseo-access'=>'settings','mpseo-diagnostics'=>'settings','mpseo-security'=>'settings','mpseo-import'=>'settings','mpseo-templates'=>'settings','mpseo-tools'=>'settings','mpseo-local'=>'settings',
  ];return $map[$page]??'overview';
 }
}
