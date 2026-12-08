<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	story Module 1
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																story Thumb
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_story_image' ) ) {
function vb_post_story_image($data,$html='') {
	global $data;
 	$image = vb_empty($data,'image','show');    
	
	$image_size = vb_empty($data,'image_size','full');    

	if($image ==='show' && has_post_thumbnail()){
		
 		global $post;
		
		$thumb =  'full' ; 
  		$style='';
  		
		$thumbnail= wp_get_attachment_image_src( get_post_thumbnail_id( $post->ID ), $image_size );
		$the_permalink = get_permalink();
		$class='vb-img-'.vb_empty($data,'image_stretch',vb_element_default('story_image_stretch'));

 		if(!empty($thumbnail[0])){
 		?>
            <div class="vb-img-story vb-aw <?php echo esc_attr($class);?>" > 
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

																story Title
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_story_title' ) ) {
function vb_post_story_title($data=[]) {
 
	$post_title = vb_empty($data,'post_title','show');    
 	$limit = vb_empty($data,'post_title_length');    
	$html_tag = vb_empty($data,'post_title_tag','h3');
 	if($post_title==='show'){
		$the_title = wp_strip_all_tags(get_the_title());
		if ( !empty($limit) && strlen($the_title) > $limit){
			 $content= mb_substr($the_title, 0,$limit).'...';
			 
		} else {
			$content= $the_title;
			$dots='';
		}
		?>
		<?php echo wp_kses('<'.$html_tag.'  class="vb-tl-title"><a>'.esc_html($content).'</a></'.$html_tag.'>',vb_kses());
 	 	
	}
}
}


/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																story Title
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_story_inner' ) ) {
function vb_story_inner($data=[]) {
  	$type = vb_meta_empty('type','image');
	$class='';
	$attr='';
	if(vb_empty($data,'story_auto')){
		$class.=' vb-story-auto ';
		$attr.=' duration="'.vb_empty($data,'story_duration',10000).'" ';
 	};
 	?>	 

	<div class="vb-story-inner <?php echo esc_attr($class);?>" <?php echo wp_kses($attr,vb_kses());?>>
		<?php
        if($type==='image'){
            vb_story_image();
        }elseif($type==='video'){
            vb_story_video($data);
        }?>
    
    	<div class="vb-story-details">
    	<div class="vb-story-details-content">
        <?php vb_story_title($data);?>
        <?php vb_story_excerpt($data);?>
		</div>
        <?php if(vb_empty($data,'story_like','show')==='show'){?>
            <div class="vb-story-details-meta"><?php vb_post_like(); ?></div>
        <?php }?>
		</div>
 
    </div>
	<?php vb_story_button($data);?>
	<?php
}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																story Title
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_story_image' ) ) {
function vb_story_image() {
   	 
	 
	$image = vb_meta('image');
	$image_id = vb_empty($image,'id');

 	$attachment =  wp_get_attachment_image_src($image_id,'full');
 	
 	$image_src = vb_isset($attachment,0);
   
   
	if(strpos($image_id,'http')!==false){
		$image_src =$image_id;
  	}	 
if(!empty($image_src)){
 		?>
            <div class="vb-story-image"  vb-src="<?php echo esc_url($image_src);?>"></div>
		<?php
		}
	
	
  
}
}




/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																story Title
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_story_video' ) ) {
function vb_story_video($data=[]) {
   	 
	 
	$video = vb_meta('video');
	$video_id = vb_empty($video,'id');
  	$video_src =  wp_get_attachment_url($video_id);
	$class='';
 
 	if(strpos($video_id,'http')!==false){
		$video_src =$video_id;
  	}	 
  
  
	
 	if(!empty($video_src)){
 		?>
		<div class="vb-story-video" vb-src="<?php echo esc_url($video_src);?>" ></div>
		<?php
	}
	 
  
}
}


/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																story Title
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_story_title' ) ) {
function vb_story_title($data=[]) {


	$title = vb_meta_empty('title');    
 	$limit = vb_empty($data,'story_title_length');    
 	if(!empty($title)){
		$the_title = wp_strip_all_tags($title);
		if ( !empty($limit) && strlen($the_title) > $limit){
			 $content= mb_substr($the_title, 0,$limit).'...';
			 
		} else {
			$content= $the_title;
			$dots='';
		}
		echo wp_kses('<h3 class="vb-tl-story-title">'.esc_html($content).'</h3>',vb_kses());
		
 	}
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																story Title
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_story_excerpt' ) ) {
function vb_story_excerpt($data=[]) {


	$excerpt = vb_meta_empty('excerpt');    
 	$limit = vb_empty($data,'story_excerpt_length');    
 	if(!empty($excerpt)){
		$the_excerpt = wp_strip_all_tags($excerpt);
		if ( !empty($limit) && strlen($the_excerpt) > $limit){
			 $content= mb_substr($the_excerpt, 0,$limit).'...';
			 
		} else {
			$content= $the_excerpt;
			$dots='';
		}
		echo wp_kses('<p class="vb-txt-story-excerpt">'.esc_html($content).'</p>',vb_kses());
		
 	}
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																story Title
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_story_button' ) ) {
function vb_story_button($data=[]) {
	$button = vb_meta_empty('button');
	$link = vb_meta_empty('link');
   if(!empty($button)){
 	?><a class="vb-btn-story-button " <?php echo wp_kses(vb_element_url($link),vb_kses());?>><?php echo esc_html($button);?></a><?php
   }
} 
}