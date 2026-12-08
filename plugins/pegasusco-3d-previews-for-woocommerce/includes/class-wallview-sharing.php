<?php
/** Explicitly opted in, aggregate only reporting. */
defined('ABSPATH') || exit;
final class WallView_Sharing {
 const STATE='wallview_sharing_state';
 const HOOK='wallview_share_opens';
 public static function init(){
  add_action('update_option_wallview_store',[__CLASS__,'changed'],10,2);
  add_action('add_option_wallview_store',static function($name,$value){self::changed([],$value);},10,2);
  add_filter('cron_schedules',static function($s){$s['wallview_monthly']=['interval'=>30*DAY_IN_SECONDS,'display'=>__('Monthly','pegasusco-3d-previews-for-woocommerce')];return $s;});
  add_action(self::HOOK,[__CLASS__,'send']);
 }
 public static function total(){global $wpdb;return get_option('wallview_stats_schema')==='1'?max(0,(int)$wpdb->get_var('SELECT SUM(views) FROM '.$wpdb->prefix.'wallview_usage')):0;}
 public static function changed($old,$new){
  if(empty($new['share_opens'])){wp_clear_scheduled_hook(self::HOOK);delete_option(self::STATE);return;}
  if(empty($old['share_opens']))update_option(self::STATE,['baseline'=>self::total(),'consent'=>wp_generate_uuid4()],false);
  if(!wp_next_scheduled(self::HOOK))wp_schedule_event(time()+30*DAY_IN_SECONDS,'wallview_monthly',self::HOOK);
 }
 public static function send(){
  if(!WallView_Store::get('share_opens')||!WallView_Store::get('statistics')||!WallView_Store::get('enabled'))return;
  $lock=get_option('wallview_sharing_lock');if($lock&&$lock<time()-300)delete_option('wallview_sharing_lock');
  if(!add_option('wallview_sharing_lock',time(),'','no'))return;
  try{
   $state=get_option(self::STATE);
   if(!is_array($state)){update_option(self::STATE,['baseline'=>self::total(),'consent'=>wp_generate_uuid4()],false);return;}
   if(empty($state['pending'])){
    $total=self::total();$count=min(10000000,max(0,$total-(int)$state['baseline']));if(!$count)return;
    $state['pending']=['batch'=>wp_generate_uuid4(),'opens'=>$count];update_option(self::STATE,$state,false);
   }
   $response=wp_remote_post('https://www.pegasusco.com.au/api/plugins/usage',['timeout'=>10,'redirection'=>0,'user-agent'=>'PegasusCo-3D-Previews/'.WALLVIEW_VERSION,'headers'=>['Content-Type'=>'application/json'],'body'=>wp_json_encode($state['pending'])]);
   if(!is_wp_error($response)&&wp_remote_retrieve_response_code($response)===204&&WallView_Store::get('share_opens')&&(get_option(self::STATE)['consent']??null)===($state['consent']??null)){
    $state['baseline']+=(int)$state['pending']['opens'];unset($state['pending']);update_option(self::STATE,$state,false);
   }
  }finally{delete_option('wallview_sharing_lock');}
 }
}
