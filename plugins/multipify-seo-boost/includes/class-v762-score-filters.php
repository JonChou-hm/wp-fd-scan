<?php
if (!defined('ABSPATH')) exit;
/** Lightweight priority filters on native WP post lists. Scores are calculated in the current result set. */
class MPSEO_V762_Score_Filters {
 static function init() {
  add_action('restrict_manage_posts', [__CLASS__, 'controls']);
  add_action('admin_footer', [__CLASS__, 'script']);
 }
 static function controls($post_type='') {
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $type=$post_type?: (isset($_GET['post_type'])?sanitize_key(wp_unslash(is_string($_GET['post_type']) ? $_GET['post_type'] : 'post')):'post');
  if ($type==='attachment' || !post_type_exists($type) || !is_post_type_viewable($type)) return;
  echo ('<label for="mpseo-score-filter" class="screen-reader-text">' . esc_html__('SEO priority of the displayed results', 'multipify-seo-boost') . '</label><select id="mpseo-score-filter" aria-label="' . esc_attr__('Filter the SEO scores of the displayed results', 'multipify-seo-boost') . '"><option value="all">' . esc_html__('All SEO scores', 'multipify-seo-boost') . '</option><option value="bad">' . esc_html__('High priority (0–59)', 'multipify-seo-boost') . '</option><option value="mid">' . esc_html__('Needs improvement (60–79)', 'multipify-seo-boost') . '</option><option value="good">' . esc_html__('Optimized (80–100)', 'multipify-seo-boost') . '</option></select>');
  echo '<span class="mpseo-score-filter-count" aria-live="polite" style="margin-left:8px"></span>';
 }
 static function script() {
  $screen=get_current_screen();
  if (!$screen || $screen->base!=='edit' || $screen->post_type==='attachment') return;
  
  MPSEO_Inline_Assets::script('(function(){
   var filter=document.getElementById(\'mpseo-score-filter\');if(!filter)return;
   var table=document.querySelector(\'#the-list\');if(!table)return;
   var rows=Array.prototype.slice.call(table.querySelectorAll(\'tr\'));
   var counter=document.querySelector(\'.mpseo-score-filter-count\');
   function apply(){var count=0;rows.forEach(function(row){var badge=row.querySelector(\'.mpseo-list-score\');var ok=filter.value===\'all\'||(badge&&badge.classList.contains(\'mpseo-list-score--\'+filter.value));row.hidden=!ok;if(ok)count++;});if(counter)counter.textContent=count+\' '.esc_js(__('result(s) on this page', 'multipify-seo-boost')).'\';}
   filter.addEventListener(\'change\',apply);apply();
  })();');
 
 }
}
