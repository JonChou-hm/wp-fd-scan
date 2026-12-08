<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Cat Module
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_cat_module_start' ) ) {
function vb_product_cat_module_start($module=[]){
if ( function_exists( "is_woocommerce" ) ) {
 	global $post_data;
	$module_data= $post_data;
if(vb_empty($module,'second') && vb_empty($post_data,'item_box_second')){
		$post_data['item_box']=vb_empty($post_data,'item_box_second');
	}

	if(vb_empty($module,'image_size_second')){
		$post_data['image_size']=vb_empty($post_data,'image_size_second');
	}
	$post=[];
 	$post = vb_empty($post_data,'post');
	?>
	<div class="vb-item vb-aw vb-module-start <?php echo esc_attr(vb_empty($module,'class').' '.vb_item_box_class($post_data,'product'));?>">
	<div class="vb-post-category">
    	<?php vb_product_cat_image($post,$post_data);?>
		<div class="vb-details vb-aw">
     	<?php vb_product_cat_title( $post,$post_data);?>
        </div>
  	</div>
    </div>
	<?php
	$post_data= $module_data;
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Cat Module
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_cat_module_top' ) ) {
function vb_product_cat_module_top($module=[]){
if ( function_exists( "is_woocommerce" ) ) {
 	global $post_data;
	$module_data= $post_data;
if(vb_empty($module,'second') && vb_empty($post_data,'item_box_second')){
		$post_data['item_box']=vb_empty($post_data,'item_box_second');
	}

	if(vb_empty($module,'image_size_second')){
		$post_data['image_size']=vb_empty($post_data,'image_size_second');
	}
	$post=[];
 	$post = vb_empty($post_data,'post');
	?>
	<div class="vb-item vb-aw vb-module-top <?php echo esc_attr(vb_empty($module,'class').' '.vb_item_box_class($post_data,'product'));?>">
	<div class="vb-post-category">
    	<?php vb_product_cat_image($post,$post_data);?>
		<div class="vb-details vb-aw">
     	<?php vb_product_cat_title( $post,$post_data);?>
        </div>
  	</div>
    </div>
	<?php
	$post_data= $module_data;
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Cat Module
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_cat_module_end' ) ) {
function vb_product_cat_module_end($module=[]){
if ( function_exists( "is_woocommerce" ) ) {
 	global $post_data;
	$module_data= $post_data;
	if(vb_empty($module,'second') && vb_empty($post_data,'item_box_second')){
		$post_data['item_box']=vb_empty($post_data,'item_box_second');
	}

	if(vb_empty($module,'image_size_second')){
		$post_data['image_size']=vb_empty($post_data,'image_size_second');
	}
	$post=[];
 	$post = vb_empty($post_data,'post');
	?>
	<div class="vb-item vb-aw vb-module-end <?php echo esc_attr(vb_empty($module,'class').' '.vb_item_box_class($post_data,'product'));?>">
	<div class="vb-post-category">
    	<?php vb_product_cat_image($post,$post_data);?>
		<div class="vb-details vb-aw">
     	<?php vb_product_cat_title( $post,$post_data);?>
        </div>
  	</div>
    </div>
	<?php
	$post_data= $module_data;
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Cat Module
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_cat_module_center' ) ) {
function vb_product_cat_module_center($module=[]){
if ( function_exists( "is_woocommerce" ) ) {
 	global $post_data;
	$module_data= $post_data;
	if(vb_empty($module,'second') && vb_empty($post_data,'item_box_second')){
		$post_data['item_box']=vb_empty($post_data,'item_box_second');
	}

	if(vb_empty($module,'image_size_second')){
		$post_data['image_size']=vb_empty($post_data,'image_size_second');
	}
	$post=[];
 	$post = vb_empty($post_data,'post');
	?>
	<div class="vb-item vb-aw vb-module-center <?php echo esc_attr(vb_empty($module,'class').' '.vb_item_box_class($post_data,'product'));?>">
	<div class="vb-item-inner">
	<div class="vb-post-category">
    	<?php vb_product_cat_image($post,$post_data);?>
		<div class="vb-details vb-aw">
     	<?php vb_product_cat_title( $post,$post_data);?>
        </div>
  	</div>
    </div>
    </div>
	<?php
	$post_data= $module_data;
}
}
}


/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Image
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_product_cat_image' ) ) {
function vb_product_cat_image($term,$data=[]) { 
if ( function_exists( "is_woocommerce" ) ) {
		
	$img='img';
	
 	$image=vb_empty($data,'image','show');
	if($image==='show'){
		
		
 			$image_size = vb_empty($data,'image_size','full');    
			$thumbnail_id = get_term_meta( $term->term_id, 'thumbnail_id', true );
 			$thumbnail= wp_get_attachment_image_src( $thumbnail_id, $image_size );
			
			$the_permalink =  get_term_link( $term );
			$class='vb-img-'.vb_empty($data,'image_stretch',vb_element_default('product_cat_image_stretch'));
			$term_name=!empty($term->name)?$term->name:'';
			if(!empty($thumbnail[0])){
			?>
				<div class="vb-img-category vb-aw <?php echo esc_attr($class);?>" > 
					<div class="vb-image-stretch">
					 <a <?php if(!empty($the_permalink)){?>href="<?php echo esc_url($the_permalink) ?>"  <?php } ?> >
                     <?php echo wp_kses("<{$img} src='{$thumbnail[0]}' atl='{$term_name}'   >",vb_kses());?>
 					</a>
					</div>
 				 </div>
			<?php
			}
		}
		
		 
	
	
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Cat Image
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_cat_image' ) ) {
function vb_product_cat_image($term,$data=[]) {
	
if ( function_exists( "is_woocommerce" ) ) {
 
 	$category_title=vb_empty($data,'category_title','show');
 	if($category_title=='show'){
		$term_link = get_term_link( $term );
  		$html_tag = vb_empty($data,'category_title_tag','h3');    
		$title=!empty($term->name)?$term->name:'';
 		$count='';
		$category_count=vb_empty($data,'category_count','show');
		if($category_count==='show'){
			$count=' <div class="vb-category-count">(' . esc_html( $term->count ) . ')</div>';
		}
 		?>
		<?php echo wp_kses('<'.$html_tag.'  class="vb-tl-title"><a href="'.$term_link.'">'.esc_html($title).$count.'</a></'.$html_tag.'>',vb_kses());
 		
	}
		
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Cat Title
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_cat_title' ) ) {
function vb_product_cat_title($term,$data) {
if ( function_exists( "is_woocommerce" ) ) {
 	
 	$category_title=vb_empty($data,'category_title','show');
 	if($category_title=='show'){
		$term_link = get_term_link( $term );
  		$html_tag = vb_empty($data,'category_title_tag','h3');    
		$title=!empty($term->name)?$term->name:'';
 		$count='';
		$category_count=vb_empty($data,'category_count','show');
		if($category_count==='show'){
			$count=' <div class="vb-category-count">(' . esc_html( $term->count ) . ')</div>';
		}?>
		<?php echo wp_kses('<'.$html_tag.'  class="vb-tl-title"><a href="'.$term_link.'">'.esc_html($title).$count.'</a></'.$html_tag.'>',vb_kses());
 		
		}
		
	}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Cat Tems Args
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( ! function_exists( 'vb_product_cat_terms_args' ) ) {
function vb_product_cat_terms_args( $data = [] ) {
if ( function_exists( "is_woocommerce" ) ) {

	$posts_per_page = vb_empty($data, 'posts_per_page');
	$source         = vb_empty($data, 'source');
	$categories     = vb_empty($data, 'categories');
	$parent         = vb_empty($data, 'parent');
	$orderby        = vb_empty($data, 'orderby');
	$order          = vb_empty($data, 'order');
	$hide_empty     = vb_empty($data, 'hide_empty');

	$args = array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => $hide_empty ? true : false,
		'orderby'    => $orderby ? $orderby : 'name',
		'order'      => $order ? $order : 'ASC',
		'number'     => $posts_per_page ? intval($posts_per_page) : 6,
	);

	switch ( $source ) {
		case 'by_id':
			if ( ! empty( $categories ) && is_array( $categories ) ) {
				$args['include'] = $categories;
			}
		break;

		case 'by_parent':
			if ( $parent !== '' ) {
				$args['parent'] = intval( $parent );
			}
		break;

	case 'current_subcategories':
		if ( is_product_category() ) {
		$current_term = get_queried_object();
			if ( $current_term instanceof WP_Term ) {
				$args['parent'] = $current_term->term_id;
			}
		}
		break;
 		default:
		$args['parent'] = 0;
		break;
	}

	return $args;
}
}
}