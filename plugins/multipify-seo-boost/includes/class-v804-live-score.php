<?php
if (!defined('ABSPATH')) exit;
/**
 * Live score from the same PHP engine as the stored score (MPSEO_Meta::analysis), using unsaved editor values.
 * Prevents the editor showing 100/100 while lists and dashboard show a lower saved score.
 */
class MPSEO_V804_Live_Score {
 static function init(){
  add_action('wp_ajax_mpseo_live_score',[__CLASS__,'ajax']);
  add_action('admin_enqueue_scripts',[__CLASS__,'assets'],30);
 }
 static function assets($hook){
  if(!in_array($hook,['post.php','post-new.php'],true)||!wp_script_is('mpseo','enqueued'))return;
  wp_enqueue_script('mpseo-live-score',plugins_url('assets/live-score.js',MPSEO_FILE),['jquery','mpseo'],MPSEO_VERSION,true);
 }
 static function ajax(){
  check_ajax_referer('mpseo','nonce');
  $id=isset($_POST['post_id'])&&is_scalar($_POST['post_id'])?absint(wp_unslash($_POST['post_id'])):0;
  if(!$id||!current_user_can('edit_post',$id))wp_send_json_error(__('Access denied', 'multipify-seo-boost'),403);
  $post=get_post($id);
  if(!$post)wp_send_json_error(__('Content not found', 'multipify-seo-boost'),404);
  $kw=isset($_POST['kw'])&&is_string($_POST['kw'])?mb_substr(sanitize_text_field(wp_unslash($_POST['kw'])),0,200):'';
  $title=isset($_POST['title'])&&is_string($_POST['title'])?mb_substr(sanitize_text_field(wp_unslash($_POST['title'])),0,300):'';
  $desc=isset($_POST['desc'])&&is_string($_POST['desc'])?mb_substr(sanitize_text_field(wp_unslash($_POST['desc'])),0,600):'';
  $ptitle=isset($_POST['post_title'])&&is_string($_POST['post_title'])?mb_substr(sanitize_text_field(wp_unslash($_POST['post_title'])),0,300):'';
  $clone=clone $post;
  if(isset($_POST['content'])&&is_string($_POST['content'])){
   // Analysis only reads tags/attributes; kses keeps headings, links and image alt text.
   $clone->post_content=mb_substr(wp_kses_post(wp_unslash($_POST['content'])),0,400000);
  }
  if($ptitle!=='')$clone->post_title=$ptitle;
  $checks=MPSEO_Meta::analysis($clone,$kw,$desc,$title!==''?$title:$clone->post_title);
  $ok=count(array_filter($checks,function($c){return !empty($c['ok']);}));
  $score=$checks?(int)round($ok/count($checks)*100):0;
  $out=[];foreach($checks as $c)$out[]=['key'=>(string)$c['key'],'ok'=>!empty($c['ok']),'label'=>(string)$c['label'],'tip'=>(string)$c['tip']];
  wp_send_json_success(['score'=>$score,'checks'=>$out]);
 }
}
