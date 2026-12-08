<?php
if (!defined('ABSPATH')) exit;
class MPSEO_V39_Automations {
 const OPT='mpseo_v39_automations';
 static function init(){
  add_action('post_updated',[__CLASS__,'slug_redirect'],20,3);
  add_action('admin_init',[__CLASS__,'save']);
 }
 static function options(){return wp_parse_args(get_option(self::OPT,[]),['slug_redirects'=>1,'indexnow_publish'=>1,'daily_health'=>1]);}
 static function enabled($key){$o=self::options();return !empty($o[$key]);}
 static function save(){
  if(empty($_POST['mpseo_v39_save']))return;
  if(!current_user_can('manage_options'))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));
  check_admin_referer('mpseo_v39_automations');
  update_option(self::OPT,['slug_redirects'=>empty($_POST['slug_redirects'])?0:1,'indexnow_publish'=>empty($_POST['indexnow_publish'])?0:1,'daily_health'=>empty($_POST['daily_health'])?0:1],false);
  if(class_exists('MPSEO_Health'))MPSEO_Health::sync_schedule();
  add_settings_error('mpseo_v39','saved',__('Settings saved.', 'multipify-seo-boost'),'updated');
 }
 static function path($url){$p=wp_parse_url($url,PHP_URL_PATH);return $p?('/'.ltrim($p,'/')):'/';}
 static function slug_redirect($post_id,$after,$before){
  if(!self::enabled('slug_redirects') || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id))return;
  if($before->post_status!=='publish' || $after->post_status!=='publish' || $before->post_name===$after->post_name)return;
  if($after->post_type==='attachment')return;
  $types=get_post_types(['public'=>true],'names'); if(!isset($types[$after->post_type]))return;
  $old=get_permalink($before); $new=get_permalink($after); if(!$old||!$new||$old===$new)return;
  $source=self::path($old); $target=self::path($new); if($source===$target)return;
  global $wpdb; $table=MPSEO_Redirects::table('redirects');
  $existing=$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE source=%s AND match_type='exact' LIMIT 1",$table,$source)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Redirect table lookup; write operation follows.
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
  if($existing){$wpdb->update($table,['target'=>$target,'code'=>301],['id'=>(int)$existing]);}
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- plugin custom table or aggregate query with no core API equivalent; values prepared.
  else{$wpdb->insert($table,['source'=>$source,'target'=>$target,'code'=>301,'hits'=>0,'match_type'=>'exact']);}
  MPSEO_Redirects::clear_rule_cache();
 }
 static function page(){
  $o=self::options(); settings_errors('mpseo_v39');
  echo ('<div class="wrap mpseo"><h1>' . esc_html__('SEO automations', 'multipify-seo-boost') . '</h1><div class="card"><h2>' . esc_html__('Redirects when a URL changes', 'multipify-seo-boost') . '</h2><p>' . esc_html__('Multipify SEO Boost can automatically keep the old URL when a slug changes on published content, then create a 301 redirect to the new URL.', 'multipify-seo-boost') . '</p><form method="post">');
  wp_nonce_field('mpseo_v39_automations');
  echo '<label><input type="checkbox" name="slug_redirects" value="1" '.checked(!empty($o['slug_redirects']),true,false).'> ' . esc_html__('Automatically create/update a 301 redirect after a slug change', 'multipify-seo-boost') . '</label><p class="description">' . esc_html__('Only for public content that is already published. Revisions, drafts, autosaves and attachments are ignored. Rules remain visible and editable in Redirects & 404.', 'multipify-seo-boost') . '</p><hr><h2>' . esc_html__('IndexNow notifications', 'multipify-seo-boost') . '</h2><label><input type="checkbox" name="indexnow_publish" value="1" '.checked(!empty($o['indexnow_publish']),true,false).'> ' . esc_html__('Automatically send new publications to IndexNow', 'multipify-seo-boost') . '</label><p class="description">' . esc_html__('A valid IndexNow key must also be filled in the Webmaster settings. Disabling this option does not delete the key.', 'multipify-seo-boost') . '</p><hr><h2>' . esc_html__('Daily health check', 'multipify-seo-boost') . '</h2><label><input type="checkbox" name="daily_health" value="1" '.checked(!empty($o['daily_health']),true,false).'> ' . esc_html__('Schedule an SEO health check every day', 'multipify-seo-boost') . '</label><p class="description">' .  esc_html__('Manual checking remains available even when scheduling is disabled.', 'multipify-seo-boost')  . '</p><p><button class="button button-primary" name="mpseo_v39_save" value="1">' . esc_html__('Save', 'multipify-seo-boost') . '</button></p></form></div><div class="card"><h2>' . esc_html__('Security principle', 'multipify-seo-boost') . '</h2><p>' . esc_html__('This automation never deletes content and does not automatically redirect trashed content. A redirect is only created when an old and a new published URL can be determined reliably.', 'multipify-seo-boost') . '</p></div></div>';
 }
}
