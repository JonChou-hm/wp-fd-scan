<?php
if (!defined('ABSPATH')) exit;
/** Persistent post score cache for global filtering and sorting. */
class MPSEO_V763_Score_Index {
 const KEY='_mpseo_score_index_v763';
 static function init() {
  add_action('save_post', [__CLASS__,'update_post'], 90, 2);
  add_action('added_post_meta', [__CLASS__,'meta_changed'], 90, 4);
  add_action('updated_post_meta', [__CLASS__,'meta_changed'], 90, 4);
  add_action('deleted_post_meta', [__CLASS__,'meta_changed'], 90, 4);
  add_action('pre_get_posts', [__CLASS__,'filter_query']);
  add_action('restrict_manage_posts', [__CLASS__,'controls'], 20);
  add_filter('manage_posts_columns', [__CLASS__,'sortable_column']);
  add_filter('manage_pages_columns', [__CLASS__,'sortable_column']);
  add_action('admin_notices', [__CLASS__,'coverage_notice']);
  add_action('wp_ajax_mpseo_score_backfill', [__CLASS__,'backfill']);
 }
 static function meta_changed($meta_id,$post_id,$key,$value) {
  if (!in_array($key,[MPSEO_Meta::K,MPSEO_Meta::D,MPSEO_Meta::T],true)) return;
  self::update_post($post_id);
 }
 static function update_post($post_id,$post=null) {
  $post_id=(int)$post_id;
  if (!$post_id || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
  if (!$post) $post=get_post($post_id);
  if (!$post || $post->post_type==='attachment' || !is_post_type_viewable($post->post_type)) return;
  static $busy=[]; if (isset($busy[$post_id])) return;
  $busy[$post_id]=true;
  try {
   $score=(int)MPSEO_Meta::score($post,get_post_meta($post_id,MPSEO_Meta::K,true),get_post_meta($post_id,MPSEO_Meta::D,true),get_post_meta($post_id,MPSEO_Meta::T,true));
   update_post_meta($post_id,self::KEY,max(0,min(100,$score)));
  } finally { unset($busy[$post_id]); }
 }
 static function controls($type='') {
  $screen=function_exists('get_current_screen')?get_current_screen():null;
  if (!$screen || $screen->base!=='edit' || $screen->post_type==='attachment') return;
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $value=isset($_GET['mpseo_score_range']) && is_string($_GET['mpseo_score_range'])?sanitize_key(wp_unslash($_GET['mpseo_score_range'])):'';
  echo ('<label class="screen-reader-text" for="mpseo-score-global">' . esc_html__('Catalog SEO scores', 'multipify-seo-boost') . '</label><select id="mpseo-score-global" name="mpseo_score_range">');
  foreach ([''=>__('All scores (catalog)', 'multipify-seo-boost'),'bad'=>__('High priority (0–59)', 'multipify-seo-boost'),'mid'=>__('Needs improvement (60–79)', 'multipify-seo-boost'),'good'=>__('Optimized (80–100)', 'multipify-seo-boost'),'missing'=>__('Not indexed', 'multipify-seo-boost')] as $k=>$label) echo '<option value="'.esc_attr($k).'" '.selected($value,$k,false).'>'.esc_html($label).'</option>';
  echo '</select>';
 }
 static function sortable_column($cols) { return $cols; }
 static function filter_query($query) {
  if (!is_admin() || !$query->is_main_query() || !current_user_can('edit_posts')) return;
  global $pagenow;
  if ($pagenow!=='edit.php') return;
  $type=$query->get('post_type')?:'post';
  if (!is_string($type) || $type==='attachment' || !post_type_exists($type) || !is_post_type_viewable($type)) return;
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $range=isset($_GET['mpseo_score_range']) && is_string($_GET['mpseo_score_range'])?sanitize_key(wp_unslash($_GET['mpseo_score_range'])):'';
  $limits=['bad'=>[0,59],'mid'=>[60,79],'good'=>[80,100]];
  if (isset($limits[$range])) {
   $mq=(array)$query->get('meta_query');
   $mq[]=['key'=>self::KEY,'value'=>$limits[$range],'compare'=>'BETWEEN','type'=>'NUMERIC'];
   $query->set('meta_query',$mq);
  } elseif ($range==='missing') {
   $mq=(array)$query->get('meta_query');
   $mq[]=['key'=>self::KEY,'compare'=>'NOT EXISTS'];
   $query->set('meta_query',$mq);
  }
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  if (isset($_GET['orderby']) && is_string($_GET['orderby']) && sanitize_key(wp_unslash($_GET['orderby']))==='mpseo_seo_score') {
   $query->set('meta_key',self::KEY);
   $query->set('orderby','meta_value_num');
   // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
   $query->set('order',isset($_GET['order']) && strtoupper(sanitize_text_field(wp_unslash($_GET['order'])))==='DESC'?'DESC':'ASC');
  }
 }
 static function backfill() {
  if (!current_user_can('manage_options')) wp_send_json_error(__('Access denied', 'multipify-seo-boost'),403);
  check_ajax_referer('mpseo_score_backfill','nonce');
  $cursor=isset($_POST['cursor']) && is_scalar($_POST['cursor']) ? absint(wp_unslash($_POST['cursor'])) : 0;
  global $wpdb;
  $types=get_post_types(['public'=>true],'names'); unset($types['attachment']);
  $types=array_values($types);
  if (!$types) wp_send_json_success(['done'=>true,'cursor'=>$cursor,'processed'=>0]);
  $placeholders=implode(',',array_fill(0,count($types),'%s'));
  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $placeholders only contains %s placeholders; values are passed to prepare(). Batched admin backfill must not be cached.
  $ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM %i WHERE ID > %d AND post_status IN ('publish','draft','pending','private','future') AND post_type IN ($placeholders) ORDER BY ID ASC LIMIT 10",array_merge([$wpdb->posts,$cursor],$types)));
  foreach($ids as $id){self::update_post((int)$id);$cursor=(int)$id;}
  wp_send_json_success(['done'=>count($ids)<10,'cursor'=>$cursor,'processed'=>count($ids)]);
 }
 static function coverage_notice() {
  global $pagenow;
  if ($pagenow!=='edit.php' || !current_user_can('manage_options')) return;
  // Only useful while the list is filtered by SEO score.
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
  if (empty($_GET['mpseo_score_range'])) return;
  $screen=get_current_screen(); if (!$screen || $screen->post_type==='attachment') return;
  echo ('<div class="notice notice-info inline"><p>' . esc_html__('Multipify SEO Boost: catalog filters use the scores saved when content was saved. Older content not yet indexed appears under “Not indexed”. Its score will be indexed on its next save.', 'multipify-seo-boost') . ' <button type="button" class="button" id="mpseo-score-backfill">' . esc_html__('Analyze the whole catalog', 'multipify-seo-boost') . '</button> <span id="mpseo-score-backfill-status" role="status"></span></p></div>');
 }
}
