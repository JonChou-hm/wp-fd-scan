<?php
if (!defined('ABSPATH')) exit;
/** V5.9 - versioned, idempotent database migrations with pre-migration snapshots. */
class MPSEO_V59_Migrations {
 const DBOPT='mpseo_schema_version';
 const TARGET=2;
 const HISTORY='mpseo_migration_history';
 const BACKUPS='mpseo_migration_backups';
 const LOCK='mpseo_migration_lock';
 static function init(){
  add_action('admin_init',[__CLASS__,'maybe_run']);
  add_action('admin_post_mpseo_v59_migrate',[__CLASS__,'manual']);
  add_action('admin_post_mpseo_v59_restore_settings',[__CLASS__,'restore_settings']);
 }
 static function current(){return max(0,(int)get_option(self::DBOPT,0));}
 static function snapshot($from,$to){
  $items=[]; foreach([MPSEO_Core::SETTINGS,MPSEO_Core::PLAN,'mpseo_license','mpseo_access_roles'] as $key){$items[$key]=get_option($key,null);}
  $snap=['id'=>gmdate('YmdHis').'-'.wp_generate_password(6,false,false),'time'=>time(),'from'=>(int)$from,'to'=>(int)$to,'plugin'=>MPSEO_VERSION,'settings'=>$items];
  $all=(array)get_option(self::BACKUPS,[]); array_unshift($all,$snap); update_option(self::BACKUPS,array_slice($all,0,5),false); return $snap['id'];
 }
 static function log($version,$status,$message=''){$h=(array)get_option(self::HISTORY,[]);array_unshift($h,['time'=>time(),'version'=>(int)$version,'status'=>sanitize_key($status),'message'=>sanitize_text_field($message)]);update_option(self::HISTORY,array_slice($h,0,50),false);}
 static function maybe_run(){if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS)||self::current()>=self::TARGET||get_transient(self::LOCK))return;self::run();}
 static function run(){
  $from=self::current(); if($from>=self::TARGET)return true; if(get_transient(self::LOCK))return new WP_Error('locked',__('Migration already running.', 'multipify-seo-boost'));
  set_transient(self::LOCK,1,5*MINUTE_IN_SECONDS); self::snapshot($from,self::TARGET);
  try{
   for($v=$from+1;$v<=self::TARGET;$v++){
    $method='migrate_'.$v; if(!method_exists(__CLASS__,$method))throw new Exception((__('Migration', 'multipify-seo-boost') . ' ').$v.' '.__('not found.', 'multipify-seo-boost'));
    $ok=call_user_func([__CLASS__,$method]); if(is_wp_error($ok))throw new Exception($ok->get_error_message());
    update_option(self::DBOPT,$v,false); self::log($v,'ok',__('Migration applied.', 'multipify-seo-boost'));
   }
   delete_transient(self::LOCK); return true;
  }catch(Throwable $e){self::log(self::current()+1,'error',$e->getMessage());delete_transient(self::LOCK);return new WP_Error('migration_failed',$e->getMessage());}
 }
 static function migrate_1(){MPSEO_Redirects::install();MPSEO_Revisions::install();MPSEO_V49_Scalability::install();return true;}
 static function migrate_2(){
  global $wpdb; $table=MPSEO_V49_Scalability::table();
  // DDL may implicitly commit in MySQL, so this migration is deliberately idempotent instead of pretending to be fully transactional.
  MPSEO_V49_Scalability::install();
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
  $idx=$wpdb->get_var($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name=%s',$table,'updated_at'));
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh; versioned migration of the plugin own table.
  if(!$idx){$r=$wpdb->query($wpdb->prepare('ALTER TABLE %i ADD KEY updated_at (updated_at)',$table));if($r===false)return new WP_Error('db_index',$wpdb->last_error?:__('Unable to add the updated_at index.', 'multipify-seo-boost'));}
  return true;
 }
 static function manual(){if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_v59_migrate');$r=self::run();wp_safe_redirect(add_query_arg('v59_migration',is_wp_error($r)?'error':'ok',admin_url('admin.php?page=mpseo-diagnostics')));exit;}
 static function restore_settings(){if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_v59_restore_settings');$id=sanitize_text_field(wp_unslash($_POST['backup_id']??''));foreach((array)get_option(self::BACKUPS,[]) as $b){if(($b['id']??'')!==$id)continue;foreach((array)($b['settings']??[]) as $k=>$v){if($v===null)delete_option($k);else update_option($k,$v,false);}self::log(self::current(),'restore',(__('Settings restored from', 'multipify-seo-boost') . ' ').$id);break;}wp_safe_redirect(add_query_arg('v59_restore','ok',admin_url('admin.php?page=mpseo-diagnostics')));exit;}
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
 static function checks(){global $wpdb;$table=MPSEO_V49_Scalability::table();$exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))===$table;$idx=$exists?(bool)$wpdb->get_var($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name=%s',$table,'updated_at')):false;return [[__('Versioned schema', 'multipify-seo-boost'),self::current()>=self::TARGET,(__('DB version', 'multipify-seo-boost') . ' ').self::current().' / '.self::TARGET],[__('Pre-migration snapshot', 'multipify-seo-boost'),is_array(get_option(self::BACKUPS,[])),__('Up to 5 settings backups are kept.', 'multipify-seo-boost')],[__('updated_at link index', 'multipify-seo-boost'),$idx,__('Index required by the V5.9 schema.', 'multipify-seo-boost')],[__('Migration history', 'multipify-seo-boost'),is_array(get_option(self::HISTORY,[])),__('Migration successes/errors are logged.', 'multipify-seo-boost')]];}
 static function render(){if(!MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS))return;$c=self::checks();$ok=count(array_filter($c,function($x){return !empty($x[1]);}));echo ('<div class="card"><h2>' . esc_html__('V5.9 — Versioned migrations', 'multipify-seo-boost') . '</h2><p><strong>').intval($ok).'/'.count($c).'</strong> ' . esc_html__('checks passed. Migrations are idempotent and a settings snapshot is created before any schema change.', 'multipify-seo-boost') . '</p><table class="widefat striped"><tbody>';foreach($c as $x)echo '<tr><td>'.esc_html($x[0]).'</td><td>'.($x[1]?'✓':'⚠').'</td><td>'.esc_html($x[2]).'</td></tr>';echo '</tbody></table><p><a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=mpseo_v59_migrate'),'mpseo_v59_migrate')).'">' . esc_html__('Check / apply migrations', 'multipify-seo-boost') . '</a></p>';
  $bs=(array)get_option(self::BACKUPS,[]);if($bs){echo ('<h3>' . esc_html__('Recent snapshots', 'multipify-seo-boost') . '</h3><table class="widefat striped"><tr><th>' . esc_html__('Date', 'multipify-seo-boost') . '</th><th>' . esc_html__('Migration', 'multipify-seo-boost') . '</th><th>' . esc_html__('Action', 'multipify-seo-boost') . '</th></tr>');foreach($bs as $b){echo '<tr><td>'.esc_html(wp_date(esc_html__('Y-m-d H:i', 'multipify-seo-boost'),(int)$b['time'])).'</td><td>'.intval($b['from']).' → '.intval($b['to']).'</td><td><form method="post" action="'.esc_url(admin_url('admin-post.php')).('" onsubmit="return confirm(\'' . esc_js(__('Restore only the saved settings?', 'multipify-seo-boost')) . '\')"><input type="hidden" name="action" value="mpseo_v59_restore_settings"><input type="hidden" name="backup_id" value="').esc_attr($b['id']).'">';wp_nonce_field('mpseo_v59_restore_settings');echo ('<button class="button">' . esc_html__('Restore settings', 'multipify-seo-boost') . '</button></form></td></tr>');}echo '</table>';}
  echo ('<p class="description">' . esc_html__('MySQL DDL changes can cause an implicit commit: Multipify SEO Boost therefore does not claim a fake transactional rollback. Migrations can be replayed and settings are backed up before running.', 'multipify-seo-boost') . '</p></div>');}
}
