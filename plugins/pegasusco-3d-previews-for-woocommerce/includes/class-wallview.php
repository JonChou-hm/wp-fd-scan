<?php
/** Product integration. Model assignments stay in private product metadata. */
defined( 'ABSPATH' ) || exit;
final class WallView {
 const KEY = '_wallview_3d';
 const CONTROLS_KEY = '_wallview_preview_controls';
 const CONTROLS_CUSTOM_KEY = '_wallview_preview_controls_custom';
 public static function init() {
  add_filter('woocommerce_product_data_tabs', static function($tabs) {
   $tabs['wallview']=['label'=>__('3D & AR','pegasusco-3d-previews-for-woocommerce'),'target'=>'wallview-panel','class'=>['show_if_simple']]; return $tabs;
  });
  add_action('woocommerce_product_data_panels',[__CLASS__,'product_panel']);
  add_action('woocommerce_product_after_variable_attributes',[__CLASS__,'variation_panel'],10,3);
  add_action('add_meta_boxes_product',static function(){add_meta_box('wallview-product-controls',__('3D preview controls','pegasusco-3d-previews-for-woocommerce'),[__CLASS__,'preview_controls_panel'],'product','normal','default');});
  add_action('woocommerce_admin_process_product_object',[__CLASS__,'save_product']);
  add_action('woocommerce_save_product_variation',[__CLASS__,'save_variation'],10,2);
  add_filter('woocommerce_available_variation',static function($data,$parent,$variation) {
   $data['wallview']=self::config($variation); return $data;
  },10,3);
  add_action('admin_enqueue_scripts',[__CLASS__,'admin_assets']);
  add_action('wp_ajax_wallview_diagnostics',[__CLASS__,'diagnostics']);
  add_filter('upload_mimes',[__CLASS__,'mimes']);
  add_filter('wp_handle_upload_prefilter',[__CLASS__,'upload_check']);
  add_filter('wp_handle_sideload_prefilter',[__CLASS__,'upload_check']);
  add_filter('wp_check_filetype_and_ext',[__CLASS__,'filetype'],10,5);
  add_action('wp_enqueue_scripts',static function() {
   wp_register_style('wallview',WALLVIEW_URL.'assets/viewer.css',[],WALLVIEW_VERSION);
   wp_register_script('wallview',WALLVIEW_URL.'assets/viewer.js',['jquery'],WALLVIEW_VERSION,true);
   if(is_product()) wp_enqueue_style('wallview');
  });
  add_shortcode('wallview_3d',[__CLASS__,'render']);
  add_shortcode('your_ar_products',[__CLASS__,'render']);
  add_filter('render_block_woocommerce/add-to-cart-with-options',[__CLASS__,'render_product_block'],10,3);
  add_filter('render_block_woocommerce/add-to-cart-form',[__CLASS__,'render_product_block'],10,3);
 }
 public static function render_product_block($content,$parsed,$block) {
  if(is_admin() || empty($block->context['postId']) || !WallView_Store::get('enabled')) return $content;
  $p=wc_get_product(absint($block->context['postId']));
  if(!$p || !$p->is_type(['simple','variable']) || get_post_status($p->get_id())!=='publish' || post_password_required($p->get_id())) return $content;
  $html=new WP_HTML_Tag_Processor($content);
  if(!$html->next_tag(['tag_name'=>'FORM'])) return $content;
  $instance=wp_unique_id('wallview-block-');
  if($p->is_type('variable') && $html->get_attribute('data-wp-interactive')==='woocommerce/add-to-cart-with-options') {
   // Bind to the same resolved variation as WooCommerce's hidden variation_id.
   // No access to WooCommerce's locked stores or a second variation resolver.
   $models=[];
   foreach($p->get_available_variations('objects') as $variation) $models[$variation->get_id()]=self::config($variation);
   $html->set_attribute('data-wallview-product',(string)$p->get_id());
   $html->set_attribute('data-wallview-block-instance',$instance);
   $html->set_attribute('data-wallview-variations',wp_json_encode($models));
   $html->set_attribute('data-wp-bind--data-wallview-variation','woocommerce/products::state.productVariationInContext.id');
   while($html->next_tag(['tag_name'=>'INPUT'])) {
    if(strpos((string)$html->get_attribute('name'),'attribute_')===0 && $html->get_attribute('data-wp-bind--value')==='context.selectedValue') {
     $html->set_attribute('data-wp-bind--data-wallview-value','context.selectedValue');
    }
   }
   $content=$html->get_updated_html();
  }
  if(!WallView_Store::get('product_button'))return $content;
  $preview=self::render(['id'=>$p->get_id()]);
  if(!$preview) return $content;
  $html=new WP_HTML_Tag_Processor($preview);$html->next_tag();
  $html->set_attribute('data-wallview-block-instance',$instance);
  $html->set_attribute('data-wallview-auto','1');
  return WallView_Store::get('product_position')==='before_cart'?$html->get_updated_html().$content:$content.$html->get_updated_html();
 }
 public static function defaults() { return ['glb'=>0,'usdz'=>0,'poster'=>0,'placement'=>'wall','ar'=>false]; }
 public static function settings($product) { return array_merge(self::defaults(),(array)$product->get_meta(self::KEY)); }
 public static function fields($product,$name) {
  $s=self::settings($product);
  foreach(['glb'=>__('3D model (.glb)','pegasusco-3d-previews-for-woocommerce'),'usdz'=>__('iPhone model (.usdz, optional)','pegasusco-3d-previews-for-woocommerce'),'poster'=>__('Preview image (optional)','pegasusco-3d-previews-for-woocommerce')] as $key=>$label) {
   if($key==='usdz'&&!WallView_Store::get('ar')||$key==='poster'&&!WallView_Store::get('poster'))continue;
   $id=absint($s[$key]);
   echo '<p class="form-field wallview-media"><label>'.esc_html($label).'</label><input type="hidden" name="'.esc_attr($name.'['.$key.']').'" value="'.esc_attr($id).'" data-kind="'.esc_attr($key).'">';
   echo '<span class="wallview-filename">'.esc_html($id ? basename((string)get_attached_file($id)) : __('No file selected','pegasusco-3d-previews-for-woocommerce')).'</span> <button type="button" class="button wallview-choose">'.esc_html__('Choose file','pegasusco-3d-previews-for-woocommerce').'</button> <button type="button" class="button wallview-remove">'.esc_html__('Remove','pegasusco-3d-previews-for-woocommerce').'</button></p>';
  }
  if(WallView_Store::get('ar')) {
  echo '<p class="form-field"><label>'.esc_html__('AR placement','pegasusco-3d-previews-for-woocommerce').'</label><select name="'.esc_attr($name.'[placement]').'"><option value="wall" '.selected($s['placement'],'wall',false).'>'.esc_html__('Wall','pegasusco-3d-previews-for-woocommerce').'</option><option value="floor" '.selected($s['placement'],'floor',false).'>'.esc_html__('Floor','pegasusco-3d-previews-for-woocommerce').'</option></select></p>';
  echo '<p class="form-field"><label>'.esc_html__('Enable AR','pegasusco-3d-previews-for-woocommerce').'</label><input type="checkbox" name="'.esc_attr($name.'[ar]').'" value="1" '.checked($s['ar'],true,false).'> <span class="description">'.esc_html__('Enable after testing this model at true scale on your supported phones. Wall placement on iPhone depends on the USDZ and Quick Look; this setting alone cannot guarantee it.','pegasusco-3d-previews-for-woocommerce').'</span></p>';
  }
  if(has_action('wallview_product_extensions')) do_action('wallview_product_extensions',$product,$name);
  else echo '<div class="wallview-pro-preview"><h4>'.esc_html__('Lighting controls · Pro','pegasusco-3d-previews-for-woocommerce').'</h4><p>'.esc_html__('Let shoppers switch the light on or off, choose from three light colours and adjust brightness in the 3D preview. Install and activate the separate Pro plugin to configure lighting here.','pegasusco-3d-previews-for-woocommerce').'</p><p>'.esc_html__('Requires a model with a separate LED material. Lighting controls are for the browser preview.','pegasusco-3d-previews-for-woocommerce').'</p><a href="https://www.pegasusco.com.au/plugins/your-ar-products#pro">'.esc_html__('Learn about Pro','pegasusco-3d-previews-for-woocommerce').'</a></div>';
  if(WallView_Store::get('diagnostics'))echo '<details class="wallview-admin-diagnostics" data-product="'.esc_attr($product->get_id()).'"><summary>'.esc_html__('Model delivery diagnostics','pegasusco-3d-previews-for-woocommerce').'</summary><p>'.esc_html__('Save changes before checking. This checks the saved files from the WordPress server; use the product page on a phone to check that device.','pegasusco-3d-previews-for-woocommerce').'</p><button type="button" class="button wallview-check-delivery">'.esc_html__('Check saved files','pegasusco-3d-previews-for-woocommerce').'</button><p class="wallview-delivery-status" role="status" aria-live="polite"></p><div class="wallview-delivery-results"></div></details>';
 }
 public static function product_panel() {
  global $product_object;
  if(!$product_object) return;
  echo '<div id="wallview-panel" class="panel woocommerce_options_panel hidden">';
  wp_nonce_field('wallview_save','wallview_nonce');
  echo '<p>'.esc_html__('Assign files for this simple product. Model dimensions must already be correct in metres; AR resizing is locked.','pegasusco-3d-previews-for-woocommerce').'</p>';
  self::fields($product_object,'wallview'); echo '</div>';
 }
 public static function variation_panel($loop,$data,$variation) {
  $p=wc_get_product($variation->ID); if(!$p) return;
  echo '<div class="wallview-variation"><h4>'.esc_html__('3D & AR — this variation','pegasusco-3d-previews-for-woocommerce').'</h4>';
  wp_nonce_field('wallview_variation_'.$variation->ID,'wallview_variation_nonce['.$variation->ID.']',false);
  self::fields($p,'wallview_variations['.$variation->ID.']'); echo '</div>';
 }
 public static function control_modes() {
  return ['auto'=>__('Automatic (match storefront)','pegasusco-3d-previews-for-woocommerce'),'dropdown'=>__('Dropdown','pegasusco-3d-previews-for-woocommerce'),'buttons'=>__('Text buttons','pegasusco-3d-previews-for-woocommerce'),'colour'=>__('Colour swatches','pegasusco-3d-previews-for-woocommerce')];
 }
 public static function preview_controls($product) {
  $stored=self::stored_controls($product);$controls=[];$global=WallView_Store::settings();
  foreach($product->get_attributes() as $attribute) {
   if(!$attribute->get_variation()) continue;
   $name=sanitize_title($attribute->get_name());$mode=$stored[$name]??($global['attribute_modes'][$name]??$global['control_mode']);
   $controls[$name]=is_string($mode)&&array_key_exists($mode,self::control_modes())?$mode:'auto';
  }
  return $controls;
 }
 public static function stored_controls($p){
  $stored=(array)$p->get_meta(self::CONTROLS_KEY);
  // Earlier versions saved Automatic on every attribute, even without an override.
  if(!$p->get_meta(self::CONTROLS_CUSTOM_KEY))$stored=array_filter($stored,static function($mode){return $mode!=='auto';});
  return $stored;
 }
 public static function preview_controls_panel() {
  global $product_object;
  $p=$product_object?:wc_get_product(get_the_ID());if(!$p)return;
  echo '<p>'.esc_html__('Storewide defaults are managed in 3D Previews.','pegasusco-3d-previews-for-woocommerce').' <a href="'.esc_url(admin_url('admin.php?page=wallview')).'">'.esc_html__('Open plugin settings','pegasusco-3d-previews-for-woocommerce').'</a></p>';
  echo '<details class="wallview-preview-controls show_if_variable"><summary>'.esc_html__('Customise variation controls','pegasusco-3d-previews-for-woocommerce').'</summary><p>'.esc_html__('Optional display choices for this product. Use store default to follow the settings for every product.','pegasusco-3d-previews-for-woocommerce').'</p>';
  $stored=self::stored_controls($p);$controls=self::preview_controls($p);
  wp_nonce_field('wallview_preview_save','wallview_preview_nonce');
  foreach($controls as $name=>$mode) {
   $id='wallview-preview-'.$name;
   $global=WallView_Store::settings();$default=$global['attribute_modes'][$name]??$global['control_mode'];
   echo '<p class="form-field"><label for="'.esc_attr($id).'">'.esc_html(wc_attribute_label($name,$p)).'</label><select id="'.esc_attr($id).'" name="wallview_preview_controls['.esc_attr($name).']"><option value="inherit">'.esc_html__('Use store default','pegasusco-3d-previews-for-woocommerce').' ('.esc_html(self::control_modes()[$default]).')</option>';
   foreach(self::control_modes() as $value=>$label) echo '<option value="'.esc_attr($value).'" '.selected($stored[$name]??'inherit',$value,false).'>'.esc_html($label).'</option>';
   echo '</select></p>';
  }
  if(!$controls)echo '<p>'.esc_html__('Save this product with variation attributes to customise its controls.','pegasusco-3d-previews-for-woocommerce').'</p>';
  echo '<p class="description">'.esc_html__('Update the product to save these optional choices.','pegasusco-3d-previews-for-woocommerce').'</p></details>';
 }
 public static function can_save($id,$nonce,$action) {
  return current_user_can('edit_post',$id) && is_string($nonce) && wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)),$action);
 }
 public static function clean($raw) {
  $s=self::defaults();
  if(!is_array($raw)) return $s;
  foreach(['glb','usdz','poster'] as $key) {
   $id=isset($raw[$key]) && is_scalar($raw[$key]) ? absint($raw[$key]) : 0;
   if(!$id) continue;
   $file=get_attached_file($id);
   $valid=$key==='poster' ? wp_attachment_is_image($id) : ($file && strtolower(pathinfo($file,PATHINFO_EXTENSION))===$key && self::valid_model($file,$key));
   if($valid && get_post_type($id)==='attachment' && current_user_can('edit_post',$id)) $s[$key]=$id;
   elseif(class_exists('WC_Admin_Meta_Boxes')) WC_Admin_Meta_Boxes::add_error(__('PegasusCo 3D Previews for WooCommerce: a selected file is invalid or not editable. Please choose it again.','pegasusco-3d-previews-for-woocommerce'));
  }
  $s['placement']=isset($raw['placement']) && $raw['placement']==='floor' ? 'floor' : 'wall';
  $s['ar']=!empty($raw['ar']) && $s['glb']>0; return $s;
 }
 public static function save_product($product) {
  if($product->is_type('variable')) {
   if(!self::can_save($product->get_id(),$_POST['wallview_preview_nonce']??'','wallview_preview_save') || !isset($_POST['wallview_preview_controls']) || !is_array($_POST['wallview_preview_controls'])) return;
   $raw=wp_unslash($_POST['wallview_preview_controls']);$controls=[];
   $stored=self::stored_controls($product);
   foreach(self::preview_controls($product) as $name=>$previous) {
    $mode=$raw[$name]??($stored[$name]??'inherit');
    if(is_string($mode)&&array_key_exists($mode,self::control_modes()))$controls[$name]=$mode;
   }
   $product->update_meta_data(self::CONTROLS_KEY,$controls);$product->update_meta_data(self::CONTROLS_CUSTOM_KEY,true);return;
  }
  if(!self::can_save($product->get_id(),$_POST['wallview_nonce']??'','wallview_save') || !isset($_POST['wallview'])) return;
  $product->update_meta_data(self::KEY,self::clean_assignment(wp_unslash($_POST['wallview']),$product));
  do_action('wallview_save_extensions',$product,wp_unslash($_POST['wallview']));
 }
 public static function save_variation($id,$loop) {
  $nonce=$_POST['wallview_variation_nonce'][$id]??'';
  if(!self::can_save($id,$nonce,'wallview_variation_'.$id) || !isset($_POST['wallview_variations'][$id])) return;
  $p=wc_get_product($id); if(!$p || !$p->is_type('variation')) return;
  $p->update_meta_data(self::KEY,self::clean_assignment(wp_unslash($_POST['wallview_variations'][$id]),$p));
  do_action('wallview_save_extensions',$p,wp_unslash($_POST['wallview_variations'][$id]));$p->save();
 }
 public static function admin_assets() {
  $screen=get_current_screen(); if(!$screen || $screen->post_type!=='product') return;
  wp_enqueue_style('wallview-admin',WALLVIEW_URL.'assets/admin.css',[],WALLVIEW_VERSION);
  wp_enqueue_media();wp_enqueue_script('wallview-admin',WALLVIEW_URL.'assets/admin.js',['jquery','media-views'],WALLVIEW_VERSION,true);
  wp_localize_script('wallview-admin','wallviewAdmin',['choose'=>__('Choose a file','pegasusco-3d-previews-for-woocommerce'),'use'=>__('Use this file','pegasusco-3d-previews-for-woocommerce'),'empty'=>__('No file selected','pegasusco-3d-previews-for-woocommerce'),'invalid'=>__('Please select a file of the requested type.','pegasusco-3d-previews-for-woocommerce'),'ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('wallview_diagnostics'),'checking'=>__('Checking saved files…','pegasusco-3d-previews-for-woocommerce'),'checkComplete'=>__('Saved-file check complete.','pegasusco-3d-previews-for-woocommerce'),'checkFailed'=>__('The delivery check failed. Please try again.','pegasusco-3d-previews-for-woocommerce'),'glb'=>__('3D model (GLB)','pegasusco-3d-previews-for-woocommerce'),'usdz'=>__('iPhone model (USDZ)','pegasusco-3d-previews-for-woocommerce'),'unassigned'=>__('Not assigned','pegasusco-3d-previews-for-woocommerce'),'unknown'=>__('Unknown','pegasusco-3d-previews-for-woocommerce'),'url'=>__('Resolved URL','pegasusco-3d-previews-for-woocommerce'),'localSize'=>__('Stored file size','pegasusco-3d-previews-for-woocommerce'),'storedMime'=>__('Stored MIME','pegasusco-3d-previews-for-woocommerce'),'expectedMime'=>__('Expected MIME','pegasusco-3d-previews-for-woocommerce'),'mimeWarning'=>__('Unexpected response MIME. The 3D viewer may still load, but native AR may fail.','pegasusco-3d-previews-for-woocommerce'),'httpStatus'=>__('HTTP status','pegasusco-3d-previews-for-woocommerce'),'responseMime'=>__('Response MIME','pegasusco-3d-previews-for-woocommerce'),'responseSize'=>__('Response Content-Length','pegasusco-3d-previews-for-woocommerce'),'etag'=>__('ETag','pegasusco-3d-previews-for-woocommerce'),'lastModified'=>__('Last-Modified','pegasusco-3d-previews-for-woocommerce'),'age'=>__('Age','pegasusco-3d-previews-for-woocommerce'),'cacheControl'=>__('Cache-Control','pegasusco-3d-previews-for-woocommerce'),'requestError'=>__('Server HEAD check','pegasusco-3d-previews-for-woocommerce'),'headNote'=>__('A HEAD response may differ from a browser GET. Check the storefront on the affected device too.','pegasusco-3d-previews-for-woocommerce')]);
 }
 public static function clean_assignment($raw,$p){
  $clean=self::clean($raw);$saved=self::settings($p);
  if(!WallView_Store::get('ar'))$clean['usdz']=$saved['usdz'];
  if(!WallView_Store::get('poster'))$clean['poster']=$saved['poster'];
  if(!WallView_Store::get('ar')){$clean['ar']=$saved['ar'];$clean['placement']=$saved['placement'];}
  return $clean;
 }
 public static function diagnostics() {
  check_ajax_referer('wallview_diagnostics','nonce');
  $id=absint($_POST['product_id']??0);
  $product=wc_get_product($id);
  if(!$product || !$product->is_type(['simple','variation']) || !current_user_can('edit_products') || !current_user_can('edit_post',$id)) wp_send_json_error(['message'=>__('You cannot inspect this product.','pegasusco-3d-previews-for-woocommerce')],403);
  $settings=self::settings($product);
  wp_send_json_success(['files'=>['glb'=>self::delivery_file(absint($settings['glb'])),'usdz'=>self::delivery_file(absint($settings['usdz']))]]);
 }
 private static function delivery_file($id) {
  if(!$id) return ['assigned'=>false];
  $path=get_attached_file($id);
  $url=wp_get_attachment_url($id);
  $size=$path && is_file($path) ? filesize($path) : false;
  $file=['assigned'=>true,'url'=>$url?esc_url_raw($url):'','local_size'=>$size===false?null:$size,'stored_mime'=>(string)get_post_mime_type($id),'http_status'=>null,'response_mime'=>'','response_size'=>'','etag'=>'','last_modified'=>'','age'=>'','cache_control'=>'','request_error'=>''];
  if(!$url) { $file['request_error']=__('Attachment URL is unavailable.','pegasusco-3d-previews-for-woocommerce');return $file; }
  $response=wp_safe_remote_head($url,['timeout'=>5,'redirection'=>2]);
  if(is_wp_error($response)) { $file['request_error']=__('The WordPress server could not complete a safe HEAD request.','pegasusco-3d-previews-for-woocommerce');return $file; }
  $file['http_status']=wp_remote_retrieve_response_code($response);
  foreach(['content-type'=>'response_mime','content-length'=>'response_size','etag'=>'etag','last-modified'=>'last_modified','age'=>'age','cache-control'=>'cache_control'] as $header=>$key) $file[$key]=(string)wp_remote_retrieve_header($response,$header);
  return $file;
 }
 public static function mimes($mimes) {
  if(current_user_can('upload_files') && current_user_can('edit_products')) { $mimes['glb']='model/gltf-binary';$mimes['usdz']='model/vnd.usdz+zip'; }return $mimes;
 }
 /** Validate bounded GLB structure/self-contained resources; USDZ ZIP is inspected, never extracted. */
 public static function valid_model($path,$ext) {
  if(!is_file($path) || filesize($path)<20 || filesize($path)>100*1024*1024) return false;
  $h=fopen($path,'rb');if(!$h) return false;$head=fread($h,20);
  if($ext==='glb') {
   $v=unpack('Vversion/Vlength/VjsonLength/VjsonType',substr($head,4));
   if(substr($head,0,4)!=='glTF' || $v['version']!==2 || $v['length']!==filesize($path) || $v['jsonType']!==0x4e4f534a || $v['jsonLength']<2 || $v['jsonLength']%4!==0 || $v['jsonLength']>min(8*1024*1024,filesize($path)-20)) { fclose($h);return false; }
   $json=json_decode(fread($h,$v['jsonLength']),true);
   $remaining=filesize($path)-20-$v['jsonLength'];
   if($remaining) {
    if($remaining<8) { fclose($h);return false; }
    $bin=unpack('Vlength/Vtype',fread($h,8));
    if($bin['type']!==0x004e4942 || $bin['length']!==$remaining-8 || $bin['length']%4!==0) { fclose($h);return false; }
   }
   fclose($h);
   if(!is_array($json) || !is_array($json['asset']??null) || ($json['asset']['version']??'')!=='2.0') return false;
   foreach(['buffers','images'] as $collection) {
    if(isset($json[$collection]) && !is_array($json[$collection])) return false;
    foreach($json[$collection]??[] as $resource) {
     if(!is_array($resource)) return false;
     if(isset($resource['uri']) && (!is_string($resource['uri']) || strpos($resource['uri'],'data:')!==0)) return false;
    }
   }
   return true;
  }
  fclose($h);
  if($ext!=='usdz' || substr($head,0,4)!=="PK\x03\x04" || !class_exists('ZipArchive')) return false;
  $zip=new ZipArchive(); if($zip->open($path)!==true) return false;
  $valid=$zip->numFiles>0 && $zip->numFiles<=4096;$total=0;$root=false;
  for($i=0;$valid && $i<$zip->numFiles;$i++) {
   $entry=$zip->statIndex($i);$name=$entry['name'];$suffix=strtolower(pathinfo($name,PATHINFO_EXTENSION));$total+=$entry['size'];
   if($i===0) $root=in_array($suffix,['usd','usda','usdc'],true);
   if(strpos($name,'..')!==false || strpos($name,'\\')!==false || substr($name,0,1)==='/' || !in_array($suffix,['usd','usda','usdc','png','jpg','jpeg','webp','avif','exr'],true) || $entry['comp_method']!==0 || $total>100*1024*1024 || !empty($entry['encryption_method'])) $valid=false;
  }
  $zip->close();return $valid && $root;
 }
 public static function upload_check($file) {
  $ext=strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));if(!in_array($ext,['glb','usdz'],true)) return $file;
  if(!current_user_can('upload_files') || !current_user_can('edit_products') || preg_match('/\.(php\d*|phtml|phar|html?|js|svg)(\.|$)/i',$file['name']) || !self::valid_model($file['tmp_name'],$ext))
   $file['error']=__('PegasusCo 3D Previews for WooCommerce: invalid model. Use a self-contained GLB 2.0 or an uncompressed USDZ (maximum 100 MB). USDZ validation requires PHP ZipArchive.','pegasusco-3d-previews-for-woocommerce');
  return $file;
 }
 public static function filetype($data,$file,$filename,$mimes,$real_mime=false) {
  $ext=strtolower(pathinfo($filename,PATHINFO_EXTENSION));if(!in_array($ext,['glb','usdz'],true))return $data;
  $check=self::upload_check(['name'=>$filename,'tmp_name'=>$file]);
  if(isset($check['error'])) return ['ext'=>false,'type'=>false,'proper_filename'=>false];
  return ['ext'=>$ext,'type'=>$ext==='glb'?'model/gltf-binary':'model/vnd.usdz+zip','proper_filename'=>false];
 }
 public static function config($product) {
  if(!$product || !$product->is_type(['simple','variation'])) return null;
  $s=self::settings($product);$glb=wp_get_attachment_url(absint($s['glb']));if(!$glb) return null;
  if(!WallView_Store::get('ar'))$s['usdz']=0;
  if(!WallView_Store::get('poster'))$s['poster']=0;
  $s['ar']=$s['ar']&&WallView_Store::get('ar');
  return apply_filters('wallview_model_config',['glb'=>esc_url_raw($glb),'usdz'=>esc_url_raw((string)wp_get_attachment_url(absint($s['usdz']))),'poster'=>WallView_Store::get('poster')?esc_url_raw((string)wp_get_attachment_image_url(absint($s['poster'])?:$product->get_image_id(),'large')):'','placement'=>$s['placement']==='floor'?'floor':'wall','ar'=>(bool)$s['ar'],'label'=>$product->get_name(),'id'=>$product->get_id()],$product);
 }
 public static function render($atts=[]) {
  if(!WallView_Store::get('enabled'))return '';
  $atts=shortcode_atts(['id'=>0],is_array($atts)?$atts:[],'wallview_3d');
  $p=wc_get_product(absint($atts['id'])?:get_the_ID());
  if(!$p || !$p->is_type(['simple','variable']) || get_post_status($p->get_id())!=='publish' || post_password_required($p->get_id())) return '';
  $variable=$p->is_type('variable');$config=self::config($p);if(!$variable && !$config) return '';
  // Public model-supported choices, also available when WooCommerce uses AJAX variations.
  $variants=[];$attributes=[];
  if($variable) {
   $controls=self::preview_controls($p);
   foreach($p->get_available_variations('objects') as $variation) {
    $model=self::config($variation);
    if($model) $variants[]=['model'=>$model,'attributes'=>$variation->get_variation_attributes()];
   }
   foreach($p->get_variation_attributes() as $name=>$values) {
    $options=[];
    foreach($values as $value) {
     $term=taxonomy_exists($name)?get_term_by('slug',$value,$name):false;
     $options[]=['value'=>(string)$value,'label'=>$term?$term->name:(string)$value];
    }
    $attributes[]=['name'=>'attribute_'.sanitize_title($name),'label'=>wc_attribute_label($name,$p),'options'=>$options,'display'=>$controls[sanitize_title($name)]??'auto'];
   }
   $config=$variants?$variants[0]['model']:null;
  }
  if(!$config) return '';
  wp_enqueue_style('wallview');wp_enqueue_script('wallview');
  do_action('wallview_enqueue_extensions');
  $owner=WallView_Store::get('diagnostics') && current_user_can('edit_products') && current_user_can('edit_post',$p->get_id());
  $data=['product'=>$p->get_id(),'variable'=>$variable,'model'=>$config,'variants'=>$variants,'attributes'=>$attributes,'owner'=>$owner,'tracking'=>WallView_Store::tracking($p->get_id()),'allowIphoneAR'=>(bool)WallView_Store::get('ar'),'base'=>WALLVIEW_URL.'assets/vendor/','version'=>WALLVIEW_VERSION,'url'=>get_permalink($p->get_id()),'i18n'=>[
   'noModels'=>__('No 3D models are assigned to this product.','pegasusco-3d-previews-for-woocommerce'),'choose'=>__('Choose an available 3D variation.','pegasusco-3d-previews-for-woocommerce'),'changeOptions'=>__('Change size or finish','pegasusco-3d-previews-for-woocommerce'),'missing'=>__('This purchase variation has no 3D model. Explore the available variations in the preview.','pegasusco-3d-previews-for-woocommerce'),'loading'=>__('Loading 3D model…','pegasusco-3d-previews-for-woocommerce'),'ready'=>__('Drag to rotate. Pinch or scroll to zoom.','pegasusco-3d-previews-for-woocommerce'),'error'=>__('The model could not load. Close and try again.','pegasusco-3d-previews-for-woocommerce'),'close'=>__('Close preview','pegasusco-3d-previews-for-woocommerce'),'wall'=>__('View on your wall','pegasusco-3d-previews-for-woocommerce'),'floor'=>__('View in your space','pegasusco-3d-previews-for-woocommerce'),'phone'=>__('Show QR code','pegasusco-3d-previews-for-woocommerce'),'hidePhone'=>__('Hide QR code','pegasusco-3d-previews-for-woocommerce'),'openLink'=>__('Open product link','pegasusco-3d-previews-for-woocommerce'),'qrError'=>__('The QR code could not be generated. Copy or open the product link below.','pegasusco-3d-previews-for-woocommerce'),'copy'=>__('Copy link','pegasusco-3d-previews-for-woocommerce'),'copied'=>__('Link copied','pegasusco-3d-previews-for-woocommerce'),'slow'=>__('The 3D model is taking longer than expected. Check your connection or retry.','pegasusco-3d-previews-for-woocommerce'),'retry'=>__('Retry 3D preview','pegasusco-3d-previews-for-woocommerce'),'scan'=>__('Scan to open this selection on your phone.','pegasusco-3d-previews-for-woocommerce'),'arUnavailableDesktop'=>__('AR works on supported iPhone and Android phones. Use the QR code to open this product on your phone.','pegasusco-3d-previews-for-woocommerce'),'arUnavailablePhone'=>__('AR is unavailable on this phone or browser. Try a compatible iPhone or an ARCore-supported Android phone with Chrome and Google Play Services for AR.','pegasusco-3d-previews-for-woocommerce'),'arFailed'=>__('AR could not start. You can still explore the model in 3D.','pegasusco-3d-previews-for-woocommerce'),'diagSelected'=>__('Selected model','pegasusco-3d-previews-for-woocommerce'),'diagGlb'=>__('GLB URL','pegasusco-3d-previews-for-woocommerce'),'diagUsdz'=>__('USDZ URL','pegasusco-3d-previews-for-woocommerce'),'diagNone'=>__('None','pegasusco-3d-previews-for-woocommerce'),'diagAr'=>__('AR route','pegasusco-3d-previews-for-woocommerce'),'diagArOff'=>__('AR is disabled for this selection','pegasusco-3d-previews-for-woocommerce'),'diagQuickLook'=>__('Quick Look direct link available; native launch cannot be confirmed','pegasusco-3d-previews-for-woocommerce'),'diagModes'=>__('model-viewer candidates: ','pegasusco-3d-previews-for-woocommerce'),'diagUnsupported'=>__('No AR route available on this device','pegasusco-3d-previews-for-woocommerce'),'diagAttemptQuickLook'=>__('Quick Look direct link attempted; native result unknown','pegasusco-3d-previews-for-woocommerce'),'diagAttemptModelViewer'=>__('model-viewer AR handoff attempted; native route/result unknown','pegasusco-3d-previews-for-woocommerce'),'diagWebXR'=>__('WebXR session started','pegasusco-3d-previews-for-woocommerce'),'diagArFailed'=>__('AR launch failed','pegasusco-3d-previews-for-woocommerce'),'diagBrowser'=>__('Browser HEAD check','pegasusco-3d-previews-for-woocommerce'),'diagMimeWarning'=>__('Unexpected MIME for this file; native AR may fail','pegasusco-3d-previews-for-woocommerce'),'diagChecking'=>__('Checking URLs…','pegasusco-3d-previews-for-woocommerce'),'diagUnknown'=>__('Unknown','pegasusco-3d-previews-for-woocommerce'),'diagBrowserError'=>__('HEAD blocked by CORS, the network, or the server; this does not prove a viewer GET will fail','pegasusco-3d-previews-for-woocommerce'),'diagLoad'=>__('3D viewer load','pegasusco-3d-previews-for-woocommerce'),'diagLoaded'=>__('Loaded on this device','pegasusco-3d-previews-for-woocommerce'),'diagLoadFailed'=>__('Failed on this device','pegasusco-3d-previews-for-woocommerce'),'diagNotOpened'=>__('Not opened yet','pegasusco-3d-previews-for-woocommerce'),'diagResponse'=>__('HTTP {status}; MIME {mime}; Content-Length {size}','pegasusco-3d-previews-for-woocommerce')]];
  return '<div class="wallview" data-wallview="'.esc_attr(wp_json_encode($data)).'"><button type="button" class="button wallview-open"'.WallView_Store::button_attributes().' '.(!$config?'disabled':'').'>'.esc_html(WallView_Store::get('button_label')).'</button><p class="wallview-selection" aria-live="polite">'.(!$config?esc_html($data['i18n']['noModels']):'').'</p>'.($owner?'<details class="wallview-device-diagnostics"><summary>'.esc_html__('Device diagnostics (store owner only)','pegasusco-3d-previews-for-woocommerce').'</summary><div class="wallview-device-results"></div><button type="button" class="button wallview-check-browser">'.esc_html__('Check URLs on this device','pegasusco-3d-previews-for-woocommerce').'</button><p>'.esc_html__('Browser HEAD checks are on demand. A native AR app cannot report its result back to this page.','pegasusco-3d-previews-for-woocommerce').'</p></details>':'').'</div>';
 }
}
