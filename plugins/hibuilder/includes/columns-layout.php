<?php
/** Device layout for regular Columns; content structure is shared. */
if(!defined('ABSPATH')) exit;

function hibuilder_columns_layout_rules($selector, $value){
 $choices = [
   'direction' => ['row', 'row-reverse', 'column', 'column-reverse'],
   'justify' => ['flex-start', 'normal', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly'],
   'align' => ['flex-start', 'normal', 'center', 'flex-end', 'stretch'],
 ];
 foreach($choices as $key => $allowed) $value[$key] = in_array($value[$key] ?? '', $allowed, true) ? $value[$key] : $allowed[0];
 $count = max(1, min(12, (int) ($value['count'] ?? 1)));
 $gap = max(0, min(1000, (float) ($value['gap'] ?? 15)));
 $row_gap = max(0, min(1000, (float) ($value['rowGap'] ?? 15)));
 $vertical = strpos($value['direction'], 'column') === 0;
 $basis = $vertical ? 'auto' : 'calc((100% - '.($count - 1).' * '.$gap.'px) / '.$count.')';
 $column_flex = $vertical ? '0 0 auto' : 'var(--hb-column-flex,0 0 '.$basis.')';
 $align = ($value['equal'] ?? false) === true || ($value['equal'] ?? '') === '1' ? 'stretch' : $value['align'];
 return $selector.'>.hb-columns{display:flex!important;flex-direction:'.$value['direction'].'!important;flex-wrap:'.($vertical ? 'nowrap' : 'wrap').'!important;justify-content:'.$value['justify'].'!important;align-items:'.$align.'!important;column-gap:'.$gap.'px!important;row-gap:'.$row_gap.'px!important}'.$selector.'>.hb-columns>.hb-column{flex:'.$column_flex.'!important;width:'.($vertical ? '100%' : $basis).'!important;min-width:0!important;max-width:100%!important;align-self:auto!important}';
}

function hibuilder_columns_layout_css($layout){
 $processor = new WP_HTML_Tag_Processor($layout);
 $css = '';
 while($processor->next_tag()){
   $raw = $processor->get_attribute('data-hb-columns-layout');
   $id = $processor->get_attribute('data-hb-responsive-id');
   if(!$raw || !$id || $processor->get_attribute('data-type') !== 'columns' || $processor->has_class('hb-category-loop')) continue;
   $model = json_decode($raw, true);
   if(!is_array($model)) continue;
   // A fixed specificity guard beats legacy snapshots without using real IDs.
   $selector = 'body:not(.hibuilder-editing) :is(#hb-columns-layout,[data-hb-responsive-id="'.esc_attr(sanitize_html_class($id)).'"])';
   $resolved = [];
   foreach(hibuilder_responsive_devices() as $device){
     $media = hibuilder_responsive_media_query($device);
     $resolved = array_merge($resolved, is_array($model[$device] ?? null) ? $model[$device] : []);
     $rules = hibuilder_columns_layout_rules($selector, $resolved);
     $css .= $media ? '@media'.$media.'{'.$rules.'}@container hb-preview '.$media.'{'.str_replace('body:not(.hibuilder-editing)', 'body.hibuilder-editing', $rules).'}' : $rules;
   }
 }
 return $css;
}
