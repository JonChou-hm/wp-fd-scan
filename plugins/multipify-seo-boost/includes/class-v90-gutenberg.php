<?php
if (!defined('ABSPATH')) exit;
/**
 * V90 — deeper block editor (Gutenberg) integration.
 * - Sidebar: content analysis (words, reading time, outline, images without alt text, links, keyword placement),
 *   internal link suggestions inserted in one click, AI title/description (SEO AI plan).
 * - Every block: "Hide from Google snippets" (data-nosnippet); blocks with links: nofollow / sponsored / ugc.
 * - New blocks: Key takeaways, Pros & cons, Related content (internal links), Reading time.
 */
final class MPSEO_V90_Gutenberg {
 static function init(){
  add_action('enqueue_block_editor_assets',[__CLASS__,'editor_assets'],5);
  add_action('init',[__CLASS__,'register_blocks'],21);
  add_filter('register_block_type_args',[__CLASS__,'block_args'],10,2);
  add_filter('render_block',[__CLASS__,'render_block'],10,2);
  add_action('save_post',[__CLASS__,'flush_related'],20);
  add_action('enqueue_block_assets',[__CLASS__,'canvas_css']);
 }
 /** Inside the editor canvas: blocks hidden from snippets get a dashed outline. */
 static function canvas_css(){
  if(!is_admin())return;
  wp_register_style('mpseo-canvas-v90',false,[],MPSEO_VERSION);wp_enqueue_style('mpseo-canvas-v90');
  wp_add_inline_style('mpseo-canvas-v90','.mpseo-is-nosnippet{outline:2px dashed rgba(234,88,12,.55)!important;outline-offset:4px;border-radius:2px}');
 }

 /* ---------------- Editor tools ---------------- */
 static function editor_assets(){
  $screen=function_exists('get_current_screen')?get_current_screen():null;
  if(!$screen||empty($screen->post_type)||$screen->post_type==='attachment'||!is_post_type_viewable($screen->post_type))return;
  if(!current_user_can('edit_posts'))return;
  $deps=['wp-plugins','wp-element','wp-data','wp-components','wp-blocks','wp-hooks','wp-compose','wp-block-editor','wp-dom-ready'];
  if(wp_script_is('wp-edit-post','registered'))$deps[]='wp-edit-post';
  if(wp_script_is('wp-editor','registered'))$deps[]='wp-editor';
  wp_enqueue_script('mpseo-gutenberg-v90',plugins_url('assets/gutenberg-v90.js',MPSEO_FILE),$deps,MPSEO_VERSION,true);
  wp_enqueue_style('mpseo-gutenberg-v90',plugins_url('assets/gutenberg-v90.css',MPSEO_FILE),[],MPSEO_VERSION);
  wp_localize_script('mpseo-gutenberg-v90','MPSEOG',[
   'ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('mpseo'),'home'=>home_url('/'),
   
   'l'=>self::labels(),
  ]);
 }
 static function labels(){
  return [
   'analysis'=>__('Content analysis','multipify-seo-boost'),'words'=>__('Words','multipify-seo-boost'),'reading'=>__('Reading time','multipify-seo-boost'),
   /* translators: %d: minutes. */
   'min'=>__('%d min','multipify-seo-boost'),'headings'=>__('Headings','multipify-seo-boost'),'images'=>__('Images','multipify-seo-boost'),
   'linksIn'=>__('Internal links','multipify-seo-boost'),'linksOut'=>__('External links','multipify-seo-boost'),
   'show'=>__('Show','multipify-seo-boost'),'noIssue'=>__('No problem detected in the content.','multipify-seo-boost'),
   'outline'=>__('Heading outline','multipify-seo-boost'),'noHeadings'=>__('No heading yet. Structure long content with H2 and H3 headings.','multipify-seo-boost'),
   'h1'=>__('H1 heading in the content: the page title is already the H1, use H2.','multipify-seo-boost'),
   /* translators: 1: previous heading level, 2: current heading level. */
   'skip'=>__('Level skipped: H%1$d followed by H%2$d.','multipify-seo-boost'),
   'emptyHeading'=>__('Empty heading.','multipify-seo-boost'),
   'alt'=>__('Images without alternative text','multipify-seo-boost'),'altHelp'=>__('Describe each image in a few words: it helps Google Images and accessibility.','multipify-seo-boost'),
   'altPlaceholder'=>__('Describe the image…','multipify-seo-boost'),'save'=>__('Save','multipify-seo-boost'),'useKeyword'=>__('Use the keyword','multipify-seo-boost'),
   'allAlt'=>__('All images have an alternative text.','multipify-seo-boost'),
   /* translators: %d: number of words. */
   'longPara'=>__('Long paragraph (%d words): split it to make reading easier.','multipify-seo-boost'),
   /* translators: %d: average number of words per sentence. */
   'longSentences'=>__('Long sentences (%d words on average): aim for fewer than 20.','multipify-seo-boost'),
   'short'=>__('Short content: under 300 words, the page has little chance to rank.','multipify-seo-boost'),
   'noInternal'=>__('No internal link: link to at least one other page of your site.','multipify-seo-boost'),
   /* translators: %s: link text. */
   'vague'=>__('Vague link text “%s”: describe the destination instead.','multipify-seo-boost'),
   'kwFirst'=>__('The focus keyword is not in the first paragraph.','multipify-seo-boost'),
   'kwHeading'=>__('The focus keyword is in no H2 or H3 heading.','multipify-seo-boost'),
   'kwSlug'=>__('The focus keyword is not in the URL.','multipify-seo-boost'),
   /* translators: %s: keyword density, e.g. 3.1%. */
   'kwDense'=>__('Keyword used very often (%s): write more naturally.','multipify-seo-boost'),
   /* translators: %s: keyword density, e.g. 0.2%. */
   'kwRare'=>__('Keyword rarely used (%s).','multipify-seo-boost'),
   'links'=>__('Internal link suggestions','multipify-seo-boost'),'linksHelp'=>__('Pages of your site related to this content. Save the draft first for better suggestions.','multipify-seo-boost'),
   'find'=>__('Find links','multipify-seo-boost'),'searching'=>__('Searching…','multipify-seo-boost'),'none'=>__('No suggestion found.','multipify-seo-boost'),
   'insert'=>__('Insert','multipify-seo-boost'),'copy'=>__('Copy the URL','multipify-seo-boost'),'copied'=>__('Copied','multipify-seo-boost'),
   'readAlso'=>__('Read also:','multipify-seo-boost'),'inserted'=>__('Link inserted after the selected block.','multipify-seo-boost'),
   'pillar'=>__('Cornerstone','multipify-seo-boost'),
   'ai'=>__('AI writing','multipify-seo-boost'),'aiHelp'=>__('Suggests a keyword, an SEO title and a meta description from the current content.','multipify-seo-boost'),
   'aiGo'=>__('Suggest with AI','multipify-seo-boost'),'aiWorking'=>__('Writing…','multipify-seo-boost'),'apply'=>__('Apply','multipify-seo-boost'),
   'keyword'=>__('Focus keyword','multipify-seo-boost'),'title'=>__('SEO title','multipify-seo-boost'),'description'=>__('Meta description','multipify-seo-boost'),
   'applyAll'=>__('Apply all','multipify-seo-boost'),'error'=>__('The request failed. Try again.','multipify-seo-boost'),
   'blockSeo'=>__('Multipify SEO','multipify-seo-boost'),
   'nosnippet'=>__('Hide from Google snippets','multipify-seo-boost'),'nosnippetHelp'=>__('Adds data-nosnippet: Google will not quote this block in its results (the page stays indexed).','multipify-seo-boost'),
   'blockLinks'=>__('Links in this block','multipify-seo-boost'),'nofollow'=>'nofollow','sponsored'=>__('sponsored (paid)','multipify-seo-boost'),'ugc'=>__('ugc (user content)','multipify-seo-boost'),
  ];
 }

 /* ---------------- data-nosnippet on every block ---------------- */
 static function block_args($args,$name){
  if(!is_array($args))return $args;
  $args['attributes']=isset($args['attributes'])&&is_array($args['attributes'])?$args['attributes']:[];
  if(!isset($args['attributes']['sspNoSnippet']))$args['attributes']['sspNoSnippet']=['type'=>'boolean','default'=>false];
  return $args;
 }
 static function render_block($html,$block){
  if(empty($block['attrs']['sspNoSnippet'])||!is_string($html)||trim($html)==='')return $html;
  if(class_exists('WP_HTML_Tag_Processor')){
   $p=new WP_HTML_Tag_Processor($html);
   if($p->next_tag()){$p->set_attribute('data-nosnippet',true);return $p->get_updated_html();}
  }
  return '<div data-nosnippet>'.$html.'</div>';
 }

 /* ---------------- Blocks ---------------- */
 static function register_blocks(){
  if(!function_exists('register_block_type')||(class_exists('MPSEO_V53_Blocks')&&!MPSEO_V53_Blocks::enabled()))return;
  wp_register_script('mpseo-blocks-v90',plugins_url('assets/blocks-v90.js',MPSEO_FILE),['wp-blocks','wp-element','wp-components','wp-block-editor','wp-server-side-render'],MPSEO_VERSION,true);
  wp_localize_script('mpseo-blocks-v90','MPSEOBlocks90',['l'=>[
   'takeaways'=>__('Key takeaways (Multipify)','multipify-seo-boost'),'takeawaysDesc'=>__('A summary box with the main points: readers and AI engines find the essentials at once.','multipify-seo-boost'),
   'takeawaysTitle'=>__('Key takeaways','multipify-seo-boost'),'point'=>__('Point','multipify-seo-boost'),'addPoint'=>__('Add a point','multipify-seo-boost'),
   'proscons'=>__('Pros & cons (Multipify)','multipify-seo-boost'),'prosconsDesc'=>__('Two columns of advantages and drawbacks, ideal for reviews and comparisons.','multipify-seo-boost'),
   'pros'=>__('Pros','multipify-seo-boost'),'cons'=>__('Cons','multipify-seo-boost'),'addPro'=>__('Add a pro','multipify-seo-boost'),'addCon'=>__('Add a con','multipify-seo-boost'),
   'related'=>__('Related content (Multipify)','multipify-seo-boost'),'relatedDesc'=>__('Automatic links to the most related pages of your site (internal linking).','multipify-seo-boost'),
   'relatedTitle'=>__('Read also','multipify-seo-boost'),'count'=>__('Number of links','multipify-seo-boost'),
   'reading'=>__('Reading time (Multipify)','multipify-seo-boost'),'readingDesc'=>__('Estimated reading time of the content.','multipify-seo-boost'),
   'title'=>__('Title','multipify-seo-boost'),'remove'=>__('Remove','multipify-seo-boost'),'settings'=>__('Settings','multipify-seo-boost'),
  ]]);
  wp_register_style('mpseo-blocks-v90',false,[],MPSEO_VERSION);
  wp_add_inline_style('mpseo-blocks-v90',self::css());
  $common=['editor_script'=>'mpseo-blocks-v90','style'=>'mpseo-blocks-v90','category'=>'multipify-seo','supports'=>['html'=>false,'align'=>['wide','full']]];
  register_block_type('multipify/takeaways',$common+['render_callback'=>[__CLASS__,'render_takeaways'],'attributes'=>['title'=>['type'=>'string','default'=>''],'items'=>['type'=>'array','default'=>[]]]]);
  register_block_type('multipify/proscons',$common+['render_callback'=>[__CLASS__,'render_proscons'],'attributes'=>['pros'=>['type'=>'array','default'=>[]],'cons'=>['type'=>'array','default'=>[]],'prosTitle'=>['type'=>'string','default'=>''],'consTitle'=>['type'=>'string','default'=>'']]]);
  register_block_type('multipify/related',$common+['render_callback'=>[__CLASS__,'render_related'],'attributes'=>['title'=>['type'=>'string','default'=>''],'count'=>['type'=>'number','default'=>3]]]);
  register_block_type('multipify/readingtime',$common+['render_callback'=>[__CLASS__,'render_reading']]);
 }
 static function css(){
  return '.mpseo-takeaways{margin:1.6em 0;padding:1.1em 1.3em;border:1px solid rgba(99,102,241,.25);border-left:4px solid #6366f1;border-radius:12px;background:rgba(99,102,241,.06)}'
  .'.mpseo-takeaways-title{margin:0 0 .5em;font-weight:700}.mpseo-takeaways ul{margin:0;padding-left:1.2em}.mpseo-takeaways li{margin:.3em 0}'
  .'.mpseo-proscons{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1em;margin:1.6em 0}'
  .'.mpseo-proscons>div{padding:1em 1.2em;border-radius:12px;border:1px solid rgba(0,0,0,.1)}.mpseo-proscons .mpseo-pros{background:rgba(16,185,129,.07);border-color:rgba(16,185,129,.3)}.mpseo-proscons .mpseo-cons{background:rgba(239,68,68,.06);border-color:rgba(239,68,68,.28)}'
  .'.mpseo-proscons p{margin:0 0 .5em;font-weight:700}.mpseo-proscons ul{list-style:none;margin:0;padding:0}.mpseo-proscons li{position:relative;margin:.35em 0;padding-left:1.5em}'
  .'.mpseo-pros li:before{content:"+";position:absolute;left:0;font-weight:800;color:#059669}.mpseo-cons li:before{content:"\2212";position:absolute;left:0;font-weight:800;color:#dc2626}'
  .'.mpseo-related{margin:1.6em 0;padding:1em 1.2em;border-radius:12px;border:1px solid rgba(0,0,0,.1)}.mpseo-related p{margin:0 0 .5em;font-weight:700}.mpseo-related ul{margin:0;padding-left:1.2em}.mpseo-related li{margin:.3em 0}'
  .'.mpseo-reading-time{display:flex;align-items:center;gap:.4em;margin:0 0 1em;font-size:.9em;opacity:.8}';
 }
 /** Block wrapper attributes (theme layout, alignment, anchor), with a fallback for old WordPress versions. */
 static function wrap($class,$extra=''){
  return function_exists('get_block_wrapper_attributes')?get_block_wrapper_attributes(['class'=>$class]).($extra!==''?' '.$extra:''):'class="'.esc_attr($class).'"'.($extra!==''?' '.$extra:'');
 }
 static function strings($list){$out=[];foreach((array)$list as $v){$v=trim(wp_strip_all_tags(is_scalar($v)?(string)$v:''));if($v!=='')$out[]=$v;}return $out;}
 static function render_takeaways(...$args){return wp_kses_post((string)self::render_takeaways_html(...$args));}
 static function render_takeaways_html($a){
  $items=self::strings($a['items']??[]);if(!$items)return '';
  $title=trim((string)($a['title']??''))?:__('Key takeaways','multipify-seo-boost');
  $o='<aside '.self::wrap('mpseo-takeaways').'><p class="mpseo-takeaways-title">'.esc_html($title).'</p><ul>';
  foreach($items as $i)$o.='<li>'.esc_html($i).'</li>';
  return $o.'</ul></aside>';
 }
 static function render_proscons(...$args){return wp_kses_post((string)self::render_proscons_html(...$args));}
 static function render_proscons_html($a){
  $pros=self::strings($a['pros']??[]);$cons=self::strings($a['cons']??[]);if(!$pros&&!$cons)return '';
  $col=function($cls,$title,$items){if(!$items)return '';$o='<div class="'.esc_attr($cls).'"><p>'.esc_html($title).'</p><ul>';foreach($items as $i)$o.='<li>'.esc_html($i).'</li>';return $o.'</ul></div>';};
  return '<div '.self::wrap('mpseo-proscons').'>'.$col('mpseo-pros',trim((string)($a['prosTitle']??''))?:__('Pros','multipify-seo-boost'),$pros).$col('mpseo-cons',trim((string)($a['consTitle']??''))?:__('Cons','multipify-seo-boost'),$cons).'</div>';
 }
 /** Related content: the internal-link engine, cached 12 hours per page. */
 static function related_ids($post,$count){
  $key='mpseo_related_'.$post->ID.'_'.$count;$ids=get_transient($key);
  if(!is_array($ids)){
   $ids=[];
   if(class_exists('MPSEO_Link_Assistant')){
    $pool=get_posts(['post_type'=>MPSEO_Link_Assistant::types(),'post_status'=>'publish','numberposts'=>60,'orderby'=>'modified','order'=>'DESC','no_found_rows'=>true]);
    foreach(MPSEO_Link_Assistant::suggestions($post,$pool,$count) as $r)$ids[]=(int)$r['id'];
   }
   if(count($ids)<$count){
    $cats=wp_get_post_categories($post->ID);
    $more=get_posts(['post_type'=>$post->post_type,'post_status'=>'publish','numberposts'=>$count*2,'fields'=>'ids','no_found_rows'=>true,'post__not_in'=>array_merge([$post->ID],$ids),'category__in'=>$cats?:[],'orderby'=>'date','order'=>'DESC']); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- small exclusion list, result cached.
    foreach($more as $id){if(count($ids)>=$count)break;$ids[]=(int)$id;}
   }
   set_transient($key,$ids,12*HOUR_IN_SECONDS);
  }
  return $ids;
 }
 static function flush_related($id){foreach([2,3,4,5,6,8,10] as $n)delete_transient('mpseo_related_'.$id.'_'.$n);}
 static function render_related(...$args){return wp_kses_post((string)self::render_related_html(...$args));}
 static function render_related_html($a){
  $post=get_post();if(!$post)return '';
  $count=max(2,min(10,(int)($a['count']??3)));$ids=self::related_ids($post,$count);if(!$ids)return '';
  $title=trim((string)($a['title']??''))?:__('Read also','multipify-seo-boost');
  $o='<nav '.self::wrap('mpseo-related','aria-label="'.esc_attr($title).'"').'><p>'.esc_html($title).'</p><ul>';
  foreach($ids as $id){if(get_post_status($id)!=='publish')continue;$o.='<li><a href="'.esc_url(get_permalink($id)).'">'.esc_html(get_the_title($id)).'</a></li>';}
  return $o.'</ul></nav>';
 }
 static function render_reading(...$args){return wp_kses_post((string)self::render_reading_html(...$args));}
 static function render_reading_html(){
  $post=get_post();if(!$post)return '';
  $words=preg_match_all('/[\p{L}\p{N}]+/u',wp_strip_all_tags(strip_shortcodes($post->post_content)));
  $min=max(1,(int)ceil($words/220));
  /* translators: %d: number of minutes. */
  return '<p '.self::wrap('mpseo-reading-time').'><span aria-hidden="true">&#9201;</span> '.esc_html(sprintf(__('%d min read','multipify-seo-boost'),$min)).'</p>';
 }
}
MPSEO_V90_Gutenberg::init();
