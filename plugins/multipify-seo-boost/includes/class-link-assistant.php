<?php
if (!defined('ABSPATH')) exit;
class MPSEO_Link_Assistant {
 static function init(){ add_action('wp_ajax_mpseo_link_suggestions',[__CLASS__,'ajax']); }
 static function types(){ $t=get_post_types(['public'=>true],'names'); unset($t['attachment']); return array_values($t); }
 static function internal_links($html){
  $host=wp_parse_url(home_url(),PHP_URL_HOST); $out=[];
  if(preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is',(string)$html,$m,PREG_SET_ORDER)) foreach($m as $a){
   $url=html_entity_decode($a[1]); $h=wp_parse_url($url,PHP_URL_HOST); if($h && strtolower($h)!==strtolower($host))continue;
   $out[]=['url'=>$url,'anchor'=>trim(wp_strip_all_tags($a[2]))];
  } return $out;
 }
 static function inbound_map($posts){
  if(class_exists('MPSEO_V49_Scalability')){$ids=array_map(function($p){return $p->ID;},$posts);$c=MPSEO_V49_Scalability::counts($ids);$map=[];foreach($ids as $id)$map[$id]=(int)($c[$id]['in']??0);return $map;}
  $map=[]; foreach($posts as $p)$map[$p->ID]=0; foreach($posts as $p) foreach(self::internal_links($p->post_content) as $l){$id=url_to_postid($l['url']);if($id&&isset($map[$id]))$map[$id]++;} return $map;
 }
 static function is_cornerstone($id){return get_post_meta($id,MPSEO_Meta::C,true)==='1';}
 static function stopwords(){return array_flip(['comment','choisir','votre','notre','votres','notres','avec','pour','dans','sans','entre','plus','moins','tous','toutes','toute','cette','celle','ceux','leurs','leur','elles','alors','ainsi','aussi','apres','avant','depuis','encore','autre','autres','faire','etre','avoir','quand','quelle','quelles','quels','chez','guide','conseils','conseil','meilleur','meilleure','meilleurs','about','which','their','there','these','those','where','while','would','could','should','other','after','before','first','being','because']);}
 /** Distinctive words of a text (accents removed, 4+ letters, without common words), most frequent first. */
 static function key_tokens($text,$max=12){
  $stop=self::stopwords();$count=[];
  foreach(MPSEO_Content_Intelligence::words(MPSEO_Content_Intelligence::normalize($text)) as $w){if(mb_strlen($w)<4||isset($stop[$w])||is_numeric($w))continue;$count[$w]=($count[$w]??0)+1;}
  arsort($count);return array_slice(array_keys($count),0,$max);
 }
 /**
  * Suggestions ranked by relevance. Candidates come from the given pool PLUS a targeted search over all titles
  * (so older relevant content is found on large sites). A candidate whose keyword/title already appears in the
  * source text gets a bonus: the link can be added on existing words.
  */
 static function suggestions($post,$posts,$limit=5){
  $kw=(string)get_post_meta($post->ID,MPSEO_Meta::K,true);
  $source_text=MPSEO_Content_Intelligence::normalize(wp_strip_all_tags($post->post_content));
  $tokens=self::key_tokens($post->post_title.' '.$kw.' '.$kw.' '.wp_strip_all_tags($post->post_content));
  $existing=[];foreach(self::internal_links($post->post_content) as $l){$id=url_to_postid($l['url']);if($id)$existing[$id]=1;}
  $pool=[];foreach((array)$posts as $p)$pool[$p->ID]=$p;
  foreach(array_slice($tokens,0,6) as $t){
   $q=new WP_Query(['post_type'=>self::types(),'post_status'=>'publish','posts_per_page'=>25,'s'=>$t,'search_columns'=>['post_title','post_excerpt'],'fields'=>'ids','no_found_rows'=>true,'ignore_sticky_posts'=>true,'orderby'=>'relevance']);
   foreach($q->posts as $id){if(!isset($pool[$id])){$p=get_post($id);if($p)$pool[$id]=$p;}}
  }
  // Also match the SEO keyword / SEO title fields of other contents (one query for the 3 main words).
  $meta_or=['relation'=>'OR'];foreach(array_slice($tokens,0,3) as $t){$meta_or[]=['key'=>MPSEO_Meta::K,'value'=>$t,'compare'=>'LIKE'];$meta_or[]=['key'=>MPSEO_Meta::T,'value'=>$t,'compare'=>'LIKE'];}
  if(count($meta_or)>1){
   // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- on-demand editor request, limited to 40 results.
   $ids=get_posts(['post_type'=>self::types(),'post_status'=>'publish','numberposts'=>40,'fields'=>'ids','no_found_rows'=>true,'meta_query'=>$meta_or]);
   foreach($ids as $id){if(!isset($pool[$id])){$p=get_post($id);if($p)$pool[$id]=$p;}}
  }
  if($pool)update_postmeta_cache(array_keys($pool));
  $rows=[];
  foreach($pool as $p){
   if($p->ID===$post->ID||isset($existing[$p->ID]))continue;
   $pkw=(string)get_post_meta($p->ID,MPSEO_Meta::K,true);
   $seo_title=(string)get_post_meta($p->ID,MPSEO_Meta::T,true);
   $hay=MPSEO_Content_Intelligence::normalize($p->post_title.' '.$seo_title.' '.$pkw);
   $relevance=0;foreach($tokens as $i=>$t){if(strpos($hay,$t)!==false)$relevance+=($i<3?2:1);}
   if(!$relevance)continue;
   $anchor=$pkw!==''?$pkw:$p->post_title;
   $in_text=$pkw!==''&&strpos($source_text,MPSEO_Content_Intelligence::normalize($pkw))!==false;
   if($kw!==''&&$pkw!==''&&MPSEO_Content_Intelligence::normalize($kw)===MPSEO_Content_Intelligence::normalize($pkw))$relevance=max(1,$relevance-2); // same target keyword: risk of cannibalisation, not a great link
   $pillar=self::is_cornerstone($p->ID);
   $rows[]=['id'=>$p->ID,'title'=>$p->post_title,'url'=>get_permalink($p),'score'=>$relevance+($pillar?2:0)+($in_text?3:0),'relevance'=>$relevance,'cornerstone'=>$pillar,'anchor'=>$anchor,'anchor_in_text'=>$in_text];
  }
  usort($rows,function($a,$b){return $b['score']<=>$a['score'];});
  return array_slice($rows,0,$limit);
 }
 static function ajax(){check_ajax_referer('mpseo','nonce');$id=isset($_POST['post_id'])&&!is_array($_POST['post_id'])?absint(wp_unslash($_POST['post_id'])):0;if(!$id||!current_user_can('edit_post',$id))wp_send_json_error(__('Access denied', 'multipify-seo-boost'));$posts=get_posts(['post_type'=>self::types(),'post_status'=>'publish','numberposts'=>200]);$p=get_post($id);wp_send_json_success(self::suggestions($p,$posts,10));}
 static function page(){
  $posts=get_posts(['post_type'=>self::types(),'post_status'=>'publish','numberposts'=>100,'orderby'=>'modified','order'=>'DESC']);$in=self::inbound_map($posts);$indexed=class_exists('MPSEO_V49_Scalability')?MPSEO_V49_Scalability::counts(array_map(function($p){return $p->ID;},$posts)):[];$orphans=0;$weak=0;$pillars=0;$pillar_weak=0;
  foreach($posts as $p){$out=isset($indexed[$p->ID])?(int)$indexed[$p->ID]['out']:count(self::internal_links($p->post_content));$incoming=(int)($in[$p->ID]??0);if($incoming===0)$orphans++;if($out===0)$weak++;if(self::is_cornerstone($p->ID)){$pillars++;if($incoming<3)$pillar_weak++;}}
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only listing filters.
  $filter=isset($_GET['mpseo_link_filter']) && is_string($_GET['mpseo_link_filter'])?sanitize_key(wp_unslash($_GET['mpseo_link_filter'])):'all';if(!in_array($filter,['all','cornerstone','orphan'],true))$filter='all';$search=isset($_GET['link_s']) && is_string($_GET['link_s'])?sanitize_text_field(wp_unslash($_GET['link_s'])):'';
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $filtered=array_values(array_filter($posts,function($p)use($filter,$in,$search){$incoming=(int)($in[$p->ID]??0);$pillar=self::is_cornerstone($p->ID);$ok=$filter==='all'||($filter==='cornerstone'&&$pillar)||($filter==='orphan'&&$incoming===0);if($ok&&$search!=='')$ok=stripos($p->post_title,$search)!==false;return $ok;}));$paged=min(100000,max(1,absint(isset($_GET['linkp']) && is_scalar($_GET['linkp'])?wp_unslash($_GET['linkp']):1)));$per=MPSEO_V61_UI::per_page('link_per_page',20);$display_rows=array_slice($filtered,($paged-1)*$per,$per);
  $base=admin_url('admin.php?page=mpseo-links');
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Informational notice only, no state change.
  if(isset($_GET['mpseo_bulk_msg']) && is_string($_GET['mpseo_bulk_msg']))echo '<div class="notice notice-success inline"><p>'.esc_html(sanitize_text_field(wp_unslash($_GET['mpseo_bulk_msg']))).'</p></div>';
  echo ('<div class="wrap mpseo mpseo-app mpseo-ux-links"><header class="mpseo-ux-section-heading"><span class="mpseo-ux-kicker">' . esc_html__('INTERNAL LINKING', 'multipify-seo-boost') . '</span><h1>' . esc_html__('Link assistant', 'multipify-seo-boost') . '</h1><p>' . esc_html__('Identify isolated content, strengthen your cornerstone pages and review suggestions before editing your posts.', 'multipify-seo-boost') . '</p></header><div class="mpseo-ux-tip"><strong>' . esc_html__('Where to start?', 'multipify-seo-boost') . '</strong><span>' . esc_html__('Spot content with few incoming links, then add relevant contextual links from related pages. Rebuild the index after major changes.', 'multipify-seo-boost') . '</span></div><p><button class="button" id="mpseo-rebuild-links">' . esc_html__('Rebuild the link index', 'multipify-seo-boost') . '</button> <span id="mpseo-rebuild-links-status"></span></p><p>' . esc_html__('Analyzes internal linking and gives special priority to cornerstone content: strategic pages must receive enough contextual links from the rest of the site.', 'multipify-seo-boost') . '</p><div class="cards"><div class="card"><b>' . esc_html__('Analyzed content', 'multipify-seo-boost') . '</b><strong>').esc_html((string)count($posts)).'</strong></div><div class="card"><b>' . esc_html__('Cornerstone content', 'multipify-seo-boost') . '</b><strong>'.esc_html((string)$pillars).'</strong></div><div class="card"><b>' . esc_html__('Under-linked cornerstones', 'multipify-seo-boost') . '</b><strong>'.esc_html((string)$pillar_weak).'</strong></div><div class="card"><b>' . esc_html__('No incoming link', 'multipify-seo-boost') . '</b><strong>'.esc_html((string)$orphans).'</strong></div><div class="card"><b>' . esc_html__('No outgoing link', 'multipify-seo-boost') . '</b><strong>'.esc_html((string)$weak).'</strong></div></div>';
  echo ('<section class="mpseo-v74-insights" aria-label="' . esc_attr__('Linking priorities', 'multipify-seo-boost') . '"><div class="mpseo-v74-insight"><span class="mpseo-v74-dot critical"></span><div><strong>').intval($orphans).' ' . esc_html__('orphan pages', 'multipify-seo-boost') . '</strong><small>' . esc_html__('High priority · no incoming link detected', 'multipify-seo-boost') . '</small></div></div><div class="mpseo-v74-insight"><span class="mpseo-v74-dot warning"></span><div><strong>'.intval($pillar_weak).' ' . esc_html__('cornerstones to strengthen', 'multipify-seo-boost') . '</strong><small>' . esc_html__('Add contextual links to these pages', 'multipify-seo-boost') . '</small></div></div><div class="mpseo-v74-insight"><span class="mpseo-v74-dot good"></span><div><strong>'.intval(max(0,count($posts)-$orphans)).' ' . esc_html__('linked pages', 'multipify-seo-boost') . '</strong><small>' . esc_html__('At least one incoming link detected', 'multipify-seo-boost') . '</small></div></div></section>';
  echo '<form class="mpseo-toolbar" method="get"><input type="hidden" name="page" value="mpseo-links"><div class="mpseo-search"><span>⌕</span><input name="link_s" value="'.esc_attr($search).'" placeholder="' . esc_attr__('Search content…', 'multipify-seo-boost') . '"></div><select name="mpseo_link_filter"><option value="all" '.selected($filter,'all',false).'>' . esc_html__('All content', 'multipify-seo-boost') . '</option><option value="cornerstone" '.selected($filter,'cornerstone',false).'>' . esc_html__('Cornerstone content', 'multipify-seo-boost') . '</option><option value="orphan" '.selected($filter,'orphan',false).'>' . esc_html__('Orphan content', 'multipify-seo-boost') . '</option></select><button class="button">' . esc_html__('Filter', 'multipify-seo-boost') . '</button>'.(($search!==''||$filter!=='all')?'<a class="button" href="'.esc_url($base).'">' . esc_html__('Reset', 'multipify-seo-boost') . '</a>':'').'</form>';
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="mpseo_v70_links_bulk">'.wp_kses(wp_nonce_field('mpseo_v70_links_bulk','_wpnonce',true,false),['input'=>['type'=>true,'id'=>true,'name'=>true,'value'=>true]]).'<div class="mpseo-bulkbar" data-mpseo-bulkbar><strong><span data-mpseo-selected>0</span> ' . esc_html__('selected', 'multipify-seo-boost') . '</strong><select name="bulk_action"><option value="">' . esc_html__('Bulk action…', 'multipify-seo-boost') . '</option><option value="cornerstone_on">' . esc_html__('Mark as cornerstone', 'multipify-seo-boost') . '</option><option value="cornerstone_off">' . esc_html__('Remove cornerstone status', 'multipify-seo-boost') . '</option></select><button class="button">' . esc_html__('Apply', 'multipify-seo-boost') . '</button></div><div class="mpseo-table-card"><table class="widefat mpseo-table"><thead><tr><th class="mpseo-check-col"><input type="checkbox" data-mpseo-select-all></th><th>' . esc_html__('Content', 'multipify-seo-boost') . '</th><th>' . esc_html__('Priority', 'multipify-seo-boost') . '</th><th>' . esc_html__('Incoming', 'multipify-seo-boost') . '</th><th>' . esc_html__('Outgoing', 'multipify-seo-boost') . '</th><th>' . esc_html__('Linking health', 'multipify-seo-boost') . '</th><th>' . esc_html__('Outgoing anchors', 'multipify-seo-boost') . '</th><th>' . esc_html__('Suggestions', 'multipify-seo-boost') . '</th></tr></thead><tbody>';
  foreach($display_rows as $p){$incoming=(int)($in[$p->ID]??0);$pillar=self::is_cornerstone($p->ID);$links=self::internal_links($p->post_content);$out=isset($indexed[$p->ID])?(int)$indexed[$p->ID]['out']:count($links);$anchors=array_values(array_filter(array_unique(array_map(function($x){return $x['anchor'];},$links))));$s=self::suggestions($p,$posts,3);$health=$incoming===0?__('Orphan', 'multipify-seo-boost'):($pillar&&$incoming<3?__('Needs strengthening', 'multipify-seo-boost'):($out===0?__('Poorly connected', 'multipify-seo-boost'):__('Fair', 'multipify-seo-boost')));echo '<tr><td class="mpseo-check-col"><input type="checkbox" name="selected[]" value="'.intval($p->ID).'" data-mpseo-select-row></td><td><a href="'.esc_url(get_edit_post_link($p->ID)).'"><strong>'.esc_html($p->post_title).'</strong></a><br><small>'.esc_html(get_post_type($p)).'</small></td><td>'.($pillar?'<span class="pill">' . esc_html__('Cornerstone', 'multipify-seo-boost') . '</span>':esc_html__('Standard', 'multipify-seo-boost')).'</td><td>'.esc_html((string)$incoming).'</td><td>'.esc_html((string)$out).'</td><td><strong>'.esc_html($health).'</strong>'.($pillar&&$incoming<3?'<br><small>' . esc_html__('Aim for several relevant contextual links to this page.', 'multipify-seo-boost') . '</small>':'').'</td><td>'.esc_html(implode(', ',array_slice($anchors,0,4))?:'—').'</td><td>';if(!$s)echo '—';else foreach($s as $x)echo '<div>'.(!empty($x['cornerstone'])?'<span class="pill">' . esc_html__('Cornerstone', 'multipify-seo-boost') . '</span> ':'').'<a href="'.esc_url($x['url']).'" target="_blank" rel="noopener">'.esc_html($x['title']).'</a> <small>' . esc_html__('anchor:', 'multipify-seo-boost') . ' '.esc_html($x['anchor']).(!empty($x['anchor_in_text'])?' · <strong>' . esc_html__('already present in the text', 'multipify-seo-boost') . '</strong>':'').'</small></div>';echo '</td></tr>';}
  echo '</tbody></table></div></form>';MPSEO_V61_UI::pagination($paged,(int)ceil(count($filtered)/$per),count($filtered),$per,['page_key'=>'linkp','per_key'=>'link_per_page','label'=>__('items', 'multipify-seo-boost')]);MPSEO_Inline_Assets::script('jQuery(function($){$("#mpseo-rebuild-links").on("click",function(){var b=$(this).prop("disabled",true),p=1,st=$("#mpseo-rebuild-links-status");function step(){$.post(MPSEO.ajax,{action:"mpseo_links_rebuild",nonce:MPSEO.nonce,page:p},function(r){if(!r.success){st.text("'.esc_js(__('Error', 'multipify-seo-boost')).'");b.prop("disabled",false);return;}st.text("'.esc_js(__('Batch', 'multipify-seo-boost')).' "+p+" / "+r.data.pages);if(r.data.done){st.text("'.esc_js(__('Index rebuilt.', 'multipify-seo-boost')).'");b.prop("disabled",false);}else{p++;step();}});}step();});});');echo '<p class="description">' . esc_html__('The count covers links found in the analyzed editorial content. Menus, widgets, dynamic blocks and some page builders may not be counted. The “cornerstone” status does not directly improve rankings: it helps organize your linking strategy.', 'multipify-seo-boost') . '</p></div>';
 }
}
