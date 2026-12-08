<?php
if (!defined('ABSPATH')) exit;
/** Shared application UI primitives introduced in 6.1. */
class MPSEO_V61_UI {
 static function init(){}
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
 static function per_page($key,$default=20){$allowed=[10,20,50,100];$v=(isset($_GET[$key]) && is_scalar($_GET[$key])) ? absint(wp_unslash((string) $_GET[$key])) : $default;return in_array($v,$allowed,true)?$v:$default;}
 static function pagination($current,$total_pages,$total_items,$per_page,$args=[]){
  $current=max(1,(int)$current);$total_pages=max(1,(int)$total_pages);$total_items=max(0,(int)$total_items);$per_page=max(1,(int)$per_page);
  $page_key=$args['page_key']??'paged';$per_key=$args['per_key']??'per_page';$label=$args['label']??__('results', 'multipify-seo-boost');
  $from=$total_items?($current-1)*$per_page+1:0;$to=min($total_items,$current*$per_page);
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $keep=[];foreach($_GET as $raw_key=>$raw_value){if(is_string($raw_key)&&is_scalar($raw_value))$keep[$raw_key]=wp_unslash((string)$raw_value);}unset($keep[$page_key],$keep[$per_key],$keep['_wpnonce']);$clean=[];foreach($keep as $k=>$v){if(is_string($k) && is_scalar($v))$clean[sanitize_key($k)]=sanitize_text_field((string)$v);}$base=add_query_arg($clean,admin_url('admin.php'));
  $url=function($n)use($base,$page_key){return add_query_arg($page_key,max(1,(int)$n),$base);};
  $links=paginate_links(['base'=>add_query_arg($page_key,'%#%',$base),'format'=>'','current'=>$current,'total'=>$total_pages,'type'=>'array','prev_text'=>'‹','next_text'=>'›','mid_size'=>2,'end_size'=>1]);
  echo ('<div class="mpseo-pagination" role="navigation" aria-label="' . esc_attr__('Pagination', 'multipify-seo-boost') . '"><div class="mpseo-pagination-summary">' . esc_html__('Showing', 'multipify-seo-boost') . ' <strong>').intval($from).'</strong> '.esc_html__('to', 'multipify-seo-boost').' <strong>'.intval($to).'</strong> '.esc_html__('of', 'multipify-seo-boost').' <strong>'.intval($total_items).'</strong> '.esc_html($label).'</div><div class="mpseo-pagination-pages">';
  if($total_pages>1)echo '<a class="page-numbers mpseo-page-edge'.($current<=1?' disabled':'').'" '.($current>1?'href="'.esc_url($url(1)).'"':'aria-disabled="true"').' title="' . esc_attr__('First page', 'multipify-seo-boost') . '">«</a>';
  foreach((array)$links as $link)echo wp_kses_post($link);
  if($total_pages>1)echo '<a class="page-numbers mpseo-page-edge'.($current>=$total_pages?' disabled':'').'" '.($current<$total_pages?'href="'.esc_url($url($total_pages)).'"':'aria-disabled="true"').' title="' . esc_attr__('Last page', 'multipify-seo-boost') . '">»</a>';
  echo '</div><div class="mpseo-pagination-controls"><form class="mpseo-pagination-jump" method="get">';foreach($clean as $k=>$v)echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr($v).'">';echo ('<label>' . esc_html__('Page', 'multipify-seo-boost') . ' <input type="number" min="1" max="').intval($total_pages).'" name="'.esc_attr($page_key).'" value="'.intval($current).'" aria-label="' . esc_attr__('Go to page', 'multipify-seo-boost') . '"></label><button class="button" type="submit">' . esc_html__('Go', 'multipify-seo-boost') . '</button></form><form class="mpseo-pagination-size" method="get">';foreach($clean as $k=>$v)echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr($v).'">';echo '<select name="'.esc_attr($per_key).'" onchange="this.form.submit()" aria-label="' . esc_attr__('Results per page', 'multipify-seo-boost') . '">';foreach([10,20,50,100] as $n)echo '<option value="'.esc_html((string)$n).'" '.selected($per_page,$n,false).'>'.esc_html((string)$n).' / page</option>';echo '</select></form></div></div>';
 }
 static function sort_link($label,$key,$current,$direction='asc',$extra=[]){
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  $direction=strtolower($direction)==='desc'?'desc':'asc';$active=$current===$key;$next=$active&&$direction==='asc'?'desc':'asc';$args=[];foreach($_GET as $raw_key=>$raw_value){if(is_string($raw_key)&&is_scalar($raw_value))$args[$raw_key]=wp_unslash((string)$raw_value);}$args['orderby']=sanitize_key((string)$key);$args['order']=$next;$args=array_merge($args,$extra);unset($args['_wpnonce']);$clean=[];foreach($args as $k=>$v)if(is_string($k) && is_scalar($v))$clean[sanitize_key($k)]=sanitize_text_field((string)$v);$url=add_query_arg($clean,admin_url('admin.php'));$arrow=$active?($direction==='asc'?' ↑':' ↓'):'';return '<a class="mpseo-sort-link'.($active?' active':'').'" href="'.esc_url($url).'">'.esc_html($label.$arrow).'</a>';
 }
 static function actions_menu($items){$out=('<details class="mpseo-row-actions"><summary aria-label="' . esc_attr__('Actions', 'multipify-seo-boost') . '">⋯</summary><div class="mpseo-row-menu">');foreach($items as $item){if(empty($item['url'])||empty($item['label']))continue;$cls=!empty($item['danger'])?' class="danger"':'';$confirm=!empty($item['confirm'])?' onclick="return confirm(\''.esc_js($item['confirm']).'\')"':'';$out.='<a'.$cls.' href="'.esc_url($item['url']).'"'.$confirm.'>'.esc_html($item['label']).'</a>';}$out.='</div></details>';return $out;}
 static function empty_state($title,$text='',$icon='⌕'){echo '<div class="mpseo-empty-state"><span class="mpseo-empty-icon">'.esc_html($icon).'</span><strong>'.esc_html($title).'</strong>'.($text?'<p>'.esc_html($text).'</p>':'').'</div>';}
}

