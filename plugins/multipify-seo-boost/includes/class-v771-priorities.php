<?php
if (!defined('ABSPATH')) exit;
/** Lightweight, paginated priority workspace. Only persisted scores are ranked. */
class MPSEO_V771_Priorities {
 static function page() {
  if (!current_user_can(MPSEO_Access::CAP_MANAGE)) wp_die(esc_html__('Access denied', 'multipify-seo-boost'));
  global $wpdb;
  $types=get_post_types(['public'=>true],'objects'); unset($types['attachment']);
  // Do not display edit actions or records for post types this user cannot edit.
  foreach ($types as $slug=>$object) { if (!current_user_can($object->cap->edit_posts)) unset($types[$slug]); }
  $allowed=array_keys($types);
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $type=isset($_GET['mpseo_type']) && is_string($_GET['mpseo_type'])?sanitize_key(wp_unslash($_GET['mpseo_type'])):'';
  if (!in_array($type,$allowed,true)) $type='';
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $band=isset($_GET['mpseo_band']) && is_string($_GET['mpseo_band'])?sanitize_key(wp_unslash($_GET['mpseo_band'])):'all';
  if (!in_array($band,['all','bad','mid','good','missing'],true)) $band='all';
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $search=isset($_GET['s']) && is_string($_GET['s'])?substr(sanitize_text_field(wp_unslash($_GET['s'])),0,120):'';
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $page=isset($_GET['paged']) && is_scalar($_GET['paged'])?min(10000,max(1,absint(wp_unslash((string)$_GET['paged'])))):1;
  $limit=20;
  $where="p.post_status IN ('publish','draft','pending','private','future')";
  $params=[];
  if ($type) { $where.=' AND p.post_type = %s'; $params[]=$type; }
  elseif ($allowed) { $where.=' AND p.post_type IN ('.implode(',',array_fill(0,count($allowed),'%s')).')'; $params=array_merge($params,$allowed); }
  else { $where.=' AND 1=0'; }
  if ($search!=='') { $where.=' AND p.post_title LIKE %s'; $params[]='%'.$wpdb->esc_like($search).'%'; }
  $key=MPSEO_V763_Score_Index::KEY;
  array_unshift($params,$wpdb->postmeta,$key);
  if ($band==='missing') $where.=' AND sm.meta_id IS NULL';
  elseif ($band!=='all') {
   $limits=['bad'=>[0,59],'mid'=>[60,79],'good'=>[80,100]];
   $where.=' AND CAST(sm.meta_value AS UNSIGNED) BETWEEN %d AND %d';
   $params=array_merge($params,$limits[$band]);
  }
  array_unshift($params,$wpdb->posts);
  // Cache filtered read-only results briefly; keys include the user because allowed post types vary by capability.
  $cache_key='mpseo_priority_'.md5(wp_json_encode([get_current_user_id(),$type,$band,$search,$page,$allowed]));
  $cached=get_transient($cache_key);
  $total=is_array($cached) && isset($cached['total'],$cached['rows']) && is_array($cached['rows']) && is_numeric($cached['total'])?(int)$cached['total']:null;
  $offset=($page-1)*$limit;
  if (null===$total) {
   // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $where is built only from fixed SQL fragments and placeholders; all values are in $params. Result is cached in a transient.
   $total=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT p.ID) FROM %i p LEFT JOIN %i sm ON sm.post_id=p.ID AND sm.meta_key=%s WHERE $where",$params));
   // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $where is built only from fixed SQL fragments and placeholders; all values are in $params. Result is cached in a transient.
   $rows=$wpdb->get_results($wpdb->prepare("SELECT DISTINCT p.ID, p.post_title, p.post_type, p.post_status, sm.meta_value AS seo_score FROM %i p LEFT JOIN %i sm ON sm.post_id=p.ID AND sm.meta_key=%s WHERE $where ORDER BY (sm.meta_id IS NULL) ASC, CAST(sm.meta_value AS UNSIGNED) ASC, p.ID DESC LIMIT %d OFFSET %d",array_merge($params,[$limit,$offset])));
   set_transient($cache_key,['total'=>$total,'rows'=>$rows],MINUTE_IN_SECONDS);
  } else { $rows=$cached['rows']; }
  // Global coverage figures use indexed metadata, never an estimated SEO score.
  $stats_where="p.post_status IN ('publish','draft','pending','private','future')";
  $stats_args=[$wpdb->posts,$wpdb->postmeta,$key];
  if ($allowed) { $stats_where.=' AND p.post_type IN ('.implode(',',array_fill(0,count($allowed),'%s')).')'; $stats_args=array_merge($stats_args,$allowed); }
  else $stats_where.=' AND 1=0';
  $stats_key='mpseo_priority_stats_'.md5(wp_json_encode([get_current_user_id(),$allowed]));
  $stats=get_transient($stats_key);
  if (false===$stats) {
   // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $stats_where is built only from fixed SQL fragments and %s placeholders; all values are in $stats_args. Result is cached in a transient.
   $stats=$wpdb->get_row($wpdb->prepare("SELECT COUNT(DISTINCT p.ID) AS total, COUNT(DISTINCT CASE WHEN sm.meta_id IS NOT NULL THEN p.ID END) AS indexed, COUNT(DISTINCT CASE WHEN sm.meta_id IS NOT NULL AND CAST(sm.meta_value AS UNSIGNED) < 60 THEN p.ID END) AS bad FROM %i p LEFT JOIN %i sm ON sm.post_id=p.ID AND sm.meta_key=%s WHERE $stats_where",$stats_args));
   set_transient($stats_key,$stats,MINUTE_IN_SECONDS);
  }
  $global_total=$stats?(int)$stats->total:0;
  $global_indexed=$stats?(int)$stats->indexed:0;
  $global_bad=$stats?(int)$stats->bad:0;
  $global_missing=max(0,$global_total-$global_indexed);
  // Unified coverage: count public category/tag terms separately from post records.
  // Short cache avoids repeated taxonomy COUNT queries on shared hosting.
  $summary=get_transient('mpseo_v776_coverage_summary');
  if (!is_array($summary) || !isset($summary['total'],$summary['indexed'],$summary['bad'],$summary['taxonomies'])) {
   $summary=['total'=>0,'indexed'=>0,'bad'=>0,'taxonomies'=>0];
   $public_tax=get_taxonomies(['public'=>true],'names');
   foreach ($public_tax as $tax) {
    if (!is_taxonomy_hierarchical($tax) && $tax!=='post_tag') continue;
    $all=wp_count_terms(['taxonomy'=>$tax,'hide_empty'=>false]);
    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only, paginated meta filter.
    $indexed=wp_count_terms(['taxonomy'=>$tax,'hide_empty'=>false,'meta_query'=>[['key'=>MPSEO_V773_Term_Index::KEY,'compare'=>'EXISTS']]]);
    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only, paginated meta filter.
    $bad=wp_count_terms(['taxonomy'=>$tax,'hide_empty'=>false,'meta_query'=>[['key'=>MPSEO_V773_Term_Index::KEY,'value'=>59,'compare'=>'<=','type'=>'NUMERIC']]]);
    if (is_wp_error($all) || is_wp_error($indexed) || is_wp_error($bad)) continue;
    $summary['total']+=(int)$all;
    $summary['indexed']+=min((int)$all,(int)$indexed);
    $summary['bad']+=(int)$bad;
    $summary['taxonomies']++;
   }
   set_transient('mpseo_v776_coverage_summary',$summary,5*MINUTE_IN_SECONDS);
  }
  $combined_total=$global_total+$summary['total'];
  $combined_indexed=$global_indexed+$summary['indexed'];
  $combined_bad=$global_bad+$summary['bad'];
  $combined_missing=max(0,$combined_total-$combined_indexed);
  $url=admin_url('admin.php');
  $product_link=isset($types['product'])?admin_url('edit.php?post_type=product'):admin_url('edit.php?post_type=page');
  echo ('<div class="wrap mpseo mpseo-app mpseo-priorities"><header class="mpseo-priorities-hero"><span class="mpseo-eyebrow">' . esc_html__('SEO WORKSPACE', 'multipify-seo-boost') . '</span><h1>' . esc_html__('SEO priorities', 'multipify-seo-boost') . '</h1><p>' . esc_html__('Find the content to improve, from the lowest score to the highest. Non-indexed scores are flagged separately.', 'multipify-seo-boost') . '</p><div class="mpseo-priorities-actions"><a class="button button-primary" href="').esc_url($product_link).'">' . esc_html__('Products', 'multipify-seo-boost') . '</a><a class="button" href="'.esc_url(admin_url('edit.php?post_type=page')).'">' . esc_html__('Pages', 'multipify-seo-boost') . '</a><a class="button" href="'.esc_url(admin_url('admin.php?page=mpseo-indexing')).'">' . esc_html__('Indexing', 'multipify-seo-boost') . '</a></div></header>';
  echo ('<div class="mpseo-priorities-metrics"><div><span>' . esc_html__('Tracked content', 'multipify-seo-boost') . '</span><strong>').esc_html(number_format_i18n($global_total)).'</strong></div><div><span>' . esc_html__('Saved scores', 'multipify-seo-boost') . '</span><strong>'.esc_html(number_format_i18n($global_indexed)).'</strong></div><div><span>' . esc_html__('To fix (indexed)', 'multipify-seo-boost') . '</span><strong>'.esc_html(number_format_i18n($global_bad)).'</strong></div><div><span>' . esc_html__('Not analyzed', 'multipify-seo-boost') . '</span><strong>'.esc_html(number_format_i18n($global_missing)).'</strong></div></div>';
  echo ('<section class="mpseo-priorities-workspace mpseo-v776-summary"><div class="mpseo-priorities-heading"><div><h2>' . esc_html__('SEO overview', 'multipify-seo-boost') . '</h2><p>' . esc_html__('Posts, pages, products and compatible public categories · indexed data only', 'multipify-seo-boost') . '</p></div></div>');
  echo ('<div class="mpseo-priorities-metrics"><div><span>' . esc_html__('SEO elements', 'multipify-seo-boost') . '</span><strong>').esc_html(number_format_i18n($combined_total)).'</strong></div><div><span>' . esc_html__('Analyzed', 'multipify-seo-boost') . '</span><strong>'.esc_html(number_format_i18n($combined_indexed)).'</strong></div><div><span>' . esc_html__('To fix', 'multipify-seo-boost') . '</span><strong>'.esc_html(number_format_i18n($combined_bad)).'</strong></div><div><span>' . esc_html__('To analyze', 'multipify-seo-boost') . '</span><strong>'.esc_html(number_format_i18n($combined_missing)).'</strong></div></div>';
  echo ('<div class="mpseo-v776-progress" role="progressbar" aria-label="' . esc_attr__('SEO analysis coverage', 'multipify-seo-boost') . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="').esc_attr($combined_total?(int)round(100*$combined_indexed/$combined_total):0).'"><span style="width:'.esc_attr($combined_total?(int)round(100*$combined_indexed/$combined_total):0).'%"></span></div><p class="mpseo-priorities-footnote">' . esc_html__('Coverage:', 'multipify-seo-boost') . ' '.esc_html($combined_total?round(100*$combined_indexed/$combined_total):0).esc_html__('% · Items not yet analyzed are not counted as optimized. Category figures are cached for five minutes.', 'multipify-seo-boost') . '</p></section>';
  echo ('<div class="mpseo-priorities-workspace"><div class="mpseo-priorities-heading"><div><h2>' . esc_html__('SEO catalog', 'multipify-seo-boost') . '</h2><p>').esc_html(number_format_i18n($total)).' ' . esc_html__('result(s) for your filters', 'multipify-seo-boost') . '</p></div><span class="mpseo-priorities-info">' . esc_html__('Saved scores · batch analysis available in the WordPress lists', 'multipify-seo-boost') . '</span></div>';
  echo '<form class="mpseo-priorities-filters" method="get" action="'.esc_url($url).'"><input type="hidden" name="page" value="mpseo-priorities"><label><span>' . esc_html__('Search', 'multipify-seo-boost') . '</span><input type="search" name="s" placeholder="' . esc_attr__('Product or page name', 'multipify-seo-boost') . '" value="'.esc_attr($search).'"></label><label><span>' . esc_html__('Content type', 'multipify-seo-boost') . '</span><select name="mpseo_type"><option value="">' . esc_html__('All content', 'multipify-seo-boost') . '</option>';
  foreach($types as $slug=>$obj) echo '<option value="'.esc_attr($slug).'" '.selected($type,$slug,false).'>'.esc_html($obj->labels->name).'</option>';
  echo ('</select></label><label><span>' . esc_html__('SEO status', 'multipify-seo-boost') . '</span><select name="mpseo_band">');
  foreach(['all'=>__('All scores', 'multipify-seo-boost'),'bad'=>__('High priority · 0–59', 'multipify-seo-boost'),'mid'=>__('Needs improvement · 60–79', 'multipify-seo-boost'),'good'=>__('Optimized · 80–100', 'multipify-seo-boost'),'missing'=>__('Not indexed', 'multipify-seo-boost')] as $value=>$label) echo '<option value="'.esc_attr($value).'" '.selected($band,$value,false).'>'.esc_html($label).'</option>';
  echo ('</select></label><button type="submit" class="button button-primary">' . esc_html__('Filter', 'multipify-seo-boost') . '</button><a class="button" href="').esc_url(admin_url('admin.php?page=mpseo-priorities')).'">' . esc_html__('Reset', 'multipify-seo-boost') . '</a></form>';
  echo ('<div class="mpseo-priorities-table-wrap"><table class="widefat striped mpseo-priorities-table"><thead><tr><th>' . esc_html__('Content', 'multipify-seo-boost') . '</th><th>' . esc_html__('Type', 'multipify-seo-boost') . '</th><th>' . esc_html__('Status', 'multipify-seo-boost') . '</th><th>' . esc_html__('SEO score', 'multipify-seo-boost') . '</th><th>' . esc_html__('Action', 'multipify-seo-boost') . '</th></tr></thead><tbody>');
  if (!$rows) echo ('<tr><td colspan="5" class="mpseo-priorities-empty">' . esc_html__('No content matches these filters.', 'multipify-seo-boost') . '</td></tr>');
  foreach($rows as $row) {
   $indexed=$row->seo_score!==null;
   $score=$indexed?max(0,min(100,(int)$row->seo_score)):null;
   $state=!$indexed?__('Not indexed', 'multipify-seo-boost'):($score<60?__('High priority', 'multipify-seo-boost'):($score<80?__('Needs improvement', 'multipify-seo-boost'):__('Optimized', 'multipify-seo-boost')));
   $tone=!$indexed?'missing':($score<60?'bad':($score<80?'mid':'good'));
   $edit=current_user_can('edit_post',(int)$row->ID)?get_edit_post_link((int)$row->ID,''):'';
   $name=$row->post_title!==''?$row->post_title:__('(Untitled)', 'multipify-seo-boost');
   echo '<tr><td class="mpseo-v783-title"><strong>'.esc_html($name).'</strong><small>#'.intval($row->ID).' · '.esc_html($row->post_status).'</small></td><td>'.esc_html(isset($types[$row->post_type])?$types[$row->post_type]->labels->singular_name:$row->post_type).'</td><td><span class="mpseo-priorities-status is-'.esc_attr($tone).'">'.esc_html($state).'</span></td><td><span class="mpseo-priorities-score is-'.esc_attr($tone).'">'.($indexed?intval($score).'<small>/100</small>':'—').'</span></td><td>'.($edit?'<a class="button" href="'.esc_url($edit).'">' . esc_html__('Optimize →', 'multipify-seo-boost') . '</a>':'—').'</td></tr>';
  }
  echo '</tbody></table></div>';
  $pages=(int)ceil($total/$limit);
  if ($pages>1) {
   // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
   $args=['page'=>'mpseo-priorities','mpseo_type'=>$type,'mpseo_band'=>$band,'s'=>$search,'mpseo_tax'=>isset($_GET['mpseo_tax']) && is_string($_GET['mpseo_tax'])?sanitize_key(wp_unslash($_GET['mpseo_tax'])):'','mpseo_term_search'=>isset($_GET['mpseo_term_search']) && is_string($_GET['mpseo_term_search'])?sanitize_text_field(wp_unslash($_GET['mpseo_term_search'])):'','mpseo_term_sort'=>isset($_GET['mpseo_term_sort']) && is_string($_GET['mpseo_term_sort'])?sanitize_key(wp_unslash($_GET['mpseo_term_sort'])):'','mpseo_term_page'=>isset($_GET['mpseo_term_page']) && is_scalar($_GET['mpseo_term_page'])?min(10000,max(1,absint(wp_unslash($_GET['mpseo_term_page'])))):1];
   echo ('<nav class="mpseo-priorities-pagination" aria-label="' . esc_attr__('Priorities pagination', 'multipify-seo-boost') . '">');
   echo wp_kses_post(paginate_links(['base'=>add_query_arg(array_merge($args,['paged'=>'%#%']),$url),'format'=>'','current'=>$page,'total'=>$pages,'prev_text'=>esc_html__('← Previous', 'multipify-seo-boost'),'next_text'=>esc_html__('Next →', 'multipify-seo-boost'),'type'=>'plain']));
   echo '</nav>';
  }
  echo ('<p class="mpseo-priorities-footnote">' . esc_html__('Scores come from the saved SEO index. To analyze older content, open a WordPress list (Posts, Pages or Products), then click “Analyze the whole catalog”.', 'multipify-seo-boost') . '</p></div>');
  self::taxonomy_section();
  echo '</div>';
 }
 /** Taxonomy terms are loaded one page at a time to protect shared hosting. */
 static function taxonomy_section() {
  $taxonomies=get_taxonomies(['public'=>true],'objects');
  foreach($taxonomies as $slug=>$obj) {
   if (!is_taxonomy_hierarchical($slug) && $slug!=='post_tag') unset($taxonomies[$slug]);
  }
  if (!$taxonomies) return;
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $selected=isset($_GET['mpseo_tax']) && is_string($_GET['mpseo_tax'])?sanitize_key(wp_unslash($_GET['mpseo_tax'])):'';
  if (!isset($taxonomies[$selected])) $selected=isset($taxonomies['product_cat'])?'product_cat':(isset($taxonomies['category'])?'category':key($taxonomies));
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $score_sort=isset($_GET['mpseo_term_sort']) && is_string($_GET['mpseo_term_sort']) && sanitize_key(wp_unslash($_GET['mpseo_term_sort']))==='score';
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $term_page=isset($_GET['mpseo_term_page']) && is_scalar($_GET['mpseo_term_page']) ? min(10000,max(1,absint(wp_unslash($_GET['mpseo_term_page'])))) : 1;
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $term_search=isset($_GET['mpseo_term_search']) && is_string($_GET['mpseo_term_search'])?sanitize_text_field(wp_unslash($_GET['mpseo_term_search'])):'';
  $args=['taxonomy'=>$selected,'hide_empty'=>false,'number'=>20,'offset'=>($term_page-1)*20,'orderby'=>'name','order'=>'ASC'];
  if ($term_search!=='') $args['search']=$term_search;
  // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin-only, paginated meta sort.
  if ($score_sort) { $args['meta_key']=MPSEO_V773_Term_Index::KEY; $args['orderby']='meta_value_num'; $args['order']='ASC'; }
  $terms=get_terms($args);
  if (is_wp_error($terms)) $terms=[];
  $count_args=['taxonomy'=>$selected,'hide_empty'=>false];
  if ($term_search!=='') $count_args['search']=$term_search;
  // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only, paginated meta filter.
  if ($score_sort) $count_args['meta_query']=[['key'=>MPSEO_V773_Term_Index::KEY,'compare'=>'EXISTS']];
  $total=wp_count_terms($count_args);
  $total=is_wp_error($total)?0:(int)$total;
  $coverage_total=wp_count_terms(['taxonomy'=>$selected,'hide_empty'=>false]);
  $coverage_total=is_wp_error($coverage_total)?0:(int)$coverage_total;
  // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only, paginated meta filter.
  $indexed_total=wp_count_terms(['taxonomy'=>$selected,'hide_empty'=>false,'meta_query'=>[['key'=>MPSEO_V773_Term_Index::KEY,'compare'=>'EXISTS']]]);
  $indexed_total=is_wp_error($indexed_total)?0:(int)$indexed_total;
  $indexed_total=min($coverage_total,$indexed_total);
  echo ('<section class="mpseo-priorities-workspace mpseo-priorities-terms"><div class="mpseo-priorities-heading"><div><h2>' . esc_html__('Categories and taxonomies', 'multipify-seo-boost') . '</h2><p>').esc_html(number_format_i18n($total)).' '.esc_html__('term(s)', 'multipify-seo-boost').' · '.($score_sort?esc_html__('sorting of indexed scores', 'multipify-seo-boost'):esc_html__('scores calculated on display', 'multipify-seo-boost')).'</p></div></div>';
  echo ('<div class="mpseo-priorities-metrics mpseo-term-coverage"><div><span>' . esc_html__('Tracked categories', 'multipify-seo-boost') . '</span><strong>').esc_html(number_format_i18n($coverage_total)).'</strong></div><div><span>' . esc_html__('Indexed scores', 'multipify-seo-boost') . '</span><strong>'.esc_html(number_format_i18n($indexed_total)).'</strong></div><div><span>' . esc_html__('To analyze', 'multipify-seo-boost') . '</span><strong>'.esc_html(number_format_i18n(max(0,$coverage_total-$indexed_total))).'</strong></div><div><span>' . esc_html__('Coverage', 'multipify-seo-boost') . '</span><strong>'.($coverage_total?esc_html(round(100*$indexed_total/$coverage_total)):100).'%</strong></div></div>';
  echo '<form class="mpseo-priorities-filters" method="get" action="'.esc_url(admin_url('admin.php')).'"><input type="hidden" name="page" value="mpseo-priorities"><label><span>' . esc_html__('Taxonomy', 'multipify-seo-boost') . '</span><select name="mpseo_tax">';
  foreach($taxonomies as $slug=>$obj) echo '<option value="'.esc_attr($slug).'" '.selected($slug,$selected,false).'>'.esc_html($obj->labels->name).'</option>';
  echo ('</select></label><label><span>' . esc_html__('Ranking', 'multipify-seo-boost') . '</span><select name="mpseo_term_sort"><option value="">' . esc_html__('Name (all categories)', 'multipify-seo-boost') . '</option><option value="score" ').selected($score_sort,true,false).'>' . esc_html__('Ascending score (indexed)', 'multipify-seo-boost') . '</option></select></label><label><span>' . esc_html__('Search for a category', 'multipify-seo-boost') . '</span><input type="search" name="mpseo_term_search" value="'.esc_attr($term_search).'" placeholder="' . esc_attr__('Category name', 'multipify-seo-boost') . '"></label><button class="button button-primary" type="submit">' . esc_html__('Show', 'multipify-seo-boost') . '</button></form>';
  echo ('<div class="mpseo-priorities-table-wrap"><table class="widefat striped mpseo-priorities-table"><thead><tr><th>' . esc_html__('Category', 'multipify-seo-boost') . '</th><th>' . esc_html__('Taxonomy', 'multipify-seo-boost') . '</th><th>' . esc_html__('SEO status', 'multipify-seo-boost') . '</th><th>' . esc_html__('Score', 'multipify-seo-boost') . '</th><th>' . esc_html__('Action', 'multipify-seo-boost') . '</th></tr></thead><tbody>');
  if (!$terms) echo ('<tr><td colspan="5" class="mpseo-priorities-empty">' . esc_html__('No category found.', 'multipify-seo-boost') . '</td></tr>');
  foreach($terms as $term) {
   $values=MPSEO_Taxonomy_SEO::fields($term->term_id,$term->name);
   $saved=get_term_meta($term->term_id,MPSEO_V773_Term_Index::KEY,true);
   $indexed=$saved!=='';
   $score=$indexed?max(0,min(100,(int)$saved)):max(0,min(100,(int)$values['score']));
   $tone=$score<60?'bad':($score<80?'mid':'good');
   $state=$score<60?__('High priority', 'multipify-seo-boost'):($score<80?__('Needs improvement', 'multipify-seo-boost'):__('Optimized', 'multipify-seo-boost'));
   $link=get_edit_term_link($term->term_id,$selected);
   echo '<tr><td><strong>'.esc_html($term->name).'</strong><small>#'.intval($term->term_id).' · '.intval($term->count).' '.esc_html__('item(s)', 'multipify-seo-boost').'</small></td><td>'.esc_html($taxonomies[$selected]->labels->singular_name).'</td><td><span class="mpseo-priorities-status is-'.esc_attr($tone).'">'.esc_html($state).'</span></td><td><span class="mpseo-priorities-score is-'.esc_attr($tone).'">'.intval($score).'<small>/100</small></span>'.(!$indexed?'<small>' . esc_html__('Calculated on display', 'multipify-seo-boost') . '</small>':'').'</td><td>'.($link?'<a class="button" href="'.esc_url($link).'">' . esc_html__('Optimize →', 'multipify-seo-boost') . '</a>':'—').'</td></tr>';
  }
  echo '</tbody></table></div>';
  $pages=(int)ceil($total/20);
  if ($pages>1) {
   // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
   $base=add_query_arg(['page'=>'mpseo-priorities','mpseo_tax'=>$selected,'mpseo_term_search'=>$term_search,'mpseo_term_sort'=>$score_sort?'score':'','mpseo_term_page'=>'%#%','mpseo_type'=>isset($_GET['mpseo_type'])?sanitize_key(wp_unslash($_GET['mpseo_type'])):'','mpseo_band'=>isset($_GET['mpseo_band'])?sanitize_key(wp_unslash($_GET['mpseo_band'])):'','s'=>isset($_GET['s'])?sanitize_text_field(wp_unslash($_GET['s'])):''],admin_url('admin.php'));
   echo ('<nav class="mpseo-priorities-pagination" aria-label="' . esc_attr__('Category pagination', 'multipify-seo-boost') . '">').wp_kses_post(paginate_links(['base'=>$base,'format'=>'','current'=>$term_page,'total'=>$pages,'prev_text'=>esc_html__('← Previous', 'multipify-seo-boost'),'next_text'=>esc_html__('Next →', 'multipify-seo-boost')])).'</nav>';
  }
  echo ('<div class="mpseo-term-index-panel"><strong>' . esc_html__('Analyze category scores', 'multipify-seo-boost') . '</strong><p>' . esc_html__('The analysis runs on demand, in batches of 15 categories. It ranks already analyzed categories from the lowest to the highest score.', 'multipify-seo-boost') . '</p><button type="button" id="mpseo-v773-run" class="button" data-tax="').esc_attr($selected).'" data-nonce="'.esc_attr(wp_create_nonce('mpseo_v773_index_terms')).'">' . esc_html__('Analyze this taxonomy', 'multipify-seo-boost') . '</button> <span id="mpseo-v773-progress" role="status" aria-live="polite"></span></div>';
  echo ('<p class="mpseo-priorities-footnote">' . esc_html__('In score mode, only categories already indexed are included. Sorting by name includes all categories. The index is updated when categories are saved.', 'multipify-seo-boost') . '</p></section>');
 }

}
