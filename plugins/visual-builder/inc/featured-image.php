<?php
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Featured Image
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_featured_image' ) ) {
function vb_featured_image ($data){ 

	$featured_image = vb_empty($data,'featured_image');
	
	if($featured_image=='show' && empty(vb_mobile())){
		
		$featured_image_type = vb_empty($data,'featured_image_type');
		
		if( !function_exists( 'vs_slider_config' ) && $featured_image_type=='slider' ) {
		}else{
		
		?>
			
		<div class="vb-featured-image">
			<div class="vb-featured-image-wrap"  >
			<div class="vb-featured-image-item"  >
			<div class="vb-post-featured-image"  >
			<div class="vb-featured-image-inner">
				<?php 
				if($featured_image_type=='slider'){
					vb_featured_image_slider($data);
				}else{
					vb_featured_image_image($data);
				} ?>
			</div>	 
			</div>	 
			</div>	 
			</div>
		</div>
	<?php 
 	} 
	}
 
} 
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Featured Image Image
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_featured_image_slider' ) ) {
function vb_featured_image_slider($data,$class=''){
	global $post;
if(  function_exists( 'vs_slider_config' ) ) {
	echo wp_kses(vs_slider_config(vb_empty($data,'featured_image_slider')),vb_kses());
}
 
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Featured Image Image
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_featured_image_image' ) ) {
function vb_featured_image_image( $data=false,$ratio='') {
	$img="img";
	if(vb_empty($data,'featured_image_type')==='src'){
		$image_src = vb_empty($data,'featured_image_src');
		$alt ='';
		$width ='';
		$height ='';
	}else{
		$image_id = vb_empty($data,'featured_image_image');
		if(is_array($image_id)){
			$image_id = vb_empty($image_id,'id');
		}
		$image_size = vb_empty($data,'featured_image_image_size','full');
		$image =  wp_get_attachment_image_src($image_id, $image_size);
		
		$alt = get_post_meta( $image_id, '_wp_attachment_image_alt', true );
		$image_src = vb_isset($image,0);
		$width =vb_empty($image,1);
		$height =vb_empty($image,2);
		
	 
		$image_full =  wp_get_attachment_image_src($image_id, 'full');
		$image_full_src = vb_isset($image_full,0);
		
		if(strpos($image_id,'http')!==false){
			$image_src =$image_id;
			$image_full_src =$image_id;
		}
	}
	
 
	if(!empty($data['featured_image_link']['url'])){
		$link_attr =' href="'.$data['featured_image_link']['url'].'" ';
	}
 	?>
    
     
     <figure class="vb-img-featured  vb-img-height"> 
 		<div class="vb-image-stretch">
			<?php
			if(!empty($link_attr)) echo '<a '.wp_kses($link_attr,vb_kses()).' >';
				 echo wp_kses("<{$img} src='{$image_src}' width='{$width}' height='{$height}' alt='{$alt}'  >",vb_kses());
            if(!empty($link_attr))echo '</a>'; 
			?>
           </div>
	 
  	</figure>
 	<?php
}
}
 