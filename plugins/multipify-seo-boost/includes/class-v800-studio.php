<?php
if (!defined('ABSPATH')) exit;
/**
 * V8.1 "Studio" navigation.
 * - One header, one row of section tabs, and a second bar with the section's sub-tabs (with icons).
 * - The WordPress sidebar shows the same sections, with the same names, as an always-open submenu.
 * - Ctrl/Cmd+K command palette.
 */
class MPSEO_V800_Studio {
 static function init(){
  remove_action('admin_notices',['MPSEO_V64_Design','global_nav'],1);
  remove_action('admin_notices',['MPSEO_V71_Visual_Polish','context_bar'],2);
  add_action('admin_notices',[__CLASS__,'header'],1);
  add_filter('admin_body_class',[__CLASS__,'body_class']);
  add_action('admin_enqueue_scripts',[__CLASS__,'assets'],20);
  add_filter('parent_file',[__CLASS__,'parent_file']);
  add_filter('submenu_file',[__CLASS__,'submenu_file'],10,2);
  add_action('admin_enqueue_scripts',[__CLASS__,'menu_css']);
 }
 static function current(){
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  return isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
 }
 static function current_section_param(){
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  return isset($_GET['section']) && is_string($_GET['section']) ? sanitize_key(wp_unslash($_GET['section'])) : '';
 }
 static function body_class($classes){return MPSEO_V64_Design::is_mpseo()?$classes.' mpseo-studio':$classes;}
 /**
  * Navigation map. Each section: [label, dashicon, items]. Each item: [label, dashicon, page slug, settings section or ''].
  * The first permitted item of a section is its landing page (also used in the WordPress sidebar).
  */
 static function map(){return [
  'overview'=>[__('Dashboard', 'multipify-seo-boost'),'dashicons-dashboard',[
   [__('Overview', 'multipify-seo-boost'),'dashicons-dashboard','mpseo-dashboard',''],
   [__('SEO priorities', 'multipify-seo-boost'),'dashicons-flag','mpseo-priorities',''],
   [__('SEO health', 'multipify-seo-boost'),'dashicons-heart','mpseo-health',''],
   [__('Notifications', 'multipify-seo-boost'),'dashicons-bell','mpseo-notifications',''],
  ]],
  'content'=>[__('Content', 'multipify-seo-boost'),'dashicons-admin-page',[
   [__('Bulk optimization', 'multipify-seo-boost'),'dashicons-edit-page','mpseo-bulk',''],
   [__('Title templates', 'multipify-seo-boost'),'dashicons-editor-table','mpseo-templates',''],
   [__('Internal links', 'multipify-seo-boost'),'dashicons-admin-links','mpseo-links',''],
   [__('Images & media', 'multipify-seo-boost'),'dashicons-format-image','mpseo-media',''],
   [__('Content to refresh', 'multipify-seo-boost'),'dashicons-update','mpseo-content-decay',''],
   [__('SEO history', 'multipify-seo-boost'),'dashicons-backup','mpseo-revisions',''],


   [__('On-page tools', 'multipify-seo-boost'),'dashicons-editor-paste-text','mpseo-settings','onpage'],
  ]],
  'sitemaps'=>[__('Sitemaps & indexing', 'multipify-seo-boost'),'dashicons-networking',[
   [__('Sitemaps & robots.txt', 'multipify-seo-boost'),'dashicons-networking','mpseo-indexing',''],
   [__('Indexing rules', 'multipify-seo-boost'),'dashicons-visibility','mpseo-technical',''],
   [__('URL check', 'multipify-seo-boost'),'dashicons-yes-alt','mpseo-indexing-inspector',''],
   [__('Crawling & AI', 'multipify-seo-boost'),'dashicons-performance','mpseo-settings','crawl'],
   [__('Search appearance', 'multipify-seo-boost'),'dashicons-search','mpseo-settings','appearance'],
   [__('More sitemaps', 'multipify-seo-boost'),'dashicons-rss','mpseo-settings','sitemaps_extra'],
  ]],
  'schema'=>[__('Schema & social', 'multipify-seo-boost'),'dashicons-editor-code',[
   [__('Structured data', 'multipify-seo-boost'),'dashicons-editor-code','mpseo-settings','schema'],
   [__('Archive Schema', 'multipify-seo-boost'),'dashicons-category','mpseo-schema-archives',''],
   [__('Schema graph', 'multipify-seo-boost'),'dashicons-share-alt2','mpseo-schema-graph',''],
   [__('Local SEO', 'multipify-seo-boost'),'dashicons-location','mpseo-local',''],
   [__('Social networks', 'multipify-seo-boost'),'dashicons-share','mpseo-settings','social'],
   [__('Breadcrumbs', 'multipify-seo-boost'),'dashicons-menu-alt3','mpseo-settings','breadcrumbs'],
  ]],
  'redirects'=>[__('Redirects', 'multipify-seo-boost'),'dashicons-randomize',[
   [__('Redirects & 404', 'multipify-seo-boost'),'dashicons-randomize','mpseo-redirects',''],
   [__('Automations', 'multipify-seo-boost'),'dashicons-controls-repeat','mpseo-automations',''],
   [__('Activation & 404 log', 'multipify-seo-boost'),'dashicons-admin-generic','mpseo-settings','redirects'],
  ]],
  'analysis'=>[__('Analysis', 'multipify-seo-boost'),'dashicons-chart-area',[
   [__('SEO audit', 'multipify-seo-boost'),'dashicons-search','mpseo-audit',''],
   [__('Google statistics', 'multipify-seo-boost'),'dashicons-chart-line','mpseo-statistics',''],
   ['PageSpeed','dashicons-performance','mpseo-pagespeed',''],
   [__('Opportunities', 'multipify-seo-boost'),'dashicons-lightbulb','mpseo-performance',''],
   [__('Keyword tracking', 'multipify-seo-boost'),'dashicons-chart-line','mpseo-keywords',''],
   [__('Reports & alerts', 'multipify-seo-boost'),'dashicons-email-alt','mpseo-settings','reports'],
  ]],
  
  'settings'=>[__('Settings', 'multipify-seo-boost'),'dashicons-admin-generic',[
   [__('General settings', 'multipify-seo-boost'),'dashicons-admin-generic','mpseo-settings','*'],
   [__('Setup wizard', 'multipify-seo-boost'),'dashicons-welcome-learn-more','mpseo-setup',''],
   [__('Connections', 'multipify-seo-boost'),'dashicons-admin-network','mpseo-connections',''],
   [__('SEO import', 'multipify-seo-boost'),'dashicons-database-import','mpseo-import',''],
   [__('Tools', 'multipify-seo-boost'),'dashicons-admin-tools','mpseo-tools',''],
   [__('File editor', 'multipify-seo-boost'),'dashicons-media-code','mpseo-file-editor',''],
   [__('Access & permissions', 'multipify-seo-boost'),'dashicons-groups','mpseo-access',''],
   [__('Security', 'multipify-seo-boost'),'dashicons-shield','mpseo-security',''],
   [__('Diagnostics', 'multipify-seo-boost'),'dashicons-sos','mpseo-diagnostics',''],
   [__('Modules', 'multipify-seo-boost'),'dashicons-screenoptions','mpseo-features',''],



  ]],
 ];}
 static function item_url($i){return admin_url('admin.php?page='.$i[2].(($i[3]!==''&&$i[3]!=='*')?'&section='.$i[3]:''));}
 /** Map filtered by capability (empty sections removed). */
 static function nav(){
  $out=[];
  foreach(self::map() as $key=>$s){
   $items=array_values(array_filter($s[2],function($i){return current_user_can(MPSEO_V64_Design::capability_for($i[2]));}));
   if($items)$out[$key]=[$s[0],$s[1],$items];
  }
  return $out;
 }
 /** Settings sections that live under another navigation section. */
 static function settings_owner($section){
  foreach(self::map() as $key=>$s){foreach($s[2] as $i){if($i[2]==='mpseo-settings'&&$i[3]===$section)return $key;}}
  return 'settings';
 }
 /** [section key, item index] for the current screen. */
 static function locate($nav=null){
  $nav=$nav??self::nav();$page=self::current();$sec=self::current_section_param();
  foreach($nav as $key=>$s){
   foreach($s[2] as $n=>$i){
    if($i[2]!==$page)continue;
    if($page!=='mpseo-settings')return [$key,$n];
    $owner=self::settings_owner($sec);
    if($i[3]===$sec||($i[3]==='*'&&$owner==='settings'))return [$key,$n];
   }
  }
  return [array_key_first($nav)?:'overview',-1];
 }
 static function header(){
  if(!MPSEO_V64_Design::is_mpseo())return;
  $nav=self::nav();if(!$nav)return;
  list($active,$idx)=self::locate($nav);
  $title=$idx>=0?$nav[$active][2][$idx][0]:get_admin_page_title();
  echo '<header class="mpseo-studio-header" role="banner">';
  echo '<div class="mpseo-studio-top"><a class="mpseo-studio-brand" href="'.esc_url(admin_url('admin.php?page=mpseo-dashboard')).'"><span class="mpseo-studio-logo" aria-hidden="true">M</span><span class="mpseo-studio-brand-text">Multipify <b>SEO</b></span></a>';
  echo ('<nav class="mpseo-studio-crumbs" aria-label="' . esc_attr__('Breadcrumbs', 'multipify-seo-boost') . '"><span>').esc_html($nav[$active][0]).'</span><span aria-hidden="true">/</span><strong>'.esc_html($title).'</strong></nav>';
  echo ('<button type="button" class="mpseo-studio-search" data-mpseo-palette aria-haspopup="dialog"><span class="dashicons dashicons-search" aria-hidden="true"></span><span>' . esc_html__('Search for a tool or content…', 'multipify-seo-boost') . '</span><kbd>Ctrl K</kbd></button>');
  if(current_user_can(MPSEO_V64_Design::capability_for('mpseo-notifications')))echo '<a class="mpseo-studio-icon" href="'.esc_url(admin_url('admin.php?page=mpseo-notifications')).'" title="' . esc_attr__('Notifications', 'multipify-seo-boost') . '"><span class="dashicons dashicons-bell" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__('Notifications', 'multipify-seo-boost') . '</span></a>';
  echo ('</div><nav class="mpseo-studio-tabs" aria-label="' . esc_attr__('Multipify SEO sections', 'multipify-seo-boost') . '" role="tablist">');
  foreach($nav as $key=>$s){
   $is=$key===$active;
   // Each main tab opens its sub-tab bar right away (no page load). Without JavaScript it links to the section's first page.
   echo '<a class="mpseo-studio-tab'.($is?' is-active':'').'" role="tab" id="mpseo-tab-'.esc_attr($key).'" data-mpseo-section="'.esc_attr($key).'" aria-controls="mpseo-sub-'.esc_attr($key).'" aria-selected="'.($is?'true':'false').'" href="'.esc_url(self::item_url($s[2][0])).'"><span class="dashicons '.esc_attr($s[1]).'" aria-hidden="true"></span>'.esc_html($s[0]).'<span class="mpseo-studio-count" aria-label="'.esc_attr(count($s[2]).' '.__('sub-tabs', 'multipify-seo-boost')).'">'.intval(count($s[2])).'</span></a>';
  }
  echo '</nav>';
  foreach($nav as $key=>$s){
   $is=$key===$active;
   echo '<nav class="mpseo-studio-subtabs" id="mpseo-sub-'.esc_attr($key).'" role="tabpanel" aria-labelledby="mpseo-tab-'.esc_attr($key).'"'.($is?'':' hidden').'>';
   foreach($s[2] as $n=>$i){
    $here=$is&&$n===$idx;
    echo '<a class="mpseo-studio-subtab'.($here?' is-active':'').'" href="'.esc_url(self::item_url($i)).'"'.($here?' aria-current="page"':'').'><span class="dashicons '.esc_attr($i[1]).'" aria-hidden="true"></span>'.esc_html($i[0]).'</a>';
   }
   echo '</nav>';
  }
  echo '</header>';
  if(class_exists('MPSEO_V51_Hero'))MPSEO_V51_Hero::render($nav[$active][0],$title,$nav[$active][1]);
 }
 /** WordPress sidebar: same section names as the header, always unfolded. Hidden entries keep pages accessible. */
 static function wp_menu(){
  global $submenu;
  if(empty($submenu['mpseo-dashboard'])||!is_array($submenu['mpseo-dashboard']))return;
  $registered=[];foreach($submenu['mpseo-dashboard'] as $item){if(isset($item[2]))$registered[(string)$item[2]]=$item;}
  $visible=[];$landing_slugs=[];
  foreach(self::map() as $key=>$s){
   $first=$s[2][0];$cap=MPSEO_V64_Design::capability_for($first[2]);
   $slug=($first[3]!==''&&$first[3]!=='*')?'admin.php?page='.$first[2].'&section='.$first[3]:$first[2];
   $visible[]=[$s[0],$cap,$slug,$s[0],'mpseo-menu-section mpseo-menu-'.$key];
   $landing_slugs[$slug]=true;
  }
  $hidden=[];
  foreach($registered as $slug=>$item){
   if(isset($landing_slugs[$slug]))continue;
   $item[4]=trim(($item[4]??'').' mpseo-menu-hidden');$hidden[]=$item;
  }
  $submenu['mpseo-dashboard']=array_merge($visible,$hidden); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reorders this plugin's own submenu; every registered page is kept.
 }
 static function parent_file($file){return MPSEO_V64_Design::is_mpseo()?'mpseo-dashboard':$file;}
 static function submenu_file($file,$parent=''){
  if(!MPSEO_V64_Design::is_mpseo())return $file;
  $nav=self::map();list($active)=self::locate(self::nav());
  if(!isset($nav[$active]))return $file;
  $first=$nav[$active][2][0];
  return ($first[3]!==''&&$first[3]!=='*')?'admin.php?page='.$first[2].'&section='.$first[3]:$first[2];
 }
 static function menu_css(){
  MPSEO_Inline_Assets::style('#adminmenu .mpseo-menu-hidden{display:none!important}'
  .'#adminmenu .mpseo-menu-speed a:before{content:"\\f226";font-family:dashicons;display:inline-block;margin-right:6px;vertical-align:-3px;font-size:16px;line-height:1;color:#fbbf24}#adminmenu .mpseo-menu-speed a{font-weight:600}'
  .'@media screen and (min-width:961px){body:not(.folded) #adminmenu #toplevel_page_mpseo-dashboard.wp-not-current-submenu .wp-submenu{position:static;display:block;margin:0;padding:7px 0 8px;top:auto;left:auto;min-width:0;box-shadow:none;border:0;background:#2c3338}'
  .'body:not(.folded) #adminmenu #toplevel_page_mpseo-dashboard.wp-not-current-submenu .wp-submenu .wp-submenu-head{display:none}'
  .'body:not(.folded) #adminmenu #toplevel_page_mpseo-dashboard.wp-not-current-submenu .wp-submenu a{padding-left:12px}'
  .'body:not(.folded) #adminmenu #toplevel_page_mpseo-dashboard.wp-not-current-submenu.opensub .wp-submenu{left:auto}'
  .'body:not(.folded) #adminmenu #toplevel_page_mpseo-dashboard.wp-not-current-submenu:hover:after,body:not(.folded) #adminmenu #toplevel_page_mpseo-dashboard.wp-not-current-submenu.opensub:after{display:none}}');
 }
 /** Guided setup: steps are detected automatically; the card disappears once everything is done. */
 static function checklist(){
  $s=(array)get_option(MPSEO_Core::SETTINGS,[]);
  $gsc=false;if(class_exists('MPSEO_Search_Console')&&method_exists('MPSEO_Search_Console','token')){$t=MPSEO_Search_Console::token();$gsc=!empty($t['access_token']);}
  $optimized=get_posts(['post_type'=>'any','post_status'=>'publish','posts_per_page'=>1,'fields'=>'ids','no_found_rows'=>true,
   // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only, single-row existence check.
   'meta_query'=>[['key'=>MPSEO_V763_Score_Index::KEY,'value'=>80,'compare'=>'>=','type'=>'NUMERIC']]]);
  $cleanup=false;foreach(array_keys(MPSEO_V802_Cleanup::options()) as $k){if(($s[$k]??'0')==='1'){$cleanup=true;break;}}
  $steps=[
   [!empty($s['company_name']),__('Site identity', 'multipify-seo-boost'),__('Organization name and type for Google.', 'multipify-seo-boost'),'mpseo-settings&section=general'],
   [$gsc||!empty($s['gsc']),__('Connect Google', 'multipify-seo-boost'),__('Search Console or verification code.', 'multipify-seo-boost'),'mpseo-connections'],
   [MPSEO_Sitemaps::config()['mode']!=='off',__('Sitemap active', 'multipify-seo-boost'),__('Help Google find all your pages.', 'multipify-seo-boost'),'mpseo-indexing'],
   [!empty($s['social_default_image']),__('Sharing image', 'multipify-seo-boost'),__('Default image on Facebook, LinkedIn, X.', 'multipify-seo-boost'),'mpseo-settings&section=social'],
   [(bool)$optimized,__('Optimize a first piece of content', 'multipify-seo-boost'),__('Reach a score of 80/100 on one page.', 'multipify-seo-boost'),'mpseo-bulk'],
   [$cleanup,__('Clean up crawling', 'multipify-seo-boost'),__('Make your pages’ code lighter in one click.', 'multipify-seo-boost'),'mpseo-settings&section=crawl'],
  ];
  $done=count(array_filter(array_column($steps,0)));$total=count($steps);
  if($done>=$total)return;
  $pct=(int)round($done/$total*100);
  echo ('<section class="mpseo-panel mpseo-checklist" aria-labelledby="mpseo-checklist-title"><div class="mpseo-checklist-head"><div><h2 id="mpseo-checklist-title">' . esc_html__('Get started', 'multipify-seo-boost') . '</h2><p>').esc_html(($total-$done).' ' . esc_html__('step(s) left for a complete SEO configuration.', 'multipify-seo-boost')).'</p></div><div class="mpseo-checklist-progress">'.intval($done).' / '.intval($total).'<div class="mpseo-checklist-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.intval($pct).'"><span style="width:'.intval($pct).'%"></span></div></div></div><ol>';
  foreach($steps as $st){
   $slug=explode('&',$st[3])[0];
   if(!current_user_can(MPSEO_V64_Design::capability_for($slug)))continue;
   echo '<li class="'.($st[0]?'is-done':'').'"><a href="'.esc_url(admin_url('admin.php?page='.$st[3])).'"><span class="mpseo-check" aria-hidden="true"></span><span><strong>'.esc_html($st[1]).'</strong><small>'.esc_html($st[2]).'</small></span><span class="screen-reader-text">'.($st[0]?esc_html__('Done', 'multipify-seo-boost'):esc_html__('To do', 'multipify-seo-boost')).'</span></a></li>';
  }
  echo '</ol></section>';
 }
 static function assets($hook){
  if(!MPSEO_V64_Design::is_mpseo())return;
  wp_enqueue_style('mpseo-studio',plugins_url('assets/studio.css',MPSEO_FILE),['mpseo'],MPSEO_VERSION);
  wp_enqueue_script('mpseo-studio',plugins_url('assets/studio.js',MPSEO_FILE),[],MPSEO_VERSION,true);
  $items=[];foreach(self::nav() as $s){foreach($s[2] as $i)$items[]=['label'=>$i[0],'group'=>$s[0],'url'=>self::item_url($i)];}
  $actions=[
   ['label'=>__('Add a redirect', 'multipify-seo-boost'),'group'=>__('Action', 'multipify-seo-boost'),'url'=>admin_url('admin.php?page=mpseo-redirects#mpseo-add-redirect'),'cap'=>MPSEO_Access::CAP_REDIRECTS],
   ['label'=>__('Run a site audit', 'multipify-seo-boost'),'group'=>__('Action', 'multipify-seo-boost'),'url'=>admin_url('admin.php?page=mpseo-audit'),'cap'=>MPSEO_Access::CAP_AUDIT],
   ['label'=>__('View the XML sitemap', 'multipify-seo-boost'),'group'=>__('Link', 'multipify-seo-boost'),'url'=>home_url('/'.(MPSEO_Sitemaps::config()['mode']==='multipify'?'seo-sitemap.xml':'wp-sitemap.xml')),'cap'=>MPSEO_Access::CAP_MANAGE],
   ['label'=>__('View robots.txt', 'multipify-seo-boost'),'group'=>__('Link', 'multipify-seo-boost'),'url'=>home_url('/robots.txt'),'cap'=>MPSEO_Access::CAP_MANAGE],
   ['label'=>__('View llms.txt', 'multipify-seo-boost'),'group'=>__('Link', 'multipify-seo-boost'),'url'=>home_url('/llms.txt'),'cap'=>MPSEO_Access::CAP_MANAGE],
  ];
  foreach($actions as $a){if(current_user_can($a['cap'])){unset($a['cap']);$items[]=$a;}}
  wp_localize_script('mpseo-studio','MPSEOStudio',['items'=>$items,'rest'=>esc_url_raw(rest_url('wp/v2/search')),'nonce'=>wp_create_nonce('wp_rest'),'editBase'=>admin_url('post.php?action=edit&post=')]);
 }
}
