<?php
/** Storewide presentation settings and aggregate product usage. */
defined('ABSPATH') || exit;
final class WallView_Store {
 const OPTION='wallview_store';
 public static function defaults(){return ['enabled'=>true,'dimensions'=>true,'hotspots'=>true,'ar'=>true,'poster'=>true,'diagnostics'=>true,'statistics'=>true,'share_opens'=>false,'control_mode'=>'auto','attribute_modes'=>[],'product_button'=>true,'catalogue_button'=>true,'product_position'=>'after_cart','catalogue_position'=>'after_cart','button_label'=>__('View in 3D','pegasusco-3d-previews-for-woocommerce'),'button_style'=>'theme','button_background'=>'#192f3e','button_colour'=>'#ffffff','button_radius'=>8,'button_size'=>15,'button_padding'=>16,'button_full'=>false];}
 public static function settings(){$s=array_merge(self::defaults(),(array)get_option(self::OPTION,[]));unset($s['usdz']);return $s;}
 public static function get($key){return self::settings()[$key]??null;}
 public static function init(){
  WallView_Sharing::init();
  add_action('admin_menu',[__CLASS__,'menu']);
  add_action('admin_init',[__CLASS__,'register']);
  add_action('admin_enqueue_scripts',[__CLASS__,'assets']);
  add_action('wp_ajax_wallview_record',[__CLASS__,'record']);
  add_action('wp_ajax_nopriv_wallview_record',[__CLASS__,'record']);
  add_action('woocommerce_single_product_summary',[__CLASS__,'product_button'],25);
  add_action('woocommerce_single_product_summary',[__CLASS__,'product_button_after'],35);
  add_action('woocommerce_before_shop_loop_item',static function(){self::catalogue_button('before_title');},5);
  add_action('woocommerce_after_shop_loop_item',static function(){self::catalogue_button('after_price');},7);
  add_action('woocommerce_after_shop_loop_item',static function(){self::catalogue_button('after_cart');},15);
  foreach(['product-image'=>'before_title','product-price'=>'after_price','product-button'=>'after_cart'] as $block=>$position){
   add_filter('render_block_woocommerce/'.$block,static function($html,$parsed,$instance)use($position){
    if(is_admin()||empty($instance->context['postId'])||!self::get('catalogue_button')||self::get('catalogue_position')!==$position||!is_shop()&&!is_product_taxonomy())return $html;
    $preview=WallView::render(['id'=>$instance->context['postId']]);return $position==='before_title'?$preview.$html:$html.$preview;
   },15,3);
  }
 }
 public static function product_button(){if(self::get('product_button')&&self::get('product_position')==='before_cart')echo WallView::render();}
 public static function product_button_after(){if(self::get('product_button')&&self::get('product_position')==='after_cart')echo WallView::render();}
 public static function catalogue_button($position){global $product;if($product&&self::get('catalogue_button')&&self::get('catalogue_position')===$position)echo WallView::render(['id'=>$product->get_id()]);}
 public static function clean($raw){
  $raw=is_array($raw)?$raw:[];$s=self::defaults();
  foreach(['enabled','dimensions','hotspots','ar','poster','diagnostics','statistics','share_opens','product_button','catalogue_button','button_full'] as $key)$s[$key]=!empty($raw[$key])&&is_scalar($raw[$key]);
  if(!$s['statistics'])$s['share_opens']=false;
  foreach(['control_mode'=>array_keys(WallView::control_modes()),'product_position'=>['before_cart','after_cart'],'catalogue_position'=>['before_title','after_price','after_cart'],'button_style'=>['theme','solid','outline']] as $key=>$values)if(in_array($raw[$key]??null,$values,true))$s[$key]=$raw[$key];
  foreach(['button_background','button_colour'] as $key)$s[$key]=sanitize_hex_color(is_string($raw[$key]??null)?$raw[$key]:'')?:$s[$key];
  foreach(['button_radius'=>[0,50],'button_size'=>[12,28],'button_padding'=>[8,32]] as $key=>$range)if(isset($raw[$key])&&is_scalar($raw[$key])&&is_numeric($raw[$key]))$s[$key]=max($range[0],min($range[1],(int)$raw[$key]));
  $s['button_label']=is_string($raw['button_label']??null)?wp_html_excerpt(sanitize_text_field($raw['button_label']),80,''):$s['button_label'];if(!$s['button_label'])$s['button_label']=self::defaults()['button_label'];
  foreach(wc_get_attribute_taxonomies() as $attribute){$name=wc_attribute_taxonomy_name($attribute->attribute_name);$mode=$raw['attribute_modes'][$name]??'';if(is_string($mode)&&array_key_exists($mode,WallView::control_modes()))$s['attribute_modes'][$name]=$mode;}
  return $s;
 }
 public static function register(){
  register_setting('wallview_store',self::OPTION,['type'=>'array','sanitize_callback'=>[__CLASS__,'clean'],'default'=>self::defaults()]);
  // WordPress Settings API otherwise requires manage_options, excluding shop managers.
  add_filter('option_page_capability_wallview_store',static function(){return 'manage_woocommerce';});
  if(current_user_can('manage_woocommerce'))self::install();
 }
 public static function install(){
  if(get_option('wallview_stats_schema')==='1')return;
  global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$table=$wpdb->prefix.'wallview_usage';$charset=$wpdb->get_charset_collate();
  dbDelta("CREATE TABLE $table (day date NOT NULL, product_id bigint(20) unsigned NOT NULL, views bigint(20) unsigned NOT NULL DEFAULT 0, ar_attempts bigint(20) unsigned NOT NULL DEFAULT 0, PRIMARY KEY  (day,product_id)) $charset;");
  if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table)update_option('wallview_stats_schema','1',false);
 }
 public static function menu(){
  add_menu_page(__('3D Previews','pegasusco-3d-previews-for-woocommerce'),__('3D Previews','pegasusco-3d-previews-for-woocommerce'),'manage_woocommerce','wallview',[__CLASS__,'page'],'dashicons-format-gallery',56);
  add_submenu_page('wallview',__('Settings','pegasusco-3d-previews-for-woocommerce'),__('Settings','pegasusco-3d-previews-for-woocommerce'),'manage_woocommerce','wallview',[__CLASS__,'page']);
  add_submenu_page('wallview',__('Analytics','pegasusco-3d-previews-for-woocommerce'),__('Analytics','pegasusco-3d-previews-for-woocommerce'),'manage_woocommerce','wallview-statistics',[__CLASS__,'statistics_page']);
 }
 public static function assets($hook){if(!in_array($hook,['toplevel_page_wallview','3d-previews_page_wallview-statistics'],true)&&strpos($hook,'page_wallview-statistics')===false)return;wp_enqueue_style('wallview-store',WALLVIEW_URL.'assets/store.css',[],WALLVIEW_VERSION);wp_enqueue_script('wallview-store',WALLVIEW_URL.'assets/store.js',[],WALLVIEW_VERSION,true);}
 private static function toggle($key,$label,$description=''){$s=self::settings();echo '<label class="wallview-store-toggle"><input type="checkbox" name="wallview_store['.esc_attr($key).']" value="1" '.checked($s[$key],true,false).'><span>'.esc_html($label).($description?'<small>'.esc_html($description).'</small>':'').'</span></label>';}
 private static function usage_toggle($key,$label,$description){
  $s=self::settings();$disabled=$key==='share_opens'&&!$s['statistics'];
  echo '<div class="wallview-usage-option'.($disabled?' is-disabled':'').'"><label class="wallview-store-toggle"><input type="checkbox" name="wallview_store['.esc_attr($key).']" value="1" '.checked(!$disabled&&!empty($s[$key]),true,false).disabled($disabled,true,false).'><span>'.esc_html($label).'</span></label><details class="wallview-help"><summary aria-label="'.esc_attr(sprintf(__('More information about %s','pegasusco-3d-previews-for-woocommerce'),$label)).'">?</summary><div>'.esc_html($description).'</div></details></div>';
 }
 private static function select($key,$label,$options){$s=self::settings();echo '<label class="wallview-store-field"><span>'.esc_html($label).'</span><select name="wallview_store['.esc_attr($key).']">';foreach($options as $v=>$text)echo '<option value="'.esc_attr($v).'" '.selected($s[$key],$v,false).'>'.esc_html($text).'</option>';echo '</select></label>';}
 private static function input($key,$label,$type='text',$extra=''){$s=self::settings();echo '<label class="wallview-store-field"><span>'.esc_html($label).'</span><input type="'.esc_attr($type).'" name="wallview_store['.esc_attr($key).']" value="'.esc_attr($s[$key]).'" '.$extra.'></label>';}
 public static function page(){
  if(!current_user_can('manage_woocommerce'))return;
  echo '<div class="wrap wallview-store"><h1>'.esc_html__('3D Previews','pegasusco-3d-previews-for-woocommerce').'</h1><p>'.esc_html__('Manage how shoppers explore your products in 3D and AR across your store.','pegasusco-3d-previews-for-woocommerce').'</p>';settings_errors();$days=self::requested_days();
  echo '<form method="post" action="options.php">';settings_fields('wallview_store');
  $sections=['overview'=>__('Overview','pegasusco-3d-previews-for-woocommerce'),'features'=>__('Storewide features','pegasusco-3d-previews-for-woocommerce'),'variations'=>__('Variation controls','pegasusco-3d-previews-for-woocommerce'),'placement'=>__('Button placement','pegasusco-3d-previews-for-woocommerce'),'appearance'=>__('Button appearance','pegasusco-3d-previews-for-woocommerce'),'usage'=>__('Usage statistics','pegasusco-3d-previews-for-woocommerce')];
  echo '<div class="wallview-settings-layout"><nav class="wallview-settings-nav" aria-label="'.esc_attr__('Settings sections','pegasusco-3d-previews-for-woocommerce').'">';foreach($sections as $id=>$label)echo '<a href="#wallview-'.esc_attr($id).'">'.esc_html($label).'</a>';echo '</nav><div class="wallview-settings-content"><section id="wallview-overview" class="wallview-settings-panel"><h2>'.esc_html__('Overview','pegasusco-3d-previews-for-woocommerce').'</h2>';self::period_navigation($days,'wallview');self::overview($days);echo '<p><a href="'.esc_url(admin_url('admin.php?page=wallview-statistics')).'">'.esc_html__('View analytics','pegasusco-3d-previews-for-woocommerce').'</a></p></section>';
  echo '<div class="wallview-store-grid"><section id="wallview-features" class="wallview-store-card wallview-settings-panel"><h2>'.esc_html__('Storewide features','pegasusco-3d-previews-for-woocommerce').'</h2>';
  self::toggle('enabled',__('Enable 3D previews','pegasusco-3d-previews-for-woocommerce'),__('Turn off to hide all preview buttons, including shortcodes.','pegasusco-3d-previews-for-woocommerce'));
  self::toggle('dimensions',__('Dimensions and measurements','pegasusco-3d-previews-for-woocommerce'),__('Allow shoppers to see dimensions saved on each model.','pegasusco-3d-previews-for-woocommerce'));
  self::toggle('hotspots',__('Hotspots','pegasusco-3d-previews-for-woocommerce'),__('Show the feature points saved on each model.','pegasusco-3d-previews-for-woocommerce'));
  self::toggle('ar',__('Augmented reality','pegasusco-3d-previews-for-woocommerce'),__('Enable phone AR and iPhone USDZ model fields. Each model must also be enabled and tested individually. Disabling keeps saved files.','pegasusco-3d-previews-for-woocommerce'));
  self::toggle('poster',__('Preview images','pegasusco-3d-previews-for-woocommerce'));
  self::toggle('diagnostics',__('Store owner diagnostics','pegasusco-3d-previews-for-woocommerce'));
  echo '<p class="description">'.esc_html__('Disabling a feature keeps its saved settings, files and annotations. Enable it again to restore them.','pegasusco-3d-previews-for-woocommerce').'</p></section><section id="wallview-variations" class="wallview-store-card wallview-settings-panel"><h2>'.esc_html__('Variation controls','pegasusco-3d-previews-for-woocommerce').'</h2><p>'.esc_html__('Choose how variation attributes appear inside every 3D preview. Labels use your WooCommerce attribute names.','pegasusco-3d-previews-for-woocommerce').'</p>';
  self::select('control_mode',__('Default display','pegasusco-3d-previews-for-woocommerce'),WallView::control_modes());$s=self::settings();
  foreach(wc_get_attribute_taxonomies() as $a){$name=wc_attribute_taxonomy_name($a->attribute_name);echo '<label class="wallview-store-field"><span>'.esc_html($a->attribute_label?:$a->attribute_name).'</span><select name="wallview_store[attribute_modes]['.esc_attr($name).']"><option value="">'.esc_html__('Use default display','pegasusco-3d-previews-for-woocommerce').'</option>';foreach(WallView::control_modes() as $v=>$label)echo '<option value="'.esc_attr($v).'" '.selected($s['attribute_modes'][$name]??'',$v,false).'>'.esc_html($label).'</option>';echo '</select></label>';}
  echo '<p class="description">'.esc_html__('Automatic matches supported storefront controls. Colour swatches need configured colours and fall back to a labelled dropdown. For an individual product, open Customise variation controls in its product editor.','pegasusco-3d-previews-for-woocommerce').'</p></section><section id="wallview-placement" class="wallview-store-card wallview-settings-panel"><h2>'.esc_html__('Button placement','pegasusco-3d-previews-for-woocommerce').'</h2>';
  self::toggle('product_button',__('Show on product pages','pegasusco-3d-previews-for-woocommerce'));self::select('product_position',__('Product page position','pegasusco-3d-previews-for-woocommerce'),['before_cart'=>__('Before purchase controls','pegasusco-3d-previews-for-woocommerce'),'after_cart'=>__('After purchase controls','pegasusco-3d-previews-for-woocommerce')]);
  self::toggle('catalogue_button',__('Show on shop and category pages','pegasusco-3d-previews-for-woocommerce'));self::select('catalogue_position',__('Shop position','pegasusco-3d-previews-for-woocommerce'),['before_title'=>__('Before the product image','pegasusco-3d-previews-for-woocommerce'),'after_price'=>__('After the price','pegasusco-3d-previews-for-woocommerce'),'after_cart'=>__('After the purchase button','pegasusco-3d-previews-for-woocommerce')]);
  echo '<p class="description">'.esc_html__('Only products with a saved 3D model show a button. For manual placement, turn off automatic buttons and add the [your_ar_products] shortcode. Custom templates must include the matching WooCommerce hook or block.','pegasusco-3d-previews-for-woocommerce').'</p></section><section id="wallview-appearance" class="wallview-store-card wallview-settings-panel"><h2>'.esc_html__('Button appearance','pegasusco-3d-previews-for-woocommerce').'</h2>';
  self::input('button_label',__('Button text','pegasusco-3d-previews-for-woocommerce'),'text','maxlength="80"');self::select('button_style',__('Style','pegasusco-3d-previews-for-woocommerce'),['theme'=>__('Match theme','pegasusco-3d-previews-for-woocommerce'),'solid'=>__('Solid','pegasusco-3d-previews-for-woocommerce'),'outline'=>__('Outline','pegasusco-3d-previews-for-woocommerce')]);
  echo '<div class="wallview-button-custom">';self::input('button_background',__('Button colour','pegasusco-3d-previews-for-woocommerce'),'color');self::input('button_colour',__('Text colour','pegasusco-3d-previews-for-woocommerce'),'color');self::input('button_radius',__('Corner radius (px)','pegasusco-3d-previews-for-woocommerce'),'number','min="0" max="50"');self::input('button_size',__('Text size (px)','pegasusco-3d-previews-for-woocommerce'),'number','min="12" max="28"');self::input('button_padding',__('Padding (px)','pegasusco-3d-previews-for-woocommerce'),'number','min="8" max="32"');echo '</div>';self::toggle('button_full',__('Full width','pegasusco-3d-previews-for-woocommerce'));echo '<div class="wallview-button-preview"><span>'.esc_html__('Button preview','pegasusco-3d-previews-for-woocommerce').'</span><button type="button" class="button wallview-style-preview">'.esc_html($s['button_label']).'</button></div></section><section id="wallview-usage" class="wallview-store-card wallview-settings-panel"><h2>'.esc_html__('Usage statistics','pegasusco-3d-previews-for-woocommerce').'</h2>';
  self::usage_toggle('statistics',__('Record product usage','pegasusco-3d-previews-for-woocommerce'),__('Count successful 3D model loads and AR launch attempts across your store.','pegasusco-3d-previews-for-woocommerce'));
  self::usage_toggle('share_opens',__('Share 3D open counts with PegasusCo','pegasusco-3d-previews-for-woocommerce'),__('Optional. Send only aggregate 3D open counts and a random delivery ID to PegasusCo monthly. No product details, store URL, visitor identifiers or AR attempts are sent. Counts may be used in periodically updated public totals. Turn off to stop sharing.','pegasusco-3d-previews-for-woocommerce'));
  echo '<p>'.esc_html__('Recording is on by default. These are interaction counts, not unique shoppers. Store owner previews are excluded. No visitor identifiers or cookies are stored by this feature. Native AR apps cannot confirm a completed view.','pegasusco-3d-previews-for-woocommerce').'</p><a href="'.esc_url(admin_url('admin.php?page=wallview-statistics')).'">'.esc_html__('View analytics','pegasusco-3d-previews-for-woocommerce').'</a></section></div>';submit_button(__('Save settings','pegasusco-3d-previews-for-woocommerce'));echo '</div></div></form></div>';
 }
 public static function button_attributes(){
  $s=self::settings();$style=$s['button_full']?'width:100%;':'';
  if($s['button_style']!=='theme')$style.='background:'.($s['button_style']==='outline'?'transparent':$s['button_background']).';color:'.($s['button_style']==='outline'?$s['button_background']:$s['button_colour']).';border:1px solid '.$s['button_background'].';border-radius:'.$s['button_radius'].'px;font-size:'.$s['button_size'].'px;padding:'.round($s['button_padding']*.65).'px '.$s['button_padding'].'px;line-height:1.4;text-transform:none;';
  return $style?' style="'.esc_attr($style).'"':'';
 }
 public static function tracking($id){return self::get('statistics')&&get_option('wallview_stats_schema')==='1'&&!current_user_can('edit_products')?['url'=>admin_url('admin-ajax.php'),'token'=>hash_hmac('sha256','wallview-usage|'.$id,wp_salt('nonce'))]:null;}
 public static function record(){
  if(!self::get('enabled')||!self::get('statistics')||current_user_can('edit_products')||get_option('wallview_stats_schema')!=='1')wp_send_json_error(null,403);
  $id=absint(is_scalar($_POST['product']??null)?$_POST['product']:0);$event=$_POST['event']??'';$token=$_POST['token']??'';
  if(!in_array($event,['views','ar_attempts'],true)||!is_string($token)||!hash_equals(hash_hmac('sha256','wallview-usage|'.$id,wp_salt('nonce')),$token))wp_send_json_error(null,403);
  $p=wc_get_product($id);if(!$p||!$p->is_type(['simple','variable'])||$p->get_status()!=='publish'||post_password_required($id))wp_send_json_error(null,404);
  // A single aggregate row per product and day, with atomic increments under concurrent requests.
  global $wpdb;$table=$wpdb->prefix.'wallview_usage';$day=current_time('Y-m-d');
  $ok=$wpdb->query($wpdb->prepare("INSERT INTO $table (day,product_id,views,ar_attempts) VALUES (%s,%d,%d,%d) ON DUPLICATE KEY UPDATE $event=$event+1",$day,$id,$event==='views'?1:0,$event==='ar_attempts'?1:0));
  if($ok===false)wp_send_json_error(null,500);wp_send_json_success();
 }
 public static function premium_statistics(){return (bool)apply_filters('wallview_premium_statistics',false);}
 public static function statistics_days($requested=30){
  if(!is_scalar($requested))return 30;
  $value=(string)$requested;if(!in_array($value,['1','7','30','90','all'],true))return 30;
  $days=$value==='all'?0:(int)$value;
  return ($days===0||$days>30)&&!self::premium_statistics()?30:$days;
 }
 private static function requested_days(){return self::statistics_days(wp_unslash($_GET['period']??'30'));}
 private static function period_label($days){
  $labels=[1=>__('Today','pegasusco-3d-previews-for-woocommerce'),7=>__('Last 7 days','pegasusco-3d-previews-for-woocommerce'),30=>__('Last 30 days','pegasusco-3d-previews-for-woocommerce'),90=>__('Last 90 days','pegasusco-3d-previews-for-woocommerce'),0=>__('All time','pegasusco-3d-previews-for-woocommerce')];return $labels[$days];
 }
 private static function period_navigation($days,$page){
  $premium=self::premium_statistics();$byProduct=$premium&&($_GET['view']??'')==='products';
  $labels=['1'=>__('Daily','pegasusco-3d-previews-for-woocommerce'),'7'=>__('7 Days','pegasusco-3d-previews-for-woocommerce'),'30'=>__('30 Days','pegasusco-3d-previews-for-woocommerce'),'90'=>__('90 Days','pegasusco-3d-previews-for-woocommerce'),'all'=>__('All time','pegasusco-3d-previews-for-woocommerce')];
  echo '<nav class="wallview-analytics-periods" aria-label="'.esc_attr__('Analytics period','pegasusco-3d-previews-for-woocommerce').'">';
  foreach($labels as $value=>$label){
   if(in_array((string)$value,['90','all'],true)&&!$premium){echo '<button type="button" class="wallview-analytics-locked" disabled>'.esc_html($label).'<small>'.esc_html__('Premium','pegasusco-3d-previews-for-woocommerce').'</small></button>';continue;}
   $url=add_query_arg(['page'=>$page,'period'=>$value,'view'=>$byProduct?'products':'daily'],admin_url('admin.php'));
   echo '<a href="'.esc_url($url).'"'.($days===((string)$value==='all'?0:(int)$value)?' aria-current="page"':'').'>'.esc_html($label).'</a>';
  }echo '</nav>';
 }
 /** Keep the Free reporting limit on the server, including direct URL requests. */
 public static function statistics($requested=30,$byProduct=false){
  $days=self::statistics_days($requested);$byProduct=$byProduct&&self::premium_statistics();
  if(self::premium_statistics()){$premium=apply_filters('wallview_statistics_report',null,$days,$byProduct);if(is_array($premium))return $premium;}
  // Extended history and product queries live in the separate Pro plugin.
  $days=in_array($days,[1,7,30],true)?$days:30;
  $data=['days'=>$days,'by_product'=>false,'views'=>0,'ar_attempts'=>0,'products'=>0,'rows'=>[]];
  if(get_option('wallview_stats_schema')!=='1')return $data;
  global $wpdb;$table=$wpdb->prefix.'wallview_usage';$today=current_datetime();$end=$today->format('Y-m-d');
  $where=$wpdb->prepare('day >= %s AND day <= %s',$today->modify('-'.($days-1).' days')->format('Y-m-d'),$end);
  $total=$wpdb->get_row("SELECT COALESCE(SUM(views),0) AS views, COALESCE(SUM(ar_attempts),0) AS ar_attempts, COUNT(DISTINCT product_id) AS products FROM $table WHERE $where");
  if($total)foreach(['views','ar_attempts','products'] as $key)$data[$key]=(int)$total->$key;
  $rows=$wpdb->get_results("SELECT day, SUM(views) AS views, SUM(ar_attempts) AS ar_attempts FROM $table WHERE $where GROUP BY day ORDER BY day DESC");
  $indexed=[];foreach($rows as $row)$indexed[$row->day]=$row;
  for($i=0;$i<$days;$i++){$day=$today->modify('-'.$i.' days')->format('Y-m-d');$data['rows'][]=$indexed[$day]??(object)['day'=>$day,'views'=>0,'ar_attempts'=>0];}
  return $data;
 }
 private static function overview($days=30,$data=null){
  $data=$data??self::statistics($days===0?'all':$days);
  echo '<div class="wallview-store-stats">';foreach([[__('3D views','pegasusco-3d-previews-for-woocommerce'),$data['views']],[__('AR launch attempts','pegasusco-3d-previews-for-woocommerce'),$data['ar_attempts']],[__('Products explored','pegasusco-3d-previews-for-woocommerce'),$data['products']]] as [$label,$value])echo '<div><strong>'.esc_html(self::get('statistics')?number_format_i18n($value):'—').'</strong><span>'.esc_html($label).'</span><small>'.esc_html(self::get('statistics')?self::period_label($data['days']):__('Recording paused','pegasusco-3d-previews-for-woocommerce')).'</small></div>';echo '</div>';
 }
 private static function premium_analytics_notice(){
  echo '<section class="wallview-analytics-upgrade"><div><strong>'.esc_html__('More insights with Premium','pegasusco-3d-previews-for-woocommerce').'</strong><p>'.esc_html__('Free includes Daily, 7 Days and 30 Days totals. Premium unlocks history beyond 30 days and a breakdown by product.','pegasusco-3d-previews-for-woocommerce').'</p></div><a class="button" href="https://www.pegasusco.com.au/plugins/your-ar-products#pro">'.esc_html__('Explore Premium','pegasusco-3d-previews-for-woocommerce').'</a></section>';
 }
 public static function statistics_page(){
  if(!current_user_can('manage_woocommerce'))return;
  $premium=self::premium_statistics();$days=self::requested_days();$byProduct=$premium&&($_GET['view']??'')==='products';$data=self::statistics($days===0?'all':$days,$byProduct);
  echo '<div class="wrap wallview-store"><h1>'.esc_html__('Usage analytics','pegasusco-3d-previews-for-woocommerce').'</h1>';self::period_navigation($days,'wallview-statistics');self::overview($days,$data);
  echo '<p>'.esc_html__('A 3D view is counted after a model loads, once per model per page visit. AR counts launch attempts, not confirmed completed AR views. Store owner previews are excluded.','pegasusco-3d-previews-for-woocommerce').'</p>';
  if(!self::get('statistics'))echo '<div class="notice notice-info inline"><p>'.esc_html__('Recording is paused. Existing counts are kept.','pegasusco-3d-previews-for-woocommerce').'</p></div>';
  echo '<nav class="wallview-analytics-views" aria-label="'.esc_attr__('Analytics breakdown','pegasusco-3d-previews-for-woocommerce').'">';
  foreach(['daily'=>__('Daily totals','pegasusco-3d-previews-for-woocommerce'),'products'=>__('By product','pegasusco-3d-previews-for-woocommerce')] as $view=>$label){
   if($view==='products'&&!$premium){echo '<button type="button" class="wallview-analytics-locked" disabled>'.esc_html($label).'<small>'.esc_html__('Premium','pegasusco-3d-previews-for-woocommerce').'</small></button>';continue;}
   $url=add_query_arg(['page'=>'wallview-statistics','period'=>$days===0?'all':$days,'view'=>$view],admin_url('admin.php'));
   echo '<a href="'.esc_url($url).'"'.(($view==='products')===$byProduct?' aria-current="page"':'').'>'.esc_html($label).'</a>';
  }echo '</nav>';
  if(!$premium)self::premium_analytics_notice();
  echo '<h2>'.esc_html(self::period_label($days)).'</h2><table class="widefat striped wallview-analytics-table"><thead><tr><th>'.esc_html($byProduct?__('Product','pegasusco-3d-previews-for-woocommerce'):__('Date','pegasusco-3d-previews-for-woocommerce')).'</th><th>'.esc_html__('3D views','pegasusco-3d-previews-for-woocommerce').'</th><th>'.esc_html__('AR launch attempts','pegasusco-3d-previews-for-woocommerce').'</th></tr></thead><tbody>';
  foreach($data['rows'] as $row){
   $cell=apply_filters('wallview_statistics_row_label',null,$row,$data);
   if($cell===null)$cell=esc_html(wp_date(get_option('date_format'),(new DateTimeImmutable($row->day,wp_timezone()))->getTimestamp()));
   echo '<tr><td>'.$cell.'</td><td>'.esc_html(number_format_i18n($row->views)).'</td><td>'.esc_html(number_format_i18n($row->ar_attempts)).'</td></tr>';
  }
  if(!$data['rows'])echo '<tr><td colspan="3">'.esc_html__('No product activity recorded for this period.','pegasusco-3d-previews-for-woocommerce').'</td></tr>';echo '</tbody></table></div>';
 }
}
