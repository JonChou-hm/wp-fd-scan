<?php
if (!defined('ABSPATH')) exit;
/** Graphe Schema.org unifié: Organization, WebSite, WebPage/contenu et BreadcrumbList. */
class MPSEO_V42_Schema_Graph {
 static function init(){add_action('wp_head',[__CLASS__,'output'],2);add_action('admin_menu',[__CLASS__,'menu']);}
 static function menu(){add_submenu_page('mpseo-dashboard',__('Schema graph', 'multipify-seo-boost'),__('Schema graph', 'multipify-seo-boost'),'manage_options','mpseo-schema-graph',[__CLASS__,'page']);}
 static function id($fragment){return trailingslashit(home_url('/')).'#'.ltrim($fragment,'#');}
 static function organization(){
  $same=array_values(array_filter([MPSEO_Core::setting('facebook'),MPSEO_Core::setting('x'),MPSEO_Core::setting('linkedin'),MPSEO_Core::setting('tiktok')]));
  $o=['@type'=>MPSEO_Core::setting('company_type','Organization')?:'Organization','@id'=>self::id('organization'),'name'=>MPSEO_Core::setting('company_name',get_bloginfo('name')),'url'=>home_url('/')];
  if($same)$o['sameAs']=$same;
  $phone=MPSEO_Core::setting('phone'); if($phone)$o['telephone']=$phone;
  $addr=array_filter(['@type'=>'PostalAddress','streetAddress'=>MPSEO_Core::setting('address'),'addressLocality'=>MPSEO_Core::setting('city'),'postalCode'=>MPSEO_Core::setting('postal'),'addressCountry'=>MPSEO_Core::setting('country')]);
  if(count($addr)>1)$o['address']=$addr;
  // Logo: theme custom logo, then site icon. Google uses it for the knowledge panel.
  $logo_id=(int)get_theme_mod('custom_logo');$logo=$logo_id?wp_get_attachment_image_url($logo_id,'full'):get_site_icon_url(512);
  if($logo){$o['logo']=['@type'=>'ImageObject','@id'=>self::id('logo'),'url'=>$logo];$o['image']=['@id'=>self::id('logo')];}
  elseif(($img=MPSEO_Core::setting('social_default_image'))){$o['image']=$img;}
  // Local business details: coordinates and opening hours ("Mo-Fr 09:00-18:00", one per line).
  if($o['@type']!=='Organization'&&$o['@type']!=='Person'){
   $lat=MPSEO_Core::setting('lat');$lng=MPSEO_Core::setting('lng');
   if(is_numeric($lat)&&is_numeric($lng))$o['geo']=['@type'=>'GeoCoordinates','latitude'=>(float)$lat,'longitude'=>(float)$lng];
   $hours=array_values(array_filter(array_map('trim',preg_split('/[\r\n;]+/',(string)MPSEO_Core::setting('hours')))));
   $valid=array_values(array_filter($hours,function($h){return (bool)preg_match('/^(Mo|Tu|We|Th|Fr|Sa|Su)([,-](Mo|Tu|We|Th|Fr|Sa|Su))*\s+\d{2}:\d{2}-\d{2}:\d{2}$/',$h);}));
   if($valid)$o['openingHours']=$valid;
  }
  return $o;
 }
 static function website(){return ['@type'=>'WebSite','@id'=>self::id('website'),'url'=>home_url('/'),'name'=>get_bloginfo('name'),'publisher'=>['@id'=>self::id('organization')],'potentialAction'=>['@type'=>'SearchAction','target'=>['@type'=>'EntryPoint','urlTemplate'=>home_url('/?s={search_term_string}')],'query-input'=>'required name=search_term_string']];}
 static function crumbs($p){
  $items=[];$pos=1;$items[]=['@type'=>'ListItem','position'=>$pos++,'name'=>get_bloginfo('name'),'item'=>home_url('/')];
  foreach(MPSEO_Core::trail_for_post($p) as $c)$items[]=['@type'=>'ListItem','position'=>$pos++,'name'=>wp_strip_all_tags($c[1]),'item'=>$c[0]];
  return ['@type'=>'BreadcrumbList','@id'=>get_permalink($p).'#breadcrumb','itemListElement'=>$items];
 }
 static function content_node($p){
  $title=apply_filters('mpseo_effective_title',get_post_meta($p->ID,MPSEO_Meta::T,true),$p);if(!$title)$title=get_the_title($p);
  $desc=apply_filters('mpseo_effective_desc',get_post_meta($p->ID,MPSEO_Meta::D,true),$p);$url=get_permalink($p);
  $node=MPSEO_Meta::schema($p,$title,$desc,$url);unset($node['@context']);$node['@id']=$url.'#primary';if(self::feature('website'))$node['isPartOf']=['@id'=>self::id('website')];if(self::feature('breadcrumb'))$node['breadcrumb']=['@id'=>$url.'#breadcrumb'];
  $type=$node['@type']??'';if(in_array($type,['Article','NewsArticle','BlogPosting'],true)){if(self::feature('organization'))$node['publisher']=['@id'=>self::id('organization')];if(self::feature('webpage'))$node['mainEntityOfPage']=['@id'=>$url.'#webpage'];}
  return $node;
 }
 static function webpage_node($p){$url=get_permalink($p);$desc=apply_filters('mpseo_effective_desc',get_post_meta($p->ID,MPSEO_Meta::D,true),$p);$n=['@type'=>'WebPage','@id'=>$url.'#webpage','url'=>$url,'name'=>get_the_title($p),];if(self::feature('website'))$n['isPartOf']=['@id'=>self::id('website')];if(self::feature('breadcrumb'))$n['breadcrumb']=['@id'=>$url.'#breadcrumb'];if($desc)$n['description']=$desc;return $n;}
 static function feature($name){$settings=(array)get_option(MPSEO_Core::SETTINGS,[]);return !isset($settings['schema_'.$name]) || (string)$settings['schema_'.$name]!=='0';}
 static function graph(){
  $g=[];
  if(self::feature('organization'))$g[]=self::organization();
  if(self::feature('website')){$site=self::website();if(!self::feature('search'))unset($site['potentialAction']);if(!self::feature('organization'))unset($site['publisher']);$g[]=$site;}
  if(is_singular()){global $post;if($post instanceof WP_Post){if(self::feature('webpage'))$g[]=self::webpage_node($post);// WooCommerce owns Product JSON-LD on its single-product pages. Do not emit a competing Product node.
   $wc_product=($post->post_type==='product' && function_exists('wc_get_product') && function_exists('is_product') && is_product());
   if(!$wc_product && self::feature('content')){$content=self::content_node($post);if(($content['@type']??'')!=='WebPage'){$g[]=$content;}}if(self::feature('breadcrumb'))$g[]=self::crumbs($post);}}
  if(self::feature('taxonomy') && (is_category()||is_tag()||is_tax())){
   $term=get_queried_object();
   if($term instanceof WP_Term){
    $url=get_term_link($term);
    if(!is_wp_error($url)){
     $allowed=['CollectionPage','WebPage','FAQPage','AboutPage','ItemPage'];
     $type=get_term_meta($term->term_id,MPSEO_Taxonomy_SEO::SCHEMA,true);
     if(!in_array($type,$allowed,true))$type='CollectionPage';
     $desc=get_term_meta($term->term_id,MPSEO_Taxonomy_SEO::DESC,true);
     if(!$desc&&class_exists('MPSEO_Templates'))$desc=MPSEO_Templates::term_value($term,'desc');
     $node=['@type'=>$type,'@id'=>$url.'#webpage','url'=>$url,'name'=>single_term_title('',false),];
     if(self::feature('website'))$node['isPartOf']=['@id'=>self::id('website')];if($desc)$node['description']=$desc;
     $g[]=$node;
    }
   }
  }
  // Author entity is part of the same graph, not a second independent JSON-LD script.
  if(self::feature('author') && is_author() && class_exists('MPSEO_Author_SEO')){
   $author=get_queried_object();
   if($author instanceof WP_User){
    $node=['@type'=>'Person','@id'=>get_author_posts_url($author->ID).'#person','name'=>$author->display_name,'url'=>get_author_posts_url($author->ID)];
    $role=get_user_meta($author->ID,'mpseo_author_role',true);
    $profile=get_user_meta($author->ID,'mpseo_author_url',true);
    $knows=get_user_meta($author->ID,'mpseo_author_knows',true);
    if($role)$node['jobTitle']=$role;
    if($profile && wp_http_validate_url($profile))$node['sameAs']=[$profile];
    if($knows)$node['knowsAbout']=array_values(array_filter(array_map('trim',explode(',',$knows))));
    $g[]=$node;
   }
  }
  return apply_filters('mpseo_schema_graph',$g);
 }
 static function output(){if(is_admin()||is_feed()||is_robots())return;$settings=(array)get_option(MPSEO_Core::SETTINGS,[]);if(isset($settings['schema_graph_enabled']) && (string)$settings['schema_graph_enabled']==='0')return;$g=self::graph();if(!$g)return;MPSEO_Inline_Assets::json_ld(['@context'=>'https://schema.org','@graph'=>$g]);}
 static function page(){
  $org=self::organization();echo ('<div class="wrap mpseo"><h1>' . esc_html__('Schema graph', 'multipify-seo-boost') . '</h1><p><a class="button button-secondary" href="').esc_url(admin_url('admin.php?page=mpseo-settings&section=schema')).'">' . esc_html__('Enable or disable the graph in the settings →', 'multipify-seo-boost') . '</a></p><p>' . esc_html__('Multipify SEO Boost now groups the main entities into a single JSON-LD graph linked by stable identifiers.', 'multipify-seo-boost') . '</p><div class="cards"><div class="card"><b>Organization</b><strong>'.esc_html($org['name']).'</strong></div><div class="card"><b>WebSite</b><strong>'.esc_html(get_bloginfo('name')).'</strong></div><div class="card"><b>' . esc_html__('Breadcrumbs', 'multipify-seo-boost') . '</b><strong>' . esc_html__('Automatic', 'multipify-seo-boost') . '</strong></div></div><div class="card"><h2>' . esc_html__('Generated entities', 'multipify-seo-boost') . '</h2><p><code>Organization</code> → <code>WebSite</code> → <code>WebPage</code> / ' . esc_html__('main content', 'multipify-seo-boost') . ' → <code>BreadcrumbList</code>.</p><p>' . esc_html__('Posts reference the organization as publisher. Pages and content use', 'multipify-seo-boost') . ' <code>@id</code> ' . esc_html__('stable identifiers to avoid duplicating the same entities.', 'multipify-seo-boost') . '</p><p><a class="button" target="_blank" rel="noopener" href="https://search.google.com/test/rich-results">Google Rich Results Test ↗</a> <a class="button" target="_blank" rel="noopener" href="https://validator.schema.org/">Schema.org Validator ↗</a></p></div></div>';
 }
}
