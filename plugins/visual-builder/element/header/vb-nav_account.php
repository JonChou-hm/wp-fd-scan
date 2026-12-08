<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Account Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_account_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_nav_account_options');
function vb_nav_account_options($global) {
 	 
	$global['nav_account'] = 
	[
		'name'					=> 	esc_html__('Nav Account','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_account.png',
 		'type'					=>  'element',
 		'group'				=>__( 'Header', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
	$id='account';
	$login='login';
	
	include_once VISUALBUILDER_PATH . 'element/header/nav_account/nav_account-account.php';
	 include_once VISUALBUILDER_PATH . 'element/header/nav_account/nav_account-login.php';
 	include_once VISUALBUILDER_PATH . 'element/header/nav_account/nav_account-layout.php';
	include_once VISUALBUILDER_PATH . 'element/header/nav_account/nav_account-style.php';
	
  	 
 		
 	$global['nav_account']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Account Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_account_config' ) ) {
add_filter('vb_element_nav_account', 'vb_nav_account_config');
function  vb_nav_account_config( $args=array() ) {
	extract(vb_extract($args));
     global $user_ID, $user_identity, $user_level;
	/*--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Account
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------*/
		$sub_type = vb_empty($data,'sub_type',vb_header_default('category_menu_sub_type'));

	if (!empty($user_ID) ) :
	$classes=array();
		$classes[]='vb-nav-account';

	    $classes[]=vb_nav_classes($data,'account','account_');

		$link_class="";
 		$link='';
		$sub_menu_html='';
		// Account Icon
		
		$icon=vb_nav_icon($data,'account','account_');
		$label=vb_nav_label($data,'account','account_');
		$description=vb_nav_description($data,'account','account_');
		$pointer=vb_nav_pointer($data,'account','account_');
		
   		if($sub_type==='side' || $responsive=='mobile'){
			$classes[]='vb-nav-sub-side';
		}	
		if( $responsive=='mobile'){
  			$sub_menu_class='vb-mobile-list vb-side-content vb-menu';
		}elseif($sub_type==='side'){
  			$sub_menu_class='vb-side-list vb-side-content vb-menu';
		}else{
  			$sub_menu_class='vb-drop-list vb-drop-box  vb-menu';
		}
		
	
		// Link To
		$link_to=vb_empty($data,'account_link_to',vb_header_default('account_link_to'));
 		if($link_to==='wordpress_profile'){
 			$link = 'href="'.get_edit_profile_url($user_ID).'"';
		 
		}elseif($link_to==='woocommerce_account'){
			if ( function_exists ( "is_woocommerce" )){
				$link =  'href="'.get_permalink( get_option('woocommerce_myaccount_page_id') ).'"';
			}
		}elseif($link_to==='custom'){
			$link =vb_element_url(vb_empty($data,'link'));
		}
			
		// Sub Menu 

		$sub_menu=vb_empty($data,'account_sub_menu',vb_header_default('account_sub_menu'));
  		if($sub_menu==='wordpress_account'){
			
			$sub_menu_array=array(
				home_url( '/').'wp-admin' 				=> vb_translate_default('dashbord'),
				home_url( '/').'wp-admin/profile.php' 	=> vb_translate_default('profile'),
				wp_logout_url() 						=> vb_translate_default('logout'),
			);
			$sub_menu_html='<ul class="'.$sub_menu_class.'" >';
			foreach($sub_menu_array as $endpoint => $name_label){
				$sub_menu_html.='<li><a href="'.esc_url($endpoint).'">'.esc_html($name_label).'</a></li>';
			}
			$sub_menu_html.='</ul>';
  		 
		}elseif($sub_menu==='woocommerce_account'){
			$sub_menu_html='<ul class="'.$sub_menu_class.'" >';
			
			if ( function_exists ( "is_woocommerce" )){
 			foreach( wc_get_account_menu_items() as $endpoint => $name_label){
				$sub_menu_html.='<li><a href="'.esc_url( wc_get_account_endpoint_url($endpoint)).'">'.esc_html($name_label).'</a></li>';
			}
			}
  			$sub_menu_html.='</ul>';
		} 
			
	 
 	
  		?>
        
    
	<?php
	/*--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Login
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------*/

	else  :  
		$classes=array();
 		$classes[]='vb-nav-login';
 	    $classes[]=vb_nav_classes($data,'login','login_');

		$link_class="";
 		$link='';
		$sub_menu_html='';
		// Account Icon
		
		$icon=vb_nav_icon($data,'login','login_');
		$label=vb_nav_label($data,'login','login_');
		$description=vb_nav_description($data,'login','login_');
		 $pointer='';

		// Link To
		$link_to=vb_empty($data,'login_link_to',vb_header_default('login_link_to'));
 		if($link_to==='wordpress_login'){
 			$link = 'href="'.wp_login_url().'"';
		 
		}elseif($link_to==='woocommerce_login'){
			if ( function_exists ( "is_woocommerce" )){
				$link = 'href="'.get_permalink( get_option('woocommerce_myaccount_page_id') ).'"';
			}
		}elseif($link_to==='custom'){
			$link =vb_element_url(vb_empty($data,'link'));
		}
			 
	endif;?>
    
     <div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
            <li>
                 <a <?php echo wp_kses($link,vb_kses());?> ><?php
					vb_background_shape($data,'nav_item');
                     echo wp_kses($icon,vb_kses());
                    if($label && $description) echo '<span class="vb-twoline">';
                    echo wp_kses($label,vb_kses());
                    echo wp_kses($description,vb_kses());
                    if($label && $description) echo '</span>';
					echo wp_kses($pointer,vb_kses());
                ?></a> 
                        
                <?php  
				if($sub_type==='side' || $responsive=='mobile'){
 					echo wp_kses(vb_side_heading($data,'account'),vb_kses());
				}
				echo wp_kses($sub_menu_html,vb_kses());?>
                                     
            </li>     
		</div>     
	<?php
	
}
} 
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Nav Account
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_nav_account' ) ) {
add_action('vb_preview_main_element','vb_preview_nav_account');
function vb_preview_nav_account() {
	?>
	<script type="text/javascript" >
	 
 	jQuery(document).ready(function($) {
 		vb_preview_element_js['nav_account'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > [class*="vb-nav-"]');
  			var $data =$args.data;
 
 	 		$wrapper.vb_nav_class_js($data,'account');	 
			
			
    	};
	});

	</script>
	<?php
}
}
 
 
 