<?php
if (!defined('ABSPATH')) exit;
class MPSEO_Content_Intelligence {
 static function init(){
  add_action('wp_ajax_mpseo_content_scan',[__CLASS__,'ajax_scan']);
  
 }
 static function normalize($s){$s=remove_accents(wp_strip_all_tags((string)$s));return mpseo_lower(preg_replace('/\s+/u',' ',trim($s)));}
 static function words($s){preg_match_all('/[\p{L}\p{N}\-]+/u',self::normalize($s),$m);return $m[0]??[];}
 static function count_phrase($text,$kw){$t=self::normalize($text);$k=self::normalize($kw);return $k===''?0:substr_count($t,$k);}
 static function scan($post_id,$kw='',$draft_content=null,$draft_title=null){
  $p=get_post($post_id); if(!$p)return [];
  $content=$draft_content!==null?(string)$draft_content:$p->post_content; $page_title=$draft_title!==null?(string)$draft_title:$p->post_title;
  $plain=wp_strip_all_tags(strip_shortcodes($content)); $words=self::words($plain); $wc=count($words); $occ=self::count_phrase($plain,$kw); $kw_words=max(1,count(self::words($kw))); $density=$wc?round(($occ*$kw_words/$wc)*100,2):0;
  $first=mb_substr(self::normalize($plain),0,500); $slug=self::normalize($p->post_name); $k=self::normalize($kw);
  preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is',$content,$links); $internal=0;$external=0;$host=wp_parse_url(home_url(),PHP_URL_HOST);
  foreach($links[1]??[] as $u){$h=wp_parse_url($u,PHP_URL_HOST);if(!$h||$h===$host)$internal++;else $external++;} $anchors=[]; foreach($links[2]??[] as $a){$a=trim(wp_strip_all_tags($a)); if($a!=='')$anchors[]=$a;} $generic=0; foreach($anchors as $a)if(preg_match('/^(cliquez ici|ici|en savoir plus|lire plus|voir plus|lien|click here|here|read more|learn more|more|link|this link|haga clic aqui|haz clic aqui|aqui|leer mas|saber mas|mas informacion|enlace|hier klicken|klicken sie hier|hier|mehr erfahren|weiterlesen|mehr|clicca qui|qui|leggi di piu|scopri di piu|clique aqui|leia mais|saiba mais|klik hier|lees meer|meer informatie|kliknij tutaj|tutaj|czytaj wiecej|wiecej|buraya tiklayin|burada|devamini oku|daha fazla|اضغط هنا|هنا|اقرأ المزيد|المزيد)$/iu',remove_accents($a)))$generic++;
  preg_match_all('/<img\b[^>]*>/i',$content,$imgs);$missing_alt=0;foreach($imgs[0]??[] as $img)if(!preg_match('/\balt=["\'][^"\']+["\']/i',$img))$missing_alt++;
  $read=self::readability($content,$plain); $semantic=self::semantic_terms($plain,$kw); $intent=self::search_intent($kw); $structure=self::structure_analysis($content,$page_title,$kw); $similar=self::similar_content($post_id,$plain);
  $first_ok=$k!==''&&strpos($first,$k)!==false; $slug_ok=$k!==''&&strpos(str_replace(' ','-',$slug),str_replace(' ','-',$k))!==false;
  $product=self::product_diagnostics($post_id,$p);
  $recommendations=self::recommendations($kw,$wc,$density,$first_ok,$slug_ok,$internal,$external,$missing_alt,$generic,$read,$product);
  if(!empty($structure['issues'])) foreach($structure['issues'] as $issue) $recommendations[]=$issue;
  if(!empty($similar[0]['similarity']) && $similar[0]['similarity']>=55) $recommendations[]=['severity'=>'medium','code'=>'similar_content','label'=>__('Differentiate this content', 'multipify-seo-boost'),'detail'=>__('A published piece of content has high lexical similarity (', 'multipify-seo-boost').$similar[0]['similarity'].__('%). Check that the intent and the value provided are distinct.', 'multipify-seo-boost'),'target'=>''];
  $order=['high'=>0,'medium'=>1,'low'=>2]; usort($recommendations,function($a,$b)use($order){return ($order[$a['severity']]??9)<=>($order[$b['severity']]??9);});
  $score=self::weighted_score($recommendations,$wc,$read,$structure);
  return ['words'=>$wc,'occurrences'=>$occ,'density'=>$density,'first_paragraph'=>$first_ok,'slug'=>$slug_ok,'internal'=>$internal,'external'=>$external,'images'=>count($imgs[0]??[]),'missing_alt'=>$missing_alt,'readability'=>$read,'cannibalization'=>self::cannibalization($post_id,$kw),'suggestions'=>self::link_suggestions($post_id,$kw,$plain),'anchors'=>['total'=>count($anchors),'generic'=>$generic,'samples'=>array_slice($anchors,0,8)],'semantic_terms'=>$semantic,'search_intent'=>$intent,'structure'=>$structure,'similar_content'=>$similar,'title_words'=>count(self::words($page_title)),'recommendations'=>$recommendations,'draft_score'=>$score,'product'=>$product];
 }
 static function recommendations($kw,$wc,$density,$first,$slug,$internal,$external,$missing_alt,$generic,$read,$product){
  $r=[]; $add=function($severity,$code,$label,$detail,$target='')use(&$r){$r[]=['severity'=>$severity,'code'=>$code,'label'=>$label,'detail'=>$detail,'target'=>$target];};
  if(trim($kw)==='')$add('high','keyword',__('Set a main query', 'multipify-seo-boost'),__('Add a natural focus keyword before optimizing the content', 'multipify-seo-boost'),'#mpseo_kw');
  if($wc<300)$add('high','thin',__('Expand the content', 'multipify-seo-boost'),__('The draft has fewer than 300 words. Answer the search intent more fully.', 'multipify-seo-boost'));
  if(trim($kw)!==''&&!$first)$add('medium','intro',__('Clarify the topic from the introduction', 'multipify-seo-boost'),__('Naturally use the main query at the beginning of the content.', 'multipify-seo-boost'));
  if(trim($kw)!==''&&!$slug)$add('low','slug',__('Check the slug', 'multipify-seo-boost'),__('The slug does not clearly reflect the main query.', 'multipify-seo-boost'));
  if($density>3.5)$add('high','density',__('Reduce keyword repetition', 'multipify-seo-boost'),__('The density looks high: prefer natural phrasing and variants.', 'multipify-seo-boost'));
  if($internal<1)$add('medium','internal',__('Add a relevant internal link', 'multipify-seo-boost'),__('Link this page to another useful piece of content on the site.', 'multipify-seo-boost'));
  if($external<1)$add('low','external',__('Consider an external source', 'multipify-seo-boost'),__('When it helps the reader, cite a reliable external source.', 'multipify-seo-boost'));
  if($missing_alt)$add('medium','alt',__('Fill in ALT texts', 'multipify-seo-boost'),$missing_alt.' '.__('content image(s) have no useful ALT text.', 'multipify-seo-boost'));
  if($generic)$add('medium','anchors',__('Make link anchors more specific', 'multipify-seo-boost'),$generic.' '.__('generic anchor(s) detected. Describe the link destination.', 'multipify-seo-boost'));
  if(($read['score']??100)<70)$add('medium','readability',__('Improve readability', 'multipify-seo-boost'),__('Shorten some sentences or paragraphs and structure the text more.', 'multipify-seo-boost'));
  if(!empty($product['is_product'])){foreach($product['issues'] as $issue)$add($issue['severity'],$issue['code'],$issue['label'],$issue['detail']);}
  $order=['high'=>0,'medium'=>1,'low'=>2]; usort($r,function($a,$b)use($order){return ($order[$a['severity']]??9)<=>($order[$b['severity']]??9);}); return $r;
 }
 static function draft_score($recommendations){$pen=['high'=>15,'medium'=>8,'low'=>3];$score=100;foreach($recommendations as $r)$score-=($pen[$r['severity']]??0);return max(0,min(100,$score));}
 static function weighted_score($recommendations,$wc,$read,$structure){
  $pen=['high'=>14,'medium'=>7,'low'=>2]; $score=100; $seen=[]; foreach($recommendations as $r){$code=$r['code']??uniqid(); if(isset($seen[$code]))continue; $seen[$code]=1; $score-=($pen[$r['severity']]??0);} if($wc>=600)$score+=3; if(($read['score']??0)>=80)$score+=3; if(!empty($structure['keyword_in_title']))$score+=2; if(!empty($structure['keyword_in_heading']))$score+=2; return max(0,min(100,$score));
 }
 static function search_intent($kw){
  $k=self::normalize($kw); if($k==='')return ['type'=>__('undetermined', 'multipify-seo-boost'),'confidence'=>__('low', 'multipify-seo-boost'),'hint'=>__('Set a main query to estimate the intent.', 'multipify-seo-boost')];
  $commercial=['meilleur','comparatif','avis','prix','tarif','alternative','top','best','review','vs','compare','price','cheapest','mejor','precio','beste','vergleich','preis','migliore','prezzo','melhor','preco','beste','prijs','najlepszy','cena','en iyi','fiyat']; $transactional=['acheter','commande','reserver','devis','promo','pas cher','livraison','buy','order','book','quote','discount','shipping','comprar','kaufen','bestellen','acquistare','comprare','kopen','bestellen','kupic','zamow','satin al','siparis']; $informational=['comment','pourquoi','guide','tutoriel','definition','qu est ce','astuce','conseil','how to','how','why','what is','tutorial','tips','como','por que','que es','wie','warum','was ist','anleitung','come','perche','cos e','hoe','waarom','wat is','jak','dlaczego','co to','nasil','neden','nedir']; $local=['pres de','proche','a paris','a lyon','a marseille','autour de moi','near me','nearby','near','cerca de','in der nahe','vicino a','perto de','in de buurt','w poblizu','yakinimda'];
  foreach([[__('transactional', 'multipify-seo-boost'),$transactional,__('The query seems oriented toward an action or a purchase.', 'multipify-seo-boost')],[__('commercial', 'multipify-seo-boost'),$commercial,__('The query seems to compare solutions before deciding.', 'multipify-seo-boost')],[__('local', 'multipify-seo-boost'),$local,__('The query includes a local signal.', 'multipify-seo-boost')],[__('informational', 'multipify-seo-boost'),$informational,__('The query seems to look for an answer or a guide.', 'multipify-seo-boost')]] as $set) foreach($set[1] as $term) if(preg_match('/(?<![\p{L}])'.preg_quote($term,'/').'(?![\p{L}])/u',$k))return ['type'=>$set[0],'confidence'=>__('medium', 'multipify-seo-boost'),'hint'=>$set[2]];
  return ['type'=>__('mixed / to confirm', 'multipify-seo-boost'),'confidence'=>__('low', 'multipify-seo-boost'),'hint'=>__('No obvious intent marker: check the target SERP manually.', 'multipify-seo-boost')];
 }
 static function structure_analysis($html,$title,$kw){
  $k=self::normalize($kw); preg_match_all('/<h1\b[^>]*>(.*?)<\/h1>/is',$html,$h1); preg_match_all('/<h[2-6]\b[^>]*>(.*?)<\/h[2-6]>/is',$html,$hs); $headings=array_map('wp_strip_all_tags',$hs[1]??[]); $title_ok=$k!==''&&strpos(self::normalize($title),$k)!==false; $heading_ok=false; foreach($headings as $h)if($k!==''&&strpos(self::normalize($h),$k)!==false){$heading_ok=true;break;} $issues=[];
  if($k!==''&&!$title_ok)$issues[]=['severity'=>'high','code'=>'keyword_title','label'=>__('Align the editorial title', 'multipify-seo-boost'),'detail'=>__('The page title does not clearly contain the main query.', 'multipify-seo-boost'),'target'=>'#title'];
  if(count($h1[0]??[])>1)$issues[]=['severity'=>'medium','code'=>'multiple_h1','label'=>__('Check the H1s', 'multipify-seo-boost'),'detail'=>__('Several H1s were detected in the content. Check the actual hierarchy of the theme and the page.', 'multipify-seo-boost'),'target'=>''];
  if($k!==''&&!$heading_ok && count($headings))$issues[]=['severity'=>'low','code'=>'keyword_heading','label'=>__('Strengthen a subheading', 'multipify-seo-boost'),'detail'=>__('No H2–H6 clearly covers the main topic. Use it only if it stays natural.', 'multipify-seo-boost'),'target'=>''];
  return ['h1_count'=>count($h1[0]??[]),'subheadings'=>count($headings),'keyword_in_title'=>$title_ok,'keyword_in_heading'=>$heading_ok,'issues'=>$issues];
 }
 static function similar_content($post_id,$plain){
  // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- small exclusion list on a limited query.
  $base=array_values(array_unique(array_filter(self::words(mb_substr($plain,0,5000)),function($w){return mb_strlen($w)>=5;}))); if(count($base)<10)return []; $base=array_slice($base,0,180); $set=array_fill_keys($base,1); $types=get_post_types(['public'=>true],'names'); unset($types['attachment']); $q=new WP_Query(['post_type'=>array_values($types),'post_status'=>'publish','posts_per_page'=>35,'post__not_in'=>[$post_id],'no_found_rows'=>true,'orderby'=>'modified','order'=>'DESC']); $out=[];
  foreach($q->posts as $p){$other=array_values(array_unique(array_filter(self::words(mb_substr(wp_strip_all_tags($p->post_title.' '.$p->post_content),0,5000)),function($w){return mb_strlen($w)>=5;}))); if(count($other)<10)continue; $other=array_slice($other,0,180); $inter=0; foreach($other as $w)if(isset($set[$w]))$inter++; $union=count($base)+count($other)-$inter; $sim=$union?round(($inter/$union)*100):0; if($sim>=25)$out[]=['id'=>$p->ID,'title'=>$p->post_title,'url'=>get_permalink($p),'edit'=>get_edit_post_link($p->ID,'raw'),'similarity'=>$sim];}
  usort($out,function($a,$b){return $b['similarity']<=>$a['similarity'];}); return array_slice($out,0,5);
 }
 static function product_diagnostics($post_id,$post){
  $out=['is_product'=>false,'issues'=>[],'sku'=>'','price'=>'','stock'=>'']; if($post->post_type!=='product'||!function_exists('wc_get_product'))return $out; $wc=wc_get_product($post_id); if(!$wc)return $out; $out['is_product']=true; $out['sku']=$wc->get_sku();$out['price']=$wc->get_price();$out['stock']=$wc->get_stock_status();
  $issue=function($severity,$code,$label,$detail)use(&$out){$out['issues'][]=['severity'=>$severity,'code'=>$code,'label'=>$label,'detail'=>$detail];};
  if($wc->get_price()==='')$issue('high','product_price',__('Fill in the price', 'multipify-seo-boost'),__('The product has no usable price for the product page and the Product Schema.', 'multipify-seo-boost'));
  if(!$wc->get_image_id())$issue('high','product_image',__('Add a product image', 'multipify-seo-boost'),__('A main image improves the product page and the structured data.', 'multipify-seo-boost'));
  if(trim($wc->get_short_description())==='')$issue('medium','product_short',__('Write the short description', 'multipify-seo-boost'),__('Add a clear summary of the product’s benefits and features.', 'multipify-seo-boost'));
  if(trim($wc->get_sku())==='')$issue('low','product_sku',__('Add a SKU', 'multipify-seo-boost'),__('The SKU makes the product easier to identify and keeps the catalog consistent.', 'multipify-seo-boost'));
  $terms=wp_get_post_terms($post_id,'product_cat',['fields'=>'ids']); if(is_wp_error($terms)||!$terms)$issue('medium','product_cat',__('Categorize the product', 'multipify-seo-boost'),__('Assign the product to at least one relevant category.', 'multipify-seo-boost'));
  return $out;
 }
 static function readability($html,$plain){
  $sentences=preg_split('/(?<=[.!?…])\s+/u',trim($plain),-1,PREG_SPLIT_NO_EMPTY); $sc=count($sentences); $long=0;
  foreach($sentences as $sentence) if(count(self::words($sentence))>25)$long++;
  $paras=preg_split('/<\/p>|(?:\r?\n){2,}/i',(string)$html,-1,PREG_SPLIT_NO_EMPTY); $long_paras=0;
  foreach($paras as $para) if(count(self::words(wp_strip_all_tags($para)))>120)$long_paras++;
  preg_match_all('/<h[2-6]\b/i',(string)$html,$heads); $wc=count(self::words($plain));
  $transitions=['ainsi','cependant','donc','ensuite','enfin','par exemple','en revanche','de plus','egalement','pourtant','toutefois','par consequent','however','therefore','moreover','furthermore','for example','for instance','in addition','finally','first','then','also','consequently','sin embargo','por lo tanto','ademas','por ejemplo','finalmente','tambien','jedoch','deshalb','daher','ausserdem','zum beispiel','schliesslich','auch','tuttavia','quindi','inoltre','per esempio','infine','anche','no entanto','portanto','alem disso','por exemplo','tambem','echter','daarom','bovendien','bijvoorbeeld','tenslotte','ook','jednak','dlatego','ponadto','na przyklad','wreszcie','takze','ancak','bu nedenle','ayrica','ornegin','son olarak','لكن','لذلك','بالإضافة إلى ذلك','على سبيل المثال','أخيرا','أيضا']; $transition_count=0; $norm=self::normalize($plain); foreach($transitions as $t)$transition_count+=(int)preg_match_all('/(?<![\p{L}])'.preg_quote($t,'/').'(?![\p{L}])/u',$norm);
  $avg=$sc?round($wc/$sc,1):0; $score=100; if($avg>24)$score-=20; elseif($avg>20)$score-=10; if($sc&&($long/$sc)>.25)$score-=20; if($wc>300&&count($heads[0]??[])<2)$score-=15; if($long_paras>0)$score-=15; if($wc>250&&$transition_count<2)$score-=10;
  return ['sentences'=>$sc,'avg_sentence_words'=>$avg,'long_sentences'=>$long,'headings'=>count($heads[0]??[]),'long_paragraphs'=>$long_paras,'transitions'=>$transition_count,'score'=>max(0,$score)];
 }

 static function semantic_terms($plain,$kw){
  $stop=['avec','dans','pour','plus','mais','comme','cette','vous','nous','des','les','une','sur','par','est','sont','aux','ses','son','leur','leurs','qui','que','quoi','dont','tout','tous','être','avoir','faire','the','and','from','that','this','your'];
  $freq=[]; foreach(self::words($plain) as $w){if(mb_strlen($w)<5||in_array($w,$stop,true))continue;$freq[$w]=($freq[$w]??0)+1;} arsort($freq);
  $kwt=self::words($kw); foreach($kwt as $w)unset($freq[$w]); $out=[]; foreach(array_slice($freq,0,12,true) as $w=>$n)$out[]=['term'=>$w,'count'=>$n]; return $out;
 }
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin custom table or aggregate query with no core API equivalent; values prepared; admin/maintenance query whose result must be fresh.
 static function cannibalization($post_id,$kw){global $wpdb;$k=trim($kw);if($k==='')return []; $like='%'.$wpdb->esc_like($k).'%';$rows=$wpdb->get_results($wpdb->prepare("SELECT p.ID,p.post_title,pm.meta_value keyword FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON p.ID=pm.post_id AND pm.meta_key=%s WHERE p.ID<>%d AND p.post_status='publish' AND pm.meta_value LIKE %s LIMIT 10",MPSEO_Meta::K,$post_id,$like));return array_map(fn($r)=>['id'=>(int)$r->ID,'title'=>$r->post_title,'keyword'=>$r->keyword,'edit'=>get_edit_post_link($r->ID,'raw')],$rows?:[]);}
 // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- small exclusion list on a limited query.
 static function link_suggestions($post_id,$kw,$plain){$terms=array_values(array_filter(array_unique(array_merge(self::words($kw),array_slice(self::words($plain),0,80))),fn($w)=>mb_strlen($w)>=5));if(!$terms)return []; $q=new WP_Query(['post_type'=>['post','page','product'],'post_status'=>'publish','posts_per_page'=>40,'post__not_in'=>[$post_id],'orderby'=>'date','order'=>'DESC','no_found_rows'=>true]);$scores=[];foreach($q->posts as $p){$hay=self::normalize($p->post_title.' '.wp_strip_all_tags($p->post_content));$score=0;foreach(array_slice($terms,0,30) as $t)if(strpos($hay,$t)!==false)$score++;if($score){$anchor=get_post_meta($p->ID,MPSEO_Meta::K,true);if(!$anchor)$anchor=$p->post_title;$scores[]=['id'=>$p->ID,'title'=>$p->post_title,'url'=>get_permalink($p),'score'=>$score,'anchor'=>sanitize_text_field($anchor)];}}usort($scores,fn($a,$b)=>$b['score']<=>$a['score']);return array_slice($scores,0,5);}
 static function ajax_scan(){check_ajax_referer('mpseo','nonce');$id=absint($_POST['post_id']??0);if(!$id||!current_user_can('edit_post',$id))wp_send_json_error(__('Access denied', 'multipify-seo-boost'));$content=isset($_POST['content'])?wp_kses_post(wp_unslash($_POST['content'])):null;$title=isset($_POST['page_title'])?sanitize_text_field(wp_unslash($_POST['page_title'])):null;wp_send_json_success(self::scan($id,sanitize_text_field(wp_unslash($_POST['keyword']??'')),$content,$title));}
 
}
