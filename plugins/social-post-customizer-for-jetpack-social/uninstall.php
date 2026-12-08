<?php
declare(strict_types=1);
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
function jspc_delete_site_data(): void {
 foreach([
  'jspc_options',
  'jspc_version',
  'jspc_db_version',
  'jspc_settings',
  'jspc_migration_version',
  'jspc_cache',
  'jspc_logs',
   'jspc_max_logs',
  ] as $o){delete_option($o);}

 foreach(['jspc_cache','jspc_preview','jspc_preview_cache','jspc_system_info','jspc_plugin_check'] as $t){
  delete_transient($t);
 }

 foreach(['jspc_clean_logs','jspc_clear_cache','jspc_sync'] as $event){
  while(false !== ($timestamp = wp_next_scheduled($event))){
   wp_unschedule_event($timestamp,$event);
  }
 }
}
if(is_multisite()){
 foreach(get_sites(['fields'=>'ids']) as $id){
  switch_to_blog((int)$id); jspc_delete_site_data(); restore_current_blog();
 }
 delete_site_option('jspc_network_settings');
 delete_site_transient('jspc_network_cache');
}else{ jspc_delete_site_data(); }
do_action('jspc_uninstall');
