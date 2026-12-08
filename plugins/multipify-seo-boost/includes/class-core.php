<?php
if (!defined('ABSPATH')) exit;
final class MPSEO_Core {
 const SETTINGS='mpseo_settings'; const PLAN='mpseo_plan';
 
 static function init(){ /* Rewrite rules are registered by module init; never rewrite on every version update. */ 
  
  MPSEO_Admin::init(); MPSEO_Meta::init(); MPSEO_Sitemaps::init(); MPSEO_Redirects::init(); MPSEO_Image::init(); MPSEO_Local::init(); MPSEO_IndexNow::init(); MPSEO_PageSpeed::init(); MPSEO_Content_Intelligence::init(); MPSEO_Revisions::init(); MPSEO_Statistics::init(); MPSEO_Search_Console::init(); MPSEO_Performance_Insights::init(); MPSEO_Site_Audit::init(); MPSEO_Health::init(); MPSEO_Setup_Wizard::init(); MPSEO_Taxonomy_SEO::init(); MPSEO_RSS_SEO::init(); MPSEO_Author_SEO::init(); MPSEO_SEO_Tools::init(); MPSEO_Bulk_Editor::init(); MPSEO_Index_Controls::init(); MPSEO_Advanced_SEO::init(); MPSEO_Importers::init(); MPSEO_Woo_SEO::init(); MPSEO_Link_Assistant::init(); MPSEO_Templates::init(); MPSEO_Access::init(); if(get_option('mpseo_access_caps_version')!==MPSEO_VERSION){MPSEO_Access::install();update_option('mpseo_access_caps_version',MPSEO_VERSION,false);} MPSEO_Multisite::init(); MPSEO_V3_Product_SEO::init(); MPSEO_Media_Center::init(); MPSEO_Notifications::init(); MPSEO_V31_Technical::init(); MPSEO_V37_Content_Decay::init(); MPSEO_V38_Schema_Archives::init(); MPSEO_V39_Automations::init(); MPSEO_V41_Social::init(); MPSEO_V42_Schema_Graph::init(); MPSEO_V43_Indexing_Inspector::init(); MPSEO_Diagnostics::init(); MPSEO_V49_Scalability::init(); MPSEO_V52_Security::init(); MPSEO_V53_Quality::init(); MPSEO_V54_Hardening::init(); MPSEO_V56_Compatibility::init(); MPSEO_V57_Lifecycle::init(); MPSEO_V58_Data_Integrity::init(); MPSEO_V59_Migrations::init(); MPSEO_V60_Production::init(); MPSEO_V61_UI::init(); MPSEO_V64_Design::init(); MPSEO_V65_App_UI::init(); MPSEO_V66_Editor_UI::init(); MPSEO_V71_Visual_Polish::init(); MPSEO_V72_Analytics_UI::init();
  add_action('rest_api_init',[__CLASS__,'rest']); add_shortcode('multipify_breadcrumbs',[__CLASS__,'breadcrumbs']);
 }
 static function activate(){ MPSEO_Access::install(); update_option('mpseo_access_caps_version',MPSEO_VERSION,false); if(!get_option(self::SETTINGS)) update_option(self::SETTINGS,MPSEO_Admin::defaults()); MPSEO_Redirects::install(); MPSEO_Revisions::install(); MPSEO_V49_Scalability::install(); update_option(MPSEO_V49_Scalability::DBOPT,MPSEO_V49_Scalability::DBV,false); MPSEO_Sitemaps::rewrite(); MPSEO_V31_Technical::rewrite(); MPSEO_Health::sync_schedule(); flush_rewrite_rules(); }
 static function deactivate(){wp_clear_scheduled_hook('mpseo_daily_health_event');flush_rewrite_rules();}
 static function setting($k,$d=''){ $o=get_option(self::SETTINGS,[]); return $o[$k]??$d; }
 static function rest(){register_rest_route('multipify-seo/v1','/status',['methods'=>'GET','permission_callback'=>fn()=>MPSEO_Access::can(MPSEO_Access::CAP_SETTINGS),'callback'=>fn()=>['version'=>MPSEO_VERSION,'site'=>home_url()]]);}
 
 /** Shared trail for a post (without the home page), used by the visible breadcrumbs and the BreadcrumbList schema. */
 static function trail_for_post($p){
  $out=[];
  $term_chain=function($term)use(&$out){foreach(array_reverse(get_ancestors($term->term_id,$term->taxonomy,'taxonomy')) as $a){$t=get_term($a,$term->taxonomy);if($t&&!is_wp_error($t)){$l=get_term_link($t);if(!is_wp_error($l))$out[]=[$l,$t->name];}}};
  if($p->post_type==='post'||$p->post_type==='product'){
   $page_for_posts=(int)get_option('page_for_posts');
   if($p->post_type==='post'&&$page_for_posts)$out[]=[get_permalink($page_for_posts),get_the_title($page_for_posts)];
   if($p->post_type==='product'&&function_exists('wc_get_page_id')&&wc_get_page_id('shop')>0)$out[]=[get_permalink(wc_get_page_id('shop')),get_the_title(wc_get_page_id('shop'))];
   $terms=get_the_terms($p,$p->post_type==='product'?'product_cat':'category');
   if($terms&&!is_wp_error($terms)){
    usort($terms,function($a,$b){return count(get_ancestors($b->term_id,$b->taxonomy,'taxonomy'))<=>count(get_ancestors($a->term_id,$a->taxonomy,'taxonomy'));});
    $main=apply_filters('mpseo_primary_term',$terms[0],$p,$terms);$term_chain($main);$l=get_term_link($main);if(!is_wp_error($l))$out[]=[$l,$main->name];
   }
  }
  foreach(array_reverse(get_post_ancestors($p)) as $a)$out[]=[get_permalink($a),get_the_title($a)];
  $out[]=[get_permalink($p),get_the_title($p)];
  return $out;
 }
 /** Breadcrumb trail: full page hierarchy, main category for posts and products, term ancestors on archives. */
 static function breadcrumbs(...$args){return wp_kses_post((string)self::breadcrumbs_html(...$args));}
 static function breadcrumbs_html(){
  if(is_front_page())return '';
  $opt=function($k,$d){return (string)MPSEO_Core::setting($k,$d);};
  if($opt('bc_enabled','1')!=='1')return '';
  $home_label=$opt('bc_home_label','')!==''?$opt('bc_home_label',''):__('Home', 'multipify-seo-boost');
  $crumbs=[[home_url('/'),$home_label]];
  $term_chain=function($term)use(&$crumbs){foreach(array_reverse(get_ancestors($term->term_id,$term->taxonomy,'taxonomy')) as $a){$t=get_term($a,$term->taxonomy);if($t&&!is_wp_error($t)){$l=get_term_link($t);if(!is_wp_error($l))$crumbs[]=[$l,$t->name];}}};
  if(is_singular()){
   $p=get_queried_object();
   if($p instanceof WP_Post){foreach(self::trail_for_post($p) as $c)$crumbs[]=$c;$crumbs[count($crumbs)-1][0]='';}
  }elseif(is_category()||is_tag()||is_tax()){
   $t=get_queried_object();if($t instanceof WP_Term){$term_chain($t);$crumbs[]=['',$t->name];}
  }elseif(is_search()){$crumbs[]=['',(__('Search:', 'multipify-seo-boost') . ' ').get_search_query()];}
  elseif(is_404()){$crumbs[]=['',__('Page not found', 'multipify-seo-boost')];}
  elseif(is_archive()){$crumbs[]=['',wp_strip_all_tags(get_the_archive_title())];}
  elseif(is_home()){$crumbs[]=['',get_the_title((int)get_option('page_for_posts'))];}
  if($opt('bc_show_home','1')!=='1'&&count($crumbs)>1)array_shift($crumbs);
  if($opt('bc_show_current','1')!=='1'&&count($crumbs)>1){$lastc=end($crumbs);if($lastc[0]==='')array_pop($crumbs);}
  $bold=$opt('bc_bold_current','1')==='1';$sep=$opt('bc_separator','›');$prefix=$opt('bc_prefix','');
  $parts=[];$last=count($crumbs)-1;
  foreach($crumbs as $i=>$c){$parts[]=($c[0]!==''&&$i<$last)?'<a href="'.esc_url($c[0]).'">'.esc_html($c[1]).'</a>':'<span aria-current="page"'.($bold?' class="is-current"':'').'>'.esc_html($c[1]).'</span>';}
  return ('<nav class="mpseo-breadcrumbs" aria-label="' . esc_attr__('Breadcrumbs', 'multipify-seo-boost') . '">').($prefix!==''?'<span class="mpseo-breadcrumbs-prefix">'.esc_html($prefix).'</span> ':'').implode(' <span class="mpseo-breadcrumbs-sep" aria-hidden="true">'.esc_html($sep).'</span> ',$parts).'</nav>';
 }
}
