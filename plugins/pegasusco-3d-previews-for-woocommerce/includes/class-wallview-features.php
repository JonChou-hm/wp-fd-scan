<?php
/** Free product annotations and measurement authoring. */
defined('ABSPATH') || exit;
final class WallView_Features {
 const KEY='_wallview_features';
 public static function init(){
  add_action('wallview_product_extensions',[__CLASS__,'fields'],5,2);
  add_action('wallview_save_extensions',[__CLASS__,'save'],5,2);
  add_filter('wallview_model_config',[__CLASS__,'config'],5,2);
  add_action('wallview_enqueue_extensions',[__CLASS__,'assets'],5);
  add_action('admin_enqueue_scripts',[__CLASS__,'admin']);
 }
 public static function vector($v){if(!is_array($v)||count($v)!==3)return null;$out=[];foreach(array_values($v) as $n){if(!is_scalar($n)||!is_numeric($n)||!is_finite((float)$n)||abs((float)$n)>100000)return null;$out[]=(float)$n;}return $out;}
 public static function text($v){return is_string($v)?sanitize_text_field($v):'';}
 public static function decode($raw){if(is_string($raw))$raw=json_decode($raw,true);return is_array($raw)?$raw:[];}
 public static function clean($raw){
  $r=self::decode($raw);$s=['dimensions'=>!empty($r['dimensions'])&&is_scalar($r['dimensions']),'unit'=>in_array($r['unit']??'', ['mm','cm','m','in','ft'],true)?$r['unit']:'cm','hotspots'=>[],'measurements'=>[]];
  foreach(is_array($r['hotspots']??null)?$r['hotspots']:[] as $h){
   if(!is_array($h)||!($position=self::vector($h['position']??null))||!($label=self::text($h['label']??'')))continue;
   $type=in_array($h['type']??'', ['text','image','video','product'],true)?$h['type']:'text';
   $media=absint(is_scalar($h['media']??null)?$h['media']:0);$mime=get_post_mime_type($media);
   if($type==='image'&&!wp_attachment_is_image($media)||$type==='video'&&strpos((string)$mime,'video/')!==0)$media=0;
   $s['hotspots'][]=['id'=>sanitize_key(self::text($h['id']??''))?:'point-'.count($s['hotspots']),'label'=>$label,'text'=>is_string($h['text']??null)?sanitize_textarea_field($h['text']):'','position'=>$position,'normal'=>self::vector($h['normal']??null)?:[0,0,1],'type'=>$type,'media'=>$media,'product'=>absint(is_scalar($h['product']??null)?$h['product']:0)];
  }
  foreach(is_array($r['measurements']??null)?$r['measurements']:[] as $m){if(!is_array($m)||!($a=self::vector($m['a']??null))||!($b=self::vector($m['b']??null)))continue;$s['measurements'][]=['label'=>self::text($m['label']??''),'a'=>$a,'b'=>$b];}
  return $s;
 }
 public static function settings($p){return self::clean($p->get_meta(self::KEY));}
 public static function editor($p,$name,$key,$settings,$pro=false){
  $model=WallView::settings($p);$url=wp_get_attachment_url(absint($model['glb']));
  echo '<div class="wallview-author" data-dimensions="'.(WallView_Store::get('dimensions')?'1':'0').'" data-hotspots="'.(WallView_Store::get('hotspots')?'1':'0').'" data-pro="'.($pro?'1':'0').'" data-model="'.esc_url($url?:'').'" data-base="'.esc_url(WALLVIEW_URL.'assets/vendor/').'"><input type="hidden" class="wallview-author-data" name="'.esc_attr($name.'['.$key.']').'" value="'.esc_attr(wp_json_encode($settings)).'"><button type="button" class="button wallview-author-open">'.esc_html($pro?__('Edit Premium presentation','pegasusco-3d-previews-for-woocommerce'):__('Edit dimensions and hotspots','pegasusco-3d-previews-for-woocommerce')).'</button><p class="description">'.esc_html__('Save the product or variation after editing. Positions belong to this model and must be checked when its file changes.','pegasusco-3d-previews-for-woocommerce').'</p></div>';
 }
 public static function fields($p,$name){if(WallView_Store::get('dimensions')||WallView_Store::get('hotspots'))self::editor($p,$name,'features',self::settings($p));}
 public static function save($p,$raw){if(current_user_can('edit_post',$p->get_id())&&is_array($raw)&&array_key_exists('features',$raw))$p->update_meta_data(self::KEY,self::clean($raw['features']));}
 public static function config($c,$p){
  $s=self::settings($p);
  if(!WallView_Store::get('dimensions')){$s['dimensions']=false;$s['measurements']=[];}
  if(!WallView_Store::get('hotspots'))$s['hotspots']=[];
  foreach($s['hotspots'] as &$h){
   if($h['media'])$h['src']=esc_url_raw((string)wp_get_attachment_url($h['media']));
   if($h['type']==='product'){$related=wc_get_product($h['product']);if($related&&$related->get_status()==='publish'&&!post_password_required($related->get_id())){$h['url']=get_permalink($related->get_id());$h['productName']=$related->get_name();}else $h['product']=0;}
  }unset($h);$c['features']=$s;return $c;
 }
 public static function assets(){wp_enqueue_script('wallview-features',WALLVIEW_URL.'assets/features.js',['wallview','wp-i18n'],WALLVIEW_VERSION,true);wp_enqueue_style('wallview-features',WALLVIEW_URL.'assets/features.css',['wallview'],WALLVIEW_VERSION);}
 public static function admin(){ $screen=get_current_screen();if(!$screen||$screen->post_type!=='product')return;wp_enqueue_script('wallview-author',WALLVIEW_URL.'assets/author.js',['wallview-admin','wp-i18n'],WALLVIEW_VERSION,true);wp_enqueue_style('wallview-author',WALLVIEW_URL.'assets/author.css',[],WALLVIEW_VERSION); }
}
