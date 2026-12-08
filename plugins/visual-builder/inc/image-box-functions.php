<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Image Box List
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_image_box_list' ) ) {
function vb_image_box_list($data=''){
	 
 	$post_data='';
  	global $post_data;
 	$post_data=$data; 
 	$post_type = vb_empty($post_data,'post_type');
	
	$layout=vb_empty($post_data,'layout','top');
 	if($layout=='start'){
		vb_image_box_list_start();
			
	}else if($layout=='top'){
		vb_image_box_list_top();
			
	}else if($layout=='end'){
		vb_image_box_list_end();
			
	}else if($layout=='center'){			
		vb_image_box_list_center();
			
	}elseif($layout=='glider_start'){
		vb_image_box_list_glider_start();
			
 	}else if($layout=='glider_top'){
		vb_image_box_list_glider_top();
 				
	}else if($layout=='glider_end'){
		vb_image_box_list_glider_end();
	
	}else if($layout=='glider_center'){
		vb_image_box_list_glider_center();
		
	}else if($layout=='glider_top_start'){
		vb_image_box_list_glider_top_start();
 		
	}else if($layout=='glider_top_end'){
		vb_image_box_list_glider_top_end();
 		
	}else if($layout=='glider_center_start'){
		vb_image_box_list_glider_center_start();
 		
	} else if($layout=='glider_center_end'){
		vb_image_box_list_glider_center_end();
 		
	} else if($layout=='glider_center_top'){ 
 		vb_image_box_list_glider_center_top();
	} 	
  	$post_data='';
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Image Box Module Start
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_image_box_module_start' ) ) {
function vb_image_box_module_start($module=[]){
  	global $post_data;
	$module_data= $post_data;
	
	$post=[];
 	$post = vb_empty($post_data,'post');


	if(vb_empty($module,'second') && vb_empty($post_data,'item_box_second')){
		$post_data['item_box']=vb_empty($post_data,'item_box_second');
	}
 		
 	if(vb_empty($module,'image_size_second')){
		$post_data['image_size']=vb_empty($post_data,'image_size_second');
	}
	 
	if(is_array(vb_empty($post,'image'))){
		$post['image']=vb_empty_2($post,'image','id',vb_empty_2($post,'image','url'));
	}
			   
	$post['image_size'] =vb_empty($post_data,'image_size','full');
	$post['image_stretch'] =vb_empty($post_data,'image_stretch','auto');
	?>
	
    <div class="vb-item vb-aw vb-module-start <?php echo esc_attr(vb_empty($module,'class').' '.vb_item_box_class($post_data));?>">
		<div class="vb-post-image  ">
			<?php if(!empty($post['image'])) vb_element_image($post);?>
			<div class="vb-details vb-aw">
				<?php 
				if(!empty($post['title'])) vb_element_title($post);
				if(!empty($post['excerpt'])) vb_element_excerpt($post);
				if(!empty($post['button'])) vb_element_button($post);
				?>
			</div>
		</div>	
	</div>	
	
	<?php  
	$post_data= $module_data;
 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Image Box Module Top
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_image_box_module_top' ) ) {
function vb_image_box_module_top($module=[]){
  	global $post_data;
	$module_data= $post_data;

 	$post = vb_empty($post_data,'post');

	if(vb_empty($module,'second') && vb_empty($post_data,'item_box_second')){
		$post_data['item_box']=vb_empty($post_data,'item_box_second');
	}

 	if(vb_empty($module,'image_size_second')){
		$post_data['image_size']=vb_empty($post_data,'image_size_second');
	}
	 
	if(is_array(vb_empty($post,'image'))){
		$post['image']=vb_empty_2($post,'image','id',vb_empty_2($post,'image','url'));
	}
			   
	$post['image_size'] =vb_empty($post_data,'image_size','full');
	$post['image_stretch'] =vb_empty($post_data,'image_stretch','auto');
	?>
	
    <div class="vb-item vb-aw vb-module-top <?php echo esc_attr(vb_empty($module,'class').' '.vb_item_box_class($post_data));?>">
		<div class="vb-post-image  ">
			<?php if(!empty($post['image'])) vb_element_image($post);?>
			<div class="vb-details vb-aw">
				<?php 
				if(!empty($post['title'])) vb_element_title($post);
				if(!empty($post['excerpt'])) vb_element_excerpt($post);
				if(!empty($post['button'])) vb_element_button($post);
				?>
			</div>
		</div>	
	</div>	
	
	<?php  
	$post_data= $module_data;
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Image Box Module End
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_image_box_module_end' ) ) {
function vb_image_box_module_end($module=[]){
  	global $post_data;
	$module_data= $post_data;

 	$post = vb_empty($post_data,'post');

	if(vb_empty($module,'second') && vb_empty($post_data,'item_box_second')){
		$post_data['item_box']=vb_empty($post_data,'item_box_second');
	}

 	if(vb_empty($module,'image_size_second')){
		$post_data['image_size']=vb_empty($post_data,'image_size_second');
	}
	 
	if(is_array(vb_empty($post,'image'))){
		$post['image']=vb_empty_2($post,'image','id',vb_empty_2($post,'image','url'));
	}
			   
	$post['image_size'] =vb_empty($post_data,'image_size','full');
	$post['image_stretch'] =vb_empty($post_data,'image_stretch','auto');
	?>
	
    <div class="vb-item vb-aw vb-module-end  <?php echo esc_attr(vb_empty($module,'class').' '.vb_item_box_class($post_data));?>">
		<div class="vb-post-image  ">
			<?php if(!empty($post['image'])) vb_element_image($post);?>
			<div class="vb-details vb-aw">
				<?php 
				if(!empty($post['title'])) vb_element_title($post);
				if(!empty($post['excerpt'])) vb_element_excerpt($post);
				if(!empty($post['button'])) vb_element_button($post);
				?>
			</div>
		</div>	
	</div>	
	
	<?php  
	$post_data= $module_data;
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Image Box Module Center
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_image_box_module_center' ) ) {
function vb_image_box_module_center($module=[]){
  	global $post_data;
	$module_data= $post_data;

 	$post = vb_empty($post_data,'post');
	
 	if(vb_empty($module,'image_size_second')){
		$post_data['image_size']=vb_empty($post_data,'image_size_second');
	}
	 
	if(is_array(vb_empty($post,'image'))){
		$post['image']=vb_empty_2($post,'image','id',vb_empty_2($post,'image','url'));
	}
			   
	$post['image_size'] =vb_empty($post_data,'image_size','full');
	$post['image_stretch'] =vb_empty($post_data,'image_stretch','auto');
	?>
	
    <div class="vb-item vb-aw vb-module-center <?php echo esc_attr(vb_empty($module,'class'));?>">
 		<div class="vb-item-inner  ">   
            <div class="vb-post-image  ">
                <?php if(!empty($post['image'])) vb_element_image($post);?>
                <div class="vb-details vb-aw">
                    <?php 
                    if(!empty($post['title'])) vb_element_title($post);
                    if(!empty($post['excerpt'])) vb_element_excerpt($post);
                    if(!empty($post['button'])) vb_element_button($post);
                    ?>
                </div>
            </div>	
		</div>	
	</div>	
	
	<?php  
	$post_data= $module_data;
} 
}