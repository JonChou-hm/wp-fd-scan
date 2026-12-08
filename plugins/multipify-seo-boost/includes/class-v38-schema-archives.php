<?php
if (!defined('ABSPATH')) exit;
class MPSEO_V38_Schema_Archives {
 const OPT='mpseo_v38_schema_archives';
 static function init(){
  add_action('admin_menu',[__CLASS__,'menu'],30);
  add_action('admin_init',[__CLASS__,'save']);
  add_filter('document_title_parts',[__CLASS__,'archive_title'],40);
  add_action('wp_head',[__CLASS__,'archive_meta'],3);
 }
 static function defaults(){return ['post_schema'=>'Article','page_schema'=>'WebPage','product_schema'=>'Product','archive_title'=>'%%term%% | %%sitename%%','archive_desc'=>__('Discover %%term%% on %%sitename%%.', 'multipify-seo-boost'),'product_cat_title'=>'%%term%% | %%sitename%%','product_cat_desc'=>__('Discover our %%term%% selection on %%sitename%%.', 'multipify-seo-boost')];}
 static function get(){return wp_parse_args(get_option(self::OPT,[]),self::defaults());}
 static function menu(){add_submenu_page('mpseo-dashboard',__('Schema & archives', 'multipify-seo-boost'),__('Schema & archives', 'multipify-seo-boost'),'manage_options','mpseo-schema-archives',[__CLASS__,'page']);}
 static function save(){if(!isset($_POST['mpseo_v38_save']))return;if(!current_user_can('manage_options')||!check_admin_referer('mpseo_v38_save'))return;$d=self::defaults();$in=isset($_POST['mpseo_v38'])&&is_array($_POST['mpseo_v38'])?map_deep(wp_unslash($_POST['mpseo_v38']),'sanitize_text_field'):[];foreach($d as $k=>$v)$d[$k]=isset($in[$k])&&is_string($in[$k])?sanitize_text_field($in[$k]):$v;update_option(self::OPT,$d);add_settings_error('mpseo_v38','saved',__('Schema and archive settings saved.', 'multipify-seo-boost'),'updated');}
 static function default_schema_for_post($p){$o=self::get();if($p->post_type==='product')return $o['product_schema'];if($p->post_type==='page')return $o['page_schema'];if($p->post_type==='post')return $o['post_schema'];return 'Article';}
 static function allowed_schema(){return ['Article','WebPage','Product','Event','JobPosting','SoftwareApplication','LocalBusiness','FAQPage','HowTo','Recipe','Course','Review','VideoObject'];}
 static function token($tpl,$term){return strtr($tpl,['%%term%%'=>$term,'%%sitename%%'=>get_bloginfo('name')]);}
 static function current_term(){if(!(is_category()||is_tag()||is_tax()))return null;$t=get_queried_object();return ($t instanceof WP_Term)?$t:null;}
 /** Legacy archive templates are fallbacks: the central SEO models take priority. */
 static function archive_title($parts){
  $t=self::current_term();if(!$t)return $parts;
  if(get_term_meta($t->term_id,MPSEO_Taxonomy_SEO::TITLE,true))return $parts;
  if(class_exists('MPSEO_Templates') && MPSEO_Templates::term_value($t,'title')!=='')return $parts;
  $o=self::get();$tpl=($t->taxonomy==='product_cat')?$o['product_cat_title']:$o['archive_title'];
  if($tpl)$parts['title']=self::token($tpl,$t->name);
  return $parts;
 }
 static function archive_meta(){
  $t=self::current_term();if(!$t)return;
  if(get_term_meta($t->term_id,MPSEO_Taxonomy_SEO::DESC,true))return;
  // Prevent a duplicate <meta name="description"> when the main SEO models are active.
  if(class_exists('MPSEO_Templates') && MPSEO_Templates::term_value($t,'desc')!=='')return;
  $o=self::get();$tpl=($t->taxonomy==='product_cat')?$o['product_cat_desc']:$o['archive_desc'];
  $d=self::token($tpl,$t->name);
  if($d)echo '<meta name="description" content="'.esc_attr($d).'">' . "\n";
 }
 static function page(){$o=self::get();$types=self::allowed_schema();settings_errors('mpseo_v38');echo ('<div class="wrap mpseo"><h1>' . esc_html__('Schema & archives', 'multipify-seo-boost') . '</h1><p>' . esc_html__('Set global values. Settings entered on a page or taxonomy take precedence.', 'multipify-seo-boost') . '</p><form method="post">');wp_nonce_field('mpseo_v38_save');echo ('<input type="hidden" name="mpseo_v38_save" value="1"><div class="card"><h2>' . esc_html__('Default Schema', 'multipify-seo-boost') . '</h2><table class="form-table">');foreach(['post_schema'=>__('Posts', 'multipify-seo-boost'),'page_schema'=>__('Pages', 'multipify-seo-boost'),'product_schema'=>__('WooCommerce products', 'multipify-seo-boost')] as $k=>$label){echo '<tr><th>'.esc_html($label).'</th><td><select name="mpseo_v38['.esc_attr($k).']">';foreach($types as $x)echo '<option value="'.esc_attr($x).'" '.selected($o[$k],$x,false).'>'.esc_html($x).'</option>';echo '</select></td></tr>';}echo ('</table></div><div class="card"><h2>' . esc_html__('Archive templates', 'multipify-seo-boost') . '</h2><p><code>%%term%%</code> ' . esc_html__('= category/tag name,', 'multipify-seo-boost') . ' <code>%%sitename%%</code> ' . esc_html__('= site name.', 'multipify-seo-boost') . '</p><table class="form-table">');foreach(['archive_title'=>__('Archive title', 'multipify-seo-boost'),'archive_desc'=>__('Archive meta', 'multipify-seo-boost'),'product_cat_title'=>__('Product category title', 'multipify-seo-boost'),'product_cat_desc'=>__('Product category meta', 'multipify-seo-boost')] as $k=>$label)echo '<tr><th>'.esc_html($label).'</th><td><input class="large-text" name="mpseo_v38['.esc_attr($k).']" value="'.esc_attr($o[$k]).'"></td></tr>';echo '</table></div>';submit_button(__('Save', 'multipify-seo-boost'));echo '</form></div>';}
}
