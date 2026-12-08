<?php
if (!defined('ABSPATH')) exit;
class MPSEO_Site_Audit {
 static function init(){
  add_action('wp_ajax_mpseo_audit_start',[__CLASS__,'start']);
  add_action('wp_ajax_mpseo_audit_url',[__CLASS__,'scan']);
  add_action('wp_ajax_mpseo_audit_fix_meta',[__CLASS__,'fix_meta']);
  add_action('wp_ajax_mpseo_audit_links',[__CLASS__,'scan_links']);
  add_action('wp_ajax_mpseo_audit_bulk_fix',[__CLASS__,'bulk_fix']);
 }
 static function urls(){
  $ids=get_posts(['post_type'=>'any','post_status'=>'publish','posts_per_page'=>200,'fields'=>'ids','orderby'=>'modified','order'=>'DESC']);
  $urls=[home_url('/')]; foreach($ids as $id){$u=get_permalink($id);if($u)$urls[]=$u;} return array_values(array_unique($urls));
 }
 static function start(){check_ajax_referer('mpseo','nonce');if(!MPSEO_Access::can(MPSEO_Access::CAP_AUDIT))wp_send_json_error(__('Permission denied', 'multipify-seo-boost'));wp_send_json_success(['urls'=>self::urls()]);}
 static function same_host($url){
  if(!is_string($url))return false;
  $a=wp_parse_url(home_url('/'));$b=wp_parse_url($url);
  if(!is_array($a)||!is_array($b)||empty($b['host'])||empty($b['scheme']))return false;
  if(isset($b['user'])||isset($b['pass']))return false;
  $scheme=strtolower($b['scheme']);
  if(!in_array($scheme,['http','https'],true))return false;
  if($scheme!==strtolower($a['scheme']??''))return false;
  if(strtolower($b['host'])!==strtolower($a['host']??''))return false;
  $expected_port=isset($a['port'])?(int)$a['port']:($scheme==='https'?443:80);
  $actual_port=isset($b['port'])?(int)$b['port']:($scheme==='https'?443:80);
  return $expected_port===$actual_port;
 }
 /**
  * Scan several URLs of this site, one after the other, with the WordPress HTTP API.
  * Results keep the order of $urls.
  */
 static function scan_many($urls){
  $urls=array_values(array_filter(array_map('esc_url_raw',(array)$urls),function($u){return $u&&self::same_host($u);}));
  if(!$urls)return [];
  return array_map([__CLASS__,'scan_url'],$urls);
 }
 /**
  * Download a page of this site. Redirects are not followed automatically:
  * each Location is resolved, checked against same_host() and only then requested (3 hops maximum).
  */
 static function fetch($url,$args=[]){
  $args=wp_parse_args($args,['timeout'=>10,'user-agent'=>'Multipify-SEO-Boost-Audit/'.MPSEO_VERSION]);
  $args['redirection']=0;
  $cur=$url;
  for($hop=0;$hop<=3;$hop++){
   if(!self::same_host($cur))return new WP_Error('invalid_url',__('URL not allowed', 'multipify-seo-boost'));
   $r=wp_safe_remote_get($cur,$args);
   if(is_wp_error($r))return $r;
   $code=(int)wp_remote_retrieve_response_code($r);
   if(!in_array($code,[301,302,303,307,308],true))return $r;
   $loc=wp_remote_retrieve_header($r,'location');
   if(is_array($loc))$loc=end($loc);
   $next=$loc?self::normalize_internal_url((string)$loc,$cur):'';
   if($next==='')return $r;
   $cur=$next;
  }
  return new WP_Error('too_many_redirects',__('Too many redirects', 'multipify-seo-boost'));
 }
 static function scan_url($url){
  $url=esc_url_raw($url); if(!$url||!self::same_host($url))return new WP_Error('invalid_url',__('URL not allowed', 'multipify-seo-boost'));
  $started=microtime(true);
  $r=self::fetch($url);
  if(is_wp_error($r))return ['url'=>$url,'status'=>0,'error'=>$r->get_error_message(),'issues'=>[__('URL unreachable', 'multipify-seo-boost')],'time_ms'=>(int)round((microtime(true)-$started)*1000)];
  return self::analyze($url,(int)wp_remote_retrieve_response_code($r),(string)wp_remote_retrieve_body($r),(int)round((microtime(true)-$started)*1000));
 }
 /** SEO analysis of an already downloaded page. */
 static function analyze($url,$status,$html,$time_ms){
  $out=['url'=>$url,'status'=>$status,'title'=>'','description'=>'','h1'=>0,'canonical'=>'','robots'=>'','internal'=>0,'external'=>0,'broken_hint'=>$status>=400,'issues'=>[],'images'=>0,'images_no_alt'=>0,'words'=>0,'time_ms'=>(int)$time_ms,'post_id'=>(int)url_to_postid($url)];
  if($status>=400)$out['issues'][]='HTTP '.$status;
  if($html!=='' && class_exists('DOMDocument')){
   $dom=new DOMDocument();libxml_use_internal_errors(true);@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);libxml_clear_errors();
   $t=$dom->getElementsByTagName('title');$out['title']=$t->length?trim($t->item(0)->textContent):'';
   foreach($dom->getElementsByTagName('meta') as $m){$n=strtolower($m->getAttribute('name'));if($n==='description')$out['description']=trim($m->getAttribute('content'));if($n==='robots')$out['robots']=trim($m->getAttribute('content'));}
   $out['h1']=$dom->getElementsByTagName('h1')->length;
   foreach($dom->getElementsByTagName('link') as $l)if(strtolower($l->getAttribute('rel'))==='canonical'){$out['canonical']=$l->getAttribute('href');break;}
   $imgs=$dom->getElementsByTagName('img');$out['images']=$imgs->length;foreach($imgs as $im)if(trim($im->getAttribute('alt'))==='')$out['images_no_alt']++;
   $body=$dom->getElementsByTagName('body');if($body->length){$txt=preg_replace('/\s+/u',' ',trim($body->item(0)->textContent));$out['words']=$txt===''?0:count(preg_split('/\s+/u',$txt));}
   $host=strtolower(wp_parse_url(home_url('/'),PHP_URL_HOST));foreach($dom->getElementsByTagName('a') as $a){$h=trim($a->getAttribute('href'));if(!$h||$h[0]==='#'||strpos($h,'mailto:')===0||strpos($h,'tel:')===0)continue;$lh=strtolower(wp_parse_url($h,PHP_URL_HOST)??'');if(!$lh||$lh===$host)$out['internal']++;else$out['external']++;}
  }
  if(!$out['title'])$out['issues'][]=__('Missing title', 'multipify-seo-boost'); elseif(mb_strlen($out['title'])>60)$out['issues'][]=(__('Title', 'multipify-seo-boost').' > ' . __('60 characters', 'multipify-seo-boost'));
  if(!$out['description'])$out['issues'][]=__('Missing meta description', 'multipify-seo-boost'); elseif(mb_strlen($out['description'])>160)$out['issues'][]=(__('Meta description', 'multipify-seo-boost').' > ' . __('160 characters', 'multipify-seo-boost'));
  if($out['h1']===0)$out['issues'][]=__('Missing H1', 'multipify-seo-boost'); elseif($out['h1']>1)$out['issues'][]=__('Multiple H1s', 'multipify-seo-boost');
  if(!$out['canonical'])$out['issues'][]=__('Missing canonical', 'multipify-seo-boost');
  if(stripos($out['robots'],'noindex')!==false)$out['issues'][]=__('Noindex page', 'multipify-seo-boost');
  if($out['canonical'] && untrailingslashit($out['canonical'])!==untrailingslashit($url))$out['issues'][]=__('Canonical to another URL', 'multipify-seo-boost');
  if($out['images_no_alt']>0)$out['issues'][]=$out['images_no_alt'].' '.__('image(s) without ALT', 'multipify-seo-boost');
  if($out['words']>0 && $out['words']<200)$out['issues'][]=__('Very short content', 'multipify-seo-boost');
  if($out['time_ms']>2000)$out['issues'][]=__('Slow response > 2 s', 'multipify-seo-boost');
  return $out;
 }
 static function scan(){
  check_ajax_referer('mpseo','nonce'); if(!MPSEO_Access::can(MPSEO_Access::CAP_AUDIT))wp_send_json_error(__('Permission denied', 'multipify-seo-boost'));
  $url=isset($_POST['url']) && is_string($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url']),['http','https']) : ''; if(!$url)wp_send_json_error(__('Invalid URL', 'multipify-seo-boost')); $out=self::scan_url($url); if(is_wp_error($out))wp_send_json_error($out->get_error_message()); wp_send_json_success($out);
 }


 static function normalize_internal_url($href,$base){
  $href=trim(html_entity_decode($href,ENT_QUOTES,'UTF-8')); if(!$href||$href[0]==='#'||preg_match('~^(mailto:|tel:|javascript:|data:)~i',$href))return '';
  if(strpos($href,'//')===0)$href=(is_ssl()?'https:':'http:').$href;
  if(!preg_match('~^https?://~i',$href)){
   if($href[0]==='/')$href=home_url($href); else $href=trailingslashit(dirname($base)).ltrim($href,'/');
  }
  return self::same_host($href)?esc_url_raw($href):'';
 }
 static function redirect_trace($url,$max=5){
  $trace=[];$seen=[];$cur=$url;
  for($i=0;$i<$max;$i++){
   if(isset($seen[$cur])){ $trace[]=['url'=>$cur,'status'=>'loop']; break; } $seen[$cur]=1;
   $r=wp_safe_remote_head($cur,['timeout'=>6,'redirection'=>0,'user-agent'=>'Multipify-SEO-Boost-Audit/'.MPSEO_VERSION]);
   if(is_wp_error($r)){ $trace[]=['url'=>$cur,'status'=>0]; break; }
   $code=(int)wp_remote_retrieve_response_code($r);$trace[]=['url'=>$cur,'status'=>$code];
   if(!in_array($code,[301,302,303,307,308],true))break;
   $loc=wp_remote_retrieve_header($r,'location'); if(!$loc)break; $cur=self::normalize_internal_url($loc,$cur); if(!$cur)break;
  }
  return $trace;
 }
 static function scan_links(){
  check_ajax_referer('mpseo','nonce');if(!MPSEO_Access::can(MPSEO_Access::CAP_AUDIT))wp_send_json_error(__('Permission denied', 'multipify-seo-boost'));
  $url=esc_url_raw(wp_unslash($_POST['url']??''));if(!$url||!self::same_host($url))wp_send_json_error(__('URL not allowed', 'multipify-seo-boost'));
  $r=self::fetch($url,['timeout'=>8]);if(is_wp_error($r))wp_send_json_error($r->get_error_message());$html=wp_remote_retrieve_body($r);
  $links=[];if(class_exists('DOMDocument')&&$html){$d=new DOMDocument();libxml_use_internal_errors(true);@$d->loadHTML($html);libxml_clear_errors();foreach($d->getElementsByTagName('a') as $a){$u=self::normalize_internal_url($a->getAttribute('href'),$url);if($u)$links[$u]=1;}}
  $links=array_slice(array_keys($links),0,25);$broken=[];$chains=[];
  foreach($links as $u){$tr=self::redirect_trace($u);$last=end($tr);$code=is_array($last)?($last['status']??0):0;if($code===0||$code==='loop'||(is_int($code)&&$code>=400))$broken[]=['url'=>$u,'trace'=>$tr];if(count($tr)>2||($code==='loop'))$chains[]=['url'=>$u,'trace'=>$tr];}
  wp_send_json_success(['checked'=>count($links),'broken'=>$broken,'chains'=>$chains]);
 }
 static function bulk_fix(){
  check_ajax_referer('mpseo','nonce');if(!MPSEO_Access::can(MPSEO_Access::CAP_EDIT))wp_send_json_error(__('Permission denied', 'multipify-seo-boost'));
  $ids=array_slice(array_filter(array_map('absint',(array)($_POST['ids']??[]))),0,100);$fixed=0;
  foreach($ids as $id){if(!$id||!current_user_can('edit_post',$id))continue;$p=get_post($id);if(!$p||$p->post_status!=='publish')continue;
   if(!get_post_meta($id,MPSEO_Meta::T,true))update_post_meta($id,MPSEO_Meta::T,sanitize_text_field(get_the_title($id)));
   if(!get_post_meta($id,MPSEO_Meta::D,true)){$src=$p->post_excerpt?:wp_strip_all_tags(strip_shortcodes($p->post_content));$desc=wp_trim_words(preg_replace('/\s+/u',' ',trim($src)),24,'…');if($desc)update_post_meta($id,MPSEO_Meta::D,sanitize_text_field($desc));}
   $fixed++;
  }
  wp_send_json_success(['fixed'=>$fixed,'message'=>$fixed.' '.__('item(s) fixed.', 'multipify-seo-boost')]);
 }

 static function fix_meta(){
  check_ajax_referer('mpseo','nonce');if(!MPSEO_Access::can(MPSEO_Access::CAP_EDIT))wp_send_json_error(__('Permission denied', 'multipify-seo-boost'));
  $id=absint($_POST['post_id']??0);if(!$id||!current_user_can('edit_post',$id))wp_send_json_error(__('Content cannot be edited', 'multipify-seo-boost'));
  $p=get_post($id);if(!$p||$p->post_status!=='publish')wp_send_json_error(__('Content not found', 'multipify-seo-boost'));
  if(!get_post_meta($id,MPSEO_Meta::T,true))update_post_meta($id,MPSEO_Meta::T,sanitize_text_field(get_the_title($id)));
  if(!get_post_meta($id,MPSEO_Meta::D,true)){
   $src=$p->post_excerpt?:wp_strip_all_tags(strip_shortcodes($p->post_content));
   $desc=wp_trim_words(preg_replace('/\s+/u',' ',trim($src)),24,'…');
   if($desc)update_post_meta($id,MPSEO_Meta::D,sanitize_text_field($desc));
  }
  wp_send_json_success(['message'=>__('Basic SEO metadata created.', 'multipify-seo-boost')]);
 }

 static function page(){
  echo ('<div class="wrap mpseo mpseo-app"><div class="mpseo-page-head"><div><h1>' . esc_html__('Site SEO audit', 'multipify-seo-boost') . '</h1><p>' . esc_html__('Resumable technical analysis, with paginated results and a network log.', 'multipify-seo-boost') . '</p></div><div><button id="mpseo-audit-run" class="button button-primary">' . esc_html__('Start an audit', 'multipify-seo-boost') . '</button> <button id="mpseo-audit-resume" class="button">' . esc_html__('Resume', 'multipify-seo-boost') . '</button> <button id="mpseo-audit-cancel" class="button">' . esc_html__('Cancel', 'multipify-seo-boost') . '</button></div></div><div class="mpseo-ux-help" role="note"><strong>' . esc_html__('How do I run an audit?', 'multipify-seo-boost') . '</strong><p>' . esc_html__('1. Start the analysis. 2. Review the issues in the table. 3. Fix the affected pages, then run a new audit. You can resume an interrupted analysis.', 'multipify-seo-boost') . '</p></div><div class="mpseo-audit-progress-card mpseo-v74-audit-progress"><div><strong>' . esc_html__('Audit progress', 'multipify-seo-boost') . '</strong><span id="mpseo-audit-progress">idle · 0%</span></div><progress id="mpseo-audit-bar" value="0" max="100"></progress></div><div class="cards"><div class="card"><b>' . esc_html__('Processed', 'multipify-seo-boost') . '</b><strong id="as-processed">0</strong></div><div class="card"><b>' . esc_html__('Total', 'multipify-seo-boost') . '</b><strong id="as-total">0</strong></div><div class="card"><b>' . esc_html__('Issues', 'multipify-seo-boost') . '</b><strong id="as-bad">0</strong></div><div class="card"><b>' . esc_html__('Network errors', 'multipify-seo-boost') . '</b><strong id="as-errors">0</strong></div></div><div class="mpseo-v74-audit-guide"><span class="mpseo-v74-health critical">' . esc_html__('Critical', 'multipify-seo-boost') . '</span> ' . esc_html__('HTTP error response', 'multipify-seo-boost') . ' <span class="mpseo-v74-health warning">' . esc_html__('To check', 'multipify-seo-boost') . '</span> ' . esc_html__('Missing metadata', 'multipify-seo-boost') . ' <span class="mpseo-v74-health good">' . esc_html__('Compliant', 'multipify-seo-boost') . '</span> ' . esc_html__('Item present', 'multipify-seo-boost') . '</div><div class="mpseo-table-card"><div class="mpseo-card-head"><div><h2>' . esc_html__('Latest results', 'multipify-seo-boost') . '</h2><small>' . esc_html__('The last 100 results are kept to resume.', 'multipify-seo-boost') . '</small></div></div><div style="overflow:auto"><table class="widefat mpseo-table"><thead><tr><th>URL</th><th>HTTP</th><th>' . esc_html__('Title', 'multipify-seo-boost') . '</th><th>' . esc_html__('Meta description', 'multipify-seo-boost') . '</th><th>H1</th><th>' . esc_html__('Time', 'multipify-seo-boost') . '</th><th>' . esc_html__('Issues', 'multipify-seo-boost') . '</th></tr></thead><tbody id="mpseo-audit-body"></tbody></table></div></div><div id="mpseo-audit-pagination" class="mpseo-pagination mpseo-client-pagination"></div><div class="card"><h2>' . esc_html__('Error log', 'multipify-seo-boost') . '</h2><pre id="mpseo-audit-errors" style="white-space:pre-wrap;max-height:240px;overflow:auto">' . esc_html__('No errors.', 'multipify-seo-boost') . '</pre></div></div>');
  
  MPSEO_Inline_Assets::script('jQuery(function($){let running=false,rows=[],page=1,per=20;function post(a,d){return $.post(MPSEO.ajax,Object.assign({action:a,nonce:MPSEO.nonce},d||{}));}
  function render(j){j=j||{};let pct=j.total?Math.min(100,Math.round((j.processed||0)/j.total*100)):0;$(\'#mpseo-audit-bar\').val(pct);$(\'#as-processed\').text(j.processed||0);$(\'#as-total\').text(j.total||0);$(\'#as-bad\').text(j.issue_count||0);$(\'#as-errors\').text((j.errors||[]).length);$(\'#mpseo-audit-progress\').text((j.status||\'idle\')+\' · \'+pct+\'%\');let es=(j.errors||[]).map(x=>(x.url||\'\')+\' — \'+(x.message||\''.esc_js(__('Error', 'multipify-seo-boost')).'\')).join(\'\\n\');$(\'#mpseo-audit-errors\').text(es||\''.esc_js(__('No errors.', 'multipify-seo-boost')).'\');}
  function badge(v,kind){return $(\'<span>\').addClass(\'mpseo-status-badge \'+kind).text(v);}
  function draw(){let total=rows.length,pages=Math.max(1,Math.ceil(total/per));page=Math.min(page,pages);let body=$(\'#mpseo-audit-body\').empty(),slice=rows.slice((page-1)*per,page*per);if(!slice.length)body.append($(\'<tr>\').append($(\'<td colspan="7">\').append($(\'<div class="mpseo-empty">\').text(\''.esc_js(__('No results', 'multipify-seo-boost')).'\'))));slice.forEach(d=>{let issues=(d.issues||[]),tr=$(\'<tr>\');tr.append($(\'<td>\').append($(\'<a target="_blank">\').attr(\'href\',d.url).text(d.url)));tr.append($(\'<td>\').append(badge(d.status||\'—\',(d.status>=200&&d.status<400)?\'active\':\'error\')));tr.append($(\'<td>\').text(d.title||\'—\'));tr.append($(\'<td>\').append(badge(d.description?\'✓\':\'✕\',d.description?\'active\':\'error\')));tr.append($(\'<td>\').text(typeof d.h1===\'undefined\'?\'—\':d.h1));tr.append($(\'<td>\').text((d.time_ms||0)+\' ms\'));tr.append($(\'<td>\').append(issues.length?$(\'<div class="mpseo-v74-issues">\').append($(\'<span class="mpseo-v74-health warning">\').text(issues.length+\' '.esc_js(__('issue(s)', 'multipify-seo-boost')).'\')).append($(\'<small>\').text(issues.join(\' · \'))):badge(\''.esc_js(__('Compliant', 'multipify-seo-boost')).'\',\'active\')));body.append(tr);});
   let from=total?(page-1)*per+1:0,to=Math.min(total,page*per),nav=$(\'#mpseo-audit-pagination\').empty();nav.append($(\'<div class="mpseo-pagination-summary">\').html(\''.esc_js(__('Showing', 'multipify-seo-boost')).' <strong>\'+from+\'</strong> '.esc_js(__('to', 'multipify-seo-boost')).' <strong>\'+to+\'</strong> '.esc_js(__('of', 'multipify-seo-boost')).' <strong>\'+total+\'</strong> '.esc_js(__('results', 'multipify-seo-boost')).'\'));let ps=$(\'<div class="mpseo-pagination-pages">\');function b(txt,p,active,disabled){let x=$(\'<button type="button" class="page-numbers">\').text(txt).prop(\'disabled\',disabled);if(active)x.addClass(\'current\');x.on(\'click\',()=>{page=p;draw();});return x;}ps.append(b(\'‹\',Math.max(1,page-1),false,page===1));let lo=Math.max(1,page-2),hi=Math.min(pages,page+2);if(lo>1){ps.append(b(\'1\',1,false,false));if(lo>2)ps.append($(\'<span class="dots">\').text(\'…\'));}for(let i=lo;i<=hi;i++)ps.append(b(i,i,i===page,false));if(hi<pages){if(hi<pages-1)ps.append($(\'<span class="dots">\').text(\'…\'));ps.append(b(pages,pages,false,false));}ps.append(b(\'›\',Math.min(pages,page+1),false,page===pages));nav.append(ps);let sel=$(\'<select aria-label="'.esc_attr__('Results per page', 'multipify-seo-boost').'">\');[10,20,50,100].forEach(n=>sel.append($(\'<option>\').val(n).text(n+\' '.esc_js(__('per page', 'multipify-seo-boost')).'\').prop(\'selected\',n===per)));sel.on(\'change\',function(){per=parseInt(this.value,10)||20;page=1;draw();});nav.append($(\'<div class="mpseo-pagination-size">\').append(sel));}
  function merge(batch,prepend){if(!batch||!batch.length)return;rows=prepend?batch.concat(rows):rows.concat(batch);let seen={};rows=rows.filter(x=>{let k=(x.url||\'\')+\'|\'+(x.updated||\'\');if(seen[k])return false;seen[k]=1;return true;}).slice(-100).reverse();page=1;draw();}
  async function loop(){if(running)return;running=true;try{while(running){let r=await post(\'mpseo_v50_audit_step\');if(!r.success){running=false;break;}merge(r.data.batch,true);render(r.data.job);if(r.data.job.status!==\'running\'){running=false;break;}await new Promise(x=>setTimeout(x,250));}}catch(e){running=false;$(\'#mpseo-audit-progress\').text(\''.esc_js(__('Interrupted: you can resume.', 'multipify-seo-boost')).'\');}}
  $(\'#mpseo-audit-run\').on(\'click\',async()=>{running=false;let r=await post(\'mpseo_v50_audit_start\');if(r.success){rows=[];draw();render(r.data);loop();}});
  $(\'#mpseo-audit-resume\').on(\'click\',async()=>{let r=await post(\'mpseo_v50_audit_status\');if(r.success){rows=(r.data.results||[]).slice().reverse();draw();render(r.data);if(r.data.status===\'running\')loop();}});
  $(\'#mpseo-audit-cancel\').on(\'click\',async()=>{running=false;let r=await post(\'mpseo_v50_audit_cancel\');if(r.success)render(r.data);});
  post(\'mpseo_v50_audit_status\').then(r=>{if(r.success){rows=(r.data.results||[]).slice().reverse();draw();render(r.data);}});draw();
  });');
 
 }
}
