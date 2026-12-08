<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

include_once VISUALBUILDER_PATH . 'inc/blog/blog-module-start.php';
include_once VISUALBUILDER_PATH . 'inc/blog/blog-module-top.php';
include_once VISUALBUILDER_PATH . 'inc/blog/blog-module-end.php';
include_once VISUALBUILDER_PATH . 'inc/blog/blog-module-center.php';

include_once VISUALBUILDER_PATH . 'inc/blog/blog-navigation.php';
include_once VISUALBUILDER_PATH . 'inc/blog/single-blog.php';
include_once VISUALBUILDER_PATH . 'inc/blog/blog-comments.php';
include_once VISUALBUILDER_PATH . 'inc/blog/blog-comments-preview.php';

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Visual Builder
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_blog_list' ) ) {
function vb_blog_list(){
	global $post_data;
	$count=0;
   	$layout=vb_empty($post_data,'layout',vb_element_default('blog_layout'));
	$query = vb_query($post_data);
	$row= vb_empty($post_data,'row');	
 	if( $query->have_posts() ) : 
	while ( $query->have_posts() ) : $query->the_post(); 
 		$count++;
		if(($row==='2' || $row==='3') && $count==1){
			echo'<div class="vb-item">';
 		}
		vb_blog_module();
		if(($row==='2' && $count==2 ) || ($row==='3' && $count==3)){
			echo'</div>';
			$count=0;
  		}
	endwhile; 
	endif; 
	if(($row==='2' && $count==1 ) || ($row==='3' && ($count==1 || $count==2))){
		echo'</div>';
		$count=0;
	}	
}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Thumb
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_blog_thumb' ) ) {
function vb_blog_thumb($html='') {
	global $post_data;
 	$image = vb_empty($post_data,'image','show');    
	
	$image_size = vb_empty($post_data,'image_size','full');    

	if($image ==='show' && has_post_thumbnail()){
		
 		global $post;
		
		$thumb =  'full' ; 
  		$style='';
  		
		$thumbnail= wp_get_attachment_image_src( get_post_thumbnail_id( $post->ID ), $image_size );
		$the_permalink = get_permalink();
		$class='vb-img-'.vb_empty($post_data,'image_stretch',vb_element_default('blog_image_stretch'));

 		if(!empty($thumbnail[0])){
 		?>
            <div class="vb-img-blog vb-aw <?php echo esc_attr($class);?>" > 
				<div class="vb-image-stretch">
                 <a <?php if(!empty($the_permalink)){?>href="<?php echo esc_url($the_permalink) ?>"  <?php } ?> >
                      <?php the_post_thumbnail($image_size,array('alt'=>esc_attr(get_the_title())));	?>
                  </a>
				</div>
                  <?php echo wp_kses($html,vb_kses());?>
             </div>
		<?php
		}
	}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Title
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_blog_title' ) ) {
function vb_blog_title( ) {
	global $post_data;

	$post_title = vb_empty($post_data,'post_title','show');    
 	$limit = vb_empty($post_data,'post_title_length');    
	$html_tag = vb_empty($post_data,'post_title_tag','h3');    
	if($post_title==='show'){
		$the_title = wp_strip_all_tags(get_the_title());
		if ( !empty($limit) && strlen($the_title) > $limit){
			 $content= mb_substr($the_title, 0,$limit).'...';
			 
		} else {
			$content= $the_title;
			$dots='';
		}
		?>
		<?php echo wp_kses('<'.$html_tag.'  class="vb-tl-title"><a href="'.get_permalink().'">'.esc_html($content).'</a></'.$html_tag.'>',vb_kses());
 	 	
	}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Excerpt
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_blog_excerpt' ) ) {
function vb_blog_excerpt() {
	global $post_data,$post;
 	$excerpt = vb_empty($post_data,'excerpt','show'); 
	$limit = vb_empty($post_data,'excerpt_length');
	if($excerpt==='show'){
	$visualbuilder= get_post_meta(get_the_ID(), 'visualbuilder', true);
	$get_the_excerpt = get_the_excerpt();
 	   if (!empty($visualbuilder)){
 		 $get_the_excerpt= !empty($post->post_excerpt)?$post->post_excerpt:'';

	   }
	  
	
		if(!is_array($get_the_excerpt)&& !empty( $get_the_excerpt)){
 	 
			
			$the_excerpt =  wp_strip_all_tags($get_the_excerpt);
			if ( !empty($limit) && strlen($the_excerpt) > $limit){
				 $content= mb_substr($the_excerpt, 0,$limit).'...';
				 
			}else{
				$content= $the_excerpt;
			}
			if(!empty($content)){?>
			<div class="vb-txt-excerpt"><?php echo esc_html($content);?></div>
			<?php 
			}
			
		}
	}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Orderby Query
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_orderby_query' ) ) {
function vb_orderby_query($data=array()){
  
	$data= vb_isset($data,'date');
	if($data =='today'){
			$date_query = array(array('after' => '1 day ago' )) ;
			
	}else if($data =='week'){
			$date_query = array(array('after' => '1 week ago' )) ;
	}else if($data =='month'){

  			$date_query = array(array('after' => '1 month ago' )) ;
 		
	}else if($data =='quarter'){

  			$date_query = array(array('after' => '3 month ago' )) ;
 		
	} elseif( $orderby =='year'){
			$date_query = array(array('after' => '1 year ago' )) ;
	}else{
 			$date_query='';
	}
	return $date_query;
	
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Meta
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_blog_meta' ) ) {
function vb_blog_meta(){
	global $post_data,$post;
	 
 	$meta = vb_empty($post_data,'meta');
 	$post_meta = vb_empty($post_data,'post_meta','show');

 	$count=0;
	if(!empty($meta) && $post_meta==='show'){
	echo '<ul class="vb-meta-wrap ">';	
	foreach($meta as $key => $value){
		$count++;
		if($count > 1){
			echo wp_kses(vb_meta_separator($post_data,'meta_separator','blog_meta_separator'),vb_kses());
		}
		$type= vb_empty($value,'type');
  		
		if($type==='author'){ 
	 		vb_blog_meta_author($value);
		}elseif($type==='category'){ 
			vb_meta_terms($value,__('Category','visual-builder'),'category','blog_meta_category');
		}elseif($type==='tag'){ 
			vb_meta_terms($value,__('Tag','visual-builder'),'post_tag','blog_meta_tag');
		}elseif($type==='date'){ 
	 		vb_blog_meta_date($value);
		}elseif($type==='time'){ 
	 		vb_blog_meta_time($value);
		}elseif($type==='comments'){ 
	 		vb_blog_meta_comments($value);
		}	
 		
 	 }
	 echo  '</ul>';
	 
	 } 
 
	 
} 
}



	 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Author ID
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_author_id' ) ) {
function vb_author_id($user_id='') {
    $author_url = get_author_posts_url($user_id);
    $author_name = get_the_author_meta('display_name', $user_id);

    if (!empty($author_url) && !empty($author_name)) {
        return '<a href="' . esc_url($author_url) . '">' . esc_html($author_name) . '</a>';
    }

    return '';
}
}
	 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Meta Comments
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_blog_meta_author' ) ) {
function vb_blog_meta_author($data =array(),$preview=''){ 
 	$href='';
	$avatar='';
 	$icon= vb_meta_icon($data,'blog_meta_author');
 	$before= vb_meta_before($data,'blog_meta_author');
  	if(!empty($preview)){
		global $user_ID;
		
  	} else{ 
		$user_ID=get_the_author_meta('ID');
	}
 	$text =vb_author_id( $user_ID );
 	$author_avatar = vb_empty($data,'avatar',vb_element_default('blog_meta_author_avatar'));
	if($author_avatar==='show'){
		$avatar =get_avatar($user_ID,'100');
		$icon= '';
 	} 	
 	echo '<li class="vb-meta-author '.esc_attr($icon).'" >';
	 echo wp_kses($avatar.$before.$text,vb_kses());
	echo '</li>';

}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Meta Date
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_blog_meta_date' ) ) {
function vb_blog_meta_date($data= array(),$preview='') { 

	global $post;
   	$icon= vb_meta_icon($data,'blog_meta_date');
 	$before= vb_meta_before($data,'blog_meta_date');
 	
	$date_format = vb_empty($data,'date_format',vb_element_default('blog_meta_date_format'));
	if($date_format==='1'){
		 $date='F j, Y';
  	}elseif($date_format==='2'){
		 $date='Y-m-d';
	}elseif($date_format==='3'){
		 $date='m/d/Y';
	}elseif($date_format==='4'){
			 $date='d/m/Y';
	}elseif($date_format==='date_format'){
		
		$date=get_option('date_format');
		
	}elseif($date_format==='custom'){
		 $date=vb_empty($data,'date_format_custom',vb_element_default('blog_meta_date_format_custom'));
  	}
  
 	$text=!empty($preview)?wp_date($date):get_the_time($date); 

 	echo '<li class="vb-meta-date '.esc_attr($icon).'" >';
	 echo wp_kses($before.vb_number_replace($text),vb_kses());
	 
	echo '</li>';
 
	
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Meta Time
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_blog_meta_time' ) ) {
function vb_blog_meta_time($data= array(),$preview='') { 

  	$icon= vb_meta_icon($data,'blog_meta_time');
 	$before= vb_meta_before($data,'blog_meta_time');
	
	$time_format = vb_empty($data,'time_format',vb_element_default('blog_meta_time_format'));
	if($time_format==='1'){
		 $time='g:i a';
  	}elseif($time_format==='2'){
		 $time='g:i A';
	}elseif($time_format==='3'){
		 $time='H:i';
	}elseif($time_format==='time_format'){
		
		$time=get_option('time_format');
		
	}elseif($time_format==='custom'){
		 $time=vb_empty($data,'time_format_custom',vb_element_default('blog_meta_time_format_custom'));
  	}
  
 	$text=!empty($preview)?wp_date($time):get_the_time($time); 

 	echo '<li class="vb-meta-time '.esc_attr($icon).'" >';
	 echo wp_kses($before.vb_number_replace($text),vb_kses());
	echo '</li>';
 
	
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Meta Comments
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_blog_meta_comments' ) ) {
function vb_blog_meta_comments($data =array()){ 

  	$icon= vb_meta_icon($data,'blog_meta_comments');
 	$before= vb_meta_before($data,'blog_meta_comments');
	$comments_format=vb_empty($data,'comments_format');
	
	if(!empty($comments_format)){
		$no_comments=vb_empty($data,'no_comments',vb_translate_default('no_comments'));
		$one_comment=vb_empty($data,'one_comment',vb_translate_default('one_comment'));
		$comments=vb_empty($data,'comments',vb_translate_default('comments'));
		$comments_off=vb_empty($data,'comments_off',vb_translate_default('comments_off'));
 	}else{
		$no_comments=vb_translate_default('no_comments');
		$one_comment=vb_translate_default('one_comment');
		$comments=vb_translate_default('comments');	
		$comments_off=vb_translate_default('comments_off');	
		
		 
	}
 
	
	 
 	echo '<li class="vb-meta-comments '.esc_attr($icon).'" >';
		echo esc_html($before);
		ob_start();
		comments_popup_link($no_comments,$one_comment,$comments,'',$comments_off);
		echo wp_kses(vb_number_replace(ob_get_clean()),vb_kses());

	echo '</li>';

		   

}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Badge Category
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_blog_category' ) ) {
function vb_blog_category($item= 1) {
	global $post_data,$post;
	
	$category = vb_empty($post_data,'category_badge','show');
 	$terms = wp_get_post_terms(get_the_ID(),"category");
	    
	ob_start(); 
	
	$class='';
  
 	$count=0;
	
  	if($category ==='show' && !empty($terms)){
		echo '<div class="vb-category-wrap">';
 			foreach ( $terms as $term ) { $count++;  
			echo '<a class="vb-btn-category" href="'.esc_url(get_term_link($term->term_id)).'">'.esc_html( $term->name).'</a>';
	 
			if($count == $item) { 
				break;
			}
			} 
		echo '</div>';
  	}
	 
 	return  ob_get_clean();
}
}

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Read More
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_readmore' ) ) {
 function vb_readmore(){
 	global $post_data;

	$read_more = vb_empty($post_data,'read_more','show');    
	$read_more_text= vb_empty($post_data,'read_more_text',vb_translate_default('read_more'));
 	if($read_more==='show'){
	 ?>
	 <a class="vb-btn-read-more" href="<?php the_permalink();?>"  ><?php echo esc_html($read_more_text);?></a> 
	<?php
	} 
}
}
 