<?php
if (!defined('ABSPATH')) exit;
/**
 * V53 Google tools (Search Console connection required):
 * - Real index status of a URL (URL Inspection API) on the "URL check" page.
 * - Keyword tracking: position, clicks and impressions of chosen keywords, with history.
 */
final class MPSEO_V53_Google {
 const KW='mpseo_v53_keywords',HIST='mpseo_v53_kw_history';
 static function init(){
  add_action('admin_menu',[__CLASS__,'menu'],61);
  add_action('wp_ajax_mpseo_v53_inspect',[__CLASS__,'ajax_inspect']);
  add_action('admin_post_mpseo_v53_keywords',[__CLASS__,'save_keywords']);
  add_action('mpseo_v53_daily',[__CLASS__,'refresh_keywords']);
  add_action('admin_enqueue_scripts',[__CLASS__,'assets']);
  add_action('all_admin_notices',[__CLASS__,'inspector_panel'],20);
 }
 static function connected(){return class_exists('MPSEO_Search_Console')&&MPSEO_Search_Console::connected();}
 static function property(){return MPSEO_Core::setting('gsc_property')?:home_url('/');}
 static function api($url,$body){
  $tok=class_exists('MPSEO_Search_Console')?MPSEO_Search_Console::access_token():'';
  if(!$tok)return new WP_Error('not_connected',__('Connect Google Search Console first (Settings › Connections).','multipify-seo-boost'));
  $r=wp_remote_post($url,['timeout'=>25,'headers'=>['Authorization'=>'Bearer '.$tok,'Content-Type'=>'application/json'],'body'=>wp_json_encode($body)]);
  if(is_wp_error($r))return $r;
  $d=json_decode(wp_remote_retrieve_body($r),true);
  if(wp_remote_retrieve_response_code($r)>=300)return new WP_Error('gsc',sanitize_text_field((string)($d['error']['message']??__('Search Console error','multipify-seo-boost'))));
  return is_array($d)?$d:[];
 }

 /* ===================== URL Inspection ===================== */
 static function inspect($url){
  $d=self::api('https://searchconsole.googleapis.com/v1/urlInspection/index:inspect',['inspectionUrl'=>$url,'siteUrl'=>self::property()]);
  if(is_wp_error($d))return $d;
  $i=$d['inspectionResult']['indexStatusResult']??[];
  $out=['verdict'=>(string)($i['verdict']??''),'coverage'=>(string)($i['coverageState']??''),'robots'=>(string)($i['robotsTxtState']??''),'indexing'=>(string)($i['indexingState']??''),'last_crawl'=>(string)($i['lastCrawlTime']??''),'google_canonical'=>(string)($i['googleCanonical']??''),'user_canonical'=>(string)($i['userCanonical']??''),'checked'=>time()];
  $cache=(array)get_option('mpseo_v53_inspections',[]);$cache[md5($url)]=$out+['url'=>$url];
  update_option('mpseo_v53_inspections',array_slice($cache,-200,null,true),false);
  return $out;
 }
 static function ajax_inspect(){
  check_ajax_referer('mpseo_v53_inspect','nonce');
  if(!current_user_can('manage_options'))wp_send_json_error(__('Access denied','multipify-seo-boost'),403);
  $url=isset($_POST['url'])&&is_string($_POST['url'])?esc_url_raw(wp_unslash($_POST['url'])):'';
  if($url===''||wp_parse_url($url,PHP_URL_HOST)!==wp_parse_url(home_url(),PHP_URL_HOST))wp_send_json_error(__('Enter an address of this site.','multipify-seo-boost'));
  $r=self::inspect($url);
  if(is_wp_error($r))wp_send_json_error($r->get_error_message());
  wp_send_json_success($r+['verdict_label'=>self::verdict_label($r['verdict']),'last_crawl_label'=>$r['last_crawl']?wp_date(get_option('date_format').' '.get_option('time_format'),strtotime($r['last_crawl'])):'—']);
 }
 static function verdict_label($v){return ['PASS'=>__('Indexed in Google','multipify-seo-boost'),'NEUTRAL'=>__('Not indexed','multipify-seo-boost'),'FAIL'=>__('Problem detected','multipify-seo-boost'),'PARTIAL'=>__('Partially valid','multipify-seo-boost')][$v]??__('Unknown','multipify-seo-boost');}
 static function assets(){
  $page=class_exists('MPSEO_V800_Studio')?MPSEO_V800_Studio::current():'';
  if($page!=='mpseo-indexing-inspector')return;
  wp_enqueue_script('mpseo-inspect-v53',plugins_url('assets/inspect-v53.js',MPSEO_FILE),[],MPSEO_VERSION,true);
  wp_localize_script('mpseo-inspect-v53','MPSEOInspect',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('mpseo_v53_inspect'),'l'=>['checking'=>__('Checking with Google…','multipify-seo-boost'),'status'=>__('Status','multipify-seo-boost'),'coverage'=>__('Coverage','multipify-seo-boost'),'crawl'=>__('Last crawl','multipify-seo-boost'),'canonical'=>__('Canonical chosen by Google','multipify-seo-boost'),'robots'=>'robots.txt','error'=>__('Error','multipify-seo-boost')]]);
 }
 static function inspector_panel(){
  $page=class_exists('MPSEO_V800_Studio')?MPSEO_V800_Studio::current():'';
  if($page!=='mpseo-indexing-inspector'||!current_user_can('manage_options'))return;
  echo '<section class="mpseo-v46-card mpseo-v53-inspect" style="margin:20px 24px 0;max-width:1400px;box-sizing:border-box"><div class="mpseo-v46-card-heading"><h2><span class="dashicons dashicons-google"></span> '.esc_html__('Index status in Google','multipify-seo-boost').'</h2><span class="mpseo-v46-pill">Search Console</span></div>';
  if(!self::connected()){echo '<p>'.esc_html__('Connect Google Search Console to see whether each page is really indexed, when Google last crawled it and which canonical it chose.','multipify-seo-boost').' <a href="'.esc_url(admin_url('admin.php?page=mpseo-connections')).'">'.esc_html__('Connect','multipify-seo-boost').' →</a></p></section>';return;}
  echo '<p>'.esc_html__('Ask Google for the real status of a page (URL Inspection API, about 2,000 checks per day).','multipify-seo-boost').'</p><form data-mpseo-inspect style="display:flex;gap:8px;flex-wrap:wrap"><input type="url" required class="regular-text" style="flex:1;min-width:280px" placeholder="'.esc_attr(home_url('/')).'" value="'.esc_attr(home_url('/')).'"><button class="button button-primary" type="submit">'.esc_html__('Check in Google','multipify-seo-boost').'</button></form><div data-mpseo-inspect-result style="margin-top:12px"></div>';
  $cache=array_reverse((array)get_option('mpseo_v53_inspections',[]));
  if($cache){
   echo '<h3 style="margin-top:18px">'.esc_html__('Latest checks','multipify-seo-boost').'</h3><table class="widefat striped"><thead><tr><th>URL</th><th>'.esc_html__('Status','multipify-seo-boost').'</th><th>'.esc_html__('Coverage','multipify-seo-boost').'</th><th>'.esc_html__('Last crawl','multipify-seo-boost').'</th></tr></thead><tbody>';
   foreach(array_slice($cache,0,15) as $c)echo '<tr><td><code>'.esc_html((string)$c['url']).'</code></td><td>'.esc_html(self::verdict_label((string)$c['verdict'])).'</td><td>'.esc_html((string)$c['coverage']).'</td><td>'.esc_html($c['last_crawl']?wp_date(get_option('date_format'),strtotime((string)$c['last_crawl'])):'—').'</td></tr>';
   echo '</tbody></table>';
  }
  echo '</section>';
 }

 /* ===================== Keyword tracking ===================== */
 static function menu(){add_submenu_page('mpseo-dashboard',__('Keyword tracking','multipify-seo-boost'),__('Keyword tracking','multipify-seo-boost'),MPSEO_Access::CAP_MANAGE,'mpseo-keywords',[__CLASS__,'page']);}
 static function keywords(){$k=get_option(self::KW,[]);return is_array($k)?array_values($k):[];}
 static function save_keywords(){
  if(!current_user_can(MPSEO_Access::CAP_MANAGE))wp_die(esc_html__('Access denied','multipify-seo-boost'));
  check_admin_referer('mpseo_v53_keywords');
  $do=isset($_POST['do'])&&is_string($_POST['do'])?sanitize_key(wp_unslash($_POST['do'])):'add';
  $list=self::keywords();
  if($do==='add'){
   $raw=isset($_POST['keywords'])&&is_string($_POST['keywords'])?sanitize_textarea_field(wp_unslash($_POST['keywords'])):'';
   foreach(preg_split('/[\r\n,]+/',$raw) as $k){$k=mpseo_lower(trim($k));if($k!==''&&mb_strlen($k)<=100&&!in_array($k,$list,true))$list[]=$k;}
   $list=array_slice($list,0,100);
  }elseif($do==='remove'){$k=isset($_POST['keyword'])&&is_string($_POST['keyword'])?sanitize_text_field(wp_unslash($_POST['keyword'])):'';$list=array_values(array_diff($list,[$k]));}
  update_option(self::KW,$list,false);
  if($do==='add'||$do==='refresh')self::refresh_keywords();
  wp_safe_redirect(admin_url('admin.php?page=mpseo-keywords'));exit;
 }
 /** Fetches the last 28 days for every tracked keyword and stores a daily history point. */
 static function refresh_keywords(){
  $list=self::keywords();if(!$list||!self::connected())return;
  $site=self::property();
  $d=self::api('https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($site).'/searchAnalytics/query',['startDate'=>gmdate('Y-m-d',strtotime('-28 days')),'endDate'=>gmdate('Y-m-d',strtotime('-1 day')),'dimensions'=>['query'],'rowLimit'=>25000,
   'dimensionFilterGroups'=>[['groupType'=>'or','filters'=>array_map(function($k){return ['dimension'=>'query','operator'=>'equals','expression'=>$k];},array_slice($list,0,100))]]]);
  if(is_wp_error($d))return;
  $hist=(array)get_option(self::HIST,[]);$day=gmdate('Y-m-d');
  foreach($list as $k)$hist[$k][$day]=['position'=>null,'clicks'=>0,'impressions'=>0];
  foreach((array)($d['rows']??[]) as $r){$k=mpseo_lower((string)($r['keys'][0]??''));if(!isset($hist[$k]))continue;$hist[$k][$day]=['position'=>round((float)$r['position'],1),'clicks'=>(int)$r['clicks'],'impressions'=>(int)$r['impressions']];}
  foreach($hist as $k=>$points){if(!in_array($k,$list,true)){unset($hist[$k]);continue;}ksort($points);$hist[$k]=array_slice($points,-90,null,true);}
  update_option(self::HIST,$hist,false);update_option('mpseo_v53_kw_checked',time(),false);
 }
 static function sparkline($points){
  $vals=array_values(array_filter(array_map(function($p){return $p['position'];},$points),function($v){return $v!==null;}));
  if(count($vals)<2)return '';
  $w=120;$h=30;$max=max($vals);$min=min($vals);$range=max(1,$max-$min);$n=count($vals);$pts=[];
  foreach($vals as $i=>$v)$pts[]=round($i*($w/($n-1)),1).','.round(3+($v-$min)/$range*($h-6),1); // lower position = higher on the chart
  return '<svg width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'" aria-hidden="true"><polyline fill="none" stroke="#6d5cf6" stroke-width="2" points="'.esc_attr(implode(' ',$pts)).'"/></svg>';
 }
 static function page(){
  if(!current_user_can(MPSEO_Access::CAP_MANAGE))wp_die(esc_html__('Access denied','multipify-seo-boost'));
  $list=self::keywords();$hist=(array)get_option(self::HIST,[]);$checked=(int)get_option('mpseo_v53_kw_checked',0);
  echo '<div class="wrap mpseo mpseo-keywords">';
  if(!self::connected())echo '<div class="notice notice-warning inline"><p>'.esc_html__('Connect Google Search Console to measure the positions of your keywords.','multipify-seo-boost').' <a href="'.esc_url(admin_url('admin.php?page=mpseo-connections')).'">'.esc_html__('Connect','multipify-seo-boost').' →</a></p></div>';
  echo '<section class="mpseo-v46-card" style="margin-bottom:18px"><div class="mpseo-v46-card-heading"><h2><span class="dashicons dashicons-plus-alt"></span> '.esc_html__('Add keywords','multipify-seo-boost').'</h2><span class="mpseo-v46-pill">'.intval(count($list)).' / 100</span></div>';
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="mpseo_v53_keywords"><input type="hidden" name="do" value="add">';wp_nonce_field('mpseo_v53_keywords');
  echo '<textarea name="keywords" rows="3" class="large-text" placeholder="'.esc_attr__('One keyword per line, exactly as people search it','multipify-seo-boost').'"></textarea><p><button class="button button-primary" type="submit">'.esc_html__('Track these keywords','multipify-seo-boost').'</button></p></form></section>';
  echo '<section class="mpseo-v46-card"><div class="mpseo-v46-card-heading"><h2><span class="dashicons dashicons-chart-line"></span> '.esc_html__('Positions in Google (28 days)','multipify-seo-boost').'</h2>';
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="mpseo_v53_keywords"><input type="hidden" name="do" value="refresh">';wp_nonce_field('mpseo_v53_keywords');echo '<button class="button" type="submit">'.esc_html__('Update now','multipify-seo-boost').'</button></form></div>';
  /* translators: %s: date and time. */
  if($checked)echo '<p class="description">'.esc_html(sprintf(__('Updated automatically every day. Last update: %s','multipify-seo-boost'),wp_date(get_option('date_format').' '.get_option('time_format'),$checked))).'</p>';
  if(!$list){echo '<p>'.esc_html__('No keyword tracked yet.','multipify-seo-boost').'</p></section></div>';return;}
  echo '<table class="widefat striped"><thead><tr><th>'.esc_html__('Keyword','multipify-seo-boost').'</th><th>'.esc_html__('Position','multipify-seo-boost').'</th><th>'.esc_html__('Change','multipify-seo-boost').'</th><th>'.esc_html__('Clicks','multipify-seo-boost').'</th><th>'.esc_html__('Impressions','multipify-seo-boost').'</th><th>'.esc_html__('Trend','multipify-seo-boost').'</th><th></th></tr></thead><tbody>';
  foreach($list as $k){
   $pts=(array)($hist[$k]??[]);$last=$pts?end($pts):null;$prev=count($pts)>1?array_values($pts)[count($pts)-2]:null;
   $pos=$last['position']??null;$delta=($pos!==null&&isset($prev['position']))?round($prev['position']-$pos,1):null;
   $dl=$delta===null?'—':($delta>0?'<span style="color:#16a34a">▲ '.esc_html(number_format_i18n($delta,1)).'</span>':($delta<0?'<span style="color:#dc2626">▼ '.esc_html(number_format_i18n(abs($delta),1)).'</span>':'='));
   echo '<tr><td><strong>'.esc_html($k).'</strong></td><td>'.($pos!==null?esc_html(number_format_i18n($pos,1)):'<span title="'.esc_attr__('No impression in the last 28 days','multipify-seo-boost').'">—</span>').'</td><td>'.$dl.'</td><td>'.intval($last['clicks']??0).'</td><td>'.intval($last['impressions']??0).'</td><td>'.self::sparkline($pts).'</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $dl and the sparkline are built from escaped numbers.
   echo '<td><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="mpseo_v53_keywords"><input type="hidden" name="do" value="remove"><input type="hidden" name="keyword" value="'.esc_attr($k).'">';wp_nonce_field('mpseo_v53_keywords');echo '<button class="button-link-delete" type="submit">'.esc_html__('Remove','multipify-seo-boost').'</button></form></td></tr>';
  }
  echo '</tbody></table></section></div>';
 }
}
MPSEO_V53_Google::init();
