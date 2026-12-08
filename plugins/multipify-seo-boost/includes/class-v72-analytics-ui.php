<?php
if (!defined('ABSPATH')) exit;
/** V7.2 - visual analytics for dashboard/statistics. */
class MPSEO_V72_Analytics_UI {
 static function init(){}
 static function snapshot($limit=5){
  // Bounded queries prevent a dashboard request from loading the whole catalogue.
  $posts=get_posts(['post_type'=>array_values(array_diff(get_post_types(['public'=>true,'show_ui'=>true]),['attachment'])),'post_status'=>'publish','numberposts'=>120,'orderby'=>'modified','order'=>'DESC','suppress_filters'=>false]);
  $bands=['good'=>0,'mid'=>0,'bad'=>0];$items=[];
  foreach($posts as $p){
   $t=get_post_meta($p->ID,MPSEO_Meta::T,true)?:$p->post_title;
   $d=get_post_meta($p->ID,MPSEO_Meta::D,true);$k=get_post_meta($p->ID,MPSEO_Meta::K,true);
   $indexed=get_post_meta($p->ID,MPSEO_V763_Score_Index::KEY,true);
   $s=$indexed!==''?max(0,min(100,(int)$indexed)):(int)MPSEO_Meta::score($p,$k,$d,$t);
   $bands[$s>=80?'good':($s>=60?'mid':'bad')]++;
   $items[]=['post'=>$p,'score'=>$s,'keyword'=>$k,'desc'=>$d,'url'=>get_edit_post_link($p->ID),'name'=>$p->post_title,'type'=>($o=get_post_type_object($p->post_type))?$o->labels->singular_name:$p->post_type];
  }
  // Include public taxonomy terms, including WooCommerce product categories.
  $taxes=array_values(get_taxonomies(['public'=>true,'show_ui'=>true]));
  if($taxes && class_exists('MPSEO_Taxonomy_SEO')){
   $terms=get_terms(['taxonomy'=>$taxes,'hide_empty'=>false,'number'=>60,'orderby'=>'count','order'=>'DESC']);
   if(!is_wp_error($terms))foreach($terms as $term){
    $v=MPSEO_Taxonomy_SEO::fields($term->term_id,$term->name);$s=max(0,min(100,(int)$v['score']));
    $url=get_edit_term_link($term->term_id,$term->taxonomy);
    if(!$url||is_wp_error($url))continue;
    $bands[$s>=80?'good':($s>=60?'mid':'bad')]++;
    $tax=get_taxonomy($term->taxonomy);
    $items[]=['score'=>$s,'keyword'=>$v['k'],'desc'=>$v['d'],'url'=>$url,'name'=>$term->name,'type'=>$tax?$tax->labels->singular_name:__('Category', 'multipify-seo-boost')];
   }
  }
  usort($items,function($a,$b){return $a['score']<=>$b['score'];});
  return ['total'=>count($items),'bands'=>$bands,'priority'=>array_slice($items,0,max(1,(int)$limit)),'sampled'=>true];
 }
 static function distribution($data){$total=max(1,(int)$data['total']);$b=$data['bands'];$out='<div class="mpseo-v72-distribution"><div class="mpseo-v72-donut" style="--good:'.round($b['good']/$total*100,2).';--mid:'.round($b['mid']/$total*100,2).'"><span><b>'.intval($data['total']).'</b><small>'.esc_html__('items', 'multipify-seo-boost').'</small></span></div><div class="mpseo-v72-legend">';foreach([['good',__('Optimized ≥ 80', 'multipify-seo-boost'),$b['good']],['mid',__('Needs improvement 60–79', 'multipify-seo-boost'),$b['mid']],['bad',(esc_html__('High priority', 'multipify-seo-boost') . ' < 60'),$b['bad']]] as $x){$pct=$data['total']?round($x[2]/$data['total']*100):0;$out.='<div><i class="'.esc_attr($x[0]).'"></i><span><b>'.esc_html($x[1]).'</b><small>'.intval($x[2]).(' ' . __('content items ·', 'multipify-seo-boost') . ' ').intval($pct).'%</small></span><strong>'.intval($pct).'%</strong></div>';}$out.='</div></div>';return $out;}
 static function priority($data){
  $out='<div class="mpseo-v72-priority">';
  if(empty($data['priority'])) return $out.'<div class="mpseo-empty">' . esc_html__('No published content.', 'multipify-seo-boost') . '</div></div>';
  foreach($data['priority'] as $x){
   $url=$x['url'];if(!$url)continue;
   $score=max(0,min(100,(int)$x['score']));
   $name=$x['name']?:__('(Untitled)', 'multipify-seo-boost');$type_label=$x['type'];
   $reason=(!$x['keyword']?__('Missing focus keyword', 'multipify-seo-boost'):(!$x['desc']?__('Missing meta description', 'multipify-seo-boost'):__('Recommended optimization', 'multipify-seo-boost')));
   $out.='<a class="mpseo-priority-item" href="'.esc_url($url).'" aria-label="' . esc_attr__('Optimize', 'multipify-seo-boost') . ' '.esc_attr($name).'">'
    .'<span class="mpseo-score-badge '.esc_attr(MPSEO_V64_Design::score_class($score)).'">'.$score.'<small>/100</small></span>'
    .'<span class="mpseo-priority-details"><b>'.esc_html($name).'</b><small><span class="mpseo-priority-type">'.esc_html($type_label).'</span> · '.esc_html($reason).'</small></span>'
    .'<span class="mpseo-priority-action">' . esc_html__('Optimize', 'multipify-seo-boost') . ' <span aria-hidden="true">→</span></span></a>';
  }
  return $out.'</div>';
 }
 static function gsc_summary(){ $d=get_option(MPSEO_Search_Console::CACHE,[]);$r=$d['summary']['rows'][0]??[];if(!$r)return ('<div class="mpseo-v72-connect"><span class="dashicons dashicons-chart-line"></span><div><b>' . esc_html__('Connect Search Console', 'multipify-seo-boost') . '</b><small>' . esc_html__('See your Google clicks, impressions, CTR and position here.', 'multipify-seo-boost') . '</small></div><a class="button" href="').esc_url(admin_url('admin.php?page=mpseo-connections')).'">' . esc_html__('Connect', 'multipify-seo-boost') . '</a></div>'; $metrics=[[__('Clicks', 'multipify-seo-boost'),$r['clicks']??0,''],[__('Impressions', 'multipify-seo-boost'),$r['impressions']??0,''],['CTR',($r['ctr']??0)*100,'%'],[__('Position', 'multipify-seo-boost'),$r['position']??0,'']];$out='<div class="mpseo-v72-gsc">';foreach($metrics as $m)$out.='<div><small>'.esc_html($m[0]).'</small><strong>'.esc_html(number_format_i18n($m[1],$m[2]||$m[0]===__('Position', 'multipify-seo-boost')?1:0)).esc_html($m[2]).'</strong></div>';$out.='</div>';return $out; }
}
