<?php
if (!defined('ABSPATH')) exit;
/** V7.1 - visual polish shared by all Multipify SEO Boost application screens. */
class MPSEO_V71_Visual_Polish {
 static function init(){
  add_filter('admin_body_class',[__CLASS__,'body_class']);
  add_action('admin_notices',[__CLASS__,'context_bar'],2);
 }
 static function body_class($classes){return MPSEO_V64_Design::is_mpseo()?$classes.' mpseo-ui-v71':$classes;}
 static function context_bar(){
  if(!MPSEO_V64_Design::is_mpseo())return;
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $page=sanitize_key(wp_unslash(isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : 'mpseo-dashboard'));
  $section=MPSEO_V65_App_UI::section($page);
  $labels=['overview'=>__('Overview', 'multipify-seo-boost'),'performance'=>__('Performance', 'multipify-seo-boost'),'content'=>__('Content', 'multipify-seo-boost'),'technical'=>__('Technical SEO', 'multipify-seo-boost'),'settings'=>__('Configuration', 'multipify-seo-boost')];
  $title=$labels[$section]??'Multipify SEO Boost';
  echo '<div class="mpseo-contextbar"><span class="mpseo-context-dot" aria-hidden="true"></span><strong>'.esc_html($title).'</strong><span>Multipify SEO Boost</span><span class="mpseo-context-spacer"></span><span class="mpseo-context-version">v'.esc_html(MPSEO_VERSION).'</span></div>';
 }
}
