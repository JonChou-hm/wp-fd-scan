<?php
if (!defined('ABSPATH')) exit;
class MPSEO_V37_Content_Decay {
 static function init(){add_action('admin_post_mpseo_v37_refresh_meta',[__CLASS__,'refresh_meta']);}
 static function rows($limit=150){
  $types=array_values(array_diff(get_post_types(['public'=>true],'names'),['attachment']));
  $q=new WP_Query(['post_type'=>$types,'post_status'=>'publish','posts_per_page'=>$limit,'orderby'=>'modified','order'=>'ASC','no_found_rows'=>true]);
  $now=time();$rows=[];
  foreach($q->posts as $p){
   $modified=strtotime($p->post_modified_gmt.' GMT');$days=max(0,(int)floor(($now-$modified)/DAY_IN_SECONDS));
   $title=get_post_meta($p->ID,MPSEO_Meta::T,true);$desc=get_post_meta($p->ID,MPSEO_Meta::D,true);$kw=get_post_meta($p->ID,MPSEO_Meta::K,true);
   $score=MPSEO_Meta::score($p,$kw,$desc,$title?:$p->post_title);$words=str_word_count(wp_strip_all_tags(strip_shortcodes($p->post_content)));
   $risk=0;$reasons=[];
   if($days>=730){$risk+=35;$reasons[]=__('not reviewed for 2 years', 'multipify-seo-boost');}elseif($days>=365){$risk+=22;$reasons[]=__('not reviewed for 1 year', 'multipify-seo-boost');}elseif($days>=180){$risk+=10;$reasons[]=__('older than 6 months', 'multipify-seo-boost');}
   if(!$desc){$risk+=18;$reasons[]=__('meta description missing', 'multipify-seo-boost');} if(!$kw){$risk+=12;$reasons[]=__('main query missing', 'multipify-seo-boost');}
   if($score<50){$risk+=18;$reasons[]=__('low SEO score', 'multipify-seo-boost');}elseif($score<70){$risk+=8;$reasons[]=__('SEO score to improve', 'multipify-seo-boost');}
   if($words<250){$risk+=12;$reasons[]=__('short content', 'multipify-seo-boost');}
   $rows[]=['post'=>$p,'days'=>$days,'score'=>$score,'words'=>$words,'risk'=>min(100,$risk),'reasons'=>$reasons,'desc'=>$desc,'kw'=>$kw];
  }
  usort($rows,function($a,$b){return $b['risk']<=>$a['risk'];});return $rows;
 }
 static function page(){
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin view/filter parameters, sanitized and allowlisted; no state change.
  if(!current_user_can('edit_posts'))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));$all=self::rows();$paged=max(1,absint(isset($_GET['decp']) && is_scalar($_GET['decp']) ? wp_unslash($_GET['decp']) : 1));$per=MPSEO_V61_UI::per_page('dec_per_page',20);$total=count($all);$rows=array_slice($all,($paged-1)*$per,$per);
  echo ('<div class="wrap mpseo mpseo-app"><h1>' . esc_html__('Content to refresh', 'multipify-seo-boost') . '</h1><div class="hero"><h2>' . esc_html__('Prioritize editorial maintenance', 'multipify-seo-boost') . '</h2><p>' . esc_html__('This report combines age, metadata, length and on-page score. It does not claim to measure a Google drop: connect Search Console to confirm a real loss of traffic.', 'multipify-seo-boost') . '</p></div>');
  echo ('<div class="mpseo-table-card"><table class="widefat mpseo-table"><thead><tr><th>' . esc_html__('Content', 'multipify-seo-boost') . '</th><th>' . esc_html__('Last modified', 'multipify-seo-boost') . '</th><th>SEO</th><th>' . esc_html__('Words', 'multipify-seo-boost') . '</th><th>' . esc_html__('Priority', 'multipify-seo-boost') . '</th><th>' . esc_html__('Why', 'multipify-seo-boost') . '</th><th>' . esc_html__('Actions', 'multipify-seo-boost') . '</th></tr></thead><tbody>');
  foreach($rows as $r){$p=$r['post'];$label=$r['risk']>=60?__('High', 'multipify-seo-boost'):($r['risk']>=35?__('Medium', 'multipify-seo-boost'):__('Weak', 'multipify-seo-boost'));echo '<tr><td><strong>'.esc_html($p->post_title).'</strong><br><small>'.esc_html(get_post_type_object($p->post_type)->labels->singular_name??$p->post_type).'</small></td><td>'.esc_html(get_date_from_gmt($p->post_modified_gmt,get_option('date_format'))).'<br><small>'.intval($r['days']).' '.esc_html__('days', 'multipify-seo-boost').'</small></td><td><strong>'.intval($r['score']).'/100</strong></td><td>'.intval($r['words']).'</td><td><strong>'.esc_html($label).'</strong><br><small>'.intval($r['risk']).'/100</small></td><td>'.esc_html($r['reasons']?implode(' · ',$r['reasons']):esc_html__('No notable signal', 'multipify-seo-boost')).'</td><td><a class="button" href="'.esc_url(get_edit_post_link($p)).'">' . esc_html__('Review', 'multipify-seo-boost') . '</a> ';if(!$r['desc'])echo '<a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=mpseo_v37_refresh_meta&post_id='.$p->ID),'mpseo_v37_refresh_'.$p->ID)).'">' . esc_html__('Create meta', 'multipify-seo-boost') . '</a>';echo '</td></tr>';}
  if(!$rows)echo ('<tr><td colspan="7">' . esc_html__('No published content.', 'multipify-seo-boost') . '</td></tr>');echo '</tbody></table></div>';MPSEO_V61_UI::pagination($paged,(int)ceil($total/$per),$total,$per,['page_key'=>'decp','per_key'=>'dec_per_page','label'=>__('items', 'multipify-seo-boost')]);echo '</div>';
 }
 static function refresh_meta(){
  $id=absint($_GET['post_id']??0);if(!$id||!current_user_can('edit_post',$id))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));check_admin_referer('mpseo_v37_refresh_'.$id);$p=get_post($id);if(!$p)wp_die(esc_html__('Content not found', 'multipify-seo-boost'));
  if(!get_post_meta($id,MPSEO_Meta::D,true)){$text=trim(preg_replace('/\s+/u',' ',wp_strip_all_tags(strip_shortcodes($p->post_excerpt?:$p->post_content))));$desc=mb_substr($text,0,157);if(mb_strlen($text)>157)$desc=rtrim($desc," ,.;:-").'…';update_post_meta($id,MPSEO_Meta::D,sanitize_textarea_field($desc));}
  wp_safe_redirect(admin_url('admin.php?page=mpseo-content-decay&updated=1'));exit;
 }
}
