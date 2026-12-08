<?php
if (!defined('ABSPATH')) exit;
class MPSEO_Notifications {
 static function init(){add_action('admin_menu',[__CLASS__,'menu'],31);}
 static function menu(){add_submenu_page('mpseo-dashboard',__('Notification center', 'multipify-seo-boost'),__('Notifications', 'multipify-seo-boost'),'manage_options','mpseo-notifications',[__CLASS__,'page']);}
 static function items(){
  $out=[];$score=(int)get_option('mpseo_health_score',0);if($score&&$score<70)$out[]=['critical',__('Low SEO health', 'multipify-seo-boost'),(__('The health score is', 'multipify-seo-boost') . ' ').$score.'/100. '.__('Run an audit and fix the priority errors.', 'multipify-seo-boost'),admin_url('admin.php?page=mpseo-health')];
  // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only, paginated meta filter.
  $q=new WP_Query(['post_type'=>get_post_types(['public'=>true]),'post_status'=>'publish','posts_per_page'=>1,'meta_query'=>[['key'=>MPSEO_Meta::D,'compare'=>'NOT EXISTS']]]);if($q->found_posts)$out[]=['important',__('Metadata to complete', 'multipify-seo-boost'),sprintf(/* translators: %d: number of items. */ __('Items that may lack a custom meta description: %d', 'multipify-seo-boost'),(int)$q->found_posts),admin_url('admin.php?page=mpseo-bulk')];
  if(!MPSEO_Core::setting('gsc_property'))$out[]=['recommended',__('Search Console not configured', 'multipify-seo-boost'),__('Connect Search Console to get clicks, impressions, CTR and positions.', 'multipify-seo-boost'),admin_url('admin.php?page=mpseo-connections')];
  if(!MPSEO_Core::setting('indexnow'))$out[]=['recommended',__('IndexNow not configured', 'multipify-seo-boost'),__('Add an IndexNow key if you want to notify compatible engines faster.', 'multipify-seo-boost'),admin_url('admin.php?page=mpseo-settings')];
  return $out;
 }
 static function level_label($l){$m=['critical'=>__('Critical', 'multipify-seo-boost'),'important'=>__('Important', 'multipify-seo-boost'),'recommended'=>__('Recommended', 'multipify-seo-boost')];return $m[$l]??ucfirst((string)$l);}
 static function page(){echo ('<div class="wrap mpseo"><h1>' . esc_html__('SEO notification center', 'multipify-seo-boost') . '</h1><p>' . esc_html__('Priorities calculated from the configuration and the state of the site.', 'multipify-seo-boost') . '</p>');foreach(self::items() as $x){echo '<div class="card" style="margin:12px 0;max-width:900px"><span class="pill">'.esc_html(self::level_label($x[0])).'</span><h2>'.esc_html($x[1]).'</h2><p>'.esc_html($x[2]).'</p><a class="button" href="'.esc_url($x[3]).'">' . esc_html__('Open', 'multipify-seo-boost') . '</a></div>';}if(!self::items())echo ('<div class="card"><h2>' . esc_html__('✓ Nothing high-priority detected', 'multipify-seo-boost') . '</h2></div>');echo '</div>';}
}
