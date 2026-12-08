<?php
if (!defined('ABSPATH')) exit;
/** Scalability layer: persistent internal-link index + resumable audit jobs. */
class MPSEO_V49_Scalability {
 const DBV='1'; const DBOPT='mpseo_v49_db'; const JOB='mpseo_audit_job_v49';
 static function table(){global $wpdb;return $wpdb->prefix.'mpseo_links';}
 static function init(){
  if(get_option(self::DBOPT)!==self::DBV){self::install();update_option(self::DBOPT,self::DBV,false);}
  add_action('save_post',[__CLASS__,'index_post'],30,3); add_action('before_delete_post',[__CLASS__,'delete_post']);
  add_action('wp_ajax_mpseo_links_rebuild',[__CLASS__,'ajax_rebuild']);
  add_action('wp_ajax_mpseo_v50_audit_start',[__CLASS__,'audit_start']);
  add_action('wp_ajax_mpseo_v50_audit_step',[__CLASS__,'audit_step']);
  add_action('wp_ajax_mpseo_v50_audit_status',[__CLASS__,'audit_status']);
  add_action('wp_ajax_mpseo_v50_audit_cancel',[__CLASS__,'audit_cancel']);
 }
 static function install(){global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$c=$wpdb->get_charset_collate();dbDelta('CREATE TABLE '.self::table()." (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source_id bigint(20) unsigned NOT NULL,
  target_id bigint(20) unsigned NOT NULL DEFAULT 0,
  target_url varchar(500) NOT NULL,
  anchor varchar(500) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY source_id (source_id),
  KEY target_id (target_id),
  KEY target_url (target_url(191))
) $c;");}
 static function index_post($post_id,$post,$update){if(wp_is_post_revision($post_id)||wp_is_post_autosave($post_id)||$post->post_status!=='publish'||$post->post_type==='attachment')return;self::index_one($post_id,$post->post_content);}
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
 static function index_one($post_id,$content=null){global $wpdb;$post_id=absint($post_id);if(!$post_id)return 0;if($content===null){$p=get_post($post_id);if(!$p)return 0;$content=$p->post_content;}$wpdb->delete(self::table(),['source_id'=>$post_id],['%d']);$links=MPSEO_Link_Assistant::internal_links($content);$n=0;foreach($links as $l){$url=esc_url_raw($l['url']);if(!$url)continue;$target=url_to_postid($url);$wpdb->insert(self::table(),['source_id'=>$post_id,'target_id'=>(int)$target,'target_url'=>$url,'anchor'=>sanitize_text_field(mb_substr($l['anchor'],0,500)),'updated_at'=>current_time('mysql')],['%d','%d','%s','%s','%s']);$n++;}return $n;}
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
 static function delete_post($id){global $wpdb;$id=absint($id);if(!$id)return;$wpdb->query($wpdb->prepare('DELETE FROM %i WHERE source_id=%d OR target_id=%d',self::table(),$id,$id));}
 static function counts($ids){global $wpdb;$ids=array_values(array_unique(array_filter(array_map('absint',(array)$ids))));$out=[];foreach($ids as $id)$out[$id]=['in'=>0,'out'=>0];if(!$ids)return $out;$ph=implode(',',array_fill(0,count($ids),'%d'));
  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $ph only contains %d placeholders; every value is passed to prepare(). Custom link-index table, no WP API equivalent.
  $in_rows=$wpdb->get_results($wpdb->prepare("SELECT target_id,COUNT(*) n FROM %i WHERE target_id IN ($ph) GROUP BY target_id",array_merge([self::table()],$ids)));
  foreach($in_rows as $r)if(isset($out[$r->target_id]))$out[$r->target_id]['in']=(int)$r->n;
  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $ph only contains %d placeholders; every value is passed to prepare(). Custom link-index table, no WP API equivalent.
  $out_rows=$wpdb->get_results($wpdb->prepare("SELECT source_id,COUNT(*) n FROM %i WHERE source_id IN ($ph) GROUP BY source_id",array_merge([self::table()],$ids)));
  foreach($out_rows as $r)if(isset($out[$r->source_id]))$out[$r->source_id]['out']=(int)$r->n;
  return $out;}
 static function ajax_rebuild(){check_ajax_referer('mpseo','nonce');if(!MPSEO_Access::can(MPSEO_Access::CAP_AUDIT))wp_send_json_error(__('Permission denied', 'multipify-seo-boost'));$page=max(1,absint($_POST['page']??1));$q=new WP_Query(['post_type'=>MPSEO_Link_Assistant::types(),'post_status'=>'publish','posts_per_page'=>50,'paged'=>$page,'fields'=>'ids','orderby'=>'ID','order'=>'ASC','no_found_rows'=>false]);$links=0;foreach($q->posts as $id)$links+=self::index_one($id);wp_send_json_success(['page'=>$page,'pages'=>(int)$q->max_num_pages,'posts'=>count($q->posts),'links'=>$links,'done'=>$page>=(int)$q->max_num_pages]);}
 static function audit_urls_page($page,$per=5){$q=new WP_Query(['post_type'=>get_post_types(['public'=>true],'names'),'post_status'=>'publish','posts_per_page'=>$per,'paged'=>$page,'fields'=>'ids','orderby'=>'modified','order'=>'DESC','no_found_rows'=>false]);$urls=[];foreach($q->posts as $id){if(get_post_type($id)==='attachment')continue;$u=get_permalink($id);if($u)$urls[]=$u;}return [$urls,(int)$q->max_num_pages,(int)$q->found_posts];}
 static function audit_start(){check_ajax_referer('mpseo','nonce');if(!MPSEO_Access::can(MPSEO_Access::CAP_AUDIT))wp_send_json_error(__('Permission denied', 'multipify-seo-boost'));list($urls,$pages,$total)=self::audit_urls_page(1,10);$job=['page'=>1,'pages'=>$pages,'total'=>$total,'processed'=>0,'issue_count'=>0,'status'=>'running','started'=>time(),'updated'=>time(),'results'=>[],'errors'=>[]];update_option(self::JOB,$job,false);delete_transient('mpseo_v50_audit_lock');wp_send_json_success($job);}
 static function audit_step(){
  check_ajax_referer('mpseo','nonce');if(!MPSEO_Access::can(MPSEO_Access::CAP_AUDIT))wp_send_json_error(__('Permission denied', 'multipify-seo-boost'));
  if(get_transient('mpseo_v50_audit_lock'))wp_send_json_error(__('A batch is already running.', 'multipify-seo-boost'));set_transient('mpseo_v50_audit_lock',1,60);
  $job=get_option(self::JOB,[]);if(empty($job)||($job['status']??'')!=='running'){delete_transient('mpseo_v50_audit_lock');wp_send_json_error(__('No audit in progress', 'multipify-seo-boost'));}
  $page=max(1,(int)$job['page']);list($urls,$pages,$total)=self::audit_urls_page($page,10);$batch=[];
  $scanned=method_exists('MPSEO_Site_Audit','scan_many')?MPSEO_Site_Audit::scan_many($urls):array_map(['MPSEO_Site_Audit','scan_url'],$urls);
  foreach($urls as $n=>$url){$out=$scanned[$n]??MPSEO_Site_Audit::scan_url($url);if(is_wp_error($out)){$out=['url'=>$url,'status'=>0,'issues'=>[__('Audit error', 'multipify-seo-boost')],'error'=>$out->get_error_message()];}$batch[]=$out;if(!empty($out['issues']))$job['issue_count']=(int)($job['issue_count']??0)+1;if(!empty($out['error'])){$job['errors'][]=['url'=>$url,'message'=>sanitize_text_field($out['error']),'time'=>time()];}}
  $job['errors']=array_slice((array)$job['errors'],-100);$job['results']=array_slice(array_merge((array)$job['results'],$batch),-100);$job['processed']=(int)$job['processed']+count($batch);$job['page']=$page+1;$job['pages']=$pages;$job['total']=$total;$job['updated']=time();if(!$urls||$page>=$pages)$job['status']='done';update_option(self::JOB,$job,false);delete_transient('mpseo_v50_audit_lock');wp_send_json_success(['job'=>$job,'batch'=>$batch]);
 }
 static function audit_status(){check_ajax_referer('mpseo','nonce');if(!MPSEO_Access::can(MPSEO_Access::CAP_AUDIT))wp_send_json_error(__('Permission denied', 'multipify-seo-boost'));$job=get_option(self::JOB,[]);if(!$job)$job=['status'=>'idle','processed'=>0,'total'=>0,'issue_count'=>0,'errors'=>[],'results'=>[]];wp_send_json_success($job);}
 static function audit_cancel(){check_ajax_referer('mpseo','nonce');if(!MPSEO_Access::can(MPSEO_Access::CAP_AUDIT))wp_send_json_error(__('Permission denied', 'multipify-seo-boost'));$job=get_option(self::JOB,[]);if(!$job)$job=['processed'=>0,'total'=>0,'issue_count'=>0,'errors'=>[],'results'=>[]];$job['status']='cancelled';$job['updated']=time();update_option(self::JOB,$job,false);delete_transient('mpseo_v50_audit_lock');wp_send_json_success($job);}

}
