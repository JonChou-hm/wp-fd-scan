<?php
if (!defined('ABSPATH')) exit;
class MPSEO_Revisions {
 static function init(){add_action('save_post',[__CLASS__,'capture'],20,2);}
 static function table(){global $wpdb;return $wpdb->prefix.'mpseo_revisions';}
 static function install(){global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$c=$wpdb->get_charset_collate();dbDelta('CREATE TABLE '.self::table()." (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  score smallint(6) NOT NULL DEFAULT 0,
  title varchar(255) NOT NULL DEFAULT '',
  keyword varchar(255) NOT NULL DEFAULT '',
  description text NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY created_at (created_at)
) $c;");}
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
 static function capture($id,$post){if(wp_is_post_revision($id)||wp_is_post_autosave($id)||!in_array($post->post_status,['publish','draft','future'],true))return;$title=get_post_meta($id,MPSEO_Meta::T,true)?:$post->post_title;$desc=get_post_meta($id,MPSEO_Meta::D,true);$kw=get_post_meta($id,MPSEO_Meta::K,true);$score=MPSEO_Meta::score($post,$kw,$desc,$title);global $wpdb;$last=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE post_id=%d ORDER BY id DESC LIMIT 1',self::table(),$id));if($last&&$last->title===$title&&$last->keyword===$kw&&$last->description===$desc&&(int)$last->score===$score)return;$wpdb->insert(self::table(),['post_id'=>$id,'user_id'=>get_current_user_id(),'score'=>$score,'title'=>$title,'keyword'=>$kw,'description'=>$desc,'created_at'=>current_time('mysql')]);}
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.Security.NonceVerification.Recommended -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh; read-only admin view/filter parameters, sanitized and allowlisted; no state change.
 static function page(){global $wpdb;$paged=max(1,absint(isset($_GET['revp']) && is_scalar($_GET['revp']) ? wp_unslash($_GET['revp']) : 1));$per=MPSEO_V61_UI::per_page('rev_per_page',20);$total=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',self::table()));$offset=($paged-1)*$per;$rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d',self::table(),$per,$offset));echo ('<div class="wrap mpseo mpseo-app"><div class="mpseo-page-head"><div><h1>' . esc_html__('SEO revisions', 'multipify-seo-boost') . '</h1><p>' . esc_html__('Local history of title, description, keyword and score changes.', 'multipify-seo-boost') . '</p></div></div><div class="mpseo-table-card"><table class="widefat mpseo-table"><thead><tr><th>' . esc_html__('Date', 'multipify-seo-boost') . '</th><th>' . esc_html__('Content', 'multipify-seo-boost') . '</th><th>' . esc_html__('Score', 'multipify-seo-boost') . '</th><th>' . esc_html__('Keyword', 'multipify-seo-boost') . '</th><th>' . esc_html__('SEO title', 'multipify-seo-boost') . '</th></tr></thead><tbody>');foreach($rows as $r){$cls=$r->score>=70?'good':($r->score>=50?'mid':'bad');echo '<tr><td>'.esc_html($r->created_at).'</td><td><a href="'.esc_url(get_edit_post_link($r->post_id)).'"><strong>'.esc_html(get_the_title($r->post_id)).'</strong></a></td><td><span class="mpseo-score-badge '.esc_attr($cls).'">'.(int)$r->score.'/100</span></td><td>'.esc_html($r->keyword).'</td><td>'.esc_html($r->title).'</td></tr>';}if(!$rows)echo ('<tr><td colspan="5"><div class="mpseo-empty">' . esc_html__('No SEO revision recorded.', 'multipify-seo-boost') . '</div></td></tr>');echo '</tbody></table></div>';MPSEO_V61_UI::pagination($paged,(int)ceil($total/$per),$total,$per,['page_key'=>'revp','per_key'=>'rev_per_page','label'=>__('revisions', 'multipify-seo-boost')]);echo '</div>';}

}
