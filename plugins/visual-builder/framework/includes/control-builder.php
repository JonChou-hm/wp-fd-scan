<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Builder Add
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( !function_exists ( "vb_control_builder_add" )){
function vb_control_builder_add($id='', $settings='') {
 		 
 	$elementor=!empty($settings['elementor'])?'true':'';
	echo '<a class="vb_control_builder_add vb_control_add"  data-id="'.esc_attr(vb_empty($id)).'"  elementor="'.esc_attr($elementor).'" >';
	if(!empty($settings['name'])){
		echo  esc_html__('Add New','visual-builder').' '.esc_html($settings['name']);
	}
	echo '</a>';
 	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Builder Query
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( !function_exists ( "vb_control_builder_query" )){
function vb_control_builder_query ($post_type='',$status='any') {
	$builder_args = array(
		'sort_order' => 'asc',
		'sort_column' => 'post_title',
		'numberposts' => -1,
		'post_type' => $post_type,
		'post_status'  => $status,
	); 
		 
	$options_builder = array();
	$options_builder_obj =get_posts($builder_args); 
 	if(!empty($options_builder_obj) && is_array($options_builder_obj) ){
	foreach ($options_builder_obj as $builder) {
		$options_builder[$builder->ID] = $builder->post_title;
	}
	}	
	return $options_builder;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Builder Query
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( !function_exists ( "vb_control_builder" )){

function vb_control_builder($post_type='', $settings='') {
  	echo '<div class="vb_control_builder"  post-type="'.esc_attr($post_type).'" >';
	vb_control_builder_content(true,$post_type,$settings='');
	echo '</div>';	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Builder Content
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
add_action('wp_ajax_vb_control_builder_content', 'vb_control_builder_content');
function vb_control_builder_content($none_ajax='',$post_type='',$settings='') {
	if(empty($none_ajax)){
	 if ( ! isset( $_POST['_wpnonce'] ) ||
	 ! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
		 return;
		 
	  if (!current_user_can('manage_options')) return;
	}

  	$post_type= !empty($_POST['post_type'])?sanitize_text_field(wp_unslash($_POST['post_type'])):$post_type;
 	$post_status= !empty($_POST['post_status'])?sanitize_text_field(wp_unslash($_POST['post_status'])):'any';
	
	$all=vb_control_builder_query($post_type,'all');
	$publish=vb_control_builder_query($post_type,'publish');
	$draft=vb_control_builder_query($post_type,'draft');
	$Pending=vb_control_builder_query($post_type,'Pending');
	$trash=vb_control_builder_query($post_type,'trash');
	
	$builder_filter=array(
		'any' 		=>__('All','visual-builder'),
		'publish'	=>__('Published','visual-builder'),
		'draft'		=>__('Draft','visual-builder'),
		'pending'	=>__('Pending','visual-builder'),
		'trash' 	=>__('Trash','visual-builder'),
	);
	
	
	$builder_query=vb_control_builder_query($post_type,$post_status);
	
 	
	echo '<div class="vb_control_builder_heading">';
		foreach($builder_filter as $status => $title){
			
			$filter_status=vb_control_builder_query($post_type,$status);
			if(!empty($filter_status)){
				$active= $status ==$post_status? 'vb_control_builder_filter_active':'';
    			echo '<a class="vb_control_builder_filter '.esc_attr($active).'" data-filter="'.esc_attr($status).'">'.esc_attr($title.' ('.count($filter_status).')').'</a>';
			}
			
		} 
		echo '<a class="vb_control_builder_filter vb_control_builder_filter_active vb_see_all"  href="'.wp_kses(admin_url().'edit.php?post_type='.$post_type,vb_kses()).'">'.esc_html__('See All in WordPress Archive','visual-builder').'</a>';
					 

 	echo '</div>';
	
	
	
	echo '<div class="vb_control_builder_content" >';
	foreach($builder_query as $id => $post_title){
		
		$builder_type='visualbuilder';	
		$elementor_edit_mode = get_post_meta($id , '_elementor_edit_mode', true);
		$url=admin_url().'admin.php?page=vb_frontend&post_id='.$id.'';
		if($elementor_edit_mode==='builder'){
			$builder_type='elementor';	
			$url = admin_url().'post.php?post='.$id.'&action=elementor';
 
		}
		 
		$status =get_post_status($id);
  
		echo '<div class="vb_control_builder_item" post-id="'.esc_attr($id).'" post-type="'.esc_attr($post_type).'" builder-type="'.esc_attr($builder_type).'"   >';
			echo '<a class="vb_item_visualbuilder" href="'.esc_url($url).'" >'.esc_html__('Visual Builder','visual-builder').'</span>';
			echo '<a class="vb_item_elementor" href="'.esc_url($url).'">'.esc_html__('Elementor','visual-builder').'</span>';	
			
 
					
			echo '<a  class="vb_item_title" href="'.esc_url($url).'">'.esc_html($post_title).'</a>';
			 if($status=='pending' || $status=='draft'){
			echo '<span class="vb_item_status">'.esc_html(get_post_status($id)).'</span>';
			}
			 
 			echo '<div class="vb_item_row_actions"> ';
			echo '<span class="vb_item_post_id">ID:'.esc_html($id).'</span>';
 
			echo '<a class="vb_item_edit vb_icn_edit" href="'.esc_url($url).'">'.esc_html__('Edit','visual-builder').'</a>';
 			echo '<a class="vb_item_view vb_icn_view"  href="'.esc_url(home_url( '/').'?post_type='.$post_type.'&p='.$id).'">'.esc_html__('View','visual-builder').'</a>';
 			echo '<a class="vb_item_duplicate vb_icn_duplicate" >'.esc_html__('Duplicate','visual-builder').'</a>';
 			echo '<a class="vb_item_trash vb_icn_remove">'.esc_html__('Delete','visual-builder').'</a>';
   			echo '</div>';
		echo '</div>';
  	}
	
	echo '</div>';	
	if(empty($none_ajax)){
		die('');
	}
	
}  


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Builder Create
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( !function_exists ( "vb_control_builder_create" )){
add_action('wp_ajax_vb_control_builder_create', 'vb_control_builder_create');
function vb_control_builder_create() {
 
  	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	 
    if (!current_user_can('manage_options')) return;
 	
 	$id = !empty($_POST['id'])?sanitize_text_field(wp_unslash($_POST['id'])):'';
 	$title =  !empty($_POST['title'])?sanitize_text_field(wp_unslash($_POST['title'])):'';
  	$builder_type =  !empty($_POST['builder_type'])?sanitize_text_field(wp_unslash($_POST['builder_type'])):'';
 	$post_type =  !empty($_POST['post_type'])?sanitize_text_field(wp_unslash($_POST['post_type'])):'';
  
	 
	$my_post = array(
		'post_title'    => wp_strip_all_tags( $title),
		'post_author'   => get_current_user_id(),
		'post_type'  => $post_type,
		'post_status' => 'publish',
 		 
	 );
	 
	 
	$library =vb_library_array($post_type, $builder_type);
	
  	$element =!empty($library[$id]['element'])?$library[$id]['element']:'';
	if($builder_type=='elementor'){
		
		$elementor_cpt_support= get_option('elementor_cpt_support');
		foreach($elementor_cpt_support as $key=> $has_page){
			if($has_page!==$post_type){
				$elementor_cpt_support[] = $post_type;
 				 update_option('elementor_cpt_support',$elementor_cpt_support,'');
			}
		}
 
 		$my_post['meta_input'] =array(
			'_elementor_edit_mode'	=> 'builder',
			'_elementor_data'		=> $element,
			'_wpb_vc_js_status'		=> '',
			'visualbuilder'			=> '',
 		);
	}else{
		
		$my_post['meta_input'] =array(
			'visualbuilder'			=> true,
			'vb_builder'			=> $element,
			'_elementor_edit_mode'	=> '',
			'_wpb_vc_js_status'		=> '',
 		);	
	}
	
	
	$post_create =  wp_insert_post( $my_post ); 
	if($post_create){
 
		 if($builder_type==='elementor'){
			 if (class_exists('Elementor\Core\Files\CSS\Post')) {
				$css_post = new \Elementor\Core\Files\CSS\Post( $post_create );
				$css_post->update(); 
			}
			 
			wp_send_json_success(admin_url().'post.php?post='.$post_create.'&action=elementor');
			
			
			
		 }else{
			 vb_create_css($post_create,$element);
			wp_send_json_success(admin_url().'admin.php?page=vb_frontend&post_id='.$post_create.'');
		 }
  	 }
   
    wp_die();
     
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Builder Delete
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( !function_exists ( "vb_control_builder_delete" )){
 add_action('wp_ajax_vb_control_builder_delete', 'vb_control_builder_delete');
function vb_control_builder_delete() {
 	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	 
    if (!current_user_can('manage_options')) return;
	
 	$post_id = !empty($_POST['post_id'])?sanitize_text_field(wp_unslash($_POST['post_id'])):'';
    wp_delete_post($post_id);
	echo esc_html__(' Deleted Successfully','visual-builder' );
	wp_die();
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Builder Delete
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
if (!function_exists("vb_control_builder_duplicate")) {
add_action('wp_ajax_vb_control_builder_duplicate', 'vb_control_builder_duplicate');

function vb_control_builder_duplicate() {
 	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	 
    if (!current_user_can('manage_options')) return;
	
        $post_id = !empty($_POST['post_id']) ? intval(sanitize_text_field(wp_unslash($_POST['post_id']))) : '';

        if (!$post_id) {
            echo esc_html__('Invalid post ID', 'visual-builder');
            wp_die();
        }

        $post = get_post($post_id, ARRAY_A);

        if (!$post) {
            echo esc_html__('Post Not Found', 'visual-builder');
            wp_die();
        }

        $original_title = $post['post_title'];
        $new_title = $original_title . ' ' . __('Copy', 'visual-builder');
        $suffix = 2;

        while (post_exists($new_title)) {
            $new_title = $original_title . ' ' . __('Copy', 'visual-builder') . " ({$suffix})";
            $suffix++;
        }

        unset($post['ID']);  
        $post['post_title'] = $new_title;
        $post['post_status'] = 'draft';

        $post_create = wp_insert_post($post);

        if ($post_create) {
            $post_meta = get_post_meta($post_id);
            if (!empty($post_meta)) {
                foreach ($post_meta as $meta_key => $meta_values) {
                    foreach ($meta_values as $meta_value) {
                        update_post_meta($post_create, $meta_key, maybe_unserialize($meta_value));
                    }
                }
            }

            if (class_exists('Elementor\Core\Files\CSS\Post')) {
                $css_post = new \Elementor\Core\Files\CSS\Post( $post_create );
                $css_post->update(); 
            }

            echo esc_html__('Duplicated Successfully', 'visual-builder');
        } else {
            echo esc_html__('Error Duplicating Post', 'visual-builder');
        }

        wp_die();
    }
}
