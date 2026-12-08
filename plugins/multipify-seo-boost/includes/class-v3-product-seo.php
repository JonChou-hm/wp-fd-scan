<?php
if (!defined('ABSPATH')) exit;
class MPSEO_V3_Product_SEO {
 const BRAND='_mpseo_product_brand', GTIN='_mpseo_product_gtin', MPN='_mpseo_product_mpn', COND='_mpseo_product_condition';
 static function init(){
  add_action('add_meta_boxes',[__CLASS__,'box'],20); add_action('save_post_product',[__CLASS__,'save']);
  add_filter('mpseo_product_schema_enrich',[__CLASS__,'enrich'],10,2);
 }
 static function box(){ if(!post_type_exists('product')||!MPSEO_Access::allowed())return; add_meta_box('mpseo-product-identifiers',__('Multipify SEO Boost — Product identifiers', 'multipify-seo-boost'),[__CLASS__,'render'],'product','side','default'); }
 static function render($p){ wp_nonce_field('mpseo_v3_product','mpseo_v3_product_nonce');
  $f=[[self::BRAND,__('Brand', 'multipify-seo-boost'),'text'],[self::GTIN,'GTIN / EAN / UPC','text'],[self::MPN,__('MPN / manufacturer reference', 'multipify-seo-boost'),'text']];
  foreach($f as $x)echo '<p><label><b>'.esc_html($x[1]).'</b><input class="widefat" name="'.esc_attr($x[0]).'" value="'.esc_attr(get_post_meta($p->ID,$x[0],true)).'"></label></p>';
  $c=get_post_meta($p->ID,self::COND,true)?:'NewCondition'; echo ('<p><label><b>' . esc_html__('Status', 'multipify-seo-boost') . '</b><select class="widefat" name="').esc_attr(self::COND).'">'; foreach(['NewCondition'=>__('New', 'multipify-seo-boost'),'UsedCondition'=>__('Used', 'multipify-seo-boost'),'RefurbishedCondition'=>__('Refurbished', 'multipify-seo-boost'),'DamagedCondition'=>__('Damaged', 'multipify-seo-boost')] as $k=>$v)echo '<option value="'.esc_attr($k).'" '.selected($c,$k,false).'>'.esc_html($v).'</option>'; echo '</select></label></p>';
  if(function_exists('wc_get_product')){$x=wc_get_product($p->ID);if($x&&$x->is_type('variable')){echo ('<p><b>' . esc_html__('Variations:', 'multipify-seo-boost') . '</b> ').count($x->get_children()).'</p><p class="description">' . esc_html__('The Schema automatically aggregates the price range and availability of variations.', 'multipify-seo-boost') . '</p>';}}
 }
 static function save($id){if(!isset($_POST['mpseo_v3_product_nonce'])||!is_scalar($_POST['mpseo_v3_product_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mpseo_v3_product_nonce'])),'mpseo_v3_product')||!current_user_can('edit_post',$id))return; foreach([self::BRAND,self::GTIN,self::MPN,self::COND] as $k)update_post_meta($id,$k,sanitize_text_field(wp_unslash(isset($_POST[$k]) && is_scalar($_POST[$k]) ? $_POST[$k] : '')));}
 static function enrich($schema,$p){
  $brand=get_post_meta($p->ID,self::BRAND,true);$gtin=get_post_meta($p->ID,self::GTIN,true);$mpn=get_post_meta($p->ID,self::MPN,true);$cond=get_post_meta($p->ID,self::COND,true)?:'NewCondition';
  if($brand)$schema['brand']=['@type'=>'Brand','name'=>$brand]; if($gtin){$digits=preg_replace('/\D/','',$gtin);$key=in_array(strlen($digits),[8,12,13,14],true)?'gtin'.strlen($digits):'gtin';$schema[$key]=$gtin;} if($mpn)$schema['mpn']=$mpn;
  if(isset($schema['offers'])&&is_array($schema['offers']))$schema['offers']['itemCondition']='https://schema.org/'.$cond;
  if(function_exists('wc_get_product')){$x=wc_get_product($p->ID);if($x){$rating=(float)$x->get_average_rating();$count=(int)$x->get_review_count();if($rating>0&&$count>0)$schema['aggregateRating']=['@type'=>'AggregateRating','ratingValue'=>(string)$rating,'reviewCount'=>$count]; if($x->is_type('variable')){$prices=$x->get_variation_prices(true);$vals=array_map('floatval',array_values($prices['price']??[]));if($vals)$schema['offers']=['@type'=>'AggregateOffer','url'=>get_permalink($p),'priceCurrency'=>get_woocommerce_currency(),'lowPrice'=>(string)min($vals),'highPrice'=>(string)max($vals),'offerCount'=>count($vals)];}}}
  return $schema;
 }
}
