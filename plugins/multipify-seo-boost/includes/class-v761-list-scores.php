<?php
if (!defined('ABSPATH')) exit;
/** SEO scores in native WordPress lists, with no database writes or expensive global scans. */
class MPSEO_V761_List_Scores {
 static function init() {
  add_action('admin_init', [__CLASS__, 'register_columns']);
  add_action('admin_enqueue_scripts', [__CLASS__, 'list_assets']);
 }
 static function list_assets($hook) {
  if (!in_array($hook, ['edit.php','edit-tags.php'], true)) return;
  $screen=function_exists('get_current_screen') ? get_current_screen() : null;
  if (!$screen) return;
  if ($hook==='edit.php' && (empty($screen->post_type) || !is_post_type_viewable($screen->post_type))) return;
  if ($hook==='edit-tags.php' && (empty($screen->taxonomy) || !is_taxonomy_viewable($screen->taxonomy))) return;
  wp_enqueue_style('mpseo-list-scores', plugins_url('../assets/list-scores.css', __FILE__), [], MPSEO_VERSION);
 }
 static function register_columns() {
  foreach (get_post_types(['public'=>true,'show_ui'=>true], 'names') as $type) {
   if ($type === 'attachment') continue;
   add_filter('manage_'.$type.'_posts_columns', [__CLASS__, 'post_columns'], 30);
   add_filter('manage_edit-'.$type.'_sortable_columns', [__CLASS__, 'sortable'], 30);
   add_action('manage_'.$type.'_posts_custom_column', [__CLASS__, 'post_cell'], 10, 2);
  }
  foreach (get_taxonomies(['public'=>true,'show_ui'=>true], 'names') as $tax) {
   add_filter('manage_edit-'.$tax.'_columns', [__CLASS__, 'term_columns'], 30);
   add_filter('manage_'.$tax.'_custom_column', [__CLASS__, 'term_cell'], 10, 3);
  }
 }
 static function sortable($cols) { $cols['mpseo_seo_score']='mpseo_seo_score'; return $cols; }
 static function post_columns($cols) { $cols['mpseo_seo_score']=__('SEO score', 'multipify-seo-boost'); return $cols; }
 static function term_columns($cols) { $cols['mpseo_seo_score']=__('SEO score', 'multipify-seo-boost'); return $cols; }
 static function badge($score,$url) {
  $score=max(0,min(100,(int)$score));
  $status=$score>=80?__('Optimized', 'multipify-seo-boost'):($score>=60?__('Needs improvement', 'multipify-seo-boost'):__('High priority', 'multipify-seo-boost'));
  $class=$score>=80?'good':($score>=60?'mid':'bad');
  $url=esc_url($url);
  echo '<div class="mpseo-list-score-wrap">';
  echo '<a class="mpseo-list-score mpseo-list-score--'.esc_attr($class).'" href="'.esc_url($url).'" aria-label="' . esc_attr__('SEO score', 'multipify-seo-boost') . ' '.esc_attr($score).' ' . esc_html__('out of 100 —', 'multipify-seo-boost') . ' '.esc_attr($status).' — '.esc_attr__('edit', 'multipify-seo-boost').'" title="'.esc_attr($status).' : '.esc_attr__('open SEO settings', 'multipify-seo-boost').'">';
  echo '<span class="mpseo-list-score__top"><strong class="mpseo-list-score__number">'.esc_html($score).'<small>/100</small></strong><span class="mpseo-list-score__status">'.esc_html($status).'</span></span>';
  echo '<span class="mpseo-list-score__track" aria-hidden="true"><span class="mpseo-list-score__fill" style="width:'.esc_attr($score).'%"></span></span>';
  echo '</a></div>';
 }
 static function post_cell($column,$post_id) {
  if ($column!=='mpseo_seo_score') return;
  $post=get_post($post_id); if (!$post) return;
  $score=get_post_meta($post_id,MPSEO_V763_Score_Index::KEY,true);
  if ($score==='') { $score=MPSEO_Meta::score($post,get_post_meta($post_id,MPSEO_Meta::K,true),get_post_meta($post_id,MPSEO_Meta::D,true),get_post_meta($post_id,MPSEO_Meta::T,true)); }
  self::badge($score,get_edit_post_link($post_id,'raw')?:admin_url('edit.php'));
 }
 static function term_cell($content,$column,$term_id) {
  if ($column!=='mpseo_seo_score') return $content;
  $term=get_term($term_id); if (!$term || is_wp_error($term)) return $content;
  $v=MPSEO_Taxonomy_SEO::fields($term_id,$term->name);
  ob_start(); self::badge($v['score'],get_edit_term_link($term_id,$term->taxonomy)?:admin_url('edit-tags.php')); return ob_get_clean();
 }
}
