<?php
if (!defined('ABSPATH')) exit;
class MPSEO_Templates {
 const OPT='mpseo_templates';
 static function init(){add_action('admin_init',[__CLASS__,'save']);add_filter('mpseo_effective_title',[__CLASS__,'title'],10,2);add_filter('mpseo_effective_desc',[__CLASS__,'desc'],10,2);}
 static function defaults(){return ['post_title'=>'%%title%% %%sep%% %%sitename%%','post_desc'=>'%%excerpt%%','page_title'=>'%%title%% %%sep%% %%sitename%%','page_desc'=>'%%excerpt%%','product_title'=>'%%title%% %%sep%% %%sitename%%','product_desc'=>__('Buy %%title%% on %%sitename%%. %%excerpt%%', 'multipify-seo-boost'),'term_title'=>'%%term%%','term_desc'=>'%%description%%'];}
 static function get(){return wp_parse_args(get_option(self::OPT,[]),self::defaults());}
 static function replace($tpl,$p){$excerpt=has_excerpt($p)?$p->post_excerpt:wp_trim_words(wp_strip_all_tags(str_replace('<',' <',$p->post_content)),28,'');$map=['%%title%%'=>$p->post_title,'%%sitename%%'=>get_bloginfo('name'),'%%sep%%'=>(class_exists('MPSEO_V52_Options')?MPSEO_V52_Options::sep():'–'),'%%excerpt%%'=>$excerpt,'%%date%%'=>get_the_date('', $p),'%%author%%'=>get_the_author_meta('display_name',$p->post_author)];if($p->post_type==='product'&&function_exists('wc_get_product')){$x=wc_get_product($p->ID);if($x){$map['%%price%%']=wp_strip_all_tags($x->get_price_html());$map['%%sku%%']=$x->get_sku();}}return trim(strtr($tpl,$map));}
 /** Modèles de taxonomies : aucune modification des données enregistrées. */
 static function term_replace($template,$term){
  if(!($term instanceof WP_Term))return '';
  $description=wp_strip_all_tags(term_description($term->term_id));
  $map=['%%term%%'=>$term->name,'%%title%%'=>$term->name,'%%description%%'=>$description,'%%excerpt%%'=>$description,'%%sitename%%'=>get_bloginfo('name'),'%%sep%%'=>(class_exists('MPSEO_V52_Options')?MPSEO_V52_Options::sep():'–'),'%%taxonomy%%'=>get_taxonomy($term->taxonomy)->labels->singular_name??$term->taxonomy];
  return trim(strtr((string)$template,$map));
 }
 static function term_value($term,$kind){$options=self::get();return self::term_replace($options['term_'.$kind]??($kind==='title'?'%%term%%':'%%description%%'),$term);}
 static function content_type($p){return in_array($p->post_type,['post','page','product'],true)?$p->post_type:'post';}
 static function key($p,$kind){$type=in_array($p->post_type,['post','page','product'],true)?$p->post_type:'post';return $type.'_'.$kind;}
 static function title($value,$p){if($value)return $value;if(MPSEO_Core::setting('content_'.self::content_type($p).'_templates','1')!=='1')return '';$o=self::get();return self::replace($o[self::key($p,'title')]??'%%title%%',$p);}
 static function desc($value,$p){if($value)return $value;if(MPSEO_Core::setting('content_'.self::content_type($p).'_templates','1')!=='1')return '';$o=self::get();return self::replace($o[self::key($p,'desc')]??'%%excerpt%%',$p);}
 static function save(){
  if(!isset($_POST['mpseo_templates_nonce']) || !is_scalar($_POST['mpseo_templates_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mpseo_templates_nonce'])),'mpseo_templates') || !current_user_can('manage_options'))return;
  $raw=isset($_POST['mpseo_templates']) && is_array($_POST['mpseo_templates']) ? map_deep(wp_unslash($_POST['mpseo_templates']), 'sanitize_text_field') : [];
  $previous=self::get();$out=[];$invalid=false;
  foreach(self::defaults() as $k=>$fallback){
   $value=isset($raw[$k])?$raw[$k]:($previous[$k]??$fallback);
   if(!is_string($value)){$invalid=true;$out[$k]=$previous[$k]??$fallback;continue;}
   $value=trim(sanitize_text_field($value));
   if(mb_strlen($value)>350){$invalid=true;$out[$k]=$previous[$k]??$fallback;continue;}
   $out[$k]=$value;
  }
  update_option(self::OPT,$out,false);
  add_settings_error('mpseo_templates',$invalid?'invalid':'saved',$invalid?__('Some invalid templates were kept in their previous state.', 'multipify-seo-boost'):__('SEO templates saved.', 'multipify-seo-boost'),$invalid?'error':'updated');
 }
 static function page(){
  if(!current_user_can('manage_options')){wp_die(esc_html__('Access denied.', 'multipify-seo-boost'));}
  $o=self::get();
  echo ('<div class="wrap mpseo mpseo-templates-premium mpseo-premium-page"><header class="mpseo-premium-hero"><span class="mpseo-premium-eyebrow">' . esc_html__('TITLES AND DESCRIPTIONS', 'multipify-seo-boost') . '</span><h1>' . esc_html__('Automatic SEO templates', 'multipify-seo-boost') . '</h1><p>' . esc_html__('Define templates for posts, pages and products. Custom values on each item take precedence.', 'multipify-seo-boost') . '</p><div class="mpseo-premium-hero-actions"><a class="button" href="').esc_url(admin_url('admin.php?page=mpseo-settings&section=content')).'">' . esc_html__('SEO by content type', 'multipify-seo-boost') . '</a><a class="button" href="'.esc_url(admin_url('admin.php?page=mpseo-bulk')).'">' . esc_html__('Bulk editor', 'multipify-seo-boost') . '</a></div></header><div class="mpseo-ux-guide"><strong>' . esc_html__('Setup tip', 'multipify-seo-boost') . '</strong><p>' . esc_html__('Start with posts and pages. For products, check the result on one product before applying a template to the whole store.', 'multipify-seo-boost') . '</p></div>';
  settings_errors('mpseo_templates');
  echo ('<div class="mpseo-tpl-info"><strong>' . esc_html__('How it works', 'multipify-seo-boost') . '</strong><p>' . esc_html__('Variables are replaced automatically. The global suffix set in Settings is added separately to the selected types. Avoid adding the site name twice.', 'multipify-seo-boost') . '</p><p><code>%%title%%</code> <code>%%sitename%%</code> <code>%%sep%%</code> <code>%%excerpt%%</code> <code>%%date%%</code> <code>%%author%%</code> <code>%%price%%</code> <code>%%sku%%</code></p></div>');
  echo '<form method="post">';wp_nonce_field('mpseo_templates','mpseo_templates_nonce');
  foreach(['post'=>[__('Posts', 'multipify-seo-boost'),__('Templates applied to blog posts.', 'multipify-seo-boost')],'page'=>[__('Pages', 'multipify-seo-boost'),__('Templates applied to WordPress pages.', 'multipify-seo-boost')],'product'=>[__('WooCommerce products', 'multipify-seo-boost'),__('Templates applied to product pages.', 'multipify-seo-boost')]] as $type=>$details){
   echo '<section class="mpseo-tpl-card"><h2>'.esc_html($details[0]).'</h2><p>'.esc_html($details[1]).'</p>';
   foreach(['title'=>[__('SEO title', 'multipify-seo-boost'),'%%title%% %%sep%% %%sitename%%'],'desc'=>[__('Meta description', 'multipify-seo-boost'),'%%excerpt%%']] as $kind=>$meta){
    $key=$type.'_'.$kind;
    echo '<label class="mpseo-tpl-label" for="mpseo-tpl-'.esc_attr($key).'">'.esc_html($meta[0]).'</label>';
    echo '<textarea id="mpseo-tpl-'.esc_attr($key).'" class="large-text" rows="2" maxlength="350" name="mpseo_templates['.esc_attr($key).']">'.esc_textarea($o[$key]??'').'</textarea>';
   }
   echo '</section>';
  }
  echo ('<section class="mpseo-tpl-card"><h2>' . esc_html__('Categories and taxonomies', 'multipify-seo-boost') . '</h2><p>' . esc_html__('Default values for WooCommerce categories, post categories and other public taxonomies. A category’s custom SEO fields take precedence.', 'multipify-seo-boost') . '</p>');
  foreach(['term_title'=>__('Category meta title', 'multipify-seo-boost'),'term_desc'=>__('Category meta description', 'multipify-seo-boost')] as $key=>$label){echo '<label class="mpseo-tpl-label" for="mpseo-tpl-'.esc_attr($key).'">'.esc_html($label).'</label><textarea id="mpseo-tpl-'.esc_attr($key).'" class="large-text" rows="2" maxlength="350" name="mpseo_templates['.esc_attr($key).']">'.esc_textarea($o[$key]??'').'</textarea>';}
  echo ('<p class="description">' . esc_html__('Variables:', 'multipify-seo-boost') . ' <code>%%term%%</code>, <code>%%description%%</code>, <code>%%taxonomy%%</code>, <code>%%sitename%%</code>, <code>%%sep%%</code>. ' . esc_html__('The global suffix is then applied if categories are selected.', 'multipify-seo-boost') . '</p></section>');
  echo '<div class="mpseo-tpl-save">';submit_button(__('Save templates', 'multipify-seo-boost'),'primary','submit',false);echo ' <a class="button" href="'.esc_url(admin_url('admin.php?page=mpseo-settings')).'">' . esc_html__('Configure the SEO suffix', 'multipify-seo-boost') . '</a></div></form></div>';
  MPSEO_Inline_Assets::style('.mpseo-templates-premium{max-width:1100px}.mpseo-tpl-info,.mpseo-tpl-card{background:#fff;border:1px solid #dce5f0;border-radius:14px;padding:20px 24px;margin:16px 0;box-shadow:0 5px 18px rgba(20,40,80,.035)}.mpseo-tpl-info{background:#f0f6ff;border-color:#c9dcff}.mpseo-tpl-card h2{margin:0 0 5px;font-size:19px;color:#152d4f}.mpseo-tpl-card>p{color:#596b82;margin:0 0 18px}.mpseo-tpl-label{display:block;font-weight:650;margin:15px 0 7px;color:#243e61}.mpseo-tpl-card textarea{max-width:100%;border:1px solid #c7d4e5;border-radius:8px;padding:10px 12px;min-height:62px}.mpseo-tpl-card textarea:focus{border-color:#3775e8;box-shadow:0 0 0 3px rgba(55,117,232,.12)}.mpseo-tpl-save{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:22px 0}@media(max-width:782px){.mpseo-tpl-card,.mpseo-tpl-info{padding:16px}}');
 }
}
