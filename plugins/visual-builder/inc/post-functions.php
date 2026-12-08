<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-list.php'; 
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-list-start.php'; 
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-list-end.php'; 
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-list-top.php'; 
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-list-center.php'; 
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-list-top_start.php'; 
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-list-top_end.php'; 
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-list-center_start.php'; 
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-list-center_end.php'; 
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-list-center_top.php';
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-list-carousel.php'; 
 
include_once VISUALBUILDER_PATH . 'inc/post-layout/post-module.php'; 

if( ! function_exists( 'vb_post_list' ) ) {
function vb_verify_secure_data($base64, $sign) {
    $expected = hash_hmac('sha256', $base64, vb_get_secret_key());
    return hash_equals($expected, $sign);
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Post List
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

if( ! function_exists( 'vb_post_list' ) ) {
function vb_post_list($data=''){
	
 	if(!empty(filter_input(INPUT_POST, 'post_ajax', FILTER_VALIDATE_BOOLEAN))){ 
 		
		if ( !isset($_POST['_wpnonce']) ) {
		if ( wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'vb_nonce') ) {
			return;  
		}
		}
		
		$base64= !empty($_POST['base64'])?sanitize_text_field(wp_unslash($_POST['base64'])):'';
		$secret_key= !empty($_POST['secret_key']) ? sanitize_text_field(wp_unslash($_POST['secret_key'])):'';
   
		if (!vb_verify_secure_data($base64, $secret_key)) {
		return;
   		}else{
  			$data =vb_decode(vb_validate_decode_code(wp_unslash(base64_decode($base64))),'dt');
			$tab_key= !empty($_POST['tab_key']) ? sanitize_text_field(wp_unslash($_POST['tab_key'])):'';
 			$data=vb_date_tab($data,$tab_key);
  		}
		ob_start();  
	}
 	 $post_data='';
  	global $post_data;
 	$post_data=$data; 
 
	$count=vb_post_count();
  	$query = vb_query($post_data);
  	if( $query->have_posts() ) : 
	while ( $query->have_posts() ) : $query->the_post();
		$count++;
		
		vb_post_layout($count);
  	endwhile; 
	endif; 	
	vb_post_after($count);
	 
	if(!empty(filter_input(INPUT_POST, 'post_ajax', FILTER_VALIDATE_BOOLEAN))){ 
	    $html_output = ob_get_clean(); 
 		$pageNumber = !empty($_POST['pageNumber']) ?(int) $_POST['pageNumber']:1;
 		$max_page =vb_query($post_data)->max_num_pages;
		 $is_last_page = ($max_page === $pageNumber);

        wp_send_json_success([
            'html' => $html_output,
           'last_page' => $is_last_page,
        ]);
        wp_die();
	}
  	$post_data='';

}
 
add_action('wp_ajax_nopriv_vb_post_list', 'vb_post_list');
add_action('wp_ajax_vb_post_list', 'vb_post_list'); 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																	Start
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 



/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																	Date Ajax
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_date_ajax' ) ) {
function vb_date_ajax($data=array()){
	
	if(empty($data['none_ajax'])){
	$data['max_page']=vb_query($data)->max_num_pages;
	$tab=vb_empty($data,'tab');
	$tabs=vb_empty($data,'tabs');
	
	if(!empty($tab) && !empty($tabs) &&  is_array($tabs)  ){
	foreach ($tabs as  $key => $value) : 
		$tab_data = array_replace($data, $value);
 		$data['tabs'][$key]['max_page']=vb_query($tab_data)->max_num_pages;

	endforeach;
	} 
		 
  	$base64 = base64_encode(vb_encode(vb_removeEmptyValues($data),'dt'));
	$signature = hash_hmac('sha256', $base64, vb_get_secret_key());
	 	 
	echo '<div class="vb-data-ajax"  secret-key="'.esc_attr($signature).'">'.esc_html($base64).'</div>';
 
	}
 
}
}

if( ! function_exists( 'vb_date_tab' ) ) {
function vb_date_tab($data=[],$tab_key=''){
 	
	if($tab_key!=='all' && !empty($tab_key) ){
		$tab_data= $data['tabs'][$tab_key];
		$data=array_replace($data,$data['tabs'][$tab_key]);
	}
	return $data;
		
 
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																	tabs
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_tab_class' ) ) {
function vb_tab_class($data=array()){
	$class="";
	if(vb_empty($data,'tab') && vb_empty($data,'tabs')){
		if(empty($data['none_ajax'])){
		$class="vb-ajax-tabs";
		}
		if(vb_empty($data,'disable_ajax')){
		$class="vb-item-tabs";
		}
	
	}
	 return $class;

} 
} 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																	Date Qurey
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_qurey_tabs' ) ) {
function vb_qurey_tabs($data=array()){
	$array=[];
 	$all=array('all'=>[]);
	if(vb_empty($data,'tab') && vb_empty($data,'disable_ajax')){
  		$tabs=vb_empty($data,'tabs',[]);
	}else{
		$tabs=[];
	}
	$array = $all + $tabs;
 	return $array;

} 
} 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																	Date Qurey
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_item_wrap_class' ) ) {
function vb_item_wrap_class($data=array(),$tab_key='',$count=''){
	$class='';
	if(vb_empty($data,'tab')){
		if( vb_empty($data,'tabs') && vb_empty($data,'disable_ajax')){
		if($count===1){
			$class='vb-item-wrap-active';
		}
		
		$class.=' vb-item-wrap-'.esc_attr($tab_key);
		}
	}
	return $class;
} 
} 
 /********************************************************************************************************************************************
******************************************************************************************************************************************************

																Title Box
																		
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_tbox') ) {
function vb_tbox($data='',$id='',$position=''){
 	$layout=vb_empty($data,'tbox_wrap_layout','layout_1');
	if(($position=='' && $layout=='layout_4')|| ($position =='side' && $layout=='layout_1')){
		return;
	}
	$tbox_wrap_align=vb_empty($data,'tbox_wrap_align',vb_element_default('tbox_wrap_align'));
	
	$tbox_wrap_align_class=in_array($tbox_wrap_align,['start','center'])?'vb-tbox-wrap-'.$tbox_wrap_align:'';

 	if($position=='' && in_array($layout,['layout_1','layout_2','layout_3']) || $position=='side' && $layout=='layout_4'  ){
		$default_tbox_icon_type=!empty($id)?vb_element_default($id.'_tbox_icon_type'):'';
		$default_tbox_icon=!empty($id)?vb_element_default($id.'_tbox_icon'):'';
		$default_tbox_image=!empty($id)?vb_element_default($id.'_tbox_image'):'';
  		$tbox_text=vb_empty($data,'tbox_text');
		$tbox_class='';
		$tbox_style='';
		$tbox_icon_type=vb_empty($data,'tbox_icon_type',$default_tbox_icon_type);
		if($tbox_icon_type==='icon'){
			$tbox_class= vb_icon_return(vb_empty($data,'tbox_icon',$default_tbox_icon));
	
		}elseif($tbox_icon_type==='image'){
			$tbox_image=vb_var_image(vb_empty($data,'tbox_image',$default_tbox_image));
			$tbox_class=!empty($tbox_image)?'vb-icon-img':'';
			$tbox_style=vb_var('--vb-tl-icn-img',$tbox_image);
		}
		$tbox_style=!empty($tbox_style)?' style="'.$tbox_style.'" ':'';
		
		$tbox_tag=vb_empty($data,'tbox_tag','h3');
 		
	}
	
	
	
 	if(($position=='' && $layout=='layout_1') || ($position=='side' && in_array($layout,['layout_2','layout_3','layout_4'])) ){
	
		$tab=vb_empty($data,'tab') ;
 		$tabs=vb_empty($data,'tabs');
		
		$tab_all_class='';
		$tab_all_style='';
		$tab_all_text=vb_empty($data,'tab_all_text',vb_translate_default('all'));
		$tab_icon_type=vb_empty($data,'tab_icon_type',vb_element_default('tab_icon_type'));
		if($tab_icon_type==='icon'){
			$tab_all_class= vb_icon_return(vb_empty($data,'tab_all_icon'));
		}elseif($tab_icon_type==='image'){
			$tab_all_image=vb_var_image(vb_empty($data,'tab_all_image'));
			$tab_all_class=!empty($tab_all_image)?'vb-icon-img':'';
			$tab_all_style=vb_var('--vb-tl-icn-img',$tab_all_image);
		}
		$tab_all_style=!empty($tab_all_style)?' style="'.$tab_all_style.'" ':'';
	 
	}
	
 	if(($position=='' && in_array($layout,['layout_1','layout_2'])) || ($position=='side' && in_array($layout,['layout_3','layout_4'])) ){

		$view_all_class='';
		$view_all_style='';
		 
		$view_all=vb_empty($data,'view_all');
		$view_all_text=vb_empty($data,'view_all_text',vb_translate_default('view_all'));
		$view_all_icon_type=vb_empty($data,'view_all_icon_type',vb_element_default('view_all_icon_type'));
		if($view_all_icon_type==='icon'){
			$view_all_class= vb_icon_return(vb_empty($data,'view_all_icon'));
		}elseif($view_all_icon_type==='image'){
			$view_all_image=vb_var_image(vb_empty($data,'view_all_image'));
			$view_all_class=!empty($view_all_image)?'vb-icon-img':'';
			$view_all_style=vb_var('--vb-btn-icn-img',$view_all_image);
		}
		$view_all_style=!empty($view_all_style)?' style="'.$view_all_style.'" ':'';
		
		$view_all_link=array();
		$view_all_link =vb_empty($data,'view_all_link',array());
		
		if(empty($view_all_link['url'])){
			 $view_all_link['url'] =vb_query($data,'',true);
		}
	}
		
	$attr_max_page='';
	$class_max_page='';
 
	if(vb_empty($data,'tab') && vb_empty($data,'tabs') && vb_empty($data,'disable_ajax')){
		$max_page =vb_query($data)->max_num_pages;
 		$attr_max_page ='data-max-page="'.$max_page.'"';
		$class_max_page=$max_page < 2 ? 'vb-load-more-hide ':'';
	}
	$position_class='';
 	if($position=='side'){
 		$position_class='vb-tbox-side';
		$tbox_side_height=vb_empty($data,'tbox_side_height',vb_element_default('tbox_side_height'));
		$position_class.=$tbox_side_height=='full'? ' vb-tbox-side-full':'';
	}
 	 
  	if(!empty($tbox_text) ||  (!empty($tab) && !empty($tabs) &&  is_array($tabs) ) ||  !empty($view_all) ){
  	echo '<div class="vb-tbox-wrap  '.esc_attr($position_class).' '.esc_attr($tbox_wrap_align_class).'">';
		 
		if(!empty($tbox_text)){
			echo '<div class="vb-tbox-main">';
			echo wp_kses('<'.$tbox_tag.' class="vb-tl-tbox '.esc_attr($tbox_class).'" '.$tbox_style.'>',vb_kses());
			 
 			echo wp_kses($tbox_text,vb_kses());
			echo wp_kses('</'.$tbox_tag.'>',vb_kses());
			echo '</div>';
 		}
 
        if(!empty($tab) && !empty($tabs) &&  is_array($tabs)  ){
  		echo '<div class="vb-tabs-list">';
  		echo '<ul class="vb-tabs">';
		 
		 
		 		echo '<li class="vb-tl-tab vb-tab-active '.esc_attr($tab_all_class.' '.$class_max_page).'"  tab-key="all"  '.wp_kses($attr_max_page.$tab_all_style,vb_kses()).'>';
  				   echo esc_html($tab_all_text);
 			   echo '</li>';
		 
		 
                foreach ($tabs as  $key => $value) : 
				
					$tab_class='';
 					$tab_style='';
					$tab_text = vb_empty($value,'tab_text');
					$$tab_icon_type = vb_empty($value,'tab_icon_type',$tab_icon_type);
					
					if($tab_icon_type==='icon'){
						$tab_class= vb_icon_return(vb_empty($value,'tab_icon'));
 
					}elseif($tab_icon_type==='image'){
						$tab_image=vb_var_image(vb_empty($value,'tab_image'));
						$tab_class=!empty($tab_image)?'vb-icon-img':'';
						$tab_style=vb_var('--vb-tl-icn-img',$tab_image);
					}
 					$tab_style=!empty($tab_style)?' style="'.$tab_style.'" ':'';
					
					if(is_array($value)){
					$data=array_replace($data,$value);
					}
					$attr_tab_max_page='';
					$class_tab_max_page='';
					if(vb_empty($data,'disable_ajax')){
						$tab_max_page = vb_empty($data,'disable_ajax')?vb_query($data)->max_num_pages:1;
 						$attr_tab_max_page ='data-max-page="'.$tab_max_page.'"';
						$class_tab_max_page=$tab_max_page < 2 ? 'vb-load-more-hide ':'';
					}
  
					echo '<li class="vb-tl-tab '.esc_attr($tab_class.' '.$class_tab_max_page).'" tab-key="'.esc_attr($key).'" '.wp_kses($attr_tab_max_page.$tab_style,vb_kses()).'>';
 						echo  esc_html($tab_text);
 			  		 echo '</li>';
				endforeach;
                
			echo '</ul>';
		echo '</div>';
 		 
		} 
	 
	  		
		if(!empty($view_all)){
          		echo wp_kses('<a class="vb-btn-view-all '.esc_attr($view_all_class).'" '.vb_element_url($view_all_link).' '.$view_all_style.' >',vb_kses());
				echo esc_html($view_all_text);
 				echo '</a>';
			}
			
			 if(($position=='' && in_array($layout,['layout_1','layout_2','layout_3'])) || ($position=='side' && in_array($layout,['layout_4'])) ){
			if( vb_empty($data,'arrows_position',vb_element_default('arrows_position'))==='tbox'){
  				vb_arrows($data);
			} 
			}
           
 
	echo '</div>';
		 
	}
	
}
}


/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																	Qurey
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_query' ) ) {
function vb_query($data=array(),$pagenumber= false,$archive_link=false){
  
	if( vb_empty($data,'archive')){
	$page =get_query_var('paged') ? get_query_var('paged') : 1;
	}elseif(!empty($pagenumber)|| vb_empty($data,'pagination_type')==='page_numbers' ){
   		$page = is_front_page() ? get_query_var( 'page') :get_query_var( 'paged');
	}else{
		$pageNumber= wp_unslash(filter_input(INPUT_POST, 'pageNumber', FILTER_VALIDATE_INT));
   		$page = !empty($pageNumber)?$pageNumber : 1;
 	}

	$args['paged']=$page; 
   	$args['posts_per_page']=vb_empty($data,'posts_per_page',6);
 	
	$post_type=vb_empty($data,'post_type');
	$args['post_type'] = $post_type;
	$archive_args['post_type'] =  $post_type;
	$meta_key='meta_key';
	$meta_query='meta_query';
	$post_not_in='post__not_in';
	$tax_query='tax_query';
 	 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Product
																		
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

 

	if($post_type=='product'){
 		$product_category = vb_empty($data,'category');
		$product_brand= vb_empty($data,'brand');
 
		$product_orderby = vb_empty($data,'orderby');
		$product_order= vb_empty($data,'order');
 				
 
 		$args['post_type']= 'product';
		$search=vb_empty($data,'search');
		if(isset($search)){
		$args['s']= $search;
		}
 


		if(is_array($product_category)){
			 if(!empty($product_category[0])){
				unset($product_category[0]);
			}
			$args['product_cat']=implode(", ", array_keys($product_category));
			if(!empty($product_category)){
			$archive_args['product_cat'] = implode(", ", array_keys($product_category));
			}
		}else{
			  
			$args['product_cat']=$product_category;
			if(!empty($product_category)){
			$archive_args['product_cat'] = $product_category;
			}
		} 
 			


		if(is_array($product_brand)){
			 if(!empty($product_brand[0])){
				unset($product_brand[0]);
			}
			$args['product_brand']=implode(", ", array_keys($product_brand));
			if(!empty($product_brand)){
			$archive_args['product_brand'] = implode(", ", array_keys($product_brand));
			}
		}else{
			  
			$args['product_brand']=$product_brand;
			if(!empty($product_brand)){
			$archive_args['product_brand'] = $product_brand;
			}
		} 
		
		$args['orderby']= $product_orderby.' date';
		$archive_args['orderby'] = $product_orderby.' date';
		if(!empty($product_orderby)){
			
			if($product_orderby== 'popularity'){
 				$args['orderby'] =   'meta_value_num date';
				$args[$meta_key] =   'total_sales';
				$archive_args['orderby'] = 'popularity';
				
			}elseif($product_orderby== 'rating'){
				$args['orderby'] =   'meta_value_num date';
				$args[$meta_key] =   '_wc_average_rating';
				$archive_args['orderby'] = 'rating';
			}elseif($product_orderby== 'price'){
				$args['orderby']= 'meta_value_num date';
				$args['meta_key'] = '_price';
 				$args['meta_query']     =  WC()->query->get_meta_query();
				$args['tax_query']      =  WC()->query->get_tax_query();   
 				$archive_args['orderby'] = 'price';
 
			}elseif($product_orderby== 'featured'){
				$args[$tax_query] = array(array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => 'featured',
					),);
					
				$args['orderby']='date';

			}elseif($product_orderby== 'onsale'){
					$args[$meta_query]	=array(
						'relation' => 'OR',
								array( 
									'key'           => '_sale_price',
									'value'         => 0,
									'compare'       => '>',
									'type'          => 'numeric'
								),
								array( 
									'key'           => '_min_variation_sale_price',
									'value'         => 0,
									'compare'       => '>',
									'type'          => 'numeric'
								)
							);
				 
					$args['orderby']='date';
					
			}elseif($product_orderby== 'onsale_variation'){
				
				if(function_exists('is_woocommerce')){
	 				$args[$meta_query] = WC()->query->get_meta_query();
 					$args['post__in'] = array_merge( array( 0 ), wc_get_product_ids_on_sale() );
				}
				$args['orderby']='date';
					
			}elseif($product_orderby== 'stock'){
				
				$args[$meta_query]  = array(
				array(
					'key' => '_stock_status',
					'value' => 'instock'
				),
				array(
					'key' => '_backorders',
					'value' => 'no'
				)
				
				);
				$args['orderby']='date';
				}else{
					$args['orderby']=$product_orderby;
 					$archive_args['orderby'] = $product_orderby;
				}
			 
		}
		$args['date_query']= vb_date_query($data);
		if(!empty(vb_date_query($data))){
			$archive_args['date_query'] = vb_date_query($data);
		}
		
		$args['order']=$product_order;
		if($product_order){
			$archive_args['order']= $product_order;
		}
	 
 	}else{
	/*****************************************************************************************************************************************************
  																	Blog
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	/*****************************************************************************************************************************************************
  																	Related
	*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	
		$related_type = vb_empty($data,'related_type','recent');
		if(($related_type=='category' || $related_type=='tag' )  && vb_is_single_blog()){
			
			
			wp_reset_postdata();
			global $post;
			$args[$post_not_in] =  array($post->ID);
			$archive_args[$post_not_in] =  $post->ID ;
	
		}
		
		if($related_type=='category' && vb_is_single_blog()){
			 $categories = wp_get_post_categories(get_the_ID());
	
		if (!empty($categories)) {
			$args['category__in'] = $categories;
		 }
		}
 		
		if($related_type == 'tags' && vb_is_single_blog()){
			$tags = get_the_tags(); 
 
			if ($tags && is_array($tags)) {  
				$tag_ids = array_map(function($tag) {
					return $tag->term_id;
				}, $tags);
		
				$args['tag__in'] = $tag_ids;
				$archive_args['tag'] = implode(",", array_keys($tags));
			}
		}
			
		 
		$blog_category = vb_empty($data,'category');
		 
	
		if(is_array($blog_category)){
			 if(!empty($blog_category[0])){
				unset($blog_category[0]);
			}
			$args['category_name']=implode(", ", array_keys($blog_category));
			if(!empty($blog_category)){
			$archive_args['category_name'] = implode(", ", array_keys($blog_category));
			}
		}else{
			  
			$args['category_name']=$blog_category;
			if(!empty($blog_category)){
			$archive_args['category_name'] = $blog_category;
			}
		} 
		
		
		$args['date_query']= vb_date_query($data);
		if(!empty(vb_date_query($data))){
			$archive_args['date_query'] = vb_date_query($data);
		}
		
		$args['orderby']= vb_empty($data,'orderby').' date';
		$archive_args['orderby'] = vb_empty($data,'orderby').' date';
		
		$args['order']= vb_empty($data,'order');
		if(vb_empty($data,'order')){
			$archive_args['order']= vb_empty($data,'order');
		}
		
		$args['ignore_sticky_posts']= vb_empty($data,'ignore_sticky_posts');
		if(vb_empty($data,'ignore_sticky_posts')){
			$archive_args['ignore_sticky_posts']= vb_empty($data,'ignore_sticky_posts');
		}
	}
	
	if(!empty($archive_link)){
  		unset($args['number']);
 		unset($args['page']);
  		unset($args['paged']);
 		unset($args['posts_per_page']);
 		unset($args['post_status']);
    	return home_url( '/').''.add_query_arg($archive_args,'','');
		
 	}else{
	return new WP_Query($args );
	}
 
}
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																	Date Qurey
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_date_query' ) ) {
function vb_date_query($data=array()){
  
	$date= vb_empty($data,'date');
	if($date =='today'){
			$date_query = array(array('after' => '1 day ago' )) ;
			
	}else if($date =='week'){
			$date_query = array(array('after' => '1 week ago' )) ;
	}else if($date =='month'){

  			$date_query = array(array('after' => '1 month ago' )) ;
 		
	}else if($date =='quarter'){

  			$date_query = array(array('after' => '3 month ago' )) ;
 		
	} elseif( $date =='year'){
			$date_query = array(array('after' => '1 year ago' )) ;
	}else{
 			$date_query='';
	}
	return $date_query;
	
} 
} 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																	Post View
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_getPostViews' ) ) {
function vb_getPostViews($postID,$only_count =false){
 	if(function_exists('the_views')) {

     $count_key = 'views';

	}else{

  	  $count_key = 'hexwp_views_count';

	}
    $count = get_post_meta($postID, $count_key, true);
	
    if($count=='' || $count=='0'){
        delete_post_meta($postID, $count_key);
        add_post_meta($postID, $count_key, '0');
		if(!empty($only_count)){
        	return vb_translate_default('0');
		}else{
        	return vb_translate_default('0').' '.vb_translate_default('view');
		}
	}
	if(!empty($only_count)){
     	return vb_number_replace(round($count));
	}else{
     	return vb_number_replace(round($count)).' '. vb_translate_default('views') ;
 	}
}
}


	 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Meta Icon
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Meta Before
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_meta_before' ) ) {
function vb_meta_before($data =array(),$id=''){ 
 	$before='';
	if(vb_empty($data,'before_type')=='text'){
		$before= vb_empty($data,'before_text',vb_element_default($id.'_before_text'));
 	}elseif (vb_empty($data,'before_type') =='hide'){
		$before= '';
	}else{
		$before= vb_element_default($id.'_before_text');
 	}
	return !empty($before)?$before.' ':'';
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Meta Icon
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_meta_icon' ) ) {
function vb_meta_icon($data =array(),$id=''){ 
 	$icon='';
	if(vb_empty($data,'icon_type')=='icon'){
		$icon= vb_empty($data,'icon',vb_element_default($id.'_icon'));
 	}elseif (vb_empty($data,'icon_type') =='none'){
		$icon= '';
	}else{
		$icon= vb_element_default($id.'_icon');
 	}

	return vb_icon_return($icon);
}
}
	 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Taxonomy separator
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_meta_separator' ) ) {
function vb_meta_separator($data =array(),$id='',$default_id=''){ 
 	$separator= vb_empty($data,$id,vb_element_default($default_id));
 	$html='';
   	if($separator ==='none'){
 		$html='';
	}elseif($separator ==='space'){
 		$html=' ';
	}else if($separator ==='separator_1'){
 		$html=' , ';
	}else if($separator ==='separator_2'){
 		$html=' / ';
	}else if($separator ==='separator_3'){
 		$html=' - ';
	}else if($separator ==='separator_4'){
 		$html=' | ';
	}
	return $html;
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Meta
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_meta_terms' ) ) {
function vb_meta_terms($data= array(),$name='',$id='',$id_default='',$preview='') { 

 	$icon= vb_meta_icon($data,$id_default);
 	$before= vb_meta_before($data,$id_default);
	
	
	if(!empty($preview)){
	$terms = array(
		(object) array('name' => $name.' '.__('1','visual-builder'), 'term_id' => 1),
		(object) array('name' => $name.' '.__('2','visual-builder'), 'term_id' => 2),
		(object) array('name' => $name.' '.__('3','visual-builder'), 'term_id' => 3),
		(object) array('name' => $name.' '.__('4','visual-builder'), 'term_id' => 4),
		(object) array('name' => $name.' '.__('5','visual-builder'), 'term_id' => 5)
	);	
	}else{
	$terms = wp_get_post_terms(get_the_ID(),$id);
	}
   
    
	$separator= vb_meta_separator($data,'taxonomy_separator',$id_default.'_separator');
	
 	
	$count=0;
	$default_count=!empty(vb_element_default($id_default.'_count'))?vb_element_default($id_default.'_count'):1;
	$item= vb_empty($data,'count', $default_count);
  	if(!empty($terms)){	
	echo '<li class="vb-meta-terms '.esc_attr($icon).'" >';
		echo esc_html($before);
		$total_terms = count($terms);   
 		foreach ( $terms as $term ) { $count++;  
		
 			$text = !empty($term->name)?$term->name:'';
 			$term_id = !empty(get_term_link($term->term_id))?get_term_link($term->term_id):'#';

			echo '<a href="'.esc_url($term_id).'">'.esc_html($text).'</a>';
 			
			 if ($count == $item || $count == $total_terms) { 
				break;
			}
			if ($count < $total_terms) {
				echo esc_html($separator);
			}
		} 
  	
	echo '</li>';
	}
}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Taxonomy
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_taxonomy' ) ) {
function vb_taxonomy($object='',$data= array(),$id='',$singular='tag',$plural='tags') {
  	
	 if ( $object=='preview'){
 		 $name = str_replace(':', '', vb_translate_default($singular));
 		$terms = array(
			(object) array('name' => $name.' '. __('1','visual-builder'), 'term_id' => 1),
			(object) array('name' => $name.' '.__('2','visual-builder'), 'term_id' => 2),
			(object) array('name' => $name.' '.__('3','visual-builder'), 'term_id' => 3),
			(object) array('name' => $name.' '.__('4','visual-builder'), 'term_id' => 4),
			(object) array('name' => $name.' '.__('5','visual-builder'), 'term_id' => 5)
		);	
	} else {
		$terms = wp_get_post_terms(get_the_ID(), $object);
	}
 
  	$label= vb_get_label($data,$id,$id.'_label_type',$id.'_label_text',$singular);
   	$plural_label= vb_get_label($data,$id,$id.'_label_type',$id.'_plural_label_text',$plural);
	
  
  
  	$icon= vb_get_icon($data,$id,'icon_type','icon',$id.'_icon');	
	 
  	$separator= vb_meta_separator($data,'taxonomy_separator',$id.'_separator');
	
 	$count=0;
	$taxonomy_display=vb_empty($data,'taxonomy_display','stacked');
	
   	if( !empty($terms)){
		echo '<div class="vb-taxonomy-'.esc_attr($id).' vb-taxonomy vb-taxonomy-'.esc_attr($taxonomy_display).' ">';
			$total_terms = count($terms); 
			$label_text  =$total_terms > 1? $plural_label:$label;
			if(!empty($label_text) || !empty($icon)){
				echo '<span class="vb-txt-label '.esc_attr($icon).'">'.esc_html($label_text).'</span>';
			}
			if(!empty($terms)){
			if($count ==0 && $separator!=='none' &&  !empty($label_text) || !empty($icon)) {
				echo " ";	
			}
			echo '<div class="vb-taxonomy-content">';
			foreach ( $terms as $term ) { 
					$count++;  
				 
					if($count >1 ){
						echo esc_html($separator);	
					}
					echo '<a class="vb-btn-taxonomy" href="'.esc_url(get_term_link($term->term_id)).'">'.esc_html( $term->name).'</a>';
					 
				} 
			echo '</div>';
			}
		echo '</div>';
		
	}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Post Like
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_like' ) ) {
function vb_post_like() {
	$post_id = get_the_ID();
	$like_count = get_post_meta($post_id, 'post_likes', true);
	$like_count = $like_count ? $like_count : 0;
        
	$liked = !empty($_COOKIE['vb_post_liked_' . $post_id]) ? 'vb-liked' : '';
 	echo '<div class="vb-like '.esc_attr($liked).'" data-post-id="' . esc_attr($post_id) . '">';
	echo '<span class="vb-like-icon"></span> ';
	echo '<span class="vb-like-count">' . esc_html(vb_number_replace($like_count)). '</span>';
	echo '</div>';
	 
}
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Taxonomy
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_carousel' ) ) {
function vb_post_carousel($data=array()) {
  	
	if( vb_empty($data,'arrows_position',vb_element_default('arrows_position'))==='content'){
		vb_arrows($data);
	} 
	$item = vb_empty($data,'grid',3);
	$slider_options = array( 
                "responsive"		=>  array(  
                    array( 
                        "breakpoint"		=> 1024,
                        "settings"			=> 
                            array( 
                                "item"			=> vb_empty($data,'grid_tablet',vb_grid_responsive($item,'tablet')),
                                 "slideMove"	=> vb_empty($data,'slidemove_tablet',1),
                            ),
                    ),
                    array( 
                        "breakpoint"		=> 750,
                        "settings"			=> 
                            array( 
                                "item"			=> vb_empty($data,'grid_mobile',vb_grid_responsive($item,'mobile')),
                                 "slideMove"	=> vb_empty($data,'slidemove_mobile',1),
                            ),
                    ) ,
                     ),
                    
                    
     ); 	
            
	$slider_options["item"] = (int)$item;
	$slider_options['slideMove']=   vb_empty($data,'slidemove',1);
          
	vb_lightslider($data,$slider_options);
 }
}