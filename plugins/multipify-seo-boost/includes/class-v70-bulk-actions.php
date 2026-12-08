<?php
if (!defined('ABSPATH')) exit;
class MPSEO_V70_Bulk_Actions {
 static function init(){
  add_action('admin_post_mpseo_v70_redirect_bulk',[__CLASS__,'redirects']);
  add_action('admin_post_mpseo_v70_media_bulk',[__CLASS__,'media']);
  add_action('admin_post_mpseo_v70_links_bulk',[__CLASS__,'links']);
 }
 static function ids(){
  // Validate nonce before reading the selected identifiers, even if this helper is called directly.
  if ( ! current_user_can('edit_posts') || ! isset($_POST['_wpnonce']) || ! is_string($_POST['_wpnonce']) ) return [];
  $nonce=sanitize_text_field(wp_unslash($_POST['_wpnonce']));
  if ( ! wp_verify_nonce($nonce,'mpseo_v70_redirect_bulk') && ! wp_verify_nonce($nonce,'mpseo_v70_media_bulk') && ! wp_verify_nonce($nonce,'mpseo_v70_links_bulk') ) return [];
  if ( ! isset($_POST['selected']) || ! is_array($_POST['selected']) ) return [];
  $raw=map_deep(wp_unslash($_POST['selected']),'sanitize_text_field');
  $ids=[];
  foreach (array_slice($raw,0,200) as $value) {
   if (!is_scalar($value) || !preg_match('/^[0-9]+$/D',(string)$value)) continue;
   $id=absint($value);
   if ($id>0) $ids[$id]=$id;
  }
  return array_values($ids);
 }
 static function back($page,$msg){wp_safe_redirect(add_query_arg('mpseo_bulk_msg',rawurlencode($msg),admin_url('admin.php?page='.$page)));exit;}
 static function redirects(){
  if(!MPSEO_Access::can(MPSEO_Access::CAP_REDIRECTS))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_v70_redirect_bulk');global $wpdb;$ids=self::ids();$kind=(isset($_POST['kind']) && is_string($_POST['kind']) ? sanitize_key(wp_unslash($_POST['kind'])) : 'redirect');$action=(isset($_POST['bulk_action']) && is_string($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '');if(!$ids)self::back('mpseo-redirects',__('No item selected.', 'multipify-seo-boost'));// Process in bounded batches with a fixed SQL shape and identifier placeholder.
  // Zero padding cannot match a real auto-increment identifier.
  if ($kind==='404' && $action==='ignore') {
   $table=MPSEO_Redirects::table('404');
   foreach (array_chunk($ids,20) as $batch) {
    $batch=array_pad($batch,20,0);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh; replacements passed as an array of the exact count.
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE id IN (%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d)',array_merge([$table],$batch)));
   }
   self::back('mpseo-redirects',count($ids).' '.__('404 error(s) deleted.', 'multipify-seo-boost'));
  }
  if ($kind==='redirect' && $action==='delete') {
   $table=MPSEO_Redirects::table('redirects');
   foreach (array_chunk($ids,20) as $batch) {
    $batch=array_pad($batch,20,0);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh; replacements passed as an array of the exact count.
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE id IN (%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d)',array_merge([$table],$batch)));
   }
   MPSEO_Redirects::clear_rule_cache();
   self::back('mpseo-redirects',count($ids).' '.__('redirect(s) deleted.', 'multipify-seo-boost'));
  }
  self::back('mpseo-redirects',__('Unrecognized action.', 'multipify-seo-boost'));
 }
 static function media(){
  if(!MPSEO_Access::can(MPSEO_Access::CAP_MANAGE))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_v70_media_bulk');$ids=self::ids();$action=(isset($_POST['bulk_action']) && is_string($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '');$n=0;foreach($ids as $id){if(get_post_type($id)!=='attachment'||!current_user_can('edit_post',$id))continue;if($action==='clear_alt'){delete_post_meta($id,'_wp_attachment_image_alt');$n++;}elseif($action==='generate_alt'){$a=get_post($id);$base=$a&&$a->post_title?$a->post_title:pathinfo(basename((string)get_attached_file($id)),PATHINFO_FILENAME);$alt=trim(preg_replace('/\s+/',' ',str_replace(['-','_'],' ',$base)));if($alt){update_post_meta($id,'_wp_attachment_image_alt',sanitize_text_field($alt));$n++;}}}self::back('mpseo-media',$n.' '.__('image(s) updated.', 'multipify-seo-boost'));
 }
 static function links(){
  if(!MPSEO_Access::can(MPSEO_Access::CAP_EDIT))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_v70_links_bulk');$ids=self::ids();$action=(isset($_POST['bulk_action']) && is_string($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '');$n=0;foreach($ids as $id){if(!current_user_can('edit_post',$id))continue;if($action==='cornerstone_on'){update_post_meta($id,MPSEO_Meta::C,'1');$n++;}elseif($action==='cornerstone_off'){delete_post_meta($id,MPSEO_Meta::C);$n++;}}self::back('mpseo-links',$n.' '.__('item(s) updated.', 'multipify-seo-boost'));
 }
}
