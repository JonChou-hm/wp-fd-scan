<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Search
 
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_search' ) ) {
function vb_search($data =array()) {
	
	$search_post_type= vb_empty($data,'search_post_type');
	$search_placeholder= vb_empty($data,'search_placeholder','show');	
	$search_ajax= vb_empty($data,'search_ajax');
	
	$placeholder_text='';
	
	if($search_placeholder =='show'){
		$placeholder_text = vb_empty($data,'search_placeholder_text',vb_translate_default('search_'));
 	}

	$post_type_html='';
  	if($search_post_type==='product' || $search_post_type==='post') {
 		$post_type_html='<input type="hidden" name="post_type" value="'.$search_post_type.'">';
     }    	 
	 
	$category_html='';
	if($search_post_type=='product'){
		$search_category= vb_empty($data,'search_category');
		if($search_category==='show'){
 		if(   function_exists ( "is_woocommerce" ) ){
			$category =vb_nav_search_product_cat($data);
			$category_html='<select name="product_cat" >';
			if(!empty($category) && is_array($category) ){
			foreach($category as $category_key=> $category_value){
				$category_html.='<option  value="'.esc_attr($category_key).'" >'.esc_html($category_value).'</option>';
			}
			}
			$category_html.='</select>'; 
						
		}
	 }
	}
	
	$button_html='';
 	$button_text='';
	$search_button= vb_empty($data,'search_button');
 
	if($search_button=='text') {
 		$button_text = vb_empty($data,'search_button_text');
		$button_html='<button type="submit" class="vb-search-button-text" >'.esc_html($button_text).'</button>';
		
 	 }else{
 		$search_button_icon = vb_empty($data,'search_button_icon','vbicon-search-1');
		$button_html='<button type="submit " class="vb-search-button-icon '.esc_attr(vb_icon_return($search_button_icon)).'"  ></button>';


  	} 
	$search_layout= vb_empty($data,'search_layout',vb_element_default('search_layout'));

	$search_layout_class='';
	if(in_array($search_layout,['layout_4','layout_2','layout_3'])){
		$search_layout_class= 'vb-search-'.$search_layout; 
	}
 	 
	?>
        
	<div class="vb-search-wrap <?php echo esc_attr($search_layout_class);?>">
	
		<form  method="get" class="vb-search " action="<?php echo esc_url(home_url( '/') );?>">
            
			<?php echo wp_kses($category_html,array('select' => array('name' => true),'option' => array('value' => true)));?>
			<?php  echo wp_kses($post_type_html,['input'=>['type' => true,'name' => true,'value' => true]]);?>
 			<input type="text" name="s"  value=""autocapitalize="none" autocomplete="off" autocorrect="off"   placeholder="<?php echo esc_attr($placeholder_text);?>" />
             <?php if(!empty($search_ajax)){ ?>
			<div class="vb-search-ajax-close"></div>
            <?php }?>
 			<?php echo wp_kses($button_html,['button'=>['type' => true,'class' => true]]);?>
  
		</form>
             <?php if(!empty($search_ajax)){ ?>
		<div class="vb-search-ajax-drop vb-drop-box"><div class="vb-search-ajax"></div></div>
        <?php }?>
	</div>	 
    
    <?php
} 
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																		 Nav Search Product Cat
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_nav_search_product_cat' ) ) {
function vb_nav_search_product_cat($data='') {

 	$options_product = array();
	$search_category_text= vb_empty($data,'search_category_text',vb_header_default('search_category_text'));
	$options_product_obj = get_categories('taxonomy=product_cat&type=product&hide_empty=0');	
	$options_product['']= $search_category_text;  
	if(!empty($options_product_obj) && is_array($options_product_obj) ){
 	foreach ($options_product_obj as $product) {
    	$options_product[$product->slug] = $product->cat_name;
	}
	}
	return $options_product;
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																		Search Ajax
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_search_ajax' ) ) {
add_action('wp_ajax_nopriv_vb_search_ajax', 'vb_search_ajax');
add_action('wp_ajax_vb_search_ajax', 'vb_search_ajax');
function vb_search_ajax() {
	 
	$data=array(
 		'post_type'			=>'product',
 		'tbox_text'			=>'',
 		'posts_per_page'	=> 8,
  		'none_ajax'			=>true,
		
 		'image'				=>'show',
 		'image_size'		=>'thumbnail',
 		'post_title'		=>'show',
 		'post_title_tag'	=>'h3',
		
  		'search'			=>$_POST['search'],
  		'category'			=>$_POST['cats'],
		
 		'price'				=>'hide',
 		'excerpt'			=>'hide',
 		'post_meta'			=>'show',
 		'meta'				=> ['product_cat'=>['type'=>'category','count'=>'5']],
		 
 		'rating'			=>'hide',
 		'sale_type'			=>'hide',
 		'featured_type'		=>'hide',

 		'addcart'			=>'hide',
 		'addwish'			=>'hide',
 		'addcompare'		=>'hide',
 		'instock'			=>'hide',
 		'outofstock'		=>'hide',
 		'backorder'			=>'hide',

 		'layout'			=>'start',
 		'layout_tablet'		=>'start',
 		'layout_mobile'		=>'start',
 		'grid'				=>'1',
 		'grid_tablet'		=>'1',
 		'grid_mobile'		=>'1',
	 
 		'box'				=>'none',
 		'item_box'			=>'none',
 	);
	
	$args=array(
		'key'				=> 'product-ajax',
		'id'				=> 'product' ,
		'data'				=> $data,
  	);	  
		  
     echo '<div class="vb-el-product-ajax vb-element-product vb-aw">';
	 $query = vb_query($data);
 	if( $query->have_posts() ) : 
	vb_product_config($args);
	else:
	echo '<div class="no-results-text">'.esc_html(vb_translate_default('sorrynoresults')).'</div>';
	endif;
 	echo '</div>';
}
}
