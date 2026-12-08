<?php
if(!defined('ABSPATH')) exit;

function hibuilder_checkout_style_fields(){
 $groups = [];
 foreach(['heading'=>'Checkout Heading', 'headers'=>'Section Headings', 'items'=>'Form Fields', 'totals'=>'Order Summary', 'button'=>'Place Order Button'] as $part=>$label){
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
   if($part === 'button'){
     $fields['button-hover-background'] = ['Hover Background', 'color', '#333333'];
     $fields['button-hover-text'] = ['Hover Text Color', 'color', '#ffffff'];
   }
   $groups[$part] = ['label'=>$label, 'fields'=>$fields];
 }
 return $groups;
}

function hibuilder_checkout_style_controls(){
 foreach(hibuilder_checkout_style_fields() as $part=>$group){
   echo '<h4 class="hb-style-section-title hb-accordion-title hb-checkout-only" data-accordion-target="#hb-checkout-style-'.esc_attr($part).'">'.esc_html($group['label']).'</h4><div class="hb-checkout-only hb-checkout-style-controls" id="hb-checkout-style-'.esc_attr($part).'">';
   foreach($group['fields'] as $key=>$field){
     echo '<label>'.esc_html($field[0]);
     if($field[1] === 'select'){
       echo '<select id="hb-setting-checkout-style-'.esc_attr($key).'" data-hb-checkout-style="'.esc_attr($key).'" data-default="'.esc_attr($field[2]).'"><option value="">Inherit</option>';
       foreach([300,400,500,600,700,800,900] as $weight) echo '<option value="'.esc_attr($weight).'">'.esc_html($weight).'</option>';
       echo '</select>';
     }else{
       echo '<input id="hb-setting-checkout-style-'.esc_attr($key).'" data-hb-checkout-style="'.esc_attr($key).'" data-default="'.esc_attr($field[2]).'" type="'.esc_attr($field[1]).'" value="'.esc_attr($field[2]).'"'.($field[1] === 'number' ? ' min="0" max="'.esc_attr($field[3]).'" placeholder="Default"' : '').'>';
     }
     echo '</label>';
   }
   echo '</div>';
 }
}

function hibuilder_checkout_content(){
 static $content = null;
 if($content !== null) return $content;
 if(!function_exists('WC')){
   return '<p>'.esc_html__('Activate WooCommerce to display the checkout.', 'hibuilder').'</p>';
 }
 if(!WP_Block_Type_Registry::get_instance()->is_registered('woocommerce/checkout')){
   return '<p>'.esc_html__('Update WooCommerce to use the Checkout widget.', 'hibuilder').'</p>';
 }
 // Let WooCommerce expand its default checkout template and registered extensions.
 $content = do_blocks('<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout is-loading"></div><!-- /wp:woocommerce/checkout -->');
 return $content;
}

function hibuilder_render_checkout_widgets($layout){
 // Editor previews contain sections, never nested divs, keeping this marker unambiguous.
 return preg_replace_callback('/<div\b([^>]*\bclass=(["\'])[^"\']*\bhb-checkout-placeholder\b[^"\']*\2[^>]*)>.*?<\/div>/is', function($match){
   $attrs = $match[1];
   $read = function($name, $default) use ($attrs){
     return preg_match('/\bdata-hb-checkout-'.preg_quote($name, '/').'=(["\'])(.*?)\1/is', $attrs, $value)
       ? html_entity_decode($value[2], ENT_QUOTES | ENT_HTML5, 'UTF-8') : $default;
   };
   $title = sanitize_text_field($read('title', 'Checkout'));
   $gap = max(0, min(160, (int) $read('gap', '64')));
   $background = sanitize_hex_color($read('background', '#111111')) ?: '#111111';
   $color = sanitize_hex_color($read('color', '#ffffff')) ?: '#ffffff';
   $styles = '';
   foreach(hibuilder_checkout_style_fields() as $group){
     foreach($group['fields'] as $key=>$field){
       $value = $read('style-'.$key, '');
       if($value === '') continue;
       if($field[1] === 'color') $value = sanitize_hex_color($value);
       elseif($field[1] === 'select') $value = in_array($value, ['300','400','500','600','700','800','900'], true) ? $value : '';
       else $value = is_numeric($value) ? max(0, min($field[3], (float) $value)).'px' : '';
       if($value !== '' && $value !== null) $styles .= ';--hb-checkout-'.$key.':'.$value;
     }
   }
   return '<div class="hb-checkout" style="--hb-checkout-gap:'.esc_attr($gap).'px;--hb-checkout-background:'.esc_attr($background).';--hb-checkout-color:'.esc_attr($color).esc_attr($styles).'">'.
     ($title !== '' ? '<h2 class="hb-checkout-title">'.esc_html($title).'</h2>' : '').hibuilder_checkout_content().'</div>';
 }, $layout);
}

// Render before wp_head prints styles, including when the checkout lives in layout metadata.
add_action('wp_enqueue_scripts', function(){
 if(!hibuilder_woocommerce_widgets_enabled()) return;
 if(!hibuilder_frontend_layout_contains('hb-checkout-placeholder')) return;
 wp_enqueue_style('hibuilder-checkout', plugin_dir_url(dirname(__FILE__)).'assets/css/checkout-widget.css', ['hibuilder-css'], (string) filemtime(dirname(__DIR__).'/assets/css/checkout-widget.css'));
 if(hibuilder_is_builder_mode()) return;
 $ids = array_filter([hibuilder_get_current_post_id(), hibuilder_get_active_template_id('header'), hibuilder_get_active_template_id('footer')]);
 foreach($ids as $id){
   if(strpos((string) get_post_meta($id, HIBUILDER_LAYOUT_META_KEY, true), 'hb-checkout-placeholder') !== false){
     hibuilder_checkout_content();
     break;
   }
 }
}, 15);
