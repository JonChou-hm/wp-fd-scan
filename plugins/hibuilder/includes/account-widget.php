<?php
if(!defined('ABSPATH')) exit;

function hibuilder_account_style_fields(){
 $groups = [];
 foreach(['heading'=>'My Account Heading', 'headers'=>'Navigation', 'items'=>'Form Fields', 'totals'=>'Account Content', 'button'=>'Buttons'] as $part=>$label){
   $fields = [
     $part.'-font-family'=>['Font Family', 'font', ''],
     $part.'-size'=>['Font Size (px)', 'number', '', 120],
     $part.'-weight'=>['Font Weight', 'select', ''],
     $part.'-text'=>['Text Color', 'color', $part === 'button' ? '#ffffff' : '#222222'],
     $part.'-background'=>['Background', 'color', $part === 'button' ? '#111111' : '#ffffff'],
     $part.'-padding'=>['Padding (px)', 'number', '', 100],
     $part.'-radius'=>['Border Radius (px)', 'number', '', 100],
     $part.'-border'=>['Border Color', 'color', '#dddddd'],
     $part.'-border-width'=>['Border Width (px)', 'number', '', 10],
   ];
   if($part === 'headers'){
     $fields['headers-hover-text'] = ['Text Hover Color', 'color', '#17345b'];
   }
   if($part === 'button'){
     $fields['button-hover-background'] = ['Hover Background', 'color', '#333333'];
     $fields['button-hover-text'] = ['Hover Text Color', 'color', '#ffffff'];
   }
   $groups[$part] = ['label'=>$label, 'fields'=>$fields];
 }
 return $groups;
}

function hibuilder_account_style_controls(){
 foreach(hibuilder_account_style_fields() as $part=>$group){
   echo '<h4 class="hb-style-section-title hb-accordion-title hb-account-only" data-accordion-target="#hb-account-style-'.esc_attr($part).'">'.esc_html($group['label']).'</h4><div class="hb-account-only hb-account-style-controls" id="hb-account-style-'.esc_attr($part).'">';
   foreach($group['fields'] as $key=>$field){
     echo '<label>'.esc_html($field[0]);
     if($field[1] === 'font'){
       echo '<select id="hb-setting-account-style-'.esc_attr($key).'" data-hb-account-style="'.esc_attr($key).'" data-default="'.esc_attr($field[2]).'"><option value="">Default (Typography)</option>';
       foreach(hibuilder_google_fonts() as $font) echo '<option value="'.esc_attr($font).'">'.esc_html($font).'</option>';
       echo '</select>';
     }elseif($field[1] === 'select'){
       echo '<select id="hb-setting-account-style-'.esc_attr($key).'" data-hb-account-style="'.esc_attr($key).'" data-default="'.esc_attr($field[2]).'"><option value="">Inherit</option>';
       foreach([300,400,500,600,700,800,900] as $weight) echo '<option value="'.esc_attr($weight).'">'.esc_html($weight).'</option>';
       echo '</select>';
     }else{
       echo '<input id="hb-setting-account-style-'.esc_attr($key).'" data-hb-account-style="'.esc_attr($key).'" data-default="'.esc_attr($field[2]).'" type="'.esc_attr($field[1]).'" value="'.esc_attr($field[2]).'"'.($field[1] === 'number' ? ' min="0" max="'.esc_attr($field[3]).'" placeholder="Default"' : '').'>';
     }
     echo '</label>';
   }
   echo '</div>';
 }
}

function hibuilder_account_content(){
 if(!function_exists('WC') || !shortcode_exists('woocommerce_my_account')){
   return '<p>'.esc_html__('Activate WooCommerce to display My Account.', 'hibuilder').'</p>';
 }
 return do_shortcode('[woocommerce_my_account]');
}

function hibuilder_render_account_widgets($layout){
 // Editor previews contain sections, never nested divs, keeping this marker unambiguous.
 return preg_replace_callback('/<div\b([^>]*\bclass=(["\'])[^"\']*\bhb-account-placeholder\b[^"\']*\2[^>]*)>.*?<\/div>/is', function($match){
   $attrs = $match[1];
   $read = function($name, $default) use ($attrs){
     return preg_match('/\bdata-hb-account-'.preg_quote($name, '/').'=(["\'])(.*?)\1/is', $attrs, $value)
       ? html_entity_decode($value[2], ENT_QUOTES | ENT_HTML5, 'UTF-8') : $default;
   };
   $title = sanitize_text_field($read('title', 'My Account'));
   $gap = max(0, min(160, (int) $read('gap', '64')));
   $background = sanitize_hex_color($read('background', '#111111')) ?: '#111111';
   $color = sanitize_hex_color($read('color', '#ffffff')) ?: '#ffffff';
   $styles = '';
   foreach(hibuilder_account_style_fields() as $group){
     foreach($group['fields'] as $key=>$field){
       $value = $read('style-'.$key, '');
       if($value === '') continue;
       if($field[1] === 'font') $value = preg_match('/^[a-zA-Z0-9 -]+$/D', $value) ? '"'.$value.'", sans-serif' : '';
       elseif($field[1] === 'color') $value = sanitize_hex_color($value);
       elseif($field[1] === 'select') $value = in_array($value, ['300','400','500','600','700','800','900'], true) ? $value : '';
       else $value = is_numeric($value) ? max(0, min($field[3], (float) $value)).'px' : '';
       if($value !== '' && $value !== null) $styles .= ';--hb-account-'.$key.':'.$value;
     }
   }
   return '<div class="hb-account" style="--hb-account-gap:'.esc_attr($gap).'px;--hb-account-background:'.esc_attr($background).';--hb-account-color:'.esc_attr($color).esc_attr($styles).'">'.
     ($title !== '' ? '<h2 class="hb-account-title">'.esc_html($title).'</h2>' : '').hibuilder_account_content().'</div>';
 }, $layout);
}

// Account forms and endpoints remain owned by WooCommerce.
add_action('wp_enqueue_scripts', function(){
 if(!hibuilder_woocommerce_widgets_enabled()) return;
 if(!hibuilder_frontend_layout_contains('hb-account-placeholder')) return;
 wp_enqueue_style('hibuilder-account', plugin_dir_url(dirname(__FILE__)).'assets/css/account-widget.css', ['hibuilder-css'], (string) filemtime(dirname(__DIR__).'/assets/css/account-widget.css'));
}, 15);
