<?php
if(!defined('ABSPATH')) exit;

function hibuilder_shop_orders(){
 return [
   'menu_order' => __('Default sorting', 'hibuilder'),
   'popularity' => __('Sort by popularity', 'hibuilder'),
   'rating' => __('Sort by average rating', 'hibuilder'),
   'date' => __('Sort by latest', 'hibuilder'),
   'price' => __('Sort by price: low to high', 'hibuilder'),
   'price-desc' => __('Sort by price: high to low', 'hibuilder'),
 ];
}
function hibuilder_shop_fields(){
 $fields = ['order'=>['Default Sorting','menu_order',hibuilder_shop_orders()], 'count'=>['Show Result Count','1',['1'=>'Yes','0'=>'No']], 'sorting'=>['Show Sorting','1',['1'=>'Yes','0'=>'No']], 'gap'=>['Product Gap (px)','32'], 'toolbar-gap'=>['Toolbar Bottom Spacing (px)','32'], 'align'=>['Product Alignment','center',['left'=>'Left','center'=>'Center','right'=>'Right']], 'image-height'=>['Image Height (px; 0 = natural)','0'], 'image-radius'=>['Image Radius (px)','0']];
 foreach(['count'=>'Result Count','select'=>'Sorting Dropdown','title'=>'Product Title','price'=>'Price','rating'=>'Rating','description'=>'Description'] as $part=>$label){
 $fields[$part.'-size']=[$label.' Font Size (px)', $part==='title'?'24':'16'];
 $fields[$part.'-color']=[$label.' Color','#222222'];
 $fields[$part.'-weight']=[$label.' Font Weight','400',['300'=>'Light','400'=>'Normal','500'=>'Medium','600'=>'Semibold','700'=>'Bold']];
 $fields[$part.'-space']=[$label.' Spacing (px)','16'];
 }
 foreach(['background'=>['Dropdown Background','#ffffff'],'border'=>['Dropdown Border','#cccccc'],'radius'=>['Dropdown Radius (px)','0'],'padding'=>['Dropdown Padding (px)','8'],'width'=>['Dropdown Width (px)','250']] as $key=>$field) $fields['select-'.$key]=$field;
 return $fields;
}
function hibuilder_shop_controls(){
 echo '<h4 class="hb-style-section-title hb-accordion-title hb-shop-only" data-accordion-target="#hb-shop-controls">Shop Layout, Sorting &amp; Typography</h4><div id="hb-shop-controls" class="hb-shop-only hb-shop-style-controls">';
 foreach(hibuilder_shop_fields() as $key=>$field){
 echo '<label>'.esc_html($field[0]);
 if(isset($field[2])){
 echo '<select id="hb-setting-shop-'.esc_attr($key).'" data-shop-key="'.esc_attr($key).'" data-default="'.esc_attr($field[1]).'">';
 foreach($field[2] as $value=>$label) echo '<option value="'.esc_attr($value).'"'.selected((string) $value, (string) $field[1], false).'>'.esc_html($label).'</option>';
 echo '</select>';
 }else{
 $color=strpos($field[1],'#')===0;
 echo '<input id="hb-setting-shop-'.esc_attr($key).'" data-shop-key="'.esc_attr($key).'" data-default="'.esc_attr($field[1]).'" type="'.($color?'color':'number').'" value="'.esc_attr($field[1]).'"'.($color?'':' min="0" max="2000"').'>';
 }
 echo '</label>';
 }
 echo '</div>';
}
function hibuilder_shop_styles($settings){
 $css='';
 foreach(hibuilder_shop_fields() as $key=>$field){
 $value=$settings[$key] ?? $field[1];
 if(in_array($key,['order','count','sorting'],true)) continue;
 if(isset($field[2])) $value=array_key_exists($value,$field[2])?$value:$field[1];
 elseif(strpos($field[1],'#')===0) $value=sanitize_hex_color($value)?:$field[1];
 else $value=max(0,min(2000,(float)$value)).'px';
 if($key==='image-height' && $value==='0px') $value='auto';
 $css.='--hb-shop-'.$key.':'.$value.';';
 }
 return $css;
}
function hibuilder_shop_toolbar($settings,$total,$page,$per_page,$parameter,$sort){
 echo '<div class="hb-shop-toolbar">';
 if($settings['count']!=='0'){
 if(!$total) $text=__('No products found.','hibuilder');
 elseif($total<=$per_page){
   /* translators: %d: Total number of product results. */
   $text=sprintf(_n('Showing %d result','Showing all %d results',$total,'hibuilder'),$total);
 }else{
   /* translators: 1: First result number on this page, 2: Last result number on this page, 3: Total number of product results. */
   $text=sprintf(__('Showing %1$d–%2$d of %3$d results','hibuilder'),($page-1)*$per_page+1,min($page*$per_page,$total),$total);
 }
 echo '<p class="hb-shop-count">'.esc_html($text).'</p>';
 }
 if($settings['sorting']!=='0'){
 echo '<select class="hb-shop-sort" name="'.esc_attr($parameter).'" aria-label="'.esc_attr__('Sort products','hibuilder').'">';
 foreach(hibuilder_shop_orders() as $value=>$label) echo '<option value="'.esc_attr($value).'"'.selected($sort,$value,false).'>'.esc_html($label).'</option>';
 echo '</select>';
 }
 echo '</div>';
}
