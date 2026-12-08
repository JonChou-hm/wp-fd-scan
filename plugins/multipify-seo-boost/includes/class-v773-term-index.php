<?php
if (!defined('ABSPATH')) exit;
/** Persisted taxonomy scores, refreshed on edits; opt-in batched indexing. */
class MPSEO_V773_Term_Index {
 const KEY='_mpseo_tax_score_v773';
 static function init(){
  add_action('created_term',[__CLASS__,'refresh'],30,3);
  add_action('edited_term',[__CLASS__,'refresh'],30,3);
  add_action('wp_ajax_mpseo_v773_index_terms',[__CLASS__,'ajax']);
 }
 static function refresh($id,$tt_id=0,$taxonomy=''){
  $term=get_term((int)$id);
  if (!$term || is_wp_error($term)) return;
  $tax=get_taxonomy($term->taxonomy);
  if (!$tax || !$tax->public) return;
  $values=MPSEO_Taxonomy_SEO::fields($term->term_id,$term->name);
  $score=max(0,min(100,(int)$values['score']));
  if ((string)get_term_meta($term->term_id,self::KEY,true)!==(string)$score) update_term_meta($term->term_id,self::KEY,$score);
 }
 static function ajax(){
  check_ajax_referer('mpseo_v773_index_terms','nonce');
  if (!current_user_can(MPSEO_Access::CAP_MANAGE)) wp_send_json_error(['message'=>__('Access denied', 'multipify-seo-boost')],403);
  $taxonomy=isset($_POST['taxonomy'])?sanitize_key(wp_unslash($_POST['taxonomy'])):'';
  $tax=get_taxonomy($taxonomy);
  if (!$tax || !$tax->public) wp_send_json_error(['message'=>__('Invalid taxonomy', 'multipify-seo-boost')],400);
  $offset=isset($_POST['offset'])?min(10000000,max(0,absint($_POST['offset']))):0;
  $terms=get_terms(['taxonomy'=>$taxonomy,'hide_empty'=>false,'fields'=>'ids','orderby'=>'term_id','order'=>'ASC','number'=>15,'offset'=>$offset]);
  if (is_wp_error($terms)) wp_send_json_error(['message'=>__('Unable to read', 'multipify-seo-boost')],500);
  foreach ($terms as $id) self::refresh((int)$id);
  $count=count($terms);
  wp_send_json_success(['next'=>$offset+$count,'count'=>$count,'done'=>$count<15]);
 }
}
