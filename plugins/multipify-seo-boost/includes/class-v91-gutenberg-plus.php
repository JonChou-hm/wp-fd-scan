<?php
if (!defined('ABSPATH')) exit;
/**
 * V91 — more block editor tools.
 * Sidebar: readability, secondary keywords, structure tools (heading anchors, FAQ from questions, table of contents),
 * media check, social preview, broken link check.
 * Blocks: Author box (E-E-A-T), Last updated, Review box (Review structured data). Block patterns.
 */
final class MPSEO_V91_Gutenberg_Plus {
 const SKW='_mpseo_secondary_kw';
 static function init(){
  add_action('init',[__CLASS__,'register_meta'],20);
  add_action('init',[__CLASS__,'register_blocks'],22);
  add_action('init',[__CLASS__,'patterns'],23);
  add_action('enqueue_block_editor_assets',[__CLASS__,'editor_assets'],6);
  add_action('wp_ajax_mpseo_g_check_links',[__CLASS__,'check_links']);
  add_filter('mpseo_schema_graph',[__CLASS__,'schema'],21);
 }
 static function register_meta(){
  foreach(get_post_types(['public'=>true]) as $t){
   if($t==='attachment')continue;
   register_post_meta($t,self::SKW,['type'=>'string','single'=>true,'default'=>'','show_in_rest'=>true,
    'sanitize_callback'=>function($v){$list=array_slice(array_filter(array_map('trim',explode(',',sanitize_text_field((string)$v)))),0,5);return implode(', ',$list);},
    'auth_callback'=>function($allowed,$key,$post_id){return current_user_can('edit_post',$post_id);}]);
  }
 }
 static function editor_assets(){
  if(!wp_script_is('mpseo-gutenberg-v90','enqueued'))return;
  wp_enqueue_script('mpseo-gutenberg-v91',plugins_url('assets/gutenberg-v91.js',MPSEO_FILE),['mpseo-gutenberg-v90','wp-core-data'],MPSEO_VERSION,true);
  wp_localize_script('mpseo-gutenberg-v91','MPSEOG91',['lang'=>strtolower(substr((string)get_locale(),0,2)),'site'=>get_bloginfo('name'),'l'=>self::labels()]);
 }
 static function labels(){
  return [
   'readability'=>__('Readability','multipify-seo-boost'),'easy'=>__('Easy to read','multipify-seo-boost'),'medium'=>__('Fairly easy to read','multipify-seo-boost'),'hard'=>__('Difficult to read','multipify-seo-boost'),
   'readHelp'=>__('Score from 0 (very hard) to 100 (very easy), adapted to the language of the site.','multipify-seo-boost'),
   'transitions'=>__('Transition words','multipify-seo-boost'),'passive'=>__('Passive voice','multipify-seo-boost'),'sentenceLen'=>__('Average sentence','multipify-seo-boost'),
   /* translators: %d: number of words. */
   'wordsN'=>__('%d words','multipify-seo-boost'),
   'tipTransitions'=>__('Use more transition words (however, then, for example…) to link your ideas.','multipify-seo-boost'),
   'tipPassive'=>__('Many passive sentences: prefer the active voice.','multipify-seo-boost'),
   'tipLong'=>__('Shorten your sentences: aim for 20 words or fewer.','multipify-seo-boost'),
   'tipRepeat'=>__('Several sentences in a row start with the same word: vary the beginnings.','multipify-seo-boost'),
   'tipGood'=>__('Pleasant text to read. Keep it up!','multipify-seo-boost'),
   'secondary'=>__('Secondary keywords','multipify-seo-boost'),'secondaryHelp'=>__('Up to 5 related phrases, separated by commas. Each one is checked in the content and headings.','multipify-seo-boost'),
   'secondaryPh'=>__('e.g. lace dress, boho wedding','multipify-seo-boost'),
   /* translators: %d: number of occurrences. */
   'times'=>__('%d time(s)','multipify-seo-boost'),'inHeading'=>__('in a heading','multipify-seo-boost'),'notFound'=>__('not used yet','multipify-seo-boost'),
   'structure'=>__('Structure tools','multipify-seo-boost'),
   /* translators: %d: number of headings. */
   'anchors'=>__('Add an anchor to %d heading(s)','multipify-seo-boost'),'anchorsHelp'=>__('Anchors allow links to a section and help Google show “Jump to” links.','multipify-seo-boost'),
   'anchorsDone'=>__('All headings have an anchor.','multipify-seo-boost'),
   /* translators: %d: number of questions. */
   'faq'=>__('Turn %d question(s) into an FAQ block','multipify-seo-boost'),'faqHelp'=>__('Headings ending with “?” and their answer become an FAQ block with FAQPage structured data.','multipify-seo-boost'),
   'faqNone'=>__('No question heading (ending with “?”) followed by an answer.','multipify-seo-boost'),
   'toc'=>__('Add a table of contents','multipify-seo-boost'),'tocHelp'=>__('Recommended from 3 H2 headings.','multipify-seo-boost'),'tocDone'=>__('The content has a table of contents.','multipify-seo-boost'),
   'done'=>__('Done.','multipify-seo-boost'),
   'media'=>__('Media check','multipify-seo-boost'),'noFeatured'=>__('No featured image: it is used by Google Discover and social networks.','multipify-seo-boost'),
   'featuredAlt'=>__('The featured image has no alternative text.','multipify-seo-boost'),
   /* translators: %s: file name. */
   'badName'=>__('Non-descriptive file name: %s','multipify-seo-boost'),
   /* translators: 1: file name, 2: file size. */
   'heavy'=>__('Heavy image (%2$s): %1$s — compress it or use WebP.','multipify-seo-boost'),
   /* translators: %s: file name. */
   'external'=>__('Image hosted on another site: %s','multipify-seo-boost'),
   'mediaOk'=>__('Images are well optimized.','multipify-seo-boost'),
   'social'=>__('Social preview','multipify-seo-boost'),'facebook'=>'Facebook','x'=>'X','noImage'=>__('No image: add a featured image or a social image.','multipify-seo-boost'),
   'socialHelp'=>__('Uses the social fields of the Multipify box, otherwise the SEO title, the description and the featured image.','multipify-seo-boost'),
   'broken'=>__('Broken links','multipify-seo-boost'),'brokenHelp'=>__('Checks every link of the content (up to 60). External sites can be slow to answer.','multipify-seo-boost'),
   'check'=>__('Check the links','multipify-seo-boost'),'checking'=>__('Checking…','multipify-seo-boost'),
   /* translators: %d: number of links. */
   'linksOk'=>__('%d link(s) checked: all work.','multipify-seo-boost'),
   'unreachable'=>__('unreachable','multipify-seo-boost'),'show'=>__('Show','multipify-seo-boost'),'noLinks'=>__('No link in the content.','multipify-seo-boost'),
   'error'=>__('The request failed. Try again.','multipify-seo-boost'),
  ];
 }

 /* ---------- Broken link check ---------- */
 static function check_links(){
  check_ajax_referer('mpseo','nonce');
  if(!current_user_can('edit_posts'))wp_send_json_error(__('Access denied','multipify-seo-boost'),403);
  $rl=class_exists('MPSEO_V52_Security')?MPSEO_V52_Security::throttle('link_check',30,60):true;
  if(is_wp_error($rl))wp_send_json_error($rl->get_error_message());
  $raw=isset($_POST['urls'])&&is_string($_POST['urls'])?json_decode(wp_unslash($_POST['urls']),true):[]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded then each URL is validated below.
  $out=[];
  foreach(array_slice(is_array($raw)?$raw:[],0,15) as $u){
   $url=esc_url_raw(is_string($u)?trim($u):'',['http','https']);if($url==='')continue;
   $key='mpseo_lc_'.md5($url);$code=get_transient($key);
   if($code===false){
    $r=wp_safe_remote_head($url,['timeout'=>5,'redirection'=>4,'user-agent'=>'Mozilla/5.0 (compatible; MultipifySEO link check)']);
    $code=is_wp_error($r)?0:(int)wp_remote_retrieve_response_code($r);
    if(in_array($code,[403,405,501],true)||$code===0){$g=wp_safe_remote_get($url,['timeout'=>6,'redirection'=>4,'limit_response_size'=>2048,'user-agent'=>'Mozilla/5.0 (compatible; MultipifySEO link check)']);if(!is_wp_error($g))$code=(int)wp_remote_retrieve_response_code($g);}
    set_transient($key,$code,$code>=200&&$code<400?DAY_IN_SECONDS:HOUR_IN_SECONDS);
   }
   $out[]=['url'=>$url,'code'=>(int)$code];
  }
  wp_send_json_success($out);
 }

 /* ---------- Blocks ---------- */
 static function register_blocks(){
  if(!function_exists('register_block_type')||(class_exists('MPSEO_V53_Blocks')&&!MPSEO_V53_Blocks::enabled()))return;
  wp_register_script('mpseo-blocks-v91',plugins_url('assets/blocks-v91.js',MPSEO_FILE),['wp-blocks','wp-element','wp-components','wp-block-editor','wp-server-side-render','wp-data'],MPSEO_VERSION,true);
  wp_localize_script('mpseo-blocks-v91','MPSEOBlocks91',['types'=>self::review_types(),'l'=>[
   'author'=>__('Author box (Multipify)','multipify-seo-boost'),'authorDesc'=>__('Photo, role, biography and profiles of the author: strengthens expertise and trust (E-E-A-T).','multipify-seo-boost'),
   'social'=>__('Show the profiles','multipify-seo-boost'),'title'=>__('Title','multipify-seo-boost'),'aboutAuthor'=>__('About the author','multipify-seo-boost'),
   'updated'=>__('Last updated (Multipify)','multipify-seo-boost'),'updatedDesc'=>__('Date of the last update of the content: reassures readers and search engines.','multipify-seo-boost'),
   'prefix'=>__('Text before the date','multipify-seo-boost'),'updatedOn'=>__('Updated on','multipify-seo-boost'),
   'review'=>__('Review box (Multipify)','multipify-seo-boost'),'reviewDesc'=>__('Score, summary and verdict of a test, published as Review structured data (stars in Google).','multipify-seo-boost'),
   'item'=>__('Reviewed item','multipify-seo-boost'),'itemType'=>__('Type of item','multipify-seo-boost'),'rating'=>__('Rating (out of 5)','multipify-seo-boost'),
   'summary'=>__('Verdict','multipify-seo-boost'),'summaryPh'=>__('Your verdict in two or three sentences…','multipify-seo-boost'),'settings'=>__('Settings','multipify-seo-boost'),
   'reviewNote'=>__('Only review a product, a book, a film… that you really tested. Reviews of your own business are not eligible for stars.','multipify-seo-boost'),
  ]]);
  $common=['editor_script'=>'mpseo-blocks-v91','style'=>'mpseo-blocks-v90','category'=>'multipify-seo','supports'=>['html'=>false,'align'=>['wide','full']]];
  register_block_type('multipify/author',$common+['render_callback'=>[__CLASS__,'render_author'],'attributes'=>['title'=>['type'=>'string','default'=>''],'social'=>['type'=>'boolean','default'=>true]]]);
  register_block_type('multipify/updated',$common+['render_callback'=>[__CLASS__,'render_updated'],'attributes'=>['prefix'=>['type'=>'string','default'=>'']]]);
  register_block_type('multipify/review',$common+['render_callback'=>[__CLASS__,'render_review'],'attributes'=>['item'=>['type'=>'string','default'=>''],'itemType'=>['type'=>'string','default'=>'Product'],'rating'=>['type'=>'number','default'=>4],'summary'=>['type'=>'string','default'=>'']]]);
  if(wp_style_is('mpseo-blocks-v90','registered'))wp_add_inline_style('mpseo-blocks-v90',self::css());
 }
 static function review_types(){
  return ['Product'=>__('Product','multipify-seo-boost'),'Book'=>__('Book','multipify-seo-boost'),'Movie'=>__('Film','multipify-seo-boost'),'SoftwareApplication'=>__('Software / app','multipify-seo-boost'),
   'Game'=>__('Game','multipify-seo-boost'),'Course'=>__('Course / training','multipify-seo-boost'),'Event'=>__('Event','multipify-seo-boost'),'LocalBusiness'=>__('Place / shop (not your own)','multipify-seo-boost')];
 }
 static function css(){
  return '.mpseo-author{display:flex;gap:1em;align-items:flex-start;margin:1.6em 0;padding:1.1em 1.2em;border:1px solid rgba(0,0,0,.1);border-radius:14px}'
  .'.mpseo-author img{width:72px;height:72px;border-radius:50%;flex:none;object-fit:cover}.mpseo-author-name{margin:0;font-weight:700}.mpseo-author-role{margin:.1em 0 .5em;opacity:.75;font-size:.92em}'
  .'.mpseo-author-bio{margin:0 0 .5em}.mpseo-author-links{display:flex;flex-wrap:wrap;gap:.4em .9em;margin:0;padding:0;list-style:none;font-size:.9em}.mpseo-author-kicker{margin:0 0 .3em;font-size:.8em;text-transform:uppercase;letter-spacing:.06em;opacity:.65}'
  .'.mpseo-updated{margin:0 0 1em;font-size:.9em;opacity:.8}'
  .'.mpseo-review{margin:1.6em 0;padding:1.2em 1.3em;border-radius:14px;border:1px solid rgba(0,0,0,.12)}.mpseo-review-head{display:flex;justify-content:space-between;align-items:center;gap:1em;flex-wrap:wrap}'
  .'.mpseo-review-item{margin:0;font-weight:700;font-size:1.1em}.mpseo-review-score{display:flex;align-items:center;gap:.5em;font-weight:700}'
  .'.mpseo-stars{position:relative;display:inline-block;font-size:1.2em;line-height:1;letter-spacing:2px;color:rgba(0,0,0,.18)}.mpseo-stars span{position:absolute;inset:0 auto 0 0;overflow:hidden;white-space:nowrap;color:#f5a623}'
  .'.mpseo-review-summary{margin:.8em 0 0}';
 }
 static function render_author(...$args){return wp_kses_post((string)self::render_author_html(...$args));}
 static function render_author_html($a){
  $post=get_post();if(!$post)return '';
  $u=get_userdata((int)$post->post_author);if(!$u)return '';
  $role=(string)get_user_meta($u->ID,'mpseo_author_role',true);$bio=(string)get_the_author_meta('description',$u->ID);
  $title=trim((string)($a['title']??''))?:__('About the author','multipify-seo-boost');
  $links=[];
  if(!empty($a['social'])){
   $names=['user_url'=>__('Website','multipify-seo-boost'),'mpseo_author_url'=>__('Profile','multipify-seo-boost'),'mpseo_linkedin'=>'LinkedIn','mpseo_x'=>'X','mpseo_facebook'=>'Facebook','mpseo_instagram'=>'Instagram','mpseo_youtube'=>'YouTube'];
   foreach($names as $k=>$n){$v=$k==='user_url'?$u->user_url:(string)get_user_meta($u->ID,$k,true);if($v&&preg_match('#^https?://#i',$v)&&filter_var($v,FILTER_VALIDATE_URL))$links[$v]=$n;}
  }
  $o='<aside '.MPSEO_V90_Gutenberg::wrap('mpseo-author').'>'.self::avatar_img($u).'<div><p class="mpseo-author-kicker">'.esc_html($title).'</p>';
  $o.='<p class="mpseo-author-name"><a href="'.esc_url(get_author_posts_url($u->ID)).'" rel="author">'.esc_html($u->display_name).'</a></p>';
  if($role!=='')$o.='<p class="mpseo-author-role">'.esc_html($role).'</p>';
  if($bio!=='')$o.='<p class="mpseo-author-bio">'.esc_html($bio).'</p>';
  if($links){$o.='<ul class="mpseo-author-links">';foreach($links as $url=>$n)$o.='<li><a href="'.esc_url($url).'" rel="me noopener" target="_blank">'.esc_html($n).'</a></li>';$o.='</ul>';}
  return $o.'</div></aside>';
 }
 static function render_updated(...$args){return wp_kses_post((string)self::render_updated_html(...$args));}
 static function avatar_img($u){
  $src=get_avatar_url($u->ID,['size'=>144]);
  if(!$src)return '';
  return '<img class="avatar avatar-144 photo" src="'.esc_url($src).'" alt="'.esc_attr($u->display_name).'" width="144" height="144" loading="lazy" decoding="async">';
 }
 static function render_updated_html($a){
  $post=get_post();if(!$post)return '';
  $prefix=trim((string)($a['prefix']??''))?:__('Updated on','multipify-seo-boost');
  return '<p '.MPSEO_V90_Gutenberg::wrap('mpseo-updated').'>'.esc_html($prefix).' <time datetime="'.esc_attr(get_post_modified_time('c',true,$post)).'">'.esc_html(get_the_modified_date('',$post)).'</time></p>';
 }
 static function clean_review($a){
  $rating=max(1,min(5,round((float)($a['rating']??0)*2)/2));
  $type=(string)($a['itemType']??'Product');if(!isset(self::review_types()[$type]))$type='Product';
  return ['item'=>trim(wp_strip_all_tags((string)($a['item']??''))),'type'=>$type,'rating'=>$rating,'summary'=>trim(wp_strip_all_tags((string)($a['summary']??'')))];
 }
 static function render_review(...$args){return wp_kses_post((string)self::render_review_html(...$args));}
 static function render_review_html($a){
  $r=self::clean_review($a);if($r['item']==='')return '';
  $pct=$r['rating']/5*100;
  /* translators: %s: rating, e.g. 4.5. */
  $label=sprintf(__('Rated %s out of 5','multipify-seo-boost'),number_format_i18n($r['rating'],$r['rating']==floor($r['rating'])?0:1));
  $o='<section '.MPSEO_V90_Gutenberg::wrap('mpseo-review').'><div class="mpseo-review-head"><p class="mpseo-review-item">'.esc_html($r['item']).'</p>';
  $o.='<p class="mpseo-review-score"><span class="mpseo-stars" role="img" aria-label="'.esc_attr($label).'">★★★★★<span style="width:'.esc_attr((string)$pct).'%">★★★★★</span></span> '.esc_html(number_format_i18n($r['rating'],1)).'/5</p></div>';
  if($r['summary']!=='')$o.='<p class="mpseo-review-summary">'.esc_html($r['summary']).'</p>';
  return $o.'</section>';
 }
 /** Review structured data from the Review box (first box of the page). */
 static function schema($graph){
  if(!is_singular()||!is_array($graph)||!class_exists('MPSEO_V53_Blocks'))return $graph;
  $post=get_queried_object();if(!($post instanceof WP_Post))return $graph;
  $boxes=MPSEO_V53_Blocks::blocks_of($post,'review');if(!$boxes)return $graph;
  $r=self::clean_review($boxes[0]);if($r['item']==='')return $graph;
  $url=get_permalink($post);$author=get_userdata((int)$post->post_author);
  $node=['@type'=>'Review','@id'=>$url.'#review','url'=>$url,'name'=>get_the_title($post),
   'itemReviewed'=>['@type'=>$r['type'],'name'=>$r['item']],
   'reviewRating'=>['@type'=>'Rating','ratingValue'=>$r['rating'],'bestRating'=>5,'worstRating'=>1],
   'author'=>['@type'=>'Person','name'=>$author?$author->display_name:get_bloginfo('name')]];
  $published=get_post_time('c',true,$post);if($published)$node['datePublished']=$published;
  if($r['summary']!=='')$node['reviewBody']=$r['summary'];
  $pc=MPSEO_V53_Blocks::blocks_of($post,'proscons');
  if($pc&&$r['type']==='Product'&&class_exists('MPSEO_V90_Gutenberg')){
   $list=function($items){$o=['@type'=>'ItemList','itemListElement'=>[]];foreach(MPSEO_V90_Gutenberg::strings($items) as $i=>$t)$o['itemListElement'][]=['@type'=>'ListItem','position'=>$i+1,'name'=>$t];return $o;};
   if(MPSEO_V90_Gutenberg::strings($pc[0]['pros']??[]))$node['positiveNotes']=$list($pc[0]['pros']);
   if(MPSEO_V90_Gutenberg::strings($pc[0]['cons']??[]))$node['negativeNotes']=$list($pc[0]['cons']);
  }
  $graph[]=$node;
  return $graph;
 }

 /* ---------- Block patterns ---------- */
 static function patterns(){
  if(!function_exists('register_block_pattern')||(class_exists('MPSEO_V53_Blocks')&&!MPSEO_V53_Blocks::enabled()))return;
  register_block_pattern_category('multipify-seo',['label'=>'Multipify SEO']);
  $h=function($t,$l=2){return '<!-- wp:heading'.($l!==2?' {"level":'.$l.'}':'').' --><h'.$l.' class="wp-block-heading">'.esc_html($t).'</h'.$l.'><!-- /wp:heading -->';};
  $p=function($t){return '<!-- wp:paragraph --><p>'.esc_html($t).'</p><!-- /wp:paragraph -->';};
  $b=function($name,$attrs=[]){return '<!-- wp:multipify/'.$name.($attrs?' '.wp_json_encode($attrs,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):'').' /-->';};
  $intro=__('Introduction: present the problem and what the reader will learn. Use the focus keyword in this first paragraph.','multipify-seo-boost');
  register_block_pattern('multipify-seo/article',['title'=>__('SEO article (complete structure)','multipify-seo-boost'),'categories'=>['multipify-seo'],'description'=>__('Introduction, key takeaways, table of contents, sections, FAQ and author box.','multipify-seo-boost'),
   'content'=>$b('readingtime').$p($intro).$b('takeaways',['items'=>[__('First key point','multipify-seo-boost'),__('Second key point','multipify-seo-boost'),__('Third key point','multipify-seo-boost')]]).$b('toc')
    .$h(__('First section','multipify-seo-boost')).$p(__('Develop the first idea. One idea per paragraph, short sentences.','multipify-seo-boost'))
    .$h(__('Second section','multipify-seo-boost')).$p(__('Develop the second idea and add a link to a related page of your site.','multipify-seo-boost'))
    .$h(__('Frequently asked questions','multipify-seo-boost')).$b('faq').$b('related').$b('author')]);
  register_block_pattern('multipify-seo/review',['title'=>__('Product review','multipify-seo-boost'),'categories'=>['multipify-seo'],'description'=>__('Verdict with rating, pros and cons, test details and FAQ.','multipify-seo-boost'),
   'content'=>$b('updated').$p(__('Introduction: what you tested, how long and in what conditions.','multipify-seo-boost')).$b('review',['item'=>'','rating'=>4])
    .$b('proscons').$h(__('Our test in detail','multipify-seo-boost')).$p(__('Describe your real experience: photos, measurements, comparisons.','multipify-seo-boost'))
    .$h(__('Who is it for?','multipify-seo-boost')).$p(__('Say who should buy it and who should look elsewhere.','multipify-seo-boost')).$b('faq').$b('author')]);
  register_block_pattern('multipify-seo/guide',['title'=>__('Step-by-step guide','multipify-seo-boost'),'categories'=>['multipify-seo'],'description'=>__('Introduction, what you need, numbered steps (HowTo structured data) and FAQ.','multipify-seo-boost'),
   'content'=>$b('readingtime').$p($intro).$h(__('What you need','multipify-seo-boost')).$p(__('List the tools, materials or prerequisites.','multipify-seo-boost'))
    .$h(__('Steps','multipify-seo-boost')).$b('howto').$h(__('Frequently asked questions','multipify-seo-boost')).$b('faq').$b('related')]);
 }
}
MPSEO_V91_Gutenberg_Plus::init();
