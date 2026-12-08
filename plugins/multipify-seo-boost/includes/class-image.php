<?php
if (!defined('ABSPATH')) exit;
/**
 * Image SEO: fills a missing ALT text at display time (nothing is written to the database).
 * Source order: the attachment's own ALT, its title (when it is not a raw file name), a cleaned file name,
 * then the title of the page showing the image. Covers attachment images and images inside the content.
 */
class MPSEO_Image {
 static function init(){
  add_filter('wp_get_attachment_image_attributes',[__CLASS__,'attrs'],10,3);
  add_filter('wp_content_img_tag',[__CLASS__,'content_img'],10,3);
 }
 static function active(){return get_option(MPSEO_Core::PLAN)!=='basic';}
 static function looks_like_filename($s){return (bool)preg_match('/^(img|dsc|dscn|pxl|photo|image|screenshot|capture|whatsapp)[\s_-]*\d|^\d[\d\s_-]*$|\.(jpe?g|png|webp|gif|avif)$/i',trim($s));}
 static function clean_filename($file){
  $n=pathinfo((string)$file,PATHINFO_FILENAME);
  $n=preg_replace('/-(scaled|rotated|e\d{10,})$/i','',$n);
  $n=preg_replace('/-\d+x\d+$/','',$n);
  $n=preg_replace('/[-_]+\d{1,3}$/','',$n);
  $n=trim(preg_replace('/\s+/',' ',str_replace(['-','_','.'],' ',$n)));
  return self::looks_like_filename($n)||mb_strlen($n)<3?'':mb_strtoupper(mb_substr($n,0,1)).mb_substr($n,1);
 }
 static function alt_for($attachment_id,$context_post=null){
  $attachment_id=(int)$attachment_id;
  if($attachment_id){
   $alt=trim((string)get_post_meta($attachment_id,'_wp_attachment_image_alt',true));
   if($alt!=='')return $alt;
   $title=trim((string)get_the_title($attachment_id));
   // WordPress names new uploads after the file: "robe-dentelle-1-scaled" is cleaned like a file name.
   if($title!==''&&strpos($title,' ')===false&&preg_match('/[-_]/',$title))$title=self::clean_filename($title.'.jpg');
   if($title!==''&&!self::looks_like_filename($title))return $title;
   $clean=self::clean_filename(get_attached_file($attachment_id));
   if($clean!=='')return $clean;
  }
  $post=$context_post?:get_post();
  return $post?wp_strip_all_tags(get_the_title($post)):'';
 }
 static function attrs($a,$att,$size){
  if(!self::active()||!empty($a['alt']))return $a;
  $alt=self::alt_for($att->ID);
  if($alt!=='')$a['alt']=sanitize_text_field($alt);
  return $a;
 }
 static function content_img($tag,$context,$attachment_id){
  if(!self::active()||!is_string($tag))return $tag;
  if(preg_match('/\salt=(["\'])(.*?)\1/i',$tag,$m)&&trim($m[2])!=='')return $tag;
  $alt=self::alt_for($attachment_id);
  if($alt==='')return $tag;
  $attr=' alt="'.esc_attr($alt).'"';
  return preg_match('/\salt=(["\'])\1/i',$tag)?preg_replace('/\salt=(["\'])\1/i',$attr,$tag,1):preg_replace('/^<img\b/i','<img'.$attr,$tag,1);
 }
}
