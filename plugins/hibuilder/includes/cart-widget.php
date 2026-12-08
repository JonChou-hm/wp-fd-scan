<?php
if(!defined('ABSPATH')) exit;

function hibuilder_cart_style_fields(){
 $groups = [];
 foreach(['heading'=>'Cart Heading', 'headers'=>'Table & Totals Headers', 'items'=>'Cart Items', 'totals'=>'Cart Totals', 'button'=>'Checkout Button'] as $part=>$label){
   $fields = [
     $part.'-size'=>['Font Size (px)', 'number', '', 120],
     $part.'-weight'=>['Font Weight', 'select', ''],
     $part.'-text'=>['Text Color', 'color', $part === 'button' ? '#ffffff' : '#222222'],
     $part.'-background'=>['Background', 'color', $part === 'button' ? '#111111' : '#ffffff'],
     $part.'-padding'=>['Padding (px)', 'number', '', 100],
     $part.'-radius'=>['Border Radius (px)', 'number', '', 100],
     $part.'-border'=>['Border Color', 'color', '#dddddd'],
     $part.'-border-width'=>['Border Width (px)', 'number', '', 10],
   ];
   if($part === 'items') $fields['items-link'] = ['Product Link Color', 'color', '#222222'];
   if($part === 'button'){
     $fields['button-hover-background'] = ['Hover Background', 'color', '#333333'];
     $fields['button-hover-text'] = ['Hover Text Color', 'color', '#ffffff'];
   }
   $groups[$part] = ['label'=>$label, 'fields'=>$fields];
 }
 return $groups;
}

function hibuilder_cart_style_controls(){
 foreach(hibuilder_cart_style_fields() as $part=>$group){
   echo '<h4 class="hb-style-section-title hb-accordion-title hb-cart-only" data-accordion-target="#hb-cart-style-'.esc_attr($part).'">'.esc_html($group['label']).'</h4><div class="hb-cart-only hb-cart-style-controls" id="hb-cart-style-'.esc_attr($part).'">';
   foreach($group['fields'] as $key=>$field){
     echo '<label>'.esc_html($field[0]);
     if($field[1] === 'select'){
       echo '<select id="hb-setting-cart-style-'.esc_attr($key).'" data-hb-cart-style="'.esc_attr($key).'" data-default="'.esc_attr($field[2]).'"><option value="">Inherit</option>';
       foreach([300,400,500,600,700,800,900] as $weight) echo '<option value="'.esc_attr($weight).'">'.esc_html($weight).'</option>';
       echo '</select>';
     }else{
       echo '<input id="hb-setting-cart-style-'.esc_attr($key).'" data-hb-cart-style="'.esc_attr($key).'" data-default="'.esc_attr($field[2]).'" type="'.esc_attr($field[1]).'" value="'.esc_attr($field[2]).'"'.($field[1] === 'number' ? ' min="0" max="'.esc_attr($field[3]).'" placeholder="Default"' : '').'>';
     }
     echo '</label>';
   }
   echo '</div>';
 }
}

/** Build native WooCommerce blocks so Store API behavior stays owned by WooCommerce. */
function hibuilder_cart_block_markup($name, $children = ''){
 return '<!-- wp:woocommerce/'.$name.' --><div class="wp-block-woocommerce-'.$name.'">'.$children.'</div><!-- /wp:woocommerce/'.$name.' -->';
}

function hibuilder_cart_content(){
 static $content = null;
 if($content !== null) return $content;
 if(!function_exists('WC')){
   return '<p>'.esc_html__('Activate WooCommerce to display the cart.', 'hibuilder').'</p>';
 }
 if(!WP_Block_Type_Registry::get_instance()->is_registered('woocommerce/cart')){
   return '<p>'.esc_html__('Update WooCommerce to use the Cart widget.', 'hibuilder').'</p>';
 }
 $summary = '';
 foreach(['heading', 'coupon-form', 'subtotal', 'fee', 'discount', 'shipping', 'taxes'] as $part){
   $summary .= hibuilder_cart_block_markup('cart-order-summary-'.$part.'-block');
 }
 $totals = hibuilder_cart_block_markup('cart-order-summary-block', $summary);
 foreach(['cart-express-payment-block', 'proceed-to-checkout-block', 'cart-accepted-payment-methods-block'] as $part){
   $totals .= hibuilder_cart_block_markup($part);
 }
 $filled = hibuilder_cart_block_markup('filled-cart-block',
   hibuilder_cart_block_markup('cart-items-block', hibuilder_cart_block_markup('cart-line-items-block')).
   hibuilder_cart_block_markup('cart-totals-block', $totals)
 );
 $empty = hibuilder_cart_block_markup('empty-cart-block',
   '<h2 class="wc-block-cart__empty-cart__title">'.esc_html__('Your cart is currently empty!', 'hibuilder').'</h2>'.
   '<p><a href="'.esc_url(wc_get_page_permalink('shop')).'">'.esc_html__('Browse store', 'hibuilder').'</a></p>'
 );
 $content = do_blocks('<!-- wp:woocommerce/cart --><div class="wp-block-woocommerce-cart is-loading">'.$filled.$empty.'</div><!-- /wp:woocommerce/cart -->');
 return $content;
}

function hibuilder_render_cart_widgets($layout){
 // Editor previews contain sections, never nested divs, keeping this marker unambiguous.
 return preg_replace_callback('/<div\b([^>]*\bclass=(["\'])[^"\']*\bhb-cart-placeholder\b[^"\']*\2[^>]*)>.*?<\/div>/is', function($match){
   $attrs = $match[1];
   $read = function($name, $default) use ($attrs){
     return preg_match('/\bdata-hb-cart-'.preg_quote($name, '/').'=(["\'])(.*?)\1/is', $attrs, $value)
       ? html_entity_decode($value[2], ENT_QUOTES | ENT_HTML5, 'UTF-8') : $default;
   };
   $title = sanitize_text_field($read('title', 'Cart'));
   $gap = max(0, min(160, (int) $read('gap', '64')));
   $background = sanitize_hex_color($read('background', '#111111')) ?: '#111111';
   $color = sanitize_hex_color($read('color', '#ffffff')) ?: '#ffffff';
   $styles = '';
   foreach(hibuilder_cart_style_fields() as $group){
     foreach($group['fields'] as $key=>$field){
       $value = $read('style-'.$key, '');
       if($value === '') continue;
       if($field[1] === 'color') $value = sanitize_hex_color($value);
       elseif($field[1] === 'select') $value = in_array($value, ['300','400','500','600','700','800','900'], true) ? $value : '';
       else $value = is_numeric($value) ? max(0, min($field[3], (float) $value)).'px' : '';
       if($value !== '' && $value !== null) $styles .= ';--hb-cart-'.$key.':'.$value;
     }
   }
   return '<div class="hb-cart" style="--hb-cart-gap:'.esc_attr($gap).'px;--hb-cart-background:'.esc_attr($background).';--hb-cart-color:'.esc_attr($color).esc_attr($styles).'">'.
     ($title !== '' ? '<h2 class="hb-cart-title">'.esc_html($title).'</h2>' : '').hibuilder_cart_content().'</div>';
 }, $layout);
}

// Render before wp_head prints styles, including when the cart lives in layout metadata.
add_action('wp_enqueue_scripts', function(){
 if(!hibuilder_woocommerce_widgets_enabled()) return;
 if(!hibuilder_frontend_layout_contains('hb-cart-placeholder')) return;
 wp_enqueue_style('hibuilder-cart', plugin_dir_url(dirname(__FILE__)).'assets/css/cart-widget.css', ['hibuilder-css'], (string) filemtime(dirname(__DIR__).'/assets/css/cart-widget.css'));
 if(hibuilder_is_builder_mode()) return;
 $ids = array_filter([hibuilder_get_current_post_id(), hibuilder_get_active_template_id('header'), hibuilder_get_active_template_id('footer')]);
 foreach($ids as $id){
   if(strpos((string) get_post_meta($id, HIBUILDER_LAYOUT_META_KEY, true), 'hb-cart-placeholder') !== false){
     hibuilder_cart_content();
     break;
   }
 }
}, 15);
