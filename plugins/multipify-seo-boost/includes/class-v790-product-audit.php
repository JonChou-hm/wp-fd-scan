<?php
if (!defined('ABSPATH')) exit;
/** Product-specific, read-only advice. Never changes the SEO score or product data. */
class MPSEO_V790_Product_Audit {
 static function init(){ add_action('add_meta_boxes_product',[__CLASS__,'register'],30); add_action('admin_enqueue_scripts',[__CLASS__,'assets']); }
 static function assets($hook){ if (!in_array($hook,['post.php','post-new.php'],true)) return; $screen=function_exists('get_current_screen')?get_current_screen():null; if (!$screen || $screen->post_type!=='product') return; wp_enqueue_style('mpseo-product-audit',plugins_url('assets/product-audit.css',MPSEO_FILE),[],MPSEO_VERSION); wp_enqueue_script('mpseo-product-audit-actions',plugins_url('assets/product-audit-actions.js',MPSEO_FILE),[],MPSEO_VERSION,true); }
 static function register(){
  if (!function_exists('wc_get_product') || !current_user_can('edit_products')) return;
  add_meta_box('mpseo-product-audit',__('Multipify SEO Boost — Product diagnostics', 'multipify-seo-boost'),[__CLASS__,'render'],'product','normal','default');
 }
 static function render($post){
  if (!current_user_can('edit_post',$post->ID) || !function_exists('wc_get_product')) return;
  $product=wc_get_product($post->ID); if (!$product) return;
  $title=trim((string)get_post_meta($post->ID,MPSEO_Meta::T,true));
  $desc=trim((string)get_post_meta($post->ID,MPSEO_Meta::D,true));
  $kw=trim((string)get_post_meta($post->ID,MPSEO_Meta::K,true));
  $sku=trim((string)$product->get_sku());
  $short=trim(wp_strip_all_tags((string)$product->get_short_description()));
  $long=trim(wp_strip_all_tags((string)$product->get_description()));
  $has_category=has_term('','product_cat',$post->ID);
  $image_id=(int)$product->get_image_id();
  $alt=$image_id?trim((string)get_post_meta($image_id,'_wp_attachment_image_alt',true)):'';
  $checks=[
   [__('Focus keyword set', 'multipify-seo-boost'),$kw!=='',__('Choose a precise query that matches the product.', 'multipify-seo-boost')],
   [__('Custom SEO title', 'multipify-seo-boost'),$title!=='',__('Write a specific title that presents the product.', 'multipify-seo-boost')],
   [__('Meta description filled in', 'multipify-seo-boost'),$desc!=='',__('Describe the product and its main benefit.', 'multipify-seo-boost')],
   [__('Short description present', 'multipify-seo-boost'),$short!=='',__('Add a concise overview above the details.', 'multipify-seo-boost')],
   [__('Detailed description present', 'multipify-seo-boost'),$long!=='',__('Explain the features, uses and useful information.', 'multipify-seo-boost')],
   [__('Main image present', 'multipify-seo-boost'),$image_id>0,__('Add a representative product image.', 'multipify-seo-boost')],
   [__('Image alternative text', 'multipify-seo-boost'),$alt!=='',__('Describe the main image without stuffing keywords.', 'multipify-seo-boost')],
   [__('Product category assigned', 'multipify-seo-boost'),(bool)$has_category,__('Put the product in a relevant category.', 'multipify-seo-boost')],
   [__('SKU reference filled in', 'multipify-seo-boost'),$sku!=='',__('Add an internal reference if you use one.', 'multipify-seo-boost')],
   [__('Price filled in', 'multipify-seo-boost'),$product->get_price()!=='',__('Check the price and the variations setup.', 'multipify-seo-boost')],
  ];
  $targets=['#mpseo_kw','#mpseo_title','#mpseo_desc','#excerpt','#content','#set-post-thumbnail','#set-post-thumbnail','#product_catchecklist','#_sku','#_regular_price'];
  $done=count(array_filter($checks,static function($x){return $x[1];}));
  echo ('<div class="mpseo-product-audit"><div class="mpseo-product-audit-head"><div><strong>' . esc_html__('Product page quality', 'multipify-seo-boost') . '</strong><p>' . esc_html__('WooCommerce checks that complement the main SEO score.', 'multipify-seo-boost') . '</p></div><span class="mpseo-product-audit-count">').(int)$done.' / '.count($checks).'</span></div>';
  echo ('<div class="mpseo-product-audit-track" role="progressbar" aria-label="' . esc_attr__('Product page checks', 'multipify-seo-boost') . '" aria-valuemin="0" aria-valuemax="').count($checks).'" aria-valuenow="'.(int)$done.'"><span style="width:'.(int)round($done/count($checks)*100).'%"></span></div>';
  echo '<div class="mpseo-product-audit-grid">';
  foreach($checks as $i=>$check){ echo '<div class="mpseo-product-audit-item '.($check[1]?'is-ok':'is-missing').'"><span class="mpseo-product-audit-icon" aria-hidden="true">'.($check[1]?'✓':'!').'</span><div><strong>'.esc_html($check[0]).'</strong><p>'.esc_html($check[1]?esc_html__('Verified', 'multipify-seo-boost'):$check[2]).'</p>'; if(!$check[1]){echo '<a class="mpseo-audit-fix" href="'.esc_url('#'.ltrim($targets[$i],'#')).'" data-target="'.esc_attr($targets[$i]).'">' . esc_html__('Fix this', 'multipify-seo-boost') . ' <span aria-hidden="true">→</span></a>'; } echo '</div></div>'; }
  echo ('</div><p class="mpseo-product-audit-note">' . esc_html__('These checks are editorial recommendations. They do not guarantee better rankings and do not change the existing SEO score.', 'multipify-seo-boost') . '</p></div>');
 }
}
