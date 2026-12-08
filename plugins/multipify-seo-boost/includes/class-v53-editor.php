<?php
if (!defined('ABSPATH')) exit;
/**
 * V53 editor tools:
 * - Primary category (URL, breadcrumbs, WooCommerce breadcrumbs and product permalinks).
 * - "Do not update the modified date" option (block and classic editors).
 * - Headline analyzer and pre-publish SEO checklist (block editor).
 * - Structured data details for Recipe, Course, Review, VideoObject, and extra Event / JobPosting fields.
 * - Social profiles of authors (contact methods + Person sameAs).
 */
final class MPSEO_V53_Editor {
 const PRIMARY='_mpseo_primary_term',KEEP='_mpseo_keep_modified',EXTRA='_mpseo_schema_extra';
 static $keep=false;
 static function init(){
  add_action('init',[__CLASS__,'register_meta'],20);
  add_action('add_meta_boxes',[__CLASS__,'boxes']);
  add_action('save_post',[__CLASS__,'save'],20,2);
  add_filter('post_link_category',[__CLASS__,'post_link_category'],10,3);
  add_filter('mpseo_primary_term',[__CLASS__,'primary_for_trail'],10,3);
  add_filter('woocommerce_breadcrumb_main_term',[__CLASS__,'woo_main_term'],10,2);
  add_filter('wc_product_post_type_link_product_cat',[__CLASS__,'woo_link_term'],10,3);
  add_filter('wp_insert_post_data',[__CLASS__,'keep_modified'],99,2);
  add_action('post_submitbox_misc_actions',[__CLASS__,'classic_keep_box']);
  add_action('enqueue_block_editor_assets',[__CLASS__,'editor_assets']);
  add_filter('mpseo_schema_graph',[__CLASS__,'schema'],30);
  add_filter('user_contactmethods',[__CLASS__,'contact_methods']);
  foreach(['post','page'] as $t){add_filter('rest_pre_insert_'.$t,[__CLASS__,'rest_flag'],10,2);add_action('rest_after_insert_'.$t,[__CLASS__,'rest_reset']);}
 }
 static function opt($k){return !class_exists('MPSEO_V52_Options')||MPSEO_V52_Options::on($k);}
 static function taxonomy_for($type){return $type==='product'?'product_cat':($type==='post'?'category':'');}

 /* ----- Meta registration (REST, block editor) ----- */
 static function register_meta(){
  $auth=function($allowed,$key,$post_id){return current_user_can('edit_post',$post_id);};
  foreach(['post','page'] as $t){
   register_post_meta($t,self::KEEP,['type'=>'boolean','single'=>true,'default'=>false,'show_in_rest'=>true,'auth_callback'=>$auth]);
  }
 }

 /* ----- Meta boxes ----- */
 static function boxes(){
  foreach(['post','product'] as $t){if(self::opt('primary_category')&&post_type_exists($t))add_meta_box('mpseo-primary-term',__('Primary category','multipify-seo-boost'),[__CLASS__,'primary_box'],$t,'side','default');}
  foreach(get_post_types(['public'=>true,'show_ui'=>true]) as $t){if($t!=='attachment')add_meta_box('mpseo-schema-extra',__('Structured data details','multipify-seo-boost'),[__CLASS__,'schema_box'],$t,'normal','default');}
 }
 static function primary_box($post){
  $tax=self::taxonomy_for($post->post_type);if($tax===''||!taxonomy_exists($tax))return;
  wp_nonce_field('mpseo_v53_editor','mpseo_v53_nonce');
  $current=(int)get_post_meta($post->ID,self::PRIMARY,true);
  $terms=get_terms(['taxonomy'=>$tax,'hide_empty'=>false,'number'=>500]);
  echo '<p class="description">'.esc_html__('Used in the URL, the breadcrumbs and the structured data when the content has several categories.','multipify-seo-boost').'</p>';
  echo '<select name="mpseo_primary_term" style="width:100%"><option value="0">'.esc_html__('Automatic (deepest category)','multipify-seo-boost').'</option>';
  if(!is_wp_error($terms))foreach($terms as $t)echo '<option value="'.intval($t->term_id).'" '.selected($current,$t->term_id,false).'>'.esc_html(str_repeat('— ',count(get_ancestors($t->term_id,$tax,'taxonomy'))).$t->name).'</option>';
  echo '</select><p class="description" style="margin-top:6px">'.esc_html__('Ignored if the content is not in this category.','multipify-seo-boost').'</p>';
 }
 /** Extra structured data fields: key => [label, type, schema types]. */
 static function fields(){return [
  'recipe_yield'=>[__('Servings','multipify-seo-boost'),'text',['Recipe']],
  'recipe_prep'=>[__('Preparation time (minutes)','multipify-seo-boost'),'number',['Recipe']],
  'recipe_cook'=>[__('Cooking time (minutes)','multipify-seo-boost'),'number',['Recipe']],
  'recipe_category'=>[__('Category (e.g. Dessert)','multipify-seo-boost'),'text',['Recipe']],
  'recipe_cuisine'=>[__('Cuisine (e.g. French)','multipify-seo-boost'),'text',['Recipe']],
  'recipe_calories'=>[__('Calories per serving','multipify-seo-boost'),'number',['Recipe']],
  'recipe_ingredients'=>[__('Ingredients (one per line)','multipify-seo-boost'),'textarea',['Recipe']],
  'recipe_steps'=>[__('Instructions (one step per line)','multipify-seo-boost'),'textarea',['Recipe']],
  'course_provider'=>[__('Course provider (empty = your organization)','multipify-seo-boost'),'text',['Course']],
  'course_mode'=>[__('Format','multipify-seo-boost'),'select:online|onsite|blended',['Course']],
  'course_price'=>[__('Price (empty = free)','multipify-seo-boost'),'text',['Course','Event']],
  'review_item'=>[__('Reviewed item','multipify-seo-boost'),'text',['Review']],
  'review_item_type'=>[__('Type of the reviewed item','multipify-seo-boost'),'select:Product|Book|Movie|LocalBusiness|SoftwareApplication|Course|Game',['Review']],
  'review_rating'=>[__('Rating (1 to 5)','multipify-seo-boost'),'number',['Review']],
  'video_url'=>[__('Video URL (YouTube, Vimeo or file)','multipify-seo-boost'),'url',['VideoObject']],
  'video_duration'=>[__('Duration (minutes)','multipify-seo-boost'),'number',['VideoObject']],
  'event_mode'=>[__('Attendance','multipify-seo-boost'),'select:offline|online|mixed',['Event']],
  'event_status'=>[__('Status','multipify-seo-boost'),'select:scheduled|cancelled|postponed|rescheduled',['Event']],
  'event_organizer'=>[__('Organizer','multipify-seo-boost'),'text',['Event']],
  'event_ticket_url'=>[__('Ticket URL','multipify-seo-boost'),'url',['Event']],
  'job_type'=>[__('Employment type','multipify-seo-boost'),'select:FULL_TIME|PART_TIME|CONTRACTOR|TEMPORARY|INTERN|VOLUNTEER|PER_DIEM|OTHER',['JobPosting']],
  'job_salary_min'=>[__('Minimum salary','multipify-seo-boost'),'number',['JobPosting']],
  'job_salary_max'=>[__('Maximum salary','multipify-seo-boost'),'number',['JobPosting']],
  'job_salary_unit'=>[__('Salary per','multipify-seo-boost'),'select:YEAR|MONTH|WEEK|DAY|HOUR',['JobPosting']],
  'job_remote'=>[__('Remote job','multipify-seo-boost'),'checkbox',['JobPosting']],
  'job_country'=>[__('Country (2 letters, e.g. FR)','multipify-seo-boost'),'text',['JobPosting']],
 ];}
 static function choice_labels(){return [
  'online'=>__('Online','multipify-seo-boost'),'onsite'=>__('On site','multipify-seo-boost'),'blended'=>__('Blended','multipify-seo-boost'),'offline'=>__('In person','multipify-seo-boost'),'mixed'=>__('Mixed','multipify-seo-boost'),
  'scheduled'=>__('Scheduled','multipify-seo-boost'),'cancelled'=>__('Cancelled','multipify-seo-boost'),'postponed'=>__('Postponed','multipify-seo-boost'),'rescheduled'=>__('Rescheduled','multipify-seo-boost'),
  'FULL_TIME'=>__('Full time','multipify-seo-boost'),'PART_TIME'=>__('Part time','multipify-seo-boost'),'CONTRACTOR'=>__('Contractor','multipify-seo-boost'),'TEMPORARY'=>__('Temporary','multipify-seo-boost'),'INTERN'=>__('Internship','multipify-seo-boost'),'VOLUNTEER'=>__('Volunteer','multipify-seo-boost'),'PER_DIEM'=>__('Per diem','multipify-seo-boost'),'OTHER'=>__('Other','multipify-seo-boost'),
  'YEAR'=>__('Year','multipify-seo-boost'),'MONTH'=>__('Month','multipify-seo-boost'),'WEEK'=>__('Week','multipify-seo-boost'),'DAY'=>__('Day','multipify-seo-boost'),'HOUR'=>__('Hour','multipify-seo-boost'),
  'Product'=>__('Product','multipify-seo-boost'),'Book'=>__('Book','multipify-seo-boost'),'Movie'=>__('Movie','multipify-seo-boost'),'LocalBusiness'=>__('Local business','multipify-seo-boost'),'SoftwareApplication'=>__('Software','multipify-seo-boost'),'Course'=>__('Course','multipify-seo-boost'),'Game'=>__('Game','multipify-seo-boost'),
 ];}
 static function extra($post_id){$d=json_decode((string)get_post_meta($post_id,self::EXTRA,true),true);return is_array($d)?$d:[];}
 static function schema_box($post){
  wp_nonce_field('mpseo_v53_editor','mpseo_v53_nonce');
  $d=self::extra($post->ID);$labels=self::choice_labels();
  echo '<div class="mpseo-schema-extra"><p class="description" data-mpseo-extra-empty>'.esc_html__('Choose Recipe, Course, Review, Video, Event or Job posting as the Schema type in the Multipify box: the matching fields appear here. FAQ and How-to are filled in with the Multipify blocks.','multipify-seo-boost').'</p><table class="form-table" role="presentation">';
  foreach(self::fields() as $k=>$f){
   $name='mpseo_schema_extra['.$k.']';$v=(string)($d[$k]??'');
   echo '<tr data-mpseo-types="'.esc_attr(implode(' ',$f[2])).'" hidden><th><label for="mpseo-x-'.esc_attr($k).'">'.esc_html($f[0]).'</label></th><td>';
   if(strpos($f[1],'select:')===0){echo '<select id="mpseo-x-'.esc_attr($k).'" name="'.esc_attr($name).'"><option value="">—</option>';foreach(explode('|',substr($f[1],7)) as $o)echo '<option value="'.esc_attr($o).'" '.selected($v,$o,false).'>'.esc_html($labels[$o]??$o).'</option>';echo '</select>';}
   elseif($f[1]==='textarea')echo '<textarea id="mpseo-x-'.esc_attr($k).'" class="large-text" rows="4" name="'.esc_attr($name).'">'.esc_textarea($v).'</textarea>';
   elseif($f[1]==='checkbox')echo '<input type="hidden" name="'.esc_attr($name).'" value=""><label><input id="mpseo-x-'.esc_attr($k).'" type="checkbox" name="'.esc_attr($name).'" value="1" '.checked($v,'1',false).'> '.esc_html__('Yes','multipify-seo-boost').'</label>';
   else echo '<input id="mpseo-x-'.esc_attr($k).'" class="regular-text" type="'.($f[1]==='number'?'number':($f[1]==='url'?'url':'text')).'" step="any" name="'.esc_attr($name).'" value="'.esc_attr($v).'">';
   echo '</td></tr>';
  }
  echo '</table></div>';
  // Shows the rows matching the Schema type selected in the main Multipify box.
  wp_print_inline_script_tag('(function(){var s=document.getElementById("mpseo_schema");var box=document.currentScript&&document.currentScript.previousElementSibling&&document.currentScript.previousElementSibling.classList.contains("mpseo-schema-extra")?document.currentScript.previousElementSibling:document.querySelector(".mpseo-schema-extra");if(!box)return;function u(){var t=s?s.value:"";var any=false;box.querySelectorAll("tr[data-mpseo-types]").forEach(function(r){var on=(" "+r.getAttribute("data-mpseo-types")+" ").indexOf(" "+t+" ")>-1;r.hidden=!on;if(on)any=true;});var e=box.querySelector("[data-mpseo-extra-empty]");if(e)e.hidden=any;}if(s)s.addEventListener("change",u);u();})();');
 }
 static function save($id,$post){
  if(!isset($_POST['mpseo_v53_nonce'])||!is_string($_POST['mpseo_v53_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mpseo_v53_nonce'])),'mpseo_v53_editor'))return;
  if(wp_is_post_revision($id)||!current_user_can('edit_post',$id))return;
  if(isset($_POST['mpseo_primary_term'])&&is_scalar($_POST['mpseo_primary_term'])){$t=absint($_POST['mpseo_primary_term']);if($t)update_post_meta($id,self::PRIMARY,$t);else delete_post_meta($id,self::PRIMARY);}
  if(isset($_POST['mpseo_schema_extra'])&&is_array($_POST['mpseo_schema_extra'])){
   $raw=map_deep(wp_unslash($_POST['mpseo_schema_extra']),'sanitize_textarea_field');$clean=[];
   foreach(self::fields() as $k=>$f){
    $v=isset($raw[$k])&&is_string($raw[$k])?trim($raw[$k]):'';if($v==='')continue;
    if($f[1]==='number')$v=(string)(float)str_replace(',','.',$v);
    elseif($f[1]==='url')$v=esc_url_raw($v);
    elseif(strpos($f[1],'select:')===0&&!in_array($v,explode('|',substr($f[1],7)),true))continue;
    elseif($f[1]==='checkbox')$v=$v==='1'?'1':'';
    elseif($f[1]==='text')$v=mb_substr($v,0,200);
    if($v!=='')$clean[$k]=$v;
   }
   if($clean)update_post_meta($id,self::EXTRA,wp_slash(wp_json_encode($clean)));else delete_post_meta($id,self::EXTRA);
  }
 }

 /* ----- Primary category behaviour ----- */
 static function primary($post,$terms){
  if(!self::opt('primary_category')||!($post instanceof WP_Post)||!$terms)return null;
  $id=(int)get_post_meta($post->ID,self::PRIMARY,true);if(!$id)return null;
  foreach($terms as $t){if($t instanceof WP_Term&&(int)$t->term_id===$id)return $t;}
  return null;
 }
 static function post_link_category($cat,$cats,$post){$p=self::primary($post,$cats);return $p?:$cat;}
 static function primary_for_trail($main,$post,$terms){$p=self::primary($post,$terms);return $p?:$main;}
 static function woo_main_term($main,$terms){global $post;$p=self::primary($post,$terms);return $p?:$main;}
 static function woo_link_term($term,$terms,$post){$p=self::primary($post,$terms);return $p?:$term;}

 /* ----- Keep the modified date ----- */
 static function rest_flag($prepared,$request){
  $meta=$request->get_param('meta');
  if(is_array($meta)&&!empty($meta[self::KEEP])&&self::opt('keep_modified_option')){self::$keep=true;if($request->get_param('id'))set_transient('mpseo_keep_mod_'.(int)$request->get_param('id'),1,120);}
  return $prepared;
 }
 static function rest_reset($post){if(get_post_meta($post->ID,self::KEEP,true))delete_post_meta($post->ID,self::KEEP);}
 static function keep_modified($data,$postarr){
  // The Multipify meta box nonce is checked as well as the post form nonce verified by WordPress.
  $classic=isset($_POST['mpseo_keep_modified'],$_POST['mpseo_nonce'])&&is_string($_POST['mpseo_nonce'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mpseo_nonce'])),'mpseo_meta')&&!empty($postarr['ID'])&&current_user_can('edit_post',(int)$postarr['ID'])&&'1'===sanitize_text_field(wp_unslash((string)$_POST['mpseo_keep_modified']));
  // The block editor saves the meta boxes in a second request (post.php?meta-box-loader=1): keep the choice for it too.
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- flag added by WordPress to its own meta box request.
  $loader=!empty($postarr['ID'])&&isset($_GET['meta-box-loader'])&&get_transient('mpseo_keep_mod_'.(int)$postarr['ID']);
  if(!(self::$keep||$classic||$loader)||!self::opt('keep_modified_option')||empty($postarr['ID']))return $data;
  $old=get_post((int)$postarr['ID']);
  if($old&&$old->post_status==='publish'){$data['post_modified']=$old->post_modified;$data['post_modified_gmt']=$old->post_modified_gmt;}
  return $data;
 }
 static function classic_keep_box($post){
  if(!self::opt('keep_modified_option')||$post->post_status!=='publish')return;
  echo '<div class="misc-pub-section"><label><input type="checkbox" name="mpseo_keep_modified" value="1"> '.esc_html__('Do not update the modified date','multipify-seo-boost').'</label></div>';
 }

 /* ----- Block editor: headline analyzer, checklist, keep-modified toggle ----- */
 static function editor_assets(){
  $screen=function_exists('get_current_screen')?get_current_screen():null;if(!$screen||empty($screen->post_type)||$screen->post_type==='attachment')return;
  $deps=['wp-plugins','wp-element','wp-data','wp-components'];foreach(['wp-editor','wp-edit-post','wp-core-data'] as $h){if(wp_script_is($h,'registered'))$deps[]=$h;}
  wp_enqueue_script('mpseo-editor-v53',plugins_url('assets/editor-v53.js',MPSEO_FILE),$deps,MPSEO_VERSION,true);
  wp_localize_script('mpseo-editor-v53','MPSEOEditor',[
   'headline'=>self::opt('headline_analyzer'),'checklist'=>self::opt('prepublish_checklist'),'keep'=>self::opt('keep_modified_option')&&post_type_supports($screen->post_type,'custom-fields'),
   'power'=>['ultimate','proven','essential','complete','free','best','secret','easy','simple','quick','fast','new','guide','instant','powerful','amazing','top','perfect','exclusive','unique','incroyable','meilleur','meilleure','meilleurs','facile','simple','rapide','gratuit','gratuite','complet','complète','essentiel','essentielle','ultime','secret','nouveau','nouvelle','guide','parfait','parfaite','exclusif','unique','astuces','mejor','fácil','gratis','nuevo','guía','beste','einfach','kostenlos','neu','migliore','facile','gratis','nuovo','guida','melhor','fácil','grátis','novo'],
   'emotional'=>['love','hate','fear','happy','surprising','shocking','beautiful','dream','mistake','avoid','never','why','stop','warning','success','fail','worst','powerful','incredible','amour','rêve','erreur','erreurs','éviter','jamais','pourquoi','attention','succès','pire','magnifique','sublime','surprenant','étonnant','choquant','peur','heureux','heureuse'],
   'l'=>[
    'headline'=>__('Headline analyzer','multipify-seo-boost'),'noTitle'=>__('Write a title to see its analysis.','multipify-seo-boost'),
    'len'=>/* translators: %d: number of characters. */ __('Length: %d characters','multipify-seo-boost'),'lenOk'=>__('Ideal length (40 to 60 characters).','multipify-seo-boost'),'lenShort'=>__('A bit short: aim for 40 to 60 characters.','multipify-seo-boost'),'lenLong'=>__('Too long: Google may cut it after about 60 characters.','multipify-seo-boost'),
    'words'=>/* translators: %d: number of words. */ __('Words: %d','multipify-seo-boost'),'wordsOk'=>__('Good number of words (6 to 12).','multipify-seo-boost'),'wordsBad'=>__('Aim for 6 to 12 words.','multipify-seo-boost'),
    'number'=>__('Contains a number (titles with numbers get more clicks).','multipify-seo-boost'),'noNumber'=>__('Add a number if relevant (e.g. “7 tips”).','multipify-seo-boost'),
    'power'=>__('Contains a power word.','multipify-seo-boost'),'noPower'=>__('Add a power word (e.g. guide, complete, easy, best).','multipify-seo-boost'),
    'emotion'=>__('Contains an emotional word.','multipify-seo-boost'),'noEmotion'=>__('An emotional word can increase clicks (e.g. avoid, mistake, dream).','multipify-seo-boost'),
    'question'=>__('Question format: invites to click.','multipify-seo-boost'),
    'caps'=>__('Avoid writing whole words in capitals.','multipify-seo-boost'),
    'kw'=>__('Contains the focus keyword.','multipify-seo-boost'),'noKw'=>__('The focus keyword is not in the title.','multipify-seo-boost'),
    'checklist'=>__('SEO checklist','multipify-seo-boost'),'checkIntro'=>__('Last checks before publishing:','multipify-seo-boost'),
    'cTitle'=>__('SEO title filled in','multipify-seo-boost'),'cDesc'=>__('Meta description between 120 and 160 characters','multipify-seo-boost'),'cKw'=>__('Focus keyword set','multipify-seo-boost'),
    'cImage'=>__('Featured image','multipify-seo-boost'),'cWords'=>__('At least 300 words','multipify-seo-boost'),'cH2'=>__('At least one H2 subheading','multipify-seo-boost'),
    'cLink'=>__('At least one internal link','multipify-seo-boost'),'cH1'=>__('No H1 heading in the content','multipify-seo-boost'),'cIndex'=>__('Page visible to search engines','multipify-seo-boost'),'cAlt'=>__('All images have an ALT text','multipify-seo-boost'),
    'done'=>/* translators: 1: passed checks, 2: total checks. */ __('%1$d / %2$d checks passed','multipify-seo-boost'),
    'keep'=>__('Do not update the modified date','multipify-seo-boost'),'keepHelp'=>__('For a small correction: Google keeps the previous update date.','multipify-seo-boost'),
   ],
  ]);
 }

 /* ----- Structured data ----- */
 static function minutes($m){$m=(int)round((float)$m);return $m>0?'PT'.$m.'M':'';}
 static function schema($graph){
  if(!is_singular()||!is_array($graph))return $graph;
  $post=get_queried_object();if(!($post instanceof WP_Post))return $graph;
  $url=get_permalink($post);$d=self::extra($post->ID);
  $author=get_userdata((int)$post->post_author);
  foreach($graph as &$n){
   if(!is_array($n))continue;
   if(($n['@id']??'')===$url.'#primary'){
    $type=$n['@type']??'';
    if(isset($n['author'])&&$author)$n['author']=self::person($author);
    switch($type){
     case 'Recipe':
      if($author)$n['author']=self::person($author);$n['datePublished']=get_the_date('c',$post);
      if(!empty($d['recipe_yield']))$n['recipeYield']=$d['recipe_yield'];
      $prep=(float)($d['recipe_prep']??0);$cook=(float)($d['recipe_cook']??0);
      if($prep)$n['prepTime']=self::minutes($prep);if($cook)$n['cookTime']=self::minutes($cook);if($prep+$cook)$n['totalTime']=self::minutes($prep+$cook);
      if(!empty($d['recipe_category']))$n['recipeCategory']=$d['recipe_category'];if(!empty($d['recipe_cuisine']))$n['recipeCuisine']=$d['recipe_cuisine'];
      if(!empty($d['recipe_calories']))$n['nutrition']=['@type'=>'NutritionInformation','calories'=>((int)$d['recipe_calories']).' kcal'];
      $ing=array_values(array_filter(array_map('trim',explode("\n",(string)($d['recipe_ingredients']??'')))));if($ing)$n['recipeIngredient']=$ing;
      $steps=array_values(array_filter(array_map('trim',explode("\n",(string)($d['recipe_steps']??'')))));if($steps)$n['recipeInstructions']=array_map(function($s){return ['@type'=>'HowToStep','text'=>$s];},$steps);
      $n['keywords']=(string)get_post_meta($post->ID,MPSEO_Meta::K,true);if($n['keywords']==='')unset($n['keywords']);
      break;
     case 'Course':
      $n['provider']=!empty($d['course_provider'])?['@type'=>'Organization','name'=>$d['course_provider']]:['@id'=>trailingslashit(home_url('/')).'#organization'];
      if(!empty($d['course_mode']))$n['hasCourseInstance']=['@type'=>'CourseInstance','courseMode'=>$d['course_mode']];
      $n['offers']=['@type'=>'Offer','category'=>empty($d['course_price'])?'Free':'Paid','price'=>empty($d['course_price'])?'0':$d['course_price'],'priceCurrency'=>self::currency()];
      break;
     case 'Review':
      if(!empty($d['review_item']))$n['itemReviewed']=['@type'=>$d['review_item_type']??'Product','name'=>$d['review_item']];
      if(!empty($d['review_rating']))$n['reviewRating']=['@type'=>'Rating','ratingValue'=>max(1,min(5,(float)$d['review_rating'])),'bestRating'=>5,'worstRating'=>1];
      if($author)$n['author']=self::person($author);$n['datePublished']=get_the_date('c',$post);
      break;
     case 'VideoObject':
      $n['uploadDate']=get_the_date('c',$post);$thumb=get_the_post_thumbnail_url($post,'full');if($thumb)$n['thumbnailUrl']=$thumb;
      if(!empty($d['video_url'])){$v=$d['video_url'];if(preg_match('~(youtube\.com|youtu\.be|vimeo\.com)~i',$v))$n['embedUrl']=$v;else $n['contentUrl']=$v;}
      if(!empty($d['video_duration']))$n['duration']=self::minutes($d['video_duration']);
      break;
     case 'Event':
      $modes=['offline'=>'OfflineEventAttendanceMode','online'=>'OnlineEventAttendanceMode','mixed'=>'MixedEventAttendanceMode'];
      if(!empty($d['event_mode']))$n['eventAttendanceMode']='https://schema.org/'.$modes[$d['event_mode']];
      $status=['scheduled'=>'EventScheduled','cancelled'=>'EventCancelled','postponed'=>'EventPostponed','rescheduled'=>'EventRescheduled'];
      if(!empty($d['event_status']))$n['eventStatus']='https://schema.org/'.$status[$d['event_status']];
      if(!empty($d['event_organizer']))$n['organizer']=['@type'=>'Organization','name'=>$d['event_organizer']];
      if(isset($d['course_price'])||!empty($d['event_ticket_url']))$n['offers']=array_filter(['@type'=>'Offer','price'=>$d['course_price']??'0','priceCurrency'=>self::currency(),'url'=>$d['event_ticket_url']??'','availability'=>'https://schema.org/InStock'],function($v){return $v!=='';});
      if(($d['event_mode']??'')==='online'&&empty($n['location']))$n['location']=['@type'=>'VirtualLocation','url'=>$url];
      break;
     case 'JobPosting':
      if(!empty($d['job_type']))$n['employmentType']=$d['job_type'];
      if(!empty($d['job_salary_min'])||!empty($d['job_salary_max'])){$val=['@type'=>'QuantitativeValue','unitText'=>$d['job_salary_unit']??'YEAR'];if(!empty($d['job_salary_min']))$val['minValue']=(float)$d['job_salary_min'];if(!empty($d['job_salary_max']))$val['maxValue']=(float)$d['job_salary_max'];$n['baseSalary']=['@type'=>'MonetaryAmount','currency'=>self::currency(),'value'=>$val];}
      if(!empty($d['job_remote'])){$n['jobLocationType']='TELECOMMUTE';if(!empty($d['job_country']))$n['applicantLocationRequirements']=['@type'=>'Country','name'=>strtoupper($d['job_country'])];}
      if(empty($n['hiringOrganization']))$n['hiringOrganization']=['@type'=>'Organization','name'=>get_bloginfo('name'),'sameAs'=>home_url('/')];
      if(!empty($d['job_country'])&&!empty($n['jobLocation']['address']))$n['jobLocation']['address']['addressCountry']=strtoupper($d['job_country']);
      break;
    }
   }
   // Author archives: add the social profiles.
   if(($n['@type']??'')==='Person'&&is_author()&&self::opt('author_social_fields')){$u=get_queried_object();if($u instanceof WP_User){$same=self::same_as($u);if($same)$n['sameAs']=array_values(array_unique(array_merge((array)($n['sameAs']??[]),$same)));}}
  }
  unset($n);
  return $graph;
 }
 static function currency(){return function_exists('get_woocommerce_currency')?get_woocommerce_currency():'EUR';}
 static function same_as($user){
  $o=[];foreach(['mpseo_facebook','mpseo_x','mpseo_linkedin','mpseo_instagram','mpseo_youtube','user_url'] as $k){$v=$k==='user_url'?$user->user_url:get_user_meta($user->ID,$k,true);if($v&&wp_http_validate_url($v))$o[]=esc_url_raw($v);}
  return $o;
 }
 static function person($user){
  $p=['@type'=>'Person','name'=>$user->display_name,'url'=>get_author_posts_url($user->ID)];
  if(self::opt('author_social_fields')){$same=self::same_as($user);if($same)$p['sameAs']=$same;}
  return $p;
 }
 static function contact_methods($methods){
  if(!self::opt('author_social_fields'))return $methods;
  return $methods+['mpseo_facebook'=>__('Facebook profile URL','multipify-seo-boost'),'mpseo_x'=>__('X (Twitter) profile URL','multipify-seo-boost'),'mpseo_linkedin'=>__('LinkedIn profile URL','multipify-seo-boost'),'mpseo_instagram'=>__('Instagram profile URL','multipify-seo-boost'),'mpseo_youtube'=>__('YouTube channel URL','multipify-seo-boost')];
 }
}
MPSEO_V53_Editor::init();
